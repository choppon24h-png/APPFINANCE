<?php
namespace App\Models;

use App\Core\Model;
use PDO;

/**
 * Eventos: agrupam lançamentos de um acontecimento (viagem, festa, obra,
 * curso...). O evento não muda nada no fluxo financeiro — o lançamento
 * continua indo para a conta, categoria e centro de custo normalmente —,
 * ele só acrescenta uma camada de acompanhamento: quanto já foi gasto,
 * quanto ainda está pendente e quanto sobra do orçamento previsto.
 */
class Event extends Model
{
    protected string $table = 'events';

    /** Tipo do evento => rótulo na tela. */
    public const TIPOS = [
        'viagem'      => 'Viagem',
        'festa'       => 'Festa / comemoração',
        'casamento'   => 'Casamento',
        'obra'        => 'Obra / reforma',
        'curso'       => 'Curso / estudo',
        'corporativo' => 'Evento corporativo',
        'projeto'     => 'Projeto pessoal',
        'outro'       => 'Outro',
    ];

    /** Situação => rótulo (planned = ainda vai começar). */
    public const SITUACOES = [
        'planned'  => 'Planejado',
        'active'   => 'Em andamento',
        'done'     => 'Encerrado',
        'canceled' => 'Cancelado',
    ];

    /** Ícone usado nos cartões e nas etiquetas da lista de lançamentos. */
    public const ICONES = [
        'viagem'      => '✈️',
        'festa'       => '🎉',
        'casamento'   => '💍',
        'obra'        => '🏗️',
        'curso'       => '🎓',
        'corporativo' => '🏢',
        'projeto'     => '🧩',
        'outro'       => '📌',
    ];

    public static function tipoLabel(string $kind): string
    {
        return self::TIPOS[$kind] ?? self::TIPOS['outro'];
    }

    public static function icone(string $kind): string
    {
        return self::ICONES[$kind] ?? self::ICONES['outro'];
    }

    public static function situacaoLabel(string $status): string
    {
        return self::SITUACOES[$status] ?? self::SITUACOES['active'];
    }

    /** Totais que acompanham cada evento (gastos, receitas e nº de lançamentos). */
    private function agregados(): string
    {
        return "
            COALESCE((SELECT SUM(t.amount) FROM transactions t
                WHERE t.event_id = e.id AND t.user_id = e.user_id
                  AND t.type = 'expense' AND t.status <> 'cancelled'), 0) AS spent,
            COALESCE((SELECT SUM(t.amount) FROM transactions t
                WHERE t.event_id = e.id AND t.user_id = e.user_id
                  AND t.type = 'expense' AND t.status = 'paid'), 0) AS paid,
            COALESCE((SELECT SUM(t.amount) FROM transactions t
                WHERE t.event_id = e.id AND t.user_id = e.user_id
                  AND t.type = 'expense' AND t.status IN ('pending','overdue')), 0) AS pending,
            COALESCE((SELECT SUM(t.amount) FROM transactions t
                WHERE t.event_id = e.id AND t.user_id = e.user_id
                  AND t.type = 'income' AND t.status <> 'cancelled'), 0) AS income,
            (SELECT COUNT(*) FROM transactions t
                WHERE t.event_id = e.id AND t.user_id = e.user_id) AS entries
        ";
    }

    /** @return array<int,object> eventos do usuário, com os totais de cada um */
    public function forUser(int $userId, ?string $status = null): array
    {
        $where = 'e.user_id = :user_id';
        $params = ['user_id' => $userId];
        if ($status !== null && isset(self::SITUACOES[$status])) {
            $where .= ' AND e.status = :status';
            $params['status'] = $status;
        }
        $stmt = $this->pdo->prepare(
            "SELECT e.*, " . $this->agregados() . "
             FROM events e
             WHERE {$where}
             ORDER BY (e.status = 'active') DESC, (e.status = 'planned') DESC,
                      COALESCE(e.start_date, e.created_at) DESC, e.id DESC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Eventos em andamento/planejados para a faixa de atalhos em Lançamentos. */
    public function ativos(int $userId, int $limite = 8): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT e.*, " . $this->agregados() . "
             FROM events e
             WHERE e.user_id = :user_id AND e.status IN ('active','planned')
             ORDER BY (e.status = 'active') DESC, COALESCE(e.start_date, e.created_at) DESC, e.id DESC
             LIMIT :limite"
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limite', max(1, $limite), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findForUser(int $id, int $userId): ?object
    {
        $stmt = $this->pdo->prepare(
            "SELECT e.*, " . $this->agregados() . "
             FROM events e WHERE e.id = :id AND e.user_id = :user_id LIMIT 1"
        );
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        $evento = $stmt->fetch();
        return $evento ?: null;
    }

    /** Lista id => nome para os seletores (inclui os encerrados, sem os cancelados). */
    public function options(int $userId, ?int $incluir = null): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, name, status FROM events
             WHERE user_id = :user_id AND (status <> 'canceled' OR id = :incluir)
             ORDER BY (status = 'active') DESC, (status = 'planned') DESC, name"
        );
        $stmt->execute(['user_id' => $userId, 'incluir' => $incluir ?? 0]);
        $out = [];
        foreach ($stmt->fetchAll() as $linha) {
            $sufixo = $linha->status === 'done' ? ' (encerrado)' : '';
            $out[(int) $linha->id] = (string) $linha->name . $sufixo;
        }
        return $out;
    }

    public function create(int $userId, array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO events (user_id, name, kind, description, start_date, end_date, budget, status)
             VALUES (:user_id, :name, :kind, :description, :start_date, :end_date, :budget, :status)'
        );
        $stmt->execute($this->params($userId, $data));
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, int $userId, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE events SET name = :name, kind = :kind, description = :description,
                start_date = :start_date, end_date = :end_date, budget = :budget, status = :status
             WHERE id = :id AND user_id = :user_id'
        );
        $params = $this->params($userId, $data);
        $params['id'] = $id;
        return $stmt->execute($params);
    }

    private function params(int $userId, array $data): array
    {
        return [
            'user_id'     => $userId,
            'name'        => $data['name'],
            'kind'        => isset(self::TIPOS[$data['kind'] ?? '']) ? $data['kind'] : 'outro',
            'description' => $data['description'] ?? null,
            'start_date'  => $data['start_date'] ?? null,
            'end_date'    => $data['end_date'] ?? null,
            'budget'      => (float) ($data['budget'] ?? 0),
            'status'      => isset(self::SITUACOES[$data['status'] ?? '']) ? $data['status'] : 'active',
        ];
    }

    /**
     * Exclui o evento sem apagar nenhum lançamento: as contas do evento
     * continuam em Lançamentos, apenas sem o vínculo.
     */
    public function delete(int $id, int $userId): bool
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE transactions SET event_id = NULL WHERE event_id = :id AND user_id = :user_id')
                ->execute(['id' => $id, 'user_id' => $userId]);
            $ok = $this->pdo->prepare('DELETE FROM events WHERE id = :id AND user_id = :user_id')
                ->execute(['id' => $id, 'user_id' => $userId]);
            $this->pdo->commit();
            return $ok;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Números gerais do módulo (para os cartões do topo). */
    public function totals(int $userId): object
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) AS eventos,
                    COUNT(CASE WHEN status = 'active' THEN 1 END) AS ativos,
                    COALESCE(SUM(budget), 0) AS orcamento
             FROM events WHERE user_id = :user_id"
        );
        $stmt->execute(['user_id' => $userId]);
        $total = $stmt->fetch() ?: (object) ['eventos' => 0, 'ativos' => 0, 'orcamento' => 0];

        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(t.amount), 0) AS gasto,
                    COALESCE(SUM(CASE WHEN t.status = 'paid' THEN t.amount ELSE 0 END), 0) AS pago,
                    COALESCE(SUM(CASE WHEN t.status IN ('pending','overdue') THEN t.amount ELSE 0 END), 0) AS pendente
             FROM transactions t
             JOIN events e ON e.id = t.event_id AND e.user_id = t.user_id
             WHERE t.user_id = :user_id AND t.type = 'expense' AND t.status <> 'cancelled'
               AND e.status <> 'canceled'"
        );
        $stmt->execute(['user_id' => $userId]);
        $gastos = $stmt->fetch() ?: (object) ['gasto' => 0, 'pago' => 0, 'pendente' => 0];

        $total->gasto = (float) ($gastos->gasto ?? 0);
        $total->pago = (float) ($gastos->pago ?? 0);
        $total->pendente = (float) ($gastos->pendente ?? 0);
        $total->orcamento = (float) ($total->orcamento ?? 0);
        $total->eventos = (int) ($total->eventos ?? 0);
        $total->ativos = (int) ($total->ativos ?? 0);
        return $total;
    }

    /** Gastos do evento por categoria (para o resumo da tela do evento). */
    public function porCategoria(int $id, int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(c.name, 'Sem categoria') AS categoria,
                    COALESCE(SUM(t.amount), 0) AS total,
                    COUNT(*) AS itens
             FROM transactions t
             LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.user_id = :user_id AND t.event_id = :id AND t.type = 'expense' AND t.status <> 'cancelled'
             GROUP BY COALESCE(c.name, 'Sem categoria')
             ORDER BY total DESC
             LIMIT 8"
        );
        $stmt->execute(['user_id' => $userId, 'id' => $id]);
        return $stmt->fetchAll();
    }

    /** "12/03/2027 a 20/03/2027" · "a partir de 12/03/2027" · "sem data definida". */
    public static function textoPeriodo(object $evento): string
    {
        $inicio = !empty($evento->start_date) ? date('d/m/Y', strtotime((string) $evento->start_date)) : '';
        $fim = !empty($evento->end_date) ? date('d/m/Y', strtotime((string) $evento->end_date)) : '';
        if ($inicio !== '' && $fim !== '') {
            return $inicio === $fim ? $inicio : $inicio . ' a ' . $fim;
        }
        if ($inicio !== '') {
            return 'a partir de ' . $inicio;
        }
        if ($fim !== '') {
            return 'até ' . $fim;
        }
        return 'sem data definida';
    }

    /** Quantos dias faltam para o início/fim (usado nos cartões). */
    public static function textoContagem(object $evento): string
    {
        if (($evento->status ?? '') === 'done') {
            return 'encerrado';
        }
        if (($evento->status ?? '') === 'canceled') {
            return 'cancelado';
        }
        $hoje = new \DateTimeImmutable('today');
        $inicio = !empty($evento->start_date) ? new \DateTimeImmutable((string) $evento->start_date) : null;
        $fim = !empty($evento->end_date) ? new \DateTimeImmutable((string) $evento->end_date) : null;
        if ($inicio && $inicio > $hoje) {
            $dias = (int) $hoje->diff($inicio)->format('%a');
            return $dias === 1 ? 'começa amanhã' : 'começa em ' . $dias . ' dias';
        }
        if ($fim && $fim < $hoje) {
            $dias = (int) $fim->diff($hoje)->format('%a');
            return $dias === 1 ? 'terminou ontem' : 'terminou há ' . $dias . ' dias';
        }
        if ($fim) {
            $dias = (int) $hoje->diff($fim)->format('%a');
            return $dias === 0 ? 'termina hoje' : 'termina em ' . $dias . ' dias';
        }
        return 'em andamento';
    }
}
