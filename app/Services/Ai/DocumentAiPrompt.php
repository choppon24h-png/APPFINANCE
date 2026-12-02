<?php
namespace App\Services\Ai;

/**
 * Instruções e schema enviados ao modelo de visão.
 *
 * O schema é o mesmo para os dois provedores; o Gemini exige os tipos em
 * maiúsculas e recusa algumas palavras-chave do JSON Schema, por isso existe
 * schemaGemini() convertendo a partir da fonte única (schema()).
 */
class DocumentAiPrompt
{
    public const INSTRUCOES = <<<TXT
Você lê documentos financeiros brasileiros (cupom fiscal, NFC-e, boleto, conta de luz/água/gás/telefone,
comprovante de PIX, comprovante de cartão, recibo e fatura de cartão) e devolve os dados em JSON.

Regras obrigatórias:
- Preencha SOMENTE o que estiver visível no documento. Na dúvida, use null. NUNCA invente valores, datas ou nomes.
- Converta todas as datas para o formato ISO (AAAA-MM-DD) e horas para HH:MM.
- Copie números exatamente como impressos, sem separador de milhar. Valores em reais com ponto decimal (44.44).
- issuer_cnpj: somente os 14 dígitos, sem pontos, barra ou traço.
- Se houver mais de uma forma de pagamento (ex.: cartão de crédito e PIX), devolva TODAS em payments.
- barcode_line: a linha digitável do boleto/conta (47 ou 48 dígitos) exatamente como impressa.
- access_key: a chave de acesso da NFC-e (44 dígitos) quando aparecer, inclusive dentro do QR Code.
- total_amount: o valor total do documento (o que foi pago). Em cupom com dois pagamentos, é a soma deles.
- suggested_category: escolha uma entre Supermercado, Alimentação, Moradia, Transporte, Saúde, Educação,
  Lazer, Assinaturas, Impostos, Outros.
- description: texto curto e útil para o lançamento (ex.: "Compra no mercado", "Conta de luz - referência 11/2026").
- confidence: alta quando todos os campos principais estão legíveis; media quando falta algum; baixa quando a foto está ruim.
- notes: só observações relevantes (ex.: "documento amassado", "valor parcialmente ilegível").
TXT;

    /** Schema JSON completo (Claude usa este formato). */
    public static function schema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'document_type' => [
                    'type' => 'string',
                    'enum' => ['nfce', 'boleto', 'conta_consumo', 'comprovante_pix', 'comprovante_cartao',
                               'recibo', 'fatura_cartao', 'outro'],
                ],
                'issuer_name'  => ['type' => ['string', 'null']],
                'issuer_cnpj'  => ['type' => ['string', 'null']],
                'issue_date'   => ['type' => ['string', 'null'], 'description' => 'AAAA-MM-DD'],
                'issue_time'   => ['type' => ['string', 'null'], 'description' => 'HH:MM'],
                'due_date'     => ['type' => ['string', 'null'], 'description' => 'AAAA-MM-DD'],
                'total_amount' => ['type' => ['number', 'null']],
                'payments'     => [
                    'type'  => 'array',
                    'items' => [
                        'type'       => 'object',
                        'properties' => [
                            'method' => [
                                'type' => 'string',
                                'enum' => ['pix', 'credito', 'debito', 'dinheiro', 'boleto', 'outro'],
                            ],
                            'amount'        => ['type' => 'number'],
                            'authorization' => ['type' => ['string', 'null']],
                        ],
                        'required' => ['method', 'amount'],
                    ],
                ],
                'barcode_line' => ['type' => ['string', 'null']],
                'access_key'   => ['type' => ['string', 'null']],
                'utility'      => [
                    'type'       => 'object',
                    'properties' => [
                        'kind' => [
                            'type' => ['string', 'null'],
                            'enum' => ['agua', 'luz', 'gas', 'telefone', 'internet', null],
                        ],
                        'customer_code'   => ['type' => ['string', 'null']],
                        'reference_month' => ['type' => ['string', 'null'], 'description' => 'AAAA-MM'],
                    ],
                ],
                'suggested_category' => [
                    'type' => 'string',
                    'enum' => ['Supermercado', 'Alimentação', 'Moradia', 'Transporte', 'Saúde', 'Educação',
                               'Lazer', 'Assinaturas', 'Impostos', 'Outros'],
                ],
                'description' => ['type' => 'string'],
                'confidence'  => ['type' => 'string', 'enum' => ['alta', 'media', 'baixa']],
                'notes'       => ['type' => ['string', 'null']],
            ],
            'required' => ['document_type', 'total_amount', 'payments', 'suggested_category', 'description', 'confidence'],
        ];
    }

    /**
     * Schema no dialeto aceito pelo Gemini: tipos em maiúsculas, sem união de
     * tipos (usa nullable) e sem additionalProperties.
     */
    public static function schemaGemini(): array
    {
        return self::converter(self::schema());
    }

    private static function converter(array $no): array
    {
        $saida = [];
        foreach ($no as $chave => $valor) {
            if ($chave === 'additionalProperties') {
                continue;
            }
            if ($chave === 'type') {
                $tipos = (array) $valor;
                $temNull = in_array('null', $tipos, true);
                $tipos = array_values(array_filter($tipos, static fn ($t) => $t !== 'null'));
                if ($temNull && count($tipos) === 1) {
                    $saida['type'] = strtoupper((string) $tipos[0]);
                    $saida['nullable'] = true;
                } elseif (count($tipos) === 1) {
                    $saida['type'] = strtoupper((string) $tipos[0]);
                } else {
                    $saida['type'] = 'STRING';
                }
                continue;
            }
            if ($chave === 'enum') {
                $valores = array_values(array_filter((array) $valor, static fn ($v) => $v !== null));
                $saida['enum'] = array_map('strval', $valores);
                continue;
            }
            if ($chave === 'properties' && is_array($valor)) {
                $props = [];
                foreach ($valor as $nome => $def) {
                    $props[$nome] = self::converter((array) $def);
                }
                $saida['properties'] = $props;
                continue;
            }
            if ($chave === 'items' && is_array($valor)) {
                $saida['items'] = self::converter($valor);
                continue;
            }
            $saida[$chave] = $valor;
        }
        return $saida;
    }

    /** Garante todas as chaves e os tipos esperados, venha o que vier do modelo. */
    public static function normalizar(array $dados): array
    {
        $texto = static function ($v): ?string {
            if ($v === null) {
                return null;
            }
            $s = trim((string) $v);
            return $s === '' ? null : $s;
        };
        $numero = static function ($v): ?float {
            if ($v === null || $v === '') {
                return null;
            }
            if (is_string($v)) {
                $v = str_replace(['R$', ' ', '.'], '', $v);
                $v = str_replace(',', '.', $v);
            }
            return is_numeric($v) ? round((float) $v, 2) : null;
        };
        $data = static function ($v): ?string {
            if ($v === null) {
                return null;
            }
            $s = trim((string) $v);
            if ($s === '') {
                return null;
            }
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $s, $m)) {
                return "{$m[3]}-{$m[2]}-{$m[1]}";
            }
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null;
        };

        $pagamentos = [];
        foreach ((array) ($dados['payments'] ?? []) as $p) {
            if (!is_array($p)) {
                continue;
            }
            $metodo = strtolower(trim((string) ($p['method'] ?? 'outro')));
            if (!in_array($metodo, ['pix', 'credito', 'debito', 'dinheiro', 'boleto', 'outro'], true)) {
                $metodo = 'outro';
            }
            $valor = $numero($p['amount'] ?? null);
            if ($valor === null || $valor <= 0) {
                continue;
            }
            $pagamentos[] = [
                'method'        => $metodo,
                'amount'        => $valor,
                'authorization' => $texto($p['authorization'] ?? null),
            ];
        }

        $utilidade = is_array($dados['utility'] ?? null) ? $dados['utility'] : [];
        $tipoUtilidade = strtolower(trim((string) ($utilidade['kind'] ?? '')));
        if (!in_array($tipoUtilidade, ['agua', 'luz', 'gas', 'telefone', 'internet'], true)) {
            $tipoUtilidade = null;
        }

        // O modelo às vezes devolve "NFC-e", "cupom fiscal" ou "conta de luz":
        // normaliza antes de validar, senão o tipo mais comum cairia em "outro".
        $tipo = strtolower(trim((string) ($dados['document_type'] ?? 'outro')));
        $tipo = (string) preg_replace('/[^a-z0-9]+/', '_', $tipo);
        $tipo = trim($tipo, '_');
        $apelidos = [
            'nfc_e' => 'nfce', 'nfe' => 'nfce', 'cupom' => 'nfce', 'cupom_fiscal' => 'nfce',
            'nota_fiscal' => 'nfce', 'conta' => 'conta_consumo', 'conta_de_consumo' => 'conta_consumo',
            'conta_de_luz' => 'conta_consumo', 'conta_de_agua' => 'conta_consumo',
            'fatura' => 'fatura_cartao', 'fatura_de_cartao' => 'fatura_cartao',
            'pix' => 'comprovante_pix', 'comprovante_de_pix' => 'comprovante_pix',
            'cartao' => 'comprovante_cartao', 'comprovante_de_cartao' => 'comprovante_cartao',
        ];
        $tipo = $apelidos[$tipo] ?? $tipo;
        if (!in_array($tipo, ['nfce', 'boleto', 'conta_consumo', 'comprovante_pix', 'comprovante_cartao',
                              'recibo', 'fatura_cartao', 'outro'], true)) {
            $tipo = 'outro';
        }
        $confianca = strtolower(trim((string) ($dados['confidence'] ?? 'baixa')));
        if (!in_array($confianca, ['alta', 'media', 'baixa'], true)) {
            $confianca = 'baixa';
        }

        // Alguns modelos aninham o emissor em "issuer": aceita as duas formas.
        $emissor = is_array($dados['issuer'] ?? null) ? $dados['issuer'] : [];
        $nomeEmissor = $dados['issuer_name'] ?? $emissor['name'] ?? null;
        $cnpjEmissor = $dados['issuer_cnpj'] ?? $emissor['cnpj'] ?? '';

        $total = $numero($dados['total_amount'] ?? null);
        if ($total === null && $pagamentos) {
            $total = round(array_sum(array_column($pagamentos, 'amount')), 2);
        }

        return [
            'document_type'      => $tipo,
            'issuer_name'        => $texto($nomeEmissor),
            'issuer_cnpj'        => preg_replace('/\D/', '', (string) $cnpjEmissor) ?: null,
            'issue_date'         => $data($dados['issue_date'] ?? null),
            'issue_time'         => $texto($dados['issue_time'] ?? null),
            'due_date'           => $data($dados['due_date'] ?? null),
            'total_amount'       => $total,
            'payments'           => $pagamentos,
            'barcode_line'       => preg_replace('/\D/', '', (string) ($dados['barcode_line'] ?? '')) ?: null,
            'access_key'         => preg_replace('/\D/', '', (string) ($dados['access_key'] ?? '')) ?: null,
            'utility'            => [
                'kind'            => $tipoUtilidade,
                'customer_code'   => $texto($utilidade['customer_code'] ?? null),
                'reference_month' => $texto($utilidade['reference_month'] ?? null),
            ],
            'suggested_category' => $texto($dados['suggested_category'] ?? null),
            'description'        => $texto($dados['description'] ?? null),
            'confidence'         => $confianca,
            'notes'              => $texto($dados['notes'] ?? null),
        ];
    }
}
