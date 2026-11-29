<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Models\Currency;
use App\Services\MarketCatalogService;
use App\Services\QuoteService;
use Throwable;

/**
 * Cotações e catálogo de ativos usados no cadastro de contas e investimentos.
 *
 * GET  /api/cotacoes               -> dólar, euro e criptos em real
 * GET  /api/investimentos?q=PETR4  -> busca de ativos (B3, cripto e renda fixa)
 * POST /cotacoes/atualizar         -> força nova coleta (botão da tela)
 * POST /investimentos/catalogo/sincronizar -> atualiza o catálogo pelas APIs
 */
class QuoteController extends Controller
{
    /** Cotação atual de tudo o que o sistema acompanha. */
    public function rates(): void
    {
        $servico = new QuoteService();
        $servico->ensureFresh();
        $cotacoes = $servico->cotacoes();

        $moedas = [];
        foreach ([Currency::USD, Currency::EUR] as $moeda) {
            $linha = $cotacoes[$moeda] ?? null;
            $moedas[$moeda] = [
                'label'  => Currency::label($moeda),
                'rate'   => $linha['rate'] ?? null,
                'source' => $linha['source'] ?? null,
                'at'     => $linha['fetched_at'] ?? null,
            ];
        }
        $cripto = [];
        foreach (array_keys(Currency::CRYPTO_SYMBOLS) as $simbolo) {
            $linha = $cotacoes[$simbolo] ?? null;
            if ($linha !== null) {
                $cripto[$simbolo] = [
                    'name'   => Currency::CRYPTO_SYMBOLS[$simbolo],
                    'rate'   => $linha['rate'],
                    'source' => $linha['source'],
                    'at'     => $linha['fetched_at'],
                ];
            }
        }

        $this->json([
            'updated_at' => $servico->lastUpdated(),
            'currencies' => $moedas,
            'crypto'     => $cripto,
        ]);
    }

    /**
     * Barra de cotações do topo: dólar, euro e USDT com a variação do dia.
     * A barra do topo chama este endpoint a cada 5 minutos, então ele renova
     * a cotação quando o cache passou de 5 minutos (TTL próprio, menor que os
     * 15 minutos usados pelas telas de conta e investimento).
     */
    public function ticker(): void
    {
        $servico = new QuoteService();
        try {
            $servico->ensureFresh(false, 300);
        } catch (Throwable $e) {
            // Sem internet: devolve a última cotação boa gravada.
        }

        $this->json([
            'updated_at' => $servico->lastUpdated(),
            'ttl'        => 300,
            'items'      => $servico->ticker(),
        ]);
    }

    /** Autocomplete de ativos para o campo "código do ativo". */
    public function search(): void
    {
        $termo = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
        try {
            $itens = (new MarketCatalogService())->search($termo, 12);
        } catch (Throwable $e) {
            $itens = [];
        }
        $this->json(['items' => $itens]);
    }

    /** Botão "Atualizar cotação": busca agora e volta para a tela de origem. */
    public function refresh(): void
    {
        try {
            $resultado = (new QuoteService())->refresh(true);
            $this->flash('success', $resultado['updated'] > 0
                ? 'Cotação atualizada (' . implode(', ', $resultado['providers']) . ').'
                : 'Nenhum provedor de cotação respondeu agora. Os valores anteriores foram mantidos.');
        } catch (Throwable $e) {
            $this->flash('error', 'Não foi possível atualizar a cotação agora.');
        }
        $this->voltar();
    }

    /** Botão "Atualizar catálogo": puxa B3 e cripto para a busca de ativos. */
    public function sync(): void
    {
        try {
            $resultado = (new MarketCatalogService())->sync();
            $mensagem = 'Catálogo atualizado: ' . $resultado['b3'] . ' ativos da B3 e '
                . $resultado['cripto'] . ' criptos.';
            if ($resultado['erros'] !== []) {
                $mensagem .= ' Atenção: ' . implode('; ', $resultado['erros']) . '.';
            }
            $this->flash($resultado['total'] > 0 ? 'success' : 'error', $mensagem);
        } catch (Throwable $e) {
            $this->flash('error', 'Não foi possível atualizar o catálogo agora.');
        }
        $this->voltar();
    }

    private function voltar(): void
    {
        $destino = (string) ($_POST['redirect'] ?? $_SERVER['HTTP_REFERER'] ?? '/contas');
        // Só aceita caminho interno: evita redirecionar para fora do sistema.
        if (!str_starts_with($destino, '/') || str_starts_with($destino, '//')) {
            $destino = '/contas';
        }
        $this->redirect($destino);
    }

    private function flash(string $tipo, string $mensagem): void
    {
        $_SESSION['flash'] = ['type' => $tipo, 'message' => $mensagem];
    }
}
