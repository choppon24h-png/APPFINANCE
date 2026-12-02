<?php
namespace App\Services\Ai;

/**
 * POST JSON com cURL puro, SSL verificado e timeout curto.
 *
 * Devolve ['status' => int, 'json' => ?array, 'corpo' => string, 'erro' => ?string, 'ms' => int].
 * Nunca lança: quem chama decide se tenta o próximo provedor.
 */
trait HttpJson
{
    protected function postJson(string $url, array $headers, array $payload, int $timeout = 30): array
    {
        $inicio = microtime(true);
        $corpo = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($corpo === false) {
            return ['status' => 0, 'json' => null, 'corpo' => '', 'erro' => 'Falha ao montar o JSON', 'ms' => 0];
        }

        if (!function_exists('curl_init')) {
            return ['status' => 0, 'json' => null, 'corpo' => '', 'erro' => 'cURL indisponível no servidor', 'ms' => 0];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $corpo,
            CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers),
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $resposta = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro = curl_error($ch);
        $errno = (int) curl_errno($ch);
        curl_close($ch);

        $ms = (int) round((microtime(true) - $inicio) * 1000);

        if ($resposta === false || $errno !== 0) {
            $mensagem = $errno === CURLE_OPERATION_TIMEDOUT
                ? 'Tempo esgotado (' . $timeout . 's)'
                : 'Falha de conexão: ' . ($erro ?: 'sem resposta');
            return ['status' => $status, 'json' => null, 'corpo' => '', 'erro' => $mensagem, 'ms' => $ms];
        }

        $json = json_decode((string) $resposta, true);
        return [
            'status' => $status,
            'json'   => is_array($json) ? $json : null,
            'corpo'  => (string) $resposta,
            'erro'   => $status >= 400 ? $this->mensagemDeErro($status, $json, (string) $resposta) : null,
            'ms'     => $ms,
        ];
    }

    private function mensagemDeErro(int $status, ?array $json, string $corpo): string
    {
        $detalhe = '';
        if (is_array($json)) {
            $detalhe = (string) ($json['error']['message'] ?? $json['error']['type'] ?? $json['message'] ?? '');
        }
        if ($detalhe === '') {
            $detalhe = mb_substr(trim(strip_tags($corpo)), 0, 160);
        }
        return 'HTTP ' . $status . ($detalhe !== '' ? ': ' . $detalhe : '');
    }

    /** Detecta PDF/JPEG/PNG/WebP pelo conteúdo real do arquivo. */
    protected function mimeDoArquivo(string $caminho, string $informado = ''): string
    {
        $informado = strtolower(trim($informado));
        if (in_array($informado, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
            return $informado;
        }
        $inicio = @file_get_contents($caminho, false, null, 0, 12);
        if (is_string($inicio)) {
            if (str_starts_with($inicio, '%PDF')) {
                return 'application/pdf';
            }
            if (str_starts_with($inicio, "\xFF\xD8\xFF")) {
                return 'image/jpeg';
            }
            if (str_starts_with($inicio, "\x89PNG")) {
                return 'image/png';
            }
            if (str_starts_with($inicio, 'RIFF') && substr($inicio, 8, 4) === 'WEBP') {
                return 'image/webp';
            }
        }
        return 'image/jpeg';
    }
}
