<?php
$money = static fn($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
$pct = static fn($value) => number_format((float) $value, 2, ',', '.') . '%';
$sinal = static fn(float $value): string => $value > 0 ? '+' : ($value < 0 ? '−' : '');
$dataBr = static fn(string $iso): string => date('d/m/Y', strtotime($iso));
$periodo = $periodo ?? ['return' => 0, 'base' => 0, 'percentage' => 0, 'count' => 0];
$totais = $totals ?? ['invested' => 0, 'position' => 0, 'returns' => 0, 'month_return' => 0, 'month_percentage' => 0];
$mesRef = $month['label'] ?? '';
$contaAberta = $contaId ?? 0;
?>
<div class="report-page">
    <section class="hero-row compact-hero report-hero">
        <div>
            <span class="eyebrow">Investimentos · relatório</span>
            <h2 class="page-heading">Relatório da carteira</h2>
            <p class="page-subtitle">Posição de cada aplicação, rendimento do período e evolução mês a mês. De <?= $dataBr($de) ?> a <?= $dataBr($ate) ?>.</p>
        </div>
        <div class="hero-actions">
            <a class="button button-ghost" href="/investimentos">‹ Voltar</a>
            <button type="button" class="button button-primary" onclick="window.print()">Imprimir / salvar PDF</button>
        </div>
    </section>

    <form method="get" action="/investimentos/relatorio" class="filter-bar report-filter">
        <label><span>De</span><input type="date" name="de" value="<?= htmlspecialchars($de) ?>"></label>
        <label><span>Até</span><input type="date" name="ate" value="<?= htmlspecialchars($ate) ?>"></label>
        <label><span>Conta</span>
            <select name="conta">
                <option value="">Todas as contas</option>
                <?php foreach ($contas as $conta): ?>
                    <option value="<?= (int) $conta->id ?>" <?= (int) $conta->id === (int) $contaAberta ? 'selected' : '' ?>><?= htmlspecialchars($conta->name) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="button button-ghost button-small" type="submit">Aplicar</button>
        <a class="action-link" href="/investimentos/relatorio">Mês atual</a>
    </form>

    <section class="metrics-grid">
        <article class="metric-card"><span class="metric-label">Patrimônio atual</span><strong class="metric-value"><?= $money($totais['position']) ?></strong><span class="metric-note">Aplicado + rendimentos</span></article>
        <article class="metric-card"><span class="metric-label">Valor investido</span><strong class="metric-value"><?= $money($totais['invested']) ?></strong><span class="metric-note">Principal das aplicações</span></article>
        <article class="metric-card metric-highlight"><span class="metric-label">Rendimento no período</span><strong class="metric-value <?= $periodo['return'] < 0 ? 'negative' : 'positive' ?>"><?= $sinal((float) $periodo['return']) . $money(abs((float) $periodo['return'])) ?></strong><span class="metric-note"><?= $pct($periodo['percentage']) ?> sobre <?= $money($periodo['base']) ?></span></article>
        <article class="metric-card"><span class="metric-label">Rendimento do mês</span><strong class="metric-value <?= $totais['month_return'] < 0 ? 'negative' : 'positive' ?>"><?= $money($totais['month_return']) ?></strong><span class="metric-note"><?= $pct($totais['month_percentage']) ?> em <?= htmlspecialchars($mesRef) ?></span></article>
        <article class="metric-card"><span class="metric-label">Rendimento acumulado</span><strong class="metric-value positive"><?= $money($totais['returns']) ?></strong><span class="metric-note">Desde o início</span></article>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">Posição por aplicação</span><h3>O que você tem hoje</h3></div><span class="metric-note"><?= (int) $periodo['count'] ?> lançamento(s) no período</span></div>
        <?php if (!$groups): ?>
            <div class="empty-state compact"><p>Nenhuma conta de investimento para o filtro escolhido.</p></div>
        <?php else: ?>
            <?php foreach ($groups as $grupo): ?>
                <h4 class="report-account"><?= htmlspecialchars($grupo['account']->name) ?> <small><?= $money($grupo['position']) ?> · <?= $pct($grupo['month_percentage']) ?> no mês</small></h4>
                <?php if (!$grupo['investments']): ?>
                    <p class="report-empty">Conta sem aplicação detalhada — posição pelo saldo da conta.</p>
                <?php else: ?>
                    <div class="data-table-wrap">
                        <table class="data-table report-table">
                            <thead><tr><th>Aplicação</th><th>Aplicado</th><th>Valor de hoje</th><th>Rendimento no período</th><th>% no período</th><th>No mês</th><th>Estimado/mês</th></tr></thead>
                            <tbody>
                            <?php foreach ($grupo['investments'] as $item): ?>
                                <?php
                                $dados = $porInvestimento[(int) $item->id] ?? ['return' => 0.0, 'initial' => 0.0, 'months' => 0];
                                $pctPeriodo = (float) $dados['initial'] > 0 ? ((float) $dados['return'] / (float) $dados['initial']) * 100 : 0.0;
                                ?>
                                <tr>
                                    <td data-label="Aplicação"><div class="transaction-name"><strong><?= htmlspecialchars($item->name) ?></strong><small><?= htmlspecialchars($item->institution) ?> · <?= htmlspecialchars($item->type_name ?? $item->investment_type) ?></small></div></td>
                                    <td data-label="Aplicado"><?= $money($item->principal) ?></td>
                                    <td data-label="Valor de hoje"><strong><?= $money($item->value_today) ?></strong></td>
                                    <td data-label="Rendimento no período" class="<?= (float) $dados['return'] < 0 ? 'negative' : 'positive' ?>"><?= $sinal((float) $dados['return']) . $money(abs((float) $dados['return'])) ?><?php if ((int) $dados['months'] > 0): ?><small class="modality-original"><?= (int) $dados['months'] ?> mês(es)</small><?php endif; ?></td>
                                    <td data-label="% no período" class="<?= $pctPeriodo < 0 ? 'negative' : 'positive' ?>"><?= $pct($pctPeriodo) ?></td>
                                    <td data-label="No mês" class="<?= (float) $item->month_return < 0 ? 'negative' : 'positive' ?>"><?= $pct($item->month_percentage) ?><small class="modality-original"><?= $money($item->month_return) ?></small></td>
                                    <td data-label="Estimado/mês"><?= $money($item->estimate_monthly) ?><small class="modality-original"><?= htmlspecialchars($item->estimate_method) ?></small></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">Evolução</span><h3>Mês a mês</h3></div><span class="metric-note">Base = patrimônio no início do mês</span></div>
        <?php if (!$meses): ?>
            <div class="empty-state compact"><p>Nenhum rendimento lançado no período. Use <strong>Atualizar valor</strong> na tela de investimentos para começar.</p></div>
        <?php else: ?>
            <div class="data-table-wrap">
                <table class="data-table report-table">
                    <thead><tr><th>Mês</th><th>Base</th><th>Rendimento</th><th>% no mês</th><th>Saldo no fim do mês</th></tr></thead>
                    <tbody>
                    <?php foreach ($meses as $mes): ?>
                        <tr>
                            <td data-label="Mês"><strong><?= htmlspecialchars(ucfirst($mes['label'])) ?></strong></td>
                            <td data-label="Base"><?= $money($mes['initial']) ?></td>
                            <td data-label="Rendimento" class="<?= (float) $mes['return'] < 0 ? 'negative' : 'positive' ?>"><?= $sinal((float) $mes['return']) . $money(abs((float) $mes['return'])) ?></td>
                            <td data-label="% no mês" class="<?= (float) $mes['percentage'] < 0 ? 'negative' : 'positive' ?>"><strong><?= $pct($mes['percentage']) ?></strong></td>
                            <td data-label="Saldo no fim do mês"><?= $money($mes['final']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><th>Total do período</th><th><?= $money($periodo['base']) ?></th><th class="<?= (float) $periodo['return'] < 0 ? 'negative' : 'positive' ?>"><?= $sinal((float) $periodo['return']) . $money(abs((float) $periodo['return'])) ?></th><th><?= $pct($periodo['percentage']) ?></th><th></th></tr></tfoot>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">Atualizações de valor</span><h3>Histórico do período</h3></div><span class="metric-note"><?= count($avaliacoes) ?> registro(s)</span></div>
        <?php if (!$avaliacoes): ?>
            <div class="empty-state compact"><p>Nenhuma atualização manual de valor no período.</p></div>
        <?php else: ?>
            <div class="data-table-wrap">
                <table class="data-table report-table">
                    <thead><tr><th>Data</th><th>Aplicação / conta</th><th>Valor anterior</th><th>Valor novo</th><th>Variação</th><th>%</th><th>No mês</th></tr></thead>
                    <tbody>
                    <?php foreach ($avaliacoes as $avaliacao): ?>
                        <tr>
                            <td data-label="Data"><?= $dataBr($avaliacao->valuation_date) ?></td>
                            <td data-label="Aplicação / conta"><?= htmlspecialchars($avaliacao->investment_name ?? $avaliacao->account_name) ?><?php if ($avaliacao->investment_name): ?><small class="modality-original"><?= htmlspecialchars($avaliacao->account_name) ?></small><?php endif; ?></td>
                            <td data-label="Valor anterior"><?= $money($avaliacao->previous_value) ?></td>
                            <td data-label="Valor novo"><strong><?= $money($avaliacao->new_value) ?></strong></td>
                            <td data-label="Variação" class="<?= (float) $avaliacao->change_amount < 0 ? 'negative' : 'positive' ?>"><?= $sinal((float) $avaliacao->change_amount) . $money(abs((float) $avaliacao->change_amount)) ?></td>
                            <td data-label="%" class="<?= (float) $avaliacao->change_percentage < 0 ? 'negative' : 'positive' ?>"><?= $pct($avaliacao->change_percentage) ?></td>
                            <td data-label="No mês"><?= $pct($avaliacao->month_return_percentage) ?><small class="modality-original"><?= $money($avaliacao->month_return_amount) ?></small></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <p class="report-foot">SOMASE · relatório gerado em <?= date('d/m/Y H:i') ?> · <?= htmlspecialchars($mesRef) ?> · valores em reais (R$).</p>
</div>
