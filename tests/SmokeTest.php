<?php
require_once __DIR__ . '/../app/bootstrap.php';

use App\Core\Database;
use App\Models\Account;
use App\Models\Investment;
use App\Models\Transaction;
use App\Services\FinanceService;
use App\Services\InvestmentService;

$pdo = Database::getInstance();
$userId = 1;
$accountIds = [];
$investmentIds = [];
$label = 'Smoke ' . date('YmdHis');
// base do mes antes do teste: o banco local pode ter lancamentos de execucoes
// anteriores, entao comparamos a diferenca e nao o total absoluto.
$baseMes = $pdo->prepare("SELECT
        COALESCE(SUM(CASE WHEN type = 'income'  AND status = 'received' THEN amount END), 0) AS receitas,
        COALESCE(SUM(CASE WHEN type = 'expense' AND status = 'paid'     THEN amount END), 0) AS despesas
    FROM transactions WHERE user_id = :u AND transaction_date BETWEEN :i AND :f");
$baseMes->execute(['u' => $userId, 'i' => date('Y-m-01'), 'f' => date('Y-m-t')]);
$base = $baseMes->fetch(PDO::FETCH_OBJ);

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException('FALHA: ' . $message);
    echo "OK: {$message}\n";
}

try {
    $account = new Account();
    $accountIds[] = $account->create($userId, [
        'name' => $label . ' Principal', 'bank_name' => 'Teste Local', 'account_type' => 'checking',
        'agency' => null, 'account_number' => null, 'initial_balance' => 1000.00,
        'initial_date' => date('Y-m-d'), 'status' => 'active', 'notes' => null,
    ]);
    $accountIds[] = $account->create($userId, [
        'name' => $label . ' Reserva', 'bank_name' => 'Teste Local', 'account_type' => 'savings',
        'agency' => null, 'account_number' => null, 'initial_balance' => 100.00,
        'initial_date' => date('Y-m-d'), 'status' => 'active', 'notes' => null,
    ]);

    $finance = new FinanceService();
    $finance->createTransaction($userId, [
        'type' => 'income', 'description' => $label . ' Receita', 'amount' => '2500.00', 'account_id' => $accountIds[0],
        'transaction_date' => date('Y-m-d'), 'due_date' => date('Y-m-d'), 'status' => 'received', 'frequency' => 'none',
    ]);
    $finance->createTransaction($userId, [
        'type' => 'expense', 'description' => $label . ' Despesa', 'amount' => '400.00', 'account_id' => $accountIds[0],
        'transaction_date' => date('Y-m-d'), 'due_date' => date('Y-m-d'), 'status' => 'paid', 'frequency' => 'none',
    ]);
    $finance->createTransaction($userId, [
        'type' => 'expense', 'description' => $label . ' Pendente', 'amount' => '100.00', 'account_id' => $accountIds[0],
        'transaction_date' => date('Y-m-d'), 'due_date' => date('Y-m-d'), 'status' => 'pending', 'frequency' => 'none',
    ]);
    check(abs((float) $account->findForUser($accountIds[0], $userId)->current_balance - 3100.00) < 0.01, 'despesa pendente não reduz saldo disponível');
    $paga = $pdo->prepare("SELECT status, payment_date, transaction_date FROM transactions WHERE user_id = :u AND description = :d ORDER BY id DESC LIMIT 1");
    $paga->execute(['u' => $userId, 'd' => $label . ' Despesa']);
    $linhaPaga = $paga->fetch(PDO::FETCH_OBJ);
    check($linhaPaga && $linhaPaga->status === 'paid', 'lancamento salvo como pago mantem o status escolhido');
    check($linhaPaga && $linhaPaga->payment_date === $linhaPaga->transaction_date, 'pago sem data de pagamento usa a data do lancamento', $linhaPaga->transaction_date ?? null, $linhaPaga->payment_date ?? null);

    $finance->createTransfer($userId, ['from_account_id' => $accountIds[0], 'to_account_id' => $accountIds[1], 'amount' => '500.00', 'transaction_date' => date('Y-m-d'), 'description' => $label . ' Transferência']);
    check(abs((float) $account->findForUser($accountIds[0], $userId)->current_balance - 2600.00) < 0.01, 'conta de origem registra saída da transferência');
    check(abs((float) $account->findForUser($accountIds[1], $userId)->current_balance - 600.00) < 0.01, 'conta de destino registra entrada da transferência');

    $recurringId = $finance->createTransaction($userId, [
        'type' => 'expense', 'description' => $label . ' Recorrência', 'amount' => '75.00', 'account_id' => $accountIds[0],
        'transaction_date' => date('Y-m-d'), 'due_date' => date('Y-m-d'), 'status' => 'pending', 'frequency' => 'monthly',
        'end_date' => date('Y-m-d', strtotime('+2 months')),
    ]);
    $recurringCount = (int) $pdo->query("SELECT COUNT(*) FROM transactions WHERE description = " . $pdo->quote($label . ' Recorrência'))->fetchColumn();
    check($recurringCount >= 3, 'recorrência prepara lançamentos futuros sem duplicação');

    $investmentIds[] = (new InvestmentService())->create($userId, [
        'account_id' => $accountIds[0], 'institution' => 'Teste Local', 'investment_type' => 'CDB', 'name' => $label . ' Investimento',
        'amount_invested' => '300.00', 'application_date' => date('Y-m-d'), 'status' => 'active',
    ]);
    (new InvestmentService())->addReturn($userId, $investmentIds[0], ['reference_month' => date('n'), 'reference_year' => date('Y'), 'initial_value' => '300.00', 'return_amount' => '30.00']);
    $investment = (new Investment())->findForUser($investmentIds[0], $userId);
    check($investment !== null, 'aplicação é vinculada ao usuário correto');
    check(abs((float) $account->findForUser($accountIds[0], $userId)->current_balance - 2300.00) < 0.01, 'aplicação reduz a conta de origem');
    (new InvestmentService())->redeem($userId, $investmentIds[0], ['amount' => '100.00', 'movement_date' => date('Y-m-d'), 'notes' => 'Teste de resgate']);
    check(abs((float) $account->findForUser($accountIds[0], $userId)->current_balance - 2400.00) < 0.01, 'resgate devolve valor à conta de origem');

    $summary = (new Transaction())->summary($userId, date('Y-m-01'), date('Y-m-t'));
    check(abs(((float) $summary->income - (float) $base->receitas) - 2500.00) < 0.01, 'dashboard soma receitas recebidas');
    check(abs(((float) $summary->expense - (float) $base->despesas) - 400.00) < 0.01, 'dashboard soma apenas despesas pagas');
    check((int) $pdo->query("SELECT COUNT(*) FROM transactions WHERE user_id = {$userId} AND type = 'transfer' AND description LIKE " . $pdo->quote($label . '%'))->fetchColumn() === 2, 'transferência cria dois lançamentos internos');
    // --- Cartão de crédito: compra pendente, fatura e pagamento com rateio ---
    $cartaoId = (new Account())->create($userId, [
        'name' => $label . ' Cartão', 'bank_name' => 'Teste Local', 'account_type' => 'credit_card',
        'agency' => null, 'account_number' => null, 'credit_limit' => 5000.00,
        'initial_balance' => 0.00, 'initial_date' => date('Y-m-d'), 'status' => 'active', 'notes' => null,
    ]);
    $accountIds[] = $cartaoId;
    $fatura = new \App\Models\CardInvoice();
    $compras = [];
    foreach ([['Compra 1', '120.00'], ['Compra 2', '80.00']] as $indice => [$nomeCompra, $valorCompra]) {
        $compras[] = $finance->createTransaction($userId, [
            'type' => 'expense', 'description' => $label . ' ' . $nomeCompra, 'amount' => $valorCompra,
            'account_id' => $cartaoId, 'transaction_date' => date('Y-m-d', strtotime('-' . (10 - $indice * 5) . ' days')),
            'due_date' => date('Y-m-10', strtotime('+1 month')), 'status' => 'pending', 'frequency' => 'none',
            'payment_method' => 'cartao_credito',
        ]);
    }
    check(abs($fatura->openTotal($userId, $cartaoId) - 200.00) < 0.01, 'fatura em aberto soma as compras pendentes do cartão');
    $saldoAntes = (float) $account->findForUser($accountIds[0], $userId)->current_balance;
    $pagamento = $fatura->pay($userId, $cartaoId, [
        'paid_on' => date('Y-m-d'), 'mode' => 'amount', 'amount' => '50,00',
        'allocations' => [$accountIds[0] => '30,00', $accountIds[1] => '20,00'],
    ]);
    check(abs($pagamento['remaining'] - 150.00) < 0.01, 'pagamento parcial deixa o restante da fatura em aberto');
    check($pagamento['transfers'] === 2, 'pagamento com duas contas gera duas transferências');
    check(abs((float) $account->findForUser($accountIds[0], $userId)->current_balance - ($saldoAntes - 30.00)) < 0.01, 'conta de origem 1 é debitada no pagamento da fatura');
    $primeiraCompra = (new Transaction())->findForUser($compras[0], $userId);
    check($primeiraCompra->status === 'pending', 'compra abatida em parte continua pendente');
    $fatura->pay($userId, $cartaoId, ['paid_on' => date('Y-m-d'), 'mode' => 'total', 'allocations' => [$accountIds[0] => '150,00']]);

    /* ------------------------------------------------------------------
     | Primeiros passos (0011): usuario recem-criado, sem conta
     | ---------------------------------------------------------------- */
    $onboarding = new \App\Models\Onboarding();
    $emailOnboarding = 'smoke.onboarding.' . date('YmdHis') . '@teste.local';
    $pdo->prepare("INSERT INTO users (name, email, password, role_id, status, created_at)
                   VALUES ('Smoke Onboarding', ?, ?, 2, 'active', NOW())")
        ->execute([$emailOnboarding, password_hash('Teste@12345', PASSWORD_DEFAULT)]);
    $onboardingUserId = (int) $pdo->lastInsertId();
    try {
        $st = $onboarding->status($onboardingUserId);
        check(($st['show'] ?? false) === true, 'primeiros passos aparecem para quem ainda nao tem conta');
        check(($st['done'] ?? -1) === 0, 'usuario novo comeca com 0 passos concluidos');
        check(count($st['steps']) === 3, 'o roteiro tem tres passos');
        check($st['steps'][0]['url'] === '/contas/nova', 'o primeiro passo leva para /contas/nova');
        check($st['steps'][2]['url'] === '/lancamentos/novo', 'o ultimo passo leva para /lancamentos/novo');
        check($onboarding->dispensado($onboardingUserId) === false, 'card nao esta dispensado no inicio');
        $onboarding->dismiss($onboardingUserId);
        check($onboarding->dispensado($onboardingUserId) === true, 'esconder grava a dispensa');
        check(($onboarding->status($onboardingUserId)['show'] ?? true) === false, 'card nao aparece depois de escondido');
        $onboarding->reopen($onboardingUserId);
        check($onboarding->dispensado($onboardingUserId) === false, 'reabrir limpa a dispensa');
        check(($onboarding->status($onboardingUserId)['show'] ?? false) === true, 'card volta a aparecer ao reabrir');
    } finally {
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$onboardingUserId]);
    }
    check($pdo->query("SELECT COUNT(*) FROM users WHERE email = " . $pdo->quote($emailOnboarding))->fetchColumn() == 0, 'usuario do teste de primeiros passos foi removido');

    check(abs($fatura->openTotal($userId, $cartaoId)) < 0.01, 'pagamento total zera a fatura do cartão');
    check((new Transaction())->findForUser($compras[0], $userId)->status === 'paid', 'compra fica paga quando a fatura é quitada');

/* ------------------------------------------------------------------
 | Moeda, corretora e cotação (0012)
 | ---------------------------------------------------------------- */
// Fotografa o dolar antes de fixar a cotacao de teste, para devolver o valor real no fim.
$dolarAntes = $pdo->query("SELECT rate, day_open_rate, day_open_date, previous_rate, change_pct, source, fetched_at
    FROM exchange_rates WHERE base = 'USD' AND quote = 'BRL'")->fetch(PDO::FETCH_OBJ);

$pdo->prepare("INSERT INTO exchange_rates (base, quote, rate, source, fetched_at)
               VALUES ('USD', 'BRL', 5.00000000, 'teste', NOW())
               ON DUPLICATE KEY UPDATE rate = 5.00000000, source = 'teste', fetched_at = NOW()")->execute();
$contaUsdId = $account->create($userId, [
    'name' => 'Teste Nomad Dólar', 'bank_name' => 'Nomad', 'account_type' => 'investment',
    'agency' => null, 'account_number' => null, 'initial_balance' => 5000.00,
    'initial_date' => date('Y-m-d'), 'status' => 'active', 'notes' => null,
    'currency' => 'USD', 'broker' => 'Nomad', 'is_foreign' => 1, 'live_quote' => 1,
    'asset_symbol' => null, 'balance_original' => 1000.00, 'quote_rate' => 5.0,
]);
$accountIds[] = $contaUsdId;
$contaUsd = $account->findForUser($contaUsdId, $userId);
check(($contaUsd->currency ?? '') === 'USD', 'conta guarda a moeda dólar');
check((int) ($contaUsd->is_foreign ?? 0) === 1, 'conta guarda a marca de investimento no exterior');
check((int) ($contaUsd->live_quote ?? 0) === 1, 'conta guarda o check de cotação em tempo real');
check(\App\Models\Account::isForeign($contaUsd) === true, 'helper identifica conta no exterior');
check(\App\Models\Broker::isForeign('Nomad') === true, 'Nomad é corretora internacional');
check(\App\Models\Broker::isForeign('XP') === false, 'XP é corretora nacional');

$cotacao = new \App\Services\QuoteService();
check(abs($cotacao->rate('USD') - 5.0) < 0.0001, 'cotação do dólar vem do cache gravado');
check(abs($cotacao->convert(100.0, 'USD', 'BRL') - 500.0) < 0.01, 'conversão dólar para real usa a cotação');

$servicoInvest = new \App\Services\InvestmentService();
$investimentoId = $servicoInvest->create($userId, [
    'account_id' => $contaUsdId, 'name' => 'ETF S&P 500', 'institution' => 'Nomad',
    'amount_invested' => '1000.00', 'application_date' => date('Y-m-d'),
    'asset_symbol' => 'VOO', 'quantity' => '2', 'investment_type' => 'Ações e ETFs',
]);
$investimento = (new \App\Models\Investment())->findForUser($investimentoId, $userId);
check(abs((float) $investimento->amount_invested - 5000.00) < 0.01, 'aplicação em dólar é convertida para real');
check(abs((float) $investimento->original_amount - 1000.00) < 0.01, 'aplicação guarda o valor original em dólar');
check(abs((float) $investimento->quote_rate - 5.0) < 0.0001, 'aplicação guarda a cotação usada');
check(($investimento->currency ?? '') === 'USD', 'aplicação herda a moeda da conta');
check(($investimento->asset_symbol ?? '') === 'VOO', 'aplicação guarda o código do ativo');
$movimento = $pdo->query("SELECT COUNT(*) FROM account_movements WHERE account_id = {$contaUsdId}")->fetchColumn();
check((int) $movimento >= 1, 'aplicação gera movimento na conta');

$catalogo = new \App\Services\MarketCatalogService();
$achados = $catalogo->search('tesouro', 5);
check(count($achados) > 0, 'catálogo encontra Tesouro na busca local');
$populares = $catalogo->popular(10);
check(count($populares) > 0, 'catálogo lista ativos para o autocomplete');


/* ---------- rodada 6: preferências, notificações e 2FA ---------- */
$settings = new \App\Models\NotificationSetting();
$prefs = $settings->salvar($userId, [
    'daily_dollar' => '1', 'dollar_alert' => '1', 'dollar_high' => '5,50', 'dollar_low' => '4,20',
    'investment_alerts' => '1', 'investment_rise_pct' => '7,5', 'investment_drop_pct' => '12',
    'due_alerts' => '1', 'due_days' => '2', 'due_repeat_daily' => '1',
    'balance_alert' => '0', 'balance_min' => '', 'email_digest' => '0',
]);
check(abs((float) $prefs->dollar_high - 5.5) < 0.0001, 'preferência aceita teto do dólar em formato brasileiro');
check(abs((float) $prefs->investment_rise_pct - 7.5) < 0.0001, 'preferência aceita percentual com vírgula');
check((int) $prefs->due_days === 2, 'preferência guarda os dias de antecedência');
check((int) $prefs->balance_alert === 0, 'preferência desliga o alerta de saldo');
check($settings->forUser($userId)->dollar_low !== null, 'preferências são criadas na primeira leitura');

$notificacoes = new \App\Models\Notification();
$chave = 'smoke:' . date('YmdHis');
$primeira = $notificacoes->criar($userId, [
    'kind' => 'geral', 'level' => 'critical', 'title' => 'Teste de dedupe',
    'message' => 'Primeira gravação', 'url' => '/notificacoes', 'dedupe_key' => $chave,
]);
check($primeira === true, 'notificação nova é criada');
$segunda = $notificacoes->criar($userId, [
    'kind' => 'geral', 'level' => 'critical', 'title' => 'Teste de dedupe',
    'message' => 'Segunda gravação', 'url' => '/notificacoes', 'dedupe_key' => $chave,
]);
check($segunda === false, 'mesma chave não cria notificação repetida');
$idNotificacao = (int) $pdo->query("SELECT id FROM notifications WHERE user_id = {$userId} AND dedupe_key = '{$chave}'")->fetchColumn();
check($idNotificacao > 0, 'notificação fica gravada com a chave');
check($notificacoes->marcarLida($idNotificacao, $userId) === true, 'notificação pode ser marcada como lida');
$notificacoes->criar($userId, [
    'kind' => 'geral', 'level' => 'critical', 'title' => 'Teste de dedupe',
    'message' => 'Terceira gravação', 'url' => '/notificacoes', 'dedupe_key' => $chave,
]);
$lidaDepois = $pdo->query("SELECT read_at FROM notifications WHERE id = {$idNotificacao}")->fetchColumn();
check($lidaDepois !== null, 'recriar a mesma chave não desfaz a leitura');

$servicoNotif = new \App\Services\NotificationService();
$vencendoId = $finance->createTransaction($userId, [
    'type' => 'expense', 'description' => $label . ' Conta a vencer', 'amount' => '123.45',
    'account_id' => $accountIds[0], 'transaction_date' => date('Y-m-d'),
    'due_date' => date('Y-m-d', strtotime('+2 days')), 'status' => 'pending', 'frequency' => 'none',
]);
$novas = $servicoNotif->sync($userId, true);
check($novas >= 1, 'sync cria os avisos do dia');
$aviso = $pdo->query("SELECT title, level FROM notifications WHERE user_id = {$userId}
    AND dedupe_key LIKE 'venc-aviso:{$vencendoId}:%'")->fetch(PDO::FETCH_OBJ);
check($aviso !== false, 'conta a vencer em 2 dias gera notificação de vencimento');
check($aviso && in_array($aviso->level, ['warning', 'critical'], true), 'aviso de vencimento tem nível de atenção');
$repetidas = $servicoNotif->sync($userId, true);
check($repetidas === 0, 'rodar o sync de novo não duplica avisos');
$resumo = $pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$userId} AND kind = 'pendencia'")->fetchColumn();
check((int) $resumo >= 1, 'resumo forte de pendências é gerado');

check(\App\Support\Totp::codigo('JBSWY3DPEHPK3PXP', 0) === '282760', 'TOTP confere o vetor conhecido');
$segredoSmoke = \App\Support\Totp::gerarSegredo();
check(\App\Support\Totp::validar($segredoSmoke, \App\Support\Totp::codigo($segredoSmoke)) === true, 'TOTP valida o código atual');
check(\App\Support\Totp::validar($segredoSmoke, '000000') === false, 'TOTP recusa código inválido');
$pdo->prepare("DELETE FROM notifications WHERE user_id = ? AND (dedupe_key = ? OR dedupe_key LIKE ?)")
    ->execute([$userId, $chave, "venc-aviso:{$vencendoId}:%"]);
$pdo->prepare("DELETE FROM notifications WHERE user_id = ? AND kind = 'pendencia'")->execute([$userId]);

/* ---------- rodada 7: hierarquia das contas nos filtros ---------- */
$paiAlfaId = $account->create($userId, [
    'name' => $label . ' Pai Alfa', 'bank_name' => 'Teste Local', 'account_type' => 'checking',
    'agency' => null, 'account_number' => null, 'initial_balance' => 0.00,
    'initial_date' => date('Y-m-d'), 'status' => 'active', 'notes' => null,
]);
$accountIds[] = $paiAlfaId;
$cartaoFilhoId = $account->create($userId, [
    'name' => $label . ' Modalidade Cartao', 'bank_name' => 'Teste Local', 'account_type' => 'credit_card',
    'agency' => null, 'account_number' => null, 'initial_balance' => 0.00,
    'initial_date' => date('Y-m-d'), 'status' => 'active', 'notes' => null,
    'parent_id' => $paiAlfaId, 'credit_limit' => 1000.00,
]);
$accountIds[] = $cartaoFilhoId;
$invFilhoId = $account->create($userId, [
    'name' => $label . ' Modalidade Inv', 'bank_name' => 'Teste Local', 'account_type' => 'investment',
    'agency' => null, 'account_number' => null, 'initial_balance' => 0.00,
    'initial_date' => date('Y-m-d'), 'status' => 'active', 'notes' => null,
    'parent_id' => $paiAlfaId,
]);
$accountIds[] = $invFilhoId;
// Duplicata proposital: o formulario bloqueia, mas dados antigos podem ter
// duas modalidades iguais e o rotulo precisa diferencia-las.
$invFilhoDuplicadoId = $account->create($userId, [
    'name' => $label . ' Modalidade Inv', 'bank_name' => 'Teste Local', 'account_type' => 'investment',
    'agency' => null, 'account_number' => null, 'initial_balance' => 0.00,
    'initial_date' => date('Y-m-d'), 'status' => 'active', 'notes' => null,
    'parent_id' => $paiAlfaId,
]);
$accountIds[] = $invFilhoDuplicadoId;

$lista = $account->forUser($userId);
$ordem = array_map(static fn(object $c): int => (int) $c->id, $lista);
$posPai = array_search($paiAlfaId, $ordem, true);
check($posPai !== false, 'conta principal aparece na lista de contas');
check(($ordem[$posPai + 1] ?? 0) === $cartaoFilhoId, 'primeira modalidade vem logo abaixo da conta principal');
check(($ordem[$posPai + 2] ?? 0) === $invFilhoId, 'segunda modalidade segue a ordem alfabetica dentro da principal');
check(($ordem[$posPai + 3] ?? 0) === $invFilhoDuplicadoId, 'modalidade repetida fica agrupada com a irma, nao no fim da lista');

$porId = [];
foreach ($lista as $item) {
    $porId[(int) $item->id] = $item;
}
check((int) $porId[$paiAlfaId]->depth === 0, 'conta principal tem profundidade zero');
check((int) $porId[$invFilhoId]->depth === 1, 'modalidade tem profundidade um');
check(str_starts_with((string) $porId[$invFilhoId]->display_name, '↳ '), 'modalidade aparece com o marcador de ramificacao');
check(str_contains((string) $porId[$invFilhoId]->display_name, 'Investimento'), 'rotulo da modalidade mostra o tipo da conta');
check(str_contains((string) $porId[$cartaoFilhoId]->display_name, 'Cartão de crédito'), 'rotulo do cartao mostra o tipo cartao de credito');
check(str_contains((string) $porId[$invFilhoId]->display_name, '(conta #' . $invFilhoId . ')'), 'modalidade duplicada recebe o numero da conta no rotulo');
check(!str_contains((string) $porId[$paiAlfaId]->display_name, '↳'), 'conta principal nao recebe marcador de ramificacao');
check(($porId[$invFilhoId]->parent_name ?? null) === $label . ' Pai Alfa', 'modalidade conhece o nome da conta principal');

$irma = $account->findSibling($userId, $paiAlfaId, $label . ' Modalidade Inv', 'investment');
check($irma !== null, 'findSibling encontra modalidade com mesmo nome e tipo');
check($account->findSibling($userId, $paiAlfaId, $label . ' Modalidade Inv', 'savings') === null, 'findSibling ignora tipo diferente');
$outraIrma = $account->findSibling($userId, $paiAlfaId, $label . ' Modalidade Inv', 'investment', $invFilhoId);
check($outraIrma !== null && (int) $outraIrma->id === $invFilhoDuplicadoId, 'findSibling ignora a propria conta ao editar');
check($account->findSibling($userId, 0, $label . ' Pai Alfa', 'checking') === null, 'findSibling nao compara contas principais');

$grupos = $account->groupedForUser($userId);
$grupoPai = null;
foreach ($grupos as $grupo) {
    if ((int) $grupo['account']->id === $paiAlfaId) {
        $grupoPai = $grupo;
    }
}
check($grupoPai !== null, 'conta principal aparece como grupo em Contas');
check(count($grupoPai['children']) === 3, 'grupo da conta principal lista as tres modalidades');

/* ---------- rodada 8: barra de cotações do topo (0014) ---------- */
$colunasTicker = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates'
      AND COLUMN_NAME IN ('day_open_rate','day_open_date','previous_rate','change_pct')")->fetchColumn();
check($colunasTicker === 4, 'exchange_rates tem as quatro colunas da 0014');

// $dolarAntes foi fotografado antes da cotacao fixa de teste (bloco 0012).
$cotacao = new \App\Services\QuoteService();
$barra = $cotacao->ticker();
check(count($barra) === 3, 'barra traz três cotações');
check(array_column($barra, 'code') === ['USD', 'EUR', 'USDT'], 'ordem da barra: dólar, euro e USDT');
check(array_key_exists('direction', $barra[0]) && array_key_exists('change_pct', $barra[0]), 'item da barra traz direção e variação');

$pdo->exec("UPDATE exchange_rates SET rate = 5.50000000, day_open_rate = 5.00000000,
    day_open_date = CURDATE(), change_pct = 10.0000, fetched_at = NOW() WHERE base = 'USD'");
$alta = (new \App\Services\QuoteService())->ticker()[0];
check($alta['direction'] === 'up', 'variação positiva vira seta de alta');
check(abs($alta['change_pct'] - 10.0) < 0.001, 'variação positiva chega com o percentual certo');
check(abs($alta['rate'] - 5.5) < 0.001, 'barra mostra a cotação atual do dólar');

$pdo->exec("UPDATE exchange_rates SET rate = 4.90000000, change_pct = -2.0000 WHERE base = 'USD'");
$baixa = (new \App\Services\QuoteService())->ticker()[0];
check($baixa['direction'] === 'down', 'variação negativa vira seta de baixa');

$pdo->exec("UPDATE exchange_rates SET rate = 5.00000000, change_pct = 0.0000 WHERE base = 'USD'");
$estavel = (new \App\Services\QuoteService())->ticker()[0];
check($estavel['direction'] === 'flat', 'sem variação a barra fica estável');

$pdo->exec("UPDATE exchange_rates SET rate = 0, change_pct = 0 WHERE base = 'USD'");
$semCotacao = (new \App\Services\QuoteService())->ticker()[0];
check($semCotacao['direction'] === 'flat' && $semCotacao['rate'] === 0.0, 'sem cotação a barra não inventa alta nem baixa');

if ($dolarAntes) {
    $pdo->prepare("UPDATE exchange_rates SET rate = ?, day_open_rate = ?, day_open_date = ?,
            previous_rate = ?, change_pct = ?, source = ?, fetched_at = ? WHERE base = 'USD' AND quote = 'BRL'")
        ->execute([
            $dolarAntes->rate, $dolarAntes->day_open_rate, $dolarAntes->day_open_date,
            $dolarAntes->previous_rate, $dolarAntes->change_pct, $dolarAntes->source, $dolarAntes->fetched_at,
        ]);
    // Se o banco já estava com variação incoerente (resíduo de rodada antiga), realinha
    // o percentual com a abertura para o teste não devolver um estado inconsistente.
    $abertura = (float) $dolarAntes->day_open_rate;
    if ($abertura > 0 && $dolarAntes->day_open_date === date('Y-m-d')) {
        $esperado = round((((float) $dolarAntes->rate) - $abertura) / $abertura * 100, 4);
        if (abs($esperado - (float) $dolarAntes->change_pct) > 0.05) {
            $pdo->prepare("UPDATE exchange_rates SET change_pct = ? WHERE base = 'USD' AND quote = 'BRL'")
                ->execute([$esperado]);
            echo "aviso: variação do dólar realinhada com a abertura ({$esperado}%)\n";
        }
    }
}
$restaurado = (new \App\Services\QuoteService())->ticker()[0];
check($restaurado['rate'] > 0, 'cotação original do dólar volta ao final do teste');

$coerente = $pdo->query("SELECT rate, day_open_rate, change_pct FROM exchange_rates
    WHERE base = 'USD' AND quote = 'BRL'")->fetch(PDO::FETCH_OBJ);
$calc = (float) $coerente->day_open_rate > 0
    ? round((((float) $coerente->rate) - (float) $coerente->day_open_rate) / (float) $coerente->day_open_rate * 100, 4)
    : 0.0;
check(abs($calc - (float) $coerente->change_pct) < 0.05, 'percentual do dólar fecha com a abertura do dia');

/* ---------- rodada 8: fuso horário e validade da cotação ---------- */
$ultima = (new \App\Services\QuoteService())->lastUpdated();
check(
    is_string($ultima) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $ultima) === 1,
    'horário da barra sai em ISO-8601 com fuso (não em UTC cru do banco)'
);

// O TTL precisa enxergar a idade real: o MySQL grava NOW() em UTC e o PHP roda em
// America/Sao_Paulo. Aqui o dólar é envelhecido 10 minutos e a idade deve voltar ~600s.
$idade = new ReflectionMethod(\App\Services\QuoteService::class, 'idadeColeta');
$idade->setAccessible(true);
$pdo->exec("UPDATE exchange_rates SET fetched_at = DATE_SUB(NOW(), INTERVAL 10 MINUTE) WHERE base = 'USD'");
$segundos = (int) $idade->invoke(new \App\Services\QuoteService(), 'USD');
check(abs($segundos - 600) < 30, 'idade da cotação é medida no fuso do banco (~600s para 10 minutos)');
$pdo->exec("UPDATE exchange_rates SET fetched_at = NOW() WHERE base = 'USD'");

/* ---------- rodada 9: patrimonio, custos vinculados e parcelas ---------- */
$patrimonioModel = new \App\Models\Patrimony();
$dadosBem = [
    'name' => $label . ' Lote', 'kind' => 'imovel', 'asset_type' => 'Terreno / Lote',
    'purchase_value' => 10000.00, 'purchase_date' => date('Y-m-d'), 'payment_mode' => 'cash',
    'installments' => 1, 'first_due_date' => null, 'account_id' => null, 'category_id' => null,
    'address' => 'Rua do Teste, 100', 'registration_number' => 'MAT-123', 'deed' => 'LIVRO 1',
    'expected_return_mode' => 'percent', 'expected_return_period' => 'monthly', 'expected_return_value' => 1.00,
    'alert_mode' => 'percent', 'alert_value' => 10.00, 'status' => 'active', 'notes' => 'SMOKE',
];
$loteId = $patrimonioModel->create($userId, $dadosBem);
$lote = $patrimonioModel->findForUser($loteId, $userId);
check(abs((float) $lote->investido - 10000.00) < 0.01, 'patrimonio nasce com o valor do bem');
check(abs((float) $lote->retorno_pct_ano - 12.00) < 0.01, 'rendimento mensal de 1% vira 12% ao ano');
check((bool) $lote->alerta === false, 'teto ainda nao atingido no cadastro');

$finance->createTransaction($userId, [
    'type' => 'expense', 'description' => $label . ' Muro do lote', 'amount' => '4000.00',
    'account_id' => $accountIds[0], 'transaction_date' => date('Y-m-d'), 'due_date' => date('Y-m-d'),
    'status' => 'paid', 'frequency' => 'none', 'patrimony_id' => $loteId,
]);
$lote = $patrimonioModel->findForUser($loteId, $userId);
check(abs((float) $lote->investido - 14000.00) < 0.01, 'custo vinculado soma: 10 mil do lote + 4 mil do muro = 14 mil');
$papel = $pdo->query("SELECT patrimony_role FROM transactions WHERE patrimony_id = {$loteId} AND user_id = {$userId}")->fetchColumn();
check($papel === 'custo', 'despesa vinculada entra como custo do bem');
check($lote->alerta === true, 'teto de 10% sobre 10 mil e ultrapassado por 14 mil');
check(abs((float) $lote->teto - 11000.00) < 0.01, 'teto percentual calculado sobre o valor de compra');

$finance->createTransaction($userId, [
    'type' => 'income', 'description' => $label . ' Aluguel do lote', 'amount' => '500.00',
    'account_id' => $accountIds[0], 'transaction_date' => date('Y-m-d'), 'due_date' => date('Y-m-d'),
    'status' => 'received', 'frequency' => 'none', 'patrimony_id' => $loteId,
]);
$lote = $patrimonioModel->findForUser($loteId, $userId);
check(abs((float) $lote->investido - 13500.00) < 0.01, 'receita do bem abate do investido');
$papelReceita = $pdo->query("SELECT patrimony_role FROM transactions WHERE patrimony_id = {$loteId} AND user_id = {$userId} AND type = 'income'")->fetchColumn();
check($papelReceita === 'receita', 'entrada vinculada entra como receita do bem');
$comAlerta = array_map(static fn($b) => (int) $b->id, $patrimonioModel->comAlerta($userId));
check(in_array($loteId, $comAlerta, true), 'bem com teto atingido aparece na lista de alertas');
check((int) $patrimonioModel->totals($userId)->quantidade >= 1, 'totais somam os bens do usuario');

// Compra a prazo: o controller gera as parcelas pendentes em Lancamentos.
$prazoId = $patrimonioModel->create($userId, array_merge($dadosBem, [
    'name' => $label . ' Carro', 'kind' => 'veiculo', 'asset_type' => 'Carro',
    'purchase_value' => 1200.00, 'payment_mode' => 'installments', 'installments' => 4,
    'first_due_date' => date('Y-m-d', strtotime('+1 month')), 'account_id' => $accountIds[0],
    'address' => null, 'registration_number' => null, 'deed' => null,
]));
$prazo = $patrimonioModel->findForUser($prazoId, $userId);
$controlador = (new ReflectionClass(\App\Controllers\PatrimonyController::class))->newInstanceWithoutConstructor();
$gerar = new ReflectionMethod(\App\Controllers\PatrimonyController::class, 'gerarParcelas');
$gerar->setAccessible(true);
$criadas = (int) $gerar->invoke($controlador, $userId, $prazo);
check($criadas === 4, 'compra a prazo gera uma parcela por mes', 4, $criadas);
$parcelas = $pdo->query("SELECT COUNT(*) AS total, SUM(amount) AS soma,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pendentes,
        SUM(CASE WHEN patrimony_role = 'aquisicao' THEN 1 ELSE 0 END) AS papel
    FROM transactions WHERE patrimony_id = {$prazoId} AND user_id = {$userId}")->fetch(PDO::FETCH_OBJ);
check((int) $parcelas->total === 4, 'as 4 parcelas ficaram em Lancamentos', 4, (int) $parcelas->total);
check((int) $parcelas->pendentes === 4, 'parcelas nascem pendentes para dar baixa depois');
check((int) $parcelas->papel === 4, 'parcelas entram com papel de aquisicao');
check(abs((float) $parcelas->soma - 1200.00) < 0.01, 'soma das parcelas fecha o valor do bem', 1200.0, (float) $parcelas->soma);
$prazo = $patrimonioModel->findForUser($prazoId, $userId);
check(abs((float) $prazo->investido - 1200.00) < 0.01, 'parcela da compra nao soma de novo no investido', 1200.0, (float) $prazo->investido);
check((int) $prazo->parcelas_total === 4, 'bem mostra o total de parcelas', 4, (int) $prazo->parcelas_total);

// Vencimento no dia 31: fevereiro recebe o último dia do mes, sem escorregar
// para marco (o parcelamento precisa fechar os 3 meses).
$viradaId = $patrimonioModel->create($userId, array_merge($dadosBem, [
    'name' => $label . ' Terreno 31', 'purchase_value' => 300.00, 'payment_mode' => 'installments',
    'installments' => 3, 'first_due_date' => '2027-01-31', 'account_id' => $accountIds[0],
    'address' => null, 'registration_number' => null, 'deed' => null,
]));
$virada = $patrimonioModel->findForUser($viradaId, $userId);
$gerar->invoke($controlador, $userId, $virada);
$datas = $pdo->query("SELECT due_date FROM transactions WHERE patrimony_id = {$viradaId} ORDER BY due_date")->fetchAll(PDO::FETCH_COLUMN);
check($datas === ['2027-01-31', '2027-02-28', '2027-03-31'], 'parcela do dia 31 cai no ultimo dia do mes', '31/01, 28/02, 31/03', implode(', ', $datas));
$patrimonioModel->delete($viradaId, $userId);

$vinculos = $patrimonioModel->vinculos($loteId, $userId);
check(count($vinculos) === 2, 'detalhe do bem lista os lancamentos vinculados', 2, count($vinculos));

$patrimonioModel->delete($prazoId, $userId);
check($patrimonioModel->findForUser($prazoId, $userId) === null, 'excluir o bem remove o cadastro');
$orfas = (int) $pdo->query("SELECT COUNT(*) FROM transactions WHERE patrimony_id = {$prazoId}")->fetchColumn();
check($orfas === 0, 'excluir o bem desamarra os lancamentos (sem vinculo orfao)', 0, $orfas);
$patrimonioModel->delete($loteId, $userId);

// ---------- 0016: caixa do texto ----------
$temColuna = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'text_case'")->fetchColumn();
check($temColuna === 1, 'coluna users.text_case existe (0016)');
$padraoCaixa = trim((string) $pdo->query("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'text_case'")->fetchColumn(), "'");
check($padraoCaixa === 'upper', 'caixa padrao do banco e MAIUSCULAS (' . $padraoCaixa . ')');
$caixaOriginal = (string) $pdo->query("SELECT text_case FROM users WHERE id = {$userId}")->fetchColumn();
$pdo->prepare('UPDATE users SET text_case = ? WHERE id = ?')->execute(['lower', $userId]);
\App\Support\TextCase::limparCache();
check(\App\Support\TextCase::preferencia($userId) === 'lower', 'preferencia lower lida do banco');
$finance->createTransaction($userId, [
    'type' => 'expense', 'description' => 'TESTE CAIXA BAIXA', 'amount' => '1.00', 'account_id' => $accountIds[0],
    'transaction_date' => date('Y-m-d'), 'due_date' => date('Y-m-d'), 'status' => 'pending', 'frequency' => 'none',
]);
$baixa = (string) $pdo->query("SELECT description FROM transactions WHERE user_id = {$userId} AND description IN ('teste caixa baixa','TESTE CAIXA BAIXA') ORDER BY id DESC LIMIT 1")->fetchColumn();
check($baixa === 'teste caixa baixa', 'com preferencia lower o lancamento e gravado em minusculas (' . $baixa . ')');
$pdo->prepare('UPDATE users SET text_case = ? WHERE id = ?')->execute(['upper', $userId]);
\App\Support\TextCase::limparCache();
$finance->createTransaction($userId, [
    'type' => 'expense', 'description' => 'teste caixa alta', 'amount' => '1.00', 'account_id' => $accountIds[0],
    'transaction_date' => date('Y-m-d'), 'due_date' => date('Y-m-d'), 'status' => 'pending', 'frequency' => 'none',
]);
$alta = (string) $pdo->query("SELECT description FROM transactions WHERE user_id = {$userId} AND description IN ('teste caixa alta','TESTE CAIXA ALTA') ORDER BY id DESC LIMIT 1")->fetchColumn();
check($alta === 'TESTE CAIXA ALTA', 'com preferencia upper o lancamento e gravado em MAIUSCULAS (' . $alta . ')');
$pdo->prepare('UPDATE users SET text_case = ? WHERE id = ?')->execute([$caixaOriginal !== '' ? $caixaOriginal : 'upper', $userId]);
\App\Support\TextCase::limparCache();
$pdo->prepare("DELETE FROM transactions WHERE user_id = ? AND description IN ('teste caixa baixa','TESTE CAIXA ALTA')")->execute([$userId]);

// ---------- 0017: planos, voucher e trava por vencimento ----------
$roleId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'user' LIMIT 1")->fetchColumn();
$pdo->prepare("INSERT INTO users (name, email, password, role_id, status, auth_provider, created_at, updated_at)
               VALUES ('SMOKE PLANO', :email, :senha, :role, 'active', 'local', NOW(), NOW())")
    ->execute([
        'email' => 'smoke.plano@example.com',
        'senha' => password_hash('Smoke@12345', PASSWORD_BCRYPT),
        'role'  => $roleId,
    ]);
$planoUserId = (int) $pdo->lastInsertId();

$planoLivre = (new \App\Models\Plan())->padrao();
check($planoLivre !== null, 'plano padrao (livre) existe');
check((int) $planoLivre->is_free === 1 && (int) $planoLivre->is_default === 1, 'plano livre e gratuito e padrao do cadastro');
check(\App\Services\PlanService::modulosLiberados($planoUserId) === null, 'plano livre libera todos os modulos (NULL)');

\App\Services\PlanService::garantirPlanoLivre($planoUserId);
$assinatura = (new \App\Models\UserPlan())->ativa($planoUserId);
check($assinatura !== null, 'cadastro novo recebe assinatura do plano livre');
$diasPlano = (int) $pdo->query("SELECT DATEDIFF(expires_at, NOW()) FROM user_plans WHERE user_id = {$planoUserId} AND status = 'active'")->fetchColumn();
check($diasPlano >= 59 && $diasPlano <= 60, 'plano livre concede 60 dias corridos (' . $diasPlano . ')');

$codigos = \App\Services\PlanService::gerarVouchers((int) $planoLivre->id, [$planoUserId], null, null, $userId);
check(count($codigos['criados']) === 1, 'gerou um voucher para o usuario', 1, count($codigos['criados']));
$codigo = (string) $pdo->query("SELECT code FROM vouchers WHERE user_id = {$planoUserId} ORDER BY id DESC LIMIT 1")->fetchColumn();
check(strlen($codigo) === 6 && ctype_alnum($codigo), 'codigo tem 6 caracteres alfanumericos (' . $codigo . ')');

$antes = (int) $pdo->query("SELECT DATEDIFF(expires_at, NOW()) FROM user_plans WHERE user_id = {$planoUserId} AND status = 'active'")->fetchColumn();
$resgate = \App\Services\PlanService::resgatar($planoUserId, $codigo, '127.0.0.1');
check($resgate['ok'] === true, 'resgate do proprio codigo funciona (' . $resgate['mensagem'] . ')');
$depois = (int) $pdo->query("SELECT DATEDIFF(expires_at, NOW()) FROM user_plans WHERE user_id = {$planoUserId} AND status = 'active'")->fetchColumn();
check($depois >= $antes + 59, 'voucher soma os dias ao prazo existente (' . $antes . ' -> ' . $depois . ')');
$usado = (string) $pdo->query("SELECT status FROM vouchers WHERE code = '{$codigo}'")->fetchColumn();
check($usado === 'used', 'codigo fica marcado como usado (' . $usado . ')');
$reuso = \App\Services\PlanService::resgatar($planoUserId, $codigo, '127.0.0.1');
check($reuso['ok'] === false, 'codigo usado nao pode ser resgatado de novo');
$curto = \App\Services\PlanService::resgatar($planoUserId, 'AB1', '127.0.0.1');
check($curto['ok'] === false, 'codigo com menos de 6 caracteres e recusado');

$configOriginal = \App\Services\PlanService::settings();
\App\Services\PlanService::salvarSettings([
    'free_plan_id'       => $configOriginal['free_plan_id'],
    'voucher_enabled'    => (int) $configOriginal['voucher_enabled'],
    'voucher_days'       => $configOriginal['voucher_days'],
    'voucher_valid_days' => $configOriginal['voucher_valid_days'],
    'lock_expired'       => 1,
]);
$pdo->prepare("UPDATE user_plans SET expires_at = DATE_SUB(NOW(), INTERVAL 1 DAY) WHERE user_id = ? AND status = 'active'")
    ->execute([$planoUserId]);
\App\Services\PlanService::limparCache();
$resumo = \App\Services\PlanService::resumo($planoUserId, false);
check($resumo['bloqueado'] === true, 'plano vencido trava o sistema (lock_expired ligado)');
check(\App\Services\PlanService::podeModulo($planoUserId, 'dashboard') === false, 'vencido nao acessa nenhum modulo');
$aindaVencido = \App\Services\PlanService::resumo($planoUserId, false);
check($aindaVencido['bloqueado'] === true, 'vencido nao recebe plano livre automatico (trava mantida)');
\App\Services\PlanService::salvarSettings([
    'free_plan_id'       => $configOriginal['free_plan_id'],
    'voucher_enabled'    => (int) $configOriginal['voucher_enabled'],
    'voucher_days'       => $configOriginal['voucher_days'],
    'voucher_valid_days' => $configOriginal['voucher_valid_days'],
    'lock_expired'       => (int) $configOriginal['lock_expired'],
]);
\App\Services\PlanService::limparCache();

$pdo->prepare("DELETE FROM voucher_redemptions WHERE user_id = ?")->execute([$planoUserId]);
$pdo->prepare("DELETE FROM vouchers WHERE user_id = ?")->execute([$planoUserId]);
$pdo->prepare("DELETE FROM user_plans WHERE user_id = ?")->execute([$planoUserId]);
$pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$planoUserId]);

echo "SMOKE TEST PASSOU\n";

} finally {
    $placeholders = implode(',', array_fill(0, count($accountIds), '?'));
    if ($accountIds) {
        $pdo->prepare("DELETE FROM account_movements WHERE account_id IN ({$placeholders})")->execute($accountIds);
        $pdo->prepare("DELETE FROM transactions WHERE account_id IN ({$placeholders})")->execute($accountIds);
        $pdo->prepare("DELETE FROM investments WHERE account_id IN ({$placeholders})")->execute($accountIds);
        $pdo->prepare("DELETE FROM recurring_transactions WHERE account_id IN ({$placeholders})")->execute($accountIds);
        $pdo->prepare("DELETE FROM accounts WHERE id IN ({$placeholders}) AND user_id = ?")->execute([...$accountIds, $userId]);
    }
}
