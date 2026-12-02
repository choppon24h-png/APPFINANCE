<?php
namespace App\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Logger;
use App\Models\Account;
use App\Models\CardInvoice;
use Throwable;

/**
 * Fatura do cartão de crédito: mostra o que está em aberto e registra o
 * pagamento (total, somente as compras marcadas ou um valor parcial),
 * com rateio entre uma ou várias contas de origem.
 */
class CardInvoiceController extends Controller
{
    private function userId(): int
    {
        return (int) Auth::user()->id;
    }

    /** GET /cartoes/{id}/fatura — tela da fatura e do pagamento. */
    public function show(string $id = '0'): void
    {
        $userId = $this->userId();
        $cardId = (int) $id;
        $contas = new Account();
        $cartao = $contas->findForUser($cardId, $userId);
        if (!$cartao || ($cartao->account_type ?? '') !== 'credit_card') {
            \App\Core\Flash::set('error', 'Cartão não encontrado.');
            $this->redirect('/contas');
        }

        $fatura = new CardInvoice();
        $itens  = $fatura->openItems($userId, $cardId);
        $total  = 0.0;
        foreach ($itens as $item) {
            $total += (float) $item->open_amount;
        }
        $total = round($total, 2);

        // Contas que podem pagar a fatura (bancárias, sem ser o próprio cartão).
        $origens = [];
        foreach ($contas->forUser($userId, true) as $conta) {
            if (($conta->account_type ?? '') === 'credit_card') {
                continue;
            }
            $origens[] = $conta;
        }
        // Conta do mesmo banco do cartão aparece primeiro (é o caso mais comum).
        $bancoCartao = mb_strtolower((string) ($cartao->bank_name ?? ''), 'UTF-8');
        usort($origens, static function ($a, $b) use ($bancoCartao) {
            $pesoA = mb_strtolower((string) ($a->bank_name ?? ''), 'UTF-8') === $bancoCartao ? 0 : 1;
            $pesoB = mb_strtolower((string) ($b->bank_name ?? ''), 'UTF-8') === $bancoCartao ? 0 : 1;
            return $pesoA <=> $pesoB ?: strcasecmp((string) $a->name, (string) $b->name);
        });

        $preSelecionados = array_filter(array_map('intval', (array) ($_GET['ids'] ?? [])));

        Logger::debug('cartao.fatura', [
            'user_id' => $userId, 'card_id' => $cardId,
            'itens' => count($itens), 'aberto' => $total,
        ]);

        $this->view('transactions/card_invoice', [
            'title'    => 'Fatura — ' . $cartao->name,
            'cartao'   => $cartao,
            'itens'    => $itens,
            'total'    => $total,
            'origens'  => $origens,
            'historico' => $fatura->history($userId, $cardId),
            'pagoTotal' => $fatura->paidTotal($userId, $cardId),
            'preSelecionados' => $preSelecionados,
            'csrf'     => $this->csrfToken(),
        ]);
    }

    /** POST /cartoes/{id}/fatura/pagar — registra o pagamento. */
    public function pay(string $id = '0'): void
    {
        $userId = $this->userId();
        $cardId = (int) $id;

        // O formulário manda allocations[<account_id>] = valor (o JS monta assim).
        // Sem JS, as linhas chegam como source_account[] / source_value[].
        $alocacoes = (array) ($_POST['allocations'] ?? []);
        if ($alocacoes === []) {
            $contasOrigem = array_values((array) ($_POST['source_account'] ?? []));
            $valoresOrigem = array_values((array) ($_POST['source_value'] ?? []));
            foreach ($contasOrigem as $indice => $contaId) {
                $contaId = (int) $contaId;
                if ($contaId <= 0) {
                    continue;
                }
                $alocacoes[$contaId] = $valoresOrigem[$indice] ?? null;
            }
        }

        $input = [
            'paid_on'     => $_POST['paid_on'] ?? null,
            'mode'        => $_POST['mode'] ?? 'total',
            'ids'         => $_POST['ids'] ?? [],
            'amount'      => $_POST['amount'] ?? null,
            'allocations' => $alocacoes,
            'note'        => $_POST['note'] ?? null,
        ];

        try {
            $resultado = (new CardInvoice())->pay($userId, $cardId, $input);
            AuditLogger::log('pay', 'card_invoice', $resultado['payment_id'], [
                'card_account_id' => $cardId,
                'amount' => $resultado['amount'],
                'items' => $resultado['items'],
                'settled' => $resultado['settled'],
                'remaining' => $resultado['remaining'],
            ]);
            $mensagem = 'Pagamento de R$ ' . number_format($resultado['amount'], 2, ',', '.') . ' registrado.';
            $mensagem .= ' ' . $resultado['settled'] . ' compra(s) quitada(s)';
            if ($resultado['remaining'] > 0) {
                $mensagem .= '; ainda em aberto: R$ ' . number_format($resultado['remaining'], 2, ',', '.') . '.';
            } else {
                $mensagem .= '. Fatura zerada.';
            }
            \App\Core\Flash::set('success', $mensagem);
        } catch (Throwable $e) {
            Logger::warning('cartao.pagamento_falhou', [
                'user_id' => $userId, 'card_id' => $cardId, 'erro' => $e->getMessage(),
            ]);
            \App\Core\Flash::set('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível registrar o pagamento.');
        }

        $this->redirect('/cartoes/' . $cardId . '/fatura');
    }
}
