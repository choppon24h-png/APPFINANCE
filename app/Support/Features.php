<?php
namespace App\Support;

/**
 * Catálogo das funcionalidades extras (independentes dos módulos).
 *
 * Módulo responde "o que o usuário pode abrir". Funcionalidade responde
 * "o que o usuário pode usar dentro do sistema", com cota mensal e liberação
 * avulsa (campanha por tempo, por plano ou por usuário).
 *
 * Regra de ouro: funcionalidade começa DESLIGADA. Não existe "NULL = todas"
 * como em PlanModules::normalizar(). Quem não estiver em plan_features, nem
 * em uma liberação avulsa, não usa.
 *
 * É a única fonte de verdade: a tela de planos, o formulário de campanhas, a
 * administração de IA e o leitor de documentos leem daqui.
 */
class Features
{
    /** chave => configuração */
    public const FUNCIONALIDADES = [
        'ai_ocr' => [
            'label'        => 'Leitura de documentos com IA',
            'short'        => 'IA OCR',
            'desc'         => 'Lê cupom fiscal, conta de consumo e boleto a partir da foto, com Claude ou Gemini, '
                            . 'e preenche valor, data, CNPJ, pagamentos e categoria.',
            'module'       => 'transactions',
            'quota'        => true,
            'default_quota'=> 100,
            'unit'         => 'leitura',
            'unit_plural'  => 'leituras',
            'paid'         => true,
            'icon'         => 'sparkles',
            'admin_route'  => '/admin/ia',
        ],
    ];

    /** @return array<string,array<string,mixed>> */
    public static function todas(): array
    {
        return self::FUNCIONALIDADES;
    }

    /** @return array<int,string> */
    public static function chaves(): array
    {
        return array_keys(self::FUNCIONALIDADES);
    }

    public static function existe(string $chave): bool
    {
        return isset(self::FUNCIONALIDADES[$chave]);
    }

    /** @return array<string,mixed>|null */
    public static function get(string $chave): ?array
    {
        return self::FUNCIONALIDADES[$chave] ?? null;
    }

    public static function rotulo(string $chave): string
    {
        return self::FUNCIONALIDADES[$chave]['label'] ?? $chave;
    }

    public static function curto(string $chave): string
    {
        return self::FUNCIONALIDADES[$chave]['short'] ?? strtoupper($chave);
    }

    public static function modulo(string $chave): ?string
    {
        $modulo = self::FUNCIONALIDADES[$chave]['module'] ?? null;
        return is_string($modulo) && $modulo !== '' ? $modulo : null;
    }

    public static function temCota(string $chave): bool
    {
        return (bool) (self::FUNCIONALIDADES[$chave]['quota'] ?? false);
    }

    public static function cotaPadrao(string $chave): int
    {
        return (int) (self::FUNCIONALIDADES[$chave]['default_quota'] ?? 0);
    }

    /** "leituras" / "leitura" */
    public static function unidade(string $chave, int $quantidade = 2): string
    {
        $cfg = self::FUNCIONALIDADES[$chave] ?? [];
        $plural = (string) ($cfg['unit_plural'] ?? 'usos');
        $singular = (string) ($cfg['unit'] ?? 'uso');
        return $quantidade === 1 ? $singular : $plural;
    }

    /**
     * Selo curto para cartões de plano e listas: "IA OCR · 100/mês".
     * Cota 0 é tratada como "sem cota definida" (usa a padrão).
     */
    public static function selo(string $chave, ?int $cota = null): string
    {
        $rotulo = self::curto($chave);
        if (!self::temCota($chave)) {
            return $rotulo;
        }
        $cota = (int) ($cota ?? 0);
        if ($cota <= 0) {
            $cota = self::cotaPadrao($chave);
        }
        return $rotulo . ' · ' . $cota . '/mês';
    }

    /** Texto de cota para a tela do plano: "100 leituras por mês". */
    public static function textoCota(string $chave, ?int $cota = null): string
    {
        if (!self::temCota($chave)) {
            return 'sem limite de uso';
        }
        $cota = (int) ($cota ?? 0);
        if ($cota <= 0) {
            $cota = self::cotaPadrao($chave);
        }
        return $cota . ' ' . self::unidade($chave, $cota) . ' por mês';
    }
}
