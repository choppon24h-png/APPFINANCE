<?php
namespace App\Support;

use DateTimeImmutable;

/**
 * Período do filtro de Lançamentos.
 *
 * O filtro antigo tinha só "De" e "Até". Agora a tela oferece um seletor com
 * os períodos que o usuário realmente usa — mês (padrão), dia, semana,
 * últimos 3 meses — e deixa "Personalizado" para quando ele quiser digitar as
 * duas datas. Este apoio resolve a escolha em date_from/date_to e devolve o
 * rótulo que aparece no chip e no cabeçalho da lista.
 *
 * Regra de compatibilidade: link antigo que chega só com date_from/date_to
 * (sem periodo) continua funcionando e é tratado como personalizado.
 */
class DatePeriod
{
    public const MES = 'mes';
    public const DIA = 'dia';
    public const SEMANA = 'semana';
    public const TRIMESTRE = 'trimestre';
    public const PERSONALIZADO = 'personalizado';
    public const TODOS = 'todos';

    /** valor => rótulo do <option> */
    public const OPCOES = [
        // Os rótulos falam só de período: o tipo (despesa/receita) tem o seu
        // próprio seletor, então "Despesas do mês" mentiria ao listar receitas.
        self::MES           => 'Este mês',
        self::DIA           => 'Hoje',
        self::SEMANA        => 'Esta semana',
        self::TRIMESTRE     => 'Últimos 3 meses',
        self::PERSONALIZADO => 'Personalizado (escolher datas)',
        self::TODOS         => 'Todos os períodos',
    ];

    private const MESES = [
        1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril',
        5 => 'maio', 6 => 'junho', 7 => 'julho', 8 => 'agosto',
        9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
    ];

    /**
     * Resolve o período escolhido.
     *
     * @return array{periodo:string,from:?string,to:?string,label:string,resumo:string,personalizado:bool,hoje:string}
     */
    public static function resolver(
        ?string $periodo = null,
        ?string $from = null,
        ?string $to = null,
        ?string $hoje = null
    ): array {
        $hojeData = self::data($hoje) ?? new DateTimeImmutable('today');
        $fromData = self::data($from);
        $toData = self::data($to);

        $periodo = strtolower(trim((string) $periodo));
        if ($periodo === '' || !isset(self::OPCOES[$periodo])) {
            // Link antigo (só De/Até) ou nenhum período informado.
            $periodo = ($fromData || $toData) ? self::PERSONALIZADO : self::MES;
        }

        if ($periodo === self::PERSONALIZADO && $fromData && $toData && $fromData > $toData) {
            [$fromData, $toData] = [$toData, $fromData];
        }

        switch ($periodo) {
            case self::DIA:
                $inicio = $fim = $hojeData;
                $label = 'Hoje · ' . self::diaMes($hojeData);
                break;

            case self::SEMANA:
                $inicio = $hojeData->modify('monday this week');
                $fim = $inicio->modify('+6 days');
                $label = 'Semana de ' . self::diaMes($inicio) . ' a ' . self::diaMes($fim, true);
                break;

            case self::TRIMESTRE:
                $inicio = $hojeData->modify('first day of this month')->modify('-2 months');
                $fim = $hojeData->modify('last day of this month');
                $label = 'Últimos 3 meses · ' . self::MESES[(int) $inicio->format('n')] . ' a '
                    . self::MESES[(int) $fim->format('n')] . ' de ' . $fim->format('Y');
                break;

            case self::TODOS:
                $inicio = $fim = null;
                $label = 'Todos os períodos';
                break;

            case self::PERSONALIZADO:
                // Sem as duas datas, começa no mês corrente para o formulário
                // nunca abrir vazio.
                $inicio = $fromData ?? $hojeData->modify('first day of this month');
                $fim = $toData ?? $hojeData->modify('last day of this month');
                $label = 'De ' . self::diaMes($inicio) . ' a ' . self::diaMes($fim, true);
                break;

            case self::MES:
            default:
                $periodo = self::MES;
                $inicio = $hojeData->modify('first day of this month');
                $fim = $hojeData->modify('last day of this month');
                $label = 'Mês de ' . self::MESES[(int) $inicio->format('n')] . ' de ' . $inicio->format('Y');
                break;
        }

        return [
            'periodo'       => $periodo,
            'from'          => $inicio?->format('Y-m-d'),
            'to'            => $fim?->format('Y-m-d'),
            'label'         => $label,
            'resumo'        => self::resumo($inicio, $fim),
            'personalizado' => $periodo === self::PERSONALIZADO,
            'hoje'          => $hojeData->format('Y-m-d'),
        ];
    }

    /** Rótulo do período para o <option> (ou o próprio valor). */
    public static function rotulo(string $periodo): string
    {
        return self::OPCOES[$periodo] ?? self::OPCOES[self::MES];
    }

    /**
     * Deixa o rótulo do mês coerente com o tipo escolhido: "Débitos de
     * dezembro de 2026" para despesas, "Créditos de ..." para receitas e
     * "Mês de ..." quando a lista mostra todos os tipos.
     *
     * @param array{periodo:string,label:string} $info
     */
    public static function aplicarTipo(array $info, ?string $tipo): array
    {
        if (($info['periodo'] ?? '') !== self::MES) {
            return $info;
        }
        $prefixo = $tipo === 'expense' ? 'Débitos de ' : ($tipo === 'income' ? 'Créditos de ' : 'Mês de ');
        $resto = preg_replace('/^Mês de /', '', (string) ($info['label'] ?? ''));
        $info['label'] = $prefixo . $resto;
        return $info;
    }

    /** "01/12/2026 a 31/12/2026" (ou "—" quando não há limite). */
    public static function resumo(?DateTimeImmutable $inicio, ?DateTimeImmutable $fim): string
    {
        if (!$inicio && !$fim) {
            return 'sem limite de datas';
        }
        if ($inicio && $fim && $inicio->format('Y-m-d') === $fim->format('Y-m-d')) {
            return self::diaMes($inicio);
        }
        return ($inicio ? self::diaMes($inicio) : 'início livre')
            . ' a ' . ($fim ? self::diaMes($fim, true) : 'hoje');
    }

    /** Aceita 2026-12-01 (ou DateTimeImmutable) e devolve a data normalizada. */
    public static function data(?string $valor): ?DateTimeImmutable
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return null;
        }
        $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
        return ($data && $data->format('Y-m-d') === $valor) ? $data : null;
    }

    private static function diaMes(DateTimeImmutable $data, bool $comAno = true): string
    {
        return $comAno ? $data->format('d/m/Y') : $data->format('d/m');
    }
}
