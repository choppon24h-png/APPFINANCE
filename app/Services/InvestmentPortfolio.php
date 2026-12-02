<?php
namespace App\Services;

use App\Models\Currency;
use App\Models\Investment;
use App\Models\InvestmentValuation;
use Throwable;

/**
 * Monta a visão de investimentos agrupada por conta.
 *
 * Regra: a conta de investimento é o "cofre" e cada aplicação detalhada é uma
 * posição dentro dela. Quando a conta tem aplicações, a posição é a soma
 * delas; quando não tem (conta usada de forma simples), a posição é o próprio
 * saldo da conta. Assim ninguém "desaparece" da tela.
 */
final class InvestmentPortfolio
{
    private QuoteService $quotes;
    private Investment $investments;
    private InvestmentValuation $valuations;

    public function __construct(?QuoteService $quotes = null)
    {
        $this->quotes = $quotes ?? new QuoteService();
        $this->investments = new Investment();
        $this->valuations = new InvestmentValuation();
    }

    /**
     * @return array{groups:array<int,array<string,mixed>>,totals:array<string,float>,month:array{year:int,month:int,label:string}}
     */
    public function build(int $userId, ?int $year = null, ?int $month = null): array
    {
        $ano = $year ?? (int) date('Y');
        $mes = $month ?? (int) date('n');

        $linhas = $this->investments->forUser($userId);
        $rendimentosMes = $this->investments->monthReturns($userId, $ano, $mes);
        $avaliacoesMes = $this->valuations->monthChangeByAccount($userId, $ano, $mes);

        $contas = $this->investments->accountsForPortfolio($userId);
        $grupos = [];
        foreach ($contas as $conta) {
            $grupos[(int) $conta->id] = [
                'account' => $conta,
                'investments' => [],
                'invested' => 0.0,
                'position' => 0.0,
                'returns' => 0.0,
                'month_return' => 0.0,
                'month_base' => 0.0,
                'has_detail' => false,
                'balance' => (float) $conta->current_balance,
            ];
        }

        foreach ($linhas as $investimento) {
            $contaId = (int) $investimento->account_id;
            if (!isset($grupos[$contaId])) {
                // Investimento em conta que não é do tipo investimento: cria o grupo.
                $grupos[$contaId] = [
                    'account' => (object) [
                        'id' => $contaId, 'name' => $investimento->account_name,
                        'account_type' => 'investment', 'current_balance' => 0.0,
                        'currency' => 'BRL', 'bank_name' => null, 'broker' => null,
                    ],
                    'investments' => [], 'invested' => 0.0, 'position' => 0.0, 'returns' => 0.0,
                    'month_return' => 0.0, 'month_base' => 0.0, 'has_detail' => false, 'balance' => 0.0,
                ];
            }
            $moeda = Currency::normalize($investimento->currency ?? 'BRL');
            $taxa = 0.0;
            if ($moeda !== Currency::BRL) {
                try {
                    $taxa = $this->quotes->rate($moeda, $investimento->asset_symbol ?? null);
                } catch (Throwable) {
                    $taxa = 0.0;
                }
            }
            $principal = Investment::valueToday($investimento, $taxa);
            $movimentos = (float) ($investimento->movement_result ?? 0);
            $rendimentos = (float) ($investimento->accumulated_return ?? 0);
            $valor = round($principal + $movimentos + $rendimentos, 2);
            $mesValor = (float) ($rendimentosMes[(int) $investimento->id] ?? 0);
            $base = round($valor - $mesValor, 2);
            $estimativa = InvestmentProjection::estimate($investimento);

            $investimento->value_today = $valor;
            $investimento->principal = round($principal, 2);
            $investimento->total_return = $rendimentos + $movimentos;
            $investimento->month_return = $mesValor;
            $investimento->month_base = $base;
            $investimento->month_percentage = $base > 0 ? round(($mesValor / $base) * 100, 4) : 0.0;
            $investimento->estimate_monthly = (float) $estimativa['monthly_amount'];
            $investimento->estimate_method = $estimativa['method'];
            $investimento->quote_rate_now = $taxa;
            $investimento->currency_code = $moeda;

            $grupos[$contaId]['investments'][] = $investimento;
            $grupos[$contaId]['invested'] += $principal;
            $grupos[$contaId]['position'] += $valor;
            $grupos[$contaId]['returns'] += $rendimentos + $movimentos;
            $grupos[$contaId]['month_return'] += $mesValor;
            $grupos[$contaId]['month_base'] += $base;
            $grupos[$contaId]['has_detail'] = true;
        }

        foreach ($grupos as $id => $grupo) {
            if (!$grupo['has_detail']) {
                // Conta sem aplicação detalhada: o saldo da conta é a posição.
                $mesConta = (float) ($avaliacoesMes[$id] ?? 0);
                $grupos[$id]['position'] = (float) $grupo['balance'];
                $grupos[$id]['invested'] = (float) $grupo['balance'];
                $grupos[$id]['month_return'] = $mesConta;
                $grupos[$id]['month_base'] = round((float) $grupo['balance'] - $mesConta, 2);
            }
            $base = (float) $grupos[$id]['month_base'];
            $grupos[$id]['month_percentage'] = $base > 0
                ? round(((float) $grupos[$id]['month_return'] / $base) * 100, 4)
                : 0.0;
        }

        // Ordem: quem tem dinheiro primeiro, depois pelo nome.
        $grupos = array_values($grupos);
        usort($grupos, static function (array $a, array $b): int {
            $pa = $a['position'];
            $pb = $b['position'];
            if (abs($pa - $pb) > 0.004) {
                return $pb <=> $pa;
            }
            return strcasecmp((string) $a['account']->name, (string) $b['account']->name);
        });

        $totais = ['invested' => 0.0, 'position' => 0.0, 'returns' => 0.0, 'month_return' => 0.0, 'month_base' => 0.0];
        foreach ($grupos as $grupo) {
            $totais['invested'] += (float) $grupo['invested'];
            $totais['position'] += (float) $grupo['position'];
            $totais['returns'] += (float) $grupo['returns'];
            $totais['month_return'] += (float) $grupo['month_return'];
            $totais['month_base'] += (float) $grupo['month_base'];
        }
        $totais['month_percentage'] = $totais['month_base'] > 0
            ? round(($totais['month_return'] / $totais['month_base']) * 100, 4)
            : 0.0;

        return [
            'groups' => $grupos,
            'totals' => $totais,
            'month' => ['year' => $ano, 'month' => $mes, 'label' => self::monthLabel($ano, $mes)],
        ];
    }

    public static function monthLabel(int $ano, int $mes): string
    {
        $meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho',
            'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        return ($meses[$mes] ?? '') . ' de ' . $ano;
    }
}
