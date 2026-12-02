<?php
namespace App\Models;

use App\Core\Model;

/**
 * Histórico de "atualizei o valor agora" dos investimentos (migration 0020).
 *
 * Cada linha guarda o retrato da posição: valor anterior, valor novo, a
 * variação em reais e em percentual e o rendimento acumulado do mês. Quando
 * a avaliação é feita direto na conta de investimento (sem aplicação
 * detalhada), investment_id fica NULL e a conta é a dona da posição.
 */
class InvestmentValuation extends Model
{
    protected string $table = 'investment_valuations';

    /**
     * @param array{investment_id?:?int,account_id?:?int,from?:?string,to?:?string,limit?:int} $filtros
     */
    public function rows(int $userId, array $filtros = []): array
    {
        $sql = "SELECT v.*, a.name AS account_name, i.name AS investment_name, i.institution
                FROM investment_valuations v
                JOIN accounts a ON a.id = v.account_id
                LEFT JOIN investments i ON i.id = v.investment_id
                WHERE v.user_id = :user_id";
        $params = ['user_id' => $userId];
        if (!empty($filtros['investment_id'])) {
            $sql .= ' AND v.investment_id = :investment_id';
            $params['investment_id'] = (int) $filtros['investment_id'];
        }
        if (!empty($filtros['account_id'])) {
            $sql .= ' AND v.account_id = :account_id';
            $params['account_id'] = (int) $filtros['account_id'];
        }
        if (!empty($filtros['from'])) {
            $sql .= ' AND v.valuation_date >= :from';
            $params['from'] = (string) $filtros['from'];
        }
        if (!empty($filtros['to'])) {
            $sql .= ' AND v.valuation_date <= :to';
            $params['to'] = (string) $filtros['to'];
        }
        $sql .= ' ORDER BY v.valuation_date DESC, v.id DESC';
        if (!empty($filtros['limit'])) {
            $sql .= ' LIMIT ' . (int) $filtros['limit'];
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function forInvestment(int $investmentId, int $userId, int $limit = 24): array
    {
        return $this->rows($userId, ['investment_id' => $investmentId, 'limit' => $limit]);
    }

    /** Rendimento do mês já registrado para a conta (avaliações sem investimento). */
    public function monthChangeForAccount(int $accountId, int $userId, int $year, int $month): float
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(change_amount), 0) FROM investment_valuations
             WHERE account_id = :account_id AND user_id = :user_id AND investment_id IS NULL
               AND reference_year = :ano AND reference_month = :mes'
        );
        $stmt->execute(['account_id' => $accountId, 'user_id' => $userId, 'ano' => $year, 'mes' => $month]);
        return (float) $stmt->fetchColumn();
    }

    /** Variação do mês por conta (todas as avaliações, com e sem investimento). */
    public function monthChangeByAccount(int $userId, int $year, int $month): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT account_id, COALESCE(SUM(change_amount), 0) AS total
             FROM investment_valuations
             WHERE user_id = :user_id AND investment_id IS NULL
               AND reference_year = :ano AND reference_month = :mes
             GROUP BY account_id'
        );
        $stmt->execute(['user_id' => $userId, 'ano' => $year, 'mes' => $month]);
        $saida = [];
        foreach ($stmt->fetchAll() as $linha) {
            $saida[(int) $linha->account_id] = (float) $linha->total;
        }
        return $saida;
    }

    /** Última avaliação de cada investimento (investment_id => linha). */
    public function lastByInvestment(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT v.* FROM investment_valuations v
             JOIN (SELECT investment_id, MAX(id) AS ultimo FROM investment_valuations
                   WHERE user_id = :user_id AND investment_id IS NOT NULL GROUP BY investment_id) u
               ON u.ultimo = v.id'
        );
        $stmt->execute(['user_id' => $userId]);
        $saida = [];
        foreach ($stmt->fetchAll() as $linha) {
            $saida[(int) $linha->investment_id] = $linha;
        }
        return $saida;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO investment_valuations
             (user_id, account_id, investment_id, valuation_date, previous_value, new_value,
              change_amount, change_percentage, month_return_amount, month_return_percentage,
              reference_month, reference_year, source, notes)
             VALUES (:user_id, :account_id, :investment_id, :valuation_date, :previous_value, :new_value,
              :change_amount, :change_percentage, :month_return_amount, :month_return_percentage,
              :reference_month, :reference_year, :source, :notes)'
        );
        $stmt->execute([
            'user_id' => $data['user_id'],
            'account_id' => $data['account_id'],
            'investment_id' => $data['investment_id'] ?? null,
            'valuation_date' => $data['valuation_date'],
            'previous_value' => $data['previous_value'],
            'new_value' => $data['new_value'],
            'change_amount' => $data['change_amount'],
            'change_percentage' => $data['change_percentage'],
            'month_return_amount' => $data['month_return_amount'] ?? $data['change_amount'],
            'month_return_percentage' => $data['month_return_percentage'] ?? 0,
            'reference_month' => $data['reference_month'] ?? null,
            'reference_year' => $data['reference_year'] ?? null,
            'source' => $data['source'] ?? 'manual',
            'notes' => $data['notes'] ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Ajustes feitos direto na conta de investimento (sem aplicação detalhada),
     * somados por mês — é o que entra no relatório além dos rendimentos.
     *
     * @return array<string,array{change:float,base:float}>
     */
    public function accountChangesByMonth(int $userId, int $fromYear, int $fromMonth, int $toYear, int $toMonth): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT reference_year, reference_month,
                    COALESCE(SUM(change_amount), 0) AS change_total,
                    COALESCE(SUM(previous_value), 0) AS base_total
             FROM investment_valuations
             WHERE user_id = :user_id AND investment_id IS NULL
               AND reference_year IS NOT NULL AND reference_month IS NOT NULL
               AND ((reference_year * 100 + reference_month) BETWEEN :de AND :ate)
             GROUP BY reference_year, reference_month'
        );
        $stmt->execute([
            'user_id' => $userId,
            'de' => $fromYear * 100 + $fromMonth,
            'ate' => $toYear * 100 + $toMonth,
        ]);
        $saida = [];
        foreach ($stmt->fetchAll() as $linha) {
            $chave = (int) $linha->reference_year . '-' . str_pad((string) (int) $linha->reference_month, 2, '0', STR_PAD_LEFT);
            $saida[$chave] = [
                'change' => (float) $linha->change_total,
                'base' => (float) $linha->base_total,
            ];
        }
        return $saida;
    }
}
