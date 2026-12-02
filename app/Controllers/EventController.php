<?php
namespace App\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Diagnostics;
use App\Models\Category;
use App\Models\Event;
use App\Models\Transaction;
use App\Support\FinanceInput;
use App\Support\TextCase;
use Throwable;

/**
 * Eventos: viagem, festa, obra, curso... Cada evento agrupa os lançamentos
 * daquele acontecimento e mostra quanto já foi gasto, o que está pendente e
 * quanto sobra do orçamento. Nada muda no fluxo normal: as contas continuam
 * entrando em Lançamentos, nas contas e categorias de sempre.
 */
class EventController extends Controller
{
    private function userId(): int
    {
        return (int) Auth::user()->id;
    }

    private function flash(string $type, string $message): void
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    public function index(): void
    {
        $model = new Event();
        $filtro = trim((string) ($_GET['situacao'] ?? ''));
        $eventos = $model->forUser($this->userId(), $filtro !== '' ? $filtro : null);
        $this->view('events/index', [
            'title'    => 'Eventos',
            'events'   => $eventos,
            'totals'   => $model->totals($this->userId()),
            'filtro'   => $filtro,
            'tipos'    => Event::TIPOS,
            'situacoes' => Event::SITUACOES,
        ]);
    }

    public function create(): void
    {
        $this->view('events/form', $this->formData(null));
    }

    public function store(): void
    {
        $codigo = Diagnostics::inicio('evento.cadastro', [
            'user_id' => $this->userId(), 'payload' => Diagnostics::payload($_POST),
        ]);
        try {
            $dados = $this->dados($_POST);
            $id = (new Event())->create($this->userId(), $dados);
            AuditLogger::log('create', 'event', $id, ['name' => $dados['name']]);
            Diagnostics::sucesso('evento.cadastro', $codigo, ['user_id' => $this->userId(), 'event_id' => $id]);
            $this->flash('success', 'Evento criado. Agora é só lançar as contas nele.');
            $this->redirect('/eventos/' . $id);
        } catch (Throwable $e) {
            Diagnostics::falha('evento.cadastro', $codigo, $e, [
                'user_id' => $this->userId(), 'payload' => Diagnostics::payload($_POST),
            ]);
            $this->flash('error', Diagnostics::mensagem($e, $codigo, 'Não foi possível criar o evento.'));
            $this->redirect('/eventos/novo');
        }
    }

    public function show(string $id): void
    {
        $eventoId = FinanceInput::intId($id, 'Evento', true);
        $model = new Event();
        $evento = $model->findForUser($eventoId, $this->userId());
        if (!$evento) {
            $this->flash('error', 'Evento não encontrado.');
            $this->redirect('/eventos');
        }

        $transactions = new Transaction();
        $lancamentos = $transactions->allForUser($this->userId(), ['event_id' => $eventoId]);
        $this->view('events/show', [
            'title'     => (string) $evento->name,
            'event'     => $evento,
            'entries'   => $lancamentos,
            'porCategoria' => $model->porCategoria($eventoId, $this->userId()),
            'tipos'     => Event::TIPOS,
            'situacoes' => Event::SITUACOES,
            'statusLabels' => ['pending' => 'Pendente', 'paid' => 'Paga', 'overdue' => 'Vencida', 'cancelled' => 'Cancelada', 'expected' => 'Prevista', 'received' => 'Recebida', 'late' => 'Atrasada'],
        ]);
    }

    public function edit(string $id): void
    {
        $evento = (new Event())->findForUser(FinanceInput::intId($id, 'Evento', true), $this->userId());
        if (!$evento) {
            $this->flash('error', 'Evento não encontrado.');
            $this->redirect('/eventos');
        }
        $this->view('events/form', $this->formData($evento));
    }

    public function update(string $id): void
    {
        $eventoId = FinanceInput::intId($id, 'Evento', true);
        try {
            $model = new Event();
            if (!$model->findForUser($eventoId, $this->userId())) {
                throw new \InvalidArgumentException('Evento não encontrado.');
            }
            $dados = $this->dados($_POST);
            $model->update($eventoId, $this->userId(), $dados);
            AuditLogger::log('update', 'event', $eventoId, ['name' => $dados['name']]);
            $this->flash('success', 'Evento atualizado.');
            $this->redirect('/eventos/' . $eventoId);
        } catch (Throwable $e) {
            $this->flash('error', $e instanceof \InvalidArgumentException
                ? $e->getMessage()
                : 'Não foi possível atualizar o evento.');
            $this->redirect('/eventos/' . $eventoId . '/editar');
        }
    }

    /** Encerra (ou reabre) o evento sem excluir nada. */
    public function status(string $id): void
    {
        $eventoId = FinanceInput::intId($id, 'Evento', true);
        try {
            $model = new Event();
            $evento = $model->findForUser($eventoId, $this->userId());
            if (!$evento) {
                throw new \InvalidArgumentException('Evento não encontrado.');
            }
            $novo = FinanceInput::enum($_POST['status'] ?? null, 'Situação', array_keys(Event::SITUACOES), (string) $evento->status);
            $model->update($eventoId, $this->userId(), [
                'name'        => $evento->name,
                'kind'        => $evento->kind,
                'description' => $evento->description,
                'start_date'  => $evento->start_date,
                'end_date'    => $evento->end_date,
                'budget'      => $evento->budget,
                'status'      => $novo,
            ]);
            AuditLogger::log('status', 'event', $eventoId, ['status' => $novo]);
            $this->flash('success', 'Situação do evento atualizada para ' . Event::situacaoLabel($novo) . '.');
        } catch (Throwable $e) {
            $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível alterar a situação.');
        }
        $this->redirect('/eventos/' . $eventoId);
    }

    public function destroy(string $id): void
    {
        $eventoId = FinanceInput::intId($id, 'Evento', true);
        try {
            $model = new Event();
            $evento = $model->findForUser($eventoId, $this->userId());
            if (!$evento) {
                throw new \InvalidArgumentException('Evento não encontrado.');
            }
            $model->delete($eventoId, $this->userId());
            AuditLogger::log('delete', 'event', $eventoId, ['name' => $evento->name]);
            $this->flash('success', 'Evento excluído. Os lançamentos continuam em Lançamentos, sem o vínculo.');
        } catch (Throwable $e) {
            $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível excluir o evento.');
        }
        $this->redirect('/eventos');
    }

    /** Valida e normaliza o que veio do formulário. */
    private function dados(array $input): array
    {
        $nome = TextCase::doUsuario(FinanceInput::text($input['name'] ?? null, 'Nome do evento', 120, true), $this->userId());
        $descricao = TextCase::doUsuario(FinanceInput::text($input['description'] ?? null, 'Observação', 255, false), $this->userId());
        $inicio = FinanceInput::date($input['start_date'] ?? null, 'Data de início', false);
        $fim = FinanceInput::date($input['end_date'] ?? null, 'Data de término', false);
        if ($inicio && $fim && $fim < $inicio) {
            throw new \InvalidArgumentException('A data de término não pode ser antes do início.');
        }
        return [
            'name'        => $nome,
            'kind'        => FinanceInput::enum($input['kind'] ?? null, 'Tipo do evento', array_keys(Event::TIPOS), 'outro'),
            'description' => $descricao,
            'start_date'  => $inicio,
            'end_date'    => $fim,
            'budget'      => FinanceInput::nonNegativeAmount($input['budget'] ?? 0, 'Orçamento'),
            'status'      => FinanceInput::enum($input['status'] ?? null, 'Situação', array_keys(Event::SITUACOES), 'active'),
        ];
    }

    private function formData(?object $evento): array
    {
        return [
            'title'     => $evento ? 'Editar evento' : 'Novo evento',
            'event'     => $evento,
            'tipos'     => Event::TIPOS,
            'situacoes' => Event::SITUACOES,
            'categorias' => (new Category())->forUser($this->userId()),
        ];
    }
}
