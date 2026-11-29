<?php
use App\Controllers\NotificationController;
$rotulos = [
    'vencimento'   => 'Vencimento',
    'dolar'        => 'Dólar',
    'investimento' => 'Investimento',
    'saldo'        => 'Saldo',
    'geral'        => 'Geral',
];
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Avisos do sistema</span>
        <h2 class="page-heading">Notificações</h2>
        <p class="page-subtitle">Vencimentos, faturas, cotação do dólar e movimentos dos seus investimentos — tudo em um só lugar.
            <?= $naoLidas > 0 ? '<strong>' . (int) $naoLidas . ($naoLidas === 1 ? ' não lida' : ' não lidas') . '</strong>.' : 'Nada pendente de leitura.' ?>
        </p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/perfil?tab=notificacoes">Personalizar alertas</a>
        <form method="post" action="/notificacoes/teste">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <button class="button button-ghost button-small" type="submit">Aviso de teste</button>
        </form>
    </div>
</section>

<section class="panel">
    <div class="panel-heading">
        <div class="toggle-links">
            <a class="<?= $filtro !== 'nao-lidas' ? 'active' : '' ?>" href="/notificacoes">Todas (<?= (int) $total ?>)</a>
            <a class="<?= $filtro === 'nao-lidas' ? 'active' : '' ?>" href="/notificacoes?filtro=nao-lidas">Não lidas (<?= (int) $naoLidas ?>)</a>
        </div>
        <div class="hero-actions">
            <form method="post" action="/notificacoes/lidas">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <button class="button button-ghost button-small" type="submit">Marcar todas como lidas</button>
            </form>
            <?php if ($itens): ?>
            <form method="post" action="/notificacoes/limpar" onsubmit="return confirm('Remover todas as notificações? Os alertas do dia podem voltar a ser gerados.');">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <button class="button button-ghost button-small" type="submit">Limpar caixa</button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$itens): ?>
        <div class="empty-state">
            <span class="empty-icon">✦</span>
            <h3>Nada por aqui</h3>
            <p>Quando houver conta vencendo, dólar fora da faixa ou investimento variando, o aviso aparece neste espaço e no sino do topo.</p>
            <a class="button button-primary" href="/perfil?tab=notificacoes">Configurar notificações</a>
        </div>
    <?php else: ?>
        <ul class="notif-page-list">
            <?php foreach ($itens as $item): ?>
                <li class="notif-row level-<?= htmlspecialchars((string) $item->level) ?> <?= $item->read_at ? 'is-read' : '' ?>">
                    <span class="notif-dot" aria-hidden="true"></span>
                    <div class="notif-row-body">
                        <div class="notif-row-head">
                            <strong><?= htmlspecialchars((string) $item->title) ?></strong>
                            <span class="currency-chip is-muted"><?= htmlspecialchars($rotulos[$item->kind] ?? 'Geral') ?></span>
                            <em><?= htmlspecialchars(NotificationController::quando((string) $item->created_at)) ?></em>
                        </div>
                        <p><?= htmlspecialchars((string) $item->message) ?></p>
                        <div class="notif-row-actions">
                            <?php if (!empty($item->url)): ?><a class="link-button" href="<?= htmlspecialchars((string) $item->url) ?>">Abrir</a><?php endif; ?>
                            <?php if (!$item->read_at): ?>
                                <form method="post" action="/notificacoes/<?= (int) $item->id ?>/lida">
                                    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                    <button class="link-button" type="submit">Marcar como lida</button>
                                </form>
                            <?php else: ?>
                                <span class="muted-text">Lida</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
