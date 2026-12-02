<?php
$money = static fn($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
$statusLabels = ['pending'=>'Pendente','paid'=>'Paga','overdue'=>'Vencida','cancelled'=>'Cancelada','expected'=>'Prevista','received'=>'Recebida','late'=>'Atrasada'];
$typeLabels = ['income'=>'Receita','expense'=>'Despesa','transfer'=>'Transferência'];
// Links internos (paginação, atalhos) mantêm o filtro atual; o evento continua
// saindo como ?evento=ID, o mesmo endereço amigável usado na faixa de eventos.
$query = static function (array $extra = []) use ($filters): string {
    $params = array_merge($filters, $extra);
    if (!empty($params['event_id'])) {
        $params['evento'] = (int) $params['event_id'];
    }
    unset($params['event_id']);
    return http_build_query(array_filter($params, static fn($v) => $v !== '' && $v !== null));
};
$returnTo = htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/lancamentos', ENT_QUOTES, 'UTF-8');
$meses = ['01'=>'janeiro','02'=>'fevereiro','03'=>'março','04'=>'abril','05'=>'maio','06'=>'junho','07'=>'julho','08'=>'agosto','09'=>'setembro','10'=>'outubro','11'=>'novembro','12'=>'dezembro'];
$mesAtual = $meses[date('m')] . ' de ' . date('Y');

// Mini dashboard do mês corrente (independente do filtro da listagem).
$despesasPagas = (float) ($resumoMes->expense ?? 0);
$despesasPendentes = (float) ($resumoMes->pending_expense ?? 0);
$receitasRecebidas = (float) ($resumoMes->income ?? 0);
$receitasPendentes = (float) ($resumoMes->expected_income ?? 0);
$despesasMes = $despesasPagas + $despesasPendentes;
$receitasMes = $receitasRecebidas + $receitasPendentes;
$saldoMes = $receitasMes - $despesasMes;
$baseComparativo = max($receitasMes, $despesasMes, 0.01);
$pctReceita = min(100, round(($receitasMes / $baseComparativo) * 100));
$pctDespesa = min(100, round(($despesasMes / $baseComparativo) * 100));
$periodoInfo = $periodoInfo ?? \App\Support\DatePeriod::resolver();
$rotuloPeriodo = $periodoInfo['label'] !== '' ? $periodoInfo['label'] : 'Todos os períodos';
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Controle financeiro</span>
        <h2 class="page-heading">Lançamentos</h2>
        <p class="page-subtitle">Tudo o que entra e sai, em um só lugar.</p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/lancamentos/importar">Lançar em lote</a>
        <a class="button button-primary" href="/lancamentos/novo"><span>+</span> Novo lançamento</a>
        <a class="button button-ghost" href="/transferencias/nova">Transferir</a>
    </div>
</section>

<section class="mini-dashboard" aria-label="Resumo do mês">
    <article class="mini-card mini-expense">
        <span class="mini-label">Despesas no mês</span>
        <strong class="mini-value negative"><?= $money($despesasMes) ?></strong>
        <span class="mini-note"><?= $money($despesasPagas) ?> pagas · <?= $money($despesasPendentes) ?> pendentes</span>
    </article>
    <article class="mini-card mini-income">
        <span class="mini-label">Receitas no mês</span>
        <strong class="mini-value positive"><?= $money($receitasMes) ?></strong>
        <span class="mini-note"><?= $money($receitasRecebidas) ?> recebidas · <?= $money($receitasPendentes) ?> previstas</span>
    </article>
    <article class="mini-card mini-pending-income">
        <span class="mini-label">Receitas pendentes</span>
        <strong class="mini-value"><?= $money($receitasPendentes) ?></strong>
        <span class="mini-note">Previstas ou atrasadas</span>
    </article>
    <article class="mini-card mini-pending-expense">
        <span class="mini-label">Despesas pendentes</span>
        <strong class="mini-value"><?= $money($despesasPendentes) ?></strong>
        <span class="mini-note">A pagar ou vencidas</span>
    </article>
    <article class="mini-card mini-balance">
        <span class="mini-label">Receitas × despesas</span>
        <div class="mini-bars">
            <span class="mini-bar income" style="width:<?= $pctReceita ?>%"><i></i></span>
            <span class="mini-bar expense" style="width:<?= $pctDespesa ?>%"><i></i></span>
        </div>
        <strong class="mini-value <?= $saldoMes >= 0 ? 'positive' : 'negative' ?>"><?= $saldoMes >= 0 ? '+' : '-' ?><?= $money(abs($saldoMes)) ?></strong>
        <span class="mini-note">Saldo do mês · <?= htmlspecialchars($mesAtual) ?></span>
    </article>
</section>

<?php
// Faixa de eventos (0018): atalho para lançar e filtrar sem passar pelo menu.
$listaEventos = $eventosAtivos ?? [];
$eventoFiltro = $eventoFiltro ?? null;
if ($eventoFiltro && !array_filter($listaEventos, static fn($e) => (int) $e->id === (int) $eventoFiltro->id)) {
    array_unshift($listaEventos, $eventoFiltro);
}
$moneyEvento = static fn($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
?>
<?php if ($listaEventos): ?>
<section class="events-strip" aria-label="Eventos em andamento">
    <div class="events-strip-head">
        <span class="eyebrow">Eventos</span>
        <a href="/eventos">Gerenciar eventos →</a>
    </div>
    <div class="events-strip-chips">
        <a class="event-pill<?= !$eventoFiltro ? ' is-active' : '' ?>" href="/lancamentos">Todos os lançamentos</a>
        <?php foreach ($listaEventos as $evento): ?>
            <?php $ativo = $eventoFiltro && (int) $eventoFiltro->id === (int) $evento->id; ?>
            <a class="event-pill<?= $ativo ? ' is-active' : '' ?>" href="/lancamentos?evento=<?= (int) $evento->id ?>&periodo=todos" title="<?= htmlspecialchars(\App\Models\Event::textoPeriodo($evento)) ?>">
                <span aria-hidden="true"><?= \App\Models\Event::icone((string) $evento->kind) ?></span>
                <b><?= htmlspecialchars((string) $evento->name) ?></b>
                <small><?= $moneyEvento($evento->spent) ?><?= (float) $evento->budget > 0 ? ' de ' . $moneyEvento($evento->budget) : '' ?></small>
            </a>
        <?php endforeach; ?>
        <a class="event-pill event-pill-new" href="/eventos/novo"><span aria-hidden="true">+</span> Novo evento</a>
    </div>
</section>
<?php endif; ?>

<form method="get" class="filter-card">
    <input type="hidden" name="filtro" value="1">
    <?php if (!empty($filters['center_kind'])): ?><input type="hidden" name="center_kind" value="<?= htmlspecialchars($filters['center_kind']) ?>"><?php endif; ?>
    <label class="search-field"><span class="search-icon">⌕</span><input type="search" name="search" value="<?= htmlspecialchars($filters['search'] ?? '') ?>" placeholder="Buscar por descrição..."></label>
    <select name="type">
        <option value="">Todos os tipos</option>
        <option value="income" <?= ($filters['type'] ?? '') === 'income' ? 'selected' : '' ?>>Receitas</option>
        <option value="expense" <?= ($filters['type'] ?? '') === 'expense' ? 'selected' : '' ?>>Despesas</option>
        <option value="transfer" <?= ($filters['type'] ?? '') === 'transfer' ? 'selected' : '' ?>>Transferências</option>
    </select>
    <select name="status">
        <option value="">Todos os status</option>
        <?php foreach ($statusLabels as $key => $label): ?><option value="<?= $key ?>" <?= ($filters['status'] ?? '') === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
    </select>
    <select name="account_id">
        <option value="">Todas as contas</option>
        <?php foreach ($accounts as $account): ?><option value="<?= (int) $account->id ?>" <?= ((int) ($filters['account_id'] ?? 0) === (int) $account->id) ? 'selected' : '' ?>><?= htmlspecialchars($account->display_name ?? $account->name) ?></option><?php endforeach; ?>
    </select>
    <select name="cost_center_id">
        <option value="">Todos os centros</option>
        <?php $selected = (int) ($filters['cost_center_id'] ?? 0); require __DIR__ . '/_cost_center_options.php'; ?>
    </select>
    <?php if (!empty($patrimonyAssets)): ?>
    <select name="patrimony_id" aria-label="Patrimônio">
        <option value="">Todos os patrimônios</option>
        <?php foreach ($patrimonyAssets as $bem): ?><option value="<?= (int) $bem->id ?>" <?= ((int) ($filters['patrimony_id'] ?? 0) === (int) $bem->id) ? 'selected' : '' ?>><?= htmlspecialchars($bem->name) ?></option><?php endforeach; ?>
    </select>
    <?php endif; ?>
    <?php
    $periodoAtual = $periodoInfo['periodo'] ?? \App\Support\DatePeriod::MES;
    $periodoLabel = $periodoInfo['label'] ?? '';
    $periodoPadrao = \App\Support\DatePeriod::resolver(\App\Support\DatePeriod::MES);
    ?>
    <select name="periodo" data-period-select class="period-select" aria-label="Período do filtro">
        <?php foreach (\App\Support\DatePeriod::OPCOES as $valor => $rotulo): ?>
            <option value="<?= htmlspecialchars($valor) ?>" <?= $periodoAtual === $valor ? 'selected' : '' ?>><?= htmlspecialchars($rotulo) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="period-custom" data-period-custom <?= $periodoAtual === \App\Support\DatePeriod::PERSONALIZADO ? '' : 'hidden' ?>
         data-default-from="<?= htmlspecialchars((string) $periodoPadrao['from']) ?>"
         data-default-to="<?= htmlspecialchars((string) $periodoPadrao['to']) ?>">
        <label class="date-field"><span>De</span><input type="date" name="date_from" value="<?= htmlspecialchars($filters['date_from'] ?? '') ?>" data-period-from></label>
        <label class="date-field"><span>Até</span><input type="date" name="date_to" value="<?= htmlspecialchars($filters['date_to'] ?? '') ?>" data-period-to></label>
    </div>
    <?php if (!empty($events)): ?>
    <select name="evento" class="event-select" aria-label="Filtrar por evento">
        <option value="">Todos os eventos</option>
        <?php foreach ($events as $eventoId => $eventoNome): ?>
            <option value="<?= (int) $eventoId ?>" <?= (int) ($filters['event_id'] ?? 0) === (int) $eventoId ? 'selected' : '' ?>><?= htmlspecialchars($eventoNome) ?></option>
        <?php endforeach; ?>
    </select>
    <?php endif; ?>
    <button class="button button-secondary" type="submit">Filtrar</button>
    <a class="clear-filter <?= ($filters['center_kind'] ?? '') === 'property' ? 'active' : '' ?>" href="/lancamentos?<?= $query(['center_kind' => ($filters['center_kind'] ?? '') === 'property' ? null : 'property', 'type' => 'expense', 'periodo' => \App\Support\DatePeriod::MES, 'date_from' => null, 'date_to' => null]) ?>">🏠 Somente imóveis</a>
    <?php if ($periodoAtual !== \App\Support\DatePeriod::TODOS): ?>
        <span class="filter-chip"><?= htmlspecialchars($periodoLabel) ?></span>
    <?php endif; ?>
    <?php if (!empty($eventoFiltro)): ?>
        <span class="filter-chip is-event"><?= \App\Models\Event::icone((string) $eventoFiltro->kind) ?> <?= htmlspecialchars((string) $eventoFiltro->name) ?> · <?= htmlspecialchars(\App\Models\Event::textoPeriodo($eventoFiltro)) ?></span>
    <?php endif; ?>
    <?php
    // "Limpar filtros" so aparece quando algo foge do padrao da tela
    // (debitos do mes), para nao poluir o filtro no uso normal.
    $temFiltroAtivo = !empty($filters['search'])
        || !empty($filters['status'])
        || !empty($filters['account_id'])
        || !empty($filters['category_id'])
        || !empty($filters['cost_center_id'])
        || !empty($filters['patrimony_id'])
        || !empty($filters['event_id'])
        || ($filters['type'] ?? 'expense') !== 'expense'
        || ($filters['center_kind'] ?? '') === 'property'
        || $periodoAtual !== \App\Support\DatePeriod::MES;
    ?>
    <?php if ($temFiltroAtivo): ?>
        <a class="clear-filter" href="/lancamentos">Limpar filtros</a>
    <?php endif; ?>
</form>

<section class="panel transactions-panel">
    <div class="panel-heading">
        <div><span class="eyebrow"><?= htmlspecialchars($rotuloPeriodo) ?></span><h3><?= count($transactions) ?> nesta página</h3></div>
        <span class="muted-text">Página <?= (int) $page ?> de <?= (int) $pages ?></span>
    </div>
    <div class="selection-bar" data-selection-bar hidden>
        <span class="selection-count"><b data-selection-count>0</b> <span data-selection-label>selecionados</span></span>
        <strong class="selection-total" data-selection-total>R$ 0,00</strong>
        <span class="selection-detail" data-selection-detail></span>
        <a class="selection-action" href="#" data-selection-invoice hidden>Pagar fatura do cartão</a>
        <button type="button" class="selection-clear" data-selection-clear>Limpar seleção</button>
    </div>
    <?php if (!$transactions): ?>
        <div class="empty-state"><span class="empty-icon">◌</span><h3>Nenhum lançamento encontrado</h3><p>Ajuste os filtros ou registre sua primeira receita ou despesa.</p><a class="button button-primary" href="/lancamentos/novo">Adicionar lançamento</a></div>
    <?php else: ?>
        <div class="transaction-table-wrap">
            <table class="data-table" data-selectable-table>
                <thead><tr><th class="select-col"><input type="checkbox" data-select-all aria-label="Selecionar todos os lançamentos desta página"></th><th>Data</th><th>Vencimento</th><th>Descrição</th><th>Categoria</th><th>Conta</th><th>Status</th><th class="align-right">Valor</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($transactions as $item): ?>
                    <?php
                    // Vencimento: mostra a data e, quando ainda está em aberto, o quanto falta ou atrasou.
                    $vencimento = !empty($item->due_date) ? $item->due_date : null;
                    $emAberto = in_array($item->status, ['pending', 'expected', 'overdue', 'late'], true);
                    $vencimentoClasse = '';
                    $vencimentoNota = '';
                    if ($vencimento && $emAberto) {
                        $hoje = new DateTimeImmutable('today');
                        $alvo = new DateTimeImmutable(date('Y-m-d', strtotime($vencimento)));
                        $dias = (int) $hoje->diff($alvo)->format('%r%a');
                        if ($dias < 0) {
                            $vencimentoClasse = 'is-late';
                            $vencimentoNota = abs($dias) . ' dia' . (abs($dias) === 1 ? '' : 's') . ' em atraso';
                        } elseif ($dias === 0) {
                            $vencimentoClasse = 'is-today';
                            $vencimentoNota = 'vence hoje';
                        } elseif ($dias <= 7) {
                            $vencimentoClasse = 'is-soon';
                            $vencimentoNota = 'em ' . $dias . ' dia' . ($dias === 1 ? '' : 's');
                        }
                    }
                    $ehCartao = ($item->account_type ?? '') === 'credit_card';
                    $podeBaixar = $item->type !== 'transfer' && $emAberto && !$ehCartao;
                    $jaBaixado = $item->type !== 'transfer' && in_array($item->status, ['paid', 'received'], true);
                    $faturaUrl = '/cartoes/' . (int) $item->account_id . '/fatura?ids[]=' . (int) $item->id;
                    ?>
                    <tr>
                        <td class="select-cell"><input type="checkbox" data-row-select data-amount="<?= htmlspecialchars((string) $item->amount) ?>" data-type="<?= htmlspecialchars($item->type) ?>" data-description="<?= htmlspecialchars($item->description) ?>" data-id="<?= (int) $item->id ?>" data-account="<?= (int) $item->account_id ?>" data-card="<?= ($item->account_type ?? '') === 'credit_card' ? '1' : '0' ?>" aria-label="Selecionar <?= htmlspecialchars($item->description) ?>"></td>
                        <td data-label="Data"><?= date('d/m/Y', strtotime($item->transaction_date)) ?></td>
                        <td data-label="Vencimento" class="due-cell <?= $vencimentoClasse ?>">
                            <?php if ($vencimento): ?>
                                <strong><?= date('d/m/Y', strtotime($vencimento)) ?></strong>
                                <?php if ($vencimentoNota): ?><small><?= htmlspecialchars($vencimentoNota) ?></small><?php endif; ?>
                            <?php else: ?>
                                <span class="muted-text">—</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Descrição">
                            <div class="transaction-name">
                                <span class="type-dot <?= htmlspecialchars($item->type) ?>"></span>
                                <strong><?= htmlspecialchars($item->description) ?></strong>
                                <?php if ($item->type === 'transfer'): ?><small>Movimentação interna</small><?php endif; ?>
                                <?php if (!empty($item->cost_center_name)): ?><small class="transaction-center"><?= ($item->cost_center_kind ?? '') === 'property' ? '🏠' : '🏷️' ?> <?= htmlspecialchars($item->cost_center_name) ?></small><?php endif; ?>
                                <?php if (!empty($item->patrimony_name)): ?><a class="transaction-patrimony" href="/patrimonio/<?= (int) $item->patrimony_id ?>" title="Ver o patrimônio">🏛️ <?= htmlspecialchars($item->patrimony_name) ?><?php if (($item->patrimony_role ?? '') === 'aquisicao'): ?> · parcela<?php endif; ?></a><?php endif; ?>
                                <?php if (!empty($item->event_name)): ?><a class="transaction-event" href="/lancamentos?evento=<?= (int) $item->event_id ?>&periodo=todos" title="Ver as contas deste evento"><?= \App\Models\Event::icone((string) ($item->event_kind ?? 'outro')) ?> <?= htmlspecialchars((string) $item->event_name) ?></a><?php endif; ?>
                                <?php if (!empty($item->attachment_path)): ?><a class="attach-link" href="/lancamentos/<?= (int) $item->id ?>/anexo" target="_blank" rel="noopener" title="Ver anexo">📎</a><?php endif; ?>
                            </div>
                        </td>
                        <td data-label="Categoria"><?= htmlspecialchars($item->category_name ?? '—') ?></td>
                        <td data-label="Conta"><?= htmlspecialchars($item->account_name) ?></td>
                        <td data-label="Status"><span class="status-badge status-<?= htmlspecialchars($item->status) ?>"><?= htmlspecialchars($statusLabels[$item->status] ?? $item->status) ?></span></td>
                        <td data-label="Valor" class="align-right amount <?= $item->type === 'income' ? 'positive' : ($item->type === 'expense' ? 'negative' : '') ?>"><?= $item->type === 'income' ? '+' : ($item->type === 'expense' ? '-' : '') ?><?= $money($item->amount) ?></td>
                        <td class="row-actions">
                            <?php if ($ehCartao && $emAberto): ?>
                                <a class="pay-button pay-card" href="<?= htmlspecialchars($faturaUrl) ?>" title="Pagar a fatura do cartão (total ou parcial)" aria-label="Pagar fatura do cartão">
                                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 13 4 4L19 7"/></svg>
                                    <span>Pagar fatura</span>
                                </a>
                            <?php elseif ($podeBaixar): ?>
                                <form method="post" action="/lancamentos/<?= (int) $item->id ?>/status" class="pay-form">
                                    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
                                    <input type="hidden" name="status" value="<?= $item->type === 'income' ? 'received' : 'paid' ?>">
                                    <input type="hidden" name="return_to" value="<?= $returnTo ?>">
                                    <button type="submit" class="pay-button" title="<?= $item->type === 'income' ? 'Marcar como recebida' : 'Marcar como paga' ?>" aria-label="<?= $item->type === 'income' ? 'Marcar como recebida' : 'Marcar como paga' ?>">
                                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 13 4 4L19 7"/></svg>
                                        <span><?= $item->type === 'income' ? 'Receber' : 'Pagar' ?></span>
                                    </button>
                                </form>
                            <?php elseif ($jaBaixado): ?>
                                <span class="paid-flag" title="<?= $item->type === 'income' ? 'Recebida' : 'Paga' ?>">✓</span>
                            <?php endif; ?>
                            <details class="action-menu"><summary aria-label="Mais ações" title="Mais ações">•••</summary><div class="action-popover">
                                <a class="action-item" href="/lancamentos/<?= (int) $item->id ?>/editar">Editar</a>
                                <form method="post" action="/lancamentos/<?= (int) $item->id ?>/duplicar"><input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>"><button type="submit">Duplicar</button></form>
                                <?php if ($ehCartao && $emAberto): ?><a class="action-item" href="<?= htmlspecialchars($faturaUrl) ?>">Pagar fatura do cartão</a><?php endif; ?>
                                <?php if ($podeBaixar): ?><form method="post" action="/lancamentos/<?= (int) $item->id ?>/status"><input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>"><input type="hidden" name="status" value="<?= $item->type === 'income' ? 'received' : 'paid' ?>"><input type="hidden" name="return_to" value="<?= $returnTo ?>"><button type="submit">Marcar como <?= $item->type === 'income' ? 'recebida' : 'paga' ?></button></form><?php endif; ?>
                                <form method="post" action="/lancamentos/<?= (int) $item->id ?>/excluir" data-confirm="Excluir este lançamento?"><input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>"><button type="submit" class="danger-text">Excluir</button></form>
                            </div></details>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="pagination">
            <?php if ($page > 1): ?><a href="/lancamentos?<?= $query(['page' => $page - 1]) ?>">‹ Anterior</a><?php endif; ?>
            <span><?= (int) $page ?> / <?= (int) $pages ?></span>
            <?php if ($page < $pages): ?><a href="/lancamentos?<?= $query(['page' => $page + 1]) ?>">Próxima ›</a><?php endif; ?>
        </div>
    <?php endif; ?>
</section>
