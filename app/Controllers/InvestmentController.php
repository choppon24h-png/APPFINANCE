<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Audit\AuditLogger;
use App\Core\Controller;
use App\Core\Diagnostics;
use App\Models\Account;
use App\Models\Investment;
use App\Models\InvestmentType;
use App\Models\InvestmentValuation;
use App\Services\InvestmentPortfolio;
use App\Services\InvestmentProjection;
use App\Services\InvestmentService;
use App\Services\InvestmentValuationService;
use App\Services\QuoteService;
use App\Support\FinanceInput;
use Throwable;

class InvestmentController extends Controller
{
    private function userId(): int { return (int) Auth::user()->id; }

    public function index(): void
    {
        $cotacoes = new QuoteService();
        try { $cotacoes->ensureFresh(); } catch (Throwable) { /* segue com a última cotação gravada */ }
        $order = ($_GET['order'] ?? 'absolute') === 'percentage' ? 'percentage' : 'absolute';
        $carteira = (new InvestmentPortfolio($cotacoes))->build($this->userId());
        $estimado = 0.0;
        foreach ($carteira['groups'] as $grupo) {
            foreach ($grupo['investments'] as $investment) {
                if (($investment->status ?? 'active') === 'active') {
                    $estimado += (float) $investment->estimate_monthly;
                }
            }
        }
        $this->view('investments/index', [
            'title' => 'Investimentos',
            'groups' => $carteira['groups'],
            'totals' => $carteira['totals'],
            'month' => $carteira['month'],
            'totalEstimado' => $estimado,
            'ranking' => (new Investment())->ranked($this->userId(), $order),
            'order' => $order,
            'ultimas' => (new InvestmentValuation())->lastByInvestment($this->userId()),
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

    /**
     * "Atualizar valor agora": o usuário digita quanto a aplicação vale hoje
     * e o sistema registra a diferença como rendimento do mês.
     */
    public function updateValue(string $id): void
    {
        $id = FinanceInput::intId($id, 'Investimento', true);
        try {
            $resumo = (new InvestmentValuationService())->updateInvestment($this->userId(), $id, $_POST);
            AuditLogger::log('update', 'investment_valuation', $id, [
                'previous' => $resumo['previous'], 'new' => $resumo['new'], 'change' => $resumo['change'],
            ]);
            $this->flash('success', $this->resumoAtualizacao($resumo));
        } catch (Throwable $e) {
            $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível atualizar o valor do investimento.');
        }
        $this->redirect('/investimentos#investimento-' . $id);
    }

    /** Atualização feita direto na conta de investimento sem aplicação detalhada. */
    public function updateAccountValue(string $id): void
    {
        $id = FinanceInput::intId($id, 'Conta', true);
        try {
            $resumo = (new InvestmentValuationService())->updateAccount($this->userId(), $id, $_POST);
            AuditLogger::log('update', 'investment_account_valuation', $id, [
                'previous' => $resumo['previous'], 'new' => $resumo['new'], 'change' => $resumo['change'],
            ]);
            $this->flash('success', $this->resumoAtualizacao($resumo));
        } catch (Throwable $e) {
            $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível atualizar o valor da conta.');
        }
        $this->redirect('/investimentos#conta-' . $id);
    }

    /** Relatório da carteira: posição, rendimento do período e mês a mês. */
    public function report(): void
    {
        $hoje = date('Y-m-d');
        $de = $this->dataQuery($_GET['de'] ?? null, date('Y') . '-01-01');
        $ate = $this->dataQuery($_GET['ate'] ?? null, $hoje);
        if ($de > $ate) { [$de, $ate] = [$ate, $de]; }
        $contaId = isset($_GET['conta']) && $_GET['conta'] !== '' ? (int) $_GET['conta'] : 0;

        $cotacoes = new QuoteService();
        try { $cotacoes->ensureFresh(); } catch (Throwable) { }
        $carteira = (new InvestmentPortfolio($cotacoes))->build($this->userId());
        $model = new Investment();
        $lancamentos = $model->returnsBetween(
            $this->userId(),
            (int) substr($de, 0, 4), (int) substr($de, 5, 2),
            (int) substr($ate, 0, 4), (int) substr($ate, 5, 2)
        );

        $porInvestimento = [];
        $meses = [];
        foreach ($lancamentos as $linha) {
            $chave = $linha->reference_year . '-' . str_pad((string) $linha->reference_month, 2, '0', STR_PAD_LEFT);
            if (!isset($meses[$chave])) {
                $meses[$chave] = ['chave' => $chave, 'initial' => 0.0, 'return' => 0.0, 'final' => 0.0, 'label' => InvestmentPortfolio::monthLabel((int) $linha->reference_year, (int) $linha->reference_month)];
            }
            $meses[$chave]['initial'] += (float) $linha->initial_value;
            $meses[$chave]['return'] += (float) $linha->return_amount;
            $meses[$chave]['final'] += (float) $linha->final_value;

            $inv = (int) $linha->investment_id;
            if (!isset($porInvestimento[$inv])) {
                $porInvestimento[$inv] = ['initial' => 0.0, 'return' => 0.0, 'months' => 0];
            }
            $porInvestimento[$inv]['initial'] += (float) $linha->initial_value;
            $porInvestimento[$inv]['return'] += (float) $linha->return_amount;
            $porInvestimento[$inv]['months']++;
        }
        // Ajustes feitos direto na conta de investimento (sem aplicação detalhada)
        // também são rendimento: entram no mês a mês e no total do período.
        $ajustesConta = (new InvestmentValuation())->accountChangesByMonth(
            $this->userId(),
            (int) substr($de, 0, 4), (int) substr($de, 5, 2),
            (int) substr($ate, 0, 4), (int) substr($ate, 5, 2)
        );
        $totalContas = 0.0;
        $baseContas = 0.0;
        foreach ($ajustesConta as $chave => $dados) {
            if (!isset($meses[$chave])) {
                [$anoMes, $mesNum] = array_map('intval', explode('-', (string) $chave));
                $meses[$chave] = [
                    'chave' => (string) $chave, 'initial' => 0.0, 'return' => 0.0, 'final' => 0.0,
                    'label' => InvestmentPortfolio::monthLabel($anoMes, $mesNum),
                ];
            }
            $meses[$chave]['initial'] += $dados['base'];
            $meses[$chave]['return'] += $dados['change'];
            $meses[$chave]['final'] += $dados['base'] + $dados['change'];
            $totalContas += $dados['change'];
            $baseContas += $dados['base'];
        }
        foreach ($meses as $chave => $mes) {
            $meses[$chave]['percentage'] = $mes['initial'] > 0 ? round(($mes['return'] / $mes['initial']) * 100, 4) : 0.0;
        }
        ksort($meses);

        $totalPeriodo = 0.0;
        $basePeriodo = 0.0;
        foreach ($porInvestimento as $dados) {
            $totalPeriodo += $dados['return'];
            $basePeriodo += $dados['initial'];
        }
        $totalPeriodo += $totalContas;
        $basePeriodo += $baseContas;

        $grupos = $carteira['groups'];
        if ($contaId > 0) {
            $grupos = array_values(array_filter($grupos, static fn(array $g): bool => (int) $g['account']->id === $contaId));
        }

        $this->view('investments/report', [
            'title' => 'Relatório de investimentos',
            'de' => $de,
            'ate' => $ate,
            'contaId' => $contaId,
            'groups' => $grupos,
            'totals' => $carteira['totals'],
            'month' => $carteira['month'],
            'meses' => array_values($meses),
            'porInvestimento' => $porInvestimento,
            'periodo' => [
                'return' => round($totalPeriodo, 2),
                'base' => round($basePeriodo, 2),
                'percentage' => $basePeriodo > 0 ? round(($totalPeriodo / $basePeriodo) * 100, 4) : 0.0,
                'count' => count($lancamentos),
            ],
            'avaliacoes' => (new InvestmentValuation())->rows($this->userId(), ['from' => $de, 'to' => $ate, 'limit' => 200]),
            'contas' => (new Investment())->accountsForPortfolio($this->userId()),
        ]);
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
            'avaliacoes' => (new InvestmentValuation())->forInvestment($id, $this->userId()),
            'valorHoje' => $model->currentValue($id, $this->userId()),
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

    private function dataQuery(?string $valor, string $padrao): string
    {
        try {
            return (string) FinanceInput::date($valor ?: $padrao, 'Data', true);
        } catch (Throwable) {
            return $padrao;
        }
    }

    /** Mensagem de sucesso com o antes, o depois e o rendimento do mês. */
    private function resumoAtualizacao(array $r): string
    {
        $brl = static fn(float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
        $sinal = $r['change'] > 0 ? '+' : '−';
        return sprintf(
            '%s: %s → %s (%s%s, %s%% no mês de %s).',
            $r['name'],
            $brl($r['previous']),
            $brl($r['new']),
            $sinal,
            $brl(abs($r['change'])),
            number_format((float) $r['month_percentage'], 2, ',', '.'),
            $r['month_label']
        );
    }

    private function flash(string $type, string $message): void { \App\Core\Flash::set($type, $message); }
}
