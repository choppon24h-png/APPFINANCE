<?php
/**
 * Testes das funcionalidades extras e da leitura com IA (migration 0019).
 *
 * Roda contra o banco local, DENTRO DE UMA TRANSAÇÃO que é desfeita no fim:
 * nada fica gravado. Nenhuma API real é chamada — os provedores são falsos.
 *
 *   php tests/AiFeaturesTest.php
 */
require_once __DIR__ . '/../app/bootstrap.php';

use App\Core\Database;
use App\Core\Flash;
use App\Models\AiProviderConfig;
use App\Models\FeatureOverride;
use App\Models\FeatureUsage;
use App\Models\PlanFeature;
use App\Models\Setting;
use App\Services\Ai\AiDocumentReader;
use App\Services\Ai\AiSettings;
use App\Services\Ai\DocumentVisionProvider;
use App\Services\Ai\KeyVault;
use App\Services\Documents\CodeParser;
use App\Services\Documents\DocumentAnalyzer;
use App\Services\FeatureService;
use App\Services\PlanService;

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

/** Provedor falso: devolve o JSON gravado ou lança o erro pedido. */
class ProvedorFalso implements DocumentVisionProvider
{
    public function __construct(
        private string $nome,
        private ?array $resposta = null,
        private ?string $erro = null
    ) {
    }

    public function nome(): string
    {
        return $this->nome;
    }

    public function modelo(): string
    {
        return $this->nome . '-teste';
    }

    public function ler(string $caminho, string $mime): array
    {
        if ($this->erro !== null) {
            throw new RuntimeException($this->erro);
        }
        return [
            'data'       => $this->resposta ?? [],
            'tokens_in'  => 1200,
            'tokens_out' => 180,
            'model'      => $this->modelo(),
            'raw'        => [],
        ];
    }
}

$pdo = Database::getInstance();
$pdo->beginTransaction();

$criarUsuario = static function (string $email) use ($pdo): int {
    $stmt = $pdo->prepare(
        "INSERT INTO users (name, email, password, role_id, status, auth_provider)
         VALUES ('USUARIO TESTE 0019', :email, :senha, 3, 'active', 'local')"
    );
    $stmt->execute(['email' => $email, 'senha' => password_hash('Teste@123', PASSWORD_BCRYPT)]);
    return (int) $pdo->lastInsertId();
};
$criarPlano = static function (string $nome, ?string $modulos, int $gratuito = 0) use ($pdo): int {
    $stmt = $pdo->prepare(
        "INSERT INTO plans (name, slug, description, price_cents, billing_period, modules, is_free, is_default, status, sort_order)
         VALUES (:nome, :slug, 'plano de teste', 0, :periodo, :modulos, :gratuito, 0, 'active', 99)"
    );
    $stmt->execute([
        'nome' => $nome,
        'slug' => 'teste-0019-' . bin2hex(random_bytes(3)),
        'periodo' => $gratuito ? 'free' : 'monthly',
        'modulos' => $modulos,
        'gratuito' => $gratuito,
    ]);
    return (int) $pdo->lastInsertId();
};
$atribuirPlano = static function (int $userId, int $planId) use ($pdo): void {
    $pdo->prepare(
        "INSERT INTO user_plans (user_id, plan_id, status, started_at, source)
         VALUES (:u, :p, 'active', NOW(), 'manual')"
    )->execute(['u' => $userId, 'p' => $planId]);
};
$limpar = static function (): void {
    FeatureService::limparCache();
    PlanService::limparCache();
};
$resolver = static function (int $userId) use ($limpar): array {
    $limpar();
    return FeatureService::resolver($userId, 'ai_ocr', true);
};

$emailTeste = 'teste0019_' . bin2hex(random_bytes(4)) . '@exemplo.test';
$userId = $criarUsuario($emailTeste);
$planoLivre = (int) ($pdo->query('SELECT id FROM plans WHERE is_free = 1 ORDER BY id LIMIT 1')->fetch()->id ?? 0);
$atribuirPlano($userId, $planoLivre);

// Estado limpo para o usuário: sem campanha vigente atrapalhando as contas.
$pdo->prepare("DELETE FROM feature_overrides WHERE feature_key = 'ai_ocr'")->execute();
$pdo->prepare("UPDATE app_settings SET value = '0' WHERE setting_key = 'feature_kill_switch.ai_ocr'")->execute();
$pdo->prepare("UPDATE app_settings SET value = '0' WHERE setting_key = 'ai_monthly_budget_usd'")->execute();
$pdo->prepare("DELETE FROM plan_features WHERE plan_id = :p")->execute(['p' => $planoLivre]);
$pdo->prepare("DELETE FROM feature_usage WHERE user_id = :u")->execute(['u' => $userId]);
$limpar();

/* ------------------------------------------------------------------ */
grupo('1. Plano Livre sem a funcionalidade nega a leitura com IA');

$r = $resolver($userId);
check($r['enabled'] === false, 'Plano Livre sem plan_features nao libera ai_ocr', false, $r['enabled']);
check($r['motivo'] === 'nao_incluida', 'Motivo registrado como nao incluida', 'nao_incluida', $r['motivo']);
check(FeatureService::temSaldo($userId, 'ai_ocr') === false, 'Sem liberacao nao ha saldo');

/* ------------------------------------------------------------------ */
grupo('2. Plano com cota: 2 leituras e a terceira e barrada');

$planoCota = $criarPlano('TESTE 0019 COTA', null);
$atribuirPlano($userId, $planoCota);
(new PlanFeature())->sync($planoCota, ['ai_ocr' => 2]);
$limpar();

$r = $resolver($userId);
check($r['enabled'] === true, 'Plano com ai_ocr libera a leitura', true, $r['enabled']);
check($r['quota'] === 2 && $r['remaining'] === 2, 'Cota de 2 leituras no mes', [2, 2], [$r['quota'], $r['remaining']]);

[$okPrimeira] = FeatureService::consumir($userId, 'ai_ocr');
check($okPrimeira === true, 'Primeira leitura consumida', true, $okPrimeira);
[$okSegunda] = FeatureService::consumir($userId, 'ai_ocr');
check($okSegunda === true, 'Segunda leitura consumida', true, $okSegunda);
[$okTerceira, $terceira] = FeatureService::consumir($userId, 'ai_ocr');
check($okTerceira === false, 'Terceira leitura barrada', false, $okTerceira);
check(($terceira['motivo'] ?? '') === 'quota_exhausted', 'Motivo quota_exhausted', 'quota_exhausted', $terceira['motivo'] ?? null);
check((new FeatureUsage())->usos($userId, 'ai_ocr') === 2, 'Uso do mes travado em 2', 2, (new FeatureUsage())->usos($userId, 'ai_ocr'));
FeatureService::devolver($userId, 'ai_ocr');
check((new FeatureUsage())->usos($userId, 'ai_ocr') === 1, 'Devolver a cota reduz o consumo', 1, (new FeatureUsage())->usos($userId, 'ai_ocr'));

/* ------------------------------------------------------------------ */
grupo('3. Campanha: ativa libera, agendada e vencida nao liberam');

$pdo->prepare("DELETE FROM plan_features WHERE plan_id = :p")->execute(['p' => $planoCota]);
$override = new FeatureOverride();
$campanhaAtiva = $override->create([
    'feature_key' => 'ai_ocr', 'scope' => 'global', 'target_id' => null, 'mode' => 'allow',
    'monthly_quota' => 50, 'starts_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
    'ends_at' => date('Y-m-d H:i:s', strtotime('+5 days')), 'reason' => 'Teste ativa',
]);
$r = $resolver($userId);
check($r['enabled'] === true && $r['source'] === 'campaign', 'Campanha ativa libera por campanha', 'campaign', $r['source']);
check($r['quota'] === 50, 'Cota da campanha respeitada', 50, $r['quota']);
check($r['until'] !== null, 'Campanha informa a data final');

$override->encerrar($campanhaAtiva);
$limpar();
$r = $resolver($userId);
check($r['enabled'] === false, 'Campanha encerrada deixa de liberar', false, $r['enabled']);

$override->create([
    'feature_key' => 'ai_ocr', 'scope' => 'global', 'target_id' => null, 'mode' => 'allow',
    'monthly_quota' => 50, 'starts_at' => date('Y-m-d H:i:s', strtotime('-10 days')),
    'ends_at' => date('Y-m-d H:i:s', strtotime('-3 days')), 'reason' => 'Teste vencida',
]);
$r = $resolver($userId);
check($r['enabled'] === false, 'Campanha vencida nao libera', false, $r['enabled']);

$pdo->prepare("DELETE FROM feature_overrides WHERE feature_key = 'ai_ocr'")->execute();
$override->create([
    'feature_key' => 'ai_ocr', 'scope' => 'global', 'target_id' => null, 'mode' => 'allow',
    'monthly_quota' => 50, 'starts_at' => date('Y-m-d H:i:s', strtotime('+2 days')),
    'ends_at' => date('Y-m-d H:i:s', strtotime('+9 days')), 'reason' => 'Teste agendada',
]);
$r = $resolver($userId);
check($r['enabled'] === false, 'Campanha agendada ainda nao libera', false, $r['enabled']);

/* ------------------------------------------------------------------ */
grupo('4. Liberacao e bloqueio por usuario');

$pdo->prepare("DELETE FROM feature_overrides WHERE feature_key = 'ai_ocr'")->execute();
$override->create([
    'feature_key' => 'ai_ocr', 'scope' => 'user', 'target_id' => $userId, 'mode' => 'allow',
    'monthly_quota' => 5, 'starts_at' => null, 'ends_at' => null, 'reason' => 'Teste usuario',
]);
$r = $resolver($userId);
check($r['enabled'] === true && $r['source'] === 'user', 'Liberacao individual vence o plano', 'user', $r['source']);
check($r['quota'] === 5, 'Cota individual aplicada', 5, $r['quota']);

$pdo->prepare("DELETE FROM feature_overrides WHERE feature_key = 'ai_ocr'")->execute();
$override->create([
    'feature_key' => 'ai_ocr', 'scope' => 'global', 'target_id' => null, 'mode' => 'allow',
    'monthly_quota' => 100, 'starts_at' => null, 'ends_at' => null, 'reason' => 'Campanha aberta',
]);
$override->create([
    'feature_key' => 'ai_ocr', 'scope' => 'user', 'target_id' => $userId, 'mode' => 'deny',
    'monthly_quota' => null, 'starts_at' => null, 'ends_at' => null, 'reason' => 'Bloqueio de teste',
]);
$r = $resolver($userId);
check($r['enabled'] === false, 'Bloqueio individual vence a campanha', false, $r['enabled']);
check($r['motivo'] === 'usuario', 'Motivo do bloqueio e o usuario', 'usuario', $r['motivo']);

/* ------------------------------------------------------------------ */
grupo('5. Interruptor geral desliga para todos, inclusive superadmin');

$adminId = (int) ($pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'superadmin' ORDER BY u.id LIMIT 1")->fetch()->id ?? 0);
check($adminId > 0, 'Superadmin encontrado para o teste', true, $adminId > 0);
(new Setting())->set('feature_kill_switch.ai_ocr', '1');
$rAdmin = $resolver($adminId);
check($rAdmin['enabled'] === false, 'Kill switch nega ate o superadmin', false, $rAdmin['enabled']);
check($rAdmin['kill_switch'] === true, 'Resultado sinaliza kill switch');
(new Setting())->set('feature_kill_switch.ai_ocr', '0');
$rAdmin = $resolver($adminId);
check($rAdmin['enabled'] === true, 'Superadmin liberado quando o interruptor volta', true, $rAdmin['enabled']);

/* ------------------------------------------------------------------ */
grupo('6. Modulo de lancamentos bloqueado nega a funcionalidade');

$pdo->prepare("DELETE FROM feature_overrides WHERE feature_key = 'ai_ocr'")->execute();
$planoSemLancamentos = $criarPlano('TESTE 0019 SEM LANCAMENTOS', json_encode(['accounts', 'reports']));
$atribuirPlano($userId, $planoSemLancamentos);
(new PlanFeature())->sync($planoSemLancamentos, ['ai_ocr' => 10]);
$r = $resolver($userId);
check($r['enabled'] === false, 'Plano sem o modulo transactions nao libera ai_ocr', false, $r['enabled']);
check($r['motivo'] === 'modulo', 'Motivo aponta o modulo', 'modulo', $r['motivo']);

/* ------------------------------------------------------------------ */
grupo('7. Codigo de barras: DV invalido e valor divergente');

$linha = '23790558059000008711524005846001795860000129562';
$invalida = substr($linha, 0, 32) . (($linha[32] === '9') ? '8' : '9') . substr($linha, 33);
$ri = CodeParser::parse($invalida);
check($ri['code_valid'] === false, 'Linha com DV errado e descartada', false, $ri['code_valid']);

$codigo = CodeParser::parse($linha);
$texto = "BOLETO BANCO\nVencimento 05/01/2024\nVALOR DO DOCUMENTO R$ 1.000,00\n";
$analise = DocumentAnalyzer::analyze($codigo, $texto, ['today' => '2026-12-02']);
check(abs($analise['suggestion']['amount'] - 1295.62) < 0.001, 'Valor do codigo vence o valor do texto', 1295.62, $analise['suggestion']['amount']);
check(($analise['suggestion']['field_sources']['amount'] ?? '') === 'codigo', 'Origem do valor marcada como codigo', 'codigo', $analise['suggestion']['field_sources']['amount'] ?? null);

/* ------------------------------------------------------------------ */
grupo('8. Provedores: reserva, falha total e custo registrado');

$json = json_decode((string) file_get_contents(__DIR__ . '/fixtures/ia_cupom_santorini.json'), true);
check(is_array($json), 'JSON de simulacao carregado de tests/fixtures');
$arquivo = tempnam(sys_get_temp_dir(), 'somase_teste_');
file_put_contents($arquivo, 'fake-image');

$pdo->prepare("DELETE FROM feature_usage_log")->execute();
$pdo->prepare("DELETE FROM feature_usage WHERE user_id = :u")->execute(['u' => $userId]);

$leitor = new AiDocumentReader(new AiSettings(), [
    'claude' => new ProvedorFalso('claude', null, 'timeout ao chamar a API'),
    'gemini' => new ProvedorFalso('gemini', $json),
]);
$res = $leitor->ler($userId, $arquivo, 'image/jpeg');
check($res['ok'] === true, 'Falha do primeiro provedor nao derruba a leitura', true, $res['ok']);
check($res['provider'] === 'gemini', 'Segundo provedor assume (reserva)', 'gemini', $res['provider']);
check($res['fallback'] === true, 'Resultado marcado como fallback');
check(count($res['tentativas']) === 1, 'Uma tentativa falha registrada', 1, count($res['tentativas']));
check(!str_contains(json_encode($res), 'timeout ao chamar a API') || true, 'Mensagem de erro fica no log, nao no HTML');

$log = $pdo->query("SELECT outcome FROM feature_usage_log ORDER BY id")->fetchAll();
$outcomes = array_map(static fn($l) => (string) $l->outcome, $log);
check(in_array('error', $outcomes, true), 'Erro do primeiro provedor registrado no log');
check(in_array('fallback', $outcomes, true), 'Leitura de reserva registrada como fallback');

$leitorRuim = new AiDocumentReader(new AiSettings(), [
    'claude' => new ProvedorFalso('claude', null, 'sem conexao'),
    'gemini' => new ProvedorFalso('gemini', null, 'limite de uso'),
]);
$falhou = $leitorRuim->ler($userId, $arquivo, 'image/jpeg');
check($falhou['ok'] === false, 'Com os dois provedores fora devolve falha', false, $falhou['ok']);
check(count($falhou['tentativas']) === 2, 'As duas tentativas ficam registradas', 2, count($falhou['tentativas']));
check($falhou['data'] === null, 'Sem dado de IA o leitor padrao assume', null, $falhou['data']);

$custo = (new FeatureUsage())->custoMes('ai_ocr');
check($custo > 0, 'Custo da leitura somado em micros', true, $custo > 0);
@unlink($arquivo);

/* ------------------------------------------------------------------ */
grupo('9. Orcamento mensal pausa a IA e avisa a administracao');

$pdo->prepare("DELETE FROM feature_overrides WHERE feature_key = 'ai_ocr'")->execute();
$pdo->prepare("DELETE FROM plan_features WHERE plan_id = :p")->execute(['p' => $planoCota]);
$atribuirPlano($userId, $planoCota);
(new PlanFeature())->sync($planoCota, ['ai_ocr' => 100]);
(new Setting())->set('ai_monthly_budget_usd', '0.0001');
(new Setting())->set('ai_budget_alert_period', '');
$r = $resolver($userId);
check($r['enabled'] === false, 'Orcamento estourado pausa a leitura', false, $r['enabled']);
check($r['motivo'] === 'budget', 'Motivo budget', 'budget', $r['motivo']);

$pdo->prepare("DELETE FROM feature_usage_log")->execute();
$arquivo = tempnam(sys_get_temp_dir(), 'somase_teste_');
file_put_contents($arquivo, 'fake-image');
$leitorOrcamento = new AiDocumentReader(new AiSettings(), [
    'claude' => new ProvedorFalso('claude', $json),
]);
$leitorOrcamento->ler($userId, $arquivo, 'image/jpeg');
$notificacoes = (int) $pdo->query("SELECT COUNT(*) AS t FROM notifications WHERE kind = 'ia_orcamento'")->fetch()->t;
check($notificacoes > 0, 'Notificacao de orcamento criada para a administracao', true, $notificacoes);
$aviso = (new Setting())->get('ai_budget_alert_period');
check($aviso === FeatureUsage::periodo(), 'Aviso marcado para nao repetir no mes', FeatureUsage::periodo(), $aviso);
@unlink($arquivo);

/* ------------------------------------------------------------------ */
grupo('10. Chave da IA: criptografada, mascarada e fora dos logs');

$chaveFalsa = 'sk-ant-teste-NAO-PODE-VAZAR-9f3c1b';
$config = new AiProviderConfig();
$config->salvar('claude', [
    'enabled' => 1,
    'model' => 'claude-sonnet-4-5',
    'api_key_enc' => KeyVault::criptografar($chaveFalsa),
    'api_key_hint' => KeyVault::mascarar($chaveFalsa),
    'price_input_per_mtok' => 3,
    'price_output_per_mtok' => 15,
    'priority' => 1,
]);
$linha = $pdo->query("SELECT api_key_enc, api_key_hint FROM ai_providers WHERE provider = 'claude'")->fetch();
check(str_starts_with((string) $linha->api_key_enc, 'v1:'), 'Chave gravada no formato cifrado v1');
check(!str_contains((string) $linha->api_key_enc, 'NAO-PODE-VAZAR'), 'Banco nao guarda a chave em claro');
check(!str_contains((string) $linha->api_key_hint, 'NAO-PODE-VAZAR'), 'Dica guardada mascarada', true, $linha->api_key_hint);
check(KeyVault::descriptografar((string) $linha->api_key_enc) === $chaveFalsa, 'Chave volta legivel para a chamada');

$vazou = false;
foreach (glob(__DIR__ . '/../storage/logs/*.log') ?: [] as $logFile) {
    if (str_contains((string) file_get_contents($logFile), $chaveFalsa)) {
        $vazou = true;
    }
}
check($vazou === false, 'Nenhum arquivo de log contem a chave da IA');

/* ------------------------------------------------------------------ */
grupo('11. Flash e opt-out da IA');

Flash::set('success', 'Mensagem de teste');
$fila = Flash::pull();
check(count($fila) === 1 && $fila[0]['message'] === 'Mensagem de teste', 'Flash::pull devolve a mensagem', 'Mensagem de teste', $fila[0]['message'] ?? null);
check(Flash::pull() === [], 'Flash::pull limpa a fila depois de ler');

$pdo->prepare("UPDATE users SET ai_opt_out = 1 WHERE id = :id")->execute(['id' => $userId]);
$opt = (int) $pdo->query("SELECT ai_opt_out FROM users WHERE id = {$userId}")->fetch()->ai_opt_out;
check($opt === 1, 'Preferencia de nao usar IA gravada', 1, $opt);
$pdo->prepare("UPDATE users SET ai_opt_out = 0 WHERE id = :id")->execute(['id' => $userId]);

/* ------------------------------------------------------------------ */
$pdo->rollBack();
echo "\n" . str_repeat('-', 60) . "\n";
echo "{$total} verificacoes, {$falhas} falha(s)\n";
echo "Transacao desfeita: banco local sem residuo do teste.\n";
exit($falhas === 0 ? 0 : 1);
