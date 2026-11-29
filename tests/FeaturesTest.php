<?php
/**
 * Testes das novidades de 28/11/2026: CEP com fallback, projecao de
 * investimentos, slug dos catalogos e endereco montado.
 * NAO precisam de banco de dados:
 *
 *   php tests/FeaturesTest.php
 */
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $path = __DIR__ . '/../app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    }
});

use App\Models\CostCenter;
use App\Models\Account;
use App\Models\ImportRule;
use App\Models\InvestmentType;
use App\Models\PaymentMethod;
use App\Core\Migrator;
use App\Core\Schema;
use App\Services\CepService;
use App\Services\InvestmentProjection;
use App\Support\Slug;

$falhas = 0;
$total = 0;

function check(bool $ok, string $mensagem, $esperado = null, $obtido = null): void
{
    global $falhas, $total;
    $total++;
    if ($ok) {
        echo "  OK  {$mensagem}\n";
        return;
    }
    $falhas++;
    echo "  FALHOU  {$mensagem}";
    if ($esperado !== null || $obtido !== null) {
        echo ' (esperado: ' . var_export($esperado, true) . ' / obtido: ' . var_export($obtido, true) . ')';
    }
    echo "\n";
}

function grupo(string $titulo): void
{
    echo "\n{$titulo}\n";
}

function quase(float $a, float $b, float $tolerancia = 0.02): bool
{
    return abs($a - $b) <= $tolerancia;
}

/* ------------------------------------------------------------------
 | CEP
 | ---------------------------------------------------------------- */
grupo('CEP: normalizacao e formatacao');
check(CepService::normalize('30130-010') === '30130010', 'remove a mascara do CEP');
check(CepService::normalize(' 30.130-010 ') === '30130010', 'aceita pontos e espacos');
check(CepService::normalize('3013001') === null, 'rejeita CEP com 7 digitos');
check(CepService::normalize('301300100') === null, 'rejeita CEP com 9 digitos');
check(CepService::normalize('') === null, 'rejeita vazio');
check(CepService::format('30130010') === '30130-010', 'formata 30130010 como 30130-010');
check(CepService::format('invalido') === '', 'formatacao de invalido fica vazia');

grupo('CEP: fallback entre provedores (sem rede)');
$cepTeste = '98765432';
$cache = __DIR__ . '/../storage/cache/cep/' . $cepTeste . '.json';
if (is_file($cache)) @unlink($cache);
$json = tempnam(sys_get_temp_dir(), 'cep') . '.json';
file_put_contents($json, json_encode([
    'cep' => '98765-432', 'logradouro' => 'Rua do Fallback', 'complemento' => '',
    'bairro' => 'Centro', 'localidade' => 'Belo Horizonte', 'uf' => 'MG',
], JSON_UNESCAPED_UNICODE));
$servico = new CepService([
    ['name' => 'Quebrado', 'url' => 'file:///tmp/nao-existe-' . $cepTeste . '-%s.json'],
    ['name' => 'Local', 'url' => 'file://' . $json],
]);
$resultado = $servico->lookup($cepTeste);
check($resultado !== null, 'consulta devolve resultado quando o 1o provedor falha');
check(($resultado['source'] ?? '') === 'Local', 'usa o 2o provedor da lista', 'Local', $resultado['source'] ?? null);
check(($resultado['city'] ?? '') === 'Belo Horizonte', 'cidade preenchida pelo fallback', 'Belo Horizonte', $resultado['city'] ?? null);
check(($resultado['state'] ?? '') === 'MG', 'UF preenchida pelo fallback', 'MG', $resultado['state'] ?? null);
check(($resultado['street'] ?? '') === 'Rua do Fallback', 'rua preenchida pelo fallback', 'Rua do Fallback', $resultado['street'] ?? null);
check($servico->failures() === ['Quebrado'], 'registra o provedor que falhou', ['Quebrado'], $servico->failures());
@unlink($json);
if (is_file($cache)) @unlink($cache);

grupo('CEP: todos os provedores indisponiveis');
$cepFalha = '98765431';
$cacheFalha = __DIR__ . '/../storage/cache/cep/' . $cepFalha . '.json';
if (is_file($cacheFalha)) @unlink($cacheFalha);
$servicoFalha = new CepService([
    ['name' => 'A', 'url' => 'file:///tmp/nao-existe-a-%s.json'],
    ['name' => 'B', 'url' => 'file:///tmp/nao-existe-b-%s.json'],
]);
check($servicoFalha->lookup($cepFalha) === null, 'devolve null quando todos falham');
check($servicoFalha->failures() === ['A', 'B'], 'lista todos os provedores tentados', ['A', 'B'], $servicoFalha->failures());
if (is_file($cacheFalha)) @unlink($cacheFalha);

/* ------------------------------------------------------------------
 | Projecao de investimentos
 | ---------------------------------------------------------------- */
grupo('Investimentos: estimativa mensal');
$cdb = (object) ['amount_invested' => 10000, 'interest_rate' => 110, 'benchmark_rate' => 10.65, 'rate_period' => 'annual', 'type_benchmark' => 'cdi'];
$est = InvestmentProjection::estimate($cdb);
check(quase($est['annual_rate'], 0.11715, 0.000001), 'CDB 110% do CDI rende 11,715% a.a.', 0.11715, $est['annual_rate']);
check(quase($est['monthly_amount'], 92.74, 0.02), 'CDB 110% do CDI estima R$ 92,74/mes', 92.74, $est['monthly_amount']);
check(str_contains($est['method'], '110% do CDI'), 'descricao mostra o percentual do CDI', '110% do CDI', $est['method']);

$prefixado = (object) ['amount_invested' => 10000, 'interest_rate' => 12, 'rate_period' => 'annual', 'type_benchmark' => 'prefixado'];
$est = InvestmentProjection::estimate($prefixado);
check(quase($est['annual_rate'], 0.12, 0.000001), 'Prefixado 12% a.a. usa a taxa cheia', 0.12, $est['annual_rate']);
check(quase($est['monthly_amount'], 94.89, 0.02), 'Prefixado 12% estima R$ 94,89/mes', 94.89, $est['monthly_amount']);

$mensal = (object) ['amount_invested' => 10000, 'interest_rate' => 1, 'rate_period' => 'monthly', 'type_benchmark' => 'prefixado'];
$est = InvestmentProjection::estimate($mensal);
check(quase($est['annual_rate'], 0.126825, 0.000001), 'Taxa de 1% ao mes equivale a 12,6825% a.a.', 0.126825, $est['annual_rate']);
check(quase($est['monthly_amount'], 100.00, 0.02), '1% ao mes em 10.000 estima R$ 100,00/mes', 100.00, $est['monthly_amount']);

$ipca = (object) ['amount_invested' => 10000, 'interest_rate' => 5, 'benchmark_rate' => 4.5, 'rate_period' => 'annual', 'type_benchmark' => 'ipca'];
$est = InvestmentProjection::estimate($ipca);
check(quase($est['annual_rate'], 0.09725, 0.000001), 'IPCA+5% com IPCA de 4,5% rende 9,725% a.a.', 0.09725, $est['annual_rate']);
check(quase($est['monthly_amount'], 77.64, 0.02), 'IPCA+5% estima R$ 77,64/mes', 77.64, $est['monthly_amount']);

$comRendimento = (object) ['amount_invested' => 10000, 'accumulated_return' => 1000, 'interest_rate' => 12, 'rate_period' => 'annual', 'type_benchmark' => 'prefixado'];
$est = InvestmentProjection::estimate($comRendimento);
check(quase($est['principal'], 11000, 0.01), 'patrimonio inclui rendimentos acumulados', 11000, $est['principal']);

$semTaxa = (object) ['amount_invested' => 10000, 'interest_rate' => null, 'benchmark_rate' => null, 'rate_period' => 'annual', 'type_benchmark' => 'none'];
$est = InvestmentProjection::estimate($semTaxa);
check($est['available'] === false, 'sem taxa nao inventa estimativa');
check(quase($est['monthly_amount'], 0.0, 0.001), 'sem taxa a estimativa fica zerada', 0.0, $est['monthly_amount']);

grupo('Investimentos: deteccao do indice');
check(InvestmentProjection::benchmarkOf(null, 'CDI', null) === 'cdi', 'benchmark CDI');
check(InvestmentProjection::benchmarkOf(null, null, 'IPCA+') === 'ipca', 'rate_type IPCA+');
check(InvestmentProjection::benchmarkOf('selic', null, null) === 'selic', 'tipo Selic');
check(InvestmentProjection::benchmarkOf(null, null, 'Prefixado 12%') === 'prefixado', 'rate_type prefixado');
check(InvestmentProjection::benchmarkOf(null, null, 'CDB') === 'none', 'sem indice reconhecido');
check(InvestmentType::benchmarkLabel('cdi') === 'CDI', 'rotulo do indice CDI');
check(InvestmentType::REFERENCE_RATES['cdi'] === 10.65, 'taxa de referencia do CDI', 10.65, InvestmentType::REFERENCE_RATES['cdi']);

/* ------------------------------------------------------------------
 | Catalogos e endereco
 | ---------------------------------------------------------------- */
grupo('Catalogos: slug e rotulos');
check(Slug::make('Débito em conta') === 'debito_em_conta', 'slug sem acento', 'debito_em_conta', Slug::make('Débito em conta'));
check(Slug::make('CDB 110%') === 'cdb_110', 'slug com numero', 'cdb_110', Slug::make('CDB 110%'));
check(Slug::make('!!!') === 'item', 'slug vazio usa fallback', 'item', Slug::make('!!!'));
check(Slug::unique('cdb', ['cdb', 'cdb_2']) === 'cdb_3', 'slug unico acrescenta sufixo', 'cdb_3', Slug::unique('cdb', ['cdb', 'cdb_2']));
check(PaymentMethod::labelFor('pix') === 'PIX', 'rotulo legado do PIX', 'PIX', PaymentMethod::labelFor('pix'));
check(PaymentMethod::labelFor('debito_conta') === 'DÉBITO EM CONTA', 'rotulo de slug novo', 'DÉBITO EM CONTA', PaymentMethod::labelFor('debito_conta'));
check(isset(PaymentMethod::LEGACY['debit']), 'mantem compatibilidade com o slug antigo debit');

grupo('Endereco montado a partir do CEP');
$endereco = CostCenter::composeAddress([
    'street' => 'Praça Sete de Setembro', 'address_number' => '1000', 'complement' => 'Sala 5',
    'neighborhood' => 'Centro', 'city' => 'Belo Horizonte', 'state' => 'mg',
]);
check($endereco === 'Praça Sete de Setembro, 1000 - Sala 5 — Centro, Belo Horizonte/MG', 'monta endereco completo', 'Praça Sete de Setembro, 1000 - Sala 5 — Centro, Belo Horizonte/MG', $endereco);
check(CostCenter::composeAddress(['street' => '', 'city' => '']) === null, 'endereco vazio vira null');
check(CostCenter::composeAddress(['street' => 'Rua A', 'city' => 'Recife', 'state' => 'pe']) === 'Rua A — Recife/PE', 'monta endereco sem numero/bairro', 'Rua A — Recife/PE', CostCenter::composeAddress(['street' => 'Rua A', 'city' => 'Recife', 'state' => 'pe']));

/* ------------------------------------------------------------------
 | Cartao de credito e memoria da importacao
 | ---------------------------------------------------------------- */
grupo('Cartao de credito');
check(Account::typeLabel('credit_card') === 'Cartão de crédito', 'rotulo do tipo cartao', 'Cartão de crédito', Account::typeLabel('credit_card'));
check(Account::cardBrandLabel('mastercard') === 'Mastercard', 'rotulo da bandeira', 'Mastercard', Account::cardBrandLabel('mastercard'));
check(Account::cardBrandLabel('inexistente') === '', 'bandeira desconhecida fica vazia');
$cartao = (object) ['current_balance' => '-47.80', 'credit_limit' => '5000.00', 'credit_available' => null];
check(quase(Account::cardUsed($cartao), 47.80, 0.001), 'fatura atual e o saldo invertido', 47.80, Account::cardUsed($cartao));
check(quase(Account::cardAvailable($cartao), 4952.20, 0.001), 'disponivel desconta a fatura', 4952.20, Account::cardAvailable($cartao));
$cartaoSemLimite = (object) ['current_balance' => '0.00', 'credit_limit' => null, 'credit_available' => null];
check(Account::cardAvailable($cartaoSemLimite) === null, 'sem limite nao calcula disponivel');

grupo('Memoria da importacao (import_rules)');
check(ImportRule::normalizePattern('EBW*Spotify - NuPay') === 'ebw spotify nupay', 'normaliza descricao do cartao', 'ebw spotify nupay', ImportRule::normalizePattern('EBW*Spotify - NuPay'));
check(ImportRule::normalizePattern('   ') === '', 'descricao vazia vira padrao vazio');
check(ImportRule::normalizePattern('UBER   *TRIP 123') === 'uber trip 123', 'colapsa espacos e pontuacao', 'uber trip 123', ImportRule::normalizePattern('UBER   *TRIP 123'));
check(ImportRule::normalizePattern('São Paulo') === 'sao paulo', 'remove acento do padrao', 'sao paulo', ImportRule::normalizePattern('São Paulo'));

/* ------------------------------------------------------------------
 | Atualizacao automatica do banco
 | ---------------------------------------------------------------- */
grupo('Atualizacao automatica do banco');
check(class_exists(Migrator::class), 'existe o motor de migrations (App\Core\Migrator)');
check(method_exists(Migrator::class, 'autoApply'), 'Migrator::autoApply existe');
check(method_exists(Migrator::class, 'applyPending'), 'Migrator::applyPending existe');
check(method_exists(Migrator::class, 'pendingSql'), 'Migrator::pendingSql existe');
check(Schema::version() === '0012', 'versao de schema esperada pelo codigo', '0012', Schema::version());
check(method_exists(Schema::class, 'boot'), 'Schema::boot existe');
check(method_exists(Schema::class, 'markBootCache'), 'Schema::markBootCache existe');

$index = (string) file_get_contents(__DIR__ . '/../public/index.php');
check(str_contains($index, 'Schema::boot()'), 'o front controller chama Schema::boot()');

$envExample = (string) file_get_contents(__DIR__ . '/../.env.example');
check(str_contains($envExample, 'AUTO_MIGRATE=true'), 'AUTO_MIGRATE documentado no .env.example');
check(str_contains($envExample, 'AUTO_MIGRATE=false'), 'AUTO_MIGRATE=false documentado para desligar');

$atualizador = (string) file_get_contents(__DIR__ . '/../public/_atualizar.php');
check(str_contains($atualizador, "isset(\$_GET['sql'])"), 'atualizador baixa o SQL pendente (?sql=1)');
check(str_contains($atualizador, 'Atualização automática'), 'atualizador mostra o estado da automacao');
check(str_contains($atualizador, "'0009_credit_cards.sql' => ["), 'atualizador conhece a migration 0009');
check(str_contains($atualizador, "'0010_card_invoice_payments.sql' => ["), 'atualizador conhece a migration 0010');
check(str_contains($atualizador, "'0011_onboarding_manual.sql' => ["), 'atualizador conhece a migration 0011');
check(str_contains($atualizador, "'0012_investment_currency_brokers.sql' => ["), 'atualizador conhece a migration 0012');

grupo('SQL avulso da 0009 (para phpMyAdmin)');
$sqlAvulso = __DIR__ . '/../database/sql/atualizar_0009_cartao.sql';
check(is_file($sqlAvulso), 'arquivo database/sql/atualizar_0009_cartao.sql existe');
$conteudoSql = is_file($sqlAvulso) ? (string) file_get_contents($sqlAvulso) : '';
foreach (['credit_limit', 'credit_available', 'card_last4', 'card_brand', 'invoice_due_day', 'CREATE TABLE IF NOT EXISTS `import_rules`'] as $pedaco) {
    check(str_contains($conteudoSql, $pedaco), 'SQL avulso contem ' . $pedaco);
}
check(substr_count($conteudoSql, 'PREPARE stmt FROM @sql') === 6, 'SQL avulso protege as 6 estruturas com PREPARE', 6, substr_count($conteudoSql, 'PREPARE stmt FROM @sql'));
check(str_contains($conteudoSql, 'information_schema.COLUMNS'), 'SQL avulso confere o information_schema antes de alterar');
check(str_contains($conteudoSql, 'estruturas_0009'), 'SQL avulso termina com a consulta de conferencia');
check(Migrator::pendingSql() === '' || str_contains(Migrator::pendingSql(), 'SOMASE'), 'pendingSql devolve vazio ou o SQL das pendencias');

/* ------------------------------------------------------------------
 | Fatura do cartao: pagamento total, parcial e rateio entre contas
 | ---------------------------------------------------------------- */
grupo('Fatura do cartao (pagamento total, parcial e rateio)');
check(class_exists(\App\Models\CardInvoice::class), 'existe o modelo App\Models\CardInvoice');
foreach (['openItems', 'openTotal', 'openByCard', 'paidTotal', 'history', 'pay'] as $metodo) {
    check(method_exists(\App\Models\CardInvoice::class, $metodo), 'CardInvoice::' . $metodo . ' existe');
}
$migracao = __DIR__ . '/../database/migrations/0010_card_invoice_payments.sql';
check(is_file($migracao), 'migration 0010_card_invoice_payments.sql existe');
$conteudoMigracao = is_file($migracao) ? (string) file_get_contents($migracao) : '';
foreach (['card_invoice_payments', 'card_invoice_payment_items', 'card_invoice_payment_sources', 'idx_transactions_card_invoice'] as $pedaco) {
    check(str_contains($conteudoMigracao, $pedaco), 'migration 0010 cria ' . $pedaco);
}
check(str_contains($conteudoMigracao, 'BIGINT UNSIGNED'), 'migration 0010 usa BIGINT no transaction_id (igual a transactions.id)');
check(str_contains($conteudoMigracao, 'IF NOT EXISTS'), 'migration 0010 e idempotente (IF NOT EXISTS)');
$sqlFatura = __DIR__ . '/../database/sql/atualizar_0010_fatura_cartao.sql';
check(is_file($sqlFatura), 'arquivo database/sql/atualizar_0010_fatura_cartao.sql existe');
$conteudoFatura = is_file($sqlFatura) ? (string) file_get_contents($sqlFatura) : '';
foreach (['card_invoice_payments', 'card_invoice_payment_items', 'card_invoice_payment_sources', 'idx_transactions_card_invoice', "SET t.status = 'pending'"] as $pedaco) {
    check(str_contains($conteudoFatura, $pedaco), 'SQL avulso da 0010 contem ' . $pedaco);
}
check(str_contains($conteudoFatura, 'tabelas_0010'), 'SQL avulso da 0010 termina com a conferencia');
check(str_contains($conteudoFatura, 'NOT EXISTS (SELECT 1 FROM `card_invoice_payment_items`'), 'SQL avulso nao mexe em compra ja abatida por pagamento');
$rotas = (string) file_get_contents(__DIR__ . '/../routes/web.php');
check(str_contains($rotas, "/cartoes/{id}/fatura"), 'rota GET /cartoes/{id}/fatura registrada');
check(str_contains($rotas, "/cartoes/{id}/fatura/pagar"), 'rota POST /cartoes/{id}/fatura/pagar registrada');
check(class_exists(\App\Controllers\CardInvoiceController::class), 'existe o CardInvoiceController');
check(is_file(__DIR__ . '/../app/Views/transactions/card_invoice.php'), 'tela da fatura existe');
$jsFatura = (string) file_get_contents(__DIR__ . '/../public/assets/js/card-invoice.js');
foreach (['data-invoice-mode', 'allocations[', 'data-invoice-allocated'] as $pedaco) {
    check(str_contains($jsFatura, $pedaco), 'JS da fatura trata ' . $pedaco);
}
$css = (string) file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check(str_contains($css, '.invoice-summary'), 'CSS da fatura presente (invoice-summary)');
$importador = (string) file_get_contents(__DIR__ . '/../app/Controllers/ImportController.php');
check(str_contains($importador, "? 'pending'"), 'importacao de cartao grava status pendente');
check(str_contains($importador, "? null : \$data"), 'importacao de cartao nao grava data de pagamento');
check(str_contains($importador, "'-7 days'"), 'vencimento da fatura respeita o fechamento (7 dias antes)');
$indexTxs = (string) file_get_contents(__DIR__ . '/../app/Views/transactions/index.php');
check(str_contains($indexTxs, 'pay-card'), 'lista de lancamentos tem o link Pagar fatura para cartao');
$modeloTx = (string) file_get_contents(__DIR__ . '/../app/Models/Transaction.php');
check(substr_count($modeloTx, 'a.account_type AS account_type') >= 3, 'consultas de lancamento trazem o tipo da conta', 3, substr_count($modeloTx, 'a.account_type AS account_type'));


/* ------------------------------------------------------------------
 | Manual do sistema e primeiros passos (0011)
 | ---------------------------------------------------------------- */
grupo('Manual do sistema');
$manual = __DIR__ . '/../docs/MANUAL.md';
check(is_file($manual), 'docs/MANUAL.md existe');
$textoManual = is_file($manual) ? (string) file_get_contents($manual) : '';
foreach (['## 1. Primeiros passos', '## 2. Contas', '## 3. Lançamentos', '## 4. Cartão de crédito e fatura',
          '## 5. Importação em lote', '## 8. Relatórios', '## 12. Histórico de versões', '## 13. Como manter este manual'] as $secao) {
    check(str_contains($textoManual, $secao), 'manual tem a secao "' . $secao . '"');
}
check(str_contains($textoManual, '**0011**'), 'historico do manual cita a versao 0011');
check(str_contains($textoManual, '**' . Schema::version() . '**'), 'manual cita a versao atual do schema', Schema::version());
check(str_contains($textoManual, 'Data de nascimento'), 'manual explica a data de nascimento digitada');
check(str_contains($textoManual, 'dd/mm/aaaa'), 'manual mostra o formato dd/mm/aaaa');
check(substr_count($textoManual, '|') > 10, 'manual usa tabelas markdown', true, substr_count($textoManual, '|'));

$htmlManual = \App\Support\Markdown::toHtml($textoManual);
check(str_contains($htmlManual, '<h1 id="manual-do-somase">'), 'Markdown gera o h1 com ancora');
check(str_contains($htmlManual, '<h2 id="lancamentos">'), 'ancora ignora o numero da secao', 'lancamentos');
check(str_contains($htmlManual, '<table>'), 'Markdown gera tabela');
check(str_contains($htmlManual, '<th>'), 'tabela tem cabecalho');
check(str_contains($htmlManual, '<ol>') && str_contains($htmlManual, '<li>'), 'Markdown gera lista numerada');
check(substr_count($htmlManual, '<ol>') < 20, 'listas numeradas nao se repetem a cada item', true, substr_count($htmlManual, '<ol>'));
check(!str_contains($htmlManual, '<script'), 'Markdown nao injeta script do arquivo');
check(str_contains($htmlManual, '<blockquote>'), 'Markdown gera citacao');
$tocManual = \App\Support\Markdown::toc($textoManual);
check(count($tocManual) >= 18, 'indice do manual tem as secoes', '>=18', count($tocManual));
check(($tocManual[0]['id'] ?? '') === 'primeiros-passos', 'primeiro item do indice aponta para primeiros-passos', 'primeiros-passos', $tocManual[0]['id'] ?? null);
check(\App\Support\Markdown::slug('3. Lançamentos') === 'lancamentos', 'slug remove numeracao', 'lancamentos', \App\Support\Markdown::slug('3. Lançamentos'));
check(\App\Support\Markdown::slug('Pagar a fatura') === 'pagar-a-fatura', 'slug sem acento e com hifen', 'pagar-a-fatura', \App\Support\Markdown::slug('Pagar a fatura'));

check(class_exists(\App\Controllers\ManualController::class), 'existe o ManualController');
check(is_file(__DIR__ . '/../app/Views/manual/index.php'), 'tela do manual existe');
check(str_contains($rotas, "Router::get('/manual'"), 'rota GET /manual registrada');
$viewManual = (string) file_get_contents(__DIR__ . '/../app/Views/manual/index.php');
check(str_contains($viewManual, 'manual-toc'), 'tela do manual tem indice lateral');
check(str_contains($viewManual, 'data-print-manual'), 'tela do manual tem botao de imprimir');
$header = (string) file_get_contents(__DIR__ . '/../app/Views/layout/app_header.php');
check(str_contains($header, 'href="/manual"'), 'menu tem o link do manual');
check(strpos($header, 'href="/manual"') > strpos($header, '/suporte'), 'manual aparece depois de Suporte tecnico');

grupo('Primeiros passos (onboarding)');
check(class_exists(\App\Models\Onboarding::class), 'existe o modelo App\Models\Onboarding');
foreach (['status', 'dismiss', 'reopen', 'dispensado'] as $metodo) {
    check(method_exists(\App\Models\Onboarding::class, $metodo), 'Onboarding::' . $metodo . ' existe');
}
check(is_file(__DIR__ . '/../app/Views/dashboard/onboarding.php'), 'card de primeiros passos existe');
$viewOnboarding = (string) file_get_contents(__DIR__ . '/../app/Views/dashboard/onboarding.php');
check(str_contains($viewOnboarding, '/boas-vindas/dispensar'), 'card tem botao de esconder');
check(str_contains($viewOnboarding, 'href="/manual"'), 'card aponta para o manual');
$dashView = (string) file_get_contents(__DIR__ . '/../app/Views/dashboard/index.php');
check(str_contains($dashView, "onboarding.php"), 'painel inclui o card de primeiros passos');
$dashController = (string) file_get_contents(__DIR__ . '/../app/Controllers/DashboardController.php');
check(str_contains($dashController, "'onboarding'"), 'painel passa os dados do onboarding');
check(str_contains($rotas, "/boas-vindas/dispensar"), 'rota POST /boas-vindas/dispensar registrada');
check(str_contains($rotas, "/boas-vindas/reabrir"), 'rota POST /boas-vindas/reabrir registrada');
$migracao0011 = __DIR__ . '/../database/migrations/0011_onboarding_manual.sql';
check(is_file($migracao0011), 'migration 0011 existe');
$conteudo0011 = is_file($migracao0011) ? (string) file_get_contents($migracao0011) : '';
check(str_contains($conteudo0011, 'onboarding_dismissed_at'), 'migration 0011 cria onboarding_dismissed_at');
check(str_contains($conteudo0011, 'information_schema.COLUMNS'), 'migration 0011 confere antes de alterar');
check(str_contains($conteudo0011, 'PREPARE stmt FROM @sql'), 'migration 0011 e idempotente');
$sql0011 = __DIR__ . '/../database/sql/atualizar_0011_primeiros_passos.sql';
check(is_file($sql0011), 'SQL avulso da 0011 existe');
$conteudoSql0011 = is_file($sql0011) ? (string) file_get_contents($sql0011) : '';
check(str_contains($conteudoSql0011, 'onboarding_dismissed_at'), 'SQL avulso da 0011 cria a coluna');
check(str_contains($conteudoSql0011, 'coluna_0011'), 'SQL avulso da 0011 termina com a conferencia');

grupo('Data de nascimento digitada');
$registro = (string) file_get_contents(__DIR__ . '/../app/Views/auth/register.php');
check(str_contains($registro, 'data-date-mask'), 'cadastro usa mascara de data');
check(str_contains($registro, 'placeholder="dd/mm/aaaa"'), 'cadastro mostra o exemplo dd/mm/aaaa');
check(str_contains($registro, 'inputmode="numeric"'), 'cadastro abre o teclado numerico no celular');
check(!str_contains($registro, 'type="date"'), 'cadastro nao usa mais o seletor de data');
$completar = (string) file_get_contents(__DIR__ . '/../app/Views/auth/complete.php');
check(str_contains($completar, 'data-date-mask'), 'completar cadastro usa a mascara');
$js = (string) file_get_contents(__DIR__ . '/../public/assets/js/app.js');
check(str_contains($js, 'initDateMasks'), 'JS tem initDateMasks');
check(str_contains($js, 'data-date-mask'), 'JS liga a mascara pelo atributo');
check(str_contains($js, 'dd/mm/aaaa'), 'JS avisa o formato dd/mm/aaaa');
$controlador = (string) file_get_contents(__DIR__ . '/../app/Controllers/RegisterController.php');
check(str_contains($controlador, 'normalizeBirthDate'), 'controller normaliza a data digitada');
check(substr_count($controlador, 'normalizeBirthDate(') >= 3, 'normalizacao usada no cadastro e no completar', 3, substr_count($controlador, 'normalizeBirthDate('));
check(str_contains($controlador, 'checkdate'), 'controller valida a data com checkdate');

grupo('Moeda do investimento, corretoras e cotação ao vivo');
$migracao0012 = __DIR__ . '/../database/migrations/0012_investment_currency_brokers.sql';
check(is_file($migracao0012), 'migration 0012 existe');
$conteudo0012 = is_file($migracao0012) ? (string) file_get_contents($migracao0012) : '';
foreach (['currency', 'broker', 'is_foreign', 'live_quote', 'asset_symbol', 'quote_rate', 'balance_original'] as $coluna) {
    check(str_contains($conteudo0012, "`$coluna`"), "migration 0012 cria accounts.$coluna");
}
check(str_contains($conteudo0012, 'CREATE TABLE IF NOT EXISTS `exchange_rates`'), 'migration 0012 cria exchange_rates');
check(str_contains($conteudo0012, 'CREATE TABLE IF NOT EXISTS `investment_catalog`'), 'migration 0012 cria investment_catalog');
check(str_contains($conteudo0012, 'information_schema.COLUMNS'), 'migration 0012 confere antes de alterar');
check(str_contains($conteudo0012, 'PREPARE stmt FROM @sql'), 'migration 0012 e idempotente');
$sql0012 = __DIR__ . '/../database/sql/atualizar_0012_moedas_corretoras.sql';
check(is_file($sql0012), 'SQL avulso da 0012 existe');
$conteudoSql0012 = is_file($sql0012) ? (string) file_get_contents($sql0012) : '';
check(str_contains($conteudoSql0012, 'balance_original'), 'SQL avulso da 0012 cria as colunas de moeda');
check(str_contains($conteudoSql0012, 'colunas_0012'), 'SQL avulso da 0012 termina com a conferencia');

$currency = (string) file_get_contents(__DIR__ . '/../app/Models/Currency.php');
foreach (['BRL', 'USD', 'EUR', 'CRYPTO'] as $moeda) {
    check(str_contains($currency, "'$moeda'"), "Currency conhece a moeda $moeda");
}
check(str_contains($currency, 'needsQuote'), 'Currency diz quando precisa de cotacao');
$broker = (string) file_get_contents(__DIR__ . '/../app/Models/Broker.php');
check(str_contains($broker, 'Nomad'), 'Broker lista a Nomad');
check(str_contains($broker, 'XP'), 'Broker lista a XP');
check(str_contains($broker, 'isForeign'), 'Broker identifica corretora internacional');
$quote = (string) file_get_contents(__DIR__ . '/../app/Services/QuoteService.php');
check(str_contains($quote, 'economia.awesomeapi.com.br'), 'QuoteService usa a AwesomeAPI');
check(str_contains($quote, 'open.er-api.com'), 'QuoteService tem fallback de dolar e euro');
check(str_contains($quote, 'api.coingecko.com'), 'QuoteService tem fallback de cripto');
check(str_contains($quote, 'public const TTL = 900'), 'cotacao e renovada a cada 15 minutos');
check(str_contains($quote, 'public function ensureFresh'), 'QuoteService tem ensureFresh');
check(str_contains($quote, 'public function convert'), 'QuoteService converte valores');
$catalogo = (string) file_get_contents(__DIR__ . '/../app/Services/MarketCatalogService.php');
check(str_contains($catalogo, 'brapi.dev/api/quote/list'), 'catalogo sincroniza a B3 pela brapi');
check(str_contains($catalogo, 'coins/markets'), 'catalogo sincroniza cripto pela CoinGecko');
check(str_contains($catalogo, 'public function search'), 'catalogo tem busca de ativos');
check(str_contains($catalogo, 'public function popular'), 'catalogo lista ativos para o autocomplete');
$http = (string) file_get_contents(__DIR__ . '/../app/Support/HttpClient.php');
check(str_contains($http, 'curl_init'), 'HttpClient usa cURL');
check(str_contains($http, 'file_get_contents'), 'HttpClient tem plano B sem cURL');

check(str_contains($rotas, "'/cotacoes', 'QuoteController@rates'"), 'rota GET /api/cotacoes registrada');
check(str_contains($rotas, "'/investimentos', 'QuoteController@search'"), 'rota GET /api/investimentos registrada');
check(str_contains($rotas, '/cotacoes/atualizar'), 'rota POST /cotacoes/atualizar registrada');
check(str_contains($rotas, '/investimentos/catalogo/sincronizar'), 'rota de sincronizar catalogo registrada');
$contaForm = (string) file_get_contents(__DIR__ . '/../app/Views/accounts/form.php');
check(str_contains($contaForm, 'name="currency"'), 'formulario de conta tem selecao de moeda');
check(str_contains($contaForm, 'name="broker"'), 'formulario de conta tem corretora');
check(str_contains($contaForm, 'name="is_foreign"'), 'formulario de conta marca investimento no exterior');
check(str_contains($contaForm, 'name="live_quote"'), 'formulario de conta marca cotacao em tempo real');
check(str_contains($contaForm, 'name="asset_symbol"'), 'formulario de conta pede o codigo do ativo');
check(str_contains($contaForm, 'data-money'), 'saldo inicial usa mascara de centavos');
$contaController = (string) file_get_contents(__DIR__ . '/../app/Controllers/AccountController.php');
check(str_contains($contaController, 'currencyFields'), 'controller valida os campos de moeda');
check(str_contains($contaController, 'balance_original'), 'controller guarda o saldo na moeda de origem');
check(str_contains($contaController, 'ensureFresh'), 'listagem de contas atualiza a cotacao');
$invService = (string) file_get_contents(__DIR__ . '/../app/Services/InvestmentService.php');
check(str_contains($invService, 'Currency::needsQuote'), 'aplicacao converte valor quando a conta e em outra moeda');
check(str_contains($invService, 'original_amount'), 'aplicacao guarda o valor original');
$invView = (string) file_get_contents(__DIR__ . '/../app/Views/investments/index.php');
check(str_contains($invView, 'Valor de hoje'), 'lista de investimentos mostra o valor de hoje');
check(str_contains($invView, 'Atualizar cotação'), 'lista de investimentos tem botao de atualizar cotacao');
$jsNovo = (string) file_get_contents(__DIR__ . '/../public/assets/js/app.js');
check(str_contains($jsNovo, 'initMoneyInputs'), 'JS tem a mascara de centavos');
check(str_contains($jsNovo, 'data-money'), 'JS liga a mascara pelo atributo data-money');
check(str_contains($jsNovo, 'initCurrencyFields'), 'JS tem o comportamento dos campos de moeda');
check(str_contains($jsNovo, '/api/cotacoes'), 'JS consulta a cotacao');
$cssNovo = (string) file_get_contents(__DIR__ . '/../public/assets/css/currency.css');
check(str_contains($cssNovo, '.currency-chip'), 'CSS tem os chips de moeda');
check(str_contains($cssNovo, '.asset-suggestions'), 'CSS tem a lista de sugestoes de ativos');

/* ------------------------------------------------------------------
 | Resultado
 | ---------------------------------------------------------------- */
echo "\n" . str_repeat('-', 60) . "\n";
echo "{$total} verificacoes, {$falhas} falha(s)\n";
exit($falhas === 0 ? 0 : 1);
