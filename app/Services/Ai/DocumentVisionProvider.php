<?php
namespace App\Services\Ai;

/**
 * Contrato de um provedor de visão para documentos.
 *
 * ler() recebe o arquivo local (imagem ou PDF) e devolve:
 *   ['data' => array (schema normalizado), 'tokens_in' => int, 'tokens_out' => int,
 *    'model' => string, 'raw' => array]
 * Em qualquer falha, lança \RuntimeException com mensagem curta e sem segredo.
 */
interface DocumentVisionProvider
{
    public function nome(): string;

    public function modelo(): string;

    public function ler(string $caminho, string $mime): array;
}
