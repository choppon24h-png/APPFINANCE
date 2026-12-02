<?php
namespace App\Models;

use App\Core\Model;

/**
 * Provedores de leitura com IA (tabela ai_providers).
 *
 * A chave fica criptografada em api_key_enc (AES-256-GCM, ver App\Services\Ai\KeyVault).
 * Este model nunca devolve a chave em claro.
 */
class AiProviderConfig extends Model
{
    protected string $table = 'ai_providers';

    public const PROVEDORES = [
        'claude' => [
            'label'        => 'Claude (Anthropic)',
            'model_padrao' => 'claude-sonnet-4-5',
            'modelos'      => ['claude-sonnet-4-5', 'claude-haiku-4-5', 'claude-opus-4-1'],
            'env'          => 'CLAUDE_API_KEY',
            'doc'          => 'https://console.anthropic.com/settings/keys',
            'aviso'        => '',
        ],
        'gemini' => [
            'label'        => 'Gemini (Google)',
            'model_padrao' => 'gemini-2.5-flash',
            'modelos'      => ['gemini-2.5-flash', 'gemini-2.5-pro', 'gemini-2.0-flash'],
            'env'          => 'GEMINI_API_KEY',
            'doc'          => 'https://aistudio.google.com/app/apikey',
            'aviso'        => 'Use uma chave de projeto com faturamento ativo. No nível gratuito, o Google pode usar '
                            . 'o conteúdo enviado para melhorar os produtos dele, o que não é adequado para cupons e contas.',
        ],
    ];

    /** @return array<string,object> provider => linha (sempre com os dois provedores) */
    public function todos(): array
    {
        $out = [];
        try {
            foreach ($this->pdo->query('SELECT * FROM ai_providers')->fetchAll() as $linha) {
                $out[(string) $linha->provider] = $linha;
            }
        } catch (\Throwable $e) {
            $out = [];
        }
        foreach (self::PROVEDORES as $chave => $cfg) {
            if (!isset($out[$chave])) {
                $out[$chave] = (object) [
                    'id'                    => 0,
                    'provider'              => $chave,
                    'enabled'               => 0,
                    'api_key_enc'           => null,
                    'api_key_hint'          => null,
                    'model'                 => $cfg['model_padrao'],
                    'price_input_per_mtok'  => 0,
                    'price_output_per_mtok' => 0,
                    'priority'              => $chave === 'claude' ? 1 : 2,
                    'last_test_at'          => null,
                    'last_test_ok'          => null,
                    'last_test_message'     => null,
                ];
            }
        }
        ksort($out);
        return $out;
    }

    public function find(string $provider): ?object
    {
        return $this->todos()[$provider] ?? null;
    }

    /** Provedores ligados, na ordem de prioridade. */
    public function ativos(): array
    {
        $out = [];
        foreach ($this->todos() as $chave => $linha) {
            if ((int) $linha->enabled === 1) {
                $out[$chave] = $linha;
            }
        }
        uasort($out, static fn ($a, $b) => [(int) $a->priority, $a->provider] <=> [(int) $b->priority, $b->provider]);
        return $out;
    }

    public function salvar(string $provider, array $dados): void
    {
        if (!isset(self::PROVEDORES[$provider])) {
            return;
        }
        $atual = $this->find($provider);
        $stmt = $this->pdo->prepare(
            'INSERT INTO ai_providers
                (provider, enabled, model, price_input_per_mtok, price_output_per_mtok,
                 priority, api_key_enc, api_key_hint)
             VALUES (:provider, :enabled, :model, :pin, :pout, :priority, :key, :hint)
             ON DUPLICATE KEY UPDATE
                enabled = VALUES(enabled), model = VALUES(model),
                price_input_per_mtok = VALUES(price_input_per_mtok),
                price_output_per_mtok = VALUES(price_output_per_mtok),
                priority = VALUES(priority),
                api_key_enc = VALUES(api_key_enc), api_key_hint = VALUES(api_key_hint)'
        );
        $stmt->execute([
            'provider' => $provider,
            'enabled'  => (int) (bool) ($dados['enabled'] ?? ($atual->enabled ?? 0)),
            'model'    => mb_substr((string) ($dados['model'] ?? ($atual->model ?? self::PROVEDORES[$provider]['model_padrao'])), 0, 80),
            'pin'      => (float) ($dados['price_input_per_mtok'] ?? ($atual->price_input_per_mtok ?? 0)),
            'pout'     => (float) ($dados['price_output_per_mtok'] ?? ($atual->price_output_per_mtok ?? 0)),
            'priority' => max(1, (int) ($dados['priority'] ?? ($atual->priority ?? 1))),
            'key'      => $dados['api_key_enc'] ?? ($atual->api_key_enc ?? null),
            'hint'     => $dados['api_key_hint'] ?? ($atual->api_key_hint ?? null),
        ]);
    }

    public function registrarTeste(string $provider, bool $ok, string $mensagem): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE ai_providers SET last_test_at = NOW(), last_test_ok = :ok, last_test_message = :msg
             WHERE provider = :provider'
        );
        $stmt->execute([
            'ok'       => $ok ? 1 : 0,
            'msg'      => mb_substr($mensagem, 0, 255),
            'provider' => $provider,
        ]);
    }
}
