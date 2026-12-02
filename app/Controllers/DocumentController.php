<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Logger;
use App\Models\Category;
use App\Models\CostCenter;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Ai\AiDocumentReader;
use App\Services\Ai\AiSettings;
use App\Services\CnpjService;
use App\Services\Documents\AttachmentStorage;
use App\Services\Documents\CodeParser;
use App\Services\Documents\DocumentAnalyzer;
use App\Services\FeatureService;
use Throwable;

/**
 * Leitura de documentos (boleto/conta/cupom) e entrega protegida de anexos.
 *
 * O navegador tenta QR/ITF e OCR; o servidor interpreta o texto/códigos e,
 * quando a funcionalidade `ai_ocr` está liberada e há saldo, manda a imagem
 * para a IA (Claude/Gemini) e junta o resultado com o leitor padrão.
 */
class DocumentController extends Controller
{
    private function userId(): int
    {
        return (int) Auth::user()->id;
    }

    /** POST /lancamentos/ler-documento (JSON ou multipart com o arquivo) */
    public function read(): void
    {
        $payload = $this->payload();
        $texto = trim((string) ($payload['text'] ?? ''));
        // PaddleOCR manda o texto por linha, com a confiança de cada uma.
        // A ordem de leitura vem do navegador (de cima para baixo).
        $linhasOcr = [];
        $confiancaOcr = null;
        $linhasBrutas = $payload['lines'] ?? null;
        if (is_string($linhasBrutas)) {
            $decodificadas = json_decode($linhasBrutas, true);
            $linhasBrutas = is_array($decodificadas) ? $decodificadas : null;
        }
        if (is_array($linhasBrutas)) {
            foreach (array_slice($linhasBrutas, 0, 300) as $linha) {
                $txt = is_array($linha) ? trim((string) ($linha['text'] ?? '')) : trim((string) $linha);
                if ($txt === '') {
                    continue;
                }
                $conf = is_array($linha) && isset($linha['confidence']) ? (float) $linha['confidence'] : null;
                $linhasOcr[] = ['text' => $txt, 'confidence' => $conf];
            }
            if ($linhasOcr) {
                $confiancas = array_filter(array_column($linhasOcr, 'confidence'), static fn($c) => $c !== null);
                $confiancaOcr = $confiancas ? round(array_sum($confiancas) / count($confiancas), 3) : null;
                if ($texto === '') {
                    $texto = implode("\n", array_column($linhasOcr, 'text'));
                }
            }
        }
        $codigos = [];
        foreach ((array) ($payload['codes'] ?? []) as $c) {
            $c = trim((string) $c);
            if ($c !== '') {
                $codigos[] = $c;
            }
        }
        $codigoDigitado = trim((string) ($payload['code'] ?? ''));
        if ($codigoDigitado !== '') {
            $codigos[] = $codigoDigitado;
        }
        $arquivo = $this->arquivoEnviado();

        if ($texto === '' && !$codigos && $arquivo === null) {
            $this->json(['ok' => false, 'error' => 'Envie o texto do documento, o código de barras ou uma foto.'], 422);
            return;
        }
        if (strlen($texto) > 20000) {
            $texto = substr($texto, 0, 20000);
        }

        $userId = $this->userId();
        try {
            $estado = $this->estadoDaIA($userId);
            $ai = null;
            $aiMeta = [];
            $leitura = null;

            if ($estado['pode_usar'] && $arquivo !== null) {
                [$consumiu, $resolucao] = FeatureService::consumir($userId, 'ai_ocr');
                if (!$consumiu) {
                    $estado['pode_usar'] = false;
                    $estado['motivo'] = $resolucao['motivo'] ?? 'quota_exhausted';
                } else {
                    $leitor = new AiDocumentReader();
                    $leitura = $leitor->ler($userId, $arquivo['caminho'], $arquivo['mime']);
                    if ($leitura['ok']) {
                        $ai = $leitura['data'];
                        $aiMeta = [
                            'provider' => $leitura['provider'],
                            'model'    => $leitura['model'],
                            'fallback' => $leitura['fallback'],
                            'ms'       => $leitura['ms'],
                            'cost_usd' => $leitura['cost_usd'],
                        ];
                    } else {
                        // Falhou nos dois provedores: devolve a cota e segue no padrão.
                        FeatureService::devolver($userId, 'ai_ocr');
                        $estado['pode_usar'] = false;
                        $estado['motivo'] = 'erro';
                    }
                }
            }

            $codigo = CodeParser::detect($codigos, $texto);
            $cnpj = $codigo['cnpj'] ?? ($ai['issuer_cnpj'] ?? null);
            $nome = $this->nomeDoCnpj($cnpj);

            $transacoes = new Transaction();
            $duplicado = false;
            if ($codigo && !empty($codigo['document_code'])) {
                $duplicado = $transacoes->existsDocumentCode($userId, (string) $codigo['document_code']);
            }

            $resultado = DocumentAnalyzer::analyze($codigo, $texto, [
                'today'       => date('Y-m-d'),
                'duplicate'   => $duplicado,
                'issuer_name' => $nome,
                'ai'          => $ai,
                'ai_provider' => $aiMeta['provider'] ?? null,
                'cost_centers'=> (new CostCenter())->forUser($userId),
                'categories'  => (new Category())->forUser($userId),
            ]);

            $atual = FeatureService::resolver($userId, 'ai_ocr', true);
            $settings = new AiSettings();

            $resultado['reader'] = $ai !== null ? 'ia' : 'padrao';
            $resultado['ai_used'] = $ai !== null;
            $resultado['ai_available'] = $estado['pode_usar'] && $estado['configurada'];
            $resultado['ai_reason'] = $resultado['ai_available'] ? null : $estado['motivo'];
            $resultado['ai_remaining'] = $atual['remaining'];
            $resultado['ai_quota'] = $atual['quota'];
            $resultado['ai_provider'] = $aiMeta['provider'] ?? null;
            $resultado['ai_model'] = $aiMeta['model'] ?? null;
            $resultado['ai_fallback'] = (bool) ($aiMeta['fallback'] ?? false);
            $resultado['ai_notice'] = $ai !== null ? $settings->avisoPrivacidade() : null;
            $resultado['ai_hint'] = $this->dica($userId, $resultado['ai_available']);
            $resultado['ocr_confidence'] = $confiancaOcr;
            $resultado['ocr_lines'] = count($linhasOcr);

            if ($leitura !== null && !empty($leitura['tentativas'])) {
                $resultado['suggestion']['warnings'][] = 'A IA principal não respondeu; a reserva foi usada.';
            }

            Logger::debug('documento.lido', [
                'user_id'  => $userId,
                'reader'   => $resultado['reader'],
                'provider' => $resultado['ai_provider'],
                'kind'     => $resultado['suggestion']['kind'] ?? null,
                'text_len' => strlen($texto),
                'file'     => $arquivo !== null,
            ]);
            $this->json($resultado);
        } catch (Throwable $e) {
            Logger::error('documento.erro', ['erro' => $e->getMessage()]);
            $this->json(['ok' => false, 'error' => 'Não foi possível interpretar o documento.'], 500);
        }
    }

    /**
     * POST /lancamentos/ler-documento/ocr
     * Reserva opcional: usa OCR.space quando o Tesseract do navegador falha.
     * A chave fica só no servidor (.env), nunca no JavaScript.
     */
    public function ocr(): void
    {
        $chave = trim((string) ($_ENV['OCR_SPACE_API_KEY'] ?? ''));
        if ($chave === '') {
            $this->json(['ok' => false, 'error' => 'OCR alternativo não configurado.'], 503);
            return;
        }
        if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
            $this->json(['ok' => false, 'error' => 'Envie uma imagem ou PDF de até 1 MB.'], 422);
            return;
        }
        if ((int) $_FILES['file']['size'] > 1024 * 1024) {
            $this->json(['ok' => false, 'error' => 'Para o OCR alternativo o arquivo deve ter até 1 MB.'], 422);
            return;
        }
        try {
            $curl = curl_init('https://api.ocr.space/parse/image');
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 40,
                CURLOPT_POSTFIELDS => [
                    'apikey' => $chave,
                    'language' => 'por',
                    'OCREngine' => (string) ($_ENV['OCR_SPACE_ENGINE'] ?? '2'),
                    'scale' => 'true',
                    'isTable' => 'false',
                    'file' => new \CURLFile($_FILES['file']['tmp_name'], (string) ($_FILES['file']['type'] ?? 'image/jpeg'), 'documento'),
                ],
            ]);
            $resposta = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);
            if (!is_string($resposta) || $status >= 400) {
                $this->json(['ok' => false, 'error' => 'O OCR alternativo não respondeu.'], 502);
                return;
            }
            $json = json_decode($resposta, true);
            $texto = '';
            foreach ((array) ($json['ParsedResults'] ?? []) as $parte) {
                $texto .= (string) ($parte['ParsedText'] ?? '');
            }
            $this->json(['ok' => $texto !== '', 'text' => $texto]);
        } catch (Throwable $e) {
            Logger::error('documento.ocr', ['erro' => $e->getMessage()]);
            $this->json(['ok' => false, 'error' => 'Falha no OCR alternativo.'], 502);
        }
    }

    /** GET /lancamentos/{id}/anexo[?baixar=1] */
    public function attachment(string $id): void
    {
        $transacao = (new Transaction())->findForUser((int) $id, $this->userId());
        if (!$transacao) {
            http_response_code(404);
            exit('Anexo não encontrado.');
        }
        $storage = new AttachmentStorage();
        $abs = $storage->absolute($transacao->attachment_path ?? null);
        if ($abs === null) {
            http_response_code(404);
            exit('Este lançamento não possui anexo.');
        }
        $mime = $storage->mimeOf($abs);
        $nome = 'anexo-' . $transacao->id . '.' . pathinfo($abs, PATHINFO_EXTENSION);
        $baixar = !empty($_GET['baixar']);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($abs));
        header('Content-Disposition: ' . ($baixar ? 'attachment' : 'inline') . '; filename="' . $nome . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox');
        header('Cache-Control: private, max-age=300');
        readfile($abs);
        exit;
    }

    /* ================================ APOIO ================================= */

    /**
     * Estado da leitura com IA para o usuário: liberada, com saldo, sem
     * opt-out e com provedor configurado.
     *
     * @return array{pode_usar:bool,motivo:?string,configurada:bool,restantes:?int}
     */
    private function estadoDaIA(int $userId): array
    {
        $resolucao = FeatureService::resolver($userId, 'ai_ocr');
        $configurada = (new AiDocumentReader())->disponivel();

        $motivo = null;
        if (!$resolucao['enabled']) {
            $motivo = match ($resolucao['motivo'] ?? 'nao_incluida') {
                'kill_switch' => 'disabled',
                'budget'      => 'budget',
                'quota_exhausted' => 'quota_exhausted',
                'usuario', 'user_deny' => 'disabled',
                default       => 'not_in_plan',
            };
        } elseif (!$configurada) {
            $motivo = 'sem_provedor';
        } elseif ($resolucao['remaining'] !== null && $resolucao['remaining'] <= 0) {
            $motivo = 'quota_exhausted';
        } else {
            $usuario = (new User())->findById($userId);
            if ($usuario && (int) ($usuario->ai_opt_out ?? 0) === 1) {
                $motivo = 'disabled';
            }
        }

        return [
            'pode_usar'  => $motivo === null,
            'motivo'     => $motivo,
            'configurada'=> $configurada,
            'restantes'  => $resolucao['remaining'],
        ];
    }

    /** Dica de venda/uso, só quando a IA não está liberada e alguém no sistema tem. */
    private function dica(int $userId, bool $disponivel): ?string
    {
        if ($disponivel) {
            return null;
        }
        $settings = new AiSettings();
        if (!$settings->dicaAtiva()) {
            return null;
        }
        if (!FeatureService::disponivelNoSistema('ai_ocr')) {
            return null;
        }
        return $settings->dicaTexto();
    }

    /** Consulta o nome do estabelecimento pelo CNPJ (com cache do serviço). */
    private function nomeDoCnpj(?string $cnpj): ?string
    {
        if ($cnpj === null || strlen($cnpj) !== 14) {
            return null;
        }
        try {
            $consulta = (new CnpjService())->consultar($cnpj);
            $nome = $consulta['payload']['razao_social'] ?? $consulta['payload']['nome_fantasia'] ?? null;
            return is_string($nome) && trim($nome) !== '' ? trim($nome) : null;
        } catch (Throwable $e) {
            Logger::warning('documento.cnpj', ['erro' => $e->getMessage()]);
            return null;
        }
    }

    /** @return array{caminho:string,mime:string,nome:string}|null */
    private function arquivoEnviado(): ?array
    {
        if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
            return null;
        }
        $tamanho = (int) ($_FILES['file']['size'] ?? 0);
        if ($tamanho <= 0 || $tamanho > 10 * 1024 * 1024) {
            return null;
        }
        $mime = (string) ($_FILES['file']['type'] ?? '');
        $fino = class_exists('finfo') ? (new \finfo(FILEINFO_MIME_TYPE))->file((string) $_FILES['file']['tmp_name']) : null;
        $mime = is_string($fino) && $fino !== '' ? $fino : $mime;
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
            return null;
        }
        return [
            'caminho' => (string) $_FILES['file']['tmp_name'],
            'mime'    => $mime,
            'nome'    => (string) ($_FILES['file']['name'] ?? 'documento'),
        ];
    }

    /** Corpo JSON (ou POST tradicional/multipart). */
    private function payload(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        if ($raw !== '' && str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
            $json = json_decode($raw, true);
            return is_array($json) ? $json : [];
        }
        return $_POST;
    }
}
