<?php
namespace App\Services\Ai;

/**
 * Guarda e devolve as chaves de API dos provedores de IA.
 *
 * AES-256-GCM com chave derivada de APP_SECRET (hash('sha256', secret, true)).
 * O formato guardado é "v1:base64(iv|tag|ciphertext)" — o prefixo permite
 * trocar o algoritmo no futuro sem quebrar o que já está gravado.
 *
 * Nada aqui escreve em log, auditoria ou HTML: a chave em claro só existe
 * na memória, no momento da chamada ao provedor.
 */
class KeyVault
{
    private const PREFIXO = 'v1:';
    private const CIFRA = 'aes-256-gcm';

    public static function disponivel(): bool
    {
        $segredo = self::segredo();
        return $segredo !== '' && function_exists('openssl_encrypt');
    }

    public static function criptografar(?string $texto): ?string
    {
        $texto = trim((string) $texto);
        if ($texto === '' || !self::disponivel()) {
            return null;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cifrado = openssl_encrypt($texto, self::CIFRA, self::chave(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cifrado === false) {
            return null;
        }
        return self::PREFIXO . base64_encode($iv . $tag . $cifrado);
    }

    public static function descriptografar(?string $guardado): ?string
    {
        $guardado = (string) $guardado;
        if ($guardado === '' || !str_starts_with($guardado, self::PREFIXO) || !self::disponivel()) {
            return null;
        }
        $bruto = base64_decode(substr($guardado, strlen(self::PREFIXO)), true);
        if ($bruto === false || strlen($bruto) <= 28) {
            return null;
        }
        $iv = substr($bruto, 0, 12);
        $tag = substr($bruto, 12, 16);
        $cifrado = substr($bruto, 28);
        $texto = openssl_decrypt($cifrado, self::CIFRA, self::chave(), OPENSSL_RAW_DATA, $iv, $tag);
        return $texto === false ? null : $texto;
    }

    /**
     * Mostra só o suficiente para o dono reconhecer a chave:
     * "sk-a…9f2c". Nunca devolve a chave inteira.
     */
    public static function mascarar(?string $chave): string
    {
        $chave = trim((string) $chave);
        if ($chave === '') {
            return '';
        }
        $tamanho = strlen($chave);
        if ($tamanho <= 8) {
            return str_repeat('•', max(4, $tamanho));
        }
        return substr($chave, 0, 4) . '…' . substr($chave, -4);
    }

    /** Máscara a partir do que está guardado (sem descriptografar). */
    public static function mascararGuardada(?string $guardado, ?string $dica = null): string
    {
        if (!empty($dica)) {
            return (string) $dica;
        }
        $claro = self::descriptografar($guardado);
        return $claro === null ? '' : self::mascarar($claro);
    }

    private static function chave(): string
    {
        return hash('sha256', self::segredo(), true);
    }

    private static function segredo(): string
    {
        $segredo = (string) ($_ENV['APP_SECRET'] ?? getenv('APP_SECRET') ?: '');
        return trim($segredo);
    }
}
