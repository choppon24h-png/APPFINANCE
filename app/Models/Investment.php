<?php
namespace App\Models;

use App\Core\Model;
use PDO;

class Investment extends Model
{
    protected string $table = 'investments';

    public function forUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT i.*, a.name AS account_name, t.name AS type_name, t.benchmark AS type_benchmark,
                COALESCE((SELECT SUM(CASE WHEN m.type IN ('income','adjustment') THEN m.amount WHEN m.type = 'redemption' THEN -m.amount ELSE 0 END)
                    FROM investment_movements m WHERE m.investment_id = i.id), 0) AS movement_result,
                COALESCE((SELECT SUM(r.return_amount) FROM investment_returns r WHERE r.investment_id = i.id), 0) AS accumulated_return,
                COALESCE((SELECT SUM(r.return_percentage) FROM investment_returns r WHERE r.investment_id = i.id), 0) AS accumulated_rate
             FROM investments i
             JOIN accounts a ON a.id = i.account_id AND a.user_id = i.user_id
             LEFT JOIN investment_types t ON t.id = i.investment_type_id
             WHERE i.user_id = :user_id ORDER BY i.status = 'active' DESC, accumulated_return DESC, i.name ASC"
        );
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public function findForUser(int $id, int $userId): ?object
    {
        $stmt = $this->pdo->prepare(
            'SELECT i.*, a.name AS account_name, t.name AS type_name, t.benchmark AS type_benchmark
             FROM investments i
             JOIN accounts a ON a.id = i.account_id AND a.user_id = i.user_id
             LEFT JOIN investment_types t ON t.id = i.investment_type_id
             WHERE i.id = :id AND i.user_id = :user_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        $investment = $stmt->fetch();
        return $investment ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO investments (user_id, account_id, institution, investment_type, investment_type_id,
             name, amount_invested, currency, original_amount, quote_rate, asset_symbol, quantity,
             application_date, interest_rate, rate_type, benchmark, benchmark_rate,
             rate_period, liquidity, maturity_date, status, notes)
             VALUES (:user_id, :account_id, :institution, :investment_type, :investment_type_id,
             :name, :amount_invested, :currency, :original_amount, :quote_rate, :asset_symbol, :quantity,
             :application_date, :interest_rate, :rate_type,
             :benchmark, :benchmark_rate, :rate_period, :liquidity, :maturity_date, :status, :notes)'
        );
        // Mantem a ordem explicita para nao depender da ordem do array.
        $stmt->execute([
            'user_id' => $data['user_id'], 'account_id' => $data['account_id'],
            'institution' => $data['institution'], 'investment_type' => $data['investment_type'],
            'investment_type_id' => $data['investment_type_id'] ?? null, 'name' => $data['name'],
            'amount_invested' => $data['amount_invested'],
            'currency' => $data['currency'] ?? 'BRL',
            'original_amount' => $data['original_amount'] ?? null,
            'quote_rate' => $data['quote_rate'] ?? null,
            'asset_symbol' => $data['asset_symbol'] ?? null,
            'quantity' => $data['quantity'] ?? null,
            'application_date' => $data['application_date'],
            'interest_rate' => $data['interest_rate'] ?? null, 'rate_type' => $data['rate_type'] ?? null,
            'benchmark' => $data['benchmark'] ?? null, 'benchmark_rate' => $data['benchmark_rate'] ?? null,
            'rate_period' => $data['rate_period'] ?? 'annual', 'liquidity' => $data['liquidity'] ?? null,
            'maturity_date' => $data['maturity_date'] ?? null, 'status' => $data['status'] ?? 'active',
            'notes' => $data['notes'] ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, int $userId, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE investments SET account_id = :account_id, institution = :institution,
             investment_type = :investment_type, investment_type_id = :investment_type_id,
             name = :name, interest_rate = :interest_rate,
             currency = :currency, asset_symbol = :asset_symbol, quantity = :quantity,
             rate_type = :rate_type, benchmark = :benchmark, benchmark_rate = :benchmark_rate,
             rate_period = :rate_period, liquidity = :liquidity,
             maturity_date = :maturity_date, status = :status, notes = :notes
             WHERE id = :id AND user_id = :user_id'
        );
        $data['id'] = $id; $data['user_id'] = $userId;
        return $stmt->execute([
            'id' => $id, 'user_id' => $userId, 'account_id' => $data['account_id'],
            'institution' => $data['institution'], 'investment_type' => $data['investment_type'],
            'investment_type_id' => $data['investment_type_id'] ?? null, 'name' => $data['name'],
            'currency' => $data['currency'] ?? 'BRL',
            'asset_symbol' => $data['asset_symbol'] ?? null,
            'quantity' => $data['quantity'] ?? null,
            'interest_rate' => $data['interest_rate'] ?? null, 'rate_type' => $data['rate_type'] ?? null,
            'benchmark' => $data['benchmark'] ?? null, 'benchmark_rate' => $data['benchmark_rate'] ?? null,
            'rate_period' => $data['rate_period'] ?? 'annual', 'liquidity' => $data['liquidity'] ?? null,
            'maturity_date' => $data['maturity_date'] ?? null, 'status' => $data['status'] ?? 'active',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /**
     * Valor de hoje em reais, considerando a moeda do investimento.
     *
     * Aplicação em dólar: guarda o valor original e a cotação da aplicação;
     * o valor de hoje usa a cotação atual. Em real, o valor é o próprio saldo.
     */
    public static function valueToday(object $investment, ?float $rate = null): float
    {
        $moeda = \App\Models\Currency::normalize($investment->currency ?? 'BRL');
        $original = $investment->original_amount ?? null;
        if ($moeda === \App\Models\Currency::BRL || $original === null) {
            return (float) $investment->amount_invested;
        }
        $taxa = $rate ?? (new \App\Services\QuoteService())->rate($moeda, $investment->asset_symbol ?? null);
        return $taxa > 0 ? round((float) $original * $taxa, 2) : (float) $investment->amount_invested;
    }

    public function addMovement(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO investment_movements (investment_id, type, amount, movement_date, rate, notes)
             VALUES (:investment_id, :type, :amount, :movement_date, :rate, :notes)'
        );
        $stmt->execute($data);
        return (int) $this->pdo->lastInsertId();
    }

    public function addReturn(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO investment_returns
             (investment_id, reference_month, reference_year, initial_value, return_amount, return_percentage, final_value)
             VALUES (:investment_id, :reference_month, :reference_year, :initial_value, :return_amount, :return_percentage, :final_value)
             ON DUPLICATE KEY UPDATE initial_value = VALUES(initial_value), return_amount = VALUES(return_amount),
                return_percentage = VALUES(return_percentage), final_value = VALUES(final_value), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute($data);
        return (int) $this->pdo->lastInsertId();
    }

    public function returnsForUser(int $investmentId, int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.* FROM investment_returns r JOIN investments i ON i.id = r.investment_id
             WHERE r.investment_id = :investment_id AND i.user_id = :user_id
             ORDER BY reference_year DESC, reference_month DESC'
        );
        $stmt->execute(['investment_id' => $investmentId, 'user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public function totals(int $userId): object
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                COALESCE((SELECT SUM(i.amount_invested) FROM investments i WHERE i.user_id = :user_id_invested AND i.status <> 'inactive'), 0) AS invested,
                COALESCE((SELECT SUM(r.return_amount) FROM investment_returns r JOIN investments i ON i.id = r.investment_id
                    WHERE i.user_id = :user_id_month AND i.status <> 'inactive'
                      AND r.reference_year = YEAR(CURDATE()) AND r.reference_month = MONTH(CURDATE())), 0) AS monthly_return,
                COALESCE((SELECT SUM(r.return_amount) FROM investment_returns r JOIN investments i ON i.id = r.investment_id
                    WHERE i.user_id = :user_id_total AND i.status <> 'inactive'), 0) AS total_return,
                COALESCE((SELECT SUM(i.amount_invested) FROM investments i WHERE i.user_id = :user_id_current AND i.status <> 'inactive'), 0)
                + COALESCE((SELECT SUM(r.return_amount) FROM investment_returns r JOIN investments i ON i.id = r.investment_id
                    WHERE i.user_id = :user_id_current_return AND i.status <> 'inactive'), 0) AS current_value"
        );
        $stmt->execute([
            'user_id_invested' => $userId, 'user_id_month' => $userId, 'user_id_total' => $userId,
            'user_id_current' => $userId, 'user_id_current_return' => $userId,
        ]);
        return $stmt->fetch();
    }

    public function ranked(int $userId, string $orderBy = 'absolute'): array
    {
        $order = $orderBy === 'percentage' ? 'return_percentage DESC' : 'return_amount DESC';
        $stmt = $this->pdo->prepare(
            "SELECT i.id, i.name, i.institution, i.amount_invested,
                COALESCE(SUM(r.return_amount), 0) AS return_amount,
                CASE WHEN i.amount_invested > 0 THEN (COALESCE(SUM(r.return_amount), 0) / i.amount_invested) * 100 ELSE 0 END AS return_percentage,
                COALESCE(SUM(r.return_amount), 0) + i.amount_invested AS current_value
             FROM investments i LEFT JOIN investment_returns r ON r.investment_id = i.id
             WHERE i.user_id = :user_id AND i.status = 'active'
             GROUP BY i.id, i.name, i.institution, i.amount_invested
             ORDER BY {$order}, i.name ASC LIMIT 5"
        );
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }
    /**
     * Contas que aparecem no módulo: as do tipo investimento e as que já
     * receberam alguma aplicação detalhada.
     */
    public function accountsForPortfolio(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM accounts
             WHERE user_id = :user_id
               AND (account_type = 'investment'
                    OR id IN (SELECT account_id FROM investments WHERE user_id = :user_id_inv))
             ORDER BY name ASC"
        );
        $stmt->execute(['user_id' => $userId, 'user_id_inv' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Rendimento registrado no mês, por investimento.
     *
     * @return array<int,float> investment_id => valor
     */
    public function monthReturns(int $userId, int $year, int $month): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.investment_id, SUM(r.return_amount) AS total
             FROM investment_returns r
             JOIN investments i ON i.id = r.investment_id
             WHERE i.user_id = :user_id AND r.reference_year = :ano AND r.reference_month = :mes
             GROUP BY r.investment_id'
        );
        $stmt->execute(['user_id' => $userId, 'ano' => $year, 'mes' => $month]);
        $saida = [];
        foreach ($stmt->fetchAll() as $linha) {
            $saida[(int) $linha->investment_id] = (float) $linha->total;
        }
        return $saida;
    }

    /** Valor de hoje de um investimento (principal + movimentos + rendimentos). */
    public function currentValue(int $investmentId, int $userId): float
    {
        $stmt = $this->pdo->prepare(
            "SELECT i.amount_invested
                + COALESCE((SELECT SUM(CASE WHEN m.type IN ('income','adjustment') THEN m.amount
                                            WHEN m.type = 'redemption' THEN -m.amount ELSE 0 END)
                            FROM investment_movements m WHERE m.investment_id = i.id), 0)
                + COALESCE((SELECT SUM(r.return_amount) FROM investment_returns r WHERE r.investment_id = i.id), 0)
             FROM investments i WHERE i.id = :id AND i.user_id = :user_id"
        );
        $stmt->execute(['id' => $investmentId, 'user_id' => $userId]);
        return round((float) $stmt->fetchColumn(), 2);
    }

    /**
     * Rendimentos lançados entre dois meses (inclusive), com o nome da
     * aplicação e da conta, para o relatório.
     *
     * @return array<int,object>
     */
    public function returnsBetween(int $userId, int $fromYear, int $fromMonth, int $toYear, int $toMonth): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*, i.name AS investment_name, i.institution, i.account_id, a.name AS account_name
             FROM investment_returns r
             JOIN investments i ON i.id = r.investment_id
             JOIN accounts a ON a.id = i.account_id
             WHERE i.user_id = :user_id
               AND ((r.reference_year * 100 + r.reference_month) BETWEEN :de AND :ate)
             ORDER BY r.reference_year ASC, r.reference_month ASC, i.name ASC'
        );
        $stmt->execute([
            'user_id' => $userId,
            'de' => $fromYear * 100 + $fromMonth,
            'ate' => $toYear * 100 + $toMonth,
        ]);
        return $stmt->fetchAll();
    }

    /** Rendimento já lançado no mês (investment_returns) para um investimento. */
    public function monthReturnOf(int $investmentId, int $year, int $month): float
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(return_amount), 0) FROM investment_returns
             WHERE investment_id = :id AND reference_year = :ano AND reference_month = :mes'
        );
        $stmt->execute(['id' => $investmentId, 'ano' => $year, 'mes' => $month]);
        return (float) $stmt->fetchColumn();
    }

    /** Existe alguma aplicação detalhada nesta conta? */
    public function countForAccount(int $accountId, int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM investments WHERE account_id = :account_id AND user_id = :user_id');
        $stmt->execute(['account_id' => $accountId, 'user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }
}
