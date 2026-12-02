<?php
namespace App\Models;

use App\Core\Model;
use PDO;

/**
 * Consumo mensal (feature_usage) e histórico (feature_usage_log).
 *
 * O período é "AAAA-MM". O custo é guardado em micro-dólares (US$ × 1.000.000)
 * para não perder centavos de leitura em coluna inteira.
 */
class FeatureUsage extends Model
{
    protected string $table = 'feature_usage';

    public static function periodo(?int $timestamp = null): string
    {
        return date('Y-m', $timestamp ?? time());
    }

    public static function paraMicros(float $usd): int
    {
        return (int) round(max(0, $usd) * 1000000);
    }

    public static function deMicros(int $micros): float
    {
        return $micros / 1000000;
    }

    public function usos(int $userId, string $feature, ?string $periodo = null): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT uses FROM feature_usage WHERE user_id = :u AND feature_key = :f AND period = :p LIMIT 1'
        );
        $stmt->execute(['u' => $userId, 'f' => $feature, 'p' => $periodo ?? self::periodo()]);
        $linha = $stmt->fetch();
        return $linha ? (int) $linha->uses : 0;
    }

    /** Soma usos e custo no mês. */
    public function incrementar(int $userId, string $feature, int $quantidade = 1, float $custoUsd = 0.0, ?string $periodo = null): int
    {
        $periodo = $periodo ?? self::periodo();
        $quantidade = max(1, $quantidade);
        $micros = self::paraMicros($custoUsd);
        $stmt = $this->pdo->prepare(
            'INSERT INTO feature_usage (user_id, feature_key, period, uses, cost_micros)
             VALUES (:u, :f, :p, :q, :c)
             ON DUPLICATE KEY UPDATE uses = uses + VALUES(uses), cost_micros = cost_micros + VALUES(cost_micros)'
        );
        $stmt->execute(['u' => $userId, 'f' => $feature, 'p' => $periodo, 'q' => $quantidade, 'c' => $micros]);
        return $this->usos($userId, $feature, $periodo);
    }

    /** Soma só o custo (a cota é contada por FeatureService::consumir). */
    public function somarCusto(int $userId, string $feature, float $custoUsd, ?string $periodo = null): void
    {
        if ($custoUsd <= 0) {
            return;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO feature_usage (user_id, feature_key, period, uses, cost_micros)
             VALUES (:u, :f, :p, 0, :c)
             ON DUPLICATE KEY UPDATE cost_micros = cost_micros + VALUES(cost_micros)'
        );
        $stmt->execute([
            'u' => $userId,
            'f' => $feature,
            'p' => $periodo ?? self::periodo(),
            'c' => self::paraMicros($custoUsd),
        ]);
    }

    /** Devolve usos (quando a chamada falhou e não deve gastar a cota). */
    public function devolver(int $userId, string $feature, int $quantidade = 1, ?string $periodo = null): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE feature_usage SET uses = GREATEST(0, uses - :q)
             WHERE user_id = :u AND feature_key = :f AND period = :p'
        );
        $stmt->execute([
            'q' => max(1, $quantidade),
            'u' => $userId,
            'f' => $feature,
            'p' => $periodo ?? self::periodo(),
        ]);
    }

    /** @return array<int,array{user_id:int,name:string,email:string,uses:int}> */
    public function ranking(string $feature, ?string $periodo = null, int $limite = 10): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT fu.user_id, fu.uses, u.name, u.email
             FROM feature_usage fu
             JOIN users u ON u.id = fu.user_id
             WHERE fu.feature_key = :f AND fu.period = :p
             ORDER BY fu.uses DESC
             LIMIT :limite'
        );
        $stmt->bindValue(':f', $feature);
        $stmt->bindValue(':p', $periodo ?? self::periodo());
        $stmt->bindValue(':limite', max(1, $limite), PDO::PARAM_INT);
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll() as $linha) {
            $out[] = [
                'user_id' => (int) $linha->user_id,
                'name'    => (string) ($linha->name ?? ''),
                'email'   => (string) ($linha->email ?? ''),
                'uses'    => (int) $linha->uses,
            ];
        }
        return $out;
    }

    public function totalMes(string $feature, ?string $periodo = null): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(uses),0) AS total FROM feature_usage WHERE feature_key = :f AND period = :p'
        );
        $stmt->execute(['f' => $feature, 'p' => $periodo ?? self::periodo()]);
        return (int) ($stmt->fetch()->total ?? 0);
    }

    public function custoMes(string $feature, ?string $periodo = null): float
    {
        $periodo = $periodo ?? self::periodo();
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(cost_micros),0) AS total FROM feature_usage_log
             WHERE feature_key = :f AND DATE_FORMAT(created_at, "%Y-%m") = :p'
        );
        $stmt->execute(['f' => $feature, 'p' => $periodo]);
        return self::deMicros((int) ($stmt->fetch()->total ?? 0));
    }

    /** Grava uma linha de histórico (nunca com chave, imagem ou texto lido). */
    public function registrar(array $dados): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO feature_usage_log
                (user_id, feature_key, provider, model, input_tokens, output_tokens,
                 cost_micros, duration_ms, outcome, detail)
             VALUES (:user_id, :feature, :provider, :model, :tin, :tout, :cost, :ms, :outcome, :detail)'
        );
        $stmt->execute([
            'user_id' => (int) ($dados['user_id'] ?? 0),
            'feature' => (string) ($dados['feature_key'] ?? 'ai_ocr'),
            'provider'=> $dados['provider'] ?? null,
            'model'   => $dados['model'] ?? null,
            'tin'     => (int) ($dados['input_tokens'] ?? 0),
            'tout'    => (int) ($dados['output_tokens'] ?? 0),
            'cost'    => self::paraMicros((float) ($dados['cost_usd'] ?? 0)),
            'ms'      => (int) ($dados['duration_ms'] ?? 0),
            'outcome' => in_array($dados['outcome'] ?? '', ['ok','error','quota','fallback'], true)
                ? (string) $dados['outcome'] : 'ok',
            'detail'  => isset($dados['detail']) ? mb_substr((string) $dados['detail'], 0, 255) : null,
        ]);
    }

    /** Últimas leituras, para a tela /admin/ia. */
    public function ultimos(int $limite = 15): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.*, u.name AS user_name
             FROM feature_usage_log l
             LEFT JOIN users u ON u.id = l.user_id
             ORDER BY l.id DESC
             LIMIT :limite'
        );
        $stmt->bindValue(':limite', max(1, $limite), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Totais por resultado no mês (ok, error, quota, fallback). */
    public function resumoMes(string $feature, ?string $periodo = null): array
    {
        $periodo = $periodo ?? self::periodo();
        $stmt = $this->pdo->prepare(
            'SELECT outcome, COUNT(*) AS total, COALESCE(SUM(cost_micros),0) AS custo
             FROM feature_usage_log
             WHERE feature_key = :f AND DATE_FORMAT(created_at, "%Y-%m") = :p
             GROUP BY outcome'
        );
        $stmt->execute(['f' => $feature, 'p' => $periodo]);
        $out = [];
        foreach ($stmt->fetchAll() as $linha) {
            $out[(string) $linha->outcome] = [
                'total' => (int) $linha->total,
                'custo' => self::deMicros((int) $linha->custo),
            ];
        }
        return $out;
    }

    /** Leituras por dia do mês (para o gráfico simples do admin). */
    public function porDia(string $feature, ?string $periodo = null): array
    {
        $periodo = $periodo ?? self::periodo();
        $stmt = $this->pdo->prepare(
            'SELECT DAY(created_at) AS dia, COUNT(*) AS total
             FROM feature_usage_log
             WHERE feature_key = :f AND DATE_FORMAT(created_at, "%Y-%m") = :p
             GROUP BY DAY(created_at)'
        );
        $stmt->execute(['f' => $feature, 'p' => $periodo]);
        $out = [];
        foreach ($stmt->fetchAll() as $linha) {
            $out[(int) $linha->dia] = (int) $linha->total;
        }
        return $out;
    }
}
