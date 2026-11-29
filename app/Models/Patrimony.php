<?php
namespace App\Models;

use App\Core\Model;
use PDO;

/**
 * Patrimônio: bens do usuário (casa, carro, lote...) com os lançamentos
 * vinculados a cada um.
 *
 * Regra do valor investido (sempre calculada na hora, nada de campo solto):
 *
 *   investido = valor de compra + custos extras - receitas
 *
 * - custos extras  = lançamentos de despesa vinculados ao bem (muro, escritura,
 *                    reforma). papel = 'custo'
 * - receitas       = lançamentos de entrada vinculados (aluguel, venda parcial).
 *                    papel = 'receita'
 * - parcelas       = lançamentos gerados na compra a prazo. papel = 'aquisicao'
 *                    Eles organizam o pagamento do valor de compra e por isso
 *                    NÃO somam de novo no investido.
 */
class Patrimony extends Model
{
    protected string $table = 'patrimony_assets';

    /** Tipo do bem -> grupo (define quais campos aparecem no formulário). */
    public const TIPOS = [
        'Casa'                  => 'imovel',
        'Apartamento'           => 'imovel',
        'Terreno / Lote'        => 'imovel',
        'Sala comercial'        => 'imovel',
        'Galpão'                => 'imovel',
        'Sítio / Chácara'       => 'imovel',
        'Carro'                 => 'veiculo',
        'Moto'                  => 'veiculo',
        'Caminhão'              => 'veiculo',
        'Van / Utilitário'      => 'veiculo',
        'Máquina / Equipamento' => 'veiculo',
        'Joias'                 => 'outro',
        'Móveis'                => 'outro',
        'Outro bem'             => 'outro',
    ];

    public const GRUPOS = [
        'imovel'  => 'Imóvel',
        'veiculo' => 'Veículo',
        'outro'   => 'Outro bem',
    ];

    public const PERIODOS = [
        'weekly'  => 'Semanal',
        'monthly' => 'Mensal',
        'yearly'  => 'Anual',
    ];

    public const PERIODOS_POR_ANO = ['weekly' => 52, 'monthly' => 12, 'yearly' => 1];

    public const SITUACOES = [
        'active'   => 'Em andamento',
        'sold'     => 'Vendido',
        'inactive' => 'Inativo',
    ];

    public const PAPEIS = [
        'aquisicao' => 'Parcela da compra',
        'custo'     => 'Custo extra',
        'receita'   => 'Receita do bem',
    ];

    public static function grupoDoTipo(string $tipo): string
    {
        return self::TIPOS[$tipo] ?? 'outro';
    }

    /** Soma de custos/receitas/parcelas que vem junto com cada bem. */
    private function agregados(): string
    {
        return "
            COALESCE((SELECT SUM(t.amount) FROM transactions t
                WHERE t.patrimony_id = p.id AND t.user_id = p.user_id
                  AND t.type = 'expense' AND t.patrimony_role = 'custo'
                  AND t.status <> 'cancelled'), 0) AS custos,
            COALESCE((SELECT SUM(t.amount) FROM transactions t
                WHERE t.patrimony_id = p.id AND t.user_id = p.user_id
                  AND t.type = 'income' AND t.patrimony_role = 'receita'
                  AND t.status <> 'cancelled'), 0) AS receitas,
            COALESCE((SELECT SUM(t.amount) FROM transactions t
                WHERE t.patrimony_id = p.id AND t.user_id = p.user_id
                  AND t.patrimony_role = 'aquisicao' AND t.status <> 'cancelled'), 0) AS parcelas_valor,
            COALESCE((SELECT SUM(t.amount) FROM transactions t
                WHERE t.patrimony_id = p.id AND t.user_id = p.user_id
                  AND t.patrimony_role = 'aquisicao' AND t.status = 'paid'), 0) AS parcelas_pagas_valor,
            (SELECT COUNT(*) FROM transactions t
                WHERE t.patrimony_id = p.id AND t.user_id = p.user_id
                  AND t.patrimony_role = 'aquisicao' AND t.status <> 'cancelled') AS parcelas_total,
            (SELECT COUNT(*) FROM transactions t
                WHERE t.patrimony_id = p.id AND t.user_id = p.user_id
                  AND t.patrimony_role = 'aquisicao' AND t.status = 'paid') AS parcelas_pagas,
            (SELECT COUNT(*) FROM transactions t
                WHERE t.patrimony_id = p.id AND t.user_id = p.user_id
                  AND t.patrimony_role IN ('custo','receita') AND t.status <> 'cancelled') AS extras
        ";
    }

    public function forUser(int $userId, string $situacao = ''): array
    {
        $sql = 'SELECT p.*, ' . $this->agregados() . '
                FROM patrimony_assets p
                WHERE p.user_id = :user_id';
        $params = ['user_id' => $userId];
        if ($situacao !== '' && isset(self::SITUACOES[$situacao])) {
            $sql .= ' AND p.status = :status';
            $params['status'] = $situacao;
        }
        $sql .= " ORDER BY p.status = 'active' DESC, p.purchase_value DESC, p.name ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map(fn(object $linha): object => $this->decorar($linha), $stmt->fetchAll(PDO::FETCH_OBJ));
    }

    public function findForUser(int $id, int $userId): ?object
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, ' . $this->agregados() . '
             FROM patrimony_assets p
             WHERE p.id = :id AND p.user_id = :user_id LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        $linha = $stmt->fetch(PDO::FETCH_OBJ);
        return $linha ? $this->decorar($linha) : null;
    }

    /** Lista simples para o select do lançamento. */
    public function options(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, name, asset_type FROM patrimony_assets
             WHERE user_id = :user_id AND status = 'active'
             ORDER BY name ASC"
        );
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function create(int $userId, array $dados): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO patrimony_assets
             (user_id, name, kind, asset_type, purchase_value, purchase_date, payment_mode,
              installments, first_due_date, account_id, category_id, address, registration_number,
              deed, expected_return_mode, expected_return_period, expected_return_value,
              alert_mode, alert_value, status, notes)
             VALUES
             (:user_id, :name, :kind, :asset_type, :purchase_value, :purchase_date, :payment_mode,
              :installments, :first_due_date, :account_id, :category_id, :address, :registration_number,
              :deed, :expected_return_mode, :expected_return_period, :expected_return_value,
              :alert_mode, :alert_value, :status, :notes)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'name' => $dados['name'],
            'kind' => $dados['kind'],
            'asset_type' => $dados['asset_type'],
            'purchase_value' => $dados['purchase_value'],
            'purchase_date' => $dados['purchase_date'],
            'payment_mode' => $dados['payment_mode'],
            'installments' => $dados['installments'],
            'first_due_date' => $dados['first_due_date'],
            'account_id' => $dados['account_id'],
            'category_id' => $dados['category_id'],
            'address' => $dados['address'],
            'registration_number' => $dados['registration_number'],
            'deed' => $dados['deed'],
            'expected_return_mode' => $dados['expected_return_mode'],
            'expected_return_period' => $dados['expected_return_period'],
            'expected_return_value' => $dados['expected_return_value'],
            'alert_mode' => $dados['alert_mode'],
            'alert_value' => $dados['alert_value'],
            'status' => $dados['status'] ?? 'active',
            'notes' => $dados['notes'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, int $userId, array $dados): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE patrimony_assets SET
                name = :name, kind = :kind, asset_type = :asset_type,
                purchase_value = :purchase_value, purchase_date = :purchase_date,
                payment_mode = :payment_mode, installments = :installments,
                first_due_date = :first_due_date, account_id = :account_id, category_id = :category_id,
                address = :address, registration_number = :registration_number, deed = :deed,
                expected_return_mode = :expected_return_mode, expected_return_period = :expected_return_period,
                expected_return_value = :expected_return_value,
                alert_mode = :alert_mode, alert_value = :alert_value,
                status = :status, notes = :notes
             WHERE id = :id AND user_id = :user_id'
        );
        return $stmt->execute([
            'id' => $id, 'user_id' => $userId,
            'name' => $dados['name'], 'kind' => $dados['kind'], 'asset_type' => $dados['asset_type'],
            'purchase_value' => $dados['purchase_value'], 'purchase_date' => $dados['purchase_date'],
            'payment_mode' => $dados['payment_mode'], 'installments' => $dados['installments'],
            'first_due_date' => $dados['first_due_date'], 'account_id' => $dados['account_id'],
            'category_id' => $dados['category_id'], 'address' => $dados['address'],
            'registration_number' => $dados['registration_number'], 'deed' => $dados['deed'],
            'expected_return_mode' => $dados['expected_return_mode'],
            'expected_return_period' => $dados['expected_return_period'],
            'expected_return_value' => $dados['expected_return_value'],
            'alert_mode' => $dados['alert_mode'], 'alert_value' => $dados['alert_value'],
            'status' => $dados['status'] ?? 'active', 'notes' => $dados['notes'],
        ]);
    }

    /** Exclui o bem e desamarra os lançamentos (nada de lançamento órfão). */
    public function delete(int $id, int $userId): bool
    {
        $this->pdo->prepare(
            'UPDATE transactions SET patrimony_id = NULL, patrimony_role = NULL
             WHERE patrimony_id = :id AND user_id = :user_id'
        )->execute(['id' => $id, 'user_id' => $userId]);
        return $this->pdo->prepare('DELETE FROM patrimony_assets WHERE id = :id AND user_id = :user_id')
            ->execute(['id' => $id, 'user_id' => $userId]);
    }

    /** Lançamentos vinculados a um bem (ordem de vencimento). */
    public function vinculos(int $id, int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT t.*, a.name AS account_name, c.name AS category_name
             FROM transactions t
             JOIN accounts a ON a.id = t.account_id AND a.user_id = t.user_id
             LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.patrimony_id = :id AND t.user_id = :user_id
             ORDER BY COALESCE(t.due_date, t.transaction_date) ASC, t.id ASC'
        );
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Números do topo da tela: valor dos bens, custos, receitas, investido,
     * valorização esperada em 12 meses e quantos bens bateram o teto.
     */
    public function totals(int $userId): object
    {
        $bens = $this->forUser($userId);
        $soma = (object) [
            'quantidade' => count($bens),
            'ativos' => 0,
            'valor_bens' => 0.0,
            'custos' => 0.0,
            'receitas' => 0.0,
            'investido' => 0.0,
            'valorizacao_anual' => 0.0,
            'projecao_12m' => 0.0,
            'sugestao_venda' => 0.0,
            'alertas' => 0,
            'a_receber' => 0.0,
        ];
        foreach ($bens as $bem) {
            $soma->valor_bens += (float) $bem->purchase_value;
            $soma->custos += (float) $bem->custos;
            $soma->receitas += (float) $bem->receitas;
            $soma->investido += (float) $bem->investido;
            $soma->valorizacao_anual += (float) $bem->valorizacao_anual;
            $soma->projecao_12m += (float) $bem->projecao_12m;
            $soma->sugestao_venda += (float) $bem->sugestao_venda;
            if ($bem->status === 'active') {
                $soma->ativos++;
            }
            if ($bem->alerta) {
                $soma->alertas++;
            }
            if ((float) $bem->parcelas_valor > (float) $bem->parcelas_pagas_valor) {
                $soma->a_receber += (float) $bem->parcelas_valor - (float) $bem->parcelas_pagas_valor;
            }
        }
        return $soma;
    }

    /** Distribuição por grupo (imóvel, veículo, outro) para o relatório. */
    public function porGrupo(int $userId): array
    {
        $saida = [];
        foreach ($this->forUser($userId) as $bem) {
            $grupo = self::GRUPOS[$bem->kind] ?? 'Outro bem';
            if (!isset($saida[$grupo])) {
                $saida[$grupo] = (object) ['grupo' => $grupo, 'quantidade' => 0, 'investido' => 0.0, 'custos' => 0.0, 'receitas' => 0.0];
            }
            $saida[$grupo]->quantidade++;
            $saida[$grupo]->investido += (float) $bem->investido;
            $saida[$grupo]->custos += (float) $bem->custos;
            $saida[$grupo]->receitas += (float) $bem->receitas;
        }
        $saida = array_values($saida);
        usort($saida, static fn(object $a, object $b): int => $b->investido <=> $a->investido);
        return $saida;
    }

    /** Bens com o teto de investimento atingido (usado nos avisos). */
    public function comAlerta(int $userId): array
    {
        return array_values(array_filter($this->forUser($userId), static fn(object $bem): bool => (bool) $bem->alerta));
    }

    /**
     * Calcula os campos derivados de um bem.
     *
     * Retorno esperado: informado por período (semanal/mensal/anual) em
     * percentual ou em valor. A projeção é linear (juros simples), que é como
     * o usuário costuma pensar em aluguel e valorização de imóvel.
     */
    private function decorar(object $linha): object
    {
        $linha->custos = (float) $linha->custos;
        $linha->receitas = (float) $linha->receitas;
        $linha->parcelas_valor = (float) $linha->parcelas_valor;
        $linha->parcelas_pagas_valor = (float) $linha->parcelas_pagas_valor;
        $linha->investido = max(0.0, (float) $linha->purchase_value + $linha->custos - $linha->receitas);

        $porAno = self::PERIODOS_POR_ANO[$linha->expected_return_period] ?? 1;
        $informado = (float) $linha->expected_return_value;
        if ($linha->expected_return_mode === 'value') {
            $anualValor = $informado * $porAno;
            $linha->retorno_pct_ano = $linha->investido > 0 ? ($anualValor / $linha->investido) * 100 : 0.0;
            $linha->valorizacao_anual = $anualValor;
        } else {
            $linha->retorno_pct_ano = $informado * $porAno;
            $linha->valorizacao_anual = $linha->investido * ($linha->retorno_pct_ano / 100);
        }
        $linha->valorizacao_mensal = $linha->valorizacao_anual / 12;
        $linha->projecao_12m = $linha->investido + $linha->valorizacao_anual;
        // Média sugerida de venda: o que foi investido + a valorização esperada
        // de 12 meses. É uma referência de conversa, não uma garantia de mercado.
        $linha->sugestao_venda = $linha->projecao_12m;
        $linha->retorno_periodo_label = self::PERIODOS[$linha->expected_return_period] ?? 'Anual';

        // Teto de investimento: percentual sobre o valor de compra ou valor fixo.
        $tetoPct = (float) $linha->alert_value;
        if ($linha->alert_mode === 'percent') {
            $linha->teto = $tetoPct > 0 ? (float) $linha->purchase_value * (1 + $tetoPct / 100) : 0.0;
        } else {
            $linha->teto = $tetoPct > 0 ? $tetoPct : 0.0;
        }
        $linha->progresso_teto = $linha->teto > 0 ? min(999.0, ($linha->investido / $linha->teto) * 100) : 0.0;
        $linha->alerta = $linha->teto > 0 && $linha->investido >= $linha->teto;
        $linha->situacao_label = self::SITUACOES[$linha->status] ?? 'Em andamento';
        $linha->grupo_label = self::GRUPOS[$linha->kind] ?? 'Outro bem';
        $linha->tem_parcelas = (int) $linha->parcelas_total > 0;
        $linha->parcelas_restantes = max(0, (int) $linha->parcelas_total - (int) $linha->parcelas_pagas);
        return $linha;
    }
}
