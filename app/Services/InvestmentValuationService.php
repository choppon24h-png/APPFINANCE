<?php
namespace App\Services;

use App\Core\Database;
use App\Models\Account;
use App\Models\AccountMovement;
use App\Models\Currency;
use App\Models\Investment;
use App\Models\InvestmentValuation;
use App\Support\FinanceInput;
use InvalidArgumentException;

/**
 * "Atualizar valor agora": o usuário digita quanto a aplicação vale hoje e o
 * sistema registra a diferença como rendimento do mês.
 *
 * Exemplo: CDB com 1.000,00 e o extrato mostra 1.002,00 → +2,00 (0,20% no mês).
 *
 * - Investimento detalhado: a diferença entra em investment_returns do mês
 *   (mesmo lugar do "Registrar rendimento"), então patrimônio, ranking e
 *   histórico continuam coerentes. A conta não é movimentada.
 * - Conta de investimento sem aplicação detalhada: a diferença entra no saldo
 *   da conta como movimento do tipo "investment" (é o dinheiro rendendo ali).
 *
 * Em todos os casos fica uma linha em investment_valuations com o antes e o
 * depois, para o histórico e o relatório.
 */
final class InvestmentValuationService
{
    private \PDO $pdo;
    private Investment $investments;
    private InvestmentValuation $valuations;
    private Account $accounts;
    private AccountMovement $movements;

    public function __construct()
    {
        $this->pdo = Database::getInstance();
        $this->investments = new Investment();
        $this->valuations = new InvestmentValuation();
        $this->accounts = new Account();
        $this->movements = new AccountMovement();
    }

    /** @return array<string,mixed> resumo para a mensagem de sucesso */
    public function updateInvestment(int $userId, int $investmentId, array $input): array
    {
        $investment = $this->investments->findForUser($investmentId, $userId);
        if (!$investment) {
            throw new InvalidArgumentException('Investimento não encontrado.');
        }
        $moeda = Currency::normalize($investment->currency ?? 'BRL');
        if ($moeda !== Currency::BRL) {
            throw new InvalidArgumentException(
                'Este investimento é em ' . Currency::label($moeda)
                . ': o valor de hoje é recalculado pela cotação. Use "Registrar rendimento" para lançar o que veio de verdade.'
            );
        }
        $date = $this->date($input['valuation_date'] ?? null);
        $newValue = FinanceInput::amount($input['new_value'] ?? null, 'Valor atual');
        $notes = FinanceInput::text($input['notes'] ?? null, 'Observação', 255, false);

        $previous = $this->investments->currentValue($investmentId, $userId);
        $change = round($newValue - $previous, 2);
        if (abs($change) < 0.005) {
            throw new InvalidArgumentException('O valor informado é igual ao valor de hoje — nada a atualizar.');
        }

        $ano = (int) substr($date, 0, 4);
        $mes = (int) substr($date, 5, 2);
        $monthBefore = $this->investments->monthReturnOf($investmentId, $ano, $mes);
        $monthBase = round($previous - $monthBefore, 2);
        $monthReturn = round($monthBefore + $change, 2);
        $monthPct = $monthBase > 0 ? round(($monthReturn / $monthBase) * 100, 6) : 0.0;
        $changePct = $previous > 0 ? round(($change / $previous) * 100, 6) : 0.0;

        $this->pdo->beginTransaction();
        try {
            $this->investments->addReturn([
                'investment_id' => $investmentId,
                'reference_month' => $mes,
                'reference_year' => $ano,
                'initial_value' => $monthBase,
                'return_amount' => $monthReturn,
                'return_percentage' => $monthPct,
                'final_value' => round($monthBase + $monthReturn, 2),
            ]);
            $this->valuations->create([
                'user_id' => $userId,
                'account_id' => (int) $investment->account_id,
                'investment_id' => $investmentId,
                'valuation_date' => $date,
                'previous_value' => $previous,
                'new_value' => $newValue,
                'change_amount' => $change,
                'change_percentage' => $changePct,
                'month_return_amount' => $monthReturn,
                'month_return_percentage' => $monthPct,
                'reference_month' => $mes,
                'reference_year' => $ano,
                'source' => 'manual',
                'notes' => $notes,
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }

        return [
            'investment_id' => $investmentId,
            'name' => (string) $investment->name,
            'account_id' => (int) $investment->account_id,
            'date' => $date,
            'previous' => $previous,
            'new' => $newValue,
            'change' => $change,
            'change_percentage' => $changePct,
            'month_return' => $monthReturn,
            'month_percentage' => $monthPct,
            'month_label' => InvestmentPortfolio::monthLabel($ano, $mes),
        ];
    }

    /** Atualização feita direto na conta de investimento (sem aplicação detalhada). */
    public function updateAccount(int $userId, int $accountId, array $input): array
    {
        $account = $this->accounts->findForUser($accountId, $userId);
        if (!$account) {
            throw new InvalidArgumentException('Conta não encontrada.');
        }
        if (($account->account_type ?? '') !== 'investment') {
            throw new InvalidArgumentException('Só contas do tipo investimento podem ser atualizadas aqui.');
        }
        if ($this->investments->countForAccount($accountId, $userId) > 0) {
            throw new InvalidArgumentException('Esta conta já tem aplicações detalhadas: atualize o valor em cada aplicação.');
        }
        $moeda = Currency::normalize($account->currency ?? 'BRL');
        if ($moeda !== Currency::BRL) {
            throw new InvalidArgumentException('Conta em ' . Currency::label($moeda) . ': o valor acompanha a cotação automaticamente.');
        }
        $date = $this->date($input['valuation_date'] ?? null);
        $newValue = FinanceInput::amount($input['new_value'] ?? null, 'Valor atual');
        $notes = FinanceInput::text($input['notes'] ?? null, 'Observação', 255, false);

        $previous = round((float) $account->current_balance, 2);
        $change = round($newValue - $previous, 2);
        if (abs($change) < 0.005) {
            throw new InvalidArgumentException('O valor informado é igual ao saldo de hoje — nada a atualizar.');
        }
        if ($newValue < 0) {
            throw new InvalidArgumentException('O valor não pode ser negativo.');
        }

        $ano = (int) substr($date, 0, 4);
        $mes = (int) substr($date, 5, 2);
        $monthBefore = $this->valuations->monthChangeForAccount($accountId, $userId, $ano, $mes);
        $monthBase = round($previous - $monthBefore, 2);
        $monthReturn = round($monthBefore + $change, 2);
        $monthPct = $monthBase > 0 ? round(($monthReturn / $monthBase) * 100, 6) : 0.0;
        $changePct = $previous > 0 ? round(($change / $previous) * 100, 6) : 0.0;

        $this->pdo->beginTransaction();
        try {
            $this->movements->record($accountId, null, null, 'investment', $change, $date);
            $this->valuations->create([
                'user_id' => $userId,
                'account_id' => $accountId,
                'investment_id' => null,
                'valuation_date' => $date,
                'previous_value' => $previous,
                'new_value' => $newValue,
                'change_amount' => $change,
                'change_percentage' => $changePct,
                'month_return_amount' => $monthReturn,
                'month_return_percentage' => $monthPct,
                'reference_month' => $mes,
                'reference_year' => $ano,
                'source' => 'manual',
                'notes' => $notes,
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }

        return [
            'investment_id' => null,
            'name' => (string) $account->name,
            'account_id' => $accountId,
            'date' => $date,
            'previous' => $previous,
            'new' => $newValue,
            'change' => $change,
            'change_percentage' => $changePct,
            'month_return' => $monthReturn,
            'month_percentage' => $monthPct,
            'month_label' => InvestmentPortfolio::monthLabel($ano, $mes),
        ];
    }

    private function date(mixed $value): string
    {
        $date = FinanceInput::date($value ?: date('Y-m-d'), 'Data da atualização', true);
        if ($date > date('Y-m-d')) {
            throw new InvalidArgumentException('A data da atualização não pode estar no futuro.');
        }
        return (string) $date;
    }
}
