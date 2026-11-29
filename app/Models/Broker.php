<?php
namespace App\Models;

/**
 * Corretoras e casas de investimento conhecidas.
 *
 * A lista é uma sugestão (datalist): o campo aceita qualquer nome digitado,
 * porque o usuário pode usar uma corretora pequena ou uma que ainda não
 * esteja aqui. O grupo "fora do Brasil" alimenta a marcação de investimento
 * no exterior.
 */
class Broker
{
    /** Corretoras e bancos de investimento no Brasil. */
    public const DOMESTIC = [
        'XP Investimentos', 'Rico', 'Clear Corretora', 'BTG Pactual', 'NuInvest (Nubank)',
        'Inter Invest', 'Itaú Corretora', 'Bradesco Corretora', 'Santander Corretora',
        'Caixa Corretora', 'Banco do Brasil Investimentos', 'Genial Investimentos',
        'Terra Investimentos', 'Guide Investimentos', 'Ativa Investimentos', 'Órama',
        'Warren', 'Magnetis', 'Easynvest (Nubank)', 'Modalmais', 'Toro Investimentos',
        'Avenue (Brasil)', 'PicPay Investimentos', 'Mercado Pago Investimentos',
    ];

    /** Corretoras e plataformas fora do Brasil. */
    public const FOREIGN = [
        'Nomad', 'Avenue', 'Charles Schwab', 'Interactive Brokers', 'Fidelity',
        'Vanguard', 'TD Ameritrade', 'E*TRADE', 'Wise', 'Revolut', 'eToro',
        'DEGIRO', 'Trading 212', 'XTB',
    ];

    /** Exchanges de cripto. */
    public const CRYPTO = [
        'Binance', 'Coinbase', 'Kraken', 'Mercado Bitcoin', 'Bitso', 'Foxbit',
        'NovaDAX', 'OKX', 'Bybit', 'KuCoin', 'Crypto.com', 'Ripio',
    ];

    /** @return array<int,string> */
    public static function all(): array
    {
        $todos = array_merge(self::DOMESTIC, self::FOREIGN, self::CRYPTO);
        $todos = array_values(array_unique($todos));
        sort($todos, SORT_NATURAL | SORT_FLAG_CASE);
        return $todos;
    }

    /** A corretora é internacional? Usado para sugerir "investimento fora". */
    public static function isForeign(string $nome): bool
    {
        foreach (self::FOREIGN as $corretora) {
            if (strcasecmp($corretora, trim($nome)) === 0) {
                return true;
            }
        }
        return false;
    }

    /** A corretora é exchange de cripto? */
    public static function isCrypto(string $nome): bool
    {
        foreach (self::CRYPTO as $corretora) {
            if (strcasecmp($corretora, trim($nome)) === 0) {
                return true;
            }
        }
        return false;
    }
}
