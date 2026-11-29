<?php
namespace App\Services;

use App\Core\Database;
use App\Models\Notification;
use App\Models\NotificationSetting;
use PDO;
use Throwable;

/**
 * Gera e entrega os avisos do SOMASE.
 *
 * Regras implementadas (todas ligáveis em /perfil?tab=notificacoes):
 *  - vencimentos: avisa X dias antes (padrão 2) e, no dia e depois, todos os dias;
 *  - fatura do cartão: avisa quando o vencimento se aproxima e há fatura aberta;
 *  - dólar do dia: resumo diário da cotação;
 *  - alerta de cotação: dispara quando o dólar passa do teto ou cai abaixo do piso;
 *  - investimentos: avisa alta ou baixa acima do percentual escolhido;
 *  - saldo baixo: avisa quando a conta fica abaixo do mínimo definido.
 *  - teto de patrimônio: avisa quando o total investido em um bem passa do
 *    limite definido no cadastro do patrimônio (percentual ou valor fixo).
 */
class NotificationService
{
    private PDO $pdo;
    private Notification $notifications;
    private NotificationSetting $settings;

    public function __construct()
    {
        $this->pdo = Database::getInstance();
        $this->notifications = new Notification();
        $this->settings = new NotificationSetting();
    }

    public function settings(int $userId): object
    {
        return $this->settings->forUser($userId);
    }

    public function salvarPreferencias(int $userId, array $input): object
    {
        $preferencias = $this->settings->salvar($userId, $input);
        // Ao salvar, os avisos do dia podem mudar de regra: libera a checagem.
        unset($_SESSION['_notif_sync']);
        $this->sync($userId, true);
        return $preferencias;
    }

    public function feed(int $userId, int $limite = 20): array
    {
        return $this->notifications->forUser($userId, $limite);
    }

    public function unread(int $userId): int
    {
        return $this->notifications->unreadCount($userId);
    }

    public function total(int $userId): int
    {
        return $this->notifications->total($userId);
    }

    public function marcarLida(int $id, int $userId): bool
    {
        return $this->notifications->marcarLida($id, $userId);
    }

    public function marcarTodasLidas(int $userId): int
    {
        return $this->notifications->marcarTodasLidas($userId);
    }

    /** Cria um aviso de teste para o usuário conferir o painel. */
    public function teste(int $userId): bool
    {
        return $this->notifications->criar($userId, [
            'kind'       => 'geral',
            'level'      => 'info',
            'title'      => 'Notificações ativadas',
            'message'    => 'Este é um aviso de teste. A partir de agora você recebe aqui os vencimentos, a cotação do dólar e os alertas de investimento que escolher.',
            'url'        => '/perfil?tab=notificacoes',
            'dedupe_key' => 'teste:' . date('YmdHis'),
        ]);
    }

    /**
     * Roda as regras e grava o que ainda não existe.
     * @return int quantidade de avisos novos
     */
    public function sync(int $userId, bool $forcar = false): int
    {
        $agora = time();
        if (!$forcar && isset($_SESSION['_notif_sync']) && ($agora - (int) $_SESSION['_notif_sync']) < 300) {
            return 0;
        }
        $_SESSION['_notif_sync'] = $agora;

        $criadas = 0;
        try {
            $prefs = $this->settings($userId);
            $criadas += $this->resumoDePendencias($userId, $prefs);
            $criadas += $this->alertasDeVencimento($userId, $prefs);
            $criadas += $this->alertaDeFatura($userId, $prefs);
            $criadas += $this->alertaDeDolar($userId, $prefs);
            $criadas += $this->resumoDiarioDoDolar($userId, $prefs);
            $criadas += $this->alertasDeInvestimento($userId, $prefs);
            $criadas += $this->alertasDeSaldo($userId, $prefs);
            $criadas += $this->alertasDePatrimonio($userId);
        } catch (Throwable $e) {
            // Nunca derruba a tela por causa de uma notificação.
            if (class_exists(\App\Core\Logger::class)) {
                \App\Core\Logger::debug('notificacao.falha', ['user_id' => $userId, 'erro' => $e->getMessage()]);
            }
        }
        return $criadas;
    }

    /**
     * Aviso forte do dia: quanto está para pagar e quanto está para receber.
     *
     * É o "não esqueça" que reúne tudo em uma linha só — aparece uma vez por
     * dia e sobe para urgente quando já existe algo atrasado.
     */
    private function resumoDePendencias(int $userId, object $prefs): int
    {
        if ((int) ($prefs->due_alerts ?? 1) !== 1) {
            return 0;
        }
        $dias = max(0, (int) ($prefs->due_days ?? 2));
        $stmt = $this->pdo->prepare(
            "SELECT type, COUNT(*) AS total, COALESCE(SUM(amount), 0) AS soma,
                    SUM(CASE WHEN due_date < CURDATE() THEN 1 ELSE 0 END) AS atrasadas
             FROM transactions
             WHERE user_id = :user_id AND status = 'pending' AND due_date IS NOT NULL
               AND due_date <= DATE_ADD(CURDATE(), INTERVAL :dias DAY)
             GROUP BY type"
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':dias', $dias, PDO::PARAM_INT);
        $stmt->execute();

        $pagar = ['total' => 0, 'soma' => 0.0, 'atrasadas' => 0];
        $receber = ['total' => 0, 'soma' => 0.0, 'atrasadas' => 0];
        foreach ($stmt->fetchAll() as $linha) {
            $resumo = [
                'total'     => (int) $linha->total,
                'soma'      => (float) $linha->soma,
                'atrasadas' => (int) $linha->atrasadas,
            ];
            if ($linha->type === 'income') {
                $receber = $resumo;
            } else {
                $pagar = $resumo;
            }
        }
        if ($pagar['total'] === 0 && $receber['total'] === 0) {
            return 0;
        }

        $partes = [];
        if ($pagar['total'] > 0) {
            $partes[] = 'R$ ' . number_format($pagar['soma'], 2, ',', '.') . ' a pagar em ' . $pagar['total']
                . ($pagar['total'] === 1 ? ' conta' : ' contas');
        }
        if ($receber['total'] > 0) {
            $partes[] = 'R$ ' . number_format($receber['soma'], 2, ',', '.') . ' a receber em ' . $receber['total']
                . ($receber['total'] === 1 ? ' lançamento' : ' lançamentos');
        }
        $atrasadas = $pagar['atrasadas'] + $receber['atrasadas'];
        $mensagem = 'Nos próximos ' . $dias . ' dias: ' . implode(' e ', $partes) . '.';
        if ($atrasadas > 0) {
            $mensagem .= ' ' . $atrasadas . ($atrasadas === 1 ? ' item já está atrasado' : ' itens já estão atrasados') . '.';
        }
        $mensagem .= ' Abra Lançamentos para dar baixa e manter o saldo correto.';

        return $this->notifications->criar($userId, [
            'kind'       => 'pendencia',
            'level'      => $atrasadas > 0 ? 'critical' : 'warning',
            'title'      => $atrasadas > 0 ? 'Atenção: você tem contas em atraso' : 'Não esqueça: contas e recebimentos',
            'message'    => $mensagem,
            'url'        => '/lancamentos?status=pending',
            'dedupe_key' => 'pendencias:' . date('Y-m-d'),
        ]) ? 1 : 0;
    }

    /** Vencimentos de contas a pagar e a receber. */
    private function alertasDeVencimento(int $userId, object $prefs): int
    {
        if ((int) ($prefs->due_alerts ?? 1) !== 1) {
            return 0;
        }
        $dias = max(0, (int) ($prefs->due_days ?? 2));
        $stmt = $this->pdo->prepare(
            "SELECT id, type, description, amount, due_date, status
             FROM transactions
             WHERE user_id = :user_id AND status = 'pending' AND due_date IS NOT NULL
               AND due_date <= DATE_ADD(CURDATE(), INTERVAL :dias DAY)
             ORDER BY due_date ASC, amount DESC LIMIT 40"
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':dias', $dias, PDO::PARAM_INT);
        $stmt->execute();
        $criadas = 0;
        $hoje = new \DateTimeImmutable('today');

        foreach ($stmt->fetchAll() as $conta) {
            $vencimento = new \DateTimeImmutable((string) $conta->due_date);
            $diferenca = (int) $hoje->diff($vencimento)->format('%r%a');
            $ehReceita = $conta->type === 'income';
            $valor = 'R$ ' . number_format((float) $conta->amount, 2, ',', '.');
            $descricao = mb_strimwidth((string) $conta->description, 0, 70, '…');

            if ($diferenca > 0) {
                $quando = $diferenca === 1 ? 'amanhã' : "em {$diferenca} dias";
                $nivel = $diferenca <= 1 ? 'critical' : 'warning';
                $chave = 'venc-aviso:' . $conta->id . ':' . $conta->due_date;
                $titulo = $ehReceita ? 'Recebimento chegando' : 'Conta a pagar chegando';
                $mensagem = "{$descricao} — {$valor} vence {$quando} (" . $vencimento->format('d/m/Y') . ').';
            } else {
                $atraso = abs($diferenca);
                $quando = $atraso === 0 ? 'hoje' : "há {$atraso} dia(s)";
                $nivel = 'critical';
                $chave = 'venc-dia:' . $conta->id . ':' . $hoje->format('Y-m-d');
                if ((int) ($prefs->due_repeat_daily ?? 1) !== 1 && $atraso > 0) {
                    continue;
                }
                $titulo = $ehReceita ? 'Recebimento para confirmar' : 'Conta vencendo hoje';
                if ($atraso > 0) {
                    $titulo = $ehReceita ? 'Recebimento atrasado' : 'Conta vencida';
                }
                $mensagem = "{$descricao} — {$valor} venceu {$quando}. Dê baixa em Lançamentos para atualizar o saldo.";
            }

            $criadas += $this->notifications->criar($userId, [
                'kind'       => 'vencimento',
                'level'      => $nivel,
                'title'      => $titulo,
                'message'    => $mensagem,
                'url'        => '/lancamentos?status=pending',
                'dedupe_key' => $chave,
            ]) ? 1 : 0;
        }
        return $criadas;
    }

    /** Fatura de cartão perto do vencimento e ainda em aberto. */
    private function alertaDeFatura(int $userId, object $prefs): int
    {
        if ((int) ($prefs->due_alerts ?? 1) !== 1) {
            return 0;
        }
        $dias = max(0, (int) ($prefs->due_days ?? 2));
        $stmt = $this->pdo->prepare(
            "SELECT id, name, invoice_due_day FROM accounts
             WHERE user_id = :user_id AND account_type = 'credit_card' AND status = 'active' AND invoice_due_day IS NOT NULL"
        );
        $stmt->execute(['user_id' => $userId]);
        $cartoes = $stmt->fetchAll();
        if (!$cartoes) {
            return 0;
        }
        $faturas = new CardInvoice();
        $criadas = 0;
        $hoje = new \DateTimeImmutable('today');

        foreach ($cartoes as $cartao) {
            $aberto = $faturas->openTotal($userId, (int) $cartao->id);
            if ($aberto <= 0.009) {
                continue;
            }
            $dia = (int) $cartao->invoice_due_day;
            $vencimento = new \DateTimeImmutable($hoje->format('Y-m') . '-' . str_pad((string) $dia, 2, '0', STR_PAD_LEFT));
            if ($vencimento < $hoje) {
                $vencimento = $vencimento->modify('+1 month');
            }
            $faltam = (int) $hoje->diff($vencimento)->format('%r%a');
            if ($faltam > $dias) {
                continue;
            }
            $criadas += $this->notifications->criar($userId, [
                'kind'       => 'vencimento',
                'level'      => $faltam <= 1 ? 'critical' : 'warning',
                'title'      => 'Fatura do cartão vence ' . ($faltam === 0 ? 'hoje' : ($faltam === 1 ? 'amanhã' : "em {$faltam} dias")),
                'message'    => $cartao->name . ' está com R$ ' . number_format($aberto, 2, ',', '.')
                    . ' em aberto e vence em ' . $vencimento->format('d/m/Y') . '. Pague a fatura em Lançamentos.',
                'url'        => '/lancamentos?account_id=' . (int) $cartao->id,
                'dedupe_key' => 'fatura:' . $cartao->id . ':' . $vencimento->format('Y-m-d'),
            ]) ? 1 : 0;
        }
        return $criadas;
    }

    /** Alerta quando o dólar passa do teto ou cai abaixo do piso. */
    private function alertaDeDolar(int $userId, object $prefs): int
    {
        if ((int) ($prefs->dollar_alert ?? 1) !== 1) {
            return 0;
        }
        $taxa = (new QuoteService())->rate('USD');
        if ($taxa <= 0) {
            return 0;
        }
        $teto = (float) ($prefs->dollar_high ?? 0);
        $piso = (float) ($prefs->dollar_low ?? 0);
        $hoje = date('Y-m-d');
        $valor = number_format($taxa, 4, ',', '.');

        if ($teto > 0 && $taxa >= $teto) {
            return $this->notifications->criar($userId, [
                'kind'       => 'dolar',
                'level'      => 'warning',
                'title'      => 'Dólar acima do seu teto',
                'message'    => "O dólar está em R$ {$valor}, acima do teto de R$ " . number_format($teto, 4, ',', '.')
                    . '. Bom momento para revisar compras e investimentos no exterior.',
                'url'        => '/contas',
                'dedupe_key' => 'usd-alto:' . $hoje,
            ]) ? 1 : 0;
        }
        if ($piso > 0 && $taxa <= $piso) {
            return $this->notifications->criar($userId, [
                'kind'       => 'dolar',
                'level'      => 'success',
                'title'      => 'Dólar abaixo do seu piso',
                'message'    => "O dólar está em R$ {$valor}, abaixo do piso de R$ " . number_format($piso, 4, ',', '.')
                    . '. Pode ser uma janela para aportar em ativos em dólar.',
                'url'        => '/investimentos',
                'dedupe_key' => 'usd-baixo:' . $hoje,
            ]) ? 1 : 0;
        }
        return 0;
    }

    /** Resumo diário do dólar (uma vez por dia). */
    private function resumoDiarioDoDolar(int $userId, object $prefs): int
    {
        if ((int) ($prefs->daily_dollar ?? 1) !== 1) {
            return 0;
        }
        $cotacoes = new QuoteService();
        $taxa = $cotacoes->rate('USD');
        if ($taxa <= 0) {
            return 0;
        }
        $euro = $cotacoes->rate('EUR');
        $texto = 'Dólar hoje: R$ ' . number_format($taxa, 4, ',', '.');
        if ($euro > 0) {
            $texto .= ' · Euro: R$ ' . number_format($euro, 4, ',', '.');
        }
        $texto .= '. Cotação atualizada automaticamente ao longo do dia.';
        return $this->notifications->criar($userId, [
            'kind'       => 'dolar',
            'level'      => 'info',
            'title'      => 'Cotação do dia',
            'message'    => $texto,
            'url'        => '/contas',
            'dedupe_key' => 'usd-dia:' . date('Y-m-d'),
        ]) ? 1 : 0;
    }

    /** Alta ou baixa relevante nos investimentos. */
    private function alertasDeInvestimento(int $userId, object $prefs): int
    {
        if ((int) ($prefs->investment_alerts ?? 1) !== 1) {
            return 0;
        }
        $alta = max(0.1, (float) ($prefs->investment_rise_pct ?? 10));
        $baixa = max(0.1, (float) ($prefs->investment_drop_pct ?? 10));
        $stmt = $this->pdo->prepare(
            "SELECT i.id, i.name, i.amount_invested, i.currency,
                    COALESCE((SELECT SUM(r.return_amount) FROM investment_returns r WHERE r.investment_id = i.id), 0) AS rendimento
             FROM investments i
             WHERE i.user_id = :user_id AND i.status = 'active'"
        );
        $stmt->execute(['user_id' => $userId]);
        $criadas = 0;
        $hoje = date('Y-m-d');

        foreach ($stmt->fetchAll() as $investimento) {
            $aplicado = (float) $investimento->amount_invested;
            $rendimento = (float) $investimento->rendimento;
            if ($aplicado <= 0 || abs($rendimento) < 0.01) {
                continue;
            }
            $variacao = ($rendimento / $aplicado) * 100;
            if ($variacao >= $alta) {
                $criadas += $this->notifications->criar($userId, [
                    'kind'       => 'investimento',
                    'level'      => 'success',
                    'title'      => 'Investimento em alta',
                    'message'    => $investimento->name . ' já rende ' . number_format($variacao, 2, ',', '.')
                        . '% sobre o valor aplicado (R$ ' . number_format($rendimento, 2, ',', '.') . ').',
                    'url'        => '/investimentos',
                    'dedupe_key' => 'inv-alta:' . $investimento->id . ':' . $hoje,
                ]) ? 1 : 0;
            } elseif ($variacao <= -$baixa) {
                $criadas += $this->notifications->criar($userId, [
                    'kind'       => 'investimento',
                    'level'      => 'warning',
                    'title'      => 'Investimento em baixa',
                    'message'    => $investimento->name . ' está ' . number_format(abs($variacao), 2, ',', '.')
                        . '% abaixo do aplicado. Vale revisar a estratégia.',
                    'url'        => '/investimentos',
                    'dedupe_key' => 'inv-baixa:' . $investimento->id . ':' . $hoje,
                ]) ? 1 : 0;
            }
        }
        return $criadas;
    }

    /** Saldo abaixo do mínimo definido pelo usuário. */
    private function alertasDeSaldo(int $userId, object $prefs): int
    {
        if ((int) ($prefs->balance_alert ?? 1) !== 1) {
            return 0;
        }
        $minimo = (float) ($prefs->balance_min ?? 0);
        if ($minimo <= 0) {
            return 0;
        }
        $stmt = $this->pdo->prepare(
            "SELECT id, name, current_balance FROM accounts
             WHERE user_id = :user_id AND status = 'active' AND account_type <> 'credit_card'"
        );
        $stmt->execute(['user_id' => $userId]);
        $criadas = 0;
        $hoje = date('Y-m-d');
        foreach ($stmt->fetchAll() as $conta) {
            if ((float) $conta->current_balance >= $minimo) {
                continue;
            }
            $criadas += $this->notifications->criar($userId, [
                'kind'       => 'saldo',
                'level'      => 'warning',
                'title'      => 'Saldo baixo em ' . $conta->name,
                'message'    => 'A conta está com R$ ' . number_format((float) $conta->current_balance, 2, ',', '.')
                    . ', abaixo do mínimo de R$ ' . number_format($minimo, 2, ',', '.') . ' que você definiu.',
                'url'        => '/contas',
                'dedupe_key' => 'saldo:' . $conta->id . ':' . $hoje,
            ]) ? 1 : 0;
        }
        return $criadas;
    }

    /**
     * Teto de investimento do patrimônio.
     *
     * O limite é definido no cadastro do bem: percentual sobre o valor de compra
     * (ex.: avisar quando os gastos passarem 10%) ou valor fixo. O aviso sai uma
     * vez por dia por bem, para não repetir a cada carregamento de tela.
     */
    private function alertasDePatrimonio(int $userId): int
    {
        $patrimonios = (new \App\Models\Patrimony())->comAlerta($userId);
        if (!$patrimonios) {
            return 0;
        }
        $hoje = date('Y-m-d');
        $criadas = 0;
        foreach ($patrimonios as $bem) {
            $criadas += $this->notifications->criar($userId, [
                'kind'       => 'patrimonio',
                'level'      => 'warning',
                'title'      => 'Teto do patrimônio atingido: ' . $bem->name,
                'message'    => 'O total investido em ' . $bem->name . ' chegou a R$ '
                    . number_format((float) $bem->investido, 2, ',', '.') . ', no limite de R$ '
                    . number_format((float) $bem->teto, 2, ',', '.') . ' que você definiu. '
                    . 'Revise os gastos vinculados ao bem antes de continuar investindo.',
                'url'        => '/patrimonio/' . (int) $bem->id,
                'dedupe_key' => 'patrimonio-teto:' . $bem->id . ':' . $hoje,
            ]) ? 1 : 0;
        }
        return $criadas;
    }
}
