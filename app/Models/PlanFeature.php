<?php
namespace App\Models;

use App\Core\Model;
use App\Support\Features;

/**
 * Funcionalidades liberadas em cada plano (tabela plan_features).
 *
 * Diferente de plans.modules: aqui não existe "NULL = tudo". O que não está
 * gravado está desligado; a cota é explícita (NULL = sem limite).
 */
class PlanFeature extends Model
{
    protected string $table = 'plan_features';

    /** @return array<string,int|null> feature => cota mensal (null = sem limite) */
    public function forPlan(int $planId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT feature_key, monthly_quota FROM plan_features
             WHERE plan_id = :id AND enabled = 1'
        );
        $stmt->execute(['id' => $planId]);
        $out = [];
        foreach ($stmt->fetchAll() as $linha) {
            $chave = (string) $linha->feature_key;
            if (Features::existe($chave)) {
                $out[$chave] = $linha->monthly_quota === null ? null : (int) $linha->monthly_quota;
            }
        }
        return $out;
    }

    /** @return array<string,int|null> todas as funcionalidades do catálogo (0/null quando não liberada) */
    public function forPlanCompleto(int $planId): array
    {
        $liberadas = $this->forPlan($planId);
        $out = [];
        foreach (Features::chaves() as $chave) {
            $out[$chave] = array_key_exists($chave, $liberadas) ? $liberadas[$chave] : 0;
        }
        return $out;
    }

    /**
     * Substitui a lista do plano.
     * Aceita ['ai_ocr' => 100] ou ['ai_ocr' => null] (sem limite) ou ['ai_ocr'].
     */
    public function sync(int $planId, array $selecionadas): void
    {
        $this->pdo->prepare('DELETE FROM plan_features WHERE plan_id = :id')->execute(['id' => $planId]);
        $stmt = $this->pdo->prepare(
            'INSERT INTO plan_features (plan_id, feature_key, enabled, monthly_quota)
             VALUES (:plan, :feature, 1, :quota)'
        );
        foreach ($selecionadas as $chave => $cota) {
            if (is_int($chave)) {
                $chave = (string) $cota;
                $cota = null;
            }
            $chave = (string) $chave;
            if (!Features::existe($chave)) {
                continue;
            }
            $quota = ($cota === null || $cota === '' || (int) $cota <= 0)
                ? null
                : (int) $cota;
            $stmt->execute(['plan' => $planId, 'feature' => $chave, 'quota' => $quota]);
        }
    }

    /** Quantos planos ativos liberam a funcionalidade. */
    public function planosCom(string $feature): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT pf.plan_id) AS total
             FROM plan_features pf
             JOIN plans p ON p.id = pf.plan_id
             WHERE pf.feature_key = :feature AND pf.enabled = 1 AND p.status = 'active'"
        );
        $stmt->execute(['feature' => $feature]);
        return (int) ($stmt->fetch()->total ?? 0);
    }

    /** @return array<int,array{plan_id:int,name:string,quota:?int,status:string}> */
    public function porPlano(string $feature): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT pf.plan_id, pf.monthly_quota, pf.enabled, p.name, p.status
             FROM plan_features pf
             JOIN plans p ON p.id = pf.plan_id
             WHERE pf.feature_key = :feature
             ORDER BY p.sort_order, p.name'
        );
        $stmt->execute(['feature' => $feature]);
        $out = [];
        foreach ($stmt->fetchAll() as $linha) {
            $out[] = [
                'plan_id' => (int) $linha->plan_id,
                'name'    => (string) $linha->name,
                'quota'   => $linha->monthly_quota === null ? null : (int) $linha->monthly_quota,
                'status'  => (string) $linha->status,
                'enabled' => (int) $linha->enabled === 1,
            ];
        }
        return $out;
    }
}
