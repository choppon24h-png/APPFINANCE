<?php
$money = static fn($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
$typeLabels = \App\Models\Account::TYPE_LABELS;
$grupos = $groups ?? [];
$totalContas = count($accounts ?? []);
$totalModalidades = max(0, $totalContas - count($grupos));
$csrf = htmlspecialchars($_SESSION['csrf_token'] ?? '');

// Cotação atual: usada para mostrar o valor de hoje das contas em outra moeda.
$cotacao = new \App\Services\QuoteService();
$cotacao->ensureFresh();
$atualizadoEm = $cotacao->lastUpdated();
$moedaDe = static fn(object $conta): string => \App\Models\Account::currencyOf($conta);
$valorHoje = static function (object $conta) use ($cotacao): ?float {
    $moeda = \App\Models\Account::currencyOf($conta);
    if ($moeda === \App\Models\Currency::BRL) {
        return null;
    }
    // O saldo em reais já carrega as movimentações; aplicar a variação da
    // cotação desde o cadastro evita "ressuscitar" dinheiro que saiu da conta.
    $taxa = $cotacao->rate($moeda, $conta->asset_symbol ?? null);
    $taxaOriginal = (float) ($conta->quote_rate ?? 0);
    if ($taxa <= 0) {
        return null;
    }
    if ($taxaOriginal > 0) {
        return round((float) $conta->current_balance * $taxa / $taxaOriginal, 2);
    }
    $original = $conta->balance_original ?? null;
    return $original !== null ? round((float) $original * $taxa, 2) : null;
};
$valorOriginal = static function (object $conta) use ($cotacao): ?string {
    $moeda = \App\Models\Account::currencyOf($conta);
    if ($moeda === \App\Models\Currency::BRL || $conta->balance_original === null) {
        return null;
    }
    $simbolo = \App\Models\Currency::symbol($moeda);
    $codigo = $moeda === \App\Models\Currency::CRYPTO ? (string) ($conta->asset_symbol ?? 'BTC') : $moeda;
    return $simbolo . ' ' . number_format((float) $conta->balance_original, 2, ',', '.') . ' ' . ($moeda === \App\Models\Currency::CRYPTO ? $codigo : '');
};
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Onde está seu dinheiro?</span>
        <h2 class="page-heading">Contas</h2>
        <p class="page-subtitle">Acompanhe saldos e organize suas contas financeiras.
            <?php if ($totalModalidades > 0): ?>
                <?= $totalContas ?> contas, <?= $totalModalidades ?> modalidade(s) vinculada(s).
            <?php endif; ?>
        </p>
    </div>
    <div class="hero-actions">
        <form method="post" action="/cotacoes/atualizar" class="quote-refresh">
            <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="redirect" value="/contas">
            <button type="submit" class="button button-ghost button-small">Atualizar cotação</button>
        </form>
        <a class="button button-primary" href="/contas/nova"><span>+</span> Nova conta</a>
    </div>
</section>
<?php if ($atualizadoEm): ?>
    <p class="quote-stamp">Dólar, euro e cripto atualizados em <?= date('d/m/Y H:i', strtotime($atualizadoEm)) ?>. A cotação é buscada de novo a cada 15 minutos.</p>
<?php endif; ?>

<section class="account-grid">
<?php foreach ($grupos as $grupo): $account = $grupo['account']; $filhas = $grupo['children']; ?>
    <article class="account-card account-group <?= $account->status === 'inactive' ? 'is-inactive' : '' ?>">
        <div class="account-card-top">
            <span class="account-symbol" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5A2.5 2.5 0 0 1 5.5 6H18a2 2 0 0 1 2 2v1"/><path d="M3 8.5v8A2.5 2.5 0 0 0 5.5 19H19a2 2 0 0 0 2-2v-5a2 2 0 0 0-2-2H5.5"/><circle cx="16.5" cy="13.5" r="1.2" fill="currentColor" stroke="none"/></svg></span>
            <span class="account-badges">
                <?php if ($filhas): ?><span class="group-badge"><?= count($filhas) + 1 ?> modalidades</span><?php endif; ?>
                <span class="status-badge status-<?= $account->status ?>"><?= $account->status === 'active' ? 'Ativa' : 'Inativa' ?></span>
            </span>
        </div>

        <h3><?= htmlspecialchars($account->name) ?></h3>
        <p><?php if (!empty($account->bank_code)): ?><span class="bank-tag"><?= htmlspecialchars((string) $account->bank_code) ?></span> <?php endif; ?><?= htmlspecialchars($account->bank_name ?: ($typeLabels[$account->account_type] ?? 'Conta')) ?></p>
        <?php if ($moedaDe($account) !== \App\Models\Currency::BRL || !empty($account->broker) || \App\Models\Account::isForeign($account)): ?>
            <p class="currency-chips">
                <?php if ($moedaDe($account) !== \App\Models\Currency::BRL): ?>
                    <span class="currency-chip"><?= htmlspecialchars(\App\Models\Account::currencyBadge($account)) ?></span>
                <?php endif; ?>
                <?php if (!empty($account->broker)): ?><span class="currency-chip is-muted"><?= htmlspecialchars((string) $account->broker) ?></span><?php endif; ?>
                <?php if (\App\Models\Account::isForeign($account)): ?><span class="currency-chip is-foreign">Exterior</span><?php endif; ?>
                <?php if (\App\Models\Account::tracksQuote($account)): ?><span class="currency-chip is-live">Cotação ao vivo</span><?php endif; ?>
            </p>
        <?php endif; ?>

        <?php if ($filhas): ?>
            <div class="account-consolidated">
                <span>Total consolidado</span>
                <strong><?= $money($grupo['total']) ?></strong>
                <small><?= $money($account->current_balance) ?> na conta principal</small>
            </div>
        <?php elseif (($account->account_type ?? '') === 'credit_card'): $marca = \App\Models\Account::cardBrandLabel($account->card_brand ?? null); ?>
            <div class="card-summary">
                <div class="card-summary-item">
                    <span>Limite disponível</span>
                    <strong><?= $money(\App\Models\Account::cardAvailable($account)) ?></strong>
                </div>
                <div class="card-summary-item">
                    <span>Fatura atual</span>
                    <b><?= $money(\App\Models\Account::cardUsed($account)) ?></b>
                </div>
                <div class="card-summary-item">
                    <span>Limite total</span>
                    <b><?= $money($account->credit_limit ?? 0) ?></b>
                </div>
            </div>
            <p class="card-meta">
                <?php if ($marca !== ''): ?><span class="card-chip"><?= htmlspecialchars($marca) ?></span><?php endif; ?>
                <?php if (!empty($account->card_last4)): ?><span class="card-chip">final <?= htmlspecialchars((string) $account->card_last4) ?></span><?php endif; ?>
                <?php if (!empty($account->invoice_due_day)): ?><span class="card-chip">fatura vence dia <?= (int) $account->invoice_due_day ?></span><?php endif; ?>
            </p>
        <?php else: ?>
            <?php if ($valorHoje($account) !== null): ?>
                <strong><?= $money($valorHoje($account)) ?></strong>
                <small><?= htmlspecialchars((string) $valorOriginal($account)) ?> na moeda da conta · <?= htmlspecialchars($typeLabels[$account->account_type] ?? 'Conta') ?></small>
            <?php else: ?>
                <strong><?= $money($account->current_balance) ?></strong>
                <small><?= htmlspecialchars($typeLabels[$account->account_type] ?? 'Conta') ?> · inicial <?= $money($account->initial_balance) ?></small>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($filhas): ?>
            <ul class="account-modalities">
                <?php foreach ($filhas as $filha): $filhaCartao = ($filha->account_type ?? '') === 'credit_card'; ?>
                    <li class="<?= $filha->status === 'inactive' ? 'is-inactive' : '' ?>">
                        <span class="modality-icon" aria-hidden="true"><?= $filhaCartao ? '▭' : '↳' ?></span>
                        <div class="modality-info">
                            <b title="<?= htmlspecialchars($filha->name) ?>"><?= htmlspecialchars($filha->name) ?></b>
                            <small>
                                <?= htmlspecialchars($typeLabels[$filha->account_type] ?? 'Conta') ?>
                                <?php if ($filhaCartao): ?>
                                    <?php if (!empty($filha->card_last4)): ?> · final <?= htmlspecialchars((string) $filha->card_last4) ?><?php endif; ?>
                                    <?php if (!empty($filha->invoice_due_day)): ?> · vence dia <?= (int) $filha->invoice_due_day ?><?php endif; ?>
                                <?php elseif ($filha->account_number): ?>
                                    · <?= htmlspecialchars((string) $filha->account_number) ?>
                                <?php endif; ?>
                            </small>
                        </div>
                        <strong><?php if ($filhaCartao): ?>Fatura <?= $money(\App\Models\Account::cardUsed($filha)) ?><?php elseif ($valorHoje($filha) !== null): ?><?= $money($valorHoje($filha)) ?><small class="modality-original"><?= htmlspecialchars((string) $valorOriginal($filha)) ?></small><?php else: ?><?= $money($filha->current_balance) ?><?php endif; ?></strong>
                        <a class="modality-edit" href="/contas/<?= (int) $filha->id ?>/editar">Editar</a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <div class="card-actions">
            <details class="modality-add">
                <summary>+ Modalidade</summary>
                <div class="modality-menu">
                    <?php foreach (['checking' => 'Corrente', 'savings' => 'Poupança', 'investment' => 'Investimento', 'credit_card' => 'Cartão de crédito', 'other' => 'Outros'] as $tipoChave => $tipoRotulo): ?>
                        <a href="/contas/nova?pai=<?= (int) $account->id ?>&tipo=<?= $tipoChave ?>"><?= $tipoRotulo ?></a>
                    <?php endforeach; ?>
                </div>
            </details>
            <a href="/contas/<?= (int) $account->id ?>/editar">Editar</a>
            <form method="post" action="/contas/<?= (int) $account->id ?>/toggle"><input type="hidden" name="_csrf_token" value="<?= $csrf ?>"><button type="submit"><?= $account->status === 'active' ? 'Desativar' : 'Ativar' ?></button></form>
            <form method="post" action="/contas/<?= (int) $account->id ?>/excluir" data-confirm="Remover esta conta?"><input type="hidden" name="_csrf_token" value="<?= $csrf ?>"><button type="submit" class="danger-text">Excluir</button></form>
        </div>
    </article>
<?php endforeach; ?>

<?php if (!$grupos): ?>
    <div class="empty-state full-span">
        <span class="empty-icon">◒</span>
        <h3>Adicione sua primeira conta</h3>
        <p>Cadastre uma conta corrente, poupança, carteira ou investimento para começar.</p>
        <a class="button button-primary" href="/contas/nova">Cadastrar conta</a>
        <p class="empty-help">Cadastrou e a conta não apareceu? <a href="/_suporte.php">Abra o suporte técnico</a> e rode o teste de gravação para ver o motivo.</p>
    </div>
<?php endif; ?>
</section>

<p class="accounts-hint">
    <strong>Uma conta, várias modalidades.</strong> Se o seu banco tem corrente, poupança e investimento no mesmo lugar,
    cadastre a conta uma vez e use <strong>+ Modalidade</strong> para adicionar as demais — elas ficam agrupadas,
    com saldo próprio e total consolidado. O <strong>cartão de crédito</strong> entra como modalidade e guarda
    limite, disponível, final, bandeira e o dia de vencimento da fatura — cadastre um para cada cartão.
</p>
