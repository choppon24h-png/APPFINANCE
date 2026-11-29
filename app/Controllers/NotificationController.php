<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Notification;
use App\Services\NotificationService;
use Throwable;

/**
 * Caixa de entrada de notificações: página completa, painel do topo (JSON)
 * e as ações de marcar como lida.
 */
class NotificationController extends Controller
{
    private function userId(): int
    {
        return (int) Auth::user()->id;
    }

    public function index(): void
    {
        $servico = new NotificationService();
        $servico->sync($this->userId());
        $modelo = new Notification();
        $filtro = (string) ($_GET['filtro'] ?? 'todas');
        $itens = $modelo->forUser($this->userId(), 100, $filtro === 'nao-lidas');
        $this->view('notifications/index', [
            'title'    => 'Notificações',
            'itens'    => $itens,
            'filtro'   => $filtro,
            'naoLidas' => $servico->unread($this->userId()),
            'total'    => $servico->total($this->userId()),
            'csrf'     => $this->csrfToken(),
        ]);
    }

    /** Painel do topo: últimas notificações + contador. */
    public function feed(): void
    {
        $servico = new NotificationService();
        $servico->sync($this->userId());
        $itens = array_map(static function (object $item): array {
            return [
                'id'        => (int) $item->id,
                'kind'      => (string) $item->kind,
                'level'     => (string) $item->level,
                'title'     => (string) $item->title,
                'message'   => (string) $item->message,
                'url'       => (string) ($item->url ?? ''),
                'read'      => $item->read_at !== null,
                'when'      => self::quando((string) $item->created_at),
            ];
        }, $servico->feed($this->userId(), 12));

        $this->json([
            'unread' => $servico->unread($this->userId()),
            'items'  => $itens,
            'csrf'   => $this->csrfToken(),
        ]);
    }

    public function read(string $id): void
    {
        try {
            $ok = (new NotificationService())->marcarLida((int) $id, $this->userId());
            if ($this->esperaJson()) {
                $this->json(['ok' => $ok, 'unread' => (new NotificationService())->unread($this->userId())]);
            }
            if ($ok) {
                $this->flash('success', 'Notificação marcada como lida.');
            }
        } catch (Throwable $e) {
            if ($this->esperaJson()) {
                $this->json(['ok' => false], 400);
            }
        }
        $this->redirect('/notificacoes');
    }

    public function readAll(): void
    {
        $total = (new NotificationService())->marcarTodasLidas($this->userId());
        if ($this->esperaJson()) {
            $this->json(['ok' => true, 'marked' => $total, 'unread' => 0]);
        }
        $this->flash('success', $total > 0 ? "{$total} notificação(ões) marcada(s) como lida(s)." : 'Nada para marcar.');
        $this->redirect('/notificacoes');
    }

    /** Cria um aviso de teste para o usuário ver o painel funcionando. */
    public function test(): void
    {
        (new NotificationService())->teste($this->userId());
        if ($this->esperaJson()) {
            $this->json(['ok' => true]);
        }
        $this->flash('success', 'Aviso de teste criado. Abra o sino no topo para ver.');
        $this->redirect('/perfil?tab=notificacoes');
    }

    public function clear(): void
    {
        $total = (new Notification())->limpar($this->userId());
        $this->flash('success', $total > 0 ? "{$total} notificação(ões) removida(s)." : 'Caixa já estava vazia.');
        $this->redirect('/notificacoes');
    }

    private function esperaJson(): bool
    {
        return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
    }

    /** Texto curto de "quando aconteceu", no fuso de São Paulo. */
    public static function quando(string $data): string
    {
        $timestamp = strtotime($data . ' UTC');
        if ($timestamp === false) {
            return $data;
        }
        $diff = time() - $timestamp;
        if ($diff < 60) {
            return 'agora';
        }
        if ($diff < 3600) {
            return intdiv($diff, 60) . ' min';
        }
        if ($diff < 86400) {
            return intdiv($diff, 3600) . ' h';
        }
        if ($diff < 172800) {
            return 'ontem';
        }
        return date('d/m', $timestamp);
    }

    private function flash(string $type, string $message): void
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }
}
