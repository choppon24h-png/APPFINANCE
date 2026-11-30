<?php
namespace App\Models;

use App\Core\Model;
use App\Support\PlanModules;
use PDO;

/**
 * Planos comerciais: o Livre (padrão de todo cadastro) e os personalizados.
 */
class Plan extends Model
{
    protected string $table = 'plans';

    /** @return array<int,object> */
    public function todos(bool $somenteAtivos = false): array
    {
        $sql = "SELECT * FROM plans" . ($somenteAtivos ? " WHERE status = 'active'" : '')
            . " ORDER BY is_free DESC, sort_order ASC, price_cents ASC, id ASC";
        return $this->pdo->query($sql)->fetchAll();
    }

    public function buscar(int $id): ?object
    {
        $stmt = $this->pdo->prepare('SELECT * FROM plans WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function porSlug(string $slug): ?object
    {
        $stmt = $this->pdo->prepare('SELECT * FROM plans WHERE slug = :slug LIMIT 1');
        $stmt->execute(['slug' => $slug]);
        return $stmt->fetch() ?: null;
    }

    /** Plano aplicado a quem se cadastra agora. */
    public function padrao(): ?object
    {
        $plano = $this->pdo->query(
            "SELECT * FROM plans WHERE is_default = 1 AND status = 'active' ORDER BY id LIMIT 1"
        )->fetch();
        if ($plano) {
            return $plano;
        }
        return $this->porSlug('livre') ?: $this->pdo->query(
            "SELECT * FROM plans WHERE is_free = 1 AND status = 'active' ORDER BY id LIMIT 1"
        )->fetch() ?: null;
    }

    /** Módulos liberados: null = todos. */
    public function modulos(object $plano): ?array
    {
        return PlanModules::normalizar($plano->modules ?? null);
    }

    /**
     * @param array{name:string,slug:string,description?:?string,price_cents?:int,
     *              billing_period?:string,duration_days?:?int,modules?:?array,
     *              is_free?:int,is_default?:int,status?:string,sort_order?:int} $dados
     */
    public function criar(array $dados): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO plans (name, slug, description, price_cents, billing_period, duration_days,
                               modules, is_free, is_default, status, sort_order, created_at, updated_at)
            VALUES (:name, :slug, :description, :price_cents, :billing_period, :duration_days,
                    :modules, :is_free, :is_default, :status, :sort_order, NOW(), NOW())
        ");
        $stmt->execute($this->parametros($dados));
        return (int) $this->pdo->lastInsertId();
    }

    public function atualizar(int $id, array $dados): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE plans SET name = :name, slug = :slug, description = :description,
                   price_cents = :price_cents, billing_period = :billing_period,
                   duration_days = :duration_days, modules = :modules,
                   is_free = :is_free, is_default = :is_default, status = :status,
                   sort_order = :sort_order, updated_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute($this->parametros($dados) + ['id' => $id]);
    }

    public function alternarStatus(int $id): string
    {
        $plano = $this->buscar($id);
        if (!$plano) {
            return 'inactive';
        }
        $novo = $plano->status === 'active' ? 'inactive' : 'active';
        // O plano livre não pode ser desligado: é a porta de entrada do cadastro
        if ((int) $plano->is_free === 1 && $novo === 'inactive') {
            return 'active';
        }
        $this->pdo->prepare('UPDATE plans SET status = :status, updated_at = NOW() WHERE id = :id')
            ->execute(['status' => $novo, 'id' => $id]);
        return $novo;
    }

    public function excluir(int $id): bool
    {
        $plano = $this->buscar($id);
        if (!$plano || (int) $plano->is_free === 1) {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM user_plans WHERE plan_id = :id');
        $stmt->execute(['id' => $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            return false; // tem histórico: só desativa
        }
        $this->pdo->prepare('DELETE FROM plans WHERE id = :id')->execute(['id' => $id]);
        return true;
    }

    /** Quantos usuários estão com este plano ativo agora. */
    public function usuariosAtivos(int $id): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT user_id) FROM user_plans WHERE plan_id = :id AND status = 'active'"
        );
        $stmt->execute(['id' => $id]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<int,object> usuários com o plano ativo */
    public function usuariosDoPlano(int $id, int $limite = 500): array
    {
        $stmt = $this->pdo->prepare("
            SELECT u.id, u.name, u.email, u.status AS user_status,
                   up.id AS assinatura_id, up.started_at, up.expires_at, up.source
            FROM user_plans up
            JOIN users u ON u.id = up.user_id
            WHERE up.plan_id = :id AND up.status = 'active'
            ORDER BY u.name
            LIMIT {$limite}
        ");
        $stmt->execute(['id' => $id]);
        return $stmt->fetchAll();
    }

    /** Garante que só um plano seja o padrão do cadastro. */
    public function definirPadrao(int $id): void
    {
        $this->pdo->exec('UPDATE plans SET is_default = 0 WHERE id <> ' . $id);
        $this->pdo->prepare('UPDATE plans SET is_default = 1, is_free = 1, price_cents = 0 WHERE id = :id')
            ->execute(['id' => $id]);
    }

    public function slugUnico(string $base, ?int $ignorarId = null): string
    {
        $slug = \App\Support\Slug::make($base, 'plano');
        $tentativa = $slug;
        $i = 2;
        while (true) {
            $stmt = $this->pdo->prepare('SELECT id FROM plans WHERE slug = :slug LIMIT 1');
            $stmt->execute(['slug' => $tentativa]);
            $id = $stmt->fetchColumn();
            if (!$id || (int) $id === (int) $ignorarId) {
                return $tentativa;
            }
            $tentativa = $slug . '_' . $i++;
        }
    }

    private function parametros(array $dados): array
    {
        $modulos = $dados['modules'] ?? null;
        return [
            'name'           => $dados['name'],
            'slug'           => $dados['slug'],
            'description'    => $dados['description'] ?? null,
            'price_cents'    => (int) ($dados['price_cents'] ?? 0),
            'billing_period' => $dados['billing_period'] ?? 'monthly',
            'duration_days'  => $dados['duration_days'] ?? null,
            'modules'        => $modulos === null ? null : json_encode(array_values($modulos), JSON_UNESCAPED_UNICODE),
            'is_free'        => (int) ($dados['is_free'] ?? 0),
            'is_default'     => (int) ($dados['is_default'] ?? 0),
            'status'         => $dados['status'] ?? 'active',
            'sort_order'     => (int) ($dados['sort_order'] ?? 0),
        ];
    }
}
