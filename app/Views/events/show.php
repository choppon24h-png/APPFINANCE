<?php
$money = static fn($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
$orcamento = (float) $event->budget;
$gasto = (float) $event->spent;
$saldo = $orcamento - $gasto;
$uso = $orcamento > 0 ? min(100, ($gasto / $orcamento) * 100) : 0;
$estourou = $orcamento > 0 && $saldo < 0;
$totalCategorias = 0.0;
foreach ($porCategoria as $linha) {
    $totalCategorias += (float) $linha->total;
}
$csrf = htmlspecialchars($_SESSION['csrf_token'] ?? '');
?>
<section class="hero-row compact-hero event-hero">
    <div>
        <a class="back-link" href="/eventos">‹ Todos os eventos</a>
        <span class="eyebrow"><?= \App\Models\Event::icone((string) $event->kind) ?> <?= htmlspecialchars(\App\Models\Event::tipoLabel((string) $event->kind)) ?> · <?= htmlspecialchars(\App\Models\Event::situacaoLabel((string) $event->status)) ?></span>
        <h2 class="page-heading"><?= htmlspecialchars((string) $event->name) ?></h2>
        <p class="page-subtitle">
            <?= htmlspecialchars(\App\Models\Event::textoPeriodo($event)) ?> · <?= htmlspecialchars(\App\Models\Event::textoContagem($event)) ?>
            <?php if (!empty($event->description)): ?> · <?= htmlspecialchars((string) $event->description) ?><?php endif; ?>
        </p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/lancamentos?evento=<?= (int) $event->id ?>&periodo=todos">Ver em Lançamentos</a>
        <a class="button button-ghost" href="/eventos/<?= (int) $event->id ?>/editar">Editar</a>
        <a class="button button-primary" href="/lancamentos/novo?evento=<?= (int) $event->id ?>"><span>+</span> Conta deste evento</a>
    </div>
</section>

<section class="metrics-grid investment-metrics">
    <article class="metric-card metric-highlight"><span class="metric-label">Gasto no evento</span><strong class="metric-value negative"><?= $money($gasto) ?></strong><span class="metric-note"><?= $money((float) $event->paid) ?> pago · <?= $money((float) $event->pending) ?> a pagar</span></article>
    <article class="metric-card"><span class="metric-label">Orçamento</span><strong class="metric-value"><?= $orcamento > 0 ? $money($orcamento) : 'Não definido' ?></strong><span class="metric-note"><?= $orcamento > 0 ? number_format($uso, 0, ',', '.') . '% usado' : 'Sem limite previsto' ?></span></article>
    <article class="metric-card <?= $estourou ? 'metric-alert' : '' ?>"><span class="metric-label"><?= $estourou ? 'Acima do orçamento' : 'Disponível' ?></span><strong class="metric-value <?= $estourou ? 'negative' : 'positive' ?>"><?= $orcamento > 0 ? $money(abs($saldo)) : '—' ?></strong><span class="metric-note"><?= $orcamento > 0 ? 'Orçamento − gastos' : 'Defina um orçamento para acompanhar' ?></span></article>
    <article class="metric-card"><span class="metric-label">Lançamentos</span><strong class="metric-value"><?= (int) $event->entries ?></strong><span class="metric-note">Receitas: <?= $money((float) $event->income) ?></span></article>
</section>

<?php if ($orcamento > 0): ?>
    <div class="event-budget event-budget-wide">
        <div class="event-bar<?= $estourou ? ' is-over' : '' ?>"><span style="width: <?= number_format($uso, 2, '.', '') ?>%"></span></div>
        <small><?= number_format($uso, 0, ',', '.') ?>% do orçamento de <?= $money($orcamento) ?> já usado</small>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Contas do evento</span><h3><?= count($entries) ?> lançamento(s)</h3></div>
        <div class="event-panel-actions">
            <form method="post" action="/eventos/<?= (int) $event->id ?>/situacao">
                <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="status" value="<?= (string) $event->status === 'done' ? 'active' : 'done' ?>">
                <button class="button button-ghost button-small" type="submit"><?= (string) $event->status === 'done' ? 'Reabrir evento' : 'Encerrar evento' ?></button>
            </form>
            <a class="button button-secondary button-small" href="/lancamentos/novo?evento=<?= (int) $event->id ?>">+ Conta</a>
        </div>
    </div>

    <?php if (!$entries): ?>
        <div class="empty-state">
            <span class="empty-icon">🧾</span>
            <h3>Nenhuma conta neste evento ainda</h3>
            <p>Use o botão <b>+ Conta deste evento</b> ou marque o evento em qualquer lançamento. As contas entram nas suas contas e categorias de sempre.</p>
            <a class="button button-primary" href="/lancamentos/novo?evento=<?= (int) $event->id ?>">Lançar a primeira conta</a>
        </div>
    <?php else: ?>
        <div class="transaction-table-wrap">
            <table class="data-table">
                <thead><tr><th>Data</th><th>Vencimento</th><th>Descrição</th><th>Categoria</th><th>Conta</th><th>Status</th><th class="align-right">Valor</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($entries as $item): ?>
                    <tr>
                        <td data-label="Data"><?= date('d/m/Y', strtotime((string) $item->transaction_date)) ?></td>
                        <td data-label="Vencimento"><?= !empty($item->due_date) ? date('d/m/Y', strtotime((string) $item->due_date)) : '—' ?></td>
                        <td data-label="Descrição">
                            <div class="transaction-name">
                                <span class="type-dot <?= htmlspecialchars((string) $item->type) ?>"></span>
                                <strong><?= htmlspecialchars((string) $item->description) ?></strong>
                                <?php if (!empty($item->cost_center_name)): ?><small class="transaction-center"><?= ($item->cost_center_kind ?? '') === 'property' ? '🏠' : '🏷️' ?> <?= htmlspecialchars((string) $item->cost_center_name) ?></small><?php endif; ?>
                            </div>
                        </td>
                        <td data-label="Categoria"><?= htmlspecialchars((string) ($item->category_name ?? '—')) ?></td>
                        <td data-label="Conta"><?= htmlspecialchars((string) $item->account_name) ?></td>
                        <td data-label="Status"><span class="status-badge status-<?= htmlspecialchars((string) $item->status) ?>"><?= htmlspecialchars($statusLabels[$item->status] ?? (string) $item->status) ?></span></td>
                        <td data-label="Valor" class="align-right amount <?= $item->type === 'income' ? 'positive' : ($item->type === 'expense' ? 'negative' : '') ?>"><?= $item->type === 'income' ? '+' : ($item->type === 'expense' ? '-' : '') ?><?= $money($item->amount) ?></td>
                        <td class="row-actions"><a class="pay-button" href="/lancamentos/<?= (int) $item->id ?>/editar" title="Editar lançamento">Editar</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($porCategoria): ?>
    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">Para onde foi o dinheiro</span><h3>Gastos por categoria</h3></div></div>
        <ul class="event-breakdown">
            <?php foreach ($porCategoria as $linha): ?>
                <?php $parte = $totalCategorias > 0 ? ((float) $linha->total / $totalCategorias) * 100 : 0; ?>
                <li>
                    <div class="event-breakdown-line">
                        <span><?= htmlspecialchars((string) $linha->categoria) ?></span>
                        <b><?= $money($linha->total) ?></b>
                    </div>
                    <div class="event-bar"><span style="width: <?= number_format(min(100, $parte), 2, '.', '') ?>%"></span></div>
                    <small><?= (int) $linha->itens ?> lançamento(s) · <?= number_format($parte, 0, ',', '.') ?>% do total</small>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
