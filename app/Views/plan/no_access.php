<?php
use App\Services\PlanService;

$plano = $resumo['plano'];
$liberados = $resumo['modulos'] ?? [];
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Plano de acesso</span>
        <h2 class="page-heading"><?= htmlspecialchars((string) $rotulo) ?> não está no seu plano</h2>
        <p class="page-subtitle">
            <?php if ($plano): ?>
                Você está no plano <b><?= htmlspecialchars((string) $plano->name) ?></b>, que não inclui este módulo.
            <?php else: ?>
                Sua conta ainda não tem um plano com este módulo.
            <?php endif; ?>
        </p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/perfil?tab=plano">Ver meu plano</a>
        <a class="button button-secondary" href="/dashboard">Ir para a visão geral</a>
    </div>
</section>

<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow">O que está liberado</span><h3>Módulos do seu plano</h3></div>
    </div>
    <div class="plan-module-grid">
        <?php foreach ($modulos as $chave => $info): ?>
            <div class="plan-module-option <?= in_array($chave, $liberados, true) ? 'is-on' : 'is-off' ?>">
                <span>
                    <strong><?= in_array($chave, $liberados, true) ? '✓' : '🔒' ?> <?= htmlspecialchars($info['label']) ?></strong>
                    <small><?= htmlspecialchars($info['desc']) ?></small>
                </span>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($voucher): ?>
        <h4 class="form-section-title">Tenho um código promocional</h4>
        <form method="post" action="/plano/resgatar" class="plan-code-form">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="redirect" value="/perfil?tab=plano">
            <label class="field">
                <span>Código de 6 caracteres</span>
                <input type="text" name="code" class="code-input" maxlength="6" minlength="6" required
                       autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="A1B2C3">
            </label>
            <button class="button button-primary" type="submit">Aplicar código</button>
        </form>
    <?php endif; ?>

    <p class="field-hint">Para liberar mais módulos, fale com o administrador da conta ou peça um plano com este módulo.</p>
</section>
