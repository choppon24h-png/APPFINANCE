<?php
namespace App\Services\Documents;

/**
 * Junta o código interpretado (CodeParser), o texto do OCR (TextExtractor) e,
 * quando a funcionalidade `ai_ocr` está liberada, a leitura da IA
 * (App\Services\Ai\AiDocumentReader) em uma única sugestão.
 *
 * Regras de precedência (o que manda em cada campo):
 *  - valor e vencimento do CÓDIGO vêm primeiro: são calculados, não lidos;
 *  - nome do estabelecimento vem da consulta de CNPJ, quando existe;
 *  - o resto (data, CNPJ, pagamentos, categoria) usa IA > texto;
 *  - cada campo devolve a origem em field_sources para o formulário mostrar o chip.
 *
 * Não acessa banco: recebe centros de custo, categorias e o resultado da IA em
 * $ctx, o que mantém a classe testável.
 */
class DocumentAnalyzer
{
    /** Palavra encontrada no texto => categoria do sistema (slug próprio). */
    private const PALAVRAS_CATEGORIA = [
        'alimentacao'  => ['restaurante', 'lanchonete', 'padaria', 'pizzaria', 'ifood', 'cafeteria'],
        'supermercado' => ['supermercado', 'super mercad', 'mercado', 'atacad', 'mercearia', 'hortifruti', 'hipermercado',
                           'carrefour', 'assai', 'atacadao', 'pao de acucar', 'guanabara', 'prezunic', 'sonda',
                           'alimento', 'comercio de alimento', 'empa'],
        'energia'      => ['energia', 'luz', 'cpfl', 'enel', 'cemig', 'copel', 'light', 'equatorial', 'neoenergia', 'eletrobras', 'eletropaulo'],
        'agua'         => ['agua', 'sabesp', 'copasa', 'sanepar', 'cedae', 'saneamento', 'esgoto'],
        'telefonia'    => ['telefone', 'internet', 'vivo', 'claro', 'tim ', 'oi ', 'banda larga', 'telecom'],
        'moradia'      => ['aluguel', 'condominio', 'iptu', 'moradia', 'casa'],
        'transporte'   => ['combustivel', 'gasolina', 'etanol', 'posto', 'uber', 'transporte', 'pedagio'],
        'saude'        => ['farmacia', 'drogaria', 'plano de saude', 'consulta', 'saude'],
        'educacao'     => ['escola', 'faculdade', 'curso', 'educacao', 'mensalidade'],
        'lazer'        => ['cinema', 'netflix', 'spotify', 'streaming', 'lazer', 'viagem', 'hotel'],
        'assinaturas'  => ['assinatura', 'mensalidade app', 'google', 'apple'],
        'impostos'     => ['imposto', 'tributo', 'das ', 'simples nacional', 'irpf', 'taxa'],
    ];

    /** Tipo do documento na IA => tipo interno do leitor. */
    private const TIPO_IA = [
        'nfce'              => 'nfce',
        'boleto'            => 'boleto',
        'conta_consumo'     => 'arrecadacao',
        'comprovante_pix'   => 'comprovante',
        'comprovante_cartao'=> 'comprovante',
        'recibo'            => 'recibo',
        'fatura_cartao'     => 'fatura',
        'outro'             => 'other',
    ];

    /** Forma de pagamento lida => slug de payment_methods. */
    private const FORMA_PAGAMENTO = [
        'pix'      => 'pix',
        'credito'  => 'cartao_credito',
        'debito'   => 'cartao_debito',
        'dinheiro' => 'dinheiro',
        'boleto'   => 'boleto',
        'outro'    => 'outro',
    ];

    public static function analyze(?array $code, string $text, array $ctx = []): array
    {
        $ai = is_array($ctx['ai'] ?? null) ? $ctx['ai'] : null;
        $texto = TextExtractor::extract($text);
        $norm = TextExtractor::normalize($text);
        $hoje = (string) ($ctx['today'] ?? date('Y-m-d'));
        $fontes = [];

        $kind = self::kind($code, $ai, $norm);
        $label = self::labelFor($kind, $code, $norm);

        // ---- valor ---------------------------------------------------------
        $amount = null;
        $codeAmount = isset($code['amount']) ? (float) $code['amount'] : 0.0;
        if ($codeAmount > 0) {
            $amount = round($codeAmount, 2);
            $fontes['amount'] = 'codigo';
            $aiTotal = $ai['total_amount'] ?? null;
            if ($aiTotal !== null && abs((float) $aiTotal - $amount) > 0.01) {
                $ctx['warnings'][] = 'Valor do código (R$ ' . number_format($amount, 2, ',', '.')
                    . ') difere do lido pela IA (R$ ' . number_format((float) $aiTotal, 2, ',', '.') . ').';
            }
        } elseif ($ai !== null && !empty($ai['total_amount'])) {
            $amount = round((float) $ai['total_amount'], 2);
            $fontes['amount'] = 'ia';
        } elseif ($texto['amount'] !== null) {
            $amount = round((float) $texto['amount'], 2);
            $fontes['amount'] = 'texto';
        }

        // ---- vencimento ----------------------------------------------------
        $dueDate = null;
        if (!empty($code['due_date'])) {
            $dueDate = (string) $code['due_date'];
            $fontes['due_date'] = 'codigo';
        } elseif ($ai !== null && self::dataValida($ai['due_date'] ?? null, $hoje)) {
            $dueDate = (string) $ai['due_date'];
            $fontes['due_date'] = 'ia';
        } elseif ($texto['due_date'] !== null) {
            $dueDate = (string) $texto['due_date'];
            $fontes['due_date'] = 'texto';
        }

        // ---- data do lançamento -------------------------------------------
        $transactionDate = null;
        if ($ai !== null && self::dataValida($ai['issue_date'] ?? null, $hoje)) {
            $transactionDate = (string) $ai['issue_date'];
            $fontes['transaction_date'] = 'ia';
        } elseif ($texto['transaction_date'] !== null && self::dataValida($texto['transaction_date'], $hoje)) {
            $transactionDate = (string) $texto['transaction_date'];
            $fontes['transaction_date'] = 'texto';
        } elseif (!empty($code['issue_date']) && self::dataValida($code['issue_date'], $hoje)) {
            $transactionDate = (string) $code['issue_date'];
            $fontes['transaction_date'] = 'codigo';
        } else {
            $transactionDate = $hoje;
            $fontes['transaction_date'] = 'padrao';
        }

        // ---- CNPJ e nome ---------------------------------------------------
        $cnpj = null;
        if (!empty($code['cnpj']) && TextExtractor::cnpjValido((string) $code['cnpj'])) {
            $cnpj = (string) $code['cnpj'];
            $fontes['cnpj'] = 'codigo';
        } elseif ($texto['cnpj'] !== null) {
            $cnpj = (string) $texto['cnpj'];
            $fontes['cnpj'] = 'texto';
        } elseif ($ai !== null && TextExtractor::cnpjValido((string) ($ai['issuer_cnpj'] ?? ''))) {
            $cnpj = (string) $ai['issuer_cnpj'];
            $fontes['cnpj'] = 'ia';
        }

        $nome = null;
        if (!empty($ctx['issuer_name'])) {
            $nome = trim((string) $ctx['issuer_name']);
            $fontes['description'] = 'consulta';
        } elseif ($ai !== null && !empty($ai['issuer_name'])) {
            $nome = trim((string) $ai['issuer_name']);
            $fontes['description'] = 'ia';
        } elseif ($texto['payee'] !== null) {
            $nome = (string) $texto['payee'];
            $fontes['description'] = 'texto';
        }

        // ---- pagamentos ----------------------------------------------------
        $pagamentos = [];
        if ($ai !== null && !empty($ai['payments'])) {
            foreach ((array) $ai['payments'] as $p) {
                $metodo = (string) ($p['method'] ?? 'outro');
                $valor = (float) ($p['amount'] ?? 0);
                if ($valor <= 0) {
                    continue;
                }
                $pagamentos[] = [
                    'method'         => $metodo,
                    'amount'         => round($valor, 2),
                    'payment_method' => self::FORMA_PAGAMENTO[$metodo] ?? 'outro',
                    'authorization'  => $p['authorization'] ?? null,
                ];
            }
            if ($pagamentos) {
                $fontes['payments'] = 'ia';
            }
        }
        if (!$pagamentos) {
            foreach (TextExtractor::payments($text) as $p) {
                $pagamentos[] = [
                    'method'         => $p['method'],
                    'amount'         => $p['amount'],
                    'payment_method' => self::FORMA_PAGAMENTO[$p['method']] ?? 'outro',
                    'authorization'  => null,
                ];
            }
            if ($pagamentos) {
                $fontes['payments'] = 'texto';
            }
        }
        $pagamentos = self::ajustarPagamentos($pagamentos, $amount);
        // Documento sem código, mas com forma de pagamento e CNPJ: é comprovante.
        if ($kind === 'other' && $pagamentos && $cnpj !== null) {
            $kind = 'comprovante';
            $label = self::labelFor($kind, $code, $norm);
        }

        $paymentMethod = null;
        if (count($pagamentos) === 1) {
            $paymentMethod = $pagamentos[0]['payment_method'];
        } elseif (in_array($kind, ['boleto', 'arrecadacao'], true)) {
            $paymentMethod = 'boleto';
        } elseif (!$pagamentos && $kind === 'comprovante') {
            $paymentMethod = null;
        }
        if ($paymentMethod !== null) {
            $fontes['payment_method'] = $fontes['payments'] ?? 'documento';
        }

        // ---- categoria -----------------------------------------------------
        $categoria = self::guessCategory($norm, $nome, $ctx['categories'] ?? [], $ai);
        if ($categoria['id'] !== null) {
            $fontes['category'] = $categoria['source'];
        }

        // ---- centro de custo ----------------------------------------------
        [$centro, $centroNome] = self::matchCostCenter($text, $norm, $ctx['cost_centers'] ?? []);
        if ($centro !== null) {
            $fontes['cost_center'] = 'texto';
        }

        // ---- textos e avisos ----------------------------------------------
        $details = $code['details'] ?? [];
        $warnings = array_merge((array) ($ctx['warnings'] ?? []), $code['warnings'] ?? []);
        if ($texto['text_length'] < 40 && $code === null && $ai === null) {
            $warnings[] = 'Pouco texto reconhecido: confira os campos antes de salvar.';
        }
        if ($amount === null) {
            $warnings[] = 'Valor não encontrado no documento: informe manualmente.';
        }
        if ($dueDate === null && in_array($kind, ['boleto', 'arrecadacao'], true)) {
            $warnings[] = 'Vencimento não encontrado: informe manualmente.';
        }
        if ($code !== null && isset($code['code_valid']) && $code['code_valid'] === false) {
            $warnings[] = 'Código ilegível na foto: confira o valor e a linha digitável.';
        }
        // QR/chave cortado: aparece "Chave de acesso" com um trecho de dígitos,
        // mas nenhuma chave de 44 dígitos foi lida por inteiro.
        if ($code === null && $ai === null && self::chaveCortada($text)) {
            $warnings[] = 'Chave da NFC-e cortada na foto: o QR não foi lido por inteiro.';
        }
        if (!empty($code['qr_url'])) {
            $details[] = 'QR Code lido na foto';
        }

        $descricao = self::description($label, $nome, $texto['document_number'], $code);
        $status = in_array($kind, ['nfce', 'comprovante', 'recibo'], true) ? 'paid' : 'pending';
        // Documento com os pagamentos ja detalhados e soma igual ao total:
        // a compra foi paga na hora (cupom, comprovante, recibo).
        if ($status === 'pending' && $pagamentos && $amount !== null
            && abs(array_sum(array_column($pagamentos, 'amount')) - $amount) < 0.02) {
            $status = 'paid';
        }

        return [
            'ok' => true,
            'suggestion' => [
                'kind'                    => $kind,
                'label'                   => $label,
                'type'                    => 'expense',
                'description'             => $descricao,
                'amount'                  => $amount,
                'due_date'                => $dueDate,
                'transaction_date'        => $transactionDate,
                'status'                  => $status,
                'payment_method'          => $paymentMethod,
                'document_code'           => $code['document_code'] ?? ($ai['access_key'] ?? $ai['barcode_line'] ?? null),
                'document_code_formatted' => $code['document_code_formatted'] ?? null,
                'code_valid'              => $code['code_valid'] ?? null,
                'cnpj'                    => $cnpj,
                'cnpj_formatted'          => $cnpj ? CodeParser::formatCnpj($cnpj) : null,
                'payee'                   => $nome,
                'category_hint'           => $categoria['slug'],
                'category_id'             => $categoria['id'],
                'category_name'           => $categoria['name'],
                'cost_center_id'          => $centro,
                'cost_center_name'        => $centroNome,
                'payments'                => $pagamentos,
                'payments_total'          => $pagamentos ? round(array_sum(array_column($pagamentos, 'amount')), 2) : null,
                'field_sources'           => $fontes,
                'details'                 => array_values(array_unique(array_filter($details))),
                'warnings'                => array_values(array_unique(array_filter($warnings))),
                'duplicate'               => (bool) ($ctx['duplicate'] ?? false),
                'ai'                      => $ai === null ? null : [
                    'provider'   => $ctx['ai_provider'] ?? null,
                    'confidence' => $ai['confidence'] ?? null,
                    'notes'      => $ai['notes'] ?? null,
                ],
            ],
            'extracted' => $texto,
        ];
    }

    /* ================================ TIPO ================================= */

    /** Há um trecho de chave (12+ dígitos) perto de "chave", sem os 44 dígitos. */
    public static function chaveCortada(string $text): bool
    {
        if (preg_match('/(?<!\d)\d{44}(?!\d)/', preg_replace('/[^\d\n]+/', ' ', $text) ?? '')) {
            return false;
        }
        if (!preg_match('/chave[\s\S]{0,120}/i', $text, $m)) {
            return false;
        }
        $digitos = preg_replace('/\D+/', '', $m[0]) ?? '';
        return strlen($digitos) >= 12;
    }

    private static function kind(?array $code, ?array $ai, string $norm): string
    {
        if ($code !== null && !empty($code['kind'])) {
            return (string) $code['kind'];
        }
        if ($ai !== null) {
            $tipo = self::TIPO_IA[(string) ($ai['document_type'] ?? 'outro')] ?? null;
            if ($tipo !== null) {
                return $tipo;
            }
        }
        if (str_contains($norm, 'cupom fiscal') || str_contains($norm, 'nfce') || str_contains($norm, 'nfc-e')) {
            return 'nfce';
        }
        if (preg_match('/conta de (luz|agua|gas|telefone)|energia eletrica|saneamento/', $norm)) {
            return 'arrecadacao';
        }
        if (str_contains($norm, 'boleto') || str_contains($norm, 'vencimento')) {
            return 'boleto';
        }
        return 'other';
    }

    private static function labelFor(string $kind, ?array $code, string $norm): string
    {
        if ($kind === 'arrecadacao') {
            $segmento = $code['segment'] ?? null;
            $nomes = ['1' => 'Tributo municipal', '2' => 'Conta de água/esgoto', '3' => 'Conta de energia',
                '4' => 'Telefone/internet', '5' => 'Taxa pública', '6' => 'Carnê', '7' => 'Multa'];
            if ($segmento && isset($nomes[$segmento])) {
                return $nomes[$segmento];
            }
            if (preg_match('/conta de agua|sabesp|copasa|sanepar/', $norm)) return 'Conta de água/esgoto';
            if (preg_match('/energia|luz|cpfl|enel|cemig|copel/', $norm)) return 'Conta de energia';
            return 'Conta de consumo';
        }
        return match ($kind) {
            'boleto'      => 'Boleto bancário',
            'nfce'        => 'Cupom fiscal',
            'comprovante' => 'Comprovante de pagamento',
            'recibo'      => 'Recibo',
            'fatura'      => 'Fatura de cartão',
            default       => 'Documento',
        };
    }

    /* ============================== PAGAMENTOS ============================= */

    /**
     * Se o documento tem vários pagamentos e o valor total do código é maior
     * que a soma, acrescenta a diferença no primeiro pagamento (o código é a
     * fonte mais confiável). Se a soma passa do total, mantém como está: o
     * usuário escolhe "uma despesa por pagamento".
     */
    private static function ajustarPagamentos(array $pagamentos, ?float $amount): array
    {
        if (!$pagamentos) {
            return [];
        }
        $soma = round(array_sum(array_column($pagamentos, 'amount')), 2);
        if ($amount !== null && $amount > $soma + 0.01) {
            $pagamentos[0]['amount'] = round($pagamentos[0]['amount'] + ($amount - $soma), 2);
        }
        return $pagamentos;
    }

    /* ============================== CATEGORIA ============================== */

    /** @return array{slug:?string,id:?int,name:?string,source:string} */
    public static function guessCategory(string $norm, ?string $payee, array $categorias, ?array $ai = null): array
    {
        // 1. A IA sugere uma categoria pelo conteúdo do documento.
        $sugerida = trim((string) ($ai['suggested_category'] ?? ''));
        if ($sugerida !== '') {
            $alvo = TextExtractor::normalize($sugerida);
            foreach ($categorias as $cat) {
                $cat = (array) $cat;
                $nome = TextExtractor::normalize((string) ($cat['name'] ?? ''));
                if ($nome !== '' && ($nome === $alvo || str_contains($nome, $alvo) || str_contains($alvo, $nome))) {
                    return ['slug' => self::slugDaCategoria($nome), 'id' => (int) $cat['id'], 'name' => (string) $cat['name'], 'source' => 'ia'];
                }
            }
        }

        // 2. Palavras do texto / do nome do estabelecimento.
        $slug = null;
        $alvo = $norm . ' ' . TextExtractor::normalize((string) $payee);
        foreach (self::PALAVRAS_CATEGORIA as $chave => $palavras) {
            foreach ($palavras as $palavra) {
                if (str_contains($alvo, $palavra)) {
                    $slug = $chave;
                    break 2;
                }
            }
        }
        if ($slug === null) {
            return ['slug' => null, 'id' => null, 'name' => null, 'source' => 'nenhuma'];
        }
        // 3. Nome igual à categoria do leitor: "Supermercado" ganha de
        // "Alimentação", mesmo que a de alimentação venha antes na lista.
        foreach ($categorias as $cat) {
            $cat = (array) $cat;
            $nome = TextExtractor::normalize((string) ($cat['name'] ?? ''));
            if ($nome !== '' && $nome === $slug) {
                return ['slug' => $slug, 'id' => (int) $cat['id'], 'name' => (string) $cat['name'], 'source' => 'texto'];
            }
        }
        $mapa = [
            'supermercado' => ['supermercado', 'mercado', 'atacado', 'alimentacao', 'compra'],
            'alimentacao'  => ['alimentacao', 'restaurante', 'lanchonete', 'padaria'],
            'energia'      => ['energia', 'luz', 'eletricidade'],
            'agua'         => ['agua', 'saneamento'],
            'telefonia'    => ['telefonia', 'internet', 'telefone', 'comunicacao'],
            'moradia'      => ['moradia', 'casa', 'aluguel', 'habitacao', 'condominio'],
            'transporte'   => ['transporte', 'combustivel', 'veiculo'],
            'saude'        => ['saude'],
            'educacao'     => ['educacao'],
            'lazer'        => ['lazer', 'entretenimento'],
            'assinaturas'  => ['assinatura', 'streaming'],
            'impostos'     => ['imposto', 'tributo', 'taxa'],
        ];
        foreach ($categorias as $cat) {
            $cat = (array) $cat;
            $nome = TextExtractor::normalize((string) ($cat['name'] ?? ''));
            foreach ($mapa[$slug] ?? [] as $termo) {
                if ($nome !== '' && str_contains($nome, $termo)) {
                    return ['slug' => $slug, 'id' => (int) $cat['id'], 'name' => (string) $cat['name'], 'source' => 'texto'];
                }
            }
        }
        return ['slug' => $slug, 'id' => null, 'name' => null, 'source' => 'texto'];
    }

    private static function slugDaCategoria(string $nomeNormalizado): string
    {
        foreach (self::PALAVRAS_CATEGORIA as $chave => $palavras) {
            foreach ($palavras as $palavra) {
                if (str_contains($nomeNormalizado, $palavra)) {
                    return $chave;
                }
            }
        }
        return 'outros';
    }

    /* ============================ CENTRO DE CUSTO ========================== */

    /**
     * Só devolve centro de custo quando há pista REAL no documento
     * (identificador, nome ou endereço). Não existe mais "se o usuário tem um
     * único imóvel, deixa selecionado": isso lançava despesa no imóvel errado.
     *
     * @return array{0:?int,1:?string}
     */
    public static function matchCostCenter(string $text, string $norm, array $centros): array
    {
        $digitosTexto = preg_replace('/\D+/', ' ', $text) ?? '';
        $melhor = null;
        $melhorNome = null;
        $melhorPontos = 0;

        foreach ($centros as $centro) {
            $centro = (array) $centro;
            $pontos = 0;
            $ids = preg_split('/[\s,;|]+/', (string) ($centro['identifiers'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($ids as $id) {
                $id = preg_replace('/\D+/', '', $id) ?? '';
                if (strlen($id) >= 4 && preg_match('/(?<!\d)' . preg_quote($id, '/') . '(?!\d)/', $digitosTexto)) {
                    $pontos += 10;
                }
            }
            $nome = trim((string) ($centro['name'] ?? ''));
            if (strlen($nome) >= 4) {
                $nomeNorm = TextExtractor::normalize($nome);
                if ($nomeNorm !== '' && str_contains($norm, $nomeNorm)) {
                    $pontos += 6;
                }
                $endereco = TextExtractor::normalize((string) ($centro['address'] ?? ''));
                if ($endereco !== '' && strlen($endereco) > 8 && str_contains($norm, $endereco)) {
                    $pontos += 4;
                }
            }
            if ($pontos > $melhorPontos) {
                $melhorPontos = $pontos;
                $melhor = (int) $centro['id'];
                $melhorNome = $nome;
            }
        }
        return $melhorPontos >= 5 ? [$melhor, $melhorNome] : [null, null];
    }

    /* ================================ DATAS ================================ */

    public static function dataValida(?string $iso, string $hoje): bool
    {
        if ($iso === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m)) {
            return false;
        }
        [$ano, $mes, $dia] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        if ($ano < 2000 || !checkdate($mes, $dia, $ano)) {
            return false;
        }
        return $iso <= $hoje;
    }

    /* ================================ TEXTO ================================ */

    private static function description(string $label, ?string $payee, ?string $docNumber, ?array $code): string
    {
        $partes = [$payee ?: $label];
        if ($docNumber) {
            $partes[] = 'doc. ' . $docNumber;
        } elseif (!empty($code['bank_code'])) {
            $partes[] = 'banco ' . $code['bank_code'];
        }
        $desc = trim(implode(' — ', $partes));
        return mb_substr($desc, 0, 180, 'UTF-8');
    }
}
