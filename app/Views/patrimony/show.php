<?php
$money = static fn($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
$pct = static fn($value) => number_format((float) $value, 2, ',', '.') . '%';
$data = static fn($value) => $value ? date('d/m/Y', strtotime((string) $value)) : '—';
$statusLabel = [
    'pending' => 'Pendente', 'paid' => 'Paga', 'overdue' => 'Vencida', 'cancelled' => 'Cancelada',
    'expected' => 'Prevista', 'received' => 'Recebida', 'late' => 'Atrasada',
];
$papelLabel = \App\Models\Patrimony::PAPEIS;
$csrf = htmlspecialchars($_SESSION['csrf_token'] ?? '');
?>
<section class="hero-row compact-hero patrimony-hero">
    <div>
        <a class="back-link" href="/patrimonio">‹ Voltar para o patrimônio</a>
        <span class="eyebrow"><?= htmlspecialchars($asset->grupo_label) ?> · <?= htmlspecialchars($asset->asset_type) ?></span>
        <h2 class="page-heading"><?= htmlspecialchars($asset->name) ?></h2>
        <p class="page-subtitle">
            Situação: <strong><?= htmlspecialchars($asset->situacao_label) ?></strong> ·
            comprado em <?= $data($asset->purchase_date) ?> ·
            <?= $asset->payment_mode === 'installments' ? (int) $asset->installments . ' parcelas' : 'à vista' ?>
        </p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/lancamentos/novo">Novo lançamento</a>
        <a class="button button-ghost" href="/patrimonio/<?= (int) $asset->id ?>/editar">Editar</a>
        <a class="button button-primary" href="/patrimonio/relatorio">Relatório</a>
    </div>
</section>

<?php if ($asset->alerta): ?>
    <div class="patrimony-alert">
        <strong>⚠ Teto atingido.</strong> O total investido (<?= $money($asset->investido) ?>) chegou ao limite de
        <?= $money($asset->teto) ?> que você definiu para este bem.
    </div>
<?php endif; ?>

<section class="metrics-grid investment-metrics">
    <article class="metric-card"><span class="metric-label">Valor do bem</span><strong class="metric-value"><?= $money($asset->purchase_value) ?></strong><span class="metric-note">Valor de compra</span></article>
    <article class="metric-card"><span class="metric-label">Custos extras</span><strong class="metric-value negative"><?= $money($asset->custos) ?></strong><span class="metric-note"><?= (int) $asset->extras ?> lançamento(s) de custo/receita</span></article>
    <article class="metric-card"><span class="metric-label">Receitas do bem</span><strong class="metric-value positive"><?= $money($asset->receitas) ?></strong><span class="metric-note">Aluguéis e vendas parciais</span></article>
    <article class="metric-card metric-highlight"><span class="metric-label">Total investido</span><strong class="metric-value"><?= $money($asset->investido) ?></strong><span class="metric-note">Bem + custos − receitas</span></article>
</section>

<section class="metrics-grid investment-metrics">
    <?php $temRetorno = (float) $asset->expected_return_value > 0; ?>
    <article class="metric-card"><span class="metric-label">Retorno esperado</span><strong class="metric-value"><?= $temRetorno ? ($asset->expected_return_mode === 'value' ? $money($asset->expected_return_value) : $pct($asset->expected_return_value)) : '—' ?></strong><span class="metric-note"><?= $temRetorno ? htmlspecialchars(strtolower($asset->retorno_periodo_label)) . ' (' . $pct($asset->retorno_pct_ano) . ' ao ano)' : 'Sem rendimento informado' ?></span></article>
    <article class="metric-card"><span class="metric-label">Valorização por mês</span><strong class="metric-value positive"><?= $money($asset->valorizacao_mensal) ?></strong><span class="metric-note"><?= $money($asset->valorizacao_anual) ?> por ano</span></article>
    <article class="metric-card"><span class="metric-label">Projeção em 12 meses</span><strong class="metric-value"><?= $money($asset->projecao_12m) ?></strong><span class="metric-note">Juros simples sobre o investido</span></article>
    <article class="metric-card"><span class="metric-label">Média sugerida de venda</span><strong class="metric-value"><?= $money($asset->sugestao_venda) ?></strong><span class="metric-note">Referência para negociação</span></article>
</section>

<div class="patrimony-detail-grid">
    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">Ficha do bem</span><h3>Dados e documentos</h3></div></div>
        <dl class="patrimony-dl">
            <div><dt>Tipo</dt><dd><?= htmlspecialchars($asset->asset_type) ?> (<?= htmlspecialchars($asset->grupo_label) ?>)</dd></div>
            <div><dt>Data da compra</dt><dd><?= $data($asset->purchase_date) ?></dd></div>
            <div><dt>Forma de pagamento</dt><dd><?= $asset->payment_mode === 'installments' ? (int) $asset->installments . ' parcelas' : 'À vista' ?></dd></div>
            <?php if ($asset->payment_mode === 'installments'): ?>
                <div><dt>Primeiro vencimento</dt><dd><?= $data($asset->first_due_date) ?></dd></div>
                <div><dt>Parcelas pagas</dt><dd><?= (int) $asset->parcelas_pagas ?> de <?= (int) $asset->parcelas_total ?> · <?= $money($asset->parcelas_pagas_valor) ?> de <?= $money($asset->parcelas_valor) ?></dd></div>
            <?php endif; ?>
            <?php if ($asset->kind === 'imovel'): ?>
                <div><dt>Endereço</dt><dd><?= $asset->address ? htmlspecialchars($asset->address) : '—' ?></dd></div>
                <div><dt>Matrícula</dt><dd><?= $asset->registration_number ? htmlspecialchars($asset->registration_number) : '—' ?></dd></div>
                <div><dt>Escritura</dt><dd><?= $asset->deed ? htmlspecialchars($asset->deed) : '—' ?></dd></div>
            <?php endif; ?>
            <div><dt>Teto de investimento</dt><dd><?= $asset->teto > 0 ? $money($asset->teto) . ' (' . $pct($asset->progresso_teto) . ' atingido)' : 'Sem alerta' ?></dd></div>
        </dl>
        <?php if ($asset->notes): ?><p class="patrimony-notes"><?= nl2br(htmlspecialchars($asset->notes)) ?></p><?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">Próximos 12 meses</span><h3>Projeção do valor</h3></div></div>
        <?php if ((float) $asset->valorizacao_mensal <= 0): ?>
            <p class="muted-text">Informe o rendimento esperado no cadastro para ver a projeção.</p>
        <?php else: ?>
            <div class="data-table-wrap"><table class="data-table patrimony-projection-table">
                <thead><tr><th>Mês</th><th class="align-right">Valor projetado</th></tr></thead>
                <tbody>
                <?php foreach ($projecao as $linha): ?>
                    <tr><td>+<?= (int) $linha->mes ?> mês<?= $linha->mes > 1 ? 'es' : '' ?></td><td class="align-right"><?= $money($linha->valor) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>
</div>

<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Lançamentos vinculados</span><h3>O que entrou e saiu deste bem</h3></div>
        <a class="button button-ghost button-small" href="/lancamentos?patrimony_id=<?= (int) $asset->id ?>">Ver em Lançamentos</a>
    </div>
    <?php if (!$vinculos): ?>
        <div class="empty-state">
            <span class="empty-icon">🔗</span>
            <h3>Nenhum lançamento vinculado</h3>
            <p>Em Lançamentos, escolha este bem no campo <strong>Patrimônio</strong> para somar gastos (muro, escritura, reforma) ou receitas (aluguel).</p>
            <a class="button button-primary" href="/lancamentos/novo">Criar lançamento</a>
        </div>
    <?php else: ?>
        <div class="data-table-wrap">
            <table class="data-table">
                <thead><tr><th>Data</th><th>Descrição</th><th>Papel</th><th>Conta</th><th>Status</th><th class="align-right">Valor</th></tr></thead>
                <tbody>
                <?php foreach ($vinculos as $linha): ?>
                    <tr>
                        <td data-label="Data"><?= $data($linha->due_date ?: $linha->transaction_date) ?></td>
                        <td data-label="Descrição"><strong><?= htmlspecialchars($linha->description) ?></strong></td>
                        <td data-label="Papel"><span class="patrimony-role is-<?= htmlspecialchars((string) $linha->patrimony_role) ?>"><?= htmlspecialchars($papelLabel[$linha->patrimony_role] ?? '—') ?></span></td>
                        <td data-label="Conta"><?= htmlspecialchars($linha->account_name) ?></td>
                        <td data-label="Status"><span class="status-badge status-<?= htmlspecialchars($linha->status) ?>"><?= htmlspecialchars($statusLabel[$linha->status] ?? $linha->status) ?></span></td>
                        <td data-label="Valor" class="align-right amount <?= $linha->type === 'income' ? 'positive' : 'negative' ?>"><?= $linha->type === 'income' ? '+' : '-' ?><?= $money($linha->amount) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<form method="post" action="/patrimonio/<?= (int) $asset->id ?>/excluir" class="patrimony-delete" onsubmit="return confirm('Excluir este patrimônio? Os lançamentos continuam em Lançamentos, apenas sem o vínculo.');">
    <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
    <button type="submit" class="button button-danger button-small">Excluir patrimônio</button>
</form>
