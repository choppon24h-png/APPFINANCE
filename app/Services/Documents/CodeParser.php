<?php
namespace App\Services\Documents;

/**
 * Interpreta codigos numericos de documentos de cobranca brasileiros.
 *
 *  - Boleto bancario: linha digitavel de 47 digitos ou codigo de barras de 44
 *  - Arrecadacao/convênio (agua, luz, telefone, tributos): 48 ou 44 digitos
 *    comecando por 8
 *  - NFC-e / NF-e: chave de acesso de 44 digitos (modelo 65 ou 55)
 *
 * Nenhuma dependencia externa: serve para o endpoint PHP e para os testes.
 */
class CodeParser
{
    public const SEGMENTOS = [
        '1' => 'Prefeituras',
        '2' => 'Saneamento',
        '3' => 'Energia elétrica e gás',
        '4' => 'Telecomunicações',
        '5' => 'Órgãos governamentais',
        '6' => 'Carnês e assemelhados',
        '7' => 'Multas de trânsito',
        '9' => 'Uso exclusivo do banco',
    ];

    /**
     * @param string[] $codes codigos encontrados no documento (QR, ITF, digitados)
     * @param string   $text  texto do OCR (opcional, usado para desempate)
     * @return array|null
     */
    public static function detect(array $codes, string $text = ''): ?array
    {
        // 1. QR Code da NFC-e (online e offline) e QR antigo com chNFe/vNF/dhEmi.
        //    O QR é a fonte mais confiável: traz a chave, o valor total e o dia.
        $qr = [];
        foreach ($codes as $code) {
            $info = self::fromQr((string) $code);
            if ($info !== null) {
                $qr[] = $info;
            }
        }
        if ($text !== '') {
            foreach (self::urlsNoTexto($text) as $url) {
                $info = self::fromQr($url);
                if ($info !== null) {
                    $qr[] = $info;
                }
            }
        }
        foreach ($qr as $info) {
            $parsed = self::parse($info['chave']);
            if ($parsed !== null && $parsed['kind'] === 'nfce') {
                return self::aplicarQr($parsed, $info);
            }
        }

        $candidatos = [];
        foreach ($codes as $code) {
            $digits = self::digits($code);
            if (strlen($digits) >= 44) {
                $candidatos[] = $digits;
            }
        }
        // Codigos no meio do texto, inclusive com espacos/pontos entre grupos
        // (ex.: "836600000019 579001382020 ..." ou chave da NFC-e em blocos de 4).
        if ($text !== '' && preg_match_all('/\d(?:[\d.\-\s]{42,70})\d/', $text, $m)) {
            foreach ($m[0] as $sequencia) {
                $digits = self::digits($sequencia);
                if (strlen($digits) >= 44 && strlen($digits) <= 48) {
                    $candidatos[] = $digits;
                }
            }
        }
        // Ultimo recurso: sequencia continua de 44 a 48 digitos.
        if (preg_match_all('/\d{44,48}/', self::digits($text), $m)) {
            foreach ($m[0] as $digits) {
                $candidatos[] = $digits;
            }
        }
        $candidatos = array_values(array_unique($candidatos));

        // Prioriza arrecadacao (48/44 comecando por 8) e boleto de 47.
        foreach ([48, 47, 44] as $len) {
            foreach ($candidatos as $digits) {
                if (strlen($digits) !== $len) {
                    continue;
                }
                $parsed = self::parse($digits, $text);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }
        return null;
    }

    /**
     * Extrai a chave (e o valor/dia, quando houver) de um QR Code de documento.
     *
     * Formatos aceitos:
     *  - NFC-e online : https://.../qrcode?p=CHAVE|2|1|1|HASH
     *  - NFC-e offline: CHAVE|2|1|DIA|VALOR|...
     *  - QR antigo    : ...?chNFe=CHAVE&vNF=187.35&dhEmi=hexadecimal
     *
     * @return array{chave:string,amount:?float,day:?int,url:string}|null
     */
    public static function fromQr(string $codigo): ?array
    {
        $codigo = trim($codigo);
        if ($codigo === '') {
            return null;
        }
        $texto = rawurldecode($codigo);
        $texto = str_replace(['%7C', '%7c'], '|', $texto);

        // QR antigo com parametros nomeados.
        if (stripos($texto, 'chnfe=') !== false) {
            $query = [];
            $parte = str_contains($texto, '?') ? substr($texto, strpos($texto, '?') + 1) : $texto;
            foreach (explode('&', $parte) as $par) {
                if (!str_contains($par, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $par, 2);
                $query[strtolower(trim($k))] = trim($v);
            }
            $chave = self::digits($query['chnfe'] ?? '');
            if (strlen($chave) !== 44) {
                return null;
            }
            $valor = isset($query['vnf']) ? (float) str_replace(',', '.', $query['vnf']) : null;
            $dia = null;
            if (!empty($query['dhemi']) && ctype_xdigit($query['dhemi'])) {
                $data = @hex2bin($query['dhemi']);
                if (is_string($data) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $data, $m)) {
                    $dia = (int) $m[3];
                }
            }
            return ['chave' => $chave, 'amount' => $valor ?: null, 'day' => $dia, 'url' => $codigo];
        }

        // QR com campos separados por "|" (dentro de ?p= ou solto).
        $campos = null;
        if (preg_match('/[?&]p=([^&]+)/i', $texto, $m)) {
            $campos = explode('|', $m[1]);
        } elseif (str_contains($texto, '|')) {
            $campos = explode('|', $texto);
        }
        if ($campos === null) {
            return null;
        }
        $chave = self::digits((string) ($campos[0] ?? ''));
        if (strlen($chave) !== 44) {
            return null;
        }
        // Online : chave|versao|ambiente|idCSRT|hashCSRT   (sem valor)
        // Offline: chave|versao|ambiente|dia|valor|...      (com valor)
        $valor = null;
        $dia = null;
        $quarto = trim((string) ($campos[4] ?? ''));
        if ($quarto !== '' && preg_match('/^\d+(?:[.,]\d{2})?$/', $quarto)) {
            $valor = (float) str_replace(',', '.', $quarto);
            $terceiro = trim((string) ($campos[3] ?? ''));
            if (ctype_digit($terceiro) && (int) $terceiro >= 1 && (int) $terceiro <= 31) {
                $dia = (int) $terceiro;
            }
        }
        return [
            'chave'  => $chave,
            'amount' => $valor !== null && $valor > 0 ? round($valor, 2) : null,
            'day'    => $dia,
            'url'    => $codigo,
        ];
    }

    /** Junta ao resultado da chave o que veio do QR (valor, dia da emissão). */
    private static function aplicarQr(array $parsed, array $info): array
    {
        $parsed['qr_url'] = $info['url'];
        if (!empty($info['amount'])) {
            $parsed['amount'] = round((float) $info['amount'], 2);
            $parsed['amount_source'] = 'qr';
            $parsed['details'][] = 'Valor total do QR Code: R$ ' . number_format((float) $info['amount'], 2, ',', '.');
        }
        if (!empty($info['day'])) {
            $aamm = substr($info['chave'], 2, 4);
            $ano = 2000 + (int) substr($aamm, 0, 2);
            $mes = (int) substr($aamm, 2, 2);
            $dia = (int) $info['day'];
            if (checkdate($mes, $dia, $ano)) {
                $parsed['issue_date'] = sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
                $parsed['details'][] = 'Emissão pelo QR Code: ' . sprintf('%02d/%02d/%04d', $dia, $mes, $ano);
            }
        }
        return $parsed;
    }

    /** @return array<int,string> URLs encontradas no texto do OCR */
    private static function urlsNoTexto(string $texto): array
    {
        if (!preg_match_all('#https?://[^\s<>"\']+#i', $texto, $m)) {
            return [];
        }
        return array_values(array_unique($m[0]));
    }

    public static function parse(string $digits, string $text = ''): ?array
    {
        $digits = self::digits($digits);
        $len = strlen($digits);
        if ($len === 47) {
            return self::boleto47($digits);
        }
        if ($len === 48 && $digits[0] === '8') {
            return self::arrecadacao48($digits);
        }
        if ($len === 44 && $digits[0] === '8') {
            return self::arrecadacao44($digits);
        }
        if ($len === 44) {
            return self::keyOrBarcode44($digits);
        }
        return null;
    }

    /* ------------------------------------------------------------------ */
    /* Boleto bancario                                                     */
    /* ------------------------------------------------------------------ */

    private static function boleto47(string $d): array
    {
        $campo1 = substr($d, 0, 10);   // 9 dados + DV
        $campo2 = substr($d, 10, 11);  // 10 dados + DV
        $campo3 = substr($d, 21, 11);  // 10 dados + DV
        $dvGeral = substr($d, 32, 1);
        $campo5 = substr($d, 33, 14);  // fator (4) + valor (10)

        $erros = [];
        if (self::mod10(substr($campo1, 0, 9)) !== (int) $campo1[9]) {
            $erros[] = 'Dígito verificador do campo 1 não confere.';
        }
        if (self::mod10(substr($campo2, 0, 10)) !== (int) $campo2[10]) {
            $erros[] = 'Dígito verificador do campo 2 não confere.';
        }
        if (self::mod10(substr($campo3, 0, 10)) !== (int) $campo3[10]) {
            $erros[] = 'Dígito verificador do campo 3 não confere.';
        }

        // Codigo de barras (44): banco+moeda + DV + fator+valor + campo livre
        $livre = substr($campo1, 4, 5) . substr($campo2, 0, 10) . substr($campo3, 0, 10);
        $barcode = substr($campo1, 0, 4) . $dvGeral . $campo5 . $livre;
        $dvCalculado = self::mod11Boleto(substr($barcode, 0, 4) . substr($barcode, 5));
        if ($dvCalculado !== (int) $dvGeral) {
            $erros[] = 'Dígito verificador geral não confere.';
        }

        $fator = (int) substr($campo5, 0, 4);
        $valor = ((int) substr($campo5, 4, 10)) / 100;
        $vencimento = self::fatorParaData($fator);

        return [
            'kind' => 'boleto',
            'label' => 'Boleto bancário',
            'bank_code' => substr($d, 0, 3),
            'document_code' => $d,
            'document_code_formatted' => self::formatBoleto($d),
            'barcode' => $barcode,
            'amount' => $valor > 0 ? round($valor, 2) : null,
            'due_date' => $vencimento,
            'code_valid' => $erros === [],
            'details' => array_values(array_filter([
                'Banco ' . substr($d, 0, 3),
                'Fator de vencimento ' . $fator,
                $valor > 0 ? 'Valor embutido R$ ' . number_format($valor, 2, ',', '.') : 'Sem valor embutido (informe no formulário)',
            ])),
            'warnings' => $erros,
        ];
    }

    private static function keyOrBarcode44(string $d): ?array
    {
        // Chave de NF-e/NFC-e: posicoes 21-22 (indice 20) = modelo (55/65).
        // Exige DV da chave valido e codigo de UF plausivel para nao confundir
        // com um codigo de barras de boleto que tenha "55"/"65" no campo livre.
        $modelo = substr($d, 20, 2);
        $uf = (int) substr($d, 0, 2);
        $valida = self::mod11Chave($d) === (int) $d[43];
        if (in_array($modelo, ['55', '65'], true) && $valida && $uf >= 11 && $uf <= 53) {
            return [
                'kind' => 'nfce',
                'label' => $modelo === '65' ? 'Cupom fiscal (NFC-e)' : 'Nota fiscal (NF-e)',
                'document_code' => $d,
                'document_code_formatted' => self::formatKey($d),
                'barcode' => $d,
                'amount' => null,
                'due_date' => null,
                'code_valid' => $valida,
                'details' => array_values(array_filter([
                    'Chave de acesso com 44 dígitos',
                    'CNPJ do emitente: ' . self::formatCnpj(substr($d, 6, 14)),
                    'Emissão: ' . self::dateFromAamm(substr($d, 2, 4)),
                    $valida ? 'Dígito verificador confere' : 'Dígito verificador não confere',
                ])),
                'warnings' => $valida ? [] : ['Dígito verificador da chave não confere.'],
                'cnpj' => substr($d, 6, 14),
            ];
        }
        // Codigo de barras de boleto (44): banco + moeda + DV + fator + valor
        $banco = substr($d, 0, 3);
        if (!ctype_digit($banco) || (int) $banco === 0) {
            return null;
        }
        $dv = (int) $d[4];
        $valido = self::mod11Boleto(substr($d, 0, 4) . substr($d, 5)) === $dv;
        $fator = (int) substr($d, 5, 4);
        $valor = ((int) substr($d, 9, 10)) / 100;
        $linha = self::barcodeToLinha($d);
        return [
            'kind' => 'boleto',
            'label' => 'Boleto bancário',
            'bank_code' => $banco,
            'document_code' => $d,
            'document_code_formatted' => $linha ? self::formatBoleto($linha) : $d,
            'barcode' => $d,
            'amount' => $valor > 0 ? round($valor, 2) : null,
            'due_date' => self::fatorParaData($fator),
            'code_valid' => $valido,
            'details' => array_values(array_filter([
                'Banco ' . $banco,
                'Código de barras de 44 dígitos',
                $valor > 0 ? 'Valor embutido R$ ' . number_format($valor, 2, ',', '.') : null,
            ])),
            'warnings' => $valido ? [] : ['Dígito verificador geral não confere.'],
        ];
    }

    /** Converte o codigo de barras (44) na linha digitavel (47). */
    public static function barcodeToLinha(string $barcode): ?string
    {
        $barcode = self::digits($barcode);
        if (strlen($barcode) !== 44) {
            return null;
        }
        $campo1 = substr($barcode, 0, 4) . substr($barcode, 19, 5);
        $campo2 = substr($barcode, 24, 10);
        $campo3 = substr($barcode, 34, 10);
        $campo5 = substr($barcode, 5, 14);
        return $campo1 . self::mod10($campo1)
            . $campo2 . self::mod10($campo2)
            . $campo3 . self::mod10($campo3)
            . $barcode[4]
            . $campo5;
    }

    /* ------------------------------------------------------------------ */
    /* Arrecadacao / convenio                                              */
    /* ------------------------------------------------------------------ */

    private static function arrecadacao48(string $d): array
    {
        $erros = [];
        for ($i = 0; $i < 4; $i++) {
            $bloco = substr($d, $i * 12, 12);
            $dados = substr($bloco, 0, 11);
            $dv = (int) $bloco[11];
            // Bloco 1 sempre modulo 10 (o 3o digito e o indicador de valor).
            // Blocos 2 a 4: modulo 11 quando o 3o digito for 6 ou 7.
            $mod = ($i > 0 && in_array($bloco[2], ['6', '7'], true)) ? 11 : 10;
            $calc = $mod === 11 ? self::mod11Arrecadacao($dados) : self::mod10($dados);
            if ($calc !== $dv) {
                $erros[] = 'Dígito verificador do bloco ' . ($i + 1) . ' não confere.';
            }
        }
        return self::arrecadacaoBase($d, $erros, true);
    }

    private static function arrecadacao44(string $d): array
    {
        return self::arrecadacaoBase($d, [], false);
    }

    /**
     * Monta o resultado da arrecadacao sempre a partir do codigo de 44 digitos
     * (sem DVs), que e o layout oficial:
     *   [0] produto | [1] segmento | [2] tipo de valor | [3] DV
     *   [4..14] valor (11 digitos) | [15..18] orgao | [19..43] campo livre
     *
     * Na linha de 48 os DVs entram a cada 12 digitos; ler o valor direto da
     * linha de 48 desloca as posicoes e devolve um valor errado (era o bug
     * do cupom/conta que aparecia com R$ 195,79 em vez de R$ 157,90).
     */
    private static function arrecadacaoBase(string $d, array $erros, bool $comDv): array
    {
        $d44 = $comDv ? self::arrecadacaoSemDv($d) : $d;
        $segmento = $d44[1] ?? '';
        $tipoValor = $d44[2] ?? '';
        // 6 = valor efetivo, 8 = valor total do documento. Os demais
        // indicadores (7 = quantidade de moeda, 9 = sem valor) nao trazem reais.
        $temValor = in_array($tipoValor, ['6', '8'], true);
        $valor = $temValor ? ((int) substr($d44, 4, 11)) / 100 : 0.0;
        $vencimento = self::dataNoCampoLivre(substr($d44, 19));
        $rotulos = ['1' => 'Tributo municipal', '2' => 'Conta de água/esgoto', '3' => 'Conta de energia',
            '4' => 'Telefone/internet', '5' => 'Taxa pública', '6' => 'Carnê', '7' => 'Multa'];
        return [
            'kind' => 'arrecadacao',
            'label' => $rotulos[$segmento] ?? 'Conta de consumo',
            'bank_code' => null,
            'segment' => $segmento,
            'segment_name' => self::SEGMENTOS[$segmento] ?? 'Segmento ' . $segmento,
            'document_code' => $d,
            'document_code_formatted' => self::formatArrecadacao($d),
            'barcode' => $d44,
            'amount' => $valor > 0 ? round($valor, 2) : null,
            'due_date' => $vencimento,
            'code_valid' => $erros === [],
            'details' => array_values(array_filter([
                'Segmento ' . $segmento . ' — ' . (self::SEGMENTOS[$segmento] ?? 'não identificado'),
                $valor > 0 ? 'Valor embutido R$ ' . number_format($valor, 2, ',', '.') : 'Sem valor embutido',
                $comDv ? 'Linha de 48 dígitos (com DVs)' : 'Código de 44 dígitos (sem DVs)',
                $tipoValor !== '' ? 'Indicador de valor: ' . $tipoValor : null,
                $vencimento !== null ? 'Vencimento no campo livre: ' . date('d/m/Y', strtotime($vencimento)) : null,
            ])),
            'warnings' => $erros,
        ];
    }

    /**
     * O vencimento das contas de consumo fica no campo livre (25 digitos) como
     * AAAAMMDD. Varre o campo e devolve a primeira data plausivel — entre 18
     * meses atras e 18 meses a frente — para nao confundir com numero de
     * cliente, economia de energia ou codigo do banco.
     */
    public static function dataNoCampoLivre(string $campoLivre, ?string $referencia = null): ?string
    {
        $digits = self::digits($campoLivre);
        $limite = strlen($digits) - 8;
        if ($limite < 0) {
            return null;
        }
        $ref = new \DateTimeImmutable($referencia ?: date('Y-m-d'));
        $minimo = $ref->modify('-18 months')->format('Ymd');
        $maximo = $ref->modify('+18 months')->format('Ymd');
        for ($i = 0; $i <= $limite; $i++) {
            $trecho = substr($digits, $i, 8);
            $ano = (int) substr($trecho, 0, 4);
            $mes = (int) substr($trecho, 4, 2);
            $dia = (int) substr($trecho, 6, 2);
            if ($ano < 2000 || $ano > 2100 || !checkdate($mes, $dia, $ano)) {
                continue;
            }
            if ($trecho < $minimo || $trecho > $maximo) {
                continue;
            }
            return sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
        }
        return null;
    }

    private static function arrecadacaoSemDv(string $d): string
    {
        $out = '';
        for ($i = 0; $i < 4; $i++) {
            $out .= substr($d, $i * 12, 11);
        }
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Formatacao e utilitarios                                            */
    /* ------------------------------------------------------------------ */

    public static function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    public static function formatBoleto(string $d): string
    {
        $d = self::digits($d);
        if (strlen($d) !== 47) {
            return $d;
        }
        return substr($d, 0, 5) . '.' . substr($d, 5, 5) . ' '
            . substr($d, 10, 5) . '.' . substr($d, 15, 6) . ' '
            . substr($d, 21, 5) . '.' . substr($d, 26, 6) . ' '
            . substr($d, 32, 1) . ' '
            . substr($d, 33);
    }

    public static function formatArrecadacao(string $d): string
    {
        $d = self::digits($d);
        return trim(chunk_split($d, 12, ' '));
    }

    public static function formatKey(string $d): string
    {
        return trim(chunk_split(self::digits($d), 4, ' '));
    }

    public static function formatCnpj(string $cnpj): string
    {
        $cnpj = self::digits($cnpj);
        if (strlen($cnpj) !== 14) {
            return $cnpj;
        }
        return substr($cnpj, 0, 2) . '.' . substr($cnpj, 2, 3) . '.' . substr($cnpj, 5, 3)
            . '/' . substr($cnpj, 8, 4) . '-' . substr($cnpj, 12, 2);
    }

    /**
     * Fator de vencimento -> data (Y-m-d).
     *
     * O fator reiniciou em 1000 no dia 22/02/2025 (FEBRABAN), portanto um
     * mesmo fator tem duas datas possiveis. Escolhemos a mais proxima da
     * data de referencia (hoje, por padrao): boletos antigos continuam
     * corretos e boletos novos tambem.
     */
    public static function fatorParaData(int $fator, ?string $referencia = null): ?string
    {
        if ($fator <= 0) {
            return null;
        }
        $ref = new \DateTimeImmutable($referencia ?: date('Y-m-d'));
        $antiga = (new \DateTimeImmutable('1997-10-07'))->modify('+' . $fator . ' days');
        if ($fator < 1000) {
            return $antiga->format('Y-m-d');
        }
        $nova = (new \DateTimeImmutable('2025-02-22'))->modify('+' . ($fator - 1000) . ' days');
        $distAntiga = abs((int) $ref->diff($antiga)->format('%r%a'));
        $distNova = abs((int) $ref->diff($nova)->format('%r%a'));
        return ($distNova <= $distAntiga ? $nova : $antiga)->format('Y-m-d');
    }

    private static function dateFromAamm(string $aamm): string
    {
        if (strlen($aamm) !== 4) {
            return '';
        }
        $ano = 2000 + (int) substr($aamm, 0, 2);
        $mes = (int) substr($aamm, 2, 2);
        if ($mes < 1 || $mes > 12) {
            return '';
        }
        return sprintf('%02d/%04d', $mes, $ano);
    }

    /* ------------------------------------------------------------------ */
    /* Digitos verificadores                                               */
    /* ------------------------------------------------------------------ */

    public static function mod10(string $numero): int
    {
        $soma = 0;
        $peso = 2;
        for ($i = strlen($numero) - 1; $i >= 0; $i--) {
            $produto = ((int) $numero[$i]) * $peso;
            $soma += $produto > 9 ? $produto - 9 : $produto;
            $peso = $peso === 2 ? 1 : 2;
        }
        return (10 - ($soma % 10)) % 10;
    }

    /** Modulo 11 do boleto bancario (DV geral). */
    public static function mod11Boleto(string $numero): int
    {
        $soma = 0;
        $peso = 2;
        for ($i = strlen($numero) - 1; $i >= 0; $i--) {
            $soma += ((int) $numero[$i]) * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }
        $resto = $soma % 11;
        $dv = 11 - $resto;
        return ($dv === 0 || $dv === 10 || $dv === 11) ? 1 : $dv;
    }

    /** Modulo 11 dos blocos de arrecadacao. */
    public static function mod11Arrecadacao(string $numero): int
    {
        $soma = 0;
        $peso = 2;
        for ($i = strlen($numero) - 1; $i >= 0; $i--) {
            $soma += ((int) $numero[$i]) * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }
        $dv = 11 - ($soma % 11);
        return ($dv === 10 || $dv === 11) ? 0 : $dv;
    }

    /** DV da chave de acesso NF-e/NFC-e (modulo 11, pesos 2..9 da direita). */
    public static function mod11Chave(string $chave): int
    {
        $soma = 0;
        $peso = 2;
        for ($i = 42; $i >= 0; $i--) {
            $soma += ((int) $chave[$i]) * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }
        $resto = $soma % 11;
        $dv = 11 - $resto;
        return ($dv >= 10) ? 0 : $dv;
    }
}
