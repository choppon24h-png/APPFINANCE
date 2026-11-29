<?php
$money = static fn($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
$pct = static fn($value) => number_format((float) $value, 2, ',', '.') . '%';
$data = static fn($value) => $value ? date('d/m/Y', strtotime((string) $value)) : '—';
?>
<section class="hero-row compact-hero patrimony-hero">
    <div>
        <a class="back-link" href="/patrimonio">‹ Voltar para o patrimônio</a>
        <span class="eyebrow">Relatório</span>
        <h2 class="page-heading">Patrimônio: entradas, saídas e valorização</h2>
        <p class="page-subtitle">Emitido em <?= htmlspecialchars($hoje) ?>. Os valores consideram o valor de compra de cada bem, os custos e as receitas vinculadas.</p>
    </div>
    <div class="hero-actions">
        <button type="button" class="button button-ghost" onclick="window.print()">Imprimir</button>
        <a class="button button-primary" href="/patrimonio/novo">Novo patrimônio</a>
    </div>
</section>

<section class="metrics-grid investment-metrics">
    <article class="metric-card"><span class="metric-label">Bens cadastrados</span><strong class="metric-value"><?= (int) $totals->quantidade ?></strong><span class="metric-note"><?= (int) $totals->ativos ?> em andamento</span></article>
    <article class="metric-card"><span class="metric-label">Valor dos bens</span><strong class="metric-value"><?= $money($totals->valor_bens) ?></strong><span class="metric-note">Soma do valor de compra</span></article>
    <article class="metric-card"><span class="metric-label">Custos extras</span><strong class="metric-value negative"><?= $money($totals->custos) ?></strong><span class="metric-note">Investido além da compra</span></article>
    <article class="metric-card"><span class="metric-label">Receitas</span><strong class="metric-value positive"><?= $money($totals->receitas) ?></strong><span class="metric-note">Abatidas do investido</span></article>
</section>

<section class="metrics-grid investment-metrics">
    <article class="metric-card metric-highlight"><span class="metric-label">Total investido</span><strong class="metric-value"><?= $money($totals->investido) ?></strong><span class="metric-note">Bens + custos − receitas</span></article>
    <article class="metric-card"><span class="metric-label">Valorização esperada/ano</span><strong class="metric-value positive"><?= $money($totals->valorizacao_anual) ?></strong><span class="metric-note">Somando todos os bens</span></article>
    <article class="metric-card"><span class="metric-label">Projeção 12 meses</span><strong class="metric-value"><?= $money($totals->projecao_12m) ?></strong><span class="metric-note">Investido + valorização</span></article>
    <article class="metric-card"><span class="metric-label">Média sugerida de venda</span><strong class="metric-value"><?= $money($totals->sugestao_venda) ?></strong><span class="metric-note">Base para negociação</span></article>
</section>

<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Consolidado</span><h3>Um bem por linha</h3></div></div>
    <?php if (!$assets): ?>
        <div class="empty-state"><span class="empty-icon">🏛️</span><h3>Nada para relatar ainda</h3><p>Cadastre um bem para ver o relatório.</p><a class="button button-primary" href="/patrimonio/novo">Cadastrar patrimônio</a></div>
    <?php else: ?>
        <div class="data-table-wrap">
            <table class="data-table patrimony-report-table">
                <thead>
                    <tr>
                        <th>Bem</th><th>Tipo</th><th class="align-right">Compra</th><th class="align-right">Custos</th>
                        <th class="align-right">Receitas</th><th class="align-right">Investido</th>
                        <th class="align-right">Retorno</th><th class="align-right">Valorização/ano</th><th class="align-right">Venda sugerida</th><th>Situação</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($assets as $bem): ?>
                    <tr>
                        <td data-label="Bem"><a href="/patrimonio/<?= (int) $bem->id ?>"><?= htmlspecialchars($bem->name) ?></a><small class="patrimony-since">desde <?= $data($bem->purchase_date) ?></small></td>
                        <td data-label="Tipo"><?= htmlspecialchars($bem->asset_type) ?></td>
                        <td data-label="Compra" class="align-right"><?= $money($bem->purchase_value) ?></td>
                        <td data-label="Custos" class="align-right negative"><?= $money($bem->custos) ?></td>
                        <td data-label="Receitas" class="align-right positive"><?= $money($bem->receitas) ?></td>
                        <td data-label="Investido" class="align-right"><strong><?= $money($bem->investido) ?></strong></td>
                        <td data-label="Retorno" class="align-right"><?= $bem->expected_return_mode === 'value' ? $money($bem->expected_return_value) : $pct($bem->expected_return_value) ?>/<?= htmlspecialchars(strtolower($bem->retorno_periodo_label)) ?><small class="patrimony-since"><?= $pct($bem->retorno_pct_ano) ?> a.a.</small></td>
                        <td data-label="Valorização" class="align-right positive"><?= $money($bem->valorizacao_anual) ?></td>
                        <td data-label="Venda sugerida" class="align-right"><?= $money($bem->sugestao_venda) ?></td>
                        <td data-label="Situação"><span class="patrimony-status is-<?= htmlspecialchars($bem->status) ?>"><?= htmlspecialchars($bem->situacao_label) ?></span><?php if ($bem->alerta): ?><small class="patrimony-alert-tag">⚠ teto</small><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="2">Total</th>
                        <th class="align-right"><?= $money($totals->valor_bens) ?></th>
                        <th class="align-right"><?= $money($totals->custos) ?></th>
                        <th class="align-right"><?= $money($totals->receitas) ?></th>
                        <th class="align-right"><?= $money($totals->investido) ?></th>
                        <th></th>
                        <th class="align-right"><?= $money($totals->valorizacao_anual) ?></th>
                        <th class="align-right"><?= $money($totals->sugestao_venda) ?></th>
                        <th></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($grupos): ?>
<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Por grupo</span><h3>Imóveis, veículos e outros bens</h3></div></div>
    <table class="data-table">
        <thead><tr><th>Grupo</th><th class="align-right">Bens</th><th class="align-right">Custos</th><th class="align-right">Receitas</th><th class="align-right">Investido</th></tr></thead>
        <tbody>
        <?php foreach ($grupos as $grupo): ?>
            <tr>
                <td data-label="Grupo"><?= htmlspecialchars($grupo->grupo) ?></td>
                <td data-label="Bens" class="align-right"><?= (int) $grupo->quantidade ?></td>
                <td data-label="Custos" class="align-right negative"><?= $money($grupo->custos) ?></td>
                <td data-label="Receitas" class="align-right positive"><?= $money($grupo->receitas) ?></td>
                <td data-label="Investido" class="align-right"><strong><?= $money($grupo->investido) ?></strong></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>

<section class="panel patrimony-method">
    <div class="panel-heading"><div><span class="eyebrow">Como calculamos</span><h3>Notas do relatório</h3></div></div>
    <ul>
        <li><strong>Investido</strong> = valor de compra + custos extras − receitas vinculadas. As parcelas da compra a prazo aparecem em Lançamentos para pagamento, mas não somam de novo (o valor de compra já está no bem).</li>
        <li><strong>Retorno esperado</strong> é o que você informou (percentual ou valor) no período escolhido, convertido para ano: semanal × 52, mensal × 12, anual × 1.</li>
        <li><strong>Valorização</strong> usa juros simples sobre o total investido. <strong>Projeção 12 meses</strong> = investido + valorização de um ano.</li>
        <li><strong>Média sugerida de venda</strong> = projeção de 12 meses. É referência de negociação, não promessa de mercado.</li>
        <li><strong>Teto</strong> avisa quando o investido passa do percentual definido sobre o valor de compra (ou do valor fixo informado).</li>
    </ul>
</section>
