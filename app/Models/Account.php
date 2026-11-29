<?php
namespace App\Models;

use App\Core\Model;
use PDO;

class Account extends Model
{
    protected string $table = 'accounts';

    /** Tipos aceitos em accounts.account_type (migration 0009 incluiu o cartao). */
    public const TYPES = ['checking', 'savings', 'investment', 'cash', 'other', 'credit_card'];

    /** Rotulos usados nas telas e nos seletores. */
    public const TYPE_LABELS = [
        'checking'    => 'Conta corrente',
        'savings'     => 'Poupança',
        'investment'  => 'Investimento',
        'cash'        => 'Carteira / dinheiro',
        'other'       => 'Outros',
        'credit_card' => 'Cartão de crédito',
    ];

    /** Bandeiras de cartao aceitas (valor gravado => rotulo exibido). */
    public const CARD_BRANDS = [
        'visa'       => 'Visa',
        'mastercard' => 'Mastercard',
        'elo'        => 'Elo',
        'amex'       => 'American Express',
        'hipercard'  => 'Hipercard',
        'diners'     => 'Diners Club',
        'discover'   => 'Discover',
        'aura'       => 'Aura',
        'jcb'        => 'JCB',
        'banescard'  => 'Banescard',
        'cabal'      => 'Cabal',
        'credz'      => 'Credz',
        'outros'     => 'Outros',
    ];

    public static function cardBrandLabel(?string $brand): string
    {
        return self::CARD_BRANDS[(string) $brand] ?? '';
    }

    public static function typeLabel(?string $type): string
    {
        return self::TYPE_LABELS[(string) $type] ?? 'Conta';
    }

    /** Moeda da conta (BRL quando a coluna ainda não existe). */
    public static function currencyOf(object $account): string
    {
        return Currency::normalize($account->currency ?? 'BRL');
    }

    /** A conta é de investimento no exterior? */
    public static function isForeign(object $account): bool
    {
        return (int) ($account->is_foreign ?? 0) === 1;
    }

    /** A conta acompanha cotação em tempo real? */
    public static function tracksQuote(object $account): bool
    {
        return (int) ($account->live_quote ?? 0) === 1;
    }

    /** Rótulo curto da moeda + corretora, para os cartões da tela de contas. */
    public static function currencyBadge(object $account): string
    {
        $moeda = self::currencyOf($account);
        if ($moeda === Currency::BRL) {
            return '';
        }
        $simbolo = (string) ($account->asset_symbol ?? '');
        return Currency::isCrypto($moeda) && $simbolo !== ''
            ? $simbolo
            : Currency::label($moeda);
    }

    /** Cartoes de credito do usuario (para seletores e telas de fatura). */
    public function cardsForUser(int $userId, bool $activeOnly = false): array
    {
        $sql = "SELECT * FROM accounts WHERE user_id = :user_id AND account_type = 'credit_card'";
        if ($activeOnly) $sql .= " AND status = 'active'";
        $sql .= ' ORDER BY name ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Quanto do limite ja foi usado. O saldo da conta do cartao fica negativo
     * a cada despesa paga, entao o usado e o saldo invertido (nunca negativo).
     */
    public static function cardUsed(object $account): float
    {
        return max(0.0, -1 * (float) ($account->current_balance ?? 0));
    }

    /**
     * Limite disponivel: parte do disponivel informado (ou do limite, quando o
     * disponivel nao foi preenchido) e desconta a fatura em aberto — assim o
     * numero acompanha as compras lancadas no cartao.
     */
    public static function cardAvailable(object $account): ?float
    {
        $base = $account->credit_available ?? null;
        if ($base === null) {
            $base = $account->credit_limit ?? null;
        }
        if ($base === null) {
            return null;
        }
        return max(0.0, (float) $base - self::cardUsed($account));
    }

    /**
     * Procura uma modalidade irmã com o mesmo nome e tipo.
     *
     * Serve para impedir que o mesmo vínculo seja cadastrado duas vezes — era
     * assim que apareciam vários "C6 INVESTIMENTO" repetidos no filtro.
     */
    public function findSibling(int $userId, int $parentId, string $name, string $type, ?int $ignoreId = null): ?object
    {
        $sql = 'SELECT * FROM accounts
                WHERE user_id = :user_id AND parent_id = :parent_id
                  AND account_type = :tipo AND LOWER(TRIM(name)) = LOWER(TRIM(:nome))';
        $params = [
            'user_id'   => $userId,
            'parent_id' => $parentId,
            'tipo'      => $type,
            'nome'      => $name,
        ];
        if ($ignoreId !== null) {
            $sql .= ' AND id <> :id';
            $params['id'] = $ignoreId;
        }
        $stmt = $this->pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }

    /**
     * Contas do usuário já na ordem de exibição: cada conta principal seguida
     * das suas modalidades (investimento, cartão, poupança...), indentadas.
     *
     * A ordem antiga jogava todas as modalidades para o fim da lista, o que
     * fazia o filtro de Lançamentos mostrar vários "↳ C6 INVESTIMENTO"
     * soltos, longe da conta principal. Agora a árvore é montada em memória:
     * principal (ordem alfabética) → filhas (ordem alfabética) → netas.
     */
    public function forUser(int $userId, bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM accounts WHERE user_id = :user_id';
        if ($activeOnly) $sql .= " AND status = 'active'";
        $sql .= ' ORDER BY name ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['user_id' => $userId]);
        $contas = $stmt->fetchAll();

        $nomes = [];
        $porId = [];
        foreach ($contas as $conta) {
            $nomes[(int) $conta->id] = (string) $conta->name;
            $porId[(int) $conta->id] = $conta;
        }

        // Monta a árvore: pai válido vira filha; pai ausente (ou ciclo) vira raiz.
        $filhas = [];
        $raizes = [];
        foreach ($contas as $conta) {
            $pai = (int) ($conta->parent_id ?? 0);
            $ehFilha = $pai > 0 && $pai !== (int) $conta->id && isset($porId[$pai]);
            if ($ehFilha) {
                $filhas[$pai][] = $conta;
            } else {
                $raizes[] = $conta;
            }
        }
        $porNome = static fn(object $a, object $b): int => strcasecmp((string) $a->name, (string) $b->name);
        usort($raizes, $porNome);
        foreach ($filhas as $paiId => $lista) {
            usort($lista, $porNome);
            $filhas[$paiId] = $lista;
        }

        // Nomes repetidos entre irmãos recebem o número da conta para o usuário
        // conseguir diferenciar (e perceber cadastros duplicados).
        $repetidos = [];
        $contar = static function (array $lista) use (&$repetidos): void {
            $vistos = [];
            foreach ($lista as $item) {
                $chave = mb_strtolower(trim((string) $item->name));
                $vistos[$chave] = ($vistos[$chave] ?? 0) + 1;
            }
            foreach ($vistos as $chave => $total) {
                if ($total > 1) {
                    $repetidos[$chave] = true;
                }
            }
        };
        $contar($raizes);
        foreach ($filhas as $lista) {
            $contar($lista);
        }

        // Percorre em profundidade: principal, filhas e netas na sequência certa.
        $ordenadas = [];
        $visitadas = [];
        $visitar = function (object $conta, int $nivel) use (&$visitar, &$ordenadas, &$visitadas, $filhas, $repetidos): void {
            $id = (int) $conta->id;
            if (isset($visitadas[$id])) {
                return;
            }
            $visitadas[$id] = true;
            $conta->depth = $nivel;
            $rotulo = self::typeLabel($conta->account_type ?? null);
            $nome = (string) $conta->name;
            if ($nivel > 0) {
                $nome = str_repeat('↳ ', $nivel) . $nome . ' · ' . $rotulo;
            }
            $chave = mb_strtolower(trim((string) $conta->name));
            if (isset($repetidos[$chave])) {
                $nome .= ' (conta #' . $id . ')';
            }
            $conta->display_name = $nome;
            $ordenadas[] = $conta;
            foreach ($filhas[$id] ?? [] as $filha) {
                $visitar($filha, $nivel + 1);
            }
        };
        foreach ($raizes as $raiz) {
            $visitar($raiz, 0);
        }
        // Segurança: qualquer conta que tenha ficado de fora (ciclo de pais).
        foreach ($contas as $conta) {
            if (!isset($visitadas[(int) $conta->id])) {
                $visitar($conta, 0);
            }
        }
        $contas = $ordenadas;

        // Fatura em aberto por cartão: compras ainda não liquidadas (migration
        // 0010). Uma consulta só para todos os cartões; quando o banco ainda
        // não tem as tabelas de pagamento, cai no saldo do cartão.
        $abertas = [];
        foreach ($contas as $conta) {
            if (($conta->account_type ?? '') === 'credit_card') {
                $abertas = (new CardInvoice())->openByCard($userId);
                break;
            }
        }
        foreach ($contas as $conta) {
            $pai = (int) ($conta->parent_id ?? 0);
            $conta->parent_name  = $pai > 0 ? ($nomes[$pai] ?? null) : null;
            $conta->is_card     = ($conta->account_type ?? '') === 'credit_card';
            $conta->type_label  = self::typeLabel($conta->account_type ?? null);
            $conta->card_used   = $conta->is_card
                ? (float) ($abertas[(int) $conta->id] ?? self::cardUsed($conta))
                : null;
            $conta->card_available = $conta->is_card ? self::cardAvailable($conta) : null;
        }

        return $contas;
    }

    /**
     * Contas organizadas em grupos: conta principal, modalidades vinculadas
     * e total consolidado. Conta cujo pai nao existe (ou e de outro usuario)
     * e tratada como principal.
     *
     * @return array<int,array{account:object,children:array<int,object>,total:float}>
     */
    public function groupedForUser(int $userId): array
    {
        $contas = $this->forUser($userId);
        $porId = [];
        foreach ($contas as $conta) {
            $porId[(int) $conta->id] = $conta;
        }

        $grupos = [];
        foreach ($contas as $conta) {
            $pai = (int) ($conta->parent_id ?? 0);
            if ($pai > 0 && isset($porId[$pai]) && (int) $porId[$pai]->parent_id === 0) {
                continue; // entra no grupo do pai
            }
            $grupos[(int) $conta->id] = [
                'account'  => $conta,
                'children' => [],
                // Cartao nao entra no total consolidado: o saldo dele e a fatura
                // (divida), nao dinheiro disponivel.
                'total'    => ($conta->account_type ?? '') === 'credit_card' ? 0.0 : (float) $conta->current_balance,
            ];
        }

        foreach ($contas as $conta) {
            $pai = (int) ($conta->parent_id ?? 0);
            if ($pai > 0 && isset($grupos[$pai])) {
                $grupos[$pai]['children'][] = $conta;
                if (($conta->account_type ?? '') !== 'credit_card') {
                    $grupos[$pai]['total'] += (float) $conta->current_balance;
                }
            }
        }

        foreach ($grupos as &$grupo) {
            usort($grupo['children'], static fn(object $a, object $b): int => strcasecmp((string) $a->name, (string) $b->name));
        }
        unset($grupo);

        return array_values($grupos);
    }

    public function findForUser(int $id, int $userId): ?object
    {
        $stmt = $this->pdo->prepare('SELECT * FROM accounts WHERE id = :id AND user_id = :user_id LIMIT 1');
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        $account = $stmt->fetch();
        return $account ?: null;
    }

    /** Contas que podem receber modalidades (principais, sem pai). */
    public function primaryForUser(int $userId, bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM accounts WHERE user_id = :user_id AND parent_id IS NULL';
        if ($activeOnly) $sql .= " AND status = 'active'";
        $sql .= ' ORDER BY name ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /** Modalidades vinculadas a uma conta principal. */
    public function childrenOf(int $parentId, int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM accounts WHERE parent_id = :parent AND user_id = :user_id ORDER BY name ASC');
        $stmt->execute(['parent' => $parentId, 'user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /** Quantas modalidades estao vinculadas (0 = pode excluir sem ressalva). */
    public function countChildren(int $id, int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM accounts WHERE parent_id = :id AND user_id = :user_id');
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public function create(int $userId, array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO accounts
                (user_id, parent_id, name, bank_name, bank_code, account_type, currency, broker,
                 is_foreign, live_quote, asset_symbol, quote_rate, quote_updated_at, balance_original,
                 agency, account_number,
                 credit_limit, credit_available, card_last4, card_brand, invoice_due_day,
                 investment_type_id, investment_rate, investment_rate_period,
                 initial_balance, current_balance, initial_date, status, notes)
             VALUES (:user_id, :parent_id, :name, :bank_name, :bank_code, :account_type, :currency, :broker,
                     :is_foreign, :live_quote, :asset_symbol, :quote_rate, :quote_updated_at, :balance_original,
                     :agency, :account_number,
                     :credit_limit, :credit_available, :card_last4, :card_brand, :invoice_due_day,
                     :investment_type_id, :investment_rate, :investment_rate_period,
                     :initial_balance, :current_balance, :initial_date, :status, :notes)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'parent_id' => $data['parent_id'] ?? null,
            'name' => $data['name'],
            'bank_name' => $data['bank_name'],
            'bank_code' => $data['bank_code'] ?? null,
            'account_type' => $data['account_type'],
            'currency' => $data['currency'] ?? 'BRL',
            'broker' => $data['broker'] ?? null,
            'is_foreign' => (int) ($data['is_foreign'] ?? 0),
            'live_quote' => (int) ($data['live_quote'] ?? 0),
            'asset_symbol' => $data['asset_symbol'] ?? null,
            'quote_rate' => $data['quote_rate'] ?? null,
            'quote_updated_at' => $data['quote_updated_at'] ?? null,
            'balance_original' => $data['balance_original'] ?? null,
            'agency' => $data['agency'],
            'account_number' => $data['account_number'],
            'credit_limit' => $data['credit_limit'] ?? null,
            'credit_available' => $data['credit_available'] ?? null,
            'card_last4' => $data['card_last4'] ?? null,
            'card_brand' => $data['card_brand'] ?? null,
            'invoice_due_day' => $data['invoice_due_day'] ?? null,
            'investment_type_id' => $data['investment_type_id'] ?? null,
            'investment_rate' => $data['investment_rate'] ?? null,
            'investment_rate_period' => $data['investment_rate_period'] ?? 'annual',
            'initial_balance' => $data['initial_balance'],
            'current_balance' => $data['initial_balance'],
            'initial_date' => $data['initial_date'],
            'status' => $data['status'],
            'notes' => $data['notes'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, int $userId, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE accounts SET parent_id = :parent_id, name = :name, bank_name = :bank_name, bank_code = :bank_code, account_type = :account_type,
                agency = :agency, account_number = :account_number,
                credit_limit = :credit_limit, credit_available = :credit_available,
                card_last4 = :card_last4, card_brand = :card_brand, invoice_due_day = :invoice_due_day,
                investment_type_id = :investment_type_id, investment_rate = :investment_rate,
                investment_rate_period = :investment_rate_period,
                currency = :currency, broker = :broker, is_foreign = :is_foreign, live_quote = :live_quote,
                asset_symbol = :asset_symbol, quote_rate = :quote_rate, quote_updated_at = :quote_updated_at,
                balance_original = :balance_original,
                status = :status, notes = :notes
             WHERE id = :id AND user_id = :user_id'
        );
        return $stmt->execute([
            'id' => $id,
            'user_id' => $userId,
            'parent_id' => $data['parent_id'] ?? null,
            'name' => $data['name'],
            'bank_name' => $data['bank_name'],
            'bank_code' => $data['bank_code'] ?? null,
            'account_type' => $data['account_type'],
            'currency' => $data['currency'] ?? 'BRL',
            'broker' => $data['broker'] ?? null,
            'is_foreign' => (int) ($data['is_foreign'] ?? 0),
            'live_quote' => (int) ($data['live_quote'] ?? 0),
            'asset_symbol' => $data['asset_symbol'] ?? null,
            'quote_rate' => $data['quote_rate'] ?? null,
            'quote_updated_at' => $data['quote_updated_at'] ?? null,
            'balance_original' => $data['balance_original'] ?? null,
            'agency' => $data['agency'],
            'account_number' => $data['account_number'],
            'credit_limit' => $data['credit_limit'] ?? null,
            'credit_available' => $data['credit_available'] ?? null,
            'card_last4' => $data['card_last4'] ?? null,
            'card_brand' => $data['card_brand'] ?? null,
            'invoice_due_day' => $data['invoice_due_day'] ?? null,
            'investment_type_id' => $data['investment_type_id'] ?? null,
            'investment_rate' => $data['investment_rate'] ?? null,
            'investment_rate_period' => $data['investment_rate_period'] ?? 'annual',
            'status' => $data['status'],
            'notes' => $data['notes'],
        ]);
    }

    public function setBalance(int $id, int $userId, float $balance): void
    {
        $stmt = $this->pdo->prepare('UPDATE accounts SET current_balance = :balance WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['balance' => number_format($balance, 2, '.', ''), 'id' => $id, 'user_id' => $userId]);
    }

    public function totalBalance(int $userId): float
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(current_balance), 0) FROM accounts
             WHERE user_id = :user_id AND status = 'active' AND account_type <> 'credit_card'"
        );
        $stmt->execute(['user_id' => $userId]);
        return (float) $stmt->fetchColumn();
    }

    public function balanceForUpdate(int $id, int $userId): ?float
    {
        $stmt = $this->pdo->prepare('SELECT current_balance FROM accounts WHERE id = :id AND user_id = :user_id FOR UPDATE');
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (float) $value;
    }

    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM accounts WHERE id = :id AND user_id = :user_id');
        return $stmt->execute(['id' => $id, 'user_id' => $userId]);
    }
}
