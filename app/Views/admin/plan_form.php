<?php
use App\Services\PlanService;

$editando = $plano !== null;
$selecionados = $selecionados ?? null;
$todosModulos = $selecionados === null;
$duracaoDias = $editando && $plano->duration_days !== null;
$valorPreco = $editando ? number_format((int) $plano->price_cents / 100, 2, ',', '.') : '';
$acoes = static fn(object $v): string => (string) $v->status;
$statusRotulo = ['active' => 'Ativo', 'used' => 'Usado', 'canceled' => 'Cancelado', 'expired' => 'Vencido'];

// Texto pronto para compartilhar (copiar e colar no WhatsApp/e-mail)
$textoVouchers = '';
if ($editando && $vouchers) {
    $linhas = [];
    foreach ($vouchers as $v) {
        if ($v->status !== 'active') {
            continue;
        }
        $linhas[] = ($v->user_name ? $v->user_name . ' — ' : '') . $v->code;
    }
    if ($linhas) {
        $textoVouchers = "SOMASE · código promocional\nPlano: " . $plano->name . "\n\n" . implode("\n", $linhas)
            . "\n\nUse em: Meu painel → Meu plano → Inserir código.";
    }
}
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Administração · Planos</span>
        <h2 class="page-heading"><?= $editando ? htmlspecialchars((string) $plano->name) : 'Novo plano' ?></h2>
        <p class="page-subtitle">
            <?= $editando
                ? 'Preço, prazo e módulos liberados. Alterações valem para quem entrar no plano a partir de agora.'
                : 'Defina nome, valor e quais módulos o plano libera. O plano livre já existe e atende todo cadastro.' ?>
        </p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/admin/planos">Voltar</a>
        <?php if ($editando && (int) $plano->is_free !== 1): ?>
            <form method="post" action="/admin/planos/<?= (int) $plano->id ?>/toggle">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <button class="button button-secondary" type="submit"><?= $plano->status === 'active' ? 'Desativar' : 'Ativar' ?></button>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if ($editando): ?>
    <div class="admin-chips">
        <span class="chip"><?= PlanService::formatarPreco((int) $plano->price_cents, (string) $plano->billing_period) ?></span>
        <span class="chip">Prazo <b><?= $plano->duration_days === null ? 'indefinido' : (int) $plano->duration_days . ' dias' ?></b></span>
        <span class="chip">Usuários ativos <b><?= count($usuarios) ?></b></span>
        <span class="chip">Vouchers <b><?= count($vouchers) ?></b></span>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Dados do plano</span><h3><?= $editando ? 'Editar plano' : 'Criar plano' ?></h3></div>
    </div>

    <form method="post" action="<?= $editando ? '/admin/planos/' . (int) $plano->id . '/atualizar' : '/admin/planos' ?>" class="form-card">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <div class="form-grid">
            <label class="field field-wide">
                <span>Nome do plano</span>
                <input type="text" name="name" required maxlength="120" placeholder="Ex.: Plano Profissional"
                       value="<?= $editando ? htmlspecialchars((string) $plano->name) : '' ?>">
            </label>

            <label class="field field-wide">
                <span>Descrição curta (opcional)</span>
                <input type="text" name="description" maxlength="255" placeholder="Aparece no cartão do plano"
                       value="<?= $editando ? htmlspecialchars((string) ($plano->description ?? '')) : '' ?>">
            </label>

            <label class="field">
                <span>Valor</span>
                <input type="text" name="price" inputmode="decimal" placeholder="0,00"
                       value="<?= htmlspecialchars($valorPreco) ?>">
                <small class="field-hint">Use vírgula para centavos: 49,90.</small>
            </label>

            <label class="field">
                <span>Cobrança</span>
                <select name="billing_period">
                    <?php foreach (['monthly' => 'Mensal', 'yearly' => 'Anual', 'lifetime' => 'Vitalício (pagamento único)', 'free' => 'Gratuito'] as $chave => $rotulo): ?>
                        <option value="<?= $chave ?>" <?= $editando && $plano->billing_period === $chave ? 'selected' : '' ?>><?= $rotulo ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <div class="field">
                <span>Prazo do plano</span>
                <div class="plan-duration">
                    <label class="invoice-radio">
                        <input type="radio" name="duration_mode" value="indefinido" <?= $duracaoDias ? '' : 'checked' ?>>
                        <span><strong>Indefinido</strong><small>Não vence</small></span>
                    </label>
                    <label class="invoice-radio">
                        <input type="radio" name="duration_mode" value="dias" <?= $duracaoDias ? 'checked' : '' ?>>
                        <span><strong>Dias corridos</strong><small>Trava ao vencer</small></span>
                    </label>
                </div>
            </div>

            <label class="field">
                <span>Quantos dias corridos</span>
                <input type="number" name="duration_days" min="1" max="3650" placeholder="60"
                       value="<?= $editando && $plano->duration_days !== null ? (int) $plano->duration_days : '' ?>">
                <small class="field-hint">Usado quando o prazo é “dias corridos” e para novos usuários do plano.</small>
            </label>

            <label class="field">
                <span>Ordem na lista</span>
                <input type="number" name="sort_order" min="0" max="999"
                       value="<?= $editando ? (int) $plano->sort_order : 10 ?>">
            </label>

            <label class="field">
                <span>Situação</span>
                <select name="status">
                    <option value="active" <?= $editando && $plano->status === 'active' ? 'selected' : '' ?>>Ativo</option>
                    <option value="inactive" <?= $editando && $plano->status === 'inactive' ? 'selected' : '' ?>>Inativo</option>
                </select>
            </label>

            <label class="invoice-radio">
                <input type="checkbox" name="is_free" value="1" <?= $editando && (int) $plano->is_free === 1 ? 'checked' : '' ?>>
                <span><strong>Plano gratuito</strong><small>Zera o valor e a cobrança</small></span>
            </label>

            <label class="invoice-radio">
                <input type="checkbox" name="is_default" value="1" <?= $editando && (int) $plano->is_default === 1 ? 'checked' : '' ?>>
                <span><strong>Padrão do cadastro</strong><small>Todo novo usuário entra neste plano</small></span>
            </label>
        </div>

        <h4 class="form-section-title">Módulos liberados</h4>
        <label class="invoice-radio field-wide">
            <input type="checkbox" name="modules_all" value="1" <?= $todosModulos ? 'checked' : '' ?>>
            <span><strong>Todas as funcionalidades</strong><small>Inclui também os módulos criados no futuro.</small></span>
        </label>

        <div class="plan-module-grid">
            <?php foreach ($modulos as $chave => $info): ?>
                <label class="plan-module-option">
                    <input type="checkbox" name="modules[]" value="<?= htmlspecialchars($chave) ?>"
                        <?= $selecionados === null || in_array($chave, $selecionados, true) ? 'checked' : '' ?>>
                    <span>
                        <strong><?= htmlspecialchars($info['label']) ?></strong>
                        <small><?= htmlspecialchars($info['desc']) ?></small>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>

        <h4 class="form-section-title">Funcionalidades extras</h4>
        <p class="field-hint field-wide">
            Recursos opcionais, separados dos módulos e desligados por padrão. O que não estiver
            marcado aqui não aparece para o usuário. O Plano Livre pode receber a liberação
            temporária em <a href="/admin/funcionalidades">Funcionalidades</a>.
        </p>
        <?php foreach (($funcionalidades ?? []) as $chave => $info): ?>
            <?php
            $liberada = array_key_exists($chave, (array) ($features ?? []));
            $cota = $liberada ? ($features[$chave] ?? null) : null;
            ?>
            <div class="feature-row">
                <label class="invoice-radio">
                    <input type="checkbox" name="features[]" value="<?= htmlspecialchars($chave) ?>"
                        data-feature-toggle="<?= htmlspecialchars($chave) ?>" <?= $liberada ? 'checked' : '' ?>>
                    <span>
                        <strong><?= htmlspecialchars($info['label']) ?></strong>
                        <small><?= htmlspecialchars($info['desc']) ?><?= !empty($info['paid']) ? ' · recurso pago' : '' ?></small>
                    </span>
                </label>
                <label class="feature-quota">
                    <span>Cota mensal</span>
                    <input type="number" min="0" step="1" inputmode="numeric"
                           name="feature_quota[<?= htmlspecialchars($chave) ?>]"
                           value="<?= $cota === null ? '' : (int) $cota ?>"
                           placeholder="sem limite" data-feature-quota="<?= htmlspecialchars($chave) ?>">
                    <small><?= htmlspecialchars(\App\Support\Features::textoCota($chave, $cota)) ?> · vazio = sem limite</small>
                </label>
            </div>
        <?php endforeach; ?>

        <div class="form-actions">
            <a class="button button-ghost" href="/admin/planos">Cancelar</a>
            <button class="button button-primary" type="submit"><?= $editando ? 'Salvar plano' : 'Criar plano' ?></button>
        </div>
    </form>

    <?php if ($editando && (int) $plano->is_free !== 1): ?>
        <div class="plan-danger">
            <form method="post" action="/admin/planos/<?= (int) $plano->id ?>/excluir"
                  data-confirm="Excluir o plano <?= htmlspecialchars((string) $plano->name) ?>? Só funciona se ninguém tiver usado.">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <button class="button button-danger" type="submit">Excluir plano</button>
            </form>
            <p class="field-hint">O plano livre e planos com histórico não podem ser excluídos — desative-os.</p>
        </div>
    <?php endif; ?>
</section>

<?php if ($editando): ?>
<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Prazo em lote</span><h3>Aplicar o prazo a todos os usuários do plano</h3></div>
    </div>
    <p class="page-subtitle">
        Recalcula a data de vencimento de quem está com este plano ativo, contando a partir de hoje.
        Use ao definir os 60 dias do plano livre para toda a base.
    </p>
    <form method="post" action="/admin/planos/<?= (int) $plano->id ?>/prazo" class="inline-form"
          data-confirm="Reaplicar o prazo para todos os usuários com este plano ativo?">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <label class="field">
            <span>Dias corridos (vazio = sem prazo)</span>
            <input type="number" name="days" min="1" max="3650"
                   value="<?= $plano->duration_days !== null ? (int) $plano->duration_days : '' ?>">
        </label>
        <button class="button button-secondary" type="submit">Aplicar a todos</button>
    </form>
</section>

<section class="panel" id="vouchers">
    <div class="panel-heading">
        <div><span class="eyebrow">Voucher promocional</span><h3>Códigos deste plano</h3></div>
        <div class="hero-actions">
            <?php if ($vouchers): ?>
                <a class="button button-ghost" href="/admin/planos/<?= (int) $plano->id ?>/vouchers.csv">Exportar CSV</a>
            <?php endif; ?>
        </div>
    </div>

    <p class="page-subtitle">
        Cada código tem 6 caracteres e serve para um usuário. Ao resgatar, libera
        <b><?= $plano->duration_days === null ? 'o plano sem prazo' : (int) $plano->duration_days . ' dias corridos' ?></b>
        (ou os dias definidos na campanha).
    </p>

    <form method="post" action="/admin/planos/<?= (int) $plano->id ?>/vouchers" class="form-card compact-form">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <div class="form-grid">
            <label class="field">
                <span>Usuário (opcional)</span>
                <select name="user_id">
                    <option value="0">Todos os usuários deste plano</option>
                    <?php foreach ($usuarios as $u): ?>
                        <option value="<?= (int) $u->id ?>"><?= htmlspecialchars((string) $u->name) ?> · <?= htmlspecialchars((string) $u->email) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span>Dias liberados</span>
                <input type="number" name="duration_days" min="1" max="3650" placeholder="prazo do plano">
            </label>
            <label class="field">
                <span>Validade do código (dias)</span>
                <input type="number" name="valid_days" min="1" max="3650" placeholder="sem validade">
            </label>
        </div>
        <div class="form-actions">
            <button class="button button-primary" type="submit">Gerar código(s)</button>
        </div>
    </form>

    <?php if (!$vouchers): ?>
        <div class="empty-state compact">
            <span class="empty-icon" aria-hidden="true">◌</span>
            <h3>Nenhum código gerado</h3>
            <p>Use o formulário acima para criar o primeiro voucher deste plano.</p>
        </div>
    <?php else: ?>
        <div class="plan-share">
            <div>
                <strong>Compartilhar</strong>
                <p class="field-hint">Copie a lista pronta e envie por WhatsApp ou e-mail. O envio automático por e-mail será ligado quando o SMTP estiver configurado.</p>
            </div>
            <button type="button" class="button button-secondary" data-copy-text="<?= htmlspecialchars($textoVouchers) ?>">Copiar texto</button>
            <a class="button button-ghost" href="mailto:?subject=<?= rawurlencode('Seu código de acesso ao SOMASE') ?>&body=<?= rawurlencode($textoVouchers) ?>">Enviar por e-mail</a>
        </div>

        <div class="data-table-wrap">
            <table class="data-table admin-table">
                <thead><tr><th>Código</th><th>Usuário</th><th>Dias</th><th>Status</th><th>Validade</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($vouchers as $v): ?>
                    <tr>
                        <td data-label="Código">
                            <code id="voucher-<?= (int) $v->id ?>"><?= htmlspecialchars((string) $v->code) ?></code>
                            <button type="button" class="link-button" data-copy-target="#voucher-<?= (int) $v->id ?>">copiar</button>
                        </td>
                        <td data-label="Usuário">
                            <?php if ($v->user_name): ?>
                                <strong><?= htmlspecialchars((string) $v->user_name) ?></strong>
                                <small class="muted-text"><?= htmlspecialchars((string) $v->user_email) ?></small>
                            <?php else: ?>
                                <span class="muted-text">Campanha (qualquer usuário)</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Dias"><?= $v->duration_days === null ? 'prazo do plano' : (int) $v->duration_days . ' dias' ?></td>
                        <td data-label="Status">
                            <span class="status-badge status-<?= $v->status === 'active' ? 'active' : ($v->status === 'used' ? 'pending' : 'inactive') ?>">
                                <?= $statusRotulo[$v->status] ?? $v->status ?>
                            </span>
                        </td>
                        <td data-label="Validade"><?= $v->expires_at ? date('d/m/Y', strtotime((string) $v->expires_at)) : 'sem validade' ?></td>
                        <td class="row-actions">
                            <?php if ($v->status === 'active'): ?>
                                <form method="post" action="/admin/vouchers/<?= (int) $v->id ?>/cancelar"
                                      data-confirm="Cancelar o código <?= htmlspecialchars((string) $v->code) ?>?">
                                    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                    <button class="link-button" type="submit">cancelar</button>
                                </form>
                            <?php else: ?>
                                <span class="muted-text">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Assinantes</span><h3>Usuários com este plano ativo</h3></div>
        <span class="muted-text"><?= count($usuarios) ?> usuário(s)</span>
    </div>
    <?php if (!$usuarios): ?>
        <div class="empty-state compact">
            <span class="empty-icon" aria-hidden="true">◌</span>
            <h3>Ninguém neste plano ainda</h3>
            <p>Aplique o plano pela ficha do usuário ou gere um voucher para ele.</p>
        </div>
    <?php else: ?>
        <div class="data-table-wrap">
            <table class="data-table admin-table">
                <thead><tr><th>Usuário</th><th>Origem</th><th>Início</th><th>Vencimento</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($usuarios as $u): ?>
                    <tr>
                        <td data-label="Usuário">
                            <strong><?= htmlspecialchars((string) $u->name) ?></strong>
                            <small class="muted-text"><?= htmlspecialchars((string) $u->email) ?></small>
                        </td>
                        <td data-label="Origem"><?= PlanService::rotuloOrigem($u->source) ?></td>
                        <td data-label="Início"><?= date('d/m/Y', strtotime((string) $u->started_at)) ?></td>
                        <td data-label="Vencimento"><?= $u->expires_at ? date('d/m/Y', strtotime((string) $u->expires_at)) : 'sem prazo' ?></td>
                        <td class="row-actions"><a class="action-link" href="/admin/usuarios/<?= (int) $u->id ?>">Gerenciar</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
