<?php
$money = static fn($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
$pct = static fn($value) => number_format((float) $value, 2, ',', '.') . '%';
$csrf = htmlspecialchars($_SESSION['csrf_token'] ?? '');
?>
<section class="hero-row compact-hero patrimony-hero">
    <div>
        <span class="eyebrow">Bens, custos e valorização</span>
        <h2 class="page-heading">Patrimônio</h2>
        <p class="page-subtitle">Cada bem com o valor de compra, os gastos que você vinculou e quanto ele deve valer com o rendimento esperado.</p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/patrimonio/relatorio">Relatório de patrimônio</a>
        <a class="button button-primary" href="/patrimonio/novo"><span>+</span> Novo patrimônio</a>
    </div>
</section>

<section class="metrics-grid investment-metrics">
    <article class="metric-card"><span class="metric-label">Valor dos bens</span><strong class="metric-value"><?= $money($totals->valor_bens) ?></strong><span class="metric-note"><?= (int) $totals->quantidade ?> bem(ns) · <?= (int) $totals->ativos ?> em andamento</span></article>
    <article class="metric-card metric-highlight"><span class="metric-label">Total investido</span><strong class="metric-value"><?= $money($totals->investido) ?></strong><span class="metric-note">Bens + custos − receitas</span></article>
    <article class="metric-card"><span class="metric-label">Custos vinculados</span><strong class="metric-value negative"><?= $money($totals->custos) ?></strong><span class="metric-note">Muro, escritura, reforma…</span></article>
    <article class="metric-card"><span class="metric-label">Receitas do bem</span><strong class="metric-value positive"><?= $money($totals->receitas) ?></strong><span class="metric-note">Aluguéis e vendas parciais</span></article>
</section>

<section class="metrics-grid investment-metrics">
    <article class="metric-card"><span class="metric-label">Valorização esperada</span><strong class="metric-value positive"><?= $money($totals->valorizacao_anual) ?></strong><span class="metric-note">Por ano, pelas taxas informadas</span></article>
    <article class="metric-card"><span class="metric-label">Projeção em 12 meses</span><strong class="metric-value"><?= $money($totals->projecao_12m) ?></strong><span class="metric-note">Investido + valorização</span></article>
    <article class="metric-card"><span class="metric-label">Média sugerida de venda</span><strong class="metric-value"><?= $money($totals->sugestao_venda) ?></strong><span class="metric-note">Referência para negociação</span></article>
    <article class="metric-card <?= (int) $totals->alertas > 0 ? 'metric-alert' : '' ?>"><span class="metric-label">Tetos atingidos</span><strong class="metric-value"><?= (int) $totals->alertas ?></strong><span class="metric-note"><?= (int) $totals->alertas > 0 ? 'Revise o investimento' : 'Nenhum alerta agora' ?></span></article>
</section>

<?php if ($totals->alertas > 0): ?>
    <div class="patrimony-alert">
        <strong>⚠ Teto de investimento atingido.</strong>
        <?= (int) $totals->alertas === 1 ? 'Um bem chegou ao limite que você definiu.' : (int) $totals->alertas . ' bens chegaram ao limite que você definiu.' ?>
        Confira a barra de progresso em cada cartão abaixo.
    </div>
<?php endif; ?>

<?php if ($grupos): ?>
    <section class="patrimony-groups">
        <?php foreach ($grupos as $grupo): ?>
            <article class="patrimony-group-card">
                <span class="metric-label"><?= htmlspecialchars($grupo->grupo) ?></span>
                <strong><?= $money($grupo->investido) ?></strong>
                <small><?= (int) $grupo->quantidade ?> bem(ns) · custos <?= $money($grupo->custos) ?> · receitas <?= $money($grupo->receitas) ?></small>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php if (!$assets): ?>
    <section class="panel">
        <div class="empty-state">
            <span class="empty-icon">🏛️</span>
            <h3>Cadastre seu primeiro bem</h3>
            <p>Casa, apartamento, lote, carro, moto ou qualquer bem que você queira acompanhar. Depois é só vincular os gastos e as receitas em Lançamentos.</p>
            <a class="button button-primary" href="/patrimonio/novo">Cadastrar patrimônio</a>
        </div>
    </section>
<?php else: ?>
    <section class="patrimony-grid">
        <?php foreach ($assets as $bem): ?>
            <article class="patrimony-card<?= $bem->alerta ? ' is-alert' : '' ?>">
                <header>
                    <div>
                        <span class="patrimony-kind"><?= htmlspecialchars($bem->grupo_label) ?> · <?= htmlspecialchars($bem->asset_type) ?></span>
                        <h3><a href="/patrimonio/<?= (int) $bem->id ?>"><?= htmlspecialchars($bem->name) ?></a></h3>
                    </div>
                    <span class="patrimony-status is-<?= htmlspecialchars($bem->status) ?>"><?= htmlspecialchars($bem->situacao_label) ?></span>
                </header>

                <div class="patrimony-values">
                    <div><span>Valor do bem</span><strong><?= $money($bem->purchase_value) ?></strong></div>
                    <div><span>Investido</span><strong class="positive"><?= $money($bem->investido) ?></strong></div>
                </div>

                <div class="patrimony-breakdown">
                    <span>Custos <b class="negative"><?= $money($bem->custos) ?></b></span>
                    <span>Receitas <b class="positive"><?= $money($bem->receitas) ?></b></span>
                    <?php if ($bem->tem_parcelas): ?><span>Parcelas <b><?= (int) $bem->parcelas_pagas ?>/<?= (int) $bem->parcelas_total ?></b></span><?php endif; ?>
                </div>

                <div class="patrimony-return">
                    <span>Retorno esperado</span>
                    <strong><?= $bem->expected_return_mode === 'value' ? $money($bem->expected_return_value) : $pct($bem->expected_return_value) ?> / <?= htmlspecialchars(strtolower($bem->retorno_periodo_label)) ?></strong>
                    <small><?= $pct($bem->retorno_pct_ano) ?> ao ano · <?= $money($bem->valorizacao_mensal) ?> por mês</small>
                </div>

                <div class="patrimony-projection">
                    <span>Projeção 12 meses</span><strong><?= $money($bem->projecao_12m) ?></strong>
                    <small>Venda sugerida <?= $money($bem->sugestao_venda) ?></small>
                </div>

                <?php if ($bem->teto > 0): ?>
                    <div class="patrimony-ceiling<?= $bem->alerta ? ' is-hit' : '' ?>">
                        <div class="patrimony-ceiling-head">
                            <span>Teto <?= $money($bem->teto) ?></span>
                            <b><?= $pct($bem->progresso_teto) ?></b>
                        </div>
                        <div class="patrimony-bar"><span style="width: <?= min(100, (float) $bem->progresso_teto) ?>%"></span></div>
                        <?php if ($bem->alerta): ?><small>⚠ Teto atingido — hora de revisar o investimento.</small><?php endif; ?>
                    </div>
                <?php endif; ?>

                <footer class="patrimony-actions">
                    <a class="button button-ghost button-small" href="/patrimonio/<?= (int) $bem->id ?>">Abrir</a>
                    <a class="button button-ghost button-small" href="/patrimonio/<?= (int) $bem->id ?>/editar">Editar</a>
                    <form method="post" action="/patrimonio/<?= (int) $bem->id ?>/excluir" onsubmit="return confirm('Excluir este patrimônio? Os lançamentos continuam em Lançamentos, apenas sem o vínculo.');">
                        <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
                        <button type="submit" class="button button-danger button-small">Excluir</button>
                    </form>
                </footer>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
