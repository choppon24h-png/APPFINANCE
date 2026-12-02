<?php
namespace App\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Logger;
use App\Models\AiProviderConfig;
use App\Models\FeatureUsage;
use App\Models\Setting;
use App\Services\Ai\AiDocumentReader;
use App\Services\Ai\AiSettings;
use App\Services\Ai\KeyVault;
use App\Services\FeatureService;
use App\Support\Features;
use Throwable;

/**
 * Leitura de documentos com IA: provedores, chaves, modelos, preços e orçamento.
 *
 * A chave é gravada criptografada (AES-256-GCM com APP_SECRET) e exibida
 * mascarada. Chave definida no .env (CLAUDE_API_KEY / GEMINI_API_KEY) tem
 * prioridade e aparece como "definida no servidor". Nada de chave em log,
 * auditoria ou HTML.
 */
class AdminAiController extends Controller
{
    public function index(): void
    {
        $settings = new AiSettings();
        $config = new AiProviderConfig();
        $uso = new FeatureUsage();
        $resolucao = FeatureService::resolver((int) (Auth::user()->id ?? 0), 'ai_ocr', true);

        $cartoes = [];
        foreach ($config->todos() as $chave => $linha) {
            $cartoes[$chave] = [
                'linha'    => $linha,
                'meta'     => AiProviderConfig::PROVEDORES[$chave],
                'modelo'   => $settings->modelo($chave),
                'origem'   => $settings->origemChave($chave),
                'mascara'  => $settings->mascarada($chave),
                'temChave' => $settings->chave($chave) !== null,
            ];
        }

        $this->view('admin/ai', [
            'title'      => 'Leitura com IA',
            'cartoes'    => $cartoes,
            'config'     => $settings,
            'orcamento'  => $settings->orcamento(),
            'gasto'      => $uso->custoMes('ai_ocr'),
            'usos'       => $uso->totalMes('ai_ocr'),
            'resumo'     => $uso->resumoMes('ai_ocr'),
            'ranking'    => $uso->ranking('ai_ocr', null, 5),
            'ultimos'    => $uso->ultimos(12),
            'periodo'    => FeatureUsage::periodo(),
            'kill'       => $settings->killSwitch(),
            'alerta'     => (new Setting())->get('ai_budget_alert_period') === FeatureUsage::periodo(),
            'resolucao'  => $resolucao,
            'feature'    => Features::get('ai_ocr'),
            'csrf'       => $this->csrfToken(),
        ]);
    }

    /** Salva um provedor (ligar/desligar, chave, modelo, preços e prioridade). */
    public function salvar(): void
    {
        $provider = (string) ($_POST['provider'] ?? '');
        if (!isset(AiProviderConfig::PROVEDORES[$provider])) {
            Flash::error('Provedor desconhecido.');
            $this->redirect('/admin/ia');
        }
        try {
            $dados = [
                'enabled'               => !empty($_POST['enabled']) ? 1 : 0,
                'model'                 => trim((string) ($_POST['model'] ?? '')),
                'price_input_per_mtok'  => $this->numero($_POST['price_input_per_mtok'] ?? 0),
                'price_output_per_mtok' => $this->numero($_POST['price_output_per_mtok'] ?? 0),
                'priority'              => max(1, (int) ($_POST['priority'] ?? 1)),
            ];

            $novaChave = trim((string) ($_POST['api_key'] ?? ''));
            if ($novaChave !== '') {
                $criptografada = KeyVault::criptografar($novaChave);
                if ($criptografada === null) {
                    throw new \InvalidArgumentException(
                        'Não foi possível criptografar a chave. Confira o APP_SECRET do .env.'
                    );
                }
                $dados['api_key_enc'] = $criptografada;
                $dados['api_key_hint'] = KeyVault::mascarar($novaChave);
            }
            if (!empty($_POST['limpar_chave'])) {
                $dados['api_key_enc'] = null;
                $dados['api_key_hint'] = null;
            }

            (new AiProviderConfig())->salvar($provider, $dados);
            FeatureService::limparCache();

            // A chave nunca vai para a auditoria: só o nome do provedor e o modelo.
            AuditLogger::log('ai_provider_update', 'ai_provider', null, [
                'provider' => $provider,
                'enabled'  => $dados['enabled'],
                'model'    => $dados['model'],
                'chave_alterada' => $novaChave !== '' ? 1 : 0,
            ]);
            Flash::success('Provedor ' . AiProviderConfig::PROVEDORES[$provider]['label'] . ' salvo.');
        } catch (Throwable $e) {
            Logger::warning('ai.salvar_falhou', ['provider' => $provider, 'erro' => $e->getMessage()]);
            Flash::error($e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível salvar o provedor.');
        }
        $this->redirect('/admin/ia');
    }

    /** Orçamento mensal, dica do leitor e aviso de privacidade. */
    public function config(): void
    {
        try {
            $orcamento = $this->numero($_POST['ai_monthly_budget_usd'] ?? 0);
            $setting = new Setting();
            $setting->set('ai_monthly_budget_usd', number_format(max(0, $orcamento), 2, '.', ''));
            $setting->set('ai_reader_hint_enabled', empty($_POST['ai_reader_hint_enabled']) ? '0' : '1');
            $setting->set('ai_reader_hint_text', trim((string) ($_POST['ai_reader_hint_text'] ?? '')));
            $setting->set('ai_privacy_notice', trim((string) ($_POST['ai_privacy_notice'] ?? '')));
            FeatureService::limparCache();
            AuditLogger::log('ai_settings_update', 'ai', null, ['orcamento' => $orcamento]);
            Flash::success('Configuração de IA salva.');
        } catch (Throwable $e) {
            Logger::warning('ai.config_falhou', ['erro' => $e->getMessage()]);
            Flash::error('Não foi possível salvar a configuração.');
        }
        $this->redirect('/admin/ia');
    }

    /** "Testar conexão": faz uma leitura mínima e guarda o resultado. */
    public function testar(string $provider): void
    {
        if (!isset(AiProviderConfig::PROVEDORES[$provider])) {
            Flash::error('Provedor desconhecido.');
            $this->redirect('/admin/ia');
        }
        $leitor = new AiDocumentReader();
        $resultado = $leitor->testar($provider);
        (new AiProviderConfig())->registrarTeste($provider, $resultado['ok'], $resultado['mensagem']);
        AuditLogger::log('ai_provider_test', 'ai_provider', null, [
            'provider' => $provider,
            'ok'       => $resultado['ok'] ? 1 : 0,
        ]);
        if ($resultado['ok']) {
            Flash::success($resultado['mensagem']);
        } else {
            Flash::error('Falha no teste: ' . $resultado['mensagem']);
        }
        $this->redirect('/admin/ia');
    }

    private function numero(mixed $valor): float
    {
        $texto = preg_replace('/[^\d,.]/', '', (string) ($valor ?? ''));
        if ($texto === null || $texto === '') {
            return 0.0;
        }
        if (str_contains($texto, ',') && str_contains($texto, '.')) {
            $texto = str_replace('.', '', $texto);
        }
        $texto = str_replace(',', '.', $texto);
        return is_numeric($texto) ? (float) $texto : 0.0;
    }
}
