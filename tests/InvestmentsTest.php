<?php
/**
 * Teste dos investimentos (migration 0020).
 *
 * Roda contra o banco configurado no .env e limpa tudo o que criou.
 *   php tests/InvestmentsTest.php
 *
 * Cobre: carteira agrupada por conta, "Atualizar valor" de uma aplicação
 * (1.000,00 → 1.002,00 = +2,00 e 0,20% no mês), gravação em investment_returns
 * e investment_valuations, bloqueios (valor igual, moeda estrangeira) e a
 * atualização direta da conta de investimento sem aplicação detalhada.
 */
require_once __DIR__ . '/../app/bootstrap.php';

use App\Core\Database;
use App\Models\Account;
use App\Models\Investment;
use App\Services\InvestmentPortfolio;
use App\Services\InvestmentValuationService;

$pdo = Database::getInstance();
$userId = 1;
$contas = new Account();
$investimentos = new Investment();
$servico = new InvestmentValuationService();
$rotulo = 'Teste investimentos ' . date('YmdHis');
$contasCriadas = [];
$investimentosCriados = [];

function ok(bool $condicao, string $mensagem): void
{
    if (!$condicao) {
        throw new RuntimeException('FALHA: ' . $mensagem);
    }
    echo "OK: {$mensagem}\n";
}

function igual(float $esperado, float $obtido, string $mensagem): void
{
    ok(
        abs($esperado - $obtido) < 0.011,
        $mensagem . ' (esperado ' . number_format($esperado, 2, ',', '.')
        . ', obtido ' . number_format($obtido, 2, ',', '.') . ')'
    );
}

function falha(callable $acao, string $trecho, string $mensagem): void
{
    try {
        $acao();
    } catch (InvalidArgumentException $e) {
        ok(
            stripos($e->getMessage(), $trecho) !== false,
            $mensagem . ' → "' . $e->getMessage() . '"'
        );
        return;
    }
    throw new RuntimeException('FALHA: ' . $mensagem . ' (nenhum erro foi lançado)');
}

$hoje = date('Y-m-d');
$ano = (int) date('Y');
$mes = (int) date('n');

try {
    // ---------- conta de investimento com aplicação detalhada ----------
    $contaCdb = $contas->create($userId, [
        'name' => $rotulo . ' CDB', 'bank_name' => 'Banco Teste', 'account_type' => 'investment',
        'agency' => null, 'account_number' => null, 'initial_balance' => 0.00,
        'initial_date' => $hoje, 'status' => 'active', 'notes' => null,
    ]);
    $contasCriadas[] = $contaCdb;

    $cdb = $investimentos->create([
        'user_id' => $userId, 'account_id' => $contaCdb, 'institution' => 'Banco Teste',
        'investment_type' => 'CDB', 'name' => $rotulo . ' CDB 1000', 'amount_invested' => 1000.00,
        'application_date' => $hoje, 'interest_rate' => 11.5, 'rate_type' => 'cdi',
        'currency' => 'BRL', 'status' => 'active',
    ]);
    $investimentosCriados[] = $cdb;
    igual(1000.00, $investimentos->currentValue($cdb, $userId), 'Valor de hoje começa em 1.000,00');

    // ---------- carteira agrupada por conta ----------
    $carteira = (new InvestmentPortfolio())->build($userId, $ano, $mes);
    $grupo = null;
    foreach ($carteira['groups'] as $item) {
        if ((int) $item['account']->id === $contaCdb) {
            $grupo = $item;
            break;
        }
    }
    ok($grupo !== null, 'Carteira mostra a conta de investimento');
    ok($grupo['has_detail'] === true, 'Conta com aplicação aparece como detalhada');
    igual(1000.00, (float) $grupo['position'], 'Posição da conta = soma das aplicações');
    ok(count($grupo['investments']) === 1, 'Conta lista a aplicação dentro dela');

    // ---------- atualizar 1.000,00 para 1.002,00 ----------
    $resultado = $servico->updateInvestment($userId, $cdb, [
        'new_value' => '1.002,00',
        'valuation_date' => $hoje,
        'notes' => 'extrato do app',
    ]);
    igual(1000.00, (float) $resultado['previous'], 'Valor anterior registrado');
    igual(1002.00, (float) $resultado['new'], 'Valor novo registrado');
    igual(2.00, (float) $resultado['change'], 'Diferença de +2,00');
    igual(0.20, (float) $resultado['change_percentage'], 'Variação de 0,20% sobre o valor anterior');
    igual(2.00, (float) $resultado['month_return'], 'Rendimento do mês = +2,00');
    igual(0.20, (float) $resultado['month_percentage'], 'Percentual do mês = 0,20%');
    ok($resultado['month_label'] === 'dezembro de ' . $ano || str_contains((string) $resultado['month_label'], (string) $ano), 'Mês de referência informado');
    igual(1002.00, $investimentos->currentValue($cdb, $userId), 'Valor de hoje passa a ser 1.002,00');

    $rendimento = $investimentos->monthReturnOf($cdb, $ano, $mes);
    igual(2.00, $rendimento, 'Rendimento do mês gravado em investment_returns');

    $avaliacoes = (new App\Models\InvestmentValuation())->forInvestment($cdb, $userId, 5);
    ok(count($avaliacoes) === 1, 'Uma linha em investment_valuations');
    igual(1000.00, (float) $avaliacoes[0]->previous_value, 'Avaliação guarda o valor anterior');
    igual(1002.00, (float) $avaliacoes[0]->new_value, 'Avaliação guarda o valor novo');
    igual(2.00, (float) $avaliacoes[0]->change_amount, 'Avaliação guarda a diferença');
    ok((int) $avaliacoes[0]->investment_id === $cdb, 'Avaliação aponta para a aplicação');
    ok((string) $avaliacoes[0]->source === 'manual', 'Origem da avaliação é manual');

    // ---------- carteira depois da atualização ----------
    $carteira = (new InvestmentPortfolio())->build($userId, $ano, $mes);
    foreach ($carteira['groups'] as $item) {
        if ((int) $item['account']->id === $contaCdb) {
            igual(1002.00, (float) $item['position'], 'Posição da conta acompanha o valor novo');
            igual(2.00, (float) $item['month_return'], 'Conta mostra rendimento do mês');
            igual(0.20, (float) $item['month_percentage'], 'Conta mostra 0,20% no mês');
            igual(1002.00, (float) $item['investments'][0]->value_today, 'Cartão da aplicação mostra 1.002,00');
            igual(2.00, (float) $item['investments'][0]->month_return, 'Cartão mostra +2,00 no mês');
            break;
        }
    }

    // ---------- segundo lançamento no mesmo mês soma ----------
    $servico->updateInvestment($userId, $cdb, ['new_value' => '1.005,00', 'valuation_date' => $hoje]);
    igual(5.00, $investimentos->monthReturnOf($cdb, $ano, $mes), 'Dois ajustes no mês somam 5,00');
    igual(1005.00, $investimentos->currentValue($cdb, $userId), 'Valor de hoje passa a 1.005,00');

    // ---------- bloqueios ----------
    falha(
        static fn() => $servico->updateInvestment($userId, $cdb, ['new_value' => '1.005,00']),
        'igual',
        'Valor igual ao de hoje é recusado'
    );
    falha(
        static fn() => $servico->updateInvestment($userId, $cdb, ['new_value' => '1.010,00', 'valuation_date' => '2099-01-01']),
        'futuro',
        'Data no futuro é recusada'
    );

    $dolar = $investimentos->create([
        'user_id' => $userId, 'account_id' => $contaCdb, 'institution' => 'Nomad',
        'investment_type' => 'ETF', 'name' => $rotulo . ' ETF dólar', 'amount_invested' => 100.00,
        'application_date' => $hoje, 'currency' => 'USD', 'status' => 'active',
    ]);
    $investimentosCriados[] = $dolar;
    falha(
        static fn() => $servico->updateInvestment($userId, $dolar, ['new_value' => '110,00']),
        'cotação',
        'Aplicação em dólar não aceita valor manual'
    );

    // ---------- conta de investimento sem aplicação detalhada ----------
    $contaSimples = $contas->create($userId, [
        'name' => $rotulo . ' Reserva', 'bank_name' => 'Banco Teste', 'account_type' => 'investment',
        'agency' => null, 'account_number' => null, 'initial_balance' => 500.00,
        'initial_date' => $hoje, 'status' => 'active', 'notes' => null,
    ]);
    $contasCriadas[] = $contaSimples;

    $resumo = $servico->updateAccount($userId, $contaSimples, ['new_value' => '505,00', 'valuation_date' => $hoje]);
    igual(5.00, (float) $resumo['change'], 'Conta sem detalhe: diferença de +5,00');
    igual(1.00, (float) $resumo['month_percentage'], 'Conta sem detalhe: 1,00% no mês');

    $contaAtualizada = $contas->findForUser($contaSimples, $userId);
    igual(505.00, (float) $contaAtualizada->current_balance, 'Saldo da conta atualizado para 505,00');

    $mov = $pdo->prepare('SELECT movement_type, amount FROM account_movements WHERE account_id = :id ORDER BY id DESC LIMIT 1');
    $mov->execute(['id' => $contaSimples]);
    $ultimo = $mov->fetch();
    ok($ultimo !== false && $ultimo->movement_type === 'investment', 'Movimento gravado como investimento');
    igual(5.00, (float) $ultimo->amount, 'Movimento de +5,00 na conta');

    $semDetalhe = $pdo->prepare('SELECT COUNT(*) FROM investment_valuations WHERE account_id = :id AND investment_id IS NULL');
    $semDetalhe->execute(['id' => $contaSimples]);
    ok((int) $semDetalhe->fetchColumn() === 1, 'Avaliação da conta sem detalhe registrada');

    $carteira = (new InvestmentPortfolio())->build($userId, $ano, $mes);
    foreach ($carteira['groups'] as $item) {
        if ((int) $item['account']->id === $contaSimples) {
            ok($item['has_detail'] === false, 'Conta sem aplicação aparece sem detalhe');
            igual(505.00, (float) $item['position'], 'Posição da conta sem detalhe = saldo');
            igual(5.00, (float) $item['month_return'], 'Conta sem detalhe mostra +5,00 no mês');
            igual(1.00, (float) $item['month_percentage'], 'Conta sem detalhe mostra 1,00% no mês');
            break;
        }
    }

    falha(
        static fn() => $servico->updateAccount($userId, $contaCdb, ['new_value' => '1.100,00']),
        'aplicações detalhadas',
        'Conta com aplicações não aceita atualização pelo saldo'
    );
    falha(
        static fn() => $servico->updateAccount($userId, $contaSimples, ['new_value' => '505,00']),
        'igual',
        'Conta sem detalhe recusa valor igual ao saldo'
    );

    // ---------- relatório ----------
    $relatorio = $investimentos->returnsBetween($userId, $ano, $mes, $ano, $mes);
    $encontrados = array_values(array_filter($relatorio, static fn($linha) => (int) $linha->investment_id === $cdb));
    ok(count($encontrados) === 1, 'Relatório lista o rendimento da aplicação no mês');
    igual(5.00, (float) $encontrados[0]->return_amount, 'Relatório mostra 5,00 de rendimento');
    ok(isset($encontrados[0]->account_name), 'Relatório traz o nome da conta');

    $historico = (new App\Models\InvestmentValuation())->rows($userId, ['account_id' => $contaCdb]);
    ok(count($historico) >= 2, 'Histórico de avaliações lista os ajustes da conta');

    echo "\nTodos os testes de investimentos passaram.\n";
} catch (Throwable $e) {
    echo "\n" . $e->getMessage() . "\n";
    $codigo = 1;
} finally {
    foreach ($investimentosCriados as $id) {
        $pdo->prepare('DELETE FROM investment_returns WHERE investment_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM investment_movements WHERE investment_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM investments WHERE id = :id')->execute(['id' => $id]);
    }
    foreach ($contasCriadas as $id) {
        $pdo->prepare('DELETE FROM investment_valuations WHERE account_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM account_movements WHERE account_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM accounts WHERE id = :id')->execute(['id' => $id]);
    }
    if (!empty($contasCriadas) || !empty($investimentosCriados)) {
        echo "Limpeza concluída.\n";
    }
}

exit($codigo ?? 0);
