<?php
use App\Core\Auth;
use App\Core\Flash;
use App\Core\Schema;
$usuarioLogado = Auth::user();

// Aviso de banco desatualizado: consulta no maximo a cada 5 minutos e
// guarda na sessao para nao pesar nas paginas.
$schemaPendentes = [];
if (!isset($_SESSION['_schema_pend'], $_SESSION['_schema_pend_ts'])
    || (time() - (int) $_SESSION['_schema_pend_ts']) > 300) {
    try {
        $schemaPendentes = Schema::pending();
    } catch (\Throwable $e) {
        $schemaPendentes = [];
    }
    $_SESSION['_schema_pend'] = $schemaPendentes;
    $_SESSION['_schema_pend_ts'] = time();
} elseif (is_array($_SESSION['_schema_pend'] ?? null)) {
    $schemaPendentes = $_SESSION['_schema_pend'];
}
$uriAtual = strtok($_SERVER['REQUEST_URI'], '?');

// Notificações do topo: sincroniza no máximo a cada 5 minutos (o serviço
// controla pela sessão) e já traz o contador e os últimos avisos.
$notificacoes = ['unread' => 0, 'items' => []];
if ($usuarioLogado && Schema::accessReady()) {
    try {
        $servicoNotificacoes = new \App\Services\NotificationService();
        $servicoNotificacoes->sync((int) $usuarioLogado->id);
        $notificacoes = [
            'unread' => $servicoNotificacoes->unread((int) $usuarioLogado->id),
            'items'  => $servicoNotificacoes->feed((int) $usuarioLogado->id, 8),
        ];
    } catch (\Throwable $e) {
        $notificacoes = ['unread' => 0, 'items' => []];
    }
}
$flash = null;
$flashPendentes = Flash::pull();
if ($flashPendentes) {
    $flash = ['type' => $flashPendentes[0]['type'], 'message' => $flashPendentes[0]['message']];
}

// Barra de cotações (0014): dólar, euro e USDT com a variação do dia.
// Aqui só lemos o que já está no banco — a página abre rápido e o JavaScript
// renova a cada 5 minutos por /api/ticker.
$fxTicker = [];
if ($usuarioLogado && Schema::accessReady()) {
    try {
        $fxTicker = (new \App\Services\QuoteService())->ticker();
    } catch (\Throwable $e) {
        $fxTicker = [];
    }
}
$fxNumero = static fn(float $valor): string => number_format($valor, ($valor > 0 && $valor < 1) ? 4 : 2, ',', '.');
$fxSetas = ['up' => '▲', 'down' => '▼', 'flat' => '•'];
$appName = 'SOMASE';
$menu = [
    ['/dashboard', 'Visão geral', 'home'],
    ['/lancamentos/novo', 'Novo lançamento', 'plus'],
    ['/lancamentos', 'Lançamentos', 'list'],
    ['/eventos', 'Eventos', 'layers', true],
    ['/contas', 'Contas', 'wallet'],
    ['/investimentos', 'Investimentos', 'trend'],
    ['/investimentos/tipos', 'Tipos de investimento', 'trend', true],
    ['/patrimonio', 'Patrimônio', 'layers', true],
    ['/categorias', 'Categorias', 'tag'],
    ['/formas-pagamento', 'Formas de pagamento', 'wallet', true],
    ['/centros-custo', 'Imóveis e centros', 'layers'],
    ['/relatorios', 'Relatórios', 'chart'],
];
$menuAdmin = Auth::canAccessAdmin() ? [
    ['/admin', 'Visão geral', 'shield'],
    ['/admin/usuarios', 'Usuários', 'users'],
    ['/admin/planos', 'Planos', 'credit'],
    ['/admin/funcionalidades', 'Funcionalidades', 'sparkles'],
    ['/admin/ia', 'Leitura com IA', 'sparkles'],
    ['/admin/auditoria', 'Auditoria', 'clipboard'],
] : [];

// Plano de acesso (0017): esconde do menu o módulo que o plano não libera.
// Administração nunca é filtrada. Em erro, mostra o menu completo.
$planoResumo = null;
if ($usuarioLogado && Schema::accessReady()) {
    try {
        $planoResumo = \App\Services\PlanService::resumo((int) $usuarioLogado->id);
        if (!$planoResumo['isento'] && ($planoResumo['bloqueado'] || $planoResumo['modulos'] !== null)) {
            // Plano vencido esconde os módulos; plano restrito esconde o que não libera.
            $permitidos = $planoResumo['bloqueado'] ? [] : $planoResumo['modulos'];
            $menu = array_values(array_filter($menu, static function (array $item) use ($permitidos): bool {
                $modulo = \App\Support\PlanModules::moduloDaRota($item[0]);
                return $modulo === null
                    || \App\Support\PlanModules::rotaLiberada($item[0])
                    || in_array($modulo, $permitidos, true);
            }));
        }
    } catch (\Throwable $e) {
        $planoResumo = null;
    }
}
$planoRodape = '';
if ($planoResumo && $planoResumo['plano']) {
    $planoRodape = $planoResumo['plano']->name . ' · '
        . \App\Services\PlanService::textoPrazo($planoResumo['expira'], $planoResumo['dias']);
}

// Marca apenas o item mais especifico do menu (evita dois itens ativos)
$hrefAtivo = '';
foreach (array_column(array_merge($menu, $menuAdmin), 0) as $hrefMenu) {
    $casa = $uriAtual === $hrefMenu || str_starts_with($uriAtual, rtrim($hrefMenu, '/') . '/');
    if ($casa && strlen($hrefMenu) > strlen($hrefAtivo)) {
        $hrefAtivo = $hrefMenu;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#07101f">
    <meta name="color-scheme" content="dark">
    <meta name="description" content="SOMASE — Controle Financeiro: receitas, despesas, contas e investimentos em um só lugar.">
    <meta property="og:title" content="SOMASE — Controle Financeiro">
    <meta property="og:description" content="Clareza sobre o seu dinheiro: saldo, receitas, despesas e investimentos.">
    <meta property="og:image" content="/assets/brand/somase-og.png">
    <meta property="og:type" content="website">
    <link rel="manifest" href="/manifest.json">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/icons/favicon-32.png">
    <link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <title><?= htmlspecialchars($title ?? $appName) ?> · <?= $appName ?></title>
    <link href="/assets/css/app.css" rel="stylesheet">
    <link href="/assets/css/currency.css" rel="stylesheet">
    <link href="/assets/css/panel.css" rel="stylesheet">
</head>
<body data-text-case="<?= htmlspecialchars(\App\Support\TextCase::preferencia()) ?>">
<div class="app-shell">
    <div class="mobile-backdrop" data-nav-close></div>
    <aside class="sidebar" id="app-sidebar">
        <div class="brand-row">
            <a href="/dashboard" class="brand" aria-label="SOMASE — Visão geral">
                <img src="/assets/brand/somase-wordmark-light.png" alt="SOMASE" width="136" height="30">
            </a>
            <button class="icon-button sidebar-close" type="button" data-nav-close aria-label="Fechar menu">×</button>
        </div>
        <p class="sidebar-caption">Controle Financeiro</p>
        <nav class="main-nav" aria-label="Navegação principal">
            <?php foreach ($menu as $item): [$href, $label, $icon] = $item; $sub = !empty($item[3]); ?>
                <a class="nav-item <?= $sub ? 'nav-sub' : '' ?> <?= $hrefAtivo === $href ? 'active' : '' ?>" href="<?= $href ?>"<?= $hrefAtivo === $href ? ' aria-current="page"' : '' ?>>
                    <span class="nav-icon" data-icon="<?= $icon ?>" aria-hidden="true"></span><span><?= $sub ? '↳ ' : '' ?><?= $label ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php if ($menuAdmin): ?>
            <nav class="main-nav nav-admin" aria-label="Administração">
                <p class="nav-section-title">Administração</p>
                <?php foreach ($menuAdmin as [$href, $label, $icon]): ?>
                    <a class="nav-item <?= $hrefAtivo === $href ? 'active' : '' ?>" href="<?= $href ?>"<?= $hrefAtivo === $href ? ' aria-current="page"' : '' ?>>
                        <span class="nav-icon" data-icon="<?= $icon ?>" aria-hidden="true"></span><span><?= $label ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <div class="sidebar-bottom">
            <a href="/_suporte.php" class="logout-link"><span class="nav-icon" data-icon="clipboard" aria-hidden="true"></span>Suporte técnico</a>
            <a href="/manual" class="logout-link<?= str_starts_with($uriAtual, '/manual') ? ' is-active' : '' ?>"><span class="nav-icon" data-icon="book" aria-hidden="true"></span>Manual</a>
            <a href="/logout" class="logout-link"><span class="nav-icon" data-icon="logout" aria-hidden="true"></span>Sair</a>
        </div>
    </aside>

    <div class="app-main">
        <header class="topbar">
            <button class="icon-button menu-trigger" type="button" data-nav-open aria-label="Abrir menu"><span class="hamburger"></span></button>
            <a class="topbar-brand" href="/dashboard" aria-label="SOMASE — Visão geral">
                <img src="/assets/icons/icon-192.png" alt="" width="26" height="26" aria-hidden="true">
                <img src="/assets/brand/somase-wordmark-light.png" alt="SOMASE" width="91" height="20">
            </a>
            <div class="topbar-title"><span class="eyebrow"><?= Auth::canAccessAdmin() ? 'SOMASE · Administração' : 'SOMASE' ?></span><h1><?= htmlspecialchars($title ?? '') ?></h1></div>
            <?php if ($fxTicker): ?>
                <div class="fx-ticker" data-fx-ticker data-endpoint="/api/ticker" role="group" aria-label="Cotações do dia">
                    <?php foreach ($fxTicker as $fx): $dir = (string) $fx['direction']; ?>
                        <span class="fx-item is-<?= htmlspecialchars($dir) ?>" data-fx-item="<?= htmlspecialchars((string) $fx['code']) ?>">
                            <span class="fx-arrow" data-fx-arrow aria-hidden="true"><?= $fxSetas[$dir] ?? '•' ?></span>
                            <span class="fx-name"><?= htmlspecialchars((string) $fx['label']) ?></span>
                            <span class="fx-short"><?= htmlspecialchars((string) $fx['short']) ?></span>
                            <span class="fx-cur">R$</span><strong data-fx-rate><?= $fx['rate'] > 0 ? $fxNumero((float) $fx['rate']) : '—' ?></strong>
                            <em data-fx-pct><?= ((float) $fx['change_pct'] > 0 ? '+' : '') . number_format((float) $fx['change_pct'], 2, ',', '.') ?>%</em>
                        </span>
                    <?php endforeach; ?>
                    <span class="fx-time" data-fx-time hidden></span>
                </div>
            <?php endif; ?>
            <div class="topbar-actions">
                <div class="topbar-popover" data-notif-root>
                    <button type="button" class="icon-button bell-button" data-notif-toggle aria-label="Notificações" aria-expanded="false">
                        <span class="bell-icon" data-icon="bell" aria-hidden="true"></span>
                        <span class="notif-badge<?= (int) $notificacoes['unread'] > 0 ? '' : ' is-empty' ?>" data-notif-count><?= (int) $notificacoes['unread'] > 99 ? '99+' : (int) $notificacoes['unread'] ?></span>
                    </button>
                    <div class="topbar-panel notif-panel" data-notif-panel hidden>
                        <div class="panel-head">
                            <strong>Notificações</strong>
                            <button type="button" class="link-button" data-notif-readall>Marcar todas como lidas</button>
                        </div>
                        <div class="notif-list" data-notif-list>
                            <?php if (!$notificacoes['items']): ?>
                                <p class="notif-empty">Tudo em ordem por aqui. Os avisos de vencimento, dólar e investimentos aparecem neste espaço.</p>
                            <?php else: ?>
                                <?php foreach ($notificacoes['items'] as $item): ?>
                                    <a class="notif-item level-<?= htmlspecialchars((string) $item->level) ?> <?= $item->read_at ? 'is-read' : '' ?>"
                                       href="<?= htmlspecialchars((string) ($item->url ?: '/notificacoes')) ?>"
                                       data-notif-id="<?= (int) $item->id ?>">
                                        <span class="notif-dot" aria-hidden="true"></span>
                                        <span class="notif-text">
                                            <strong><?= htmlspecialchars((string) $item->title) ?></strong>
                                            <small><?= htmlspecialchars((string) $item->message) ?></small>
                                            <em><?= htmlspecialchars(\App\Controllers\NotificationController::quando((string) $item->created_at)) ?></em>
                                        </span>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <div class="panel-foot">
                            <a href="/notificacoes">Ver todas</a>
                            <a href="/perfil?tab=notificacoes">Personalizar</a>
                        </div>
                    </div>
                </div>
                <?php if (Auth::canAccessAdmin() && str_starts_with($uriAtual, '/admin')): ?>
                    <a class="quick-add" href="/admin/usuarios" aria-label="Ver usuários"><span aria-hidden="true">◎</span><b>Usuários</b></a>
                <?php else: ?>
                    <div class="topbar-popover" data-quick-root>
                        <button type="button" class="quick-add" data-quick-toggle aria-expanded="false" aria-label="Criar novo lançamento ou evento"><span aria-hidden="true">+</span><b>Novo</b></button>
                        <div class="topbar-panel quick-panel" data-quick-panel hidden>
                            <span class="quick-panel-label">Criar</span>
                            <a href="/lancamentos/novo"><span class="nav-icon" data-icon="plus" aria-hidden="true"></span>Novo lançamento</a>
                            <a href="/eventos/novo"><span class="nav-icon" data-icon="layers" aria-hidden="true"></span>Novo evento <small>viagem, festa, obra…</small></a>
                            <a href="/contas/nova"><span class="nav-icon" data-icon="wallet" aria-hidden="true"></span>Nova conta</a>
                            <a href="/patrimonio/novo"><span class="nav-icon" data-icon="layers" aria-hidden="true"></span>Novo patrimônio</a>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="topbar-popover" data-user-root>
                    <button type="button" class="user-chip" data-user-toggle aria-label="Meu painel" aria-expanded="false">
                        <span class="avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($usuarioLogado->name ?? 'U', 0, 1))) ?></span>
                        <span class="user-chip-name"><?= htmlspecialchars($usuarioLogado->name ?? '') ?><small><?= htmlspecialchars($usuarioLogado->role_name ?? 'Usuário') ?></small></span>
                        <span class="chev" aria-hidden="true">⌄</span>
                    </button>
                    <div class="topbar-panel user-panel" data-user-panel hidden>
                        <div class="panel-user">
                            <span class="avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($usuarioLogado->name ?? 'U', 0, 1))) ?></span>
                            <div><strong><?= htmlspecialchars($usuarioLogado->name ?? '') ?></strong><small><?= htmlspecialchars($usuarioLogado->email ?? '') ?></small></div>
                        </div>
                        <?php if ($planoRodape !== ''): ?>
                            <a class="panel-plan" href="/perfil?tab=plano">
                                <span class="panel-plan-label">Plano</span>
                                <strong><?= htmlspecialchars($planoRodape) ?></strong>
                                <?php if ($planoResumo && $planoResumo['vencido']): ?><em class="tag-off">vencido</em><?php endif; ?>
                            </a>
                        <?php endif; ?>
                        <nav class="panel-links">
                            <a href="/perfil"><span class="nav-icon" data-icon="user" aria-hidden="true"></span>Meu painel</a>
                            <a href="/perfil?tab=plano"><span class="nav-icon" data-icon="credit" aria-hidden="true"></span>Meu plano</a>
                            <a href="/perfil?tab=senha"><span class="nav-icon" data-icon="lock" aria-hidden="true"></span>Alterar senha</a>
                            <a href="/perfil?tab=seguranca"><span class="nav-icon" data-icon="shield" aria-hidden="true"></span>Verificação em duas etapas
                                <?php if ((int) ($usuarioLogado->two_factor_enabled ?? 0) === 1): ?><em class="tag-on">ativo</em><?php endif; ?>
                            </a>
                            <a href="/perfil?tab=notificacoes"><span class="nav-icon" data-icon="bell" aria-hidden="true"></span>Notificações e alertas</a>
                            <a href="/manual"><span class="nav-icon" data-icon="book" aria-hidden="true"></span>Manual do sistema</a>
                        </nav>
                        <a class="panel-logout" href="/logout"><span class="nav-icon" data-icon="logout" aria-hidden="true"></span>Sair</a>
                    </div>
                </div>
            </div>
        </header>
        <main class="page-content">
            <?php if ($flash): ?><div class="flash flash-<?= htmlspecialchars($flash['type']) ?>" role="status"><?= htmlspecialchars($flash['message']) ?><button type="button" class="flash-close" data-dismiss aria-label="Fechar aviso">×</button></div><?php endif; ?>
            <?php if ($schemaPendentes): ?>
                <?php
                $pend = $schemaPendentes[0];
                $itens = array_slice($pend['missing'] ?? [], 0, 3);
                $texto = ($pend['label'] ?? $pend['file'] ?? 'migration') . ($itens ? ' — falta ' . implode(', ', $itens) : '');
                ?>
                <div class="flash flash-error" role="alert">
                    <strong>Banco desatualizado:</strong> <?= htmlspecialchars($texto) ?>.
                    <a href="/_atualizar.php" style="color:inherit;text-decoration:underline">Abrir atualizador</a>
                </div>
            <?php endif; ?>
