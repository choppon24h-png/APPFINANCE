<?php
namespace App\Models;

use App\Core\Model;
use App\Support\Features;

/**
 * Liberações e bloqueios avulsos de uma funcionalidade (feature_overrides).
 *
 * Serve para o dono liberar sem trocar plano:
 *  - scope=global: campanha para todos (ex.: 30 dias de IA para todos);
 *  - scope=plan  : campanha para um plano (ex.: Plano Livre ganha IA em janeiro);
 *  - scope=user  : libera (allow) ou bloqueia (deny) uma pessoa.
 *
 * starts_at/ends_at nulos = sem prazo. ends_at no passado = vencida.
 */
class FeatureOverride extends Model
{
    protected string $table = 'feature_overrides';

    public const ESCOPOS = [
        'global' => 'Todos os usuários',
        'plan'   => 'Um plano',
        'user'   => 'Um usuário',
    ];

    public const MODOS = [
        'allow' => 'Liberar',
        'deny'  => 'Bloquear',
    ];

    /** Situação em relação a agora: agendada, ativa ou vencida. */
    public static function situacao(object $linha, ?int $agora = null): string
    {
        $agora = $agora ?? time();
        $inicio = !empty($linha->starts_at) ? strtotime((string) $linha->starts_at) : null;
        $fim = !empty($linha->ends_at) ? strtotime((string) $linha->ends_at) : null;
        if ($fim !== null && $fim < $agora) {
            return 'vencida';
        }
        if ($inicio !== null && $inicio > $agora) {
            return 'agendada';
        }
        return 'ativa';
    }

    public static function situacaoLabel(string $situacao): string
    {
        return [
            'agendada' => 'Agendada',
            'ativa'    => 'Ativa',
            'vencida'  => 'Vencida',
        ][$situacao] ?? $situacao;
    }

    /** Todas as liberações de uma funcionalidade, com nome do plano/usuário. */
    public function porFuncionalidade(string $feature): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT o.*, p.name AS plan_name, u.name AS user_name, u.email AS user_email
             FROM feature_overrides o
             LEFT JOIN plans p ON o.scope = 'plan' AND p.id = o.target_id
             LEFT JOIN users u ON o.scope = 'user' AND u.id = o.target_id
             WHERE o.feature_key = :feature
             ORDER BY (o.ends_at IS NULL) DESC, o.ends_at DESC, o.id DESC"
        );
        $stmt->execute(['feature' => $feature]);
        return $stmt->fetchAll();
    }

    /** Liberações/bloqueios válidos agora. */
    public function vigentes(string $feature, ?int $agora = null): array
    {
        $agoraSql = date('Y-m-d H:i:s', $agora ?? time());
        $stmt = $this->pdo->prepare(
            'SELECT * FROM feature_overrides
             WHERE feature_key = :feature
               AND (starts_at IS NULL OR starts_at <= :agora1)
               AND (ends_at IS NULL OR ends_at >= :agora2)
             ORDER BY mode DESC, id DESC'
        );
        $stmt->execute(['feature' => $feature, 'agora1' => $agoraSql, 'agora2' => $agoraSql]);
        return $stmt->fetchAll();
    }

    public function find(int $id): ?object
    {
        $stmt = $this->pdo->prepare('SELECT * FROM feature_overrides WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function create(array $dados): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO feature_overrides
                (feature_key, scope, target_id, mode, monthly_quota, starts_at, ends_at, reason, created_by)
             VALUES (:feature, :scope, :target, :mode, :quota, :starts_at, :ends_at, :reason, :created_by)'
        );
        $stmt->execute($this->params($dados));
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $dados): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE feature_overrides SET
                feature_key = :feature, scope = :scope, target_id = :target, mode = :mode,
                monthly_quota = :quota, starts_at = :starts_at, ends_at = :ends_at, reason = :reason
             WHERE id = :id'
        );
        $params = $this->params($dados);
        $params['id'] = $id;
        return $stmt->execute($params);
    }

    public function delete(int $id): bool
    {
        return $this->pdo->prepare('DELETE FROM feature_overrides WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * Encerra agora ("Encerrar agora" / "Desligar para todos").
     *
     * Usa a hora do PHP (mesma dos campos gravados pelo painel), não NOW():
     * o MySQL do servidor roda em UTC e a comparação ficaria 3h adiantada,
     * mantendo a campanha "vigente" por mais tempo do que devia.
     */
    public function encerrar(int $id): bool
    {
        return $this->pdo->prepare(
            'UPDATE feature_overrides SET ends_at = :agora WHERE id = :id'
        )->execute(['agora' => date('Y-m-d H:i:s', time() - 1), 'id' => $id]);
    }

    public function encerrarTodas(string $feature, string $scope): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE feature_overrides SET ends_at = :agora
             WHERE feature_key = :feature AND scope = :scope
               AND (ends_at IS NULL OR ends_at > :agora2)'
        );
        $agora = date('Y-m-d H:i:s', time() - 1);
        $stmt->execute(['agora' => $agora, 'agora2' => $agora, 'feature' => $feature, 'scope' => $scope]);
        return $stmt->rowCount();
    }

    private function params(array $d): array
    {
        $escopo = isset(self::ESCOPOS[$d['scope'] ?? '']) ? (string) $d['scope'] : 'user';
        $modo = isset(self::MODOS[$d['mode'] ?? '']) ? (string) $d['mode'] : 'allow';
        $feature = (string) ($d['feature_key'] ?? $d['feature'] ?? '');
        if (!Features::existe($feature)) {
            $feature = Features::chaves()[0] ?? 'ai_ocr';
        }
        $quota = $d['monthly_quota'] ?? null;
        $quota = ($quota === null || $quota === '') ? null : max(0, (int) $quota);
        return [
            'feature'    => $feature,
            'scope'      => $escopo,
            'target'     => $escopo === 'global' ? null : (int) ($d['target_id'] ?? 0),
            'mode'       => $modo,
            'quota'      => $quota,
            'starts_at'  => self::dataHora($d['starts_at'] ?? null, false),
            'ends_at'    => self::dataHora($d['ends_at'] ?? null, true),
            'reason'     => self::limitar($d['reason'] ?? null, 255),
            'created_by' => isset($d['created_by']) ? (int) $d['created_by'] : null,
        ];
    }

    /**
     * Aceita "2026-12-31", "31/12/2026", "2026-12-31T10:00" e devolve DATETIME.
     * $fimDoDia=true transforma data pura em 23:59:59 (fim do período).
     */
    public static function dataHora(mixed $valor, bool $fimDoDia = false): ?string
    {
        if ($valor === null) {
            return null;
        }
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $texto)) {
            [$d, $m, $a] = explode('/', $texto);
            $texto = "{$a}-{$m}-{$d}";
        }
        $ts = strtotime($texto);
        if ($ts === false) {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto)) {
            return $fimDoDia ? date('Y-m-d 23:59:59', $ts) : date('Y-m-d 00:00:00', $ts);
        }
        return date('Y-m-d H:i:s', $ts);
    }

    private static function limitar(mixed $valor, int $max): ?string
    {
        $texto = trim((string) ($valor ?? ''));
        if ($texto === '') {
            return null;
        }
        return mb_substr($texto, 0, $max);
    }
}
