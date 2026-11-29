<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Diagnostics;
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
    public function ensureFresh(bool $force = false, ?int $ttl = null): void
    {
        $idade = $this->idadeColeta();
        $validade = $ttl ?? self::TTL;
        if (!$force && $idade !== null && $idade < $validade) {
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
        return $this->horarioLocal(max($datas));
    }

    /**
     * Cotações da barra do topo: dólar, euro e USDT com a variação do dia.
     * Não busca na internet — quem decide atualizar é quem chama ensureFresh().
     *
     * @return array<int,array{code:string,label:string,short:string,rate:float,change_pct:float,direction:string,at:?string}>
     */
    public function ticker(): array
    {
        $variacoes = $this->variacoes();
        $itens = [
            ['code' => 'USD', 'label' => 'Dólar', 'short' => 'US$'],
            ['code' => 'EUR', 'label' => 'Euro', 'short' => '€'],
            ['code' => 'USDT', 'label' => 'Tether', 'short' => 'USDT'],
        ];

        $saida = [];
        foreach ($itens as $item) {
            $linha = $variacoes[$item['code']] ?? null;
            $taxa = $linha !== null ? (float) $linha['rate'] : 0.0;
            $pct = $linha !== null ? (float) $linha['change_pct'] : 0.0;
            if ($taxa <= 0) {
                $pct = 0.0;
            }
            $saida[] = [
                'code'      => $item['code'],
                'label'     => $item['label'],
                'short'     => $item['short'],
                'rate'      => $taxa,
                'change_pct' => $pct,
                'direction' => $taxa <= 0 ? 'flat' : ($pct > 0.005 ? 'up' : ($pct < -0.005 ? 'down' : 'flat')),
                'at'        => $this->horarioLocal($linha['fetched_at'] ?? null),
            ];
        }
        return $saida;
    }

    /**
     * Linhas de exchange_rates com a variação do dia.
     * @return array<string,array{rate:float,change_pct:float,fetched_at:?string}>
     */
    private function variacoes(): array
    {
        $saida = [];
        try {
            $stmt = $this->pdo->query('SELECT base, rate, change_pct, fetched_at FROM exchange_rates');
            foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $linha) {
                $saida[strtoupper((string) $linha->base)] = [
                    'rate'       => (float) $linha->rate,
                    'change_pct' => (float) ($linha->change_pct ?? 0),
                    'fetched_at' => $linha->fetched_at,
                ];
            }
        } catch (Throwable $e) {
            // Sem a 0014 (coluna change_pct): a barra mostra a cotação sem seta.
            try {
                $stmt = $this->pdo->query('SELECT base, rate, fetched_at FROM exchange_rates');
                foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $linha) {
                    $saida[strtoupper((string) $linha->base)] = [
                        'rate'       => (float) $linha->rate,
                        'change_pct' => 0.0,
                        'fetched_at' => $linha->fetched_at,
                    ];
                }
            } catch (Throwable $e2) {
                return [];
            }
        }
        return $saida;
    }

    /** Quanto vale 1 unidade da moeda em reais, já formatado (ex.: R$ 5,56). */
    public function rateLabel(string $currency, ?string $symbol = null): string
    {
        $valor = $this->rate($currency, $symbol);
        return $valor > 0 ? 'R$ ' . number_format($valor, $valor < 1 ? 6 : 4, ',', '.') : 'sem cotação';
    }

    /**
     * Grava a cotação e calcula a variação do dia usada pelas setas da barra
     * do topo (migration 0014).
     *
     * A abertura é a primeira cotação do dia: se o registro é de hoje, ela é
     * mantida; se virou o dia (ou é a primeira gravação), a cotação atual vira
     * a abertura e a variação começa em zero — nada de inventar alta/baixa.
     */
    private function gravar(string $base, float $rate, string $source): void
    {
        $base = strtoupper($base);
        $codigo = Diagnostics::inicio('cotacao.gravar', ['base' => $base, 'rate' => $rate, 'source' => $source]);
        $abertura = $rate;
        $anterior = null;
        try {
            $stmt = $this->pdo->prepare(
                'SELECT rate, day_open_rate, day_open_date FROM exchange_rates
                  WHERE base = :base AND quote = :quote LIMIT 1'
            );
            $stmt->execute(['base' => $base, 'quote' => 'BRL']);
            $linha = $stmt->fetch(PDO::FETCH_OBJ);
            if ($linha) {
                $anterior = (float) $linha->rate;
                $mesmoDia = (string) ($linha->day_open_date ?? '') === date('Y-m-d');
                if ($mesmoDia && (float) $linha->day_open_rate > 0) {
                    $abertura = (float) $linha->day_open_rate;
                }
            }
        } catch (Throwable $e) {
            // Banco sem a 0014: a abertura fica igual à cotação atual.
            Diagnostics::falha('cotacao.leitura', $codigo, $e, ['base' => $base]);
        }

        $variacao = $abertura > 0 ? round((($rate - $abertura) / $abertura) * 100, 4) : 0.0;
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO exchange_rates
                    (base, quote, rate, source, day_open_rate, day_open_date, previous_rate, change_pct, fetched_at)
                 VALUES (:base, :quote, :rate, :source, :abertura, :dia, :anterior, :variacao, NOW())
                 ON DUPLICATE KEY UPDATE rate = VALUES(rate), source = VALUES(source),
                    day_open_rate = VALUES(day_open_rate), day_open_date = VALUES(day_open_date),
                    previous_rate = VALUES(previous_rate), change_pct = VALUES(change_pct),
                    fetched_at = NOW()'
            );
            $stmt->execute([
                'base' => $base, 'quote' => 'BRL', 'rate' => $rate, 'source' => $source,
                'abertura' => $abertura, 'dia' => date('Y-m-d'), 'anterior' => $anterior, 'variacao' => $variacao,
            ]);
        } catch (Throwable $e) {
            // Sem a tabela (0012) ou sem as colunas novas (0014): grava no
            // formato antigo para não perder a cotação e deixa o registro.
            Diagnostics::falha('cotacao.gravar', $codigo, $e, ['base' => $base, 'fallback' => 'formato_antigo']);
            try {
                $this->pdo->prepare(
                    'INSERT INTO exchange_rates (base, quote, rate, source, fetched_at)
                     VALUES (:base, :quote, :rate, :source, NOW())
                     ON DUPLICATE KEY UPDATE rate = VALUES(rate), source = VALUES(source), fetched_at = NOW()'
                )->execute(['base' => $base, 'quote' => 'BRL', 'rate' => $rate, 'source' => $source]);
            } catch (Throwable $e2) {
                Diagnostics::falha('cotacao.gravar', $codigo, $e2, ['base' => $base, 'fallback' => 'sem_tabela']);
            }
        }
        Diagnostics::sucesso('cotacao.gravar', $codigo, ['base' => $base, 'variacao' => $variacao]);
    }

    private function precisa(string $base): bool
    {
        $cotacoes = $this->cotacoes();
        $linha = $cotacoes[strtoupper($base)] ?? null;
        if ($linha === null || $linha['rate'] <= 0) {
            return true;
        }
        $idade = $this->idadeColeta(strtoupper($base));
        return $idade === null || $idade > 3600;
    }

    /**
     * Segundos desde a última coleta, medidos dentro do banco.
     *
     * A conta é feita com TIMESTAMPDIFF(NOW(), fetched_at) porque o MySQL guarda
     * os horários no fuso do servidor e o PHP roda em America/Sao_Paulo: comparar
     * time() do PHP com a string do banco dava diferença negativa de 3 horas e a
     * cotação parecia "sempre nova" (o TTL nunca vencia).
     */
    private function idadeColeta(?string $base = null): ?int
    {
        try {
            if ($base === null) {
                $sql = 'SELECT TIMESTAMPDIFF(SECOND, MAX(fetched_at), NOW()) FROM exchange_rates';
                $valor = $this->pdo->query($sql)->fetchColumn();
            } else {
                $stmt = $this->pdo->prepare('SELECT TIMESTAMPDIFF(SECOND, MAX(fetched_at), NOW())
                    FROM exchange_rates WHERE base = :base');
                $stmt->execute(['base' => $base]);
                $valor = $stmt->fetchColumn();
            }
            return $valor === null || $valor === false ? null : max(0, (int) $valor);
        } catch (Throwable $e) {
            return null;
        }
    }

    private function ultimaColeta(): ?int
    {
        $idade = $this->idadeColeta();
        return $idade === null ? null : time() - $idade;
    }

    /**
     * Converte um horário gravado pelo MySQL para o fuso da aplicação, em ISO-8601.
     *
     * O banco grava NOW() no fuso do servidor (normalmente UTC) e o PHP roda em
     * America/Sao_Paulo. Sem converter, a barra mostrava "atualizado 19:09" às
     * 16:09 da tarde.
     */
    private function horarioLocal(?string $doBanco): ?string
    {
        if ($doBanco === null || $doBanco === '') {
            return null;
        }
        try {
            $deslocamento = (int) $this->pdo->query(
                'SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())'
            )->fetchColumn();
        } catch (Throwable $e) {
            $deslocamento = 0;
        }
        $instante = strtotime($doBanco . ' UTC');
        if ($instante === false) {
            return null;
        }
        return date('Y-m-d\TH:i:sP', $instante - $deslocamento);
    }
}
