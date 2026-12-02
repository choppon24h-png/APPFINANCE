<?php
$money = static fn($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
$pct = static fn($value) => number_format((float) $value, 2, ',', '.') . '%';
$sinal = static fn(float $value): string => $value > 0 ? '+' : ($value < 0 ? '−' : '');
$valorHoje = $valorHoje ?? (float) $investment->amount_invested;
$avaliacoes = $avaliacoes ?? [];
?>
<section class="form-intro">
    <a class="back-link" href="/investimentos">‹ Voltar para investimentos</a>
    <span class="eyebrow"><?= htmlspecialchars($investment->institution) ?> · <?= htmlspecialchars($investment->account_name ?? '') ?></span>
    <h2 class="page-heading"><?= htmlspecialchars($investment->name) ?></h2>
    <p class="page-subtitle">Evolução dos rendimentos e das atualizações de valor, mês a mês.</p>
</section>
<section class="metrics-grid">
    <article class="metric-card"><span class="metric-label">Aplicado</span><strong class="metric-value"><?= $money($investment->amount_invested) ?></strong><span class="metric-note">Valor original</span></article>
    <article class="metric-card"><span class="metric-label">Valor de hoje</span><strong class="metric-value"><?= $money($valorHoje) ?></strong><span class="metric-note">Aplicado + rendimentos</span></article>
    <article class="metric-card metric-highlight"><span class="metric-label">Estimativa do mês</span><strong class="metric-value positive"><?= $money($estimativa['monthly_amount'] ?? 0) ?></strong><span class="metric-note"><?= htmlspecialchars($estimativa['method'] ?? '—') ?></span></article>
</section>
<?php if (!empty($estimativa) && ($estimativa['available'] ?? false) && $estimativa['monthly_amount'] > 0): ?>
    <div class="estimate-callout compact">
        <div>
            <span class="eyebrow">Estimativa do mês</span>
            <strong><?= $money($estimativa['monthly_amount']) ?></strong>
            <small><?= htmlspecialchars($estimativa['method']) ?> · patrimônio de <?= $money($estimativa['principal']) ?></small>
        </div>
        <a class="button button-ghost button-small" href="/investimentos/<?= (int) $investment->id ?>/rendimento?estimado=1">Lançar estimado</a>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Histórico</span><h3>Rendimentos registrados</h3></div><a href="/investimentos/<?= (int) $investment->id ?>/rendimento" class="button button-primary">+ Registrar rendimento</a></div>
    <?php if (!$returns): ?>
        <div class="empty-state compact"><span class="empty-icon">↗</span><p>Nenhum rendimento foi informado para este investimento.</p></div>
    <?php else: ?>
        <div class="data-table-wrap"><table class="data-table"><thead><tr><th>Período</th><th>Valor inicial</th><th>Rendimento</th><th>Rentabilidade</th><th>Valor final</th></tr></thead><tbody>
            <?php foreach ($returns as $row): ?>
                <tr>
                    <td data-label="Período"><strong><?= str_pad((string) $row->reference_month, 2, '0', STR_PAD_LEFT) ?>/<?= (int) $row->reference_year ?></strong></td>
                    <td data-label="Valor inicial"><?= $money($row->initial_value) ?></td>
                    <td data-label="Rendimento" class="<?= (float) $row->return_amount < 0 ? 'negative' : 'positive' ?>"><?= $money($row->return_amount) ?></td>
                    <td data-label="Rentabilidade" class="<?= (float) $row->return_percentage < 0 ? 'negative' : 'positive' ?>"><?= $pct($row->return_percentage) ?></td>
                    <td data-label="Valor final"><strong><?= $money($row->final_value) ?></strong></td>
                </tr>
            <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Atualizações de valor</span><h3>O que você digitou e o que mudou</h3></div></div>
    <?php if (!$avaliacoes): ?>
        <div class="empty-state compact"><p>Use <strong>Atualizar valor</strong> na tela de investimentos para registrar quanto a aplicação vale hoje.</p></div>
    <?php else: ?>
        <div class="data-table-wrap"><table class="data-table"><thead><tr><th>Data</th><th>Valor anterior</th><th>Valor novo</th><th>Variação</th><th>%</th><th>Rendimento do mês</th></tr></thead><tbody>
            <?php foreach ($avaliacoes as $row): ?>
                <tr>
                    <td data-label="Data"><?= date('d/m/Y', strtotime($row->valuation_date)) ?></td>
                    <td data-label="Valor anterior"><?= $money($row->previous_value) ?></td>
                    <td data-label="Valor novo"><strong><?= $money($row->new_value) ?></strong></td>
                    <td data-label="Variação" class="<?= (float) $row->change_amount < 0 ? 'negative' : 'positive' ?>"><?= $sinal((float) $row->change_amount) . $money(abs((float) $row->change_amount)) ?></td>
                    <td data-label="%" class="<?= (float) $row->change_percentage < 0 ? 'negative' : 'positive' ?>"><?= $pct($row->change_percentage) ?></td>
                    <td data-label="Rendimento do mês"><?= $pct($row->month_return_percentage) ?><small class="modality-original"><?= $money($row->month_return_amount) ?></small></td>
                </tr>
            <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
