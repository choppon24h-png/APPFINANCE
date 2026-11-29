<?php
namespace App\Support;

/**
 * Segundo fator TOTP (RFC 6238) sem dependência externa.
 *
 * Compatível com Google Authenticator, Microsoft Authenticator, Authy,
 * 1Password e Bitwarden: o segredo é base32 e o código tem 6 dígitos
 * com janela de 30 segundos.
 */
class Totp
{
    private const ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const DIGITOS = 6;
    private const PERIODO = 30;

    /** Gera um segredo novo (20 bytes em base32, padrão do Google Authenticator). */
    public static function gerarSegredo(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    /** Código válido para um instante (usado no login e nos testes). */
    public static function codigo(string $segredo, ?int $timestamp = null): string
    {
        $chave = self::base32Decode($segredo);
        if ($chave === '') {
            return '';
        }
        $contador = intdiv($timestamp ?? time(), self::PERIODO);
        $binario = pack('N*', 0) . pack('N*', $contador);
        $hash = hash_hmac('sha1', $binario, $chave, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $parte = substr($hash, $offset, 4);
        $valor = unpack('N', $parte)[1] & 0x7FFFFFFF;
        return str_pad((string) ($valor % (10 ** self::DIGITOS)), self::DIGITOS, '0', STR_PAD_LEFT);
    }

    /**
     * Confere o código digitado aceitando um período de tolerância
     * (relógio do celular alguns segundos adiantado/atrasado).
     */
    public static function validar(string $segredo, string $codigo, int $janela = 1, ?int $timestamp = null): bool
    {
        $codigo = preg_replace('/\D/', '', $codigo) ?? '';
        if (strlen($codigo) !== self::DIGITOS || $segredo === '') {
            return false;
        }
        $agora = $timestamp ?? time();
        for ($i = -$janela; $i <= $janela; $i++) {
            if (hash_equals(self::codigo($segredo, $agora + ($i * self::PERIODO)), $codigo)) {
                return true;
            }
        }
        return false;
    }

    /** URI para o aplicativo autenticador (também serve para gerar o QR). */
    public static function uri(string $segredo, string $conta, string $emissor = 'SOMASE'): string
    {
        $label = rawurlencode($emissor . ':' . $conta);
        return 'otpauth://totp/' . $label . '?secret=' . $segredo
            . '&issuer=' . rawurlencode($emissor) . '&algorithm=SHA1&digits=' . self::DIGITOS
            . '&period=' . self::PERIODO;
    }

    /** Mostra o segredo em grupos de 4 para digitação manual. */
    public static function formatar(string $segredo): string
    {
        return trim(chunk_split($segredo, 4, ' '));
    }

    private static function base32Encode(string $dados): string
    {
        $bits = '';
        foreach (str_split($dados) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $saida = '';
        foreach (str_split($bits, 5) as $bloco) {
            $saida .= self::ALFABETO[bindec(str_pad($bloco, 5, '0', STR_PAD_RIGHT))];
        }
        return $saida;
    }

    private static function base32Decode(string $texto): string
    {
        $texto = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $texto) ?? '');
        if ($texto === '') {
            return '';
        }
        $bits = '';
        foreach (str_split($texto) as $char) {
            $pos = strpos(self::ALFABETO, $char);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $saida = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $saida .= chr(bindec($byte));
            }
        }
        return $saida;
    }
}
