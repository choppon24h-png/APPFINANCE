<?php
namespace App\Services\Ai;

use App\Core\Logger;
use App\Models\FeatureUsage;
use App\Models\Notification;
use App\Models\Setting;
use RuntimeException;

/**
 * Orquestra a leitura com IA: prioridade, reserva (fallback), custo, orçamento
 * e histórico. Não decide permissão nem cota — isso é do FeatureService.
 *
 * Se o provedor de prioridade 1 falhar (erro, timeout, JSON inválido), tenta o
 * de prioridade 2. Se os dois falharem, devolve ok=false e o DocumentController
 * segue com o leitor padrão.
 */
class AiDocumentReader
{
    private AiSettings $settings;

    /** @var array<string,DocumentVisionProvider>|null provedores injetados (testes) */
    private ?array $injetados;

    public function __construct(?AiSettings $settings = null, ?array $provedores = null)
    {
        $this->settings = $settings ?? new AiSettings();
        $this->injetados = $provedores;
    }

    public function disponivel(): bool
    {
        return $this->provedores() !== [];
    }

    /** @return array<int,string> nomes na ordem de tentativa */
    public function ordem(): array
    {
        return array_keys($this->provedores());
    }

    /**
     * @return array{ok:bool,data:?array,provider:?string,model:?string,tokens_in:int,
     *               tokens_out:int,cost_usd:float,ms:int,erro:?string,fallback:bool,tentativas:array}
     */
    public function ler(int $userId, string $caminho, string $mime): array
    {
        $provedores = $this->provedores();
        if ($provedores === []) {
            return $this->falha('Nenhum provedor de IA configurado', []);
        }

        $tentativas = [];
        $jaFalhou = false;
        $inicio = microtime(true);

        foreach ($provedores as $nome => $provedor) {
            try {
                $resultado = $provedor->ler($caminho, $mime);
                $ms = (int) round((microtime(true) - $inicio) * 1000);
                $custo = $this->settings->custo($nome, (int) $resultado['tokens_in'], (int) $resultado['tokens_out']);

                $this->registrar($userId, [
                    'provider'      => $nome,
                    'model'         => (string) ($resultado['model'] ?? $provedor->modelo()),
                    'input_tokens'  => (int) $resultado['tokens_in'],
                    'output_tokens' => (int) $resultado['tokens_out'],
                    'cost_usd'      => $custo,
                    'duration_ms'   => $ms,
                    'outcome'       => $jaFalhou ? 'fallback' : 'ok',
                    'detail'        => $jaFalhou ? 'Reserva após falha do provedor anterior' : null,
                ]);

                $this->conferirOrcamento($userId, $custo);

                return [
                    'ok'         => true,
                    'data'       => $resultado['data'],
                    'provider'   => $nome,
                    'model'      => (string) ($resultado['model'] ?? $provedor->modelo()),
                    'tokens_in'  => (int) $resultado['tokens_in'],
                    'tokens_out' => (int) $resultado['tokens_out'],
                    'cost_usd'   => $custo,
                    'ms'         => $ms,
                    'erro'       => null,
                    'fallback'   => $jaFalhou,
                    'tentativas' => $tentativas,
                ];
            } catch (\Throwable $e) {
                $jaFalhou = true;
                $mensagem = mb_substr($e->getMessage(), 0, 200);
                $tentativas[] = ['provider' => $nome, 'erro' => $mensagem];
                $this->registrar($userId, [
                    'provider' => $nome,
                    'model'    => $provedor->modelo(),
                    'outcome'  => 'error',
                    'detail'   => $mensagem,
                ]);
                Logger::warning('Leitura com IA falhou no provedor ' . $nome . ': ' . $mensagem);
            }
        }

        $this->registrar($userId, [
            'provider' => null,
            'outcome'  => 'fallback',
            'detail'   => 'Todos os provedores falharam; leitor padrão usado',
            'duration_ms' => (int) round((microtime(true) - $inicio) * 1000),
        ]);

        return $this->falha('Não foi possível ler com IA agora', $tentativas);
    }

    /** Teste de conexão da tela /admin/ia (imagem mínima, custo desprezível). */
    public function testar(string $provider): array
    {
        $provedores = $this->provedores();
        if (!isset($provedores[$provider])) {
            return ['ok' => false, 'mensagem' => 'Provedor desligado ou sem chave cadastrada'];
        }
        $arquivo = tempnam(sys_get_temp_dir(), 'somase_ai_');
        if ($arquivo === false) {
            return ['ok' => false, 'mensagem' => 'Não foi possível preparar o teste'];
        }
        file_put_contents($arquivo, base64_decode(self::PNG_TESTE));
        $inicio = microtime(true);
        try {
            $resultado = $provedores[$provider]->ler($arquivo, 'image/png');
            $ms = (int) round((microtime(true) - $inicio) * 1000);
            return [
                'ok'       => true,
                'mensagem' => 'Conexão OK em ' . $ms . ' ms (' . $resultado['model'] . ')',
                'ms'       => $ms,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'mensagem' => mb_substr($e->getMessage(), 0, 200)];
        } finally {
            @unlink($arquivo);
        }
    }

    /** PNG 8x8 branco: suficiente para validar chave, modelo e formato de resposta. */
    private const PNG_TESTE = 'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAIAQMAAAD+wSzIAAAABlBMVEX///+/v7+jQ3Y5AAAADklEQVQI12P4AIX8EAgALgAD/aNpbtEAAAAASUVORK5CYII=';

    /* ================================ INTERNO ================================= */

    /** @return array<string,DocumentVisionProvider> */
    private function provedores(): array
    {
        if ($this->injetados !== null) {
            return $this->injetados;
        }
        $out = [];
        foreach ($this->settings->ativos() as $nome => $linha) {
            $chave = $this->settings->chave($nome);
            if ($chave === null) {
                continue;
            }
            $modelo = $this->settings->modelo($nome);
            $provedor = $this->criar($nome, $chave, $modelo);
            if ($provedor !== null) {
                $out[$nome] = $provedor;
            }
        }
        return $out;
    }

    private function criar(string $nome, string $chave, string $modelo): ?DocumentVisionProvider
    {
        return match ($nome) {
            'claude' => new ClaudeProvider($chave, $modelo),
            'gemini' => new GeminiProvider($chave, $modelo),
            default  => null,
        };
    }

    private function registrar(int $userId, array $dados): void
    {
        try {
            $usage = new FeatureUsage();
            $dados['user_id'] = $userId;
            $dados['feature_key'] = 'ai_ocr';
            $usage->registrar($dados);
            if (($dados['outcome'] ?? '') !== 'error') {
                $usage->somarCusto($userId, 'ai_ocr', (float) ($dados['cost_usd'] ?? 0));
            }
        } catch (\Throwable $e) {
            Logger::warning('Falha ao registrar uso de IA: ' . $e->getMessage());
        }
    }

    /** Ao cruzar o orçamento: avisa o superadmin uma vez por mês. */
    private function conferirOrcamento(int $userId, float $custo): void
    {
        $orcamento = $this->settings->orcamento();
        if ($orcamento <= 0) {
            return;
        }
        try {
            $usage = new FeatureUsage();
            $gasto = $usage->custoMes('ai_ocr');
            if ($gasto < $orcamento) {
                return;
            }
            $periodo = FeatureUsage::periodo();
            $setting = new Setting();
            if ($setting->get('ai_budget_alert_period') === $periodo) {
                return;
            }
            $setting->set('ai_budget_alert_period', $periodo);
            $notificacao = new Notification();
            foreach (self::superadmins() as $adminId) {
                $notificacao->criar($adminId, [
                    'kind'       => 'ia_orcamento',
                    'level'      => 'critical',
                    'title'      => 'Orçamento mensal de IA atingido',
                    'message'    => 'As leituras com IA foram pausadas até o mês que vem (US$ '
                                    . number_format($gasto, 2, ',', '.') . ' de US$ '
                                    . number_format($orcamento, 2, ',', '.') . ').',
                    'url'        => '/admin/ia',
                    'dedupe_key' => 'ia_orcamento_' . $periodo,
                ]);
            }
            Logger::warning('Orçamento mensal de IA atingido: US$ ' . number_format($gasto, 4, '.', ''));
        } catch (\Throwable $e) {
            Logger::warning('Falha ao conferir orçamento de IA: ' . $e->getMessage());
        }
    }

    /** @return array<int,int> */
    private static function superadmins(): array
    {
        try {
            $pdo = \App\Core\Database::getInstance();
            $linhas = $pdo->query(
                "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE r.slug IN ('superadmin','admin') AND u.status = 'active'"
            )->fetchAll();
            return array_map(static fn ($l) => (int) $l->id, $linhas);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function falha(string $erro, array $tentativas): array
    {
        return [
            'ok'         => false,
            'data'       => null,
            'provider'   => null,
            'model'      => null,
            'tokens_in'  => 0,
            'tokens_out' => 0,
            'cost_usd'   => 0.0,
            'ms'         => 0,
            'erro'       => $erro,
            'fallback'   => false,
            'tentativas' => $tentativas,
        ];
    }
}
