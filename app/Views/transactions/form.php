<?php
$editing = !empty($transaction);
$value = static fn(string $key, mixed $default = '') => htmlspecialchars((string) ($transaction->$key ?? $default));
$type = $transaction->type ?? 'expense';
$frequency = $transaction->frequency ?? 'none';
// Status inicial: pendente (despesa) ou prevista (receita). Dar baixa e uma
// acao separada, feita na lista com o botao Pagar/Receber.
$statusAtual = $transaction->status ?? ($type === 'income' ? 'expected' : 'pending');
$statusOptions = $type === 'income'
    ? ['expected' => 'Prevista', 'received' => 'Recebida', 'late' => 'Atrasada', 'cancelled' => 'Cancelada']
    : ['pending' => 'Pendente', 'paid' => 'Paga', 'overdue' => 'Vencida', 'cancelled' => 'Cancelada'];
// Evento (0018): opcional, vem pre-selecionado quando o usuário clica em
// "+ Conta deste evento" na tela do evento.
$eventos = $events ?? [];
$eventoAtual = (int) ($transaction->event_id ?? ($selectedEvent ?? 0));
?>
<section class="form-intro"><a class="back-link" href="/lancamentos">‹ Voltar para lançamentos</a><span class="eyebrow">Movimentação financeira</span><a class="button button-ghost button-small" href="/lancamentos/importar">Lançar em lote (OFX/CSV)</a><h2 class="page-heading"><?= $editing ? 'Ajuste seu lançamento' : 'O que aconteceu?' ?></h2><p class="page-subtitle">Registre uma receita ou despesa sem perder tempo.</p>
    <?php if ($eventoAtual > 0 && isset($eventos[$eventoAtual])): ?>
        <p class="event-chip"><?= \App\Models\Event::icone('outro') ?> Lançando dentro do evento <b><?= htmlspecialchars($eventos[$eventoAtual]) ?></b> · <a href="/eventos/<?= $eventoAtual ?>">ver evento</a></p>
    <?php endif; ?>
</section>
<form method="post" action="<?= $editing ? '/lancamentos/' . (int) $transaction->id . '/atualizar' : '/lancamentos' ?>" class="form-card" data-transaction-form enctype="multipart/form-data">
    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
    <input type="hidden" name="document_code" value="<?= $value('document_code') ?>" data-doc-code-field>
    <?php require __DIR__ . '/_document_reader.php'; ?>
    <div class="type-switch" role="tablist" aria-label="Tipo de lançamento"><button type="button" class="type-option <?= $type === 'expense' ? 'active' : '' ?>" data-type="expense">Despesa</button><button type="button" class="type-option <?= $type === 'income' ? 'active' : '' ?>" data-type="income">Receita <span class="type-arrow" aria-hidden="true">↑</span></button><input type="hidden" name="type" value="<?= htmlspecialchars($type) ?>" data-type-input></div>
    <div class="form-grid">
        <label class="field field-wide"><span>Descrição</span><input type="text" name="description" value="<?= $value('description') ?>" placeholder="Ex.: CONTA DE LUZ" required maxlength="180" autofocus><small class="field-note">O texto segue a preferência de Meus dados: <?= \App\Support\TextCase::preferencia() === 'lower' ? 'minúsculas' : 'MAIÚSCULAS' ?>.</small></label>
        <label class="field"><span>Valor</span><div class="input-prefix"><b>R$</b><input type="text" name="amount" value="<?= $value('amount') ?>" inputmode="decimal" data-money placeholder="0,00" step="0.01" min="0.01" required></div></label>
        <?php /* display_name já traz a hierarquia (↳) e o tipo da conta; aqui só
                 complementamos com o final do cartão, sem repetir o tipo. */ ?>
        <label class="field"><span>Conta</span><select name="account_id" required data-account-select><option value="">Selecione</option><?php foreach ($accounts as $account): $ehCartao = ($account->account_type ?? '') === 'credit_card'; ?><option value="<?= (int) $account->id ?>" data-card="<?= $ehCartao ? '1' : '0' ?>" <?= ((int) ($transaction->account_id ?? 0) === (int) $account->id) ? 'selected' : '' ?>><?= htmlspecialchars($account->display_name ?? $account->name) ?><?= $ehCartao && !empty($account->card_last4) ? ' · final ' . htmlspecialchars((string) $account->card_last4) : (!$ehCartao && (int) ($account->depth ?? 0) === 0 && !empty($account->bank_name) ? ' · ' . htmlspecialchars($account->bank_name) : '') ?></option><?php endforeach; ?></select><?php if (!$accounts): ?><small class="field-help">Cadastre uma conta antes de lançar.</small><?php endif; ?></label>
        <label class="field"><span>Categoria</span><select name="category_id" data-category-select><option value="">Sem categoria</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category->id ?>" data-category-type="<?= htmlspecialchars($category->type) ?>" <?= ((int) ($transaction->category_id ?? 0) === (int) $category->id) ? 'selected' : '' ?>><?= htmlspecialchars($category->name) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Centro de custo / imóvel <em>opcional</em></span><select name="cost_center_id"><?php $selected = (int) ($transaction->cost_center_id ?? 0); require __DIR__ . '/_cost_center_options.php'; ?></select></label>
        <label class="field"><span>Patrimônio <em>opcional</em></span><select name="patrimony_id"><option value="">Sem vínculo</option><?php foreach (($patrimonyAssets ?? []) as $bem): ?><option value="<?= (int) $bem->id ?>" <?= ((int) ($transaction->patrimony_id ?? 0) === (int) $bem->id) ? 'selected' : '' ?>><?= htmlspecialchars($bem->name) ?> · <?= htmlspecialchars($bem->asset_type) ?></option><?php endforeach; ?></select><small class="field-note"><?= empty($patrimonyAssets) ? '<a href="/patrimonio/novo">Cadastre um bem</a> para somar gastos e receitas ao patrimônio.' : 'Despesa vinculada soma no valor do bem; receita abate.' ?></small></label>
        <label class="field"><span>Evento <em>opcional</em></span><select name="event_id"><option value="">Sem evento</option><?php foreach ($eventos as $eventoId => $eventoNome): ?><option value="<?= (int) $eventoId ?>" <?= $eventoAtual === (int) $eventoId ? 'selected' : '' ?>><?= htmlspecialchars($eventoNome) ?></option><?php endforeach; ?></select><small class="field-note"><?= empty($eventos) ? '<a href="/eventos/novo">Crie um evento</a> para agrupar as contas de uma viagem, festa ou obra.' : 'Agrupa as contas de uma viagem, festa ou obra. <a href="/eventos">Ver eventos</a>' ?></small></label>
        <label class="field"><span>Vencimento</span><input type="date" name="due_date" value="<?= $value('due_date') ?>"><small class="field-note">Quando este valor precisa ser pago ou recebido.</small></label>
        <label class="field"><span>Forma de pagamento</span><select name="payment_method"><option value="">Não informado</option><?php $formas = $paymentMethods ?? []; foreach ($formas as $key => $label): ?><option value="<?= htmlspecialchars($key) ?>" <?= ($transaction->payment_method ?? '') === $key ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option><?php endforeach; ?></select><small class="field-note"><a href="/formas-pagamento">Cadastrar nova forma</a></small></label>
        <label class="field"><span>Data do lançamento</span><input type="date" name="transaction_date" value="<?= $value('transaction_date', date('Y-m-d')) ?>" required><small class="field-note">Data em que o gasto ou a entrada aconteceu.</small></label>
        <?php /* Status: sempre um seletor. No cadastro novo já vem Pendente
                 (despesa) ou Prevista (receita), mas o usuário pode marcar
                 Paga/Recebida na hora — antes o campo era fixo e obrigava a
                 dar baixa depois, na lista. */ ?>
        <label class="field"><span>Status</span>
            <select name="status" data-status-select><?php foreach ($statusOptions as $key => $label): ?><option value="<?= $key ?>" <?= $statusAtual === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select>
            <small class="field-note"><?= $editing ? 'Use para corrigir o status deste lançamento.' : 'Já vem como ' . ($type === 'income' ? 'Prevista' : 'Pendente') . '. Se já foi ' . ($type === 'income' ? 'recebido' : 'pago') . ', troque aqui mesmo.' ?></small>
        </label>
    </div>
    <details class="advanced-options" <?= $editing ? 'open' : '' ?>>
        <summary>Mais opções <span>Recorrência e observação</span></summary>
        <div class="form-grid advanced-grid">
            <label class="field"><span>Recorrência</span><select name="frequency" <?= $editing ? 'disabled' : '' ?>><option value="none">Não repetir</option><?php foreach (['daily'=>'Diária','weekly'=>'Semanal','biweekly'=>'Quinzenal','monthly'=>'Mensal','bimonthly'=>'Bimestral','quarterly'=>'Trimestral','semiannual'=>'Semestral','annual'=>'Anual'] as $key => $label): ?><option value="<?= $key ?>" <?= $frequency === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
            <label class="field"><span>Fim da recorrência</span><input type="date" name="end_date" value="<?= $value('end_date') ?>" <?= $editing ? 'disabled' : '' ?>></label>
            <label class="field field-wide"><span>Observação <em>opcional</em></span><textarea name="notes" rows="3" maxlength="2000" placeholder="Algum detalhe importante?"><?= $value('notes') ?></textarea></label>
        </div>
    </details>
    <?php require __DIR__ . '/_attachment_field.php'; ?>
    <div class="form-actions"><a href="/lancamentos" class="button button-ghost">Cancelar</a><button class="button button-primary" type="submit" data-save-button data-editing="<?= $editing ? '1' : '0' ?>"><?= $editing ? 'Salvar alterações' : 'Salvar lançamento' ?></button></div>
</form>

