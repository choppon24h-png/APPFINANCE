<?php
namespace App\Models;

use App\Core\Model;

/**
 * Voucher promocional: código de 6 caracteres alfanuméricos que libera o
 * plano por um tempo. Pode ser pessoal (user_id preenchido) ou de campanha.
 */
class Voucher extends Model
{
    protected string $table = 'vouchers';

    /** Alfabeto sem caracteres que se confundem (0/O, 1/I/L). */
    private const ALFABETO = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function buscarPorCodigo(string $codigo): ?object
    {
        $stmt = $this->pdo->prepare("
            SELECT v.*, p.name AS plan_name, p.slug AS plan_slug, p.duration_days AS plan_duration_days,
                   p.status AS plan_status
            FROM vouchers v
            JOIN plans p ON p.id = v.plan_id
            WHERE v.code = :code
            LIMIT 1
        ");
        $stmt->execute(['code' => strtoupper(trim($codigo))]);
        return $stmt->fetch() ?: null;
    }

    public function buscar(int $id): ?object
    {
        $stmt = $this->pdo->prepare("
            SELECT v.*, p.name AS plan_name FROM vouchers v
            JOIN plans p ON p.id = v.plan_id WHERE v.id = :id LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** @return array<int,object> */
    public function doPlano(int $planId, int $limite = 300): array
    {
        $stmt = $this->pdo->prepare("
            SELECT v.*, u.name AS user_name, u.email AS user_email
            FROM vouchers v
            LEFT JOIN users u ON u.id = v.user_id
            WHERE v.plan_id = :plan
            ORDER BY v.id DESC
            LIMIT {$limite}
        ");
        $stmt->execute(['plan' => $planId]);
        return $stmt->fetchAll();
    }

    public function doUsuario(int $userId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT v.*, p.name AS plan_name FROM vouchers v
            JOIN plans p ON p.id = v.plan_id
            WHERE v.user_id = :user ORDER BY v.id DESC LIMIT 10
        ");
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    /** Já existe voucher ativo deste usuário para este plano? */
    public function ativoDoUsuario(int $userId, int $planId): ?object
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM vouchers
            WHERE user_id = :user AND plan_id = :plan AND status = 'active'
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute(['user' => $userId, 'plan' => $planId]);
        return $stmt->fetch() ?: null;
    }

    /** Gera um código único de 6 caracteres. */
    public function gerarCodigo(): string
    {
        for ($tentativa = 0; $tentativa < 40; $tentativa++) {
            $codigo = '';
            for ($i = 0; $i < 6; $i++) {
                $codigo .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
            }
            $stmt = $this->pdo->prepare('SELECT id FROM vouchers WHERE code = :code LIMIT 1');
            $stmt->execute(['code' => $codigo]);
            if (!$stmt->fetchColumn()) {
                return $codigo;
            }
        }
        throw new \RuntimeException('Não foi possível gerar um código único de voucher.');
    }

    /**
     * @param array{duration_days?:?int, validade_dias?:?int, campaign?:?string, max_uses?:int} $opcoes
     */
    public function criar(int $planId, ?int $userId, array $opcoes = [], ?int $criadoPor = null): object
    {
        $codigo = $this->gerarCodigo();
        $validade = $opcoes['validade_dias'] ?? null;
        $expira = $validade ? date('Y-m-d H:i:s', strtotime("+{$validade} days")) : null;

        $stmt = $this->pdo->prepare("
            INSERT INTO vouchers (code, plan_id, user_id, duration_days, max_uses, uses, status,
                                  campaign, expires_at, created_by, created_at, updated_at)
            VALUES (:code, :plan, :user, :dias, :max, 0, 'active', :campanha, :expira, :criado, NOW(), NOW())
        ");
        $stmt->execute([
            'code'     => $codigo,
            'plan'     => $planId,
            'user'     => $userId,
            'dias'     => $opcoes['duration_days'] ?? null,
            'max'      => max(1, (int) ($opcoes['max_uses'] ?? 1)),
            'campanha' => $opcoes['campaign'] ?? null,
            'expira'   => $expira,
            'criado'   => $criadoPor,
        ]);

        return $this->buscar((int) $this->pdo->lastInsertId());
    }

    public function cancelar(int $id): void
    {
        $this->pdo->prepare("UPDATE vouchers SET status = 'canceled', updated_at = NOW() WHERE id = :id AND status = 'active'")
            ->execute(['id' => $id]);
    }

    /** Consome uma unidade do código (respeitando max_uses). */
    public function consumir(int $id, int $userId): void
    {
        $this->pdo->prepare("
            UPDATE vouchers
               SET uses = uses + 1,
                   used_at = NOW(),
                   used_by = :user,
                   status = IF(uses + 1 >= max_uses, 'used', 'active'),
                   updated_at = NOW()
             WHERE id = :id
        ")->execute(['user' => $userId, 'id' => $id]);
    }

    public function registrarResgate(int $voucherId, int $userId, int $planId, ?int $dias, ?string $ip): void
    {
        $this->pdo->prepare("
            INSERT INTO voucher_redemptions (voucher_id, user_id, plan_id, days, ip, redeemed_at)
            VALUES (:voucher, :user, :plan, :dias, :ip, NOW())
        ")->execute([
            'voucher' => $voucherId,
            'user'    => $userId,
            'plan'    => $planId,
            'dias'    => $dias,
            'ip'      => $ip,
        ]);
    }

    public function resgates(int $limite = 100): array
    {
        return $this->pdo->query("
            SELECT r.*, v.code, p.name AS plan_name, u.name AS user_name, u.email AS user_email
            FROM voucher_redemptions r
            JOIN vouchers v ON v.id = r.voucher_id
            JOIN plans p ON p.id = r.plan_id
            JOIN users u ON u.id = r.user_id
            ORDER BY r.id DESC LIMIT {$limite}
        ")->fetchAll();
    }

    public function contadores(): array
    {
        $linha = $this->pdo->query("
            SELECT COUNT(*) AS total,
                   SUM(status = 'active') AS ativos,
                   SUM(status = 'used') AS usados
            FROM vouchers
        ")->fetch();
        return [
            'total'  => (int) ($linha->total ?? 0),
            'ativos' => (int) ($linha->ativos ?? 0),
            'usados' => (int) ($linha->usados ?? 0),
        ];
    }
}
