<?php
namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Models\Plan;
use App\Models\UserPlan;
use App\Models\Voucher;
use App\Support\PlanModules;
use Throwable;

/**
 * Regras de plano de acesso.
 *
 * Ideia central: o plano não é uma permissão de perfil (roles/permissions) —
 * é uma ASSINATURA. O administrador e o superadministrador nunca são
 * limitados; o usuário comum entra no plano livre ao se cadastrar e pode
 * ganhar um plano pago por voucher ou por ajuste do administrador.
 *
 * Quando o prazo vence e `plan_settings.lock_expired` está ligado, o sistema
 * trava as telas de trabalho e deixa apenas o painel do usuário (para inserir
 * um voucher), o manual e a saída.
 */
class PlanService
{
    private static ?array $settings = null;
    private static array $cacheResumo = [];

    /* ============================== CONFIGURAÇÃO ============================== */

    public static function settings(): array
    {
        if (self::$settings !== null) {
            return self::$settings;
        }
        $pdo = Database::getInstance();
        $linha = $pdo->query('SELECT * FROM plan_settings WHERE id = 1')->fetch();
        if (!$linha) {
            try {
                $pdo->exec("INSERT INTO plan_settings (id, voucher_enabled, lock_expired) VALUES (1, 0, 1)");
            } catch (Throwable $e) {
                // corrida entre duas requisições: segue com os valores padrão
            }
            $linha = $pdo->query('SELECT * FROM plan_settings WHERE id = 1')->fetch();
        }
        return self::$settings = [
            'free_plan_id'       => $linha->free_plan_id ?? null,
            'voucher_enabled'    => (int) ($linha->voucher_enabled ?? 0),
            'voucher_days'       => $linha->voucher_days ?? null,
            'voucher_valid_days' => $linha->voucher_valid_days ?? null,
            'lock_expired'       => (int) ($linha->lock_expired ?? 1),
        ];
    }

    public static function limparCache(): void
    {
        self::$settings = null;
        self::$cacheResumo = [];
    }

    public static function salvarSettings(array $dados): void
    {
        self::settings();
        Database::getInstance()->prepare("
            UPDATE plan_settings
               SET free_plan_id = :free_plan, voucher_enabled = :enabled, voucher_days = :dias,
                   voucher_valid_days = :validade, lock_expired = :trava, updated_at = NOW()
             WHERE id = 1
        ")->execute([
            'free_plan' => $dados['free_plan_id'] ?? null,
            'enabled'   => (int) ($dados['voucher_enabled'] ?? 0),
            'dias'      => $dados['voucher_days'] ?? null,
            'validade'  => $dados['voucher_valid_days'] ?? null,
            'trava'     => (int) ($dados['lock_expired'] ?? 1),
        ]);
        self::limparCache();
    }

    /* ================================ CONSULTA =============================== */

    /** Administração nunca é limitada por plano. */
    public static function isento(?object $usuario = null): bool
    {
        $usuario ??= Auth::user();
        if (!$usuario) {
            return false;
        }
        return ($usuario->role_slug ?? '') === 'superadmin'
            || Auth::can('access_admin_panel');
    }

    /**
     * Resumo do plano do usuário, já pronto para a tela.
     *
     * @return array{plano:?object,assinatura:?object,dias:?int,expira:?string,
     *               vencido:bool,bloqueado:bool,modulos:?array,isento:bool,origem:?string}
     */
    public static function resumo(int $userId, bool $garantir = true): array
    {
        $chave = $userId . '|' . (int) $garantir;
        if (isset(self::$cacheResumo[$chave])) {
            return self::$cacheResumo[$chave];
        }

        (new UserPlan())->expirarVencidas();

        $assinaturas = new UserPlan();
        $assinatura = $assinaturas->ativa($userId);
        $historico = false;
        if (!$assinatura) {
            $historico = $assinaturas->temHistorico($userId);
            if (!$historico && $garantir) {
                self::garantirPlanoLivre($userId);
                $assinatura = $assinaturas->ativa($userId);
                $historico = $assinatura !== null;
            }
        }

        $isento = self::isento();
        $vencido = false;
        $dias = null;

        if ($assinatura) {
            if (!empty($assinatura->expires_at)) {
                $expiraTs = strtotime((string) $assinatura->expires_at);
                $restante = (int) ceil(($expiraTs - time()) / 86400);
                $dias = max(0, $restante);
                $vencido = $expiraTs < time();
            }
        } elseif ($historico) {
            // Assinatura vencida e encerrada: fica bloqueado até resgatar um código.
            $vencido = true;
            $dias = 0;
        }

        $bloqueado = $vencido && !$isento && (int) self::settings()['lock_expired'] === 1;

        $modulos = $assinatura ? PlanModules::normalizar($assinatura->plan_modules ?? null) : null;
        if ($isento) {
            $modulos = null; // administração vê tudo
        }

        return self::$cacheResumo[$chave] = [
            'plano'      => $assinatura ? (object) [
                'id'             => (int) $assinatura->plan_id,
                'name'           => $assinatura->plan_name,
                'slug'           => $assinatura->plan_slug,
                'price_cents'    => (int) $assinatura->price_cents,
                'billing_period' => $assinatura->billing_period,
                'is_free'        => (int) $assinatura->is_free,
                'duration_days'  => $assinatura->plan_duration_days,
            ] : null,
            'assinatura' => $assinatura,
            'dias'       => $dias,
            'expira'     => $assinatura->expires_at ?? null,
            'vencido'    => $vencido,
            'bloqueado'  => $bloqueado,
            'modulos'    => $modulos,
            'isento'     => $isento,
            'origem'     => $assinatura->source ?? null,
        ];
    }

    public static function podeModulo(int $userId, string $modulo): bool
    {
        $resumo = self::resumo($userId);
        if ($resumo['isento']) {
            return true;
        }
        if ($resumo['bloqueado']) {
            return false;
        }
        if ($resumo['modulos'] === null) {
            return true; // plano sem restrição de módulos
        }
        return in_array($modulo, $resumo['modulos'], true);
    }

    /** @return array<int,string>|null null = todos */
    public static function modulosLiberados(int $userId): ?array
    {
        return self::resumo($userId)['modulos'];
    }

    /* ============================== ATRIBUIÇÃO =============================== */

    /**
     * Dá o plano livre a quem ainda não tem assinatura (cadastro novo).
     * Usa a duração configurada no plano (NULL = indefinido).
     */
    public static function garantirPlanoLivre(int $userId): void
    {
        $planos = new Plan();
        $plano = $planos->padrao();
        if (!$plano) {
            return;
        }
        if ((new UserPlan())->ativa($userId)) {
            return;
        }
        $dias = $plano->duration_days === null ? null : (int) $plano->duration_days;
        (new UserPlan())->atribuir($userId, (int) $plano->id, $dias, 'signup', null, 'Plano livre no cadastro');
        self::limparCache();
    }

    /**
     * Aplica um plano ao usuário (admin ou voucher).
     *
     * @param int|null $dias null = indefinido
     */
    public static function aplicar(
        int $userId,
        int $planId,
        ?int $dias = null,
        string $origem = 'manual',
        ?int $voucherId = null,
        ?string $notas = null,
        ?int $criadoPor = null
    ): void {
        (new UserPlan())->atribuir($userId, $planId, $dias, $origem, $voucherId, $notas, $criadoPor);
        self::limparCache();
    }

    /* ================================ VOUCHER ================================ */

    public static function voucherLigado(): bool
    {
        return (int) self::settings()['voucher_enabled'] === 1;
    }

    /**
     * Gera um código por usuário (somente para quem ainda não tem código
     * ativo daquele plano).
     *
     * @param array<int,int> $userIds
     * @return array{criados:array<int,object>,existentes:int}
     */
    public static function gerarVouchers(int $planId, array $userIds, ?int $dias, ?int $validadeDias, ?int $criadoPor): array
    {
        $vouchers = new Voucher();
        $criados = [];
        $existentes = 0;
        foreach ($userIds as $userId) {
            $userId = (int) $userId;
            if ($userId <= 0) {
                continue;
            }
            if ($vouchers->ativoDoUsuario($userId, $planId)) {
                $existentes++;
                continue;
            }
            $criados[] = $vouchers->criar($planId, $userId, [
                'duration_days' => $dias,
                'validade_dias' => $validadeDias,
                'campaign'      => 'plano-' . $planId,
            ], $criadoPor);
        }
        return ['criados' => $criados, 'existentes' => $existentes];
    }

    /**
     * Resgata um código para o usuário logado.
     *
     * @return array{ok:bool,mensagem:string,plano?:string,expira?:?string,dias?:?int}
     */
    public static function resgatar(int $userId, string $codigo, ?string $ip = null): array
    {
        $codigo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? '');
        if (strlen($codigo) !== 6) {
            return ['ok' => false, 'mensagem' => 'O código tem 6 caracteres. Confira e digite de novo.'];
        }

        $vouchers = new Voucher();
        $voucher = $vouchers->buscarPorCodigo($codigo);
        if (!$voucher) {
            return ['ok' => false, 'mensagem' => 'Código não encontrado. Confira as letras e números.'];
        }
        if ($voucher->status === 'canceled') {
            return ['ok' => false, 'mensagem' => 'Este código foi cancelado pelo administrador.'];
        }
        if ($voucher->status === 'used' || (int) $voucher->uses >= (int) $voucher->max_uses) {
            return ['ok' => false, 'mensagem' => 'Este código já foi utilizado.'];
        }
        if ($voucher->status === 'expired' || (!empty($voucher->expires_at) && strtotime((string) $voucher->expires_at) < time())) {
            return ['ok' => false, 'mensagem' => 'Este código venceu. Peça um novo ao administrador.'];
        }
        if ($voucher->plan_status !== 'active') {
            return ['ok' => false, 'mensagem' => 'O plano deste código não está disponível no momento.'];
        }
        if (!empty($voucher->user_id) && (int) $voucher->user_id !== $userId) {
            return ['ok' => false, 'mensagem' => 'Este código é pessoal e pertence a outra conta.'];
        }

        $dias = $voucher->duration_days !== null
            ? (int) $voucher->duration_days
            : ($voucher->plan_duration_days !== null ? (int) $voucher->plan_duration_days : null);

        $atual = (new UserPlan())->ativa($userId);
        if ($atual && (int) $atual->plan_id === (int) $voucher->plan_id) {
            // Mesmo plano: soma os dias ao prazo que já existe
            if ($dias === null) {
                Database::getInstance()->prepare(
                    "UPDATE user_plans SET expires_at = NULL, status = 'active', updated_at = NOW() WHERE id = :id"
                )->execute(['id' => $atual->id]);
            } else {
                (new UserPlan())->renovar((int) $atual->id, $dias);
            }
        } else {
            self::aplicar($userId, (int) $voucher->plan_id, $dias, 'voucher', (int) $voucher->id,
                'Resgate do voucher ' . $codigo, $userId);
        }

        $vouchers->consumir((int) $voucher->id, $userId);
        $vouchers->registrarResgate((int) $voucher->id, $userId, (int) $voucher->plan_id, $dias, $ip);
        self::limparCache();

        $novo = self::resumo($userId, false);
        return [
            'ok'       => true,
            'mensagem' => 'Código aplicado: ' . $voucher->plan_name . ' liberado'
                . ($novo['expira'] ? ' até ' . date('d/m/Y', strtotime((string) $novo['expira'])) : ' sem prazo')
                . '.',
            'plano'    => $voucher->plan_name,
            'expira'   => $novo['expira'],
            'dias'     => $dias,
        ];
    }

    /* ================================ APOIO ================================= */

    public static function formatarPreco(int $centavos, string $periodicidade = 'monthly'): string
    {
        if ($centavos <= 0 || $periodicidade === 'free') {
            return 'Grátis';
        }
        $valor = 'R$ ' . number_format($centavos / 100, 2, ',', '.');
        return match ($periodicidade) {
            'yearly'   => $valor . '/ano',
            'lifetime' => $valor . ' único',
            default    => $valor . '/mês',
        };
    }

    public static function rotuloPeriodicidade(string $periodicidade): string
    {
        return match ($periodicidade) {
            'yearly'   => 'Anual',
            'lifetime' => 'Vitalício',
            'free'     => 'Gratuito',
            default    => 'Mensal',
        };
    }

    public static function rotuloOrigem(?string $origem): string
    {
        return match ($origem) {
            'signup'  => 'Cadastro',
            'free'    => 'Plano livre',
            'voucher' => 'Voucher',
            'manual'  => 'Ajuste do administrador',
            default   => '—',
        };
    }

    /** "12 dias restantes", "sem prazo", "vence hoje"... */
    public static function textoPrazo(?string $expira, ?int $dias): string
    {
        if (!$expira) {
            return 'Sem prazo (indefinido)';
        }
        if ($dias === null) {
            return date('d/m/Y', strtotime($expira));
        }
        if ($dias <= 0) {
            return 'Vencido em ' . date('d/m/Y', strtotime($expira));
        }
        if ($dias === 1) {
            return 'Vence amanhã (' . date('d/m/Y', strtotime($expira)) . ')';
        }
        return $dias . ' dias restantes · até ' . date('d/m/Y', strtotime($expira));
    }
}
