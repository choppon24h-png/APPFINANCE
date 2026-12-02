<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Audit\AuditLogger;
use App\Core\Controller;
use App\Core\Diagnostics;
use App\Core\Logger;
use App\Models\Account;
use App\Models\Category;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Services\Documents\AttachmentStorage;
use App\Services\FinanceService;
use App\Support\DatePeriod;
use App\Support\FinanceInput;
use Throwable;

class TransactionController extends Controller
{
    private function userId(): int { return (int) Auth::user()->id; }

    public function index(): void
    {
        // Sem nenhum filtro na URL, abre nos DEBITOS DO MES (pedido do
        // usuario). O periodo virou um seletor (mes, dia, semana, ultimos 3
        // meses, personalizado ou todos) resolvido por DatePeriod.
        $semFiltro = empty($_GET);
        $filters = [];
        foreach (['search','type','status','date_from','date_to','center_kind','periodo'] as $key) {
            if (!empty($_GET[$key])) $filters[$key] = trim((string) $_GET[$key]);
        }
        foreach (['account_id','category_id','cost_center_id','patrimony_id','event_id'] as $key) {
            if (!empty($_GET[$key]) && ctype_digit((string) $_GET[$key])) $filters[$key] = (int) $_GET[$key];
        }
        // O evento chega como ?evento=ID (link amigável) e vira event_id.
        if (!empty($_GET['evento']) && ctype_digit((string) $_GET['evento'])) {
            $filters['event_id'] = (int) $_GET['evento'];
        }
        if ($semFiltro) {
            $filters['type'] = 'expense';
        }

        $periodo = DatePeriod::resolver(
            $filters['periodo'] ?? null,
            $filters['date_from'] ?? null,
            $filters['date_to'] ?? null
        );
        // "Débitos de dezembro" quando a lista é de despesas, "Créditos" para
        // receitas e "Mês de ..." quando todos os tipos aparecem.
        $periodo = DatePeriod::aplicarTipo($periodo, $filters['type'] ?? null);
        $filters['periodo'] = $periodo['periodo'];
        $filters['date_from'] = $periodo['from'] ?? '';
        $filters['date_to'] = $periodo['to'] ?? '';

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $model = new Transaction();
        $perPage = 20;
        $total = $model->countForUser($this->userId(), $filters);
        $inicioMes = date('Y-m-01');
        $fimMes = date('Y-m-t');
        $this->view('transactions/index', [
            'title' => 'Lançamentos', 'transactions' => $model->paginateForUser($this->userId(), $filters, $page, $perPage),
            'filters' => $filters, 'page' => $page, 'pages' => max(1, (int) ceil($total / $perPage)),
            'accounts' => (new Account())->forUser($this->userId()),
            'categories' => (new Category())->forUser($this->userId()),
            'costCenters' => (new CostCenter())->forUser($this->userId()),
            'resumoMes' => $model->summary($this->userId(), $inicioMes, $fimMes),
            'mesReferencia' => date('m/Y'),
            'padraoDebitos' => $semFiltro,
            'periodoInfo' => $periodo,
            'paymentMethods' => (new PaymentMethod())->options($this->userId()),
            'patrimonyAssets' => (new \App\Models\Patrimony())->options($this->userId()),
            'events' => (new Event())->options($this->userId(), $filters['event_id'] ?? null),
            'eventosAtivos' => (new Event())->ativos($this->userId(), 8),
            'eventoFiltro' => !empty($filters['event_id'])
                ? (new Event())->findForUser((int) $filters['event_id'], $this->userId())
                : null,
        ]);
    }

    public function create(): void
    {
        $this->view('transactions/form', $this->formData(null));
    }

    public function store(): void
    {
        $codigo = Diagnostics::inicio('lancamento.cadastro', [
            'user_id' => $this->userId(), 'payload' => Diagnostics::payload($_POST),
        ]);
        try {
            $divididos = $this->pagamentosDivididos($_POST['split_payments'] ?? null);
            $id = 0;
            if ($divididos !== []) {
                // "Uma despesa por pagamento": cada forma de pagamento vira um
                // lançamento (permite conta diferente por pagamento), com o
                // mesmo documento, data, categoria e evento.
                foreach ($divididos as $indice => $pagamento) {
                    $dados = $_POST;
                    $dados['amount'] = number_format((float) $pagamento['amount'], 2, '.', '');
                    $dados['payment_method'] = $pagamento['payment_method'];
                    $rotulo = trim((string) ($pagamento['label'] ?? ''));
                    $base = trim((string) ($_POST['description'] ?? ''));
                    $dados['description'] = mb_substr(
                        $base . ($rotulo !== '' ? ' — ' . $rotulo : ''),
                        0,
                        180
                    );
                    $novo = (new FinanceService())->createTransaction($this->userId(), $dados);
                    if ($indice === 0) {
                        $id = $novo;
                        $this->processAttachment($novo);
                    }
                    AuditLogger::log('create', 'transaction', $novo, [
                        'type' => $_POST['type'] ?? null,
                        'split' => count($divididos),
                    ]);
                }
            } else {
                $id = (new FinanceService())->createTransaction($this->userId(), $_POST);
                $this->processAttachment($id);
                AuditLogger::log('create', 'transaction', $id, ['type' => $_POST['type'] ?? null]);
            }
            Diagnostics::sucesso('lancamento.cadastro', $codigo, [
                'user_id' => $this->userId(), 'transaction_id' => $id, 'tipo' => $_POST['type'] ?? null,
            ]);
            $this->flash('success', 'Lançamento salvo com sucesso.');
            $this->redirect('/lancamentos');
        } catch (Throwable $e) {
            Diagnostics::falha('lancamento.cadastro', $codigo, $e, [
                'user_id' => $this->userId(), 'payload' => Diagnostics::payload($_POST),
            ]);
            $this->flash('error', Diagnostics::mensagem($e, $codigo, 'Não foi possível salvar o lançamento.'));
            $this->redirect('/lancamentos/novo');
        }
    }

    public function edit(string $id): void
    {
        $transaction = (new Transaction())->findForUser(FinanceInput::intId($id, 'Lançamento', true), $this->userId());
        if (!$transaction) { $this->flash('error', 'Lançamento não encontrado.'); $this->redirect('/lancamentos'); }
        $this->view('transactions/form', $this->formData($transaction));
    }

    public function update(string $id): void
    {
        try {
            $id = FinanceInput::intId($id, 'Lançamento', true);
            (new FinanceService())->updateTransaction($this->userId(), $id, $_POST);
            $this->processAttachment($id, true);
            AuditLogger::log('update', 'transaction', $id);
            $this->flash('success', 'Lançamento atualizado.');
        } catch (Throwable $e) {
            $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível atualizar o lançamento.');
        }
        $this->redirect('/lancamentos');
    }

    public function destroy(string $id): void
    {
        try {
            $id = FinanceInput::intId($id, 'Lançamento', true);
            $anexo = (new Transaction())->findForUser($id, $this->userId())?->attachment_path;
            if ((new FinanceService())->deleteTransaction($this->userId(), $id)) {
                if ($anexo) (new AttachmentStorage())->delete($anexo);
                AuditLogger::log('delete', 'transaction', $id);
                $this->flash('success', 'Lançamento excluído.');
            } else $this->flash('error', 'Lançamento não encontrado.');
        } catch (Throwable $e) { $this->flash('error', 'Não foi possível excluir o lançamento.'); }
        $this->redirect('/lancamentos');
    }

    public function duplicate(string $id): void
    {
        try {
            $newId = (new FinanceService())->duplicateTransaction($this->userId(), FinanceInput::intId($id, 'Lançamento', true));
            AuditLogger::log('duplicate', 'transaction', $newId);
            $this->flash('success', 'Lançamento duplicado.');
        } catch (Throwable $e) { $this->flash('error', 'Não foi possível duplicar o lançamento.'); }
        $this->redirect('/lancamentos');
    }

    public function status(string $id): void
    {
        try {
            $id = FinanceInput::intId($id, 'Lançamento', true);
            // Compra de cartão não é baixada por aqui: a fatura é liquidada na
            // tela do cartão (total, parcial ou compras marcadas), porque o
            // pagamento pode sair de mais de uma conta.
            $lancamento = (new Transaction())->findForUser($id, $this->userId());
            if ($lancamento
                && ($lancamento->account_type ?? '') === 'credit_card'
                && (string) ($_POST['status'] ?? '') === 'paid') {
                $this->flash('warning', 'Compra de cartão é quitada na fatura: escolha o valor e de qual conta sai o pagamento.');
                $this->redirect('/cartoes/' . (int) $lancamento->account_id . '/fatura?ids[]=' . $id);
            }
            (new FinanceService())->updateStatus($this->userId(), $id, (string) ($_POST['status'] ?? ''));
            AuditLogger::log('status', 'transaction', $id, ['status' => $_POST['status'] ?? null]);
            $this->flash('success', 'Status atualizado.');
        } catch (Throwable $e) { $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível atualizar o status.'); }
        $this->redirect($this->listReturnUrl());
    }

    /**
     * Depois de dar baixa, volta para a mesma listagem (filtros e pagina).
     * Aceita apenas caminhos internos de /lancamentos, para nao virar
     * redirecionamento aberto.
     */
    private function listReturnUrl(): string
    {
        $to = trim((string) ($_POST['return_to'] ?? ''));
        $permitido = $to === '/lancamentos' || str_starts_with($to, '/lancamentos?');
        if (!$permitido || str_contains($to, '//') || str_contains($to, '\\') || str_contains($to, "\n")) {
            return '/lancamentos';
        }
        return $to;
    }

    public function transferForm(): void
    {
        $this->view('transactions/transfer', ['title' => 'Transferir entre contas', 'accounts' => (new Account())->forUser($this->userId(), true)]);
    }

    public function transfer(): void
    {
        try {
            $transferId = (new FinanceService())->createTransfer($this->userId(), $_POST);
            AuditLogger::log('create', 'transfer', null, ['transfer_id' => $transferId]);
            $this->flash('success', 'Transferência concluída. Ela não foi contabilizada como receita ou despesa.');
        } catch (Throwable $e) { $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível transferir.'); }
        $this->redirect('/lancamentos');
    }

    private function formData(?object $transaction): array
    {
        return [
            'title' => $transaction ? 'Editar lançamento' : 'Novo lançamento', 'transaction' => $transaction,
            'accounts' => (new Account())->forUser($this->userId(), true),
            'categories' => (new Category())->forUser($this->userId(), null, true),
            'costCenters' => (new CostCenter())->forUser($this->userId(), true),
            'paymentMethods' => (new PaymentMethod())->options($this->userId(), $transaction->payment_method ?? null),
            'patrimonyAssets' => (new \App\Models\Patrimony())->options($this->userId()),
            'events' => (new Event())->options($this->userId(), $transaction->event_id ?? null),
            'selectedEvent' => (int) ($transaction->event_id ?? ($_GET['evento'] ?? 0)),
        ];
    }

    /** Envia/troca/remove o anexo do lancamento (falha nao desfaz o lancamento). */
    /**
     * Lista de pagamentos enviada pelo leitor de documentos quando o usuário
     * escolhe "uma despesa por pagamento".
     *
     * @return array<int,array{amount:float,payment_method:string,label:string}>
     */
    private function pagamentosDivididos(mixed $json): array
    {
        if (!is_string($json) || trim($json) === '') {
            return [];
        }
        $lista = json_decode($json, true);
        if (!is_array($lista) || count($lista) < 2) {
            return [];
        }
        if ((string) ($_POST['type'] ?? 'expense') !== 'expense') {
            return [];
        }
        $permitidos = ['pix', 'cartao_credito', 'cartao_debito', 'dinheiro', 'boleto', 'transferencia',
                       'debito_conta', 'debito_automatico', 'outro'];
        $out = [];
        $soma = 0.0;
        foreach ($lista as $item) {
            if (!is_array($item)) {
                return [];
            }
            $valor = round((float) ($item['amount'] ?? 0), 2);
            if ($valor <= 0) {
                return [];
            }
            $forma = (string) ($item['payment_method'] ?? 'outro');
            if (!in_array($forma, $permitidos, true)) {
                $forma = 'outro';
            }
            $soma += $valor;
            $out[] = [
                'amount'         => $valor,
                'payment_method' => $forma,
                'label'          => (string) ($item['label'] ?? $item['method'] ?? ''),
            ];
        }
        $totalFormulario = round((float) str_replace(',', '.', (string) ($_POST['amount'] ?? 0)), 2);
        // A soma dos pagamentos tem de fechar com o total exibido (tolerância de 2 centavos).
        if ($totalFormulario > 0 && abs($soma - $totalFormulario) > 0.02) {
            return [];
        }
        return $out;
    }

    private function processAttachment(int $id, bool $isUpdate = false): void
    {
        $model = new Transaction();
        $storage = new AttachmentStorage();
        $atual = $model->findForUser($id, $this->userId());
        if (!$atual) {
            return;
        }
        $path = $atual->attachment_path ?? null;
        if ($isUpdate && !empty($_POST['remove_attachment']) && $path) {
            $storage->delete($path);
            $model->setAttachment($id, $this->userId(), null);
            $path = null;
        }
        if (empty($_FILES['attachment']['name'])) {
            return;
        }
        try {
            $novo = $storage->save($this->userId(), $_FILES['attachment']);
            if ($path) {
                $storage->delete($path);
            }
            $model->setAttachment($id, $this->userId(), $novo);
        } catch (Throwable $e) {
            Logger::warning('lancamento.anexo', ['id' => $id, 'erro' => $e->getMessage()]);
            $this->flash('warning', 'Lançamento salvo, mas o anexo não foi enviado: ' . $e->getMessage());
        }
    }

    private function flash(string $type, string $message): void { \App\Core\Flash::set($type, $message); }
}
