<?php
namespace App\Services;

use App\Core\Database;
use App\Models\Currency;
use App\Support\HttpClient;
use PDO;
use Throwable;

/**
 * Cotação do dólar, do euro e das criptos em real.
 *
 * A regra é a mesma do CEP: tenta um provedor, se falhar tenta o próximo e,
 * se todos falharem, usa a última cotação boa que está no banco (nunca
 * inventa número). O resultado fica em `exchange_rates`, com a data da
 * coleta, e é reaproveitado por 15 minutos.
 */
class QuoteService
{
    /** Quanto tempo a cotação vale antes de buscar de novo (segundos). */
    public const TTL = 900;

    /**
     * Pares do provedor principal, em grupos.
     *
     * A AwesomeAPI devolve 404 para a consulta inteira quando um par não
     * existe (USDC, por exemplo), então separamos moeda de cripto: se um
     * grupo falhar, o outro continua e a CoinGecko cobre o que faltar.
     */
    private const AWESOME_GROUPS = [
        ['USD-BRL', 'EUR-BRL', 'GBP-BRL'],
        ['BTC-BRL', 'ETH-BRL', 'SOL-BRL', 'XRP-BRL', 'USDT-BRL', 'DOGE-BRL', 'LTC-BRL',
         'BCH-BRL', 'ADA-BRL', 'DOT-BRL', 'LINK-BRL'],
    ];

    /** Cripto => id usado no CoinGecko (fallback). */
    private const COINGECKO_IDS = [
        'BTC' => 'bitcoin', 'ETH' => 'ethereum', 'SOL' => 'solana', 'XRP' => 'ripple',
        'USDT' => 'tether', 'USDC' => 'usd-coin', 'BNB' => 'binancecoin', 'ADA' => 'cardano',
        'DOGE' => 'dogecoin', 'LTC' => 'litecoin', 'BCH' => 'bitcoin-cash', 'AVAX' => 'avalanche-2',
        'DOT' => 'polkadot', 'LINK' => 'chainlink', 'MATIC' => 'matic-network',
    ];

    private PDO $pdo;

    /** @var array<string,array{rate:float,source:?string,fetched_at:?string}>|null */
    private ?array $memoria = null;

    public function __construct()
    {
        $this->pdo = Database::getInstance();
    }

    /**
     * Garante que existe cotação recente. Chamado nas telas que mostram
     * valores em outra moeda (contas, investimentos e painel).
     */
    public function ensureFresh(bool $force = false): void
    {
        $ultima = $this->ultimaColeta();
        if (!$force && $ultima !== null && (time() - $ultima) < self::TTL) {
            return;
        }
        try {
            $this->refresh($force);
        } catch (Throwable $e) {
            // Sem internet ou API fora do ar: segue com a última cotação.
        }
    }

    /**
     * Busca as cotações nos provedores e grava o que conseguir.
     * @return array{updated:int,providers:array<int,string>}
     */
    public function refresh(bool $force = false): array
    {
        $gravadas = 0;
        $provedores = [];

        // 1) AwesomeAPI: dólar, euro, libra e as principais criptos.
        foreach (self::AWESOME_GROUPS as $grupo) {
            $dados = HttpClient::getJson(
                'https://economia.awesomeapi.com.br/last/' . implode(',', $grupo),
                12
            );
            if (!is_array($dados)) {
                continue;
            }
            foreach ($dados as $chave => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $moeda = strtoupper((string) ($item['code'] ?? substr((string) $chave, 0, -3)));
                $valor = (float) ($item['bid'] ?? 0);
                if ($moeda !== '' && $valor > 0) {
                    $this->gravar($moeda, $valor, 'AwesomeAPI');
                    $gravadas++;
                }
            }
        }
        if ($gravadas > 0) {
            $provedores[] = 'AwesomeAPI';
        }

        // 2) Faltou dólar ou euro? open.er-api (sem chave, atualiza 1x por dia).
        if ($this->precisa(Currency::USD) || $this->precisa(Currency::EUR)) {
            $er = HttpClient::getJson('https://open.er-api.com/v6/latest/USD', 12);
            $rates = is_array($er['rates'] ?? null) ? $er['rates'] : [];
            $brl = (float) ($rates['BRL'] ?? 0);
            if ($brl > 0) {
                $this->gravar('USD', $brl, 'open.er-api');
                $gravadas++;
                $eur = (float) ($rates['EUR'] ?? 0);
                if ($eur > 0) {
                    $this->gravar('EUR', $brl / $eur, 'open.er-api');
                    $gravadas++;
                }
                $provedores[] = 'open.er-api';
            }
        }

        // 3) Cripto que faltou: CoinGecko em real.
        $faltando = [];
        foreach (array_keys(Currency::CRYPTO_SYMBOLS) as $simbolo) {
            if ($this->precisa($simbolo)) {
                $faltando[$simbolo] = self::COINGECKO_IDS[$simbolo] ?? null;
            }
        }
        $faltando = array_filter($faltando);
        if ($faltando !== []) {
            $url = 'https://api.coingecko.com/api/v3/simple/price?ids=' . implode(',', $faltando)
                 . '&vs_currencies=brl';
            $cg = HttpClient::getJson($url, 12);
            if (is_array($cg)) {
                $porId = array_flip($faltando);
                foreach ($cg as $id => $precos) {
                    $simbolo = $porId[$id] ?? null;
                    $valor = (float) ($precos['brl'] ?? 0);
                    if ($simbolo !== null && $valor > 0) {
                        $this->gravar((string) $simbolo, $valor, 'CoinGecko');
                        $gravadas++;
                    }
                }
                if ($gravadas > 0) {
                    $provedores[] = 'CoinGecko';
                }
            }
        }

        $this->memoria = null;
        return ['updated' => $gravadas, 'providers' => array_values(array_unique($provedores))];
    }

    /** Cotação em reais de uma moeda (ou de uma cripto, pelo símbolo). */
    public function rate(string $currency, ?string $symbol = null): float
    {
        // "BTC" e "ETH" chegam direto pelo código da cripto.
        $cripto = Currency::cryptoSymbol($currency) ?? Currency::cryptoSymbol($symbol);
        if ($cripto !== null) {
            $base = $cripto;
        } else {
            $moeda = Currency::normalize($currency);
            if ($moeda === Currency::BRL) {
                return 1.0;
            }
            $base = $moeda === Currency::CRYPTO ? 'BTC' : $moeda;
        }

        $cotacoes = $this->cotacoes();
        if (!isset($cotacoes[$base])) {
            $this->ensureFresh(true);
            $cotacoes = $this->cotacoes();
        }
        return (float) ($cotacoes[$base]['rate'] ?? 0.0);
    }

    /** Converte um valor entre moedas usando o real como ponte. */
    public function convert(float $amount, string $from, string $to = Currency::BRL, ?string $symbol = null): float
    {
        $origem = Currency::cryptoSymbol($from) ?? Currency::normalize($from);
        $destino = Currency::cryptoSymbol($to) ?? Currency::normalize($to);
        if ($origem === $destino) {
            return $amount;
        }
        $de = $this->rate($origem, $symbol);
        if ($de <= 0) {
            return 0.0;
        }
        $para = $this->rate($destino, $origem === Currency::CRYPTO ? $symbol : null);
        if ($para <= 0) {
            return 0.0;
        }
        return round($amount * $de / $para, 2);
    }

    /**
     * Cotações em memória (base => rate/source/fetched_at).
     * @return array<string,array{rate:float,source:?string,fetched_at:?string}>
     */
    public function cotacoes(): array
    {
        if ($this->memoria !== null) {
            return $this->memoria;
        }
        $this->memoria = [];
        try {
            $stmt = $this->pdo->query('SELECT base, rate, source, fetched_at FROM exchange_rates');
            foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $linha) {
                $this->memoria[(string) $linha->base] = [
                    'rate'       => (float) $linha->rate,
                    'source'     => $linha->source,
                    'fetched_at' => $linha->fetched_at,
                ];
            }
        } catch (Throwable $e) {
            // Banco sem a 0012: segue vazio e a tela avisa que falta cotação.
        }
        return $this->memoria;
    }

    /** Data/hora da coleta mais recente (para mostrar na tela). */
    public function lastUpdated(): ?string
    {
        $cotacoes = $this->cotacoes();
        $datas = array_filter(array_map(static fn(array $c): ?string => $c['fetched_at'], $cotacoes));
        if ($datas === []) {
            return null;
        }
        return max($datas);
    }

    /** Quanto vale 1 unidade da moeda em reais, já formatado (ex.: R$ 5,56). */
    public function rateLabel(string $currency, ?string $symbol = null): string
    {
        $valor = $this->rate($currency, $symbol);
        return $valor > 0 ? 'R$ ' . number_format($valor, $valor < 1 ? 6 : 4, ',', '.') : 'sem cotação';
    }

    private function gravar(string $base, float $rate, string $source): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO exchange_rates (base, quote, rate, source, fetched_at)
                 VALUES (:base, :quote, :rate, :source, NOW())
                 ON DUPLICATE KEY UPDATE rate = VALUES(rate), source = VALUES(source), fetched_at = NOW()'
            );
            $stmt->execute(['base' => strtoupper($base), 'quote' => 'BRL', 'rate' => $rate, 'source' => $source]);
        } catch (Throwable $e) {
            // Sem a tabela (0012 pendente) não há onde gravar: ignora.
        }
    }

    private function precisa(string $base): bool
    {
        $cotacoes = $this->cotacoes();
        $linha = $cotacoes[strtoupper($base)] ?? null;
        if ($linha === null || $linha['rate'] <= 0) {
            return true;
        }
        $quando = $linha['fetched_at'] ? strtotime((string) $linha['fetched_at']) : 0;
        return $quando === 0 || (time() - $quando) > 3600;
    }

    private function ultimaColeta(): ?int
    {
        try {
            $valor = $this->pdo->query('SELECT MAX(fetched_at) FROM exchange_rates')->fetchColumn();
            return $valor ? (int) strtotime((string) $valor) : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}
