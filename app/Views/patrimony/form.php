<?php
$editing = !empty($asset);
$val = static fn(string $key, mixed $default = '') => htmlspecialchars((string) ($asset->$key ?? $default));
$modo = $asset->payment_mode ?? 'cash';
$grupoAtual = $asset->kind ?? 'imovel';
$tipoAtual = $asset->asset_type ?? 'Casa';
$retornoModo = $asset->expected_return_mode ?? 'percent';
$retornoPeriodo = $asset->expected_return_period ?? 'yearly';
$alertaModo = $asset->alert_mode ?? 'percent';
$situacao = $asset->status ?? 'active';
// Percentual/valor do rendimento e do teto: mostra no formato decimal
// simples (10,5) em vez do valor cru do banco (10.50).
$decimal = static function (string $campo) use ($asset): string {
    $valor = (float) ($asset->$campo ?? 0);
    return $valor > 0 ? number_format($valor, 2, ',', '') : '';
};
$agrupados = [];
foreach ($tipos as $tipo => $grupo) {
    $agrupados[$grupo][] = $tipo;
}
?>
<section class="form-intro">
    <a class="back-link" href="/patrimonio">‹ Voltar para o patrimônio</a>
    <span class="eyebrow">Bens e valorização</span>
    <h2 class="page-heading"><?= $editing ? 'Editar patrimônio' : 'Novo patrimônio' ?></h2>
    <p class="page-subtitle">Informe o valor do bem e o que você espera ganhar com ele. Os gastos e as receitas entram depois, em Lançamentos.</p>
</section>

<form method="post" action="<?= $editing ? '/patrimonio/' . (int) $asset->id . '/atualizar' : '/patrimonio' ?>" class="form-card" data-patrimony-form>
    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

    <h3 class="form-section-title">Dados do bem</h3>
    <div class="form-grid">
        <label class="field field-wide"><span>Nome do bem</span>
            <input type="text" name="name" value="<?= $val('name') ?>" placeholder="Ex.: LOTE NO JARDIM DAS ACÁCIAS" required maxlength="120" autofocus>
            <small class="field-note">Use um nome que você reconheça depois: rua, número ou apelido.</small>
        </label>

        <label class="field"><span>Tipo do bem</span>
            <select name="asset_type" data-patrimony-type>
                <?php foreach ($agrupados as $grupo => $lista): ?>
                    <optgroup label="<?= htmlspecialchars($grupos[$grupo] ?? $grupo) ?>">
                        <?php foreach ($lista as $tipo): ?>
                            <option value="<?= htmlspecialchars($tipo) ?>" data-kind="<?= htmlspecialchars($grupo) ?>" <?= $tipoAtual === $tipo ? 'selected' : '' ?>><?= htmlspecialchars($tipo) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="field"><span>Situação</span>
            <select name="status">
                <?php foreach ($situacoes as $key => $label): ?>
                    <option value="<?= htmlspecialchars($key) ?>" <?= $situacao === $key ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="field"><span>Valor do bem</span>
            <div class="input-prefix"><b>R$</b><input type="text" name="purchase_value" value="<?= $val('purchase_value') ?>" inputmode="decimal" data-money placeholder="0,00" required></div>
            <small class="field-note">Quanto você pagou (ou vai pagar) pelo bem.</small>
        </label>

        <label class="field"><span>Data da compra</span>
            <input type="date" name="purchase_date" value="<?= $val('purchase_date', date('Y-m-d')) ?>">
        </label>
    </div>

    <h3 class="form-section-title">Como foi pago</h3>
    <div class="form-grid">
        <label class="field"><span>Forma de pagamento</span>
            <select name="payment_mode" data-payment-mode>
                <option value="cash" <?= $modo === 'cash' ? 'selected' : '' ?>>À vista</option>
                <option value="installments" <?= $modo === 'installments' ? 'selected' : '' ?>>A prazo (parcelas)</option>
            </select>
            <small class="field-note">A prazo, o sistema cria as parcelas em Lançamentos já vinculadas a este bem.</small>
        </label>
    </div>

    <div class="form-grid" data-installments-block <?= $modo === 'installments' ? '' : 'hidden' ?>>
        <label class="field"><span>Número de parcelas</span>
            <input type="number" name="installments" min="2" max="360" step="1" value="<?= $val('installments', 2) ?>">
        </label>
        <label class="field"><span>Primeiro vencimento</span>
            <input type="date" name="first_due_date" value="<?= $val('first_due_date') ?>">
            <small class="field-note">Em branco, o sistema usa um mês depois da compra.</small>
        </label>
        <label class="field"><span>Conta que paga</span>
            <select name="account_id">
                <option value="">Selecione</option>
                <?php foreach ($accounts as $account): ?>
                    <option value="<?= (int) $account->id ?>" <?= ((int) ($asset->account_id ?? 0) === (int) $account->id) ? 'selected' : '' ?>><?= htmlspecialchars($account->display_name ?? $account->name) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field"><span>Categoria das parcelas <em>opcional</em></span>
            <select name="category_id">
                <option value="">Sem categoria</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category->id ?>" <?= ((int) ($asset->category_id ?? 0) === (int) $category->id) ? 'selected' : '' ?>><?= htmlspecialchars($category->name) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>

    <div data-property-block <?= $grupoAtual === 'imovel' ? '' : 'hidden' ?>>
        <h3 class="form-section-title">Dados do imóvel <em>opcional</em></h3>
        <div class="form-grid">
            <label class="field field-wide"><span>Endereço</span>
                <input type="text" name="address" value="<?= $val('address') ?>" maxlength="255" placeholder="Rua, número, bairro, cidade">
            </label>
            <label class="field"><span>Matrícula / registro</span>
                <input type="text" name="registration_number" value="<?= $val('registration_number') ?>" maxlength="80" placeholder="Número da matrícula">
            </label>
            <label class="field"><span>Escritura</span>
                <input type="text" name="deed" value="<?= $val('deed') ?>" maxlength="80" placeholder="Livro/folha ou escritura">
            </label>
        </div>
    </div>

    <h3 class="form-section-title">Rendimento esperado</h3>
    <div class="form-grid">
        <label class="field"><span>Como você quer informar</span>
            <select name="expected_return_mode">
                <option value="percent" <?= $retornoModo === 'percent' ? 'selected' : '' ?>>Percentual (%)</option>
                <option value="value" <?= $retornoModo === 'value' ? 'selected' : '' ?>>Valor em reais (R$)</option>
            </select>
        </label>
        <label class="field"><span>Período</span>
            <select name="expected_return_period">
                <?php foreach ($periodos as $key => $label): ?>
                    <option value="<?= htmlspecialchars($key) ?>" <?= $retornoPeriodo === $key ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field"><span>Quanto espera ganhar</span>
            <input type="text" name="expected_return_value" value="<?= $decimal('expected_return_value') ?>" inputmode="decimal" data-decimal placeholder="10">
            <small class="field-note">Em percentual, digite <b>10</b> para 10% (aceita 10,5). Em valor, digite <b>600</b> para R$ 600,00. Não use a máscara de centavos.</small>
        </label>
    </div>

    <h3 class="form-section-title">Aviso de teto</h3>
    <div class="form-grid">
        <label class="field"><span>Avisar quando</span>
            <select name="alert_mode">
                <option value="percent" <?= $alertaModo === 'percent' ? 'selected' : '' ?>>O investido passar X% do valor do bem</option>
                <option value="value" <?= $alertaModo === 'value' ? 'selected' : '' ?>>O investido chegar a um valor</option>
            </select>
            <small class="field-note">Serve para saber quando os gastos passaram do planejado.</small>
        </label>
        <label class="field"><span>Limite</span>
            <input type="text" name="alert_value" value="<?= $decimal('alert_value') ?>" inputmode="decimal" data-decimal placeholder="10">
            <small class="field-note">Ex.: 10 (para 10%) ou 15000 (para R$ 15.000). Deixe 0 para não avisar.</small>
        </label>
    </div>

    <div class="form-grid">
        <label class="field field-wide"><span>Observação <em>opcional</em></span>
            <textarea name="notes" rows="3" maxlength="2000" placeholder="Detalhes da negociação, do terreno, do financiamento..."><?= $val('notes') ?></textarea>
        </label>
    </div>

    <div class="form-actions">
        <a class="button button-ghost" href="/patrimonio">Cancelar</a>
        <button type="submit" class="button button-primary"><?= $editing ? 'Salvar alterações' : 'Cadastrar patrimônio' ?></button>
    </div>
</form>

<script>
(function () {
    var form = document.querySelector('[data-patrimony-form]');
    if (!form) return;
    var tipo = form.querySelector('[data-patrimony-type]');
    var blocoImovel = form.querySelector('[data-property-block]');
    var modo = form.querySelector('[data-payment-mode]');
    var blocoParcelas = form.querySelector('[data-installments-block]');

    // Um campo escondido com valor invalido (ex.: parcelas = 1 com min="2")
    // faz o navegador cancelar o envio do formulario sem mostrar nada: era o
    // motivo de "nao aceita editar". Bloco escondido agora fica disabled.
    function desabilitar(bloco, esconder) {
        if (!bloco) return;
        bloco.hidden = esconder;
        bloco.querySelectorAll('input, select, textarea').forEach(function (campo) {
            campo.disabled = esconder;
        });
    }
    function sincronizar() {
        var opcao = tipo && tipo.options[tipo.selectedIndex];
        var grupo = opcao ? opcao.getAttribute('data-kind') : 'outro';
        desabilitar(blocoImovel, grupo !== 'imovel');
        desabilitar(blocoParcelas, !modo || modo.value !== 'installments');
    }
    if (tipo) tipo.addEventListener('change', sincronizar);
    if (modo) modo.addEventListener('change', sincronizar);
    sincronizar();
})();
</script>
