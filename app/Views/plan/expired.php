<?php
use App\Services\PlanService;

$plano = $resumo['plano'];
$expira = $resumo['expira'];
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Plano de acesso</span>
        <h2 class="page-heading">Seu período de uso terminou</h2>
        <p class="page-subtitle">
            <?php if ($plano): ?>
                O plano <b><?= htmlspecialchars((string) $plano->name) ?></b> venceu
                <?= $expira ? 'em ' . date('d/m/Y', strtotime($expira)) : '' ?>.
            <?php else: ?>
                Não encontramos um plano ativo nesta conta.
            <?php endif; ?>
            Insira um código promocional para liberar o sistema novamente.
        </p>
    </div>
</section>

<section class="panel plan-locked">
    <div class="plan-locked-icon" aria-hidden="true">🔒</div>
    <h3>O sistema está bloqueado, seus dados continuam salvos</h3>
    <p class="page-subtitle">
        Nada foi apagado: lançamentos, contas, investimentos e patrimônio seguem intactos. Assim que um código válido
        for aplicado, tudo volta a abrir normalmente.
    </p>

    <?php if ($voucher): ?>
        <form method="post" action="/plano/resgatar" class="plan-code-form">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="redirect" value="/dashboard">
            <label class="field">
                <span>Código promocional (6 caracteres)</span>
                <input type="text" name="code" class="code-input" maxlength="6" minlength="6" required
                       autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="A1B2C3">
            </label>
            <button class="button button-primary" type="submit">Aplicar código</button>
        </form>
        <p class="field-hint">O código é enviado pelo administrador. Se você não recebeu, fale com o suporte.</p>
    <?php else: ?>
        <p class="alert alert-warning">A campanha de códigos está desligada no momento. Fale com o administrador para liberar o acesso.</p>
    <?php endif; ?>

    <div class="plan-locked-links">
        <a class="button button-ghost" href="/manual">Abrir o manual</a>
        <a class="button button-ghost" href="/perfil">Meu painel</a>
        <a class="button button-ghost" href="/logout">Sair</a>
    </div>
</section>
