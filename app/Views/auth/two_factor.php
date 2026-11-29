<?php $erro = $erro ?? null; ?>
<div class="auth-welcome">
    <h1>Verificação em duas etapas</h1>
    <p>Digite o código de 6 dígitos do aplicativo autenticador<?= !empty($email) ? ' da conta ' . htmlspecialchars((string) $email) : '' ?>.</p>
</div>

<?php if (!empty($erro)): ?>
    <div class="auth-alert" role="alert"><span aria-hidden="true">!</span><span><?= htmlspecialchars((string) $erro) ?></span></div>
<?php endif; ?>

<form method="POST" action="/login/2fa" class="auth-form" autocomplete="off">
    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars((string) $csrf) ?>">
    <label class="field">
        <span>Código do aplicativo</span>
        <span class="auth-field">
            <span class="field-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="4" y="10.5" width="16" height="10" rx="2.5"/><path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7"/></svg></span>
            <input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000"
                   class="code-input" required autofocus autocomplete="one-time-code">
        </span>
    </label>
    <button class="button button-primary button-block" type="submit">Confirmar e entrar</button>
</form>

<p class="auth-footnote"><a href="/login">Voltar para o login</a> · o código muda a cada 30 segundos.</p>
