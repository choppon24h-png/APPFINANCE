<?php
namespace App\Models;

use App\Core\Model;
use PDO;

/**
 * Caixa de entrada de notificações do usuário.
 *
 * Cada aviso tem uma chave de deduplicação (`dedupe_key`) única por usuário,
 * então o mesmo alerta não aparece duas vezes no dia — mesmo que a página
 * seja aberta várias vezes.
 */
class Notification extends Model
{
    protected string $table = 'notifications';

    public const LEVELS = [
        'info'     => 'Informação',
        'success'  => 'Boa notícia',
        'warning'  => 'Atenção',
        'critical' => 'Urgente',
    ];

    /**
     * Cria o aviso se ainda não existir com a mesma chave.
     * @return bool true quando criou algo novo
     */
    public function criar(int $userId, array $dados): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO notifications (user_id, kind, level, title, message, url, dedupe_key)
             VALUES (:user_id, :kind, :level, :title, :message, :url, :dedupe_key)
             ON DUPLICATE KEY UPDATE id = id'
        );
        $stmt->execute([
            'user_id'    => $userId,
            'kind'       => mb_substr((string) ($dados['kind'] ?? 'geral'), 0, 40),
            'level'      => array_key_exists((string) ($dados['level'] ?? 'info'), self::LEVELS) ? $dados['level'] : 'info',
            'title'      => mb_substr((string) ($dados['title'] ?? 'Notificação'), 0, 160),
            'message'    => mb_substr((string) ($dados['message'] ?? ''), 0, 500),
            'url'        => $dados['url'] ?? null,
            'dedupe_key' => mb_substr((string) ($dados['dedupe_key'] ?? uniqid('n', true)), 0, 120),
        ]);
        return $stmt->rowCount() > 0;
    }

    /** Lista mais recentes primeiro. */
    public function forUser(int $userId, int $limite = 20, bool $somenteNaoLidas = false): array
    {
        $sql = 'SELECT * FROM notifications WHERE user_id = :user_id';
        if ($somenteNaoLidas) {
            $sql .= ' AND read_at IS NULL';
        }
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT :limite';
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limite', max(1, $limite), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function unreadCount(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND read_at IS NULL');
        $stmt->execute(['user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public function total(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public function marcarLida(int $id, int $userId): bool
    {
        $stmt = $this->pdo->prepare('UPDATE notifications SET read_at = NOW() WHERE id = :id AND user_id = :user_id AND read_at IS NULL');
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    public function marcarTodasLidas(int $userId): int
    {
        $stmt = $this->pdo->prepare('UPDATE notifications SET read_at = NOW() WHERE user_id = :user_id AND read_at IS NULL');
        $stmt->execute(['user_id' => $userId]);
        return $stmt->rowCount();
    }

    public function limpar(int $userId): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM notifications WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);
        return $stmt->rowCount();
    }

    /** Ícone e cor por tipo, usados na lista. */
    public static function visual(string $kind): array
    {
        return match ($kind) {
            'vencimento'   => ['calendar', 'warning'],
            'dolar'        => ['dollar', 'info'],
            'investimento' => ['chart', 'success'],
            'saldo'        => ['wallet', 'warning'],
            'seguranca'    => ['shield', 'critical'],
            default        => ['bell', 'info'],
        };
    }
}
