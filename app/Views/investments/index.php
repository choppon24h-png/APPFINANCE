<?php
$money = static fn($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
$pct = static fn($value) => number_format((float) $value, 2, ',', '.') . '%';
$sinal = static fn(float $value): string => $value > 0 ? '+' : ($value < 0 ? '−' : '');
$csrf = htmlspecialchars($_SESSION['csrf_token'] ?? '');
$hoje = date('Y-m-d');
$estimado = $totalEstimado ?? 0.0;
$totais = $totals ?? ['invested' => 0, 'position' => 0, 'returns' => 0, 'month_return' => 0, 'month_percentage' => 0];
$mesRef = $month['label'] ?? '';
$contaAberta = isset($_GET['conta']) ? (int) $_GET['conta'] : 0;
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Patrimônio e rendimento</span>
        <h2 class="page-heading">Investimentos</h2>
        <p class="page-subtitle">Cada conta com todas as aplicações. Digite o valor de hoje e o sistema registra o rendimento do mês.</p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/investimentos/relatorio">Relatório</a>
        <a class="button button-ghost" href="/investimentos/tipos">Tipos de investimento</a>
        <a class="button button-primary" href="/investimentos/novo"><span>+</span> Nova aplicação</a>
    </div>
</section>

<section class="metrics-grid investment-metrics">
    <article class="metric-card"><span class="metric-label">Valor investido</span><strong class="metric-value"><?= $money($totais['invested']) ?></strong><span class="metric-note">Aplicações e contas de investimento</span></article>
    <article class="metric-card"><span class="metric-label">Rendimento acumulado</span><strong class="metric-value positive"><?= $money($totais['returns']) ?></strong><span class="metric-note">Somatório informado</span></article>
    <article class="metric-card"><span class="metric-label">Patrimônio atual</span><strong class="metric-value"><?= $money($totais['position']) ?></strong><span class="metric-note">Aplicado + rendimentos</span></article>
    <article class="metric-card metric-highlight"><span class="metric-label">Rendimento do mês</span><strong class="metric-value <?= $totais['month_return'] < 0 ? 'negative' : 'positive' ?>"><?= $money($totais['month_return']) ?></strong><span class="metric-note"><?= $pct($totais['month_percentage']) ?> em <?= htmlspecialchars($mesRef) ?></span></article>
    <article class="metric-card"><span class="metric-label">Receita estimada do mês</span><strong class="metric-value positive"><?= $money($estimado) ?></strong><span class="metric-note">Pelas taxas contratadas</span></article>
</section>
<div class="quote-line">
    <span class="quote-stamp"><?php if ($atualizadoEm): ?>Cotações de dólar, euro e cripto coletadas em <?= date('d/m/Y H:i', strtotime($atualizadoEm)) ?>. O sistema renova a cotação a cada 15 minutos e recalcula o valor de hoje das aplicações em moeda estrangeira.<?php else: ?>As cotações de dólar, euro e cripto são renovadas a cada 15 minutos para recalcular o valor de hoje das aplicações em moeda estrangeira.<?php endif; ?></span>
    <form method="post" action="/cotacoes/atualizar" class="quote-refresh">
        <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="redirect" value="/investimentos">
        <button type="submit" class="link-button">Atualizar cotação agora</button>
    </form>
</div>

<?php if (!$groups): ?>
    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">Contas e instituições</span><h3>Minhas aplicações</h3></div></div>
        <div class="empty-state"><span class="empty-icon">✦</span><h3>Seu patrimônio começa aqui</h3><p>Cadastre uma conta de investimento ou uma aplicação para acompanhar valor, rendimento e evolução.</p><a class="button button-primary" href="/investimentos/novo">Cadastrar aplicação</a></div>
    </section>
<?php endif; ?>

<?php foreach ($groups as $grupo): ?>
    <?php
    $conta = $grupo['account'];
    $investimentos = $grupo['investments'];
    $contaId = (int) $conta->id;
    $mesConta = (float) $grupo['month_return'];
    $pctConta = (float) $grupo['month_percentage'];
    $rotuloConta = trim((string) ($conta->bank_name ?? '') . ' ' . (string) ($conta->broker ?? ''));
    ?>
    <section class="panel account-block" id="conta-<?= $contaId ?>">
        <div class="account-block-head">
            <div class="account-block-title">
                <span class="eyebrow">Conta de investimento</span>
                <h3><?= htmlspecialchars($conta->name) ?></h3>
                <small><?= htmlspecialchars(\App\Models\Account::typeLabel($conta->account_type ?? 'investment')) ?><?= $rotuloConta !== '' ? ' · ' . htmlspecialchars($rotuloConta) : '' ?><?= !empty($conta->currency) && $conta->currency !== 'BRL' ? ' · ' . htmlspecialchars(\App\Models\Currency::label($conta->currency)) : '' ?></small>
            </div>
            <div class="account-block-totals">
                <div><span>Posição</span><strong><?= $money($grupo['position']) ?></strong></div>
                <div><span>No mês</span><strong class="<?= $mesConta < 0 ? 'negative' : 'positive' ?>"><?= $sinal($mesConta) . $money(abs($mesConta)) ?></strong><small><?= $pct($pctConta) ?></small></div>
                <a class="button button-ghost button-small" href="/investimentos/novo?conta=<?= $contaId ?>">+ Aplicação nesta conta</a>
            </div>
        </div>

        <?php if (!$investimentos): ?>
            <div class="account-empty">
                <p><strong>Esta conta ainda não tem aplicação detalhada.</strong> O saldo de <?= $money($grupo['balance']) ?> é tratado como a posição do investimento — atualize o valor abaixo ou detalhe a aplicação para acompanhar taxa e rendimento mês a mês.</p>
                <form method="post" action="/investimentos/contas/<?= $contaId ?>/valor" class="value-form">
                    <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
                    <label><span>Valor de hoje</span><div class="input-prefix"><b>R$</b><input inputmode="decimal" type="text" name="new_value" value="<?= number_format((float) $grupo['balance'], 2, ',', '') ?>" data-decimal required></div></label>
                    <label><span>Data</span><input type="date" name="valuation_date" value="<?= $hoje ?>" max="<?= $hoje ?>" required></label>
                    <label class="value-note"><span>Observação</span><input type="text" name="notes" maxlength="255" placeholder="opcional"></label>
                    <button class="button button-primary button-small" type="submit">Atualizar valor</button>
                </form>
            </div>
        <?php else: ?>
            <div class="inv-list">
                <?php foreach ($investimentos as $item): ?>
                    <?php
                    $itemId = (int) $item->id;
                    $estrangeira = ($item->currency_code ?? 'BRL') !== 'BRL';
                    $ultima = $ultimas[$itemId] ?? null;
                    ?>
                    <article class="inv-card" id="investimento-<?= $itemId ?>">
                        <div class="inv-card-head">
                            <div class="inv-card-title">
                                <span class="type-dot income"></span>
                                <div>
                                    <strong><?= htmlspecialchars($item->name) ?></strong>
                                    <small><?= htmlspecialchars($item->institution) ?> · <?= htmlspecialchars($item->type_name ?? $item->investment_type) ?><?= !empty($item->estimate_method) ? ' · ' . htmlspecialchars($item->estimate_method) : '' ?></small>
                                    <?php if ($estrangeira): ?>
                                        <p class="currency-chips"><span class="currency-chip"><?= htmlspecialchars(\App\Models\Currency::label($item->currency_code)) ?></span><?php if (!empty($item->asset_symbol)): ?><span class="currency-chip is-muted"><?= htmlspecialchars((string) $item->asset_symbol) ?></span><?php endif; ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="inv-card-values">
                                <div><span>Aplicado</span><strong><?= $money($item->principal) ?></strong></div>
                                <div><span>Valor de hoje</span><strong><?= $money($item->value_today) ?></strong></div>
                                <div><span>Rendimento</span><strong class="<?= (float) $item->total_return < 0 ? 'negative' : 'positive' ?>"><?= $sinal((float) $item->total_return) . $money(abs((float) $item->total_return)) ?></strong><small><?= (float) $item->principal > 0 ? $pct(((float) $item->total_return / (float) $item->principal) * 100) : '—' ?></small></div>
                                <div><span>No mês</span><strong class="<?= (float) $item->month_return < 0 ? 'negative' : 'positive' ?>"><?= $pct($item->month_percentage) ?></strong><small><?= $sinal((float) $item->month_return) . $money(abs((float) $item->month_return)) ?></small></div>
                            </div>
                        </div>

                        <?php if ($estrangeira): ?>
                            <div class="inv-foreign-note">Investimento em <?= htmlspecialchars(\App\Models\Currency::label($item->currency_code)) ?>: o valor de hoje é recalculado pela cotação<?= (float) $item->quote_rate_now > 0 ? ' (R$ ' . number_format((float) $item->quote_rate_now, 4, ',', '.') . ')' : '' ?>. Use <a href="/investimentos/<?= $itemId ?>/rendimento">Registrar rendimento</a> para lançar o que veio de verdade.</div>
                        <?php else: ?>
                            <form method="post" action="/investimentos/<?= $itemId ?>/valor" class="value-form">
                                <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
                                <label><span>Valor de hoje</span><div class="input-prefix"><b>R$</b><input inputmode="decimal" type="text" name="new_value" value="<?= number_format((float) $item->value_today, 2, ',', '') ?>" data-decimal required></div></label>
                                <label><span>Data</span><input type="date" name="valuation_date" value="<?= $hoje ?>" max="<?= $hoje ?>" required></label>
                                <label class="value-note"><span>Observação</span><input type="text" name="notes" maxlength="255" placeholder="opcional"></label>
                                <button class="button button-primary button-small" type="submit">Atualizar valor</button>
                            </form>
                        <?php endif; ?>

                        <div class="inv-card-foot">
                            <div class="inv-links">
                                <a href="/investimentos/<?= $itemId ?>/rendimento">+ Rendimento</a>
                                <?php if ((float) $item->estimate_monthly > 0): ?><a href="/investimentos/<?= $itemId ?>/rendimento?estimado=1">Lançar estimado (<?= $money($item->estimate_monthly) ?>)</a><?php endif; ?>
                                <a href="/investimentos/<?= $itemId ?>/historico">Histórico</a>
                                <a href="/investimentos/<?= $itemId ?>/editar">Editar</a>
                                <a href="/investimentos/<?= $itemId ?>/resgatar">Resgatar</a>
                            </div>
                            <small class="inv-last"><?php if ($ultima): ?>Última atualização em <?= date('d/m/Y', strtotime($ultima->valuation_date)) ?><?php else: ?>Ainda sem atualização manual<?php endif; ?></small>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>

<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Comparação baseada nos seus dados</span><h3>Qual conta está rendendo mais?</h3></div><div class="toggle-links"><a class="<?= $order === 'absolute' ? 'active' : '' ?>" href="/investimentos?order=absolute">Em R$</a><a class="<?= $order === 'percentage' ? 'active' : '' ?>" href="/investimentos?order=percentage">Em %</a></div></div>
    <?php if (!$ranking): ?>
        <div class="empty-state compact"><p>Registre rendimentos para criar seu ranking.</p></div>
    <?php else: ?>
        <div class="ranking-table">
            <div class="ranking-header"><span>Posição</span><span>Instituição / aplicação</span><span>Investido</span><span>Rendimento</span><span>Rentabilidade</span></div>
            <?php foreach ($ranking as $index => $row): ?>
                <div class="ranking-row"><span class="rank-number"><?= $index + 1 ?></span><span><strong><?= htmlspecialchars($row->institution) ?></strong><small><?= htmlspecialchars($row->name) ?></small></span><span><?= $money($row->amount_invested) ?></span><span class="positive"><?= $money($row->return_amount) ?></span><span class="positive"><?= number_format((float) $row->return_percentage, 2, ',', '.') ?>%</span></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
