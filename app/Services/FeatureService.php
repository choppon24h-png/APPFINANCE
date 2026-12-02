<?php
namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Models\AiProviderConfig;
use App\Models\FeatureOverride;
use App\Models\FeatureUsage;
use App\Models\PlanFeature;
use App\Models\Setting;
use App\Support\Features;

/**
 * Decide se uma funcionalidade extra está liberada para um usuário e quanto
 * ele ainda pode usar no mês.
 *
 * Ordem de avaliação (a primeira que decidir, vale):
 *   1. kill switch global ........ desliga para todos, inclusive administração;
 *   2. orçamento de IA estourado .. pausa a funcionalidade que gasta API;
 *   3. módulo exigido bloqueado ... sem Lançamentos não há leitura de cupom;
 *   4. liberação/bloqueio do usuário (feature_overrides scope=user);
 *   5. campanha vigente (scope=plan do plano do usuário, ou scope=global);
 *   6. funcionalidade no plano (plan_features);
 *   7. nada disso ................. negado.
 *
 * Isento (superadmin/administrador) entra liberado e sem cota, mas continua
 * respeitando o kill switch, o orçamento e o módulo.
 */
class FeatureService
{
    /** Cache por requisição: "user|feature" => resultado. */
    private static array $cache = [];

    /* ================================ CONSULTA ================================ */

    /**
     * @return array{
     *   feature:string, enabled:bool, quota:int, used:int, remaining:?int,
     *   source:string, source_label:string, until:?string, motivo:?string,
     *   isento:bool, kill_switch:bool, modulo:?string
     * }
     */
    public static function resolver(int $userId, string $feature, bool $fresco = false): array
    {
        $chave = $userId . '|' . $feature;
        if (!$fresco && isset(self::$cache[$chave])) {
            return self::$cache[$chave];
        }
        if (!Features::existe($feature)) {
            return self::$cache[$chave] = self::resultado($feature, false, 0, 0, 'none', 'Funcionalidade desconhecida', 'nao_existe');
        }

        $settings = new Setting();
        $usage = new FeatureUsage();
        $usado = $usage->usos($userId, $feature);
        $cfg = Features::get($feature) ?? [];
        $isento = self::isento($userId);
        $quotaPadrao = Features::cotaPadrao($feature);

        // 1. Kill switch ------------------------------------------------------
        if ($feature === 'ai_ocr' && $settings->bool('feature_kill_switch.ai_ocr', false)) {
            return self::$cache[$chave] = self::resultado(
                $feature, false, 0, $usado, 'killswitch',
                'Leitura com IA desligada pela administração',
                motivo: 'kill_switch', isento: $isento, killSwitch: true
            );
        }

        // 2. Orçamento mensal estourado ---------------------------------------
        if ($feature === 'ai_ocr') {
            $orcamento = $settings->numero('ai_monthly_budget_usd', 0);
            if ($orcamento > 0) {
                $gasto = $usage->custoMes($feature);
                if ($gasto >= $orcamento) {
                    return self::$cache[$chave] = self::resultado(
                        $feature, false, 0, $usado, 'budget',
                        'Orçamento mensal de IA atingido — leitura pausada',
                        motivo: 'budget', isento: $isento
                    );
                }
            }
        }

        // 3. Módulo exigido ---------------------------------------------------
        $modulo = Features::modulo($feature);
        if ($modulo !== null && !PlanService::podeModulo($userId, $modulo)) {
            return self::$cache[$chave] = self::resultado(
                $feature, false, 0, $usado, 'module',
                'O plano atual não libera ' . \App\Support\PlanModules::rotulo($modulo),
                motivo: 'modulo', isento: $isento
            );
        }

        // 4. Usuário ----------------------------------------------------------
        // O ajuste individual vem antes da isenção: um bloqueio explícito vale
        // até para administração (o interruptor geral continua acima de tudo).
        $resumo = PlanService::resumo($userId);
        $planoId = (int) ($resumo['plano']->id ?? 0);

        $override = self::overrideDoUsuario($userId, $feature);
        if ($override !== null) {
            $quota = self::cotaDoOverride($override, $quotaPadrao);
            if ($override->mode === 'deny') {
                return self::$cache[$chave] = self::resultado(
                    $feature, false, 0, $usado, 'user_deny',
                    'Bloqueado para o seu usuário pela administração', 'usuario', $override->ends_at
                );
            }
            return self::$cache[$chave] = self::resultado(
                $feature, true, $quota, $usado, 'user',
                'Liberado para o seu usuário' . self::sufixoPrazo($override->ends_at), null, false, false, $override->ends_at
            );
        }

        // Isento: liberado, sem cota -----------------------------------------
        if ($isento) {
            return self::$cache[$chave] = self::resultado(
                $feature, true, 0, $usado, 'exempt', 'Liberado para administração (sem cota)',
                isento: true
            );
        }

        // 5. Campanhas --------------------------------------------------------
        $campanha = self::campanhaVigente($feature, $planoId);
        if ($campanha !== null) {
            if ($campanha->mode === 'deny') {
                return self::$cache[$chave] = self::resultado(
                    $feature, false, 0, $usado, 'campaign_deny',
                    'Campanha bloqueou a funcionalidade' . self::sufixoPrazo($campanha->ends_at), 'campanha', $campanha->ends_at
                );
            }
            $quota = self::cotaDoOverride($campanha, $quotaPadrao);
            $origem = $campanha->scope === 'global' ? 'Campanha para todos os usuários' : 'Campanha do seu plano';
            return self::$cache[$chave] = self::resultado(
                $feature, true, $quota, $usado, 'campaign',
                $origem . self::sufixoPrazo($campanha->ends_at), null, false, false, $campanha->ends_at
            );
        }

        // 6. Plano ------------------------------------------------------------
        if ($planoId > 0) {
            $doPlano = (new PlanFeature())->forPlan($planoId);
            if (array_key_exists($feature, $doPlano)) {
                $quota = $doPlano[$feature] === null ? 0 : (int) $doPlano[$feature];
                return self::$cache[$chave] = self::resultado(
                    $feature, true, $quota, $usado, 'plan', 'Incluído no seu plano', null
                );
            }
        }

        // 7. Negado -----------------------------------------------------------
        return self::$cache[$chave] = self::resultado(
            $feature, false, 0, $usado, 'none', 'Não incluída no seu plano', 'nao_incluida'
        );
    }

    public static function liberada(int $userId, string $feature): bool
    {
        return self::resolver($userId, $feature)['enabled'];
    }

    /** null = sem limite */
    public static function restantes(int $userId, string $feature): ?int
    {
        return self::resolver($userId, $feature)['remaining'];
    }

    public static function temSaldo(int $userId, string $feature): bool
    {
        $r = self::resolver($userId, $feature);
        if (!$r['enabled']) {
            return false;
        }
        return $r['remaining'] === null || $r['remaining'] > 0;
    }

    /** Todas as funcionalidades para a tela /plano. */
    public static function doUsuario(int $userId): array
    {
        $out = [];
        foreach (Features::chaves() as $chave) {
            $out[$chave] = self::resolver($userId, $chave, true);
        }
        return $out;
    }

    /** Existe algum plano/campanha que libera? (para esconder a dica de venda) */
    public static function disponivelNoSistema(string $feature): bool
    {
        if (!Features::existe($feature)) {
            return false;
        }
        if ((new PlanFeature())->planosCom($feature) > 0) {
            return true;
        }
        foreach ((new FeatureOverride())->vigentes($feature) as $linha) {
            if ($linha->mode === 'allow') {
                return true;
            }
        }
        return false;
    }

    /* ================================ CONSUMO ================================= */

    /**
     * Reserva 1 uso. Devolve [ok, resultado] e já incrementa quando ok.
     * Se a chamada externa falhar, use devolver() para não gastar a cota.
     */
    public static function consumir(int $userId, string $feature): array
    {
        $r = self::resolver($userId, $feature, true);
        if (!$r['enabled']) {
            return [false, $r];
        }
        if ($r['remaining'] !== null && $r['remaining'] <= 0) {
            $r['enabled'] = false;
            $r['motivo'] = 'quota_exhausted';
            $r['source'] = $r['source'] === 'exempt' ? 'exempt' : 'quota';
            return [false, $r];
        }
        (new FeatureUsage())->incrementar($userId, $feature);
        self::$cache = array_filter(
            self::$cache,
            static fn ($k) => !str_starts_with((string) $k, $userId . '|'),
            ARRAY_FILTER_USE_KEY
        );
        return [true, $r];
    }

    public static function devolver(int $userId, string $feature): void
    {
        (new FeatureUsage())->devolver($userId, $feature);
        self::$cache = [];
    }

    public static function limparCache(): void
    {
        self::$cache = [];
        Setting::limparCache();
    }

    /* ================================ INTERNO ================================= */

    private static function resultado(
        string $feature,
        bool $enabled,
        int $quota,
        int $used,
        string $source,
        string $label,
        ?string $motivo = null,
        ?bool $isento = null,
        bool $killSwitch = false,
        ?string $until = null
    ): array {
        $remaining = null;
        if ($enabled && $quota > 0) {
            $remaining = max(0, $quota - $used);
        }
        return [
            'feature'      => $feature,
            'enabled'      => $enabled,
            'quota'        => $quota,
            'used'         => $used,
            'remaining'    => $remaining,
            'source'       => $source,
            'source_label' => $label,
            'motivo'       => $motivo,
            'isento'       => $isento ?? ($source === 'exempt'),
            'kill_switch'  => $killSwitch,
            'until'        => $until,
            'modulo'       => Features::modulo($feature),
        ];
    }

    private static function isento(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $atual = Auth::user();
        if ($atual && (int) ($atual->id ?? 0) === $userId
            && method_exists(Auth::class, 'isAdmin') && Auth::isAdmin()) {
            return true;
        }
        try {
            $stmt = Database::getInstance()->prepare(
                'SELECT r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $userId]);
            $slug = (string) ($stmt->fetch()->slug ?? '');
            return in_array($slug, ['superadmin', 'admin'], true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function overrideDoUsuario(int $userId, string $feature): ?object
    {
        foreach ((new FeatureOverride())->vigentes($feature) as $linha) {
            if ($linha->scope === 'user' && (int) $linha->target_id === $userId) {
                return $linha;
            }
        }
        return null;
    }

    private static function campanhaVigente(string $feature, int $planoId): ?object
    {
        $candidatas = [];
        foreach ((new FeatureOverride())->vigentes($feature) as $linha) {
            if ($linha->scope === 'global') {
                $candidatas[] = $linha;
                continue;
            }
            if ($linha->scope === 'plan' && $planoId > 0 && (int) $linha->target_id === $planoId) {
                $candidatas[] = $linha;
            }
        }
        if (!$candidatas) {
            return null;
        }
        // Bloqueio de campanha vale mais que liberação (mais restritivo primeiro).
        foreach ($candidatas as $linha) {
            if ($linha->mode === 'deny') {
                return $linha;
            }
        }
        return $candidatas[0];
    }

    private static function cotaDoOverride(object $linha, int $padrao): int
    {
        $quota = $linha->monthly_quota ?? null;
        if ($quota === null) {
            return $padrao;
        }
        return max(0, (int) $quota);
    }

    private static function sufixoPrazo(?string $fim): string
    {
        if (empty($fim)) {
            return '';
        }
        $ts = strtotime((string) $fim);
        return $ts ? ' até ' . date('d/m/Y', $ts) : '';
    }

    /** Rótulo curto do motivo, usado na interface do leitor. */
    public static function motivoLabel(?string $motivo): string
    {
        return [
            'kill_switch'    => 'Leitura com IA desligada no sistema',
            'budget'         => 'Limite de gasto mensal atingido',
            'modulo'         => 'Seu plano não libera Lançamentos',
            'quota_exhausted'=> 'Cota de leituras do mês esgotada',
            'usuario'        => 'Leitura com IA bloqueada para o seu usuário',
            'nao_incluida'   => 'Leitura com IA não incluída no seu plano',
            'nao_existe'     => 'Funcionalidade indisponível',
            'desligada'      => 'Você desligou a leitura com IA em Meus dados',
            'sem_provedor'   => 'Nenhum provedor de IA configurado',
        ][(string) $motivo] ?? 'Leitura com IA indisponível';
    }

    /** Provedores ligados e com chave — usado para o "disponível" da interface. */
    public static function iaConfigurada(): bool
    {
        try {
            $config = new AiProviderConfig();
            $settings = new AiSettings();
            foreach ($config->ativos() as $chave => $linha) {
                if ($settings->chave($chave) !== null) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            return false;
        }
        return false;
    }
}
