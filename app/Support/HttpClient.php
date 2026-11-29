<?php
namespace App\Support;

use Throwable;

/**
 * GET em APIs públicas sem dependência externa.
 *
 * Usa cURL quando existe e cai para file_get_contents. Nunca lança exceção:
 * devolve null e deixa o serviço tentar o próximo provedor (as cotações têm
 * fallback, como o CEP).
 */
class HttpClient
{
    /** @var array<string,string> */
    private static array $cache = [];

    public static function get(string $url, int $timeout = 12): ?string
    {
        $chave = $url;
        if (isset(self::$cache[$chave])) {
            return self::$cache[$chave];
        }
        $corpo = self::baixar($url, $timeout);
        if ($corpo !== null) {
            self::$cache[$chave] = $corpo;
        }
        return $corpo;
    }

    /** @return array<string,mixed>|null */
    public static function getJson(string $url, int $timeout = 12): ?array
    {
        $corpo = self::get($url, $timeout);
        if ($corpo === null || trim($corpo) === '') {
            return null;
        }
        $json = json_decode($corpo, true);
        return is_array($json) ? $json : null;
    }

    private static function baixar(string $url, int $timeout): ?string
    {
        try {
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS      => 3,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_TIMEOUT        => $timeout,
                    CURLOPT_USERAGENT      => 'SOMASE/1.0 (+https://finance.minasbyte.com)',
                    CURLOPT_HTTPHEADER     => ['Accept: application/json'],
                ]);
                $corpo = curl_exec($ch);
                $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if (is_string($corpo) && $corpo !== '' && $status >= 200 && $status < 300) {
                    return $corpo;
                }
                return null;
            }
            $contexto = stream_context_create([
                'http' => [
                    'method'  => 'GET',
                    'timeout' => $timeout,
                    'header'  => "Accept: application/json\r\nUser-Agent: SOMASE/1.0\r\n",
                ],
            ]);
            $corpo = @file_get_contents($url, false, $contexto);
            return is_string($corpo) && $corpo !== '' ? $corpo : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}
