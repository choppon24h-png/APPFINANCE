<?php
use App\Services\PlanService;

$totalModulos = count($modulos);
$rotuloOrigem = static fn(?string $o): string => PlanService::rotuloOrigem($o);
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Administração</span>
        <h2 class="page-heading">Planos</h2>
        <p class="page-subtitle">Plano livre para todo cadastro, planos personalizados por módulo e voucher promocional de 6 caracteres.</p>
    </div>
    <div class="hero-actions">
        <a class="button button-primary" href="/admin/planos/novo">Novo plano</a>
        <a class="button button-ghost" href="/admin/usuarios">Usuários</a>
    </div>
</section>

<div class="admin-chips">
    <span class="chip">Planos <b><?= count($cards) ?></b></span>
    <span class="chip">Usuários com plano <b><?= (int) $totalAtivos ?></b></span>
    <span class="chip">Vouchers ativos <b><?= (int) $contadores['ativos'] ?></b></span>
    <span class="chip">Vouchers usados <b><?= (int) $contadores['usados'] ?></b></span>
</div>

<section class="plan-grid">
    <?php foreach ($cards as $card): $p = $card->plano; ?>
        <article class="plan-card<?= (int) $p->is_free === 1 ? ' is-free' : '' ?><?= $p->status !== 'active' ? ' is-off' : '' ?>">
            <header class="plan-card-head">
                <div>
                    <span class="plan-kicker">
                        <?= PlanService::rotuloPeriodicidade((string) $p->billing_period) ?>
                        <?php if ((int) $p->is_free === 1): ?><em class="plan-tag">Livre</em><?php endif; ?>
                        <?php if ((int) $p->is_default === 1): ?><em class="plan-tag is-default">Padrão do cadastro</em><?php endif; ?>
                        <?php if ($p->status !== 'active'): ?><em class="plan-tag is-off">Inativo</em><?php endif; ?>
                    </span>
                    <h3><?= htmlspecialchars((string) $p->name) ?></h3>
                    <?php if (!empty($p->description)): ?>
                        <p class="plan-desc"><?= htmlspecialchars((string) $p->description) ?></p>
                    <?php endif; ?>
                </div>
                <strong class="plan-price"><?= PlanService::formatarPreco((int) $p->price_cents, (string) $p->billing_period) ?></strong>
            </header>

            <dl class="plan-facts">
                <div><dt>Prazo</dt><dd><?= $p->duration_days === null ? 'Indefinido' : (int) $p->duration_days . ' dias corridos' ?></dd></div>
                <div><dt>Módulos</dt><dd><?= $card->modulos === null ? 'Todos (' . $totalModulos . ')' : count($card->modulos) . ' de ' . $totalModulos ?></dd></div>
                <div><dt>Usuários ativos</dt><dd><?= (int) $card->usuarios ?></dd></div>
            </dl>

            <div class="plan-module-list">
                <?php if ($card->modulos === null): ?>
                    <span class="plan-module is-on">Todas as funcionalidades</span>
                <?php else: ?>
                    <?php foreach ($modulos as $chave => $info): ?>
                        <span class="plan-module <?= in_array($chave, $card->modulos, true) ? 'is-on' : '' ?>">
                            <?= in_array($chave, $card->modulos, true) ? '✓' : '·' ?> <?= htmlspecialchars($info['label']) ?>
                        </span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php if (!empty($card->features)): ?>
                <div class="plan-feature-list">
                    <?php foreach ($card->features as $fchave => $fcota): ?>
                        <span class="chip plan-feature-chip">✦ <?= htmlspecialchars(\App\Support\Features::selo((string) $fchave, $fcota === null ? null : (int) $fcota)) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="field-hint">Sem funcionalidades extras. Libere em <a href="/admin/funcionalidades">Funcionalidades</a>.</p>
            <?php endif; ?>

            <footer class="plan-card-actions">
                <a class="button button-secondary" href="/admin/planos/<?= (int) $p->id ?>">Abrir</a>
                <?php if ((int) $p->is_free !== 1): ?>
                    <form method="post" action="/admin/planos/<?= (int) $p->id ?>/toggle">
                        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                        <button class="button button-ghost" type="submit"><?= $p->status === 'active' ? 'Desativar' : 'Ativar' ?></button>
                    </form>
                <?php endif; ?>
            </footer>
        </article>
    <?php endforeach; ?>
</section>

<section class="panel" id="voucher">
    <div class="panel-heading">
        <div><span class="eyebrow">Voucher promocional</span><h3>Campanha de códigos</h3></div>
        <span class="muted-text"><?= (int) $contadores['total'] ?> código(s) no total</span>
    </div>

    <p class="page-subtitle">
        Com a campanha ligada, cada usuário do plano livre recebe um <b>código de 6 caracteres</b> (letras e números,
        sem os que se confundem como 0/O e 1/I). O código libera o plano pelo prazo escolhido — ou sem prazo, quando o
        plano é indefinido.
    </p>

    <form method="post" action="/admin/planos/config" class="form-card compact-form">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <div class="form-grid">
            <label class="invoice-radio field-wide">
                <input type="checkbox" name="voucher_enabled" value="1" <?= (int) $config['voucher_enabled'] === 1 ? 'checked' : '' ?>>
                <span><strong>Habilitar voucher promocional</strong><small>Permite gerar códigos e aceitar o resgate em Meu painel → Meu plano.</small></span>
            </label>

            <label class="field">
                <span>Plano da campanha</span>
                <select name="free_plan_id">
                    <?php foreach ($cards as $card): ?>
                        <option value="<?= (int) $card->plano->id ?>" <?= (int) $config['free_plan_id'] === (int) $card->plano->id ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $card->plano->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="field-hint">Normalmente o Plano Livre.</small>
            </label>

            <label class="field">
                <span>Dias liberados no resgate</span>
                <input type="number" name="voucher_days" min="1" max="3650" placeholder="vazio = prazo do plano"
                       value="<?= $config['voucher_days'] !== null ? (int) $config['voucher_days'] : '' ?>">
                <small class="field-hint">Vazio: usa a duração do plano (indefinido continua indefinido).</small>
            </label>

            <label class="field">
                <span>Validade do código (dias)</span>
                <input type="number" name="voucher_valid_days" min="1" max="3650" placeholder="sem validade"
                       value="<?= $config['voucher_valid_days'] !== null ? (int) $config['voucher_valid_days'] : '' ?>">
                <small class="field-hint">Prazo para o usuário resgatar o código, não para usar o sistema.</small>
            </label>

            <label class="invoice-radio field-wide">
                <input type="checkbox" name="lock_expired" value="1" <?= (int) $config['lock_expired'] === 1 ? 'checked' : '' ?>>
                <span><strong>Travar o sistema quando o prazo vencer</strong><small>O usuário só vê o painel do plano (para inserir um código), o manual e a saída.</small></span>
            </label>
        </div>
        <div class="form-actions">
            <button class="button button-primary" type="submit">Salvar configuração</button>
        </div>
    </form>

    <?php if ($planoLivre): ?>
        <div class="plan-generate">
            <div>
                <strong>Gerar códigos para quem está no <?= htmlspecialchars((string) $planoLivre->name) ?></strong>
                <p class="field-hint">Um código por usuário; quem já tem código ativo é mantido. Depois use “Copiar texto” para enviar.</p>
            </div>
            <form method="post" action="/admin/planos/<?= (int) $planoLivre->id ?>/vouchers" class="inline-form"
                  data-confirm="Gerar um código para cada usuário do plano <?= htmlspecialchars((string) $planoLivre->name) ?>?">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <button class="button button-secondary" type="submit">Gerar códigos</button>
            </form>
            <a class="button button-ghost" href="/admin/planos/<?= (int) $planoLivre->id ?>#vouchers">Ver lista</a>
        </div>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Histórico</span><h3>Últimos resgates</h3></div>
    </div>
    <?php if (!$resgates): ?>
        <div class="empty-state compact">
            <span class="empty-icon" aria-hidden="true">◌</span>
            <h3>Nenhum código resgatado ainda</h3>
            <p>Quando um usuário aplicar um voucher, o registro aparece aqui.</p>
        </div>
    <?php else: ?>
        <div class="data-table-wrap">
            <table class="data-table admin-table">
                <thead><tr><th>Código</th><th>Usuário</th><th>Plano</th><th>Dias</th><th>Quando</th></tr></thead>
                <tbody>
                <?php foreach ($resgates as $r): ?>
                    <tr>
                        <td data-label="Código"><code><?= htmlspecialchars((string) $r->code) ?></code></td>
                        <td data-label="Usuário">
                            <strong><?= htmlspecialchars((string) $r->user_name) ?></strong>
                            <small class="muted-text"><?= htmlspecialchars((string) $r->user_email) ?></small>
                        </td>
                        <td data-label="Plano"><?= htmlspecialchars((string) $r->plan_name) ?></td>
                        <td data-label="Dias"><?= $r->days === null ? 'indefinido' : (int) $r->days . ' dias' ?></td>
                        <td data-label="Quando"><?= date('d/m/Y H:i', strtotime((string) $r->redeemed_at)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
