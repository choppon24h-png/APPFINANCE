<?php
namespace App\Services\Ai;

use RuntimeException;

/**
 * Leitura de documentos pelo Gemini (Google AI Studio / Generative Language API).
 *
 * Imagem e PDF vão em inline_data. A resposta é pedida em JSON com
 * generationConfig.responseMimeType e responseSchema (tipos em maiúsculas).
 */
class GeminiProvider implements DocumentVisionProvider
{
    use HttpJson;

    private const BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

    private string $chave;
    private string $modelo;

    public function __construct(string $chave, string $modelo)
    {
        $this->chave = $chave;
        $this->modelo = $modelo !== '' ? $modelo : 'gemini-2.5-flash';
    }

    public function nome(): string
    {
        return 'gemini';
    }

    public function modelo(): string
    {
        return $this->modelo;
    }

    public function ler(string $caminho, string $mime): array
    {
        if (!is_file($caminho)) {
            throw new RuntimeException('Arquivo do documento não encontrado');
        }
        $mime = $this->mimeDoArquivo($caminho, $mime);
        $base64 = base64_encode((string) file_get_contents($caminho));
        if ($base64 === '') {
            throw new RuntimeException('Não foi possível ler o arquivo');
        }

        $corpo = [
            'contents' => [[
                'role'  => 'user',
                'parts' => [
                    ['inline_data' => ['mime_type' => $mime, 'data' => $base64]],
                    ['text' => DocumentAiPrompt::INSTRUCOES
                        . "\n\nLeia este documento e devolva os dados no JSON do schema."],
                ],
            ]],
            'generationConfig' => [
                'temperature'      => 0,
                'responseMimeType' => 'application/json',
                'responseSchema'   => DocumentAiPrompt::schemaGemini(),
            ],
        ];

        $url = self::BASE . rawurlencode($this->modelo) . ':generateContent';
        $resposta = $this->postJson($url, ['x-goog-api-key: ' . $this->chave], $corpo, 30);

        if ($resposta['erro'] !== null && $this->erroDeSchema($resposta)) {
            unset($corpo['generationConfig']['responseSchema']);
            $resposta = $this->postJson($url, ['x-goog-api-key: ' . $this->chave], $corpo, 30);
        }

        if ($resposta['erro'] !== null || $resposta['json'] === null) {
            throw new RuntimeException($resposta['erro'] ?? 'Resposta inválida do Gemini');
        }

        $texto = '';
        foreach ((array) ($resposta['json']['candidates'][0]['content']['parts'] ?? []) as $parte) {
            $texto .= (string) ($parte['text'] ?? '');
        }
        $dados = json_decode(trim($texto), true);
        if (!is_array($dados) && preg_match('/\{.*\}/s', $texto, $m)) {
            $dados = json_decode($m[0], true);
        }
        if (!is_array($dados)) {
            throw new RuntimeException('O Gemini não devolveu um JSON válido');
        }

        $uso = (array) ($resposta['json']['usageMetadata'] ?? []);
        return [
            'data'       => DocumentAiPrompt::normalizar($dados),
            'tokens_in'  => (int) ($uso['promptTokenCount'] ?? 0),
            'tokens_out' => (int) ($uso['candidatesTokenCount'] ?? 0),
            'model'      => (string) ($resposta['json']['modelVersion'] ?? $this->modelo),
            'raw'        => $resposta['json'],
        ];
    }

    private function erroDeSchema(array $resposta): bool
    {
        if (($resposta['status'] ?? 0) === 0) {
            return false;
        }
        $texto = strtolower((string) ($resposta['erro'] ?? '') . ' ' . (string) ($resposta['corpo'] ?? ''));
        foreach (['responseschema', 'response_schema', 'schema'] as $pista) {
            if (str_contains($texto, $pista)) {
                return true;
            }
        }
        return false;
    }
}
