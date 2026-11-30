<?php
namespace App\Models;

use App\Core\Model;

/**
 * Assinatura do usuário: qual plano está valendo, até quando e de onde veio.
 * Guarda histórico — ao trocar de plano a linha anterior é encerrada, nunca
 * apagada, para a auditoria saber o que aconteceu.
 */
class UserPlan extends Model
{
    protected string $table = 'user_plans';

    /** Assinatura ativa mais recente, já com os dados do plano. */
    public function ativa(int $userId): ?object
    {
        $stmt = $this->pdo->prepare("
            SELECT up.*, p.name AS plan_name, p.slug AS plan_slug, p.modules AS plan_modules,
                   p.price_cents, p.billing_period, p.duration_days AS plan_duration_days,
                   p.is_free, p.is_default, p.status AS plan_status
            FROM user_plans up
            JOIN plans p ON p.id = up.plan_id
            WHERE up.user_id = :user AND up.status = 'active'
            ORDER BY up.id DESC
            LIMIT 1
        ");
        $stmt->execute(['user' => $userId]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<int,object> histórico completo */
    public function historico(int $userId, int $limite = 20): array
    {
        $stmt = $this->pdo->prepare("
            SELECT up.*, p.name AS plan_name, p.slug AS plan_slug
            FROM user_plans up
            JOIN plans p ON p.id = up.plan_id
            WHERE up.user_id = :user
            ORDER BY up.id DESC
            LIMIT {$limite}
        ");
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Cria a assinatura e encerra a anterior (histórico preservado).
     *
     * @param int|null $dias null = sem prazo (indefinido)
     */
    public function atribuir(
        int $userId,
        int $planId,
        ?int $dias,
        string $origem = 'manual',
        ?int $voucherId = null,
        ?string $notas = null,
        ?int $criadoPor = null
    ): int {
        $this->encerrarAtivas($userId, 'canceled');

        $expira = $dias === null ? null : date('Y-m-d H:i:s', strtotime("+{$dias} days"));

        $stmt = $this->pdo->prepare("
            INSERT INTO user_plans (user_id, plan_id, status, started_at, expires_at, source,
                                    voucher_id, notes, created_by, created_at, updated_at)
            VALUES (:user, :plan, 'active', NOW(), :expira, :origem, :voucher, :notas, :criado, NOW(), NOW())
        ");
        $stmt->execute([
            'user'    => $userId,
            'plan'    => $planId,
            'expira'  => $expira,
            'origem'  => $origem,
            'voucher' => $voucherId,
            'notas'   => $notas,
            'criado'  => $criadoPor,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Renova a assinatura ativa somando dias (usado pelo voucher). */
    public function renovar(int $assinaturaId, int $dias): void
    {
        $this->pdo->prepare("
            UPDATE user_plans
               SET expires_at = DATE_ADD(GREATEST(COALESCE(expires_at, NOW()), NOW()), INTERVAL :dias DAY),
                   status = 'active',
                   updated_at = NOW()
             WHERE id = :id
        ")->execute(['dias' => $dias, 'id' => $assinaturaId]);
    }

    public function encerrarAtivas(int $userId, string $status = 'canceled'): void
    {
        $this->pdo->prepare(
            "UPDATE user_plans SET status = :status, updated_at = NOW() WHERE user_id = :user AND status = 'active'"
        )->execute(['status' => $status, 'user' => $userId]);
    }

    /** Marca como vencidas as assinaturas cujo prazo passou. */
    public function expirarVencidas(): int
    {
        $stmt = $this->pdo->prepare("
            UPDATE user_plans
               SET status = 'expired', updated_at = NOW()
             WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at < NOW()
        ");
        $stmt->execute();
        return $stmt->rowCount();
    }

    public function totalAtivos(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(DISTINCT user_id) FROM user_plans WHERE status = 'active'")
            ->fetchColumn();
    }

    /**
     * Já teve alguma assinatura (ativa ou vencida)?
     * Evita devolver o plano livre automático para quem deixou o prazo vencer —
     * só o cadastro novo ganha o plano livre.
     */
    public function temHistorico(int $userId): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM user_plans WHERE user_id = :user LIMIT 1");
        $stmt->execute(['user' => $userId]);
        return (bool) $stmt->fetchColumn();
    }
}
