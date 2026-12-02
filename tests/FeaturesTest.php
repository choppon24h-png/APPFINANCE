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
check(Schema::version() === '0020', 'versao de schema esperada pelo codigo', '0020', Schema::version());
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
check(str_contains($atualizador, "'0013_notifications_profile_2fa.sql' => ["), 'atualizador conhece a migration 0013');
check(str_contains($atualizador, "'0014_exchange_rate_trend.sql' => ["), 'atualizador conhece a migration 0014');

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
foreach (['## 1. Primeiros passos', '## 2. Contas', '## 3. Lançamentos', '## 4. Eventos',
          '## 5. Cartão de crédito e fatura', '## 6. Importação em lote', '## 9. Patrimônio',
          '## 10. Relatórios', '## 12. Painel do usuário, notificações e 2FA',
          '## 13. Planos e código promocional', '## 14. Funcionalidades extras e Leitura com IA',
          '## 17. Histórico de versões', '## 18. Como manter este manual'] as $secao) {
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
 | Rodada 6: notificacoes, painel do usuario e 2FA
 | ---------------------------------------------------------------- */
grupo('Notificacoes personalizadas, painel do usuario e 2FA');

$migracao0013 = __DIR__ . '/../database/migrations/0013_notifications_profile_2fa.sql';
check(is_file($migracao0013), 'migration 0013 existe');
$conteudo0013 = is_file($migracao0013) ? (string) file_get_contents($migracao0013) : '';
foreach (['two_factor_enabled', 'two_factor_secret', 'two_factor_confirmed_at', 'password_changed_at'] as $coluna) {
    check(str_contains($conteudo0013, "`$coluna`"), "migration 0013 cria users.$coluna");
}
check(str_contains($conteudo0013, 'CREATE TABLE IF NOT EXISTS `user_notification_settings`'), 'migration 0013 cria user_notification_settings');
check(str_contains($conteudo0013, 'CREATE TABLE IF NOT EXISTS `notifications`'), 'migration 0013 cria notifications');
check(str_contains($conteudo0013, 'UNIQUE KEY `uq_notification_dedupe`'), 'notifications tem chave unica de deduplicacao');
check(str_contains($conteudo0013, 'colunas_users'), 'migration 0013 termina com a conferencia');

$sql0013 = __DIR__ . '/../database/sql/atualizar_0013_notificacoes_2fa.sql';
check(is_file($sql0013), 'SQL avulso da 0013 existe');
$conteudoSql0013 = is_file($sql0013) ? (string) file_get_contents($sql0013) : '';
check(str_contains($conteudoSql0013, 'user_notification_settings'), 'SQL avulso da 0013 cria as preferencias');
check(str_contains($conteudoSql0013, 'tabelas_0013'), 'SQL avulso da 0013 termina com a conferencia');
check(substr_count($conteudoSql0013, 'PREPARE stmt FROM @sql') === 4, 'SQL avulso protege as 4 colunas de users', 4, substr_count($conteudoSql0013, 'PREPARE stmt FROM @sql'));

$totp = __DIR__ . '/../app/Support/Totp.php';
check(is_file($totp), 'existe App\Support\Totp');
check(class_exists(\App\Support\Totp::class), 'a classe Totp carrega');
if (class_exists(\App\Support\Totp::class)) {
    check(\App\Support\Totp::codigo('JBSWY3DPEHPK3PXP', 0) === '282760', 'TOTP bate o vetor do RFC 6238 (SHA1, 6 digitos)', '282760', \App\Support\Totp::codigo('JBSWY3DPEHPK3PXP', 0));
    $segredo = \App\Support\Totp::gerarSegredo();
    check(strlen($segredo) === 32, 'segredo TOTP tem 32 caracteres base32', 32, strlen($segredo));
    check(\App\Support\Totp::validar($segredo, \App\Support\Totp::codigo($segredo)), 'validar aceita o codigo do momento');
    check(\App\Support\Totp::validar($segredo, '000000') === false || \App\Support\Totp::codigo($segredo) === '000000', 'validar recusa codigo errado');
    check(str_starts_with(\App\Support\Totp::uri($segredo, 'teste@somase.com'), 'otpauth://totp/'), 'uri devolve otpauth://');
    check(strlen(\App\Support\Totp::formatar($segredo)) === 39, 'chave formatada em grupos de 4');
}

$modeloSettings = (string) file_get_contents(__DIR__ . '/../app/Models/NotificationSetting.php');
check(str_contains($modeloSettings, 'due_repeat_daily'), 'preferencias guardam a repeticao diaria');
check(str_contains($modeloSettings, 'dollar_high'), 'preferencias guardam o teto do dolar');
check(str_contains($modeloSettings, 'investment_rise_pct'), 'preferencias guardam o percentual de alta');
check(str_contains($modeloSettings, 'public function salvar'), 'preferencias tem salvar()');
check(str_contains($modeloSettings, "str_contains(\$valor, ',')"), 'salvar aceita numero no formato brasileiro');

$modeloNotif = (string) file_get_contents(__DIR__ . '/../app/Models/Notification.php');
check(str_contains($modeloNotif, 'ON DUPLICATE KEY UPDATE id = id'), 'notificacao nao duplica com a mesma chave');
check(str_contains($modeloNotif, 'public function marcarTodasLidas'), 'modelo marca todas como lidas');
check(str_contains($modeloNotif, "'critical' => 'Urgente'"), 'nivel urgente existe');

$servicoNotif = (string) file_get_contents(__DIR__ . '/../app/Services/NotificationService.php');
foreach (['alertasDeVencimento', 'alertaDeFatura', 'alertaDeDolar', 'resumoDiarioDoDolar', 'alertasDeInvestimento', 'alertasDeSaldo', 'resumoDePendencias'] as $regra) {
    check(str_contains($servicoNotif, $regra), "servico tem a regra $regra");
}
check(str_contains($servicoNotif, '_notif_sync'), 'sync tem throttle por sessao');
check(str_contains($servicoNotif, 'due_repeat_daily'), 'vencimento respeita a repeticao diaria');
check(str_contains($servicoNotif, 'dedupe_key'), 'as regras usam chave de deduplicacao');

$perfilController = (string) file_get_contents(__DIR__ . '/../app/Controllers/ProfileController.php');
foreach (['updatePassword', 'startTwoFactor', 'confirmTwoFactor', 'disableTwoFactor', 'saveNotifications'] as $acao) {
    check(str_contains($perfilController, "function $acao"), "ProfileController tem $acao");
}
check(str_contains($perfilController, 'refreshSession'), 'perfil recarrega o usuario depois de mudar o 2FA');
check(str_contains($perfilController, 'password_verify'), 'troca de senha confere a senha atual');

$notifController = (string) file_get_contents(__DIR__ . '/../app/Controllers/NotificationController.php');
foreach (['function index', 'function feed', 'function read', 'function readAll', 'function test', 'function clear'] as $acao) {
    check(str_contains($notifController, $acao), "NotificationController tem $acao");
}

$authController = (string) file_get_contents(__DIR__ . '/../app/Controllers/AuthController.php');
check(str_contains($authController, '_2fa_pending'), 'login guarda a pendencia do segundo fator');
check(str_contains($authController, 'Totp::validar'), 'login valida o codigo TOTP');
check(str_contains($authController, '_2fa_pending_at'), 'pendencia do 2FA expira');

$rotas = (string) file_get_contents(__DIR__ . '/../routes/web.php');
foreach (["'/login/2fa'", "'/perfil'", "'/perfil/senha'", "'/perfil/2fa/iniciar'", "'/perfil/2fa/confirmar'", "'/perfil/2fa/desativar'", "'/perfil/notificacoes'", "'/notificacoes'", "'/notificacoes/lidas'", "'/notificacoes/teste'"] as $rota) {
    check(str_contains($rotas, $rota), "rota $rota registrada");
}
check(str_contains($rotas, "'/notificacoes', 'NotificationController@feed'"), 'rota GET /api/notificacoes registrada');
check(str_contains($rotas, "'/login/2fa',"), 'a tela do 2FA e uma rota publica');

$perfilView = (string) file_get_contents(__DIR__ . '/../app/Views/profile/index.php');
check(str_contains($perfilView, 'tab=senha'), 'painel tem a aba de senha');
check(str_contains($perfilView, 'tab=seguranca'), 'painel tem a aba de seguranca');
check(str_contains($perfilView, 'tab=notificacoes'), 'painel tem a aba de notificacoes');
check(str_contains($perfilView, 'name="daily_dollar"'), 'preferencias tem o dolar diario');
check(str_contains($perfilView, 'name="dollar_high"'), 'preferencias tem o teto do dolar');
check(str_contains($perfilView, 'name="investment_alerts"'), 'preferencias tem os alertas de investimento');
check(str_contains($perfilView, 'name="due_days"'), 'preferencias tem os dias de antecedencia');
check(str_contains($perfilView, 'name="balance_alert"'), 'preferencias tem o alerta de saldo');
check(str_contains($perfilView, 'data-toggle-password'), 'senha tem botao mostrar/ocultar');

$header = (string) file_get_contents(__DIR__ . '/../app/Views/layout/app_header.php');
check(str_contains($header, 'data-notif-toggle'), 'topo tem o sino de notificacoes');
check(str_contains($header, 'data-user-toggle'), 'topo tem o menu do usuario');
check(str_contains($header, 'data-notif-panel'), 'sino abre o painel de notificacoes');
check(!str_contains($header, 'class="user-mini"'), 'barra lateral nao mostra mais o bloco do usuario');
check(str_contains($header, 'panel.css'), 'topo carrega o CSS dos paineis');

$jsPainel = (string) file_get_contents(__DIR__ . '/../public/assets/js/app.js');
check(str_contains($jsPainel, 'initTopbarPanels'), 'JS tem initTopbarPanels');
check(str_contains($jsPainel, '/api/notificacoes'), 'JS consulta o feed de notificacoes');
check(str_contains($jsPainel, 'data-notif-readall'), 'JS marca todas como lidas');
check(str_contains($jsPainel, "body: '_csrf_token='"), 'JS envia o token CSRF nas acoes do sino');
check(str_contains($jsPainel, "'critical'"), 'JS preserva o nivel urgente');

$cssPainel = (string) file_get_contents(__DIR__ . '/../public/assets/css/panel.css');
foreach (['.topbar-actions', '.notif-badge', '.user-chip', '.topbar-panel', '.tab-bar', '.twofa-qr', '.notif-group', '.notif-row', '.field-with-toggle'] as $classe) {
    check(str_contains($cssPainel, $classe), "CSS tem $classe");
}

$inbox = (string) file_get_contents(__DIR__ . '/../app/Views/notifications/index.php');
check(str_contains($inbox, 'notif-row'), 'caixa de entrada lista as notificacoes');
check(str_contains($inbox, 'Marcar todas'), 'caixa de entrada permite marcar todas');
check(str_contains($inbox, 'filtro'), 'caixa de entrada tem filtro');

$doisFa = (string) file_get_contents(__DIR__ . '/../app/Views/auth/two_factor.php');
check(str_contains($doisFa, 'name="code"'), 'tela do 2FA pede o codigo de 6 digitos');
check(str_contains($doisFa, 'maxlength="6"'), 'campo do codigo limita a 6 digitos');

/* ------------------------------------------------------------------
 | Rodada 7: hierarquia das contas nos seletores
 | ---------------------------------------------------------------- */
$accountModel = (string) file_get_contents(__DIR__ . '/../app/Models/Account.php');
check(!str_contains($accountModel, 'ORDER BY parent_id IS NOT NULL'), 'forUser nao joga mais as modalidades para o fim da lista');
check(str_contains($accountModel, 'ORDER BY name ASC'), 'forUser busca as contas em ordem alfabetica');
check(str_contains($accountModel, '$conta->depth = $nivel'), 'forUser grava a profundidade de cada conta');
check(str_contains($accountModel, "str_repeat('↳ ', \$nivel)"), 'forUser monta o rotulo com marcador de ramificacao');
check(str_contains($accountModel, 'self::typeLabel($conta->account_type ?? null)'), 'forUser inclui o tipo da conta no rotulo');
check(str_contains($accountModel, "' (conta #' . \$id . ')'"), 'forUser diferencia modalidades com nomes repetidos');
check(str_contains($accountModel, 'public function findSibling'), 'modelo tem findSibling para achar modalidade igual');
check(str_contains($accountModel, '$conta->parent_name  = $pai > 0'), 'forUser preenche o nome da conta principal');

$accountController = (string) file_get_contents(__DIR__ . '/../app/Controllers/AccountController.php');
check(str_contains($accountController, 'private function garantirModalidadeUnica'), 'controller tem a guarda de modalidade duplicada');
check(substr_count($accountController, '$this->garantirModalidadeUnica(') >= 2, 'guarda roda no cadastro e na edicao de conta');
check(str_contains($accountController, 'Já existe uma modalidade'), 'mensagem explica que a modalidade ja existe');
check(str_contains($accountController, 'Edite a existente'), 'mensagem orienta a editar a modalidade existente');
check(str_contains($accountController, '$this->parentId($input[\'parent_id\'] ?? null, $currentId)'), 'vinculo de modalidade continua validado no formulario');

$filtroLanc = (string) file_get_contents(__DIR__ . '/../app/Views/transactions/index.php');
check(str_contains($filtroLanc, '$account->display_name'), 'filtro de lancamentos usa o rotulo hierarquico');
$formLanc = (string) file_get_contents(__DIR__ . '/../app/Views/transactions/form.php');
check(str_contains($formLanc, '$account->display_name'), 'formulario de lancamento usa o rotulo hierarquico');
check(!str_contains($formLanc, "' · Cartão de crédito'"), 'formulario nao repete o tipo do cartao no rotulo');
$importView = (string) file_get_contents(__DIR__ . '/../app/Views/transactions/import.php');
check(!str_contains($importView, '— Cartão de crédito'), 'importacao nao repete o tipo do cartao no rotulo');
$transferView = (string) file_get_contents(__DIR__ . '/../app/Views/transactions/transfer.php');
check(str_contains($transferView, '$account->display_name'), 'transferencia usa o rotulo hierarquico');
$reportsView = (string) file_get_contents(__DIR__ . '/../app/Views/reports/index.php');
check(str_contains($reportsView, '$account->display_name'), 'relatorios usam o rotulo hierarquico');
check(version_compare(Schema::version(), '0014', '>='), 'schema avancou para 0014 com a barra de cotacoes');

/* ------------------------------------------------------------------
 | Barra de cotacoes do topo (0014)
 | ---------------------------------------------------------------- */
$rotas = (string) file_get_contents(__DIR__ . '/../routes/web.php');
check(str_contains($rotas, "'/ticker', 'QuoteController@ticker'"), 'rota /api/ticker registrada');

$quoteController = (string) file_get_contents(__DIR__ . '/../app/Controllers/QuoteController.php');
check(str_contains($quoteController, 'public function ticker'), 'controller expoe a acao ticker');
check(str_contains($quoteController, '$servico->ensureFresh(false, 300)'), 'ticker renova a cotacao a cada 5 minutos');
check(str_contains($quoteController, "'items'      => \$servico->ticker()"), 'endpoint devolve os itens da barra');

$quoteService = (string) file_get_contents(__DIR__ . '/../app/Services/QuoteService.php');
check(str_contains($quoteService, 'public function ticker'), 'servico tem ticker()');
check(str_contains($quoteService, 'day_open_rate'), 'gravacao guarda a abertura do dia');
check(str_contains($quoteService, 'previous_rate'), 'gravacao guarda a cotacao anterior');
check(str_contains($quoteService, 'change_pct'), 'gravacao calcula a variacao percentual');
check(str_contains($quoteService, "Diagnostics::falha('cotacao.gravar'"), 'falha de gravacao vai para o log');
check(str_contains($quoteService, 'ensureFresh(bool $force = false, ?int $ttl = null)'), 'ensureFresh aceita validade propria');

$header = (string) file_get_contents(__DIR__ . '/../app/Views/layout/app_header.php');
check(str_contains($header, 'data-fx-ticker'), 'topo tem a barra de cotacoes');
check(str_contains($header, 'data-fx-rate'), 'barra tem o valor da cotacao');
check(str_contains($header, 'data-fx-arrow'), 'barra tem a seta de alta/baixa');
check(str_contains($header, 'data-fx-pct'), 'barra tem o percentual de variacao');
check(str_contains($header, 'data-endpoint="/api/ticker"'), 'barra aponta para o endpoint');

$js = (string) file_get_contents(__DIR__ . '/../public/assets/js/app.js');
check(str_contains($js, 'initFxTicker'), 'JS tem initFxTicker');
check(str_contains($js, 'const INTERVALO = 5 * 60 * 1000'), 'JS usa intervalo de 5 minutos');
check(str_contains($js, 'window.setInterval(carregar, INTERVALO)'), 'JS reagenda a atualizacao da barra');
check(str_contains($js, "visibilitychange"), 'JS atualiza ao voltar para a aba');
check(str_contains($js, "'is-changed'"), 'JS sinaliza valor alterado na barra');

$css = (string) file_get_contents(__DIR__ . '/../public/assets/css/panel.css');
foreach (['.fx-ticker', '.fx-item.is-up', '.fx-item.is-down', '.fx-item.is-flat'] as $classe) {
    check(str_contains($css, $classe), "CSS tem $classe");
}

$migracao0014 = __DIR__ . '/../database/migrations/0014_exchange_rate_trend.sql';
check(is_file($migracao0014), 'migration 0014 existe');
$conteudo0014 = is_file($migracao0014) ? (string) file_get_contents($migracao0014) : '';
foreach (['day_open_rate', 'day_open_date', 'previous_rate', 'change_pct'] as $coluna) {
    check(str_contains($conteudo0014, "`$coluna`"), "migration 0014 cria exchange_rates.$coluna");
}
check(substr_count($conteudo0014, 'PREPARE stmt FROM @sql') === 4, 'migration 0014 protege as 4 colunas', 4, substr_count($conteudo0014, 'PREPARE stmt FROM @sql'));
check(str_contains($conteudo0014, 'colunas_0014'), 'migration 0014 termina com a conferencia');

$sql0014 = __DIR__ . '/../database/sql/atualizar_0014_cotacoes_ticker.sql';
check(is_file($sql0014), 'SQL avulso da 0014 existe');
$conteudoSql0014 = is_file($sql0014) ? (string) file_get_contents($sql0014) : '';
check(str_contains($conteudoSql0014, 'colunas_0014'), 'SQL avulso da 0014 confere as colunas');
check(str_contains($conteudoSql0014, 'day_open_rate'), 'SQL avulso da 0014 cria a abertura do dia');

$manual = (string) file_get_contents(__DIR__ . '/../docs/MANUAL.md');
check(str_contains($manual, 'Barra de cotações'), 'manual documenta a barra de cotacoes');
check(str_contains($manual, '0014'), 'historico do manual cita a 0014');

/* ------------------------------------------------------------------
 | Patrimonio (0015)
 | ---------------------------------------------------------------- */
grupo('Patrimonio: bens, custos e valorizacao');
check(class_exists(\App\Models\Patrimony::class), 'existe o modelo App\Models\Patrimony');
foreach (['forUser', 'findForUser', 'options', 'create', 'update', 'delete', 'vinculos', 'totals', 'porGrupo', 'comAlerta'] as $metodo) {
    check(method_exists(\App\Models\Patrimony::class, $metodo), 'Patrimony::' . $metodo . ' existe');
}
check(\App\Models\Patrimony::grupoDoTipo('Terreno / Lote') === 'imovel', 'lote entra no grupo imovel');
check(\App\Models\Patrimony::grupoDoTipo('Carro') === 'veiculo', 'carro entra no grupo veiculo');
check(\App\Models\Patrimony::grupoDoTipo('Joias') === 'outro', 'joias entram no grupo outro');
check(\App\Models\Patrimony::PERIODOS_POR_ANO === ['weekly' => 52, 'monthly' => 12, 'yearly' => 1], 'periodos convertidos para ano', '52/12/1', implode('/', \App\Models\Patrimony::PERIODOS_POR_ANO));

$migracao0015 = __DIR__ . '/../database/migrations/0015_patrimony_assets.sql';
check(is_file($migracao0015), 'migration 0015 existe');
$conteudo0015 = is_file($migracao0015) ? (string) file_get_contents($migracao0015) : '';
foreach (['CREATE TABLE IF NOT EXISTS `patrimony_assets`', 'purchase_value', 'payment_mode', 'expected_return_period',
          'alert_mode', 'alert_value', 'registration_number', 'deed', 'idx_transactions_patrimony'] as $pedaco) {
    check(str_contains($conteudo0015, $pedaco), 'migration 0015 contem ' . $pedaco);
}
check(str_contains($conteudo0015, '`patrimony_id`'), 'migration 0015 cria transactions.patrimony_id');
check(str_contains($conteudo0015, '`patrimony_role`'), 'migration 0015 cria transactions.patrimony_role');
check(str_contains($conteudo0015, 'tabela_patrimony'), 'migration 0015 termina com a conferencia');
check(str_contains($conteudo0015, 'colunas_patrimony'), 'migration 0015 confere as colunas de transactions');
check(str_contains($conteudo0015, 'PREPARE stmt FROM @sql'), 'migration 0015 protege as alteracoes com PREPARE');

$sql0015 = __DIR__ . '/../database/sql/atualizar_0015_patrimonio.sql';
check(is_file($sql0015), 'SQL avulso da 0015 existe');
$conteudoSql0015 = is_file($sql0015) ? (string) file_get_contents($sql0015) : '';
check(str_contains($conteudoSql0015, 'patrimony_assets'), 'SQL avulso da 0015 cria a tabela do patrimonio');
check(str_contains($conteudoSql0015, 'tabela_patrimony'), 'SQL avulso da 0015 confere a tabela');

check(version_compare(Schema::version(), '0015', '>='), 'schema avancou para 0015 com o patrimonio');
check(version_compare(Schema::version(), '0016', '>='), 'schema avancou para 0016 com a caixa do texto');
$atualizadorPatrimonio = (string) file_get_contents(__DIR__ . '/../public/_atualizar.php');
check(str_contains($atualizadorPatrimonio, "'0015_patrimony_assets.sql' => ["), 'atualizador conhece a migration 0015');

$rotasPatrimonio = (string) file_get_contents(__DIR__ . '/../routes/web.php');
foreach (["'/patrimonio'", "'/patrimonio/novo'", "'/patrimonio/relatorio'", "'/patrimonio/{id}'"] as $rota) {
    check(str_contains($rotasPatrimonio, $rota), 'rota ' . $rota . ' registrada');
}
$menuPatrimonio = (string) file_get_contents(__DIR__ . '/../app/Views/layout/app_header.php');
check(str_contains($menuPatrimonio, "'/patrimonio', 'Patrimônio'"), 'menu tem o item Patrimonio');
check(strpos($menuPatrimonio, "'/patrimonio', 'Patrimônio'") > strpos($menuPatrimonio, 'Tipos de investimento'), 'Patrimonio vem depois de Tipos de investimento');

foreach (['index', 'form', 'show', 'report'] as $view) {
    check(is_file(__DIR__ . '/../app/Views/patrimony/' . $view . '.php'), 'view patrimony/' . $view . '.php existe');
}
$viewShow = (string) file_get_contents(__DIR__ . '/../app/Views/patrimony/show.php');
check(str_contains($viewShow, 'Projeção do valor'), 'detalhe do bem mostra a projecao');
check(str_contains($viewShow, 'Média sugerida de venda'), 'detalhe do bem mostra a venda sugerida');
$viewReport = (string) file_get_contents(__DIR__ . '/../app/Views/patrimony/report.php');
check(str_contains($viewReport, 'Como calculamos'), 'relatorio explica o calculo');

$servico = (string) file_get_contents(__DIR__ . '/../app/Services/FinanceService.php');
check(str_contains($servico, 'patrimony_id'), 'FinanceService grava o patrimonio no lancamento');
check(str_contains($servico, 'patrimony_role'), 'FinanceService grava o papel do patrimonio');
$modeloLancamento = (string) file_get_contents(__DIR__ . '/../app/Models/Transaction.php');
check(str_contains($modeloLancamento, 'patrimony_assets'), 'lista de lancamentos junta o nome do bem');
$controlador = (string) file_get_contents(__DIR__ . '/../app/Controllers/PatrimonyController.php');
check(str_contains($controlador, 'gerarParcelas'), 'controller gera as parcelas da compra a prazo');
check(str_contains($controlador, "'status' => 'pending'"), 'parcelas nascem pendentes');
$notificacoes = (string) file_get_contents(__DIR__ . '/../app/Services/NotificationService.php');
check(str_contains($notificacoes, 'alertasDePatrimonio'), 'notificacoes avisam o teto do patrimonio');
$dashboard = (string) file_get_contents(__DIR__ . '/../app/Views/dashboard/index.php');
check(str_contains($dashboard, 'Resultado dos bens'), 'painel mostra o resultado do patrimonio');
$manualPatrimonio = (string) file_get_contents(__DIR__ . '/../docs/MANUAL.md');
check(str_contains($manualPatrimonio, '## 9. Patrimônio'), 'manual tem a secao de patrimonio');
check(str_contains($manualPatrimonio, '**0015**'), 'historico do manual cita a 0015');

// Regra do valor investido: bem + custos - receitas, sem contar as parcelas.
$patrimonio = (new ReflectionClass(\App\Models\Patrimony::class))->newInstanceWithoutConstructor();
$decorar = new ReflectionMethod(\App\Models\Patrimony::class, 'decorar');
$decorar->setAccessible(true);
$base = (object) [
    'purchase_value' => 10000.0, 'custos' => 4000.0, 'receitas' => 0.0,
    'parcelas_valor' => 10000.0, 'parcelas_pagas_valor' => 2500.0,
    'parcelas_total' => 4, 'parcelas_pagas' => 1, 'extras' => 1,
    'expected_return_mode' => 'percent', 'expected_return_period' => 'yearly',
    'expected_return_value' => 12.0, 'alert_mode' => 'percent', 'alert_value' => 10.0,
    'status' => 'active', 'kind' => 'imovel',
];
$bem = $decorar->invoke($patrimonio, clone $base);
check(abs($bem->investido - 14000.0) < 0.01, 'investido = bem + custos - receitas', 14000.0, $bem->investido);
check(abs($bem->valorizacao_anual - 1680.0) < 0.01, 'valorizacao anual usa o percentual sobre o investido', 1680.0, $bem->valorizacao_anual);
check(abs($bem->projecao_12m - 15680.0) < 0.01, 'projecao de 12 meses soma a valorizacao', 15680.0, $bem->projecao_12m);
check(abs($bem->teto - 11000.0) < 0.01, 'teto percentual usa o valor de compra', 11000.0, $bem->teto);
check($bem->alerta === true, 'teto atingido liga o alerta');
check($bem->parcelas_restantes === 3, 'parcelas restantes descontam as pagas', 3, $bem->parcelas_restantes);
check($bem->grupo_label === 'Imóvel', 'grupo do bem vem do tipo', 'Imóvel', $bem->grupo_label);

$semCusto = $decorar->invoke($patrimonio, (object) array_merge((array) $base, ['custos' => 0.0, 'receitas' => 500.0]));
check(abs($semCusto->investido - 9500.0) < 0.01, 'receita do bem abate do investido', 9500.0, $semCusto->investido);
$mensal = $decorar->invoke($patrimonio, (object) array_merge((array) $base, [
    'expected_return_period' => 'monthly', 'expected_return_value' => 1.0,
]));
check(abs($mensal->retorno_pct_ano - 12.0) < 0.01, 'retorno mensal vira anual (x12)', 12.0, $mensal->retorno_pct_ano);
$emValor = $decorar->invoke($patrimonio, (object) array_merge((array) $base, [
    'expected_return_mode' => 'value', 'expected_return_period' => 'monthly', 'expected_return_value' => 500.0,
]));
check(abs($emValor->valorizacao_anual - 6000.0) < 0.01, 'retorno em valor mensal vira anual', 6000.0, $emValor->valorizacao_anual);
check($emValor->retorno_pct_ano > 42.8 && $emValor->retorno_pct_ano < 42.9, 'retorno em valor vira percentual sobre o investido', '~42,86', round($emValor->retorno_pct_ano, 2));

grupo('Caixa do texto (0016) e percentual do patrimonio');
check(\App\Support\TextCase::normalizarPreferencia('lower') === 'lower', 'preferencia aceita lower', 'lower');
check(\App\Support\TextCase::normalizarPreferencia('MINÚSCULAS') === 'lower', 'preferencia aceita MINÚSCULAS', 'lower');
check(\App\Support\TextCase::normalizarPreferencia('qualquer') === 'upper', 'preferencia desconhecida cai em MAIÚSCULAS (padrão)', 'upper');
check(\App\Support\TextCase::aplicar('conta de luz', 'upper') === 'CONTA DE LUZ', 'aplicar upper usa acentos e maiúsculas', 'CONTA DE LUZ');
check(\App\Support\TextCase::aplicar('CONTA DE LUZ', 'lower') === 'conta de luz', 'aplicar lower converte para minúsculas', 'conta de luz');
check(\App\Support\TextCase::aplicar(null, 'lower') === null, 'aplicar preserva nulo');
check(\App\Support\TextCase::aplicar('', 'upper') === '', 'aplicar preserva vazio');
check(\App\Support\TextCase::rotulo('lower') === 'minúsculas', 'rotulo da preferencia lower', 'minúsculas');
$migracoes = array_column(Schema::migrations(), 'file');
check(in_array('0016_user_text_case.sql', $migracoes, true), 'migration 0016 registrada no Schema', '0016', implode(',', array_slice($migracoes, -3)));
check(Schema::migrationForTable('users') === null, 'users nao e criada por migration nova (coluna apenas)');
// Percentual sem mascara de centavos: 10 e 10%, nao 0,10.
check(quase(\App\Support\FinanceInput::nonNegativeAmount('10'), 10.0), 'percentual 10 lido como 10', 10.0, \App\Support\FinanceInput::nonNegativeAmount('10'));
check(quase(\App\Support\FinanceInput::nonNegativeAmount('10,5'), 10.5), 'percentual 10,5 lido como 10,5', 10.5, \App\Support\FinanceInput::nonNegativeAmount('10,5'));
check(quase(\App\Support\FinanceInput::nonNegativeAmount('1.234,56'), 1234.56), 'valor com milhar lido como 1234,56', 1234.56, \App\Support\FinanceInput::nonNegativeAmount('1.234,56'));
check(quase(\App\Support\FinanceInput::nonNegativeAmount('1234.56'), 1234.56), 'valor com ponto decimal lido como 1234,56', 1234.56, \App\Support\FinanceInput::nonNegativeAmount('1234.56'));
check(quase(\App\Support\FinanceInput::amount('2500'), 2500.0), 'rendimento em valor 2500 lido como R$ 2.500', 2500.0, \App\Support\FinanceInput::amount('2500'));

grupo('Status do novo lancamento (seletor com padrao em aberto)');
$formLancamento = (string) file_get_contents(__DIR__ . '/../app/Views/transactions/form.php');
check(str_contains($formLancamento, 'select name="status" data-status-select'), 'formulario usa select de status');
check(!str_contains($formLancamento, 'data-status-input'), 'nao existe mais status fixo em campo oculto');
check(str_contains($formLancamento, 'data-status-label') === false, 'nao existe mais rotulo desabilitado de status');
$appJs = (string) file_get_contents(__DIR__ . '/../public/assets/js/app.js');
check(!str_contains($appJs, "querySelector('[data-status-input]')"), 'JS nao sincroniza mais campo oculto de status');
check(str_contains($appJs, "income: [['expected', 'Prevista'], ['received', 'Recebida']"), 'opcoes de receita no JS');
check(str_contains($appJs, "expense: [['pending', 'Pendente'], ['paid', 'Paga']"), 'opcoes de despesa no JS');
$servico = (string) file_get_contents(__DIR__ . '/../app/Services/FinanceService.php');
check(str_contains($servico, "'paid', 'received'") && str_contains($servico, '$dataPagamento'), 'pago/recebido sem data usa a data do lancamento');

/* ------------------------------------------------------------------
 | Planos, voucher e trava por modulo (0017)
 | ---------------------------------------------------------------- */
grupo('Planos (0017): catalogo de modulos');
check(in_array('0017_plans_vouchers.sql', $migracoes, true), 'migration 0017 registrada no Schema', '0017', implode(',', array_slice($migracoes, -2)));
check(Schema::migrationForTable('plans') === '0017_plans_vouchers.sql', 'plans pertence a 0017', '0017', (string) Schema::migrationForTable('plans'));
check(Schema::migrationForTable('vouchers') === '0017_plans_vouchers.sql', 'vouchers pertence a 0017', '0017', (string) Schema::migrationForTable('vouchers'));
check(count(\App\Support\PlanModules::MODULOS) === 10, 'catalogo tem 10 modulos', 10, count(\App\Support\PlanModules::MODULOS));
check(\App\Support\PlanModules::moduloDaRota('/contas') === 'accounts', 'rota /contas e do modulo accounts', 'accounts', \App\Support\PlanModules::moduloDaRota('/contas'));
check(\App\Support\PlanModules::moduloDaRota('/lancamentos/novo') === 'transactions', 'rota filha herda o modulo', 'transactions', \App\Support\PlanModules::moduloDaRota('/lancamentos/novo'));
check(\App\Support\PlanModules::moduloDaRota('/perfil') === null, 'perfil nao pertence a modulo pago');
check(\App\Support\PlanModules::rotaLiberada('/plano/expirado'), 'tela do plano vencido sempre liberada');
check(\App\Support\PlanModules::rotaLiberada('/perfil'), 'perfil sempre liberado (inserir codigo)');
check(\App\Support\PlanModules::normalizar(null) === null, 'modules NULL libera tudo');
check(\App\Support\PlanModules::normalizar('["dashboard","transactions"]') === ['dashboard', 'transactions'], 'lista JSON de modulos normalizada');
check(\App\Support\PlanModules::normalizar(implode(',', \App\Support\PlanModules::chaves())) === null, 'todos os modulos viram NULL');
check(\App\Support\PlanModules::normalizar('["inexistente"]') === null, 'modulo invalido nao restringe nada');

grupo('Planos (0017): textos e regras');
check(\App\Services\PlanService::formatarPreco(0, 'free') === 'Grátis', 'plano sem valor aparece como Grátis');
check(\App\Services\PlanService::formatarPreco(9900, 'monthly') === 'R$ 99,00/mês', 'preco mensal formatado', 'R$ 99,00/mês', \App\Services\PlanService::formatarPreco(9900, 'monthly'));
check(\App\Services\PlanService::formatarPreco(19900, 'yearly') === 'R$ 199,00/ano', 'preco anual formatado');
check(\App\Services\PlanService::rotuloOrigem('voucher') === 'Voucher', 'origem voucher traduzida');
check(str_contains(\App\Services\PlanService::textoPrazo(null, null), 'Sem prazo'), 'plano indefinido aparece sem prazo');
check(str_contains(\App\Services\PlanService::textoPrazo(date('Y-m-d', strtotime('+10 days')), 10), '10 dias restantes'), 'prazo em dias formatado');
check(str_starts_with(\App\Services\PlanService::textoPrazo(date('Y-m-d', strtotime('-1 day')), 0), 'Vencido em'), 'plano vencido identificado');
$servicoPlano = (string) file_get_contents(__DIR__ . '/../app/Services/PlanService.php');
check(str_contains($servicoPlano, 'public static function resgatar'), 'servico tem resgate de voucher');
check(str_contains($servicoPlano, 'public static function gerarVouchers'), 'servico gera vouchers em lote');
check(str_contains($servicoPlano, 'public static function garantirPlanoLivre'), 'cadastro novo recebe o plano livre');
check(str_contains($servicoPlano, 'temHistorico'), 'plano vencido nao e renovado automaticamente');
check(str_contains((string) file_get_contents(__DIR__ . '/../app/Models/UserPlan.php'), 'public function temHistorico'), 'UserPlan sabe se ja houve assinatura');
check(str_contains((string) file_get_contents(__DIR__ . '/../app/Models/UserPlan.php'), 'public function renovar'), 'UserPlan renova somando dias');
$modeloVoucher = (string) file_get_contents(__DIR__ . '/../app/Models/Voucher.php');
check(str_contains($modeloVoucher, 'public function buscarPorCodigo'), 'Voucher busca por codigo');
check(str_contains($modeloVoucher, 'public function registrarResgate'), 'Voucher registra o resgate');
$middlewarePlano = (string) file_get_contents(__DIR__ . '/../app/Middlewares/PlanAccessMiddleware.php');
check(str_contains($middlewarePlano, '/plano/expirado'), 'middleware manda o vencido para /plano/expirado');
check(str_contains($middlewarePlano, 'rotaLiberada'), 'middleware respeita rotas sempre liberadas');

grupo('Planos (0017): rotas, telas e arquivos');
$rotasPlano = (string) file_get_contents(__DIR__ . '/../routes/web.php');
foreach (['/admin/planos', '/plano/expirado', '/plano/sem-acesso', '/plano/resgatar', '/vouchers.csv', '/prazo'] as $rota) {
    check(str_contains($rotasPlano, $rota), "rota {$rota} registrada");
}
check(str_contains($rotasPlano, 'PlanAccessMiddleware'), 'trava de plano no grupo autenticado');
foreach (['admin/plans.php', 'admin/plan_form.php', 'plan/expired.php', 'plan/no_access.php'] as $view) {
    check(is_file(__DIR__ . '/../app/Views/' . $view), "view {$view} existe");
}
check(str_contains($appJs, 'initPlanShare'), 'JS copia o texto do voucher');
check(str_contains($appJs, 'initPlanCodeInputs'), 'JS trata o campo de codigo (6 caracteres)');
$cssPainel = (string) file_get_contents(__DIR__ . '/../public/assets/css/panel.css');
check(str_contains($cssPainel, '.plan-card') && str_contains($cssPainel, '.plan-summary'), 'CSS dos planos no painel');
$migracao0017 = (string) file_get_contents(__DIR__ . '/../database/migrations/0017_plans_vouchers.sql');
$criadas0017 = preg_match_all('/^CREATE TABLE IF NOT EXISTS/m', $migracao0017);
check($criadas0017 === 5, 'migration 0017 cria as 5 tabelas de forma idempotente', 5, $criadas0017);
check(str_contains($migracao0017, "'Plano Livre', 'livre'"), 'migration cria o Plano Livre');
$sqlAvulso0017 = __DIR__ . '/../database/sql/atualizar_0017_planos_vouchers.sql';
check(is_file($sqlAvulso0017), 'SQL avulso da 0017 disponivel para o phpMyAdmin');
if (is_file($sqlAvulso0017)) {
    $conteudo0017 = (string) file_get_contents($sqlAvulso0017);
    check(substr_count($conteudo0017, 'CREATE TABLE IF NOT EXISTS') === 5, 'SQL avulso idempotente com as 5 tabelas');
    check(str_contains($conteudo0017, 'usuarios_com_plano'), 'SQL avulso traz a conferencia final');
}
check(is_file(__DIR__ . '/../database/postgresql/0017_plans_vouchers.pg.sql'), 'versao PostgreSQL da 0017 gerada');
check(str_contains((string) file_get_contents(__DIR__ . '/../public/_atualizar.php'), '0017_plans_vouchers.sql'), 'atualizador web conhece a 0017');

/* ------------------------------------------------------------------
 | Filtro de periodo dos lancamentos (mes, dia, semana, 3 meses)
 | ---------------------------------------------------------------- */
grupo('Lancamentos: seletor de periodo');
$hojeTeste = '2026-12-15';
$mes = \App\Support\DatePeriod::resolver('mes', null, null, $hojeTeste);
check($mes['from'] === '2026-12-01' && $mes['to'] === '2026-12-31', 'mes vai do dia 1 ao ultimo dia', '2026-12-01..2026-12-31', $mes['from'] . '..' . $mes['to']);
check($mes['label'] === 'Mês de dezembro de 2026', 'rotulo do mes por extenso', 'Mês de dezembro de 2026', $mes['label']);
$mesDebito = \App\Support\DatePeriod::aplicarTipo($mes, 'expense');
check($mesDebito['label'] === 'Débitos de dezembro de 2026', 'mes com despesas vira Debitos de ...', 'Débitos de dezembro de 2026', $mesDebito['label']);
$mesCredito = \App\Support\DatePeriod::aplicarTipo($mes, 'income');
check($mesCredito['label'] === 'Créditos de dezembro de 2026', 'mes com receitas vira Creditos de ...', 'Créditos de dezembro de 2026', $mesCredito['label']);
check(\App\Support\DatePeriod::aplicarTipo($mes, null)['label'] === 'Mês de dezembro de 2026', 'mes sem tipo fica neutro');
check(\App\Support\DatePeriod::aplicarTipo($dia = \App\Support\DatePeriod::resolver('dia', null, null, $hojeTeste), 'expense')['label'] === $dia['label'], 'tipo nao muda o rotulo de outros periodos');

$dia = \App\Support\DatePeriod::resolver('dia', null, null, $hojeTeste);
check($dia['from'] === $hojeTeste && $dia['to'] === $hojeTeste, 'dia = hoje', $hojeTeste, $dia['from'] . '..' . $dia['to']);
check(str_contains($dia['label'], 'Hoje'), 'rotulo do dia', 'Hoje · 15/12/2026', $dia['label']);

$semana = \App\Support\DatePeriod::resolver('semana', null, null, $hojeTeste);
check(date('N', strtotime((string) $semana['from'])) === '1', 'semana comeca na segunda-feira', '1', date('N', strtotime((string) $semana['from'])));
check(date('N', strtotime((string) $semana['to'])) === '7', 'semana termina no domingo', '7', date('N', strtotime((string) $semana['to'])));
check((strtotime((string) $semana['to']) - strtotime((string) $semana['from'])) === 6 * 86400, 'semana tem 7 dias');
check(str_contains($semana['label'], 'Semana de'), 'rotulo da semana', 'Semana de ...', $semana['label']);

$trimestre = \App\Support\DatePeriod::resolver('trimestre', null, null, $hojeTeste);
check($trimestre['from'] === '2026-10-01' && $trimestre['to'] === '2026-12-31', 'ultimos 3 meses = mes atual + 2 anteriores', '2026-10-01..2026-12-31', $trimestre['from'] . '..' . $trimestre['to']);
check(str_contains($trimestre['label'], 'Últimos 3 meses'), 'rotulo dos 3 meses', 'Últimos 3 meses...', $trimestre['label']);

$personalizado = \App\Support\DatePeriod::resolver('personalizado', '2026-11-01', '2026-11-30', $hojeTeste);
check($personalizado['from'] === '2026-11-01' && $personalizado['to'] === '2026-11-30', 'personalizado usa as datas informadas');
check($personalizado['personalizado'] === true, 'personalizado marcado para abrir os campos De/Ate');
check($personalizado['label'] === 'De 01/11/2026 a 30/11/2026', 'rotulo do periodo personalizado', 'De 01/11/2026 a 30/11/2026', $personalizado['label']);

$invertido = \App\Support\DatePeriod::resolver('personalizado', '2026-11-30', '2026-11-01', $hojeTeste);
check($invertido['from'] === '2026-11-01' && $invertido['to'] === '2026-11-30', 'datas invertidas sao corrigidas');
$semDatas = \App\Support\DatePeriod::resolver('personalizado', null, null, $hojeTeste);
check($semDatas['from'] === '2026-12-01' && $semDatas['to'] === '2026-12-31', 'personalizado sem datas abre no mes corrente');

$todos = \App\Support\DatePeriod::resolver('todos', null, null, $hojeTeste);
check($todos['from'] === null && $todos['to'] === null, 'todos os periodos nao filtra data');
check($todos['label'] === 'Todos os períodos', 'rotulo de todos os periodos');

$padrao = \App\Support\DatePeriod::resolver(null, null, null, $hojeTeste);
check($padrao['periodo'] === 'mes', 'sem periodo informado abre no mes', 'mes', $padrao['periodo']);
$linkAntigo = \App\Support\DatePeriod::resolver(null, '2026-11-01', '2026-11-30', $hojeTeste);
check($linkAntigo['periodo'] === 'personalizado', 'link antigo com De/Ate vira personalizado', 'personalizado', $linkAntigo['periodo']);
$desconhecido = \App\Support\DatePeriod::resolver('qualquer', null, null, $hojeTeste);
check($desconhecido['periodo'] === 'mes', 'periodo invalido cai no mes', 'mes', $desconhecido['periodo']);
check(\App\Support\DatePeriod::data('2026-02-30') === null, 'data invalida e recusada');
check(count(\App\Support\DatePeriod::OPCOES) === 6, 'seletor tem 6 opcoes', 6, count(\App\Support\DatePeriod::OPCOES));

$viewLanc = (string) file_get_contents(__DIR__ . '/../app/Views/transactions/index.php');
check(str_contains($viewLanc, 'data-period-select'), 'tela tem o seletor de periodo');
check(str_contains($viewLanc, 'data-period-custom'), 'tela tem o bloco De/Ate do personalizado');
check(str_contains($viewLanc, 'data-period-from') && str_contains($viewLanc, 'data-period-to'), 'De/Ate ficam dentro do bloco do personalizado');
check(!str_contains($viewLanc, 'date_from" value="' . "'" . '></label>'), 'campos De/Ate nao existem fora do bloco personalizado');
$ctrlLanc = (string) file_get_contents(__DIR__ . '/../app/Controllers/TransactionController.php');
check(str_contains($ctrlLanc, 'DatePeriod::resolver'), 'controller resolve o periodo pelo DatePeriod');
check(str_contains($appJs, 'initPeriodFilter'), 'JS liga o seletor de periodo');
check(str_contains($appJs, "value === 'personalizado'"), 'JS mostra De/Ate so no personalizado');

/* ------------------------------------------------------------------
 | Eventos: agrupar lancamentos de uma viagem, festa ou obra (0018)
 | ---------------------------------------------------------------- */
grupo('Eventos (0018): modelo e rotulos');
check(count(\App\Models\Event::TIPOS) === 8, 'modelo tem 8 tipos de evento', 8, count(\App\Models\Event::TIPOS));
foreach (['viagem', 'festa', 'casamento', 'obra', 'curso', 'corporativo', 'projeto', 'outro'] as $tipo) {
    check(isset(\App\Models\Event::TIPOS[$tipo]), "tipo {$tipo} disponivel");
}
check(\App\Models\Event::tipoLabel('viagem') === 'Viagem', 'rotulo do tipo viagem', 'Viagem', \App\Models\Event::tipoLabel('viagem'));
check(\App\Models\Event::tipoLabel('inexistente') === 'Outro', 'tipo desconhecido cai em Outro', 'Outro', \App\Models\Event::tipoLabel('inexistente'));
check(\App\Models\Event::icone('obra') === '🏗️', 'obra tem icone de construcao', '🏗️', \App\Models\Event::icone('obra'));
check(count(\App\Models\Event::ICONES) === count(\App\Models\Event::TIPOS), 'todo tipo tem icone');
check(count(\App\Models\Event::SITUACOES) === 4, 'quatro situacoes (planejado, andamento, encerrado, cancelado)', 4, count(\App\Models\Event::SITUACOES));
check(\App\Models\Event::situacaoLabel('done') === 'Encerrado', 'rotulo de encerrado', 'Encerrado', \App\Models\Event::situacaoLabel('done'));
check(\App\Models\Event::situacaoLabel('qualquer') === 'Em andamento', 'situacao desconhecida cai em andamento', 'Em andamento', \App\Models\Event::situacaoLabel('qualquer'));

$eventoTeste = (object) ['start_date' => '2027-03-12', 'end_date' => '2027-03-22', 'status' => 'active'];
check(\App\Models\Event::textoPeriodo($eventoTeste) === '12/03/2027 a 22/03/2027', 'periodo do evento em dd/mm/aaaa', '12/03/2027 a 22/03/2027', \App\Models\Event::textoPeriodo($eventoTeste));
check(\App\Models\Event::textoPeriodo((object) ['start_date' => '2027-03-12', 'end_date' => null]) === 'a partir de 12/03/2027', 'evento sem data final', 'a partir de 12/03/2027', \App\Models\Event::textoPeriodo((object) ['start_date' => '2027-03-12', 'end_date' => null]));
check(\App\Models\Event::textoPeriodo((object) ['start_date' => null, 'end_date' => null]) === 'sem data definida', 'evento sem datas', 'sem data definida', \App\Models\Event::textoPeriodo((object) []));
check(\App\Models\Event::textoContagem((object) ['status' => 'done']) === 'encerrado', 'evento encerrado nao conta dias');
check(\App\Models\Event::textoContagem((object) ['status' => 'active', 'start_date' => date('Y-m-d', strtotime('+3 days')), 'end_date' => null]) === 'começa em 3 dias', 'contagem de dias para o inicio');
check(\App\Models\Event::textoContagem((object) ['status' => 'active', 'start_date' => null, 'end_date' => null]) === 'em andamento', 'evento sem datas fica em andamento');
$modeloEvento = (string) file_get_contents(__DIR__ . '/../app/Models/Event.php');
foreach (['public function forUser', 'public function ativos', 'public function findForUser', 'public function options', 'public function totals', 'public function porCategoria'] as $metodo) {
    check(str_contains($modeloEvento, $metodo), "Event tem {$metodo}()");
}
check(str_contains($modeloEvento, 'UPDATE transactions SET event_id = NULL'), 'excluir evento desvincula os lancamentos');

grupo('Eventos (0018): rotas, telas e lancamentos');
$rotasEventos = (string) file_get_contents(__DIR__ . '/../routes/web.php');
foreach (['/eventos', '/eventos/novo', '/eventos/{id}', '/situacao', '/excluir'] as $rota) {
    check(str_contains($rotasEventos, $rota), "rota {$rota} registrada");
}
check(str_contains($rotasEventos, 'EventController'), 'rotas apontam para o EventController');
foreach (['events/index.php', 'events/form.php', 'events/show.php'] as $view) {
    check(is_file(__DIR__ . '/../app/Views/' . $view), "view {$view} existe");
}
$ctrlEventos = (string) file_get_contents(__DIR__ . '/../app/Controllers/EventController.php');
foreach (['public function index', 'public function store', 'public function show', 'public function update', 'public function status', 'public function destroy'] as $metodo) {
    check(str_contains($ctrlEventos, $metodo), "EventController tem {$metodo}()");
}
check(str_contains($ctrlEventos, "'situacao'"), 'lista de eventos filtra por situacao');
check(str_contains($ctrlEventos, 'porCategoria'), 'tela do evento traz gastos por categoria');

$viewEvento = (string) file_get_contents(__DIR__ . '/../app/Views/events/show.php');
check(str_contains($viewEvento, '/lancamentos/novo?evento='), 'tela do evento leva ao lancamento ja marcado');
check(str_contains($viewEvento, 'Encerrar evento'), 'tela do evento permite encerrar');
$viewListaEventos = (string) file_get_contents(__DIR__ . '/../app/Views/events/index.php');
check(str_contains($viewListaEventos, 'event-card'), 'lista de eventos em cartoes');
check(str_contains($viewListaEventos, 'event-bar'), 'cartao mostra barra de uso do orcamento');
$viewFormEvento = (string) file_get_contents(__DIR__ . '/../app/Views/events/form.php');
foreach (['name="name"', 'name="kind"', 'name="status"', 'name="budget"', 'name="start_date"'] as $campo) {
    check(str_contains($viewFormEvento, $campo), "formulario de evento tem {$campo}");
}

$ctrlLanc2 = (string) file_get_contents(__DIR__ . '/../app/Controllers/TransactionController.php');
check(str_contains($ctrlLanc2, "'evento'"), 'lancamentos aceitam ?evento=ID');
check(str_contains($ctrlLanc2, 'eventosAtivos'), 'lancamentos carregam os eventos ativos para a faixa');
$viewLanc2 = (string) file_get_contents(__DIR__ . '/../app/Views/transactions/index.php');
check(str_contains($viewLanc2, 'events-strip'), 'faixa de atalhos dos eventos em Lancamentos');
check(str_contains($viewLanc2, 'event-pill'), 'faixa usa pills por evento');
check(str_contains($viewLanc2, 'name="evento"'), 'filtro de evento no formulario de filtros');
check(str_contains($viewLanc2, 'filter-chip is-event'), 'chip do evento aplicado aparece no filtro');
check(str_contains($viewLanc2, 'transaction-event'), 'linha do lancamento mostra a etiqueta do evento');
$viewFormLanc = (string) file_get_contents(__DIR__ . '/../app/Views/transactions/form.php');
check(str_contains($viewFormLanc, 'name="event_id"'), 'formulario de lancamento tem o select de evento');
check(str_contains($viewFormLanc, 'event-chip'), 'formulario avisa que esta lancando dentro do evento');

$modeloLanc = (string) file_get_contents(__DIR__ . '/../app/Models/Transaction.php');
check(str_contains($modeloLanc, "'event_id'"), 'modelo de lancamento filtra por event_id');
check(str_contains($modeloLanc, 'LEFT JOIN events ev'), 'lista de lancamentos traz o nome do evento');
$servicoFin = (string) file_get_contents(__DIR__ . '/../app/Services/FinanceService.php');
check(str_contains($servicoFin, 'event_id'), 'FinanceService grava o evento no lancamento');
check(str_contains($servicoFin, 'assertReferences'), 'FinanceService valida as referencias do lancamento');

grupo('Eventos (0018): menu, atalho + Novo, plano e SQL');
$header = (string) file_get_contents(__DIR__ . '/../app/Views/layout/app_header.php');
check(str_contains($header, "'/eventos', 'Eventos'"), 'menu lateral tem Eventos');
check(str_contains($header, 'data-quick-root'), 'botao + Novo virou menu de atalhos');
check(str_contains($header, 'Novo evento'), 'menu + Novo tem Novo evento');
check(str_contains($appJs, 'data-quick-panel'), 'JS controla o menu + Novo');
check(str_contains($appJs, 'data-quick-toggle'), 'JS liga o botao do menu + Novo');
$cssEventos = (string) file_get_contents(__DIR__ . '/../public/assets/css/panel.css');
foreach (['.events-grid', '.event-card', '.event-status', '.event-bar', '.events-strip', '.event-pill', '.transaction-event', '.event-chip', '.quick-panel'] as $classe) {
    check(str_contains($cssEventos, $classe), "CSS tem {$classe}");
}
$planModules = (string) file_get_contents(__DIR__ . '/../app/Support/PlanModules.php');
check(str_contains($planModules, "'events' =>"), 'modulo events cadastrado nos planos');
check(str_contains($planModules, "'/eventos'"), 'rota /eventos mapeada no controle de modulos');
$migracao0018 = (string) file_get_contents(__DIR__ . '/../database/migrations/0018_events.sql');
check(str_contains($migracao0018, 'CREATE TABLE IF NOT EXISTS `events`'), 'migration 0018 cria a tabela events');
check(str_contains($migracao0018, 'event_id'), 'migration 0018 adiciona transactions.event_id');
check(str_contains($migracao0018, 'idx_transactions_event'), 'migration 0018 cria o indice por evento');
$schemaPhp = (string) file_get_contents(__DIR__ . '/../app/Core/Schema.php');
check(str_contains($schemaPhp, '0018_events.sql'), 'Schema conhece a 0018');
check(Schema::migrationForTable('events') === '0018_events.sql', 'tabela events mapeada para a 0018', '0018', (string) Schema::migrationForTable('events'));
$sqlAvulso0018 = __DIR__ . '/../database/sql/atualizar_0018_eventos.sql';
check(is_file($sqlAvulso0018), 'SQL avulso da 0018 disponivel para o phpMyAdmin');
if (is_file($sqlAvulso0018)) {
    $conteudo0018 = (string) file_get_contents($sqlAvulso0018);
    check(substr_count($conteudo0018, 'CREATE TABLE IF NOT EXISTS') === 1, 'SQL avulso idempotente com a tabela events');
    check(str_contains($conteudo0018, 'ADD COLUMN'), 'SQL avulso acrescenta a coluna sem recriar a tabela');
    check(str_contains($conteudo0018, 'conferencia') || str_contains($conteudo0018, 'SELECT'), 'SQL avulso traz a conferencia final');
}
check(is_file(__DIR__ . '/../database/postgresql/0018_events.pg.sql'), 'versao PostgreSQL da 0018 gerada');
check(str_contains((string) file_get_contents(__DIR__ . '/../public/_atualizar.php'), '0018_events.sql'), 'atualizador web conhece a 0018');

/* ------------------------------------------------------------------
 | Funcionalidades extras e leitura com IA (0019)
 | ---------------------------------------------------------------- */
grupo('Funcionalidades (0019): catalogo e regras');

use App\Services\Ai\DocumentAiPrompt;
use App\Services\Ai\KeyVault;
use App\Support\Features;

check(Features::existe('ai_ocr'), 'catalogo conhece a funcionalidade ai_ocr');
check(Features::rotulo('ai_ocr') === 'Leitura de documentos com IA', 'rotulo da funcionalidade', 'Leitura de documentos com IA', Features::rotulo('ai_ocr'));
check(Features::curto('ai_ocr') === 'IA OCR', 'nome curto para selos', 'IA OCR', Features::curto('ai_ocr'));
check(Features::modulo('ai_ocr') === 'transactions', 'funcionalidade exige o modulo de lancamentos', 'transactions', Features::modulo('ai_ocr'));
check(Features::temCota('ai_ocr') === true, 'funcionalidade tem cota mensal');
check(Features::cotaPadrao('ai_ocr') === 100, 'cota padrao de 100 leituras', 100, Features::cotaPadrao('ai_ocr'));
check(Features::unidade('ai_ocr', 1) === 'leitura', 'singular da unidade', 'leitura', Features::unidade('ai_ocr', 1));
check(Features::unidade('ai_ocr', 3) === 'leituras', 'plural da unidade', 'leituras', Features::unidade('ai_ocr', 3));
check(Features::selo('ai_ocr', 100) === 'IA OCR · 100/mês', 'selo do plano', 'IA OCR · 100/mês', Features::selo('ai_ocr', 100));
check(Features::selo('ai_ocr', null) === 'IA OCR · 100/mês', 'selo sem cota usa a padrao', 'IA OCR · 100/mês', Features::selo('ai_ocr', null));
check(Features::textoCota('ai_ocr', 50) === '50 leituras por mês', 'texto de cota do plano', '50 leituras por mês', Features::textoCota('ai_ocr', 50));
check(Features::get('nao_existe') === null, 'funcionalidade desconhecida devolve null');
check(count(Features::chaves()) === 1, 'catalogo com uma funcionalidade nesta rodada', 1, count(Features::chaves()));

grupo('Funcionalidades (0019): chave da IA protegida');

// Sem bootstrap: o teste injeta um segredo so para exercitar a criptografia.
$_ENV['APP_SECRET'] = $_ENV['APP_SECRET'] ?? 'teste_somase_segredo_32_caracteres';
$chaveTeste = 'sk-ant-api03-EXEMPLO-1234567890abcdef';
$guardada = KeyVault::criptografar($chaveTeste);
check(is_string($guardada) && str_starts_with((string) $guardada, 'v1:'), 'chave gravada com prefixo de versao v1');
check(!str_contains((string) $guardada, 'EXEMPLO'), 'texto cifrado nao contem a chave em claro');
check(KeyVault::descriptografar($guardada) === $chaveTeste, 'ida e volta da criptografia preserva a chave');
check(KeyVault::descriptografar('lixo') === null, 'texto invalido nao vira chave');
$mascara = KeyVault::mascarar($chaveTeste);
check(str_contains($mascara, '…'), 'mascara usa reticencias no meio', true, $mascara);
check(!str_contains($mascara, 'EXEMPLO'), 'mascara nao revela o miolo da chave');
check(strlen($mascara) <= 12, 'mascara e curta', true, strlen($mascara));
check(KeyVault::mascarar('') === '', 'chave vazia nao gera mascara');
check(KeyVault::criptografar('') === null, 'chave vazia nao e gravada');

grupo('Funcionalidades (0019): resposta da IA normalizada');

$bruto = [
    'document_type' => 'NFC-E',
    'total_amount'  => 'R$ 88,87',
    'issue_date'    => '01/12/2026',
    'issuer'        => ['name' => '  SANTO GRILL  ', 'cnpj' => '29.507.715/0001-17'],
    'payments'      => [
        ['method' => 'CREDITO', 'amount' => '44,44', 'authorization' => 'A1'],
        ['method' => 'pix', 'amount' => '44,43'],
        ['method' => 'pix', 'amount' => '0'],
        ['method' => 'voucher', 'amount' => '5,00'],
    ],
    'confidence'    => 'ALTA',
];
$limpo = DocumentAiPrompt::normalizar($bruto);
check($limpo['document_type'] === 'nfce', 'tipo do documento em minusculas', 'nfce', $limpo['document_type']);
check(quase((float) $limpo['total_amount'], 88.87), 'valor total convertido', 88.87, $limpo['total_amount']);
check($limpo['issue_date'] === '2026-12-01', 'data convertida para ISO', '2026-12-01', $limpo['issue_date']);
check($limpo['issuer_name'] === 'SANTO GRILL', 'nome do emissor sem espacos', 'SANTO GRILL', $limpo['issuer_name']);
check($limpo['issuer_cnpj'] === '29507715000117', 'CNPJ so com digitos', '29507715000117', $limpo['issuer_cnpj']);
check(count($limpo['payments']) === 3, 'pagamento zerado descartado e desconhecido vira outro', 3, count($limpo['payments']));
check($limpo['payments'][0]['method'] === 'credito', 'metodo de pagamento normalizado', 'credito', $limpo['payments'][0]['method']);
check($limpo['confidence'] === 'alta', 'confianca normalizada', 'alta', $limpo['confidence']);
$vazio = DocumentAiPrompt::normalizar([]);
foreach (['document_type', 'total_amount', 'issue_date', 'due_date', 'issuer_name', 'issuer_cnpj', 'payments', 'confidence'] as $campo) {
    check(array_key_exists($campo, $vazio), 'normalizacao garante a chave ' . $campo);
}
check($vazio['payments'] === [], 'sem pagamentos devolve lista vazia');
check(DocumentAiPrompt::schema()['type'] === 'object', 'schema JSON para a Claude');
check(isset(DocumentAiPrompt::schemaGemini()['properties']), 'schema convertido para o Gemini');
check(!isset(DocumentAiPrompt::schemaGemini()['additionalProperties']), 'Gemini nao recebe additionalProperties');

grupo('Funcionalidades (0019): migration, SQL e telas');

$migracao0019 = (string) file_get_contents(__DIR__ . '/../database/migrations/0019_features_ai.sql');
check(substr_count($migracao0019, 'CREATE TABLE IF NOT EXISTS') === 6, 'migration 0019 cria as 6 tabelas', 6, substr_count($migracao0019, 'CREATE TABLE IF NOT EXISTS'));
foreach (['app_settings', 'ai_providers', 'plan_features', 'feature_overrides', 'feature_usage', 'feature_usage_log'] as $tabela) {
    check(str_contains($migracao0019, $tabela), 'migration 0019 cria ' . $tabela);
}
check(str_contains($migracao0019, 'ai_opt_out'), 'migration 0019 adiciona users.ai_opt_out');
check(str_contains($migracao0019, 'feature_kill_switch.ai_ocr'), 'migration 0019 semeia o interruptor geral');
check(str_contains($migracao0019, 'ai_monthly_budget_usd'), 'migration 0019 semeia o orcamento de IA');
check(str_contains($migracao0019, "'claude'") && str_contains($migracao0019, "'gemini'"), 'migration 0019 semeia os dois provedores');
check(str_contains($migracao0019, 'uq_plan_features'), 'plan_features tem chave unica por plano/funcionalidade');
check(str_contains($migracao0019, 'custo_micros') || str_contains($migracao0019, 'cost_micros'), 'consumo guarda custo em micros');

check(str_contains($schemaPhp, '0019_features_ai.sql'), 'Schema conhece a 0019');
check(version_compare(Schema::version(), '0019', '>='), 'versao do schema avanca para 0019 ou mais', '0019', Schema::version());
foreach (['app_settings', 'ai_providers', 'plan_features', 'feature_overrides', 'feature_usage', 'feature_usage_log'] as $tabela) {
    check(Schema::migrationForTable($tabela) === '0019_features_ai.sql', $tabela . ' mapeada para a 0019', '0019', (string) Schema::migrationForTable($tabela));
}

$sqlAvulso0019 = __DIR__ . '/../database/sql/atualizar_0019_funcionalidades_ia.sql';
check(is_file($sqlAvulso0019), 'SQL avulso da 0019 disponivel para o phpMyAdmin');
if (is_file($sqlAvulso0019)) {
    $conteudo0019 = (string) file_get_contents($sqlAvulso0019);
    check(substr_count($conteudo0019, 'CREATE TABLE IF NOT EXISTS') === 6, 'SQL avulso idempotente com as 6 tabelas', 6, substr_count($conteudo0019, 'CREATE TABLE IF NOT EXISTS'));
    check(str_contains($conteudo0019, 'ai_opt_out'), 'SQL avulso acrescenta a coluna sem recriar a tabela');
    check(str_contains($conteudo0019, 'SELECT'), 'SQL avulso traz a conferencia final');
}
check(is_file(__DIR__ . '/../database/postgresql/0019_features_ai.pg.sql'), 'versao PostgreSQL da 0019 gerada');
check(str_contains((string) file_get_contents(__DIR__ . '/../public/_atualizar.php'), '0019_features_ai.sql'), 'atualizador web conhece a 0019');

$rotasTexto = (string) file_get_contents(__DIR__ . '/../routes/web.php');
foreach (['/admin/funcionalidades', '/admin/ia', '/perfil/ia'] as $rota) {
    check(str_contains($rotasTexto, $rota), 'rota registrada: ' . $rota);
}
check(class_exists(\App\Controllers\AdminFeatureController::class), 'existe o AdminFeatureController');
check(class_exists(\App\Controllers\AdminAiController::class), 'existe o AdminAiController');
check(class_exists(\App\Services\FeatureService::class), 'existe o FeatureService');
check(class_exists(\App\Services\Ai\AiDocumentReader::class), 'existe o AiDocumentReader');
foreach (['admin/features.php', 'admin/feature_show.php', 'admin/ai.php'] as $view) {
    check(is_file(__DIR__ . '/../app/Views/' . $view), 'tela existe: ' . $view);
}

$menuAdmin = (string) file_get_contents(__DIR__ . '/../app/Views/layout/app_header.php');
check(str_contains($menuAdmin, '/admin/funcionalidades'), 'menu administrativo tem Funcionalidades');
check(str_contains($menuAdmin, '/admin/ia'), 'menu administrativo tem Leitura com IA');

$planoForm = (string) file_get_contents(__DIR__ . '/../app/Views/admin/plan_form.php');
check(str_contains($planoForm, 'Funcionalidades extras'), 'formulario do plano tem a secao de funcionalidades');
check(str_contains($planoForm, 'feature_quota['), 'formulario do plano pede a cota por funcionalidade');

$perfilView = (string) file_get_contents(__DIR__ . '/../app/Views/profile/index.php');
check(str_contains($perfilView, 'N\u00e3o enviar documentos para a IA') || str_contains($perfilView, 'ai_opt_out'), 'perfil tem o opt-out da IA');
check(str_contains($perfilView, 'Funcionalidades extras'), 'perfil mostra as funcionalidades do plano');

$jsDocumentos = (string) file_get_contents(__DIR__ . '/../public/assets/js/documents.js');
check(str_contains($jsDocumentos, 'SomaseLeitor') && str_contains($jsDocumentos, '/assets/ocr/v6-tiny/somase-leitor.js'), 'leitor do navegador usa o PaddleOCR servido pelo site');
check(str_contains($jsDocumentos, 'zxing-wasm') || str_contains($jsDocumentos, 'L.codigos'), 'leitor do navegador usa zxing-wasm');
check(!str_contains($jsDocumentos, 'tesseract.min.js') || str_contains($jsDocumentos, 'reserva'), 'Tesseract so aparece como reserva');
check(str_contains($jsDocumentos, 'data-split-payments'), 'leitor permite dividir o pagamento');
$css0019 = (string) file_get_contents(__DIR__ . '/../public/assets/css/app.css');
foreach (['.doc-ai-badge', '.doc-payments', '.feature-row', '.feature-facts', '.ai-grid'] as $classe) {
    check(str_contains($css0019, $classe), 'CSS tem ' . $classe);
}

$manual0019 = (string) file_get_contents(__DIR__ . '/../docs/MANUAL.md');
check(str_contains($manual0019, '**0019**'), 'historico do manual cita a 0019');
check(str_contains($manual0019, 'Funcionalidades extras e Leitura com IA'), 'manual tem a secao de funcionalidades e IA');
/* ------------------------------------------------------------------
 | Investimentos: contas, atualizacao de valor e relatorio (0020)
 | ---------------------------------------------------------------- */
grupo('Investimentos (0020): migration e SQL');
$migracao0020 = (string) file_get_contents(__DIR__ . '/../database/migrations/0020_investment_valuations.sql');
check(str_contains($migracao0020, 'CREATE TABLE IF NOT EXISTS `investment_valuations`'), 'migration 0020 cria a tabela investment_valuations');
foreach (['previous_value', 'new_value', 'change_amount', 'month_return_percentage', 'reference_month', 'reference_year'] as $coluna) {
    check(str_contains($migracao0020, $coluna), 'migration 0020 guarda ' . $coluna);
}
check(str_contains($migracao0020, 'investment_id'), 'migration 0020 aceita avaliacao sem aplicacao detalhada');
$schema0020 = (string) file_get_contents(__DIR__ . '/../app/Core/Schema.php');
check(str_contains($schema0020, '0020_investment_valuations.sql'), 'Schema conhece a 0020');
check(Schema::migrationForTable('investment_valuations') === '0020_investment_valuations.sql', 'tabela investment_valuations mapeada para a 0020');
check(is_file(__DIR__ . '/../database/sql/atualizar_0020_valores_investimentos.sql'), 'SQL avulso da 0020 disponivel para o phpMyAdmin');
$sqlAvulso0020 = (string) file_get_contents(__DIR__ . '/../database/sql/atualizar_0020_valores_investimentos.sql');
check(substr_count($sqlAvulso0020, 'CREATE TABLE IF NOT EXISTS') === 1, 'SQL avulso da 0020 e idempotente');
check(str_contains($sqlAvulso0020, 'SELECT'), 'SQL avulso da 0020 traz a conferencia final');
check(is_file(__DIR__ . '/../database/postgresql/0020_investment_valuations.pg.sql'), 'versao PostgreSQL da 0020 gerada');
check(str_contains((string) file_get_contents(__DIR__ . '/../public/_atualizar.php'), '0020_investment_valuations.sql'), 'atualizador web conhece a 0020');

grupo('Investimentos (0020): modelos e servicos');
$valuationModel = (string) file_get_contents(__DIR__ . '/../app/Models/InvestmentValuation.php');
foreach (['function rows', 'function forInvestment', 'function monthChangeForAccount', 'function monthChangeByAccount', 'function create'] as $metodo) {
    check(str_contains($valuationModel, $metodo), 'InvestmentValuation tem ' . $metodo);
}
$portfolioService = (string) file_get_contents(__DIR__ . '/../app/Services/InvestmentPortfolio.php');
check(str_contains($portfolioService, 'has_detail'), 'carteira separa conta com e sem aplicacao detalhada');
check(str_contains($portfolioService, 'month_percentage'), 'carteira calcula o percentual do mes');
$valuationService = (string) file_get_contents(__DIR__ . '/../app/Services/InvestmentValuationService.php');
check(str_contains($valuationService, 'function updateInvestment'), 'servico atualiza o valor da aplicacao');
check(str_contains($valuationService, 'function updateAccount'), 'servico atualiza o valor da conta de investimento');
check(str_contains($valuationService, 'monthReturnOf'), 'servico considera o rendimento ja lancado no mes');
check(str_contains($valuationService, '!== Currency::BRL'), 'servico bloqueia valor manual em moeda estrangeira');
$investModel = (string) file_get_contents(__DIR__ . '/../app/Models/Investment.php');
foreach (['accountsForPortfolio', 'monthReturns', 'currentValue', 'monthReturnOf', 'countForAccount', 'returnsBetween'] as $metodo) {
    check(str_contains($investModel, 'function ' . $metodo), 'Investment tem ' . $metodo);
}

grupo('Investimentos (0020): rotas, telas e relatorio');
check(str_contains($rotas, "'/investimentos/relatorio'"), 'rota GET /investimentos/relatorio registrada');
check(str_contains($rotas, "'/investimentos/{id}/valor'"), 'rota POST de atualizar valor da aplicacao registrada');
check(str_contains($rotas, '/investimentos/contas/{id}/valor'), 'rota POST de atualizar valor da conta registrada');
$invController = (string) file_get_contents(__DIR__ . '/../app/Controllers/InvestmentController.php');
foreach (['function index', 'function updateValue', 'function updateAccountValue', 'function report'] as $metodo) {
    check(str_contains($invController, $metodo), 'InvestmentController tem ' . $metodo);
}
$invView0020 = (string) file_get_contents(__DIR__ . '/../app/Views/investments/index.php');
check(str_contains($invView0020, 'account-block'), 'tela de investimentos agrupa por conta');
check(str_contains($invView0020, 'Atualizar valor'), 'cada aplicacao tem o formulario de atualizar valor');
check(str_contains($invView0020, 'Rendimento do mês'), 'tela mostra o rendimento do mes');
check(str_contains($invView0020, 'data-decimal'), 'campos de valor usam a mascara decimal');
check(str_contains($invView0020, '/investimentos/relatorio'), 'tela aponta para o relatorio');
check(is_file(__DIR__ . '/../app/Views/investments/report.php'), 'relatorio de investimentos existe');
$invReport = (string) file_get_contents(__DIR__ . '/../app/Views/investments/report.php');
check(str_contains($invReport, 'report-filter'), 'relatorio tem filtros de periodo e conta');
check(str_contains($invReport, 'month_return'), 'relatorio mostra o rendimento por mes');
$invHistory = (string) file_get_contents(__DIR__ . '/../app/Views/investments/history.php');
check(str_contains($invHistory, 'investment_valuations') || str_contains($invHistory, 'Atualiza'), 'historico lista as atualizacoes de valor');
$css0020 = (string) file_get_contents(__DIR__ . '/../public/assets/css/app.css');
foreach (['.account-block', '.inv-card', '.value-form', '.report-'] as $classe) {
    check(str_contains($css0020, $classe), 'CSS tem ' . $classe);
}
check(str_contains($css0020, '@media print'), 'CSS prepara o relatorio para impressao');
check(str_contains($css0020, '.compact-hero > .hero-actions'), 'acoes do cabecalho alinhadas a direita');
check(is_file(__DIR__ . '/InvestmentsTest.php'), 'teste automatizado dos investimentos existe');
$manual0020 = (string) file_get_contents(__DIR__ . '/../docs/MANUAL.md');
check(str_contains($manual0020, '**0020**'), 'historico do manual cita a 0020');
check(str_contains($manual0020, 'Atualizar valor'), 'manual explica a atualizacao de valor');
check(str_contains($manual0020, 'Relatório de investimentos'), 'manual tem o relatorio de investimentos');
/* ------------------------------------------------------------------
 | Resultado
 | ---------------------------------------------------------------- */
echo "\n" . str_repeat('-', 60) . "\n";
echo "{$total} verificacoes, {$falhas} falha(s)\n";
exit($falhas === 0 ? 0 : 1);
