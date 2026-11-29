<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Audit\AuditLogger;
use App\Core\Controller;
use App\Core\Diagnostics;
use App\Models\Account;
use App\Models\Investment;
use App\Models\InvestmentType;
use App\Services\InvestmentProjection;
use App\Services\InvestmentService;
use App\Support\FinanceInput;
use Throwable;

class InvestmentController extends Controller
{
    private function userId(): int { return (int) Auth::user()->id; }

    public function index(): void
    {
        $model = new Investment();
        $cotacoes = new \App\Services\QuoteService();
        try { $cotacoes->ensureFresh(); } catch (Throwable) { /* segue com a última cotação gravada */ }
        $order = ($_GET['order'] ?? 'absolute') === 'percentage' ? 'percentage' : 'absolute';
        $investments = $model->forUser($this->userId());
        $estimativas = [];
        $totalEstimado = 0.0;
        foreach ($investments as $investment) {
            $estimativa = InvestmentProjection::estimate($investment);
            $estimativas[(int) $investment->id] = $estimativa;
            if ($investment->status === 'active') $totalEstimado += $estimativa['monthly_amount'];
        }
        $this->view('investments/index', [
            'title' => 'Investimentos', 'investments' => $investments,
            'totals' => $model->totals($this->userId()), 'ranking' => $model->ranked($this->userId(), $order),
            'order' => $order, 'estimativas' => $estimativas, 'totalEstimado' => $totalEstimado,
            'tipos' => (new InvestmentType())->forUser($this->userId(), true),
            'atualizadoEm' => $cotacoes->lastUpdated(),
        ]);
    }

    public function create(): void
    {
        $this->view('investments/form', $this->formData(null));
    }

    public function store(): void
    {
        $codigo = Diagnostics::inicio('investimento.cadastro', [
            'user_id' => $this->userId(), 'payload' => Diagnostics::payload($_POST),
        ]);
        try {
            $id = (new InvestmentService())->create($this->userId(), $_POST);
            AuditLogger::log('create', 'investment', $id);
            Diagnostics::sucesso('investimento.cadastro', $codigo, ['user_id' => $this->userId(), 'investment_id' => $id]);
            $this->flash('success', 'Investimento aplicado e saldo da conta atualizado.');
        } catch (Throwable $e) {
            Diagnostics::falha('investimento.cadastro', $codigo, $e, ['user_id' => $this->userId(), 'payload' => Diagnostics::payload($_POST)]);
            $this->flash('error', Diagnostics::mensagem($e, $codigo, 'Não foi possível cadastrar o investimento.'));
        }
        $this->redirect('/investimentos');
    }

    public function edit(string $id): void
    {
        $investment = (new Investment())->findForUser(FinanceInput::intId($id, 'Investimento', true), $this->userId());
        if (!$investment) { $this->flash('error', 'Investimento não encontrado.'); $this->redirect('/investimentos'); }
        $this->view('investments/form', $this->formData($investment));
    }

    public function update(string $id): void
    {
        try {
            $id = FinanceInput::intId($id, 'Investimento', true);
            (new InvestmentService())->update($this->userId(), $id, $_POST);
            AuditLogger::log('update', 'investment', $id);
            $this->flash('success', 'Investimento atualizado.');
        } catch (Throwable $e) { $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível atualizar o investimento.'); }
        $this->redirect('/investimentos');
    }

    public function redeemForm(string $id): void
    {
        $investment = (new Investment())->findForUser(FinanceInput::intId($id, 'Investimento', true), $this->userId());
        if (!$investment) { $this->flash('error', 'Investimento não encontrado.'); $this->redirect('/investimentos'); }
        $this->view('investments/redeem', ['title' => 'Resgatar investimento', 'investment' => $investment]);
    }

    public function redeem(string $id): void
    {
        try {
            $id = FinanceInput::intId($id, 'Investimento', true);
            (new InvestmentService())->redeem($this->userId(), $id, $_POST);
            AuditLogger::log('create', 'investment_redemption', $id, ['amount' => $_POST['amount'] ?? null]);
            $this->flash('success', 'Resgate registrado e devolvido à conta de origem.');
        } catch (Throwable $e) { $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível registrar o resgate.'); }
        $this->redirect('/investimentos');
    }

    public function returnForm(string $id): void
    {
        $investment = (new Investment())->findForUser(FinanceInput::intId($id, 'Investimento', true), $this->userId());
        if (!$investment) { $this->flash('error', 'Investimento não encontrado.'); $this->redirect('/investimentos'); }
        $estimativa = InvestmentProjection::estimate($investment);
        $this->view('investments/return', [
            'title' => 'Registrar rendimento',
            'investment' => $investment,
            'estimativa' => $estimativa,
            'usarEstimativa' => !empty($_GET['estimado']),
        ]);
    }

    public function addReturn(string $id): void
    {
        try {
            $id = FinanceInput::intId($id, 'Investimento', true);
            (new InvestmentService())->addReturn($this->userId(), $id, $_POST);
            AuditLogger::log('create', 'investment_return', $id, ['month' => $_POST['reference_month'] ?? null, 'year' => $_POST['reference_year'] ?? null]);
            $this->flash('success', 'Rendimento registrado.');
        } catch (Throwable $e) { $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível registrar o rendimento.'); }
        $this->redirect('/investimentos');
    }

    public function history(string $id): void
    {
        $id = FinanceInput::intId($id, 'Investimento', true); $model = new Investment();
        $investment = $model->findForUser($id, $this->userId());
        if (!$investment) { $this->flash('error', 'Investimento não encontrado.'); $this->redirect('/investimentos'); }
        $this->view('investments/history', [
            'title' => 'Histórico de rendimentos', 'investment' => $investment,
            'returns' => $model->returnsForUser($id, $this->userId()),
            'estimativa' => InvestmentProjection::estimate($investment),
        ]);
    }

    private function formData(?object $investment): array
    {
        return [
            'title' => $investment ? 'Editar investimento' : 'Novo investimento',
            'investment' => $investment,
            'accounts' => (new Account())->forUser($this->userId(), true),
            'investmentTypes' => (new InvestmentType())->forUser($this->userId(), true),
            'referenceRates' => InvestmentType::REFERENCE_RATES,
            'benchmarkLabels' => InvestmentType::BENCHMARKS,
            'ativos' => (new \App\Services\MarketCatalogService())->popular(80),
        ];
    }

    private function flash(string $type, string $message): void { $_SESSION['flash'] = ['type' => $type, 'message' => $message]; }
}
