<?php
namespace App\Services;

use App\Core\Database;
use App\Support\HttpClient;
use PDO;
use Throwable;

/**
 * Catálogo de ativos para o cadastro de investimento.
 *
 * Junta três fontes públicas, sem chave de API:
 *  - B3 (ações, FIIs e ETFs) pela brapi.dev;
 *  - cripto pela CoinGecko;
 *  - renda fixa e moedas por uma semente local (CDB, LCI, Tesouro…).
 *
 * A busca sempre começa no banco (rápido e funciona offline) e só consulta a
 * internet quando o termo não está catalogado.
 */
class MarketCatalogService
{
    private PDO $pdo;
    private string $cacheDir;

    public function __construct()
    {
        $this->pdo = Database::getInstance();
        $this->cacheDir = dirname(__DIR__, 2) . '/storage/cache';
    }

    /**
     * Ativos mais relevantes para o autocomplete do formulário.
     * @return array<int,object>
     */
    public function popular(int $limite = 80): array
    {
        try {
            $stmt = $this->pdo->prepare(
                "SELECT symbol, name, market FROM investment_catalog
                 WHERE market IN ('renda_fixa','tesouro','moeda','crypto')
                 ORDER BY FIELD(market, 'renda_fixa', 'tesouro', 'crypto', 'moeda'), name ASC LIMIT :limite"
            );
            $stmt->bindValue(':limite', max(10, $limite), PDO::PARAM_INT);
            $stmt->execute();
            $linhas = $stmt->fetchAll();
        } catch (Throwable) {
            return [];
        }
        return $linhas ?: [];
    }

    /**
     * Sincroniza o catálogo com as APIs (B3 + cripto).
     * @return array{b3:int,cripto:int,total:int,erros:array<int,string>}
     */
    public function sync(): array
    {
        $b3 = 0;
        $cripto = 0;
        $erros = [];

        $lista = HttpClient::getJson('https://brapi.dev/api/quote/list?limit=500&sortBy=market_cap_basic', 20);
        $acoes = is_array($lista['stocks'] ?? null) ? $lista['stocks'] : [];
        foreach ($acoes as $ativo) {
            $simbolo = strtoupper(trim((string) ($ativo['stock'] ?? '')));
            $nome = trim((string) ($ativo['name'] ?? $simbolo));
            if ($simbolo === '') {
                continue;
            }
            $tipo = str_ends_with($simbolo, '11') ? 'fii' : 'acao';
            if (str_contains($nome, 'ETF') || in_array($simbolo, ['BOVA11', 'IVVB11', 'SMAL11', 'HASH11'], true)) {
                $tipo = 'etf';
            }
            $this->gravar($simbolo, $nome !== '' ? $nome : $simbolo, 'b3', $tipo, 'BRL', 'brapi');
            $b3++;
        }
        if ($b3 === 0) {
            $erros[] = 'B3 (brapi) não respondeu';
        }

        $mercado = HttpClient::getJson(
            'https://api.coingecko.com/api/v3/coins/markets?vs_currency=brl&order=market_cap_desc&per_page=250&page=1',
            20
        );
        if (is_array($mercado)) {
            foreach ($mercado as $moeda) {
                $simbolo = strtoupper(trim((string) ($moeda['symbol'] ?? '')));
                $nome = trim((string) ($moeda['name'] ?? $simbolo));
                if ($simbolo === '') {
                    continue;
                }
                $this->gravar($simbolo, $nome, 'crypto', 'cripto', 'CRYPTO', 'CoinGecko');
                $cripto++;
            }
        }
        if ($cripto === 0) {
            $erros[] = 'CoinGecko não respondeu';
        }

        $this->guardarCache('catalogo_sync.json', ['quando' => date('c'), 'b3' => $b3, 'cripto' => $cripto]);

        return ['b3' => $b3, 'cripto' => $cripto, 'total' => $b3 + $cripto, 'erros' => $erros];
    }

    /**
     * Busca ativos por nome ou código.
     * @return array<int,array{symbol:string,name:string,market:string,kind:?string,currency:string,source:?string}>
     */
    public function search(string $termo, int $limite = 12): array
    {
        $termo = trim($termo);
        $resultados = $this->buscarLocal($termo, $limite);
        if (count($resultados) >= $limite || $termo === '') {
            return $resultados;
        }

        // Complementa com a lista de códigos da B3 (cache de 1 dia).
        $disponiveis = $this->codigosB3();
        $termoUpper = strtoupper($termo);
        $faltando = $limite - count($resultados);
        foreach ($disponiveis as $codigo) {
            if ($faltando <= 0) {
                break;
            }
            if (str_starts_with($codigo, $termoUpper) && !$this->jaListado($resultados, $codigo)) {
                $resultados[] = [
                    'symbol' => $codigo, 'name' => $codigo, 'market' => 'b3',
                    'kind' => str_ends_with($codigo, '11') ? 'fii' : 'acao',
                    'currency' => 'BRL', 'source' => 'brapi',
                ];
                $faltando--;
            }
        }
        return $resultados;
    }

    /**
     * Preço atual de um ativo em reais.
     * @return array{price:float,source:string,at:?string}|null
     */
    public function price(string $symbol, string $market = 'b3'): ?array
    {
        $symbol = strtoupper(trim($symbol));
        if ($symbol === '') {
            return null;
        }
        if ($market === 'crypto') {
            $id = strtolower($symbol);
            $mapa = [
                'BTC' => 'bitcoin', 'ETH' => 'ethereum', 'SOL' => 'solana', 'XRP' => 'ripple',
                'USDT' => 'tether', 'USDC' => 'usd-coin', 'BNB' => 'binancecoin', 'ADA' => 'cardano',
                'DOGE' => 'dogecoin', 'LTC' => 'litecoin', 'BCH' => 'bitcoin-cash',
                'AVAX' => 'avalanche-2', 'DOT' => 'polkadot', 'LINK' => 'chainlink',
            ];
            $id = $mapa[$symbol] ?? $id;
            $dados = HttpClient::getJson("https://api.coingecko.com/api/v3/simple/price?ids={$id}&vs_currencies=brl", 10);
            $preco = (float) ($dados[$id]['brl'] ?? 0);
            return $preco > 0 ? ['price' => $preco, 'source' => 'CoinGecko', 'at' => date('c')] : null;
        }

        $dados = HttpClient::getJson("https://brapi.dev/api/quote/{$symbol}", 10);
        $preco = (float) ($dados['results'][0]['regularMarketPrice'] ?? 0);
        return $preco > 0
            ? ['price' => $preco, 'source' => 'brapi', 'at' => (string) ($dados['results'][0]['regularMarketTime'] ?? date('c'))]
            : null;
    }

    /** @return array<int,array{symbol:string,name:string,market:string,kind:?string,currency:string,source:?string}> */
    private function buscarLocal(string $termo, int $limite): array
    {
        try {
            $sql = 'SELECT symbol, name, market, kind, currency, source FROM investment_catalog';
            $params = [];
            if ($termo !== '') {
                // Parâmetros com nomes diferentes: o PDO não aceita o mesmo
                // marcador repetido quando a emulação de prepares está off.
                $sql .= ' WHERE (symbol LIKE :termo_simbolo OR name LIKE :termo_nome)';
                $params['termo_simbolo'] = '%' . $termo . '%';
                $params['termo_nome'] = '%' . $termo . '%';
            }
            $sql .= ' ORDER BY CASE WHEN symbol LIKE :inicio THEN 0 ELSE 1 END, LENGTH(symbol), symbol LIMIT ' . max(1, min(50, $limite));
            $params['inicio'] = $termo . '%';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return array_map(static fn(array $linha): array => [
                'symbol'   => (string) $linha['symbol'],
                'name'     => (string) $linha['name'],
                'market'   => (string) $linha['market'],
                'kind'     => $linha['kind'] !== null ? (string) $linha['kind'] : null,
                'currency' => (string) $linha['currency'],
                'source'   => $linha['source'] !== null ? (string) $linha['source'] : null,
            ], $stmt->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return array<int,string> */
    private function codigosB3(): array
    {
        $cache = $this->lerCache('b3_codigos.json');
        if (is_array($cache['codigos'] ?? null) && (time() - (int) ($cache['quando'] ?? 0)) < 86400) {
            return array_map('strval', $cache['codigos']);
        }
        $dados = HttpClient::getJson('https://brapi.dev/api/available', 15);
        $codigos = is_array($dados['stocks'] ?? null) ? array_values(array_map('strval', $dados['stocks'])) : [];
        if ($codigos !== []) {
            $this->guardarCache('b3_codigos.json', ['quando' => time(), 'codigos' => $codigos]);
        }
        return $codigos;
    }

    private function gravar(string $symbol, string $name, string $market, string $kind, string $currency, string $source): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO investment_catalog (symbol, name, market, kind, currency, source)
                 VALUES (:symbol, :name, :market, :kind, :currency, :source)
                 ON DUPLICATE KEY UPDATE name = VALUES(name), kind = VALUES(kind), currency = VALUES(currency), source = VALUES(source)'
            );
            $stmt->execute([
                'symbol' => $symbol, 'name' => $name, 'market' => $market,
                'kind' => $kind, 'currency' => $currency, 'source' => $source,
            ]);
        } catch (Throwable $e) {
            // Sem a tabela do catálogo: a busca continua funcionando pelo que já existe.
        }
    }

    /** @param array<int,array{symbol:string}> $lista */
    private function jaListado(array $lista, string $symbol): bool
    {
        foreach ($lista as $item) {
            if (($item['symbol'] ?? '') === $symbol) {
                return true;
            }
        }
        return false;
    }

    private function guardarCache(string $arquivo, array $dados): void
    {
        try {
            if (!is_dir($this->cacheDir)) {
                @mkdir($this->cacheDir, 0775, true);
            }
            @file_put_contents($this->cacheDir . '/' . $arquivo, json_encode($dados, JSON_UNESCAPED_UNICODE));
        } catch (Throwable $e) {
            // cache é opcional
        }
    }

    /** @return array<string,mixed> */
    private function lerCache(string $arquivo): array
    {
        $caminho = $this->cacheDir . '/' . $arquivo;
        if (!is_file($caminho)) {
            return [];
        }
        $json = json_decode((string) @file_get_contents($caminho), true);
        return is_array($json) ? $json : [];
    }
}
