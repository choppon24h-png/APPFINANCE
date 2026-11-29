<?php
namespace App\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Diagnostics;
use App\Models\Account;
use App\Models\Category;
use App\Models\Patrimony;
use App\Services\FinanceService;
use App\Support\FinanceInput;
use App\Support\TextCase;
use DateTimeImmutable;
use Throwable;

/**
 * Patrimônio: cadastro dos bens, vínculo com os lançamentos e o relatório
 * que mostra quanto está investido em cada bem e quanto ele deve render.
 */
class PatrimonyController extends Controller
{
    private function userId(): int
    {
        return (int) Auth::user()->id;
    }

    /** Mensagem de retorno para a próxima tela (mesmo padrão dos outros controllers). */
    private function flash(string $type, string $message): void
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    public function index(): void
    {
        $model = new Patrimony();
        $bens = $model->forUser($this->userId());
        $this->view('patrimony/index', [
            'title' => 'Patrimônio',
            'assets' => $bens,
            'totals' => $model->totals($this->userId()),
            'grupos' => $model->porGrupo($this->userId()),
            'tipos' => Patrimony::TIPOS,
        ]);
    }

    public function create(): void
    {
        $this->view('patrimony/form', $this->formData(null));
    }

    public function store(): void
    {
        $codigo = Diagnostics::inicio('patrimonio.cadastro', [
            'user_id' => $this->userId(), 'payload' => Diagnostics::payload($_POST),
        ]);
        try {
            $dados = $this->dados($_POST);
            $model = new Patrimony();
            $id = $model->create($this->userId(), $dados);
            $bem = $model->findForUser($id, $this->userId());
            $parcelas = $bem ? $this->gerarParcelas($this->userId(), $bem) : 0;
            AuditLogger::log('create', 'patrimony_asset', $id, ['parcelas' => $parcelas]);
            Diagnostics::sucesso('patrimonio.cadastro', $codigo, [
                'user_id' => $this->userId(), 'patrimony_id' => $id, 'parcelas' => $parcelas,
            ]);
            $this->flash('success', 'Patrimônio cadastrado.' . ($parcelas > 0
                ? " {$parcelas} parcela(s) criada(s) em Lançamentos."
                : ''));
            $this->redirect('/patrimonio/' . $id);
        } catch (Throwable $e) {
            Diagnostics::falha('patrimonio.cadastro', $codigo, $e, [
                'user_id' => $this->userId(), 'payload' => Diagnostics::payload($_POST),
            ]);
            $this->flash('error', Diagnostics::mensagem($e, $codigo, 'Não foi possível cadastrar o patrimônio.'));
            $this->redirect('/patrimonio/novo');
        }
    }

    public function edit(string $id): void
    {
        $bem = (new Patrimony())->findForUser(FinanceInput::intId($id, 'Patrimônio', true), $this->userId());
        if (!$bem) {
            $this->flash('error', 'Patrimônio não encontrado.');
            $this->redirect('/patrimonio');
        }
        $this->view('patrimony/form', $this->formData($bem));
    }

    public function update(string $id): void
    {
        try {
            $id = FinanceInput::intId($id, 'Patrimônio', true);
            $model = new Patrimony();
            $bem = $model->findForUser($id, $this->userId());
            if (!$bem) {
                throw new \RuntimeException('Patrimônio não encontrado.');
            }
            $dados = $this->dados($_POST);
            $model->update($id, $this->userId(), $dados);
            $atualizado = $model->findForUser($id, $this->userId());
            // Só gera parcelas se ainda não existir nenhuma: parcelas já criadas
            // são editadas em Lançamentos (para não duplicar boleto).
            $parcelas = 0;
            if ($atualizado && (int) $atualizado->parcelas_total === 0) {
                $parcelas = $this->gerarParcelas($this->userId(), $atualizado);
            }
            AuditLogger::log('update', 'patrimony_asset', $id, ['parcelas' => $parcelas]);
            $this->flash('success', 'Patrimônio atualizado.' . ($parcelas > 0
                ? " {$parcelas} parcela(s) criada(s) em Lançamentos."
                : ''));
        } catch (Throwable $e) {
            $this->flash('error', $e instanceof \InvalidArgumentException
                ? $e->getMessage()
                : 'Não foi possível atualizar o patrimônio.');
        }
        $this->redirect('/patrimonio');
    }

    public function destroy(string $id): void
    {
        try {
            $id = FinanceInput::intId($id, 'Patrimônio', true);
            if ((new Patrimony())->delete($id, $this->userId())) {
                AuditLogger::log('delete', 'patrimony_asset', $id);
                $this->flash('success', 'Patrimônio excluído. Os lançamentos continuam em Lançamentos, sem o vínculo.');
            } else {
                $this->flash('error', 'Patrimônio não encontrado.');
            }
        } catch (Throwable $e) {
            $this->flash('error', 'Não foi possível excluir o patrimônio.');
        }
        $this->redirect('/patrimonio');
    }

    public function show(string $id): void
    {
        $id = FinanceInput::intId($id, 'Patrimônio', true);
        $model = new Patrimony();
        $bem = $model->findForUser($id, $this->userId());
        if (!$bem) {
            $this->flash('error', 'Patrimônio não encontrado.');
            $this->redirect('/patrimonio');
        }
        $this->view('patrimony/show', [
            'title' => $bem->name,
            'asset' => $bem,
            'vinculos' => $model->vinculos($id, $this->userId()),
            'projecao' => $this->projecaoMensal($bem),
        ]);
    }

    public function report(): void
    {
        $model = new Patrimony();
        $bens = $model->forUser($this->userId());
        $this->view('patrimony/report', [
            'title' => 'Relatório de patrimônio',
            'assets' => $bens,
            'totals' => $model->totals($this->userId()),
            'grupos' => $model->porGrupo($this->userId()),
            'hoje' => date('d/m/Y'),
        ]);
    }

    /** Dados comuns do formulário (novo e edição). */
    private function formData(?object $bem): array
    {
        return [
            'title' => $bem ? 'Editar patrimônio' : 'Novo patrimônio',
            'asset' => $bem,
            'tipos' => Patrimony::TIPOS,
            'grupos' => Patrimony::GRUPOS,
            'periodos' => Patrimony::PERIODOS,
            'situacoes' => Patrimony::SITUACOES,
            'accounts' => (new Account())->forUser($this->userId()),
            'categories' => (new Category())->forUser($this->userId()),
        ];
    }

    /**
     * Lê e valida o formulário.
     *
     * Imóvel aceita endereço, matrícula e escritura; veículo e outros bens
     * ignoram esses campos (ficam nulos).
     */
    private function dados(array $input): array
    {
        $nome = TextCase::doUsuario(FinanceInput::text($input['name'] ?? null, 'Nome do bem', 120, true), $this->userId());
        $tipo = (string) ($input['asset_type'] ?? '');
        if (!isset(Patrimony::TIPOS[$tipo])) {
            $tipo = 'Outro bem';
        }
        $grupo = Patrimony::grupoDoTipo($tipo);

        $valor = FinanceInput::amount($input['purchase_value'] ?? null, 'Valor do bem');
        if ($valor <= 0) {
            throw new \InvalidArgumentException('Informe o valor do bem.');
        }
        $compra = FinanceInput::date($input['purchase_date'] ?? null, 'Data da compra', false) ?: date('Y-m-d');

        $modo = FinanceInput::enum($input['payment_mode'] ?? 'cash', 'Forma de pagamento', ['cash', 'installments'], 'cash');
        $parcelas = 1;
        $primeiroVencimento = null;
        $conta = FinanceInput::intId($input['account_id'] ?? null, 'Conta');
        if ($modo === 'installments') {
            $parcelas = max(2, min(360, (int) ($input['installments'] ?? 2)));
            if ($conta === null) {
                throw new \InvalidArgumentException('Escolha a conta que vai pagar as parcelas.');
            }
            $primeiroVencimento = FinanceInput::date($input['first_due_date'] ?? null, 'Primeiro vencimento', false)
                ?: (new DateTimeImmutable($compra))->modify('+1 month')->format('Y-m-d');
        }

        $retornoModo = FinanceInput::enum($input['expected_return_mode'] ?? 'percent', 'Rendimento esperado', ['percent', 'value'], 'percent');
        $retornoPeriodo = FinanceInput::enum($input['expected_return_period'] ?? 'yearly', 'Período do rendimento', ['weekly', 'monthly', 'yearly'], 'yearly');
        $retornoValor = FinanceInput::nonNegativeAmount($input['expected_return_value'] ?? 0, 'Rendimento esperado');
        // Percentual não usa a máscara de centavos: 10 é 10%, não 0,10.
        // Um valor acima de 1000% só acontece quando alguém digita o número
        // já formatado como dinheiro (1.000.000,00) — avisa em vez de gravar.
        if ($retornoModo === 'percent' && $retornoValor > 1000) {
            throw new \InvalidArgumentException('Rendimento em percentual muito alto. Digite 10 para 10% (sem máscara de centavos) ou mude para "Valor em reais".');
        }

        $alertaModo = FinanceInput::enum($input['alert_mode'] ?? 'percent', 'Alerta de teto', ['percent', 'value'], 'percent');
        $alertaValor = FinanceInput::nonNegativeAmount($input['alert_value'] ?? 0, 'Teto de investimento');
        if ($alertaModo === 'percent' && $alertaValor > 1000) {
            throw new \InvalidArgumentException('Teto em percentual muito alto. Digite 10 para 10%.');
        }

        return [
            'name' => $nome,
            'kind' => $grupo,
            'asset_type' => $tipo,
            'purchase_value' => $valor,
            'purchase_date' => $compra,
            'payment_mode' => $modo,
            'installments' => $parcelas,
            'first_due_date' => $primeiroVencimento,
            'account_id' => $conta,
            'category_id' => FinanceInput::intId($input['category_id'] ?? null, 'Categoria'),
            'address' => $grupo === 'imovel' ? TextCase::doUsuario(FinanceInput::text($input['address'] ?? null, 'Endereço', 255, false), $this->userId()) : null,
            'registration_number' => $grupo === 'imovel' ? TextCase::doUsuario(FinanceInput::text($input['registration_number'] ?? null, 'Matrícula', 80, false), $this->userId()) : null,
            'deed' => $grupo === 'imovel' ? TextCase::doUsuario(FinanceInput::text($input['deed'] ?? null, 'Escritura', 80, false), $this->userId()) : null,
            'expected_return_mode' => $retornoModo,
            'expected_return_period' => $retornoPeriodo,
            'expected_return_value' => $retornoValor,
            'alert_mode' => $alertaModo,
            'alert_value' => $alertaValor,
            'status' => FinanceInput::enum($input['status'] ?? 'active', 'Situação', array_keys(Patrimony::SITUACOES), 'active'),
            'notes' => TextCase::doUsuario(FinanceInput::text($input['notes'] ?? null, 'Observação', 2000, false), $this->userId()),
        ];
    }

    /**
     * Cria as parcelas da compra a prazo em Lançamentos.
     *
     * Cada parcela nasce PENDENTE (nada é baixado sozinho) e vinculada ao bem
     * com papel 'aquisicao': aparece na lista para pagar, mas não entra de novo
     * no valor do patrimônio (o valor de compra já está lá).
     */
    private function gerarParcelas(int $userId, object $bem): int
    {
        if ($bem->payment_mode !== 'installments' || (int) $bem->installments < 2 || empty($bem->account_id)) {
            return 0;
        }
        $totalCentavos = (int) round((float) $bem->purchase_value * 100);
        $quantidade = (int) $bem->installments;
        if ($totalCentavos <= 0) {
            return 0;
        }
        $base = intdiv($totalCentavos, $quantidade);
        $sobra = $totalCentavos - ($base * $quantidade);
        $primeiro = $bem->first_due_date
            ?: (new DateTimeImmutable((string) $bem->purchase_date))->modify('+1 month')->format('Y-m-d');
        // Guarda o dia do primeiro vencimento para repetir todo mês. Quando o mês
        // não tem esse dia (31 em fevereiro, 29 em fevereiro de ano comum), a
        // parcela cai no último dia do mês — e não escorrega para o mês seguinte.
        $primeiroEm = new DateTimeImmutable($primeiro);
        $diaBase = (int) $primeiroEm->format('d');

        $servico = new FinanceService();
        $criadas = 0;
        for ($i = 1; $i <= $quantidade; $i++) {
            $centavos = $base + ($i <= $sobra ? 1 : 0);
            $mes = $primeiroEm->modify('first day of +' . ($i - 1) . ' month');
            $dia = min($diaBase, (int) $mes->format('t'));
            $vencimento = $mes->setDate((int) $mes->format('Y'), (int) $mes->format('n'), $dia)->format('Y-m-d');
            try {
                $servico->createTransaction($userId, [
                    'type' => 'expense',
                    'description' => mb_strtoupper($bem->name, 'UTF-8') . ' - PARCELA ' . $i . '/' . $quantidade,
                    'amount' => number_format($centavos / 100, 2, '.', ''),
                    'account_id' => (int) $bem->account_id,
                    'category_id' => $bem->category_id,
                    'transaction_date' => $vencimento,
                    'due_date' => $vencimento,
                    'status' => 'pending',
                    'notes' => 'PARCELA GERADA NO CADASTRO DO PATRIMONIO',
                    'patrimony_id' => (int) $bem->id,
                    'patrimony_role' => 'aquisicao',
                ]);
                $criadas++;
            } catch (Throwable $e) {
                Diagnostics::falha('patrimonio.parcela', null, $e, [
                    'patrimony_id' => $bem->id, 'parcela' => $i,
                ]);
            }
        }
        return $criadas;
    }

    /** Projeção mês a mês (12 meses) do valor do bem. */
    private function projecaoMensal(object $bem): array
    {
        $linhas = [];
        $valor = (float) $bem->investido;
        for ($mes = 1; $mes <= 12; $mes++) {
            $valor += (float) $bem->valorizacao_mensal;
            $linhas[] = (object) ['mes' => $mes, 'valor' => $valor];
        }
        return $linhas;
    }
}
