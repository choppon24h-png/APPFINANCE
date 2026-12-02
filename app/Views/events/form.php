<?php
$editing = !empty($event);
$val = static fn(string $key, mixed $default = '') => htmlspecialchars((string) ($event->$key ?? $default));
$tipoAtual = (string) ($event->kind ?? 'viagem');
$situacaoAtual = (string) ($event->status ?? 'active');
$orcamento = (float) ($event->budget ?? 0);
$orcamentoTexto = $orcamento > 0 ? number_format($orcamento, 2, ',', '') : '';
?>
<section class="form-intro">
    <a class="back-link" href="<?= $editing ? '/eventos/' . (int) $event->id : '/eventos' ?>">‹ Voltar para os eventos</a>
    <span class="eyebrow">Agrupar contas de um acontecimento</span>
    <h2 class="page-heading"><?= $editing ? 'Editar evento' : 'Novo evento' ?></h2>
    <p class="page-subtitle">Dê um nome fácil de reconhecer (por exemplo, VIAGEM A PARIS), escolha o período e, se quiser, um orçamento. As contas continuam sendo lançadas normalmente em Lançamentos.</p>
</section>

<form method="post" action="<?= $editing ? '/eventos/' . (int) $event->id . '/atualizar' : '/eventos' ?>" class="form-card">
    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

    <h3 class="form-section-title">Dados do evento</h3>
    <div class="form-grid">
        <label class="field field-wide"><span>Nome do evento</span>
            <input type="text" name="name" value="<?= $val('name') ?>" placeholder="EX.: VIAGEM A PARIS" required maxlength="120" autofocus>
            <small class="field-note">Aparece na lista de lançamentos e nos filtros. Use algo que você reconheça rápido.</small>
        </label>
        <label class="field"><span>Tipo</span>
            <select name="kind">
                <?php foreach ($tipos as $chave => $rotulo): ?>
                    <option value="<?= htmlspecialchars($chave) ?>" <?= $tipoAtual === $chave ? 'selected' : '' ?>><?= \App\Models\Event::icone($chave) ?> <?= htmlspecialchars($rotulo) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field"><span>Situação</span>
            <select name="status">
                <?php foreach ($situacoes as $chave => $rotulo): ?>
                    <option value="<?= htmlspecialchars($chave) ?>" <?= $situacaoAtual === $chave ? 'selected' : '' ?>><?= htmlspecialchars($rotulo) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field"><span>Início</span>
            <input type="date" name="start_date" value="<?= $val('start_date') ?>">
            <small class="field-note">Opcional. Ajuda a lembrar quando a viagem começa.</small>
        </label>
        <label class="field"><span>Término</span>
            <input type="date" name="end_date" value="<?= $val('end_date') ?>">
            <small class="field-note">Opcional. Pode ficar em aberto durante a viagem.</small>
        </label>
        <label class="field"><span>Orçamento previsto</span>
            <div class="input-prefix"><b>R$</b><input type="text" name="budget" value="<?= htmlspecialchars($orcamentoTexto) ?>" inputmode="decimal" data-money placeholder="0,00"></div>
            <small class="field-note">Deixe em branco se não quiser controlar limite. O sistema mostra quanto já foi gasto e quanto falta.</small>
        </label>
        <label class="field field-wide"><span>Observação</span>
            <input type="text" name="description" value="<?= $val('description') ?>" maxlength="255" placeholder="Ex.: passagens, hotel e passeios de 10 dias">
        </label>
    </div>

    <div class="form-actions">
        <a class="button button-ghost" href="<?= $editing ? '/eventos/' . (int) $event->id : '/eventos' ?>">Cancelar</a>
        <button class="button button-primary" type="submit"><?= $editing ? 'Salvar alterações' : 'Criar evento' ?></button>
    </div>
</form>

<?php if ($editing): ?>
    <section class="panel danger-panel">
        <div>
            <h3>Excluir evento</h3>
            <p class="muted-text">O evento sai da lista e os lançamentos continuam em Lançamentos, apenas sem o vínculo. Nenhuma conta é apagada.</p>
        </div>
        <form method="post" action="/eventos/<?= (int) $event->id ?>/excluir" onsubmit="return confirm('Excluir este evento? Os lançamentos continuam salvos, sem o vínculo.');">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
            <button class="button button-danger" type="submit">Excluir evento</button>
        </form>
    </section>
<?php endif; ?>
