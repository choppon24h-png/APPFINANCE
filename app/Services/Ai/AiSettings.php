<?php
namespace App\Services\Ai;

use App\Models\AiProviderConfig;
use App\Models\Setting;

/**
 * Reúne a configuração da leitura com IA: provedores, chaves, modelos, preços,
 * prioridade, orçamento mensal e textos de privacidade/dica.
 *
 * A chave do .env (CLAUDE_API_KEY / GEMINI_API_KEY) tem prioridade sobre a
 * chave cadastrada no admin — útil para não guardar segredo no banco em
 * produção. A tela mostra "definida no servidor" quando é esse o caso.
 */
class AiSettings
{
    private AiProviderConfig $config;
    private Setting $settings;

    public function __construct()
    {
        $this->config = new AiProviderConfig();
        $this->settings = new Setting();
    }

    /** @return array<string,object> */
    public function provedores(): array
    {
        return $this->config->todos();
    }

    /** @return array<string,object> ligados, em ordem de prioridade */
    public function ativos(): array
    {
        return $this->config->ativos();
    }

    public function chave(string $provider): ?string
    {
        $env = $this->chaveDoEnv($provider);
        if ($env !== null) {
            return $env;
        }
        $linha = $this->config->find($provider);
        if (!$linha) {
            return null;
        }
        $claro = KeyVault::descriptografar($linha->api_key_enc ?? null);
        return $claro !== null && trim($claro) !== '' ? trim($claro) : null;
    }

    /** 'env', 'admin' ou null. */
    public function origemChave(string $provider): ?string
    {
        if ($this->chaveDoEnv($provider) !== null) {
            return 'env';
        }
        $linha = $this->config->find($provider);
        if ($linha && KeyVault::descriptografar($linha->api_key_enc ?? null) !== null) {
            return 'admin';
        }
        return null;
    }

    public function mascarada(string $provider): string
    {
        $linha = $this->config->find($provider);
        $chave = $this->chave($provider);
        if ($chave === null) {
            return '';
        }
        if ($this->origemChave($provider) === 'admin') {
            return (string) ($linha->api_key_hint ?? '') !== ''
                ? (string) $linha->api_key_hint
                : KeyVault::mascarar($chave);
        }
        return KeyVault::mascarar($chave);
    }

    public function modelo(string $provider): string
    {
        $linha = $this->config->find($provider);
        $modelo = trim((string) ($linha->model ?? ''));
        if ($modelo !== '') {
            return $modelo;
        }
        // Modelo definido no .env (opcional) ou o padrão do provedor.
        $env = trim((string) ($_ENV[strtoupper($provider) . '_MODEL'] ?? getenv(strtoupper($provider) . '_MODEL') ?: ''));
        if ($env !== '') {
            return $env;
        }
        return (string) (AiProviderConfig::PROVEDORES[$provider]['model_padrao'] ?? '');
    }

    /** @return array{0:float,1:float} preço de entrada e saída por milhão de tokens */
    public function precos(string $provider): array
    {
        $linha = $this->config->find($provider);
        return [
            (float) ($linha->price_input_per_mtok ?? 0),
            (float) ($linha->price_output_per_mtok ?? 0),
        ];
    }

    public function custo(string $provider, int $tokensIn, int $tokensOut): float
    {
        [$entrada, $saida] = $this->precos($provider);
        return ($tokensIn / 1000000) * $entrada + ($tokensOut / 1000000) * $saida;
    }

    public function orcamento(): float
    {
        $doPainel = max(0, $this->settings->numero('ai_monthly_budget_usd', 0));
        if ($doPainel > 0) {
            return $doPainel;
        }
        // Teto opcional no .env, útil antes de configurar o painel.
        $env = trim((string) ($_ENV['AI_MONTHLY_BUDGET_USD'] ?? getenv('AI_MONTHLY_BUDGET_USD') ?: ''));
        return is_numeric(str_replace(',', '.', $env)) ? max(0, (float) str_replace(',', '.', $env)) : 0.0;
    }

    public function killSwitch(): bool
    {
        return $this->settings->bool('feature_kill_switch.ai_ocr', false);
    }

    public function avisoPrivacidade(): string
    {
        return (string) $this->settings->get(
            'ai_privacy_notice',
            'A imagem é enviada a um serviço de inteligência artificial apenas para ler os dados deste documento.'
        );
    }

    public function dicaAtiva(): bool
    {
        return $this->settings->bool('ai_reader_hint_enabled', true);
    }

    public function dicaTexto(): string
    {
        return (string) $this->settings->get(
            'ai_reader_hint_text',
            'Dica: a leitura com IA reconhece cupons e contas com mais precisão. Fale com o suporte para liberar no seu plano.'
        );
    }

    /** Algum provedor ligado e com chave? (o que a interface chama de "disponível") */
    public function algumConfigurado(): bool
    {
        foreach ($this->ativos() as $provider => $linha) {
            if ($this->chave($provider) !== null) {
                return true;
            }
        }
        return false;
    }

    private function chaveDoEnv(string $provider): ?string
    {
        $nome = (string) (AiProviderConfig::PROVEDORES[$provider]['env'] ?? '');
        if ($nome === '') {
            return null;
        }
        $valor = trim((string) ($_ENV[$nome] ?? getenv($nome) ?: ''));
        return $valor === '' ? null : $valor;
    }
}
