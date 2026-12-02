<?php
namespace App\Support;

/**
 * Catálogo dos módulos que um plano pode liberar.
 *
 * É a única fonte de verdade: a tela de planos monta os checkboxes daqui, o
 * menu esconde o que o plano não libera e o middleware bloqueia a rota.
 * Para liberar um módulo novo, acrescente uma linha em MODULOS e (se a rota
 * tiver prefixo próprio) em ROTAS.
 */
class PlanModules
{
    /** chave => [rótulo, descrição, ícone do menu] */
    public const MODULOS = [
        'dashboard' => [
            'label' => 'Visão geral',
            'desc'  => 'Painel com saldos, resumo do mês, alertas e patrimônio.',
            'icon'  => 'home',
        ],
        'transactions' => [
            'label' => 'Lançamentos',
            'desc'  => 'Receitas, despesas, transferências, parcelas, faturas de cartão e importação de extrato.',
            'icon'  => 'list',
        ],
        'events' => [
            'label' => 'Eventos',
            'desc'  => 'Agrupa as contas de uma viagem, festa, obra ou projeto, com orçamento e totais.',
            'icon'  => 'layers',
        ],
        'accounts' => [
            'label' => 'Contas e cartões',
            'desc'  => 'Contas correntes, poupança, investimento, cartão de crédito e modalidades.',
            'icon'  => 'wallet',
        ],
        'investments' => [
            'label' => 'Investimentos',
            'desc'  => 'Carteira, tipos de investimento, rendimentos e resgates.',
            'icon'  => 'trend',
        ],
        'patrimony' => [
            'label' => 'Patrimônio',
            'desc'  => 'Bens, custos vinculados, valorização esperada e relatório do patrimônio.',
            'icon'  => 'layers',
        ],
        'catalogs' => [
            'label' => 'Cadastros auxiliares',
            'desc'  => 'Categorias, formas de pagamento e centros de custo/imóveis.',
            'icon'  => 'tag',
        ],
        'reports' => [
            'label' => 'Relatórios',
            'desc'  => 'Relatórios por período, categoria e exportação em CSV.',
            'icon'  => 'chart',
        ],
        'notifications' => [
            'label' => 'Notificações',
            'desc'  => 'Avisos de vencimento, cotações e alertas personalizados.',
            'icon'  => 'bell',
        ],
        'manual' => [
            'label' => 'Manual do sistema',
            'desc'  => 'Guia completo de uso, sempre atualizado.',
            'icon'  => 'book',
        ],
    ];

    /**
     * Prefixo de rota => módulo. A ordem importa: o primeiro que casar vale.
     */
    public const ROTAS = [
        '/dashboard'        => 'dashboard',
        '/lancamentos'      => 'transactions',
        '/cartoes'          => 'transactions',
        '/transferencias'   => 'transactions',
        '/eventos'          => 'events',
        '/contas'           => 'accounts',
        '/investimentos'    => 'investments',
        '/patrimonio'       => 'patrimony',
        '/categorias'       => 'catalogs',
        '/formas-pagamento' => 'catalogs',
        '/centros-custo'    => 'catalogs',
        '/relatorios'       => 'reports',
        '/notificacoes'     => 'notifications',
        '/manual'           => 'manual',
    ];

    /**
     * Rotas sempre liberadas, mesmo com o plano vencido: o usuário precisa
     * conseguir ver o plano, inserir o voucher, ler o manual e sair.
     */
    public const SEMPRE_LIBERADAS = [
        '/perfil',
        '/plano',
        '/logout',
        '/manual',
        '/notificacoes',
        '/boas-vindas',
        '/selecionar-empresa',
        '/api/notificacoes',
    ];

    /** @return array<int,string> chaves válidas */
    public static function chaves(): array
    {
        return array_keys(self::MODULOS);
    }

    public static function rotulo(string $chave): string
    {
        return self::MODULOS[$chave]['label'] ?? $chave;
    }

    /** Módulo dono da rota (ou null quando a rota é livre). */
    public static function moduloDaRota(string $uri): ?string
    {
        foreach (self::ROTAS as $prefixo => $modulo) {
            if ($uri === $prefixo || str_starts_with($uri, rtrim($prefixo, '/') . '/')) {
                return $modulo;
            }
        }
        return null;
    }

    public static function rotaLiberada(string $uri): bool
    {
        foreach (self::SEMPRE_LIBERADAS as $prefixo) {
            if ($uri === $prefixo || str_starts_with($uri, rtrim($prefixo, '/') . '/')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Normaliza a lista vinda do formulário/banco.
     * null ou '*' => todos os módulos liberados.
     *
     * @return array<int,string>|null
     */
    public static function normalizar(mixed $modulos): ?array
    {
        if ($modulos === null || $modulos === '' || $modulos === '*') {
            return null;
        }
        if (is_string($modulos)) {
            $decodificado = json_decode($modulos, true);
            $modulos = is_array($decodificado) ? $decodificado : explode(',', $modulos);
        }
        if (!is_array($modulos)) {
            return null;
        }
        $limpos = [];
        foreach ($modulos as $m) {
            $chave = is_string($m) ? trim($m) : '';
            if ($chave !== '' && isset(self::MODULOS[$chave])) {
                $limpos[$chave] = true;
            }
        }
        $limpos = array_keys($limpos);
        if (!$limpos || count($limpos) === count(self::MODULOS)) {
            return null; // tudo liberado é representado por NULL
        }
        return array_values(array_intersect(self::chaves(), $limpos));
    }
}
