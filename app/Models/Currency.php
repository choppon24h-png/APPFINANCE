<?php
namespace App\Models;

/**
 * Moedas aceitas nas contas de investimento.
 *
 * BRL é a moeda do sistema (tudo que é saldo, lançamento e relatório está em
 * real). USD, EUR e CRYPTO são moedas de acompanhamento: o valor original é
 * guardado e convertido para real pela cotação do dia.
 */
class Currency
{
    public const BRL = 'BRL';
    public const USD = 'USD';
    public const EUR = 'EUR';
    public const CRYPTO = 'CRYPTO';

    /** Moeda => rótulo do seletor. */
    public const LABELS = [
        'BRL'    => 'Real (R$)',
        'USD'    => 'Dólar americano (US$)',
        'EUR'    => 'Euro (€)',
        'CRYPTO' => 'Cripto',
    ];

    /** Moeda => símbolo mostrado antes do valor. */
    public const SYMBOLS = [
        'BRL'    => 'R$',
        'USD'    => 'US$',
        'EUR'    => '€',
        'CRYPTO' => '₿',
    ];

    /** Criptos que a API de cotação acompanha (AwesomeAPI / CoinGecko). */
    public const CRYPTO_SYMBOLS = [
        'BTC'  => 'Bitcoin',
        'ETH'  => 'Ethereum',
        'SOL'  => 'Solana',
        'XRP'  => 'XRP',
        'USDT' => 'Tether',
        'USDC' => 'USD Coin',
        'BNB'  => 'BNB',
        'ADA'  => 'Cardano',
        'DOGE' => 'Dogecoin',
        'LTC'  => 'Litecoin',
        'BCH'  => 'Bitcoin Cash',
        'AVAX' => 'Avalanche',
        'DOT'  => 'Polkadot',
        'LINK' => 'Chainlink',
        'MATIC'=> 'Polygon',
    ];

    /** Moedas que precisam de cotação (todas menos o real). */
    public static function needsQuote(string $currency): bool
    {
        return $currency !== '' && $currency !== self::BRL;
    }

    public static function isCrypto(string $currency): bool
    {
        return $currency === self::CRYPTO;
    }

    public static function label(?string $currency): string
    {
        return self::LABELS[self::normalize($currency)] ?? 'Real (R$)';
    }

    public static function symbol(?string $currency): string
    {
        return self::SYMBOLS[self::normalize($currency)] ?? 'R$';
    }

    /** Normaliza o que veio do formulário (usd, Dólar, crypto…). */
    public static function normalize(?string $currency): string
    {
        $valor = strtoupper(trim((string) $currency));
        $valor = match ($valor) {
            '', 'BRL', 'REAL', 'R$'       => self::BRL,
            'USD', 'US$', 'DOLAR', 'DÓLAR' => self::USD,
            'EUR', '€', 'EURO'            => self::EUR,
            'CRYPTO', 'CRIPTO', 'COIN'    => self::CRYPTO,
            default                       => self::BRL,
        };
        return $valor;
    }

    /** Código da cripto (BTC, ETH…) a partir do que o usuário digitou. */
    public static function cryptoSymbol(?string $symbol): ?string
    {
        $valor = strtoupper(trim((string) $symbol));
        $valor = preg_replace('/[^A-Z0-9]/', '', $valor) ?? '';
        if ($valor === '') {
            return null;
        }
        return isset(self::CRYPTO_SYMBOLS[$valor]) ? $valor : null;
    }
}
