<?php
$money = static fn($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
$restante = (float) $totals->orcamento - (float) $totals->gasto;
$filtros = ['' => 'Todos', 'active' => 'Em andamento', 'planned' => 'Planejados', 'done' => 'Encerrados', 'canceled' => 'Cancelados'];
?>
<section class="hero-row compact-hero events-hero">
    <div>
        <span class="eyebrow">Viagens, festas, obras e projetos</span>
        <h2 class="page-heading">Eventos</h2>
        <p class="page-subtitle">Crie um evento, defina um orçamento e marque cada conta nele. Tudo continua entrando em Lançamentos normalmente — o evento só organiza quanto já foi gasto e quanto falta.</p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/lancamentos?periodo=todos">Ver todos os lançamentos</a>
        <a class="button button-primary" href="/eventos/novo"><span>+</span> Novo evento</a>
    </div>
</section>

<section class="metrics-grid investment-metrics">
    <article class="metric-card metric-highlight"><span class="metric-label">Eventos ativos</span><strong class="metric-value"><?= (int) $totals->ativos ?></strong><span class="metric-note">de <?= (int) $totals->eventos ?> cadastrado(s)</span></article>
    <article class="metric-card"><span class="metric-label">Orçamento previsto</span><strong class="metric-value"><?= $money($totals->orcamento) ?></strong><span class="metric-note">Soma dos eventos com orçamento</span></article>
    <article class="metric-card"><span class="metric-label">Já gasto</span><strong class="metric-value negative"><?= $money($totals->gasto) ?></strong><span class="metric-note"><?= $money($totals->pago) ?> pago · <?= $money($totals->pendente) ?> a pagar</span></article>
    <article class="metric-card <?= $restante < 0 ? 'metric-alert' : '' ?>"><span class="metric-label"><?= $restante < 0 ? 'Acima do orçamento' : 'Ainda disponível' ?></span><strong class="metric-value <?= $restante < 0 ? 'negative' : 'positive' ?>"><?= $money(abs($restante)) ?></strong><span class="metric-note">Orçamento − gastos</span></article>
</section>

<?php if ($events): ?>
    <nav class="events-filters" aria-label="Filtrar eventos por situação">
        <?php foreach ($filtros as $chave => $rotulo): ?>
            <a class="events-filter <?= $filtro === $chave ? 'is-active' : '' ?>" href="/eventos<?= $chave !== '' ? '?situacao=' . urlencode($chave) : '' ?>"><?= htmlspecialchars($rotulo) ?></a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>

<?php if (!$events): ?>
    <section class="panel">
        <div class="empty-state">
            <span class="empty-icon">✈️</span>
            <h3><?= $filtro !== '' ? 'Nenhum evento nessa situação' : 'Crie seu primeiro evento' ?></h3>
            <p><?= $filtro !== ''
                ? 'Troque o filtro acima ou crie um evento novo.'
                : 'Uma viagem, uma festa, uma reforma ou um curso. Depois é só marcar as contas desse período e acompanhar o total.' ?></p>
            <a class="button button-primary" href="/eventos/novo">Criar evento</a>
        </div>
    </section>
<?php else: ?>
    <section class="events-grid">
        <?php foreach ($events as $evento): ?>
            <?php
            $orcamento = (float) $evento->budget;
            $gasto = (float) $evento->spent;
            $uso = $orcamento > 0 ? min(100, ($gasto / $orcamento) * 100) : 0;
            $saldo = $orcamento - $gasto;
            $estourou = $orcamento > 0 && $saldo < 0;
            ?>
            <article class="event-card<?= $estourou ? ' is-over' : '' ?>">
                <header class="event-card-head">
                    <span class="event-icon" aria-hidden="true"><?= \App\Models\Event::icone((string) $evento->kind) ?></span>
                    <div class="event-title">
                        <span class="event-kind"><?= htmlspecialchars(\App\Models\Event::tipoLabel((string) $evento->kind)) ?></span>
                        <h3><a href="/eventos/<?= (int) $evento->id ?>"><?= htmlspecialchars((string) $evento->name) ?></a></h3>
                        <?php $situacao = (string) $evento->status; ?>
                        <small><?= htmlspecialchars(\App\Models\Event::textoPeriodo($evento)) ?><?= in_array($situacao, ['done', 'canceled'], true) ? '' : ' · ' . htmlspecialchars(\App\Models\Event::textoContagem($evento)) ?></small>
                    </div>
                    <span class="event-status is-<?= htmlspecialchars((string) $evento->status) ?>"><?= htmlspecialchars(\App\Models\Event::situacaoLabel((string) $evento->status)) ?></span>
                </header>
                <div class="event-values">
                    <div><span>Gasto</span><strong class="negative"><?= $money($gasto) ?></strong></div>
                    <div><span>Orçamento</span><strong><?= $orcamento > 0 ? $money($orcamento) : 'sem orçamento' ?></strong></div>
                    <div><span><?= $estourou ? 'Excedeu' : 'Disponível' ?></span><strong class="<?= $estourou ? 'negative' : 'positive' ?>"><?= $orcamento > 0 ? $money(abs($saldo)) : '—' ?></strong></div>
                </div>
                <?php if ($orcamento > 0): ?>
                    <div class="event-budget">
                        <div class="event-bar"><span style="width: <?= number_format($uso, 2, '.', '') ?>%"></span></div>
                        <small><?= number_format($uso, 0, ',', '.') ?>% do orçamento usado · <?= $money((float) $evento->pending) ?> a pagar</small>
                    </div>
                <?php else: ?>
                    <p class="event-note">Sem orçamento definido — <?= $money((float) $evento->pending) ?> ainda a pagar.</p>
                <?php endif; ?>
                <footer class="event-card-foot">
                    <span class="event-count"><?= (int) $evento->entries ?> lançamento(s)</span>
                    <div class="event-actions">
                        <a class="event-link" href="/lancamentos?evento=<?= (int) $evento->id ?>&amp;periodo=todos">Lançamentos</a>
                        <a class="event-link" href="/lancamentos/novo?evento=<?= (int) $evento->id ?>">+ Conta</a>
                        <a class="button button-secondary button-small" href="/eventos/<?= (int) $evento->id ?>">Abrir</a>
                    </div>
                </footer>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
