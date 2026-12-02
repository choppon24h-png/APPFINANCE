<?php
namespace App\Services\Ai;

use RuntimeException;

/**
 * Leitura de documentos pelo Claude (Anthropic Messages API).
 *
 * Imagem vai em bloco "image" (base64); PDF em bloco "document".
 * A saída estruturada é pedida em output_config.format (json_schema). Se a
 * conta/modelo recusar esse parâmetro, a chamada é repetida uma única vez
 * sem ele, com a instrução de responder apenas o JSON — assim a leitura não
 * quebra em modelos mais antigos.
 */
class ClaudeProvider implements DocumentVisionProvider
{
    use HttpJson;

    private const URL = 'https://api.anthropic.com/v1/messages';
    private const VERSAO = '2023-06-01';

    private string $chave;
    private string $modelo;

    public function __construct(string $chave, string $modelo)
    {
        $this->chave = $chave;
        $this->modelo = $modelo !== '' ? $modelo : 'claude-sonnet-4-5';
    }

    public function nome(): string
    {
        return 'claude';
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

        $bloco = $mime === 'application/pdf'
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $base64]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $base64]];

        $corpo = [
            'model'      => $this->modelo,
            'max_tokens' => 2000,
            'system'     => DocumentAiPrompt::INSTRUCOES,
            'messages'   => [[
                'role'    => 'user',
                'content' => [
                    $bloco,
                    ['type' => 'text', 'text' => 'Leia este documento e devolva os dados no JSON do schema.'],
                ],
            ]],
            'output_config' => [
                'format' => ['type' => 'json_schema', 'schema' => DocumentAiPrompt::schema()],
            ],
        ];

        $resposta = $this->postJson(self::URL, $this->headers(), $corpo, 30);

        if ($resposta['erro'] !== null && $this->erroDeSchema($resposta)) {
            unset($corpo['output_config']);
            $corpo['system'] .= "\n\nResponda APENAS com um objeto JSON válido, sem texto antes ou depois.";
            $resposta = $this->postJson(self::URL, $this->headers(), $corpo, 30);
        }

        if ($resposta['erro'] !== null || $resposta['json'] === null) {
            throw new RuntimeException($resposta['erro'] ?? 'Resposta inválida do Claude');
        }

        $texto = '';
        foreach ((array) ($resposta['json']['content'] ?? []) as $blocoResposta) {
            if (($blocoResposta['type'] ?? '') === 'text') {
                $texto .= (string) ($blocoResposta['text'] ?? '');
            }
        }
        $dados = json_decode(trim($texto), true);
        if (!is_array($dados)) {
            // Alguns modelos devolvem o JSON cercado por ```json ... ```
            if (preg_match('/\{.*\}/s', $texto, $m)) {
                $dados = json_decode($m[0], true);
            }
        }
        if (!is_array($dados)) {
            throw new RuntimeException('O Claude não devolveu um JSON válido');
        }

        $uso = (array) ($resposta['json']['usage'] ?? []);
        return [
            'data'       => DocumentAiPrompt::normalizar($dados),
            'tokens_in'  => (int) ($uso['input_tokens'] ?? 0),
            'tokens_out' => (int) ($uso['output_tokens'] ?? 0),
            'model'      => (string) ($resposta['json']['model'] ?? $this->modelo),
            'raw'        => $resposta['json'],
        ];
    }

    private function headers(): array
    {
        return [
            'x-api-key: ' . $this->chave,
            'anthropic-version: ' . self::VERSAO,
        ];
    }

    /** Erro típico de modelo que ainda não aceita output_config/json_schema. */
    private function erroDeSchema(array $resposta): bool
    {
        if (($resposta['status'] ?? 0) === 0) {
            return false; // timeout/conexão: repetir não resolve
        }
        $texto = strtolower((string) ($resposta['erro'] ?? '') . ' ' . (string) ($resposta['corpo'] ?? ''));
        foreach (['output_config', 'json_schema', 'output format', 'schema'] as $pista) {
            if (str_contains($texto, $pista)) {
                return true;
            }
        }
        return false;
    }
}
