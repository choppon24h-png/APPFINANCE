<?php
$membroDesde = !empty($usuario->created_at) ? date('d/m/Y', strtotime((string) $usuario->created_at)) : '—';
$ultimoAcesso = !empty($usuario->last_login_at) ? date('d/m/Y H:i', strtotime((string) $usuario->last_login_at)) : 'primeiro acesso';
$doisFatores = (int) ($usuario->two_factor_enabled ?? 0) === 1;
$f = static fn(string $campo, string $default = '') => htmlspecialchars((string) ($prefs->$campo ?? $default));
$caixaAtual = \App\Support\TextCase::preferencia();
$planoAtual = $plano['plano'] ?? null;
$prazoPlano = \App\Services\PlanService::textoPrazo($plano['expira'] ?? null, $plano['dias'] ?? null);
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Sua conta</span>
        <h2 class="page-heading">Meu painel</h2>
        <p class="page-subtitle">Senha, verificação em duas etapas e a personalização das notificações que o sistema envia para você.</p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/notificacoes">Caixa de entrada<?= $naoLidas > 0 ? ' · ' . (int) $naoLidas : '' ?></a>
    </div>
</section>

<nav class="tab-bar" aria-label="Seções do painel">
    <a class="tab <?= $aba === 'dados' ? 'active' : '' ?>" href="/perfil?tab=dados">Meus dados</a>
    <a class="tab <?= $aba === 'senha' ? 'active' : '' ?>" href="/perfil?tab=senha">Alterar senha</a>
    <a class="tab <?= $aba === 'seguranca' ? 'active' : '' ?>" href="/perfil?tab=seguranca">Segurança (2FA) <?= $doisFatores ? '<span class="tag-on">ativo</span>' : '' ?></a>
    <a class="tab <?= $aba === 'notificacoes' ? 'active' : '' ?>" href="/perfil?tab=notificacoes">Notificações</a>
    <a class="tab <?= $aba === 'plano' ? 'active' : '' ?>" href="/perfil?tab=plano">Meu plano<?= !empty($plano['vencido']) ? ' <span class="tag-off">vencido</span>' : '' ?></a>
</nav>

<?php if ($aba === 'dados'): ?>
<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Identificação</span><h3>Seus dados</h3></div></div>
    <div class="profile-facts">
        <div><span>Nome</span><strong><?= htmlspecialchars((string) $usuario->name) ?></strong></div>
        <div><span>E-mail</span><strong><?= htmlspecialchars((string) $usuario->email) ?></strong></div>
        <div><span>Perfil de acesso</span><strong><?= htmlspecialchars((string) ($usuario->role_name ?? 'Usuário')) ?></strong></div>
        <div><span>Na SOMASE desde</span><strong><?= $membroDesde ?></strong></div>
        <div><span>Último acesso</span><strong><?= $ultimoAcesso ?></strong></div>
        <div><span>Verificação em duas etapas</span><strong class="<?= $doisFatores ? 'positive' : 'muted-text' ?>"><?= $doisFatores ? 'Ativada' : 'Desativada' ?></strong></div>
        <div><span>Plano</span><strong><?= $planoAtual ? htmlspecialchars((string) $planoAtual->name) : 'Sem plano' ?><?= $planoAtual && (int) $planoAtual->is_free === 1 ? ' <em class="tag-on">livre</em>' : '' ?></strong></div>
        <div><span>Prazo do plano</span><strong class="<?= !empty($plano['vencido']) ? 'negative' : '' ?>"><?= htmlspecialchars($prazoPlano) ?></strong></div>
    </div>
    <p class="field-hint">Para corrigir nome ou e-mail, fale com o administrador da conta — assim o histórico financeiro continua íntegro.</p>
</section>

<section class="panel" id="personalize">
    <div class="panel-heading"><div><span class="eyebrow">Configurações e personalize</span><h3>Como os textos aparecem</h3></div></div>
    <p class="page-subtitle">Escolha a caixa usada nos campos de texto do sistema. Em MAIÚSCULAS os lançamentos ficam mais visíveis na lista — é o padrão da SOMASE.</p>
    <form method="post" action="/perfil/configuracoes" class="form-card compact-form">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <div class="form-grid">
            <label class="invoice-radio">
                <input type="radio" name="text_case" value="upper" <?= $caixaAtual === 'upper' ? 'checked' : '' ?>>
                <span><strong>MAIÚSCULAS (padrão)</strong><small>Ex.: CONTA DE LUZ · LOTE NO JARDIM DAS ACÁCIAS</small></span>
            </label>
            <label class="invoice-radio">
                <input type="radio" name="text_case" value="lower" <?= $caixaAtual === 'lower' ? 'checked' : '' ?>>
                <span><strong>minúsculas</strong><small>Ex.: conta de luz · lote no jardim das acácias</small></span>
            </label>
        </div>
        <p class="field-hint">A preferência vale para lançamentos (descrição e observação), patrimônio, contas, categorias, centros de custo e formas de pagamento. E-mails, senhas e valores não mudam.</p>
        <div class="form-actions">
            <button class="button button-primary" type="submit">Salvar preferência</button>
        </div>
    </form>
</section>

<?php $iaResolvida = $funcionalidades['ai_ocr'] ?? null; ?>
<?php if ($iaResolvida && $iaResolvida['enabled']): ?>
<section class="panel" id="privacidade-ia">
    <div class="panel-heading"><div><span class="eyebrow">Privacidade</span><h3>Leitura de documentos com IA</h3></div></div>
    <p class="page-subtitle">
        Quando você usa a leitura com IA, a foto do cupom é enviada para a Claude ou o Gemini apenas
        para extrair valor, data, CNPJ e pagamentos. Desmarcar abaixo desliga isso para você — o leitor
        padrão, que roda no seu navegador, continua funcionando normalmente.
    </p>
    <form method="post" action="/perfil/ia" class="form-card compact-form">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <label class="invoice-radio field-wide">
            <input type="checkbox" name="ai_opt_out" value="1" <?= !empty($iaOptOut) ? 'checked' : '' ?>>
            <span>
                <strong>Não enviar documentos para a IA</strong>
                <small>Você mantém a funcionalidade no plano, mas nenhuma imagem sai do servidor.</small>
            </span>
        </label>
        <div class="form-actions">
            <button class="button button-primary" type="submit">Salvar preferência de IA</button>
        </div>
    </form>
</section>
<?php endif; ?>

<?php elseif ($aba === 'plano'): ?>
<?php
$modulosPlano = $plano['modulos'] ?? null;
$vencido = !empty($plano['vencido']);
?>
<section class="panel plan-summary">
    <div class="panel-heading">
        <div><span class="eyebrow">Assinatura</span><h3><?= $planoAtual ? htmlspecialchars((string) $planoAtual->name) : 'Nenhum plano ativo' ?></h3></div>
        <span class="status-badge status-<?= $vencido ? 'inactive' : 'active' ?>"><?= $vencido ? 'Vencido' : 'Ativo' ?></span>
    </div>

    <div class="plan-summary-grid">
        <div class="plan-summary-main">
            <p class="plan-big"><?= htmlspecialchars($prazoPlano) ?></p>
            <?php if (!empty($plano['expira'])): ?>
                <p class="field-hint">Vencimento em <?= date('d/m/Y', strtotime((string) $plano['expira'])) ?> · <?= \App\Services\PlanService::rotuloOrigem($plano['origem'] ?? null) ?></p>
            <?php else: ?>
                <p class="field-hint">Este plano não tem data de vencimento.</p>
            <?php endif; ?>
            <?php if ($planoAtual): ?>
                <p class="plan-price-line"><?= \App\Services\PlanService::formatarPreco((int) $planoAtual->price_cents, (string) $planoAtual->billing_period) ?></p>
            <?php endif; ?>
        </div>
        <div class="plan-summary-modules">
            <span class="eyebrow">Módulos liberados</span>
            <?php if ($modulosPlano === null): ?>
                <p><strong>Todas as funcionalidades</strong> do SOMASE estão liberadas no seu plano.</p>
            <?php else: ?>
                <ul class="plan-module-checks">
                    <?php foreach (\App\Support\PlanModules::MODULOS as $chave => $info): ?>
                        <li class="<?= in_array($chave, $modulosPlano, true) ? 'is-on' : 'is-off' ?>">
                            <?= in_array($chave, $modulosPlano, true) ? '✓' : '🔒' ?> <?= htmlspecialchars($info['label']) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($vencido): ?>
        <div class="alert alert-danger">
            O prazo terminou. O sistema fica bloqueado até você inserir um código promocional válido — seus dados continuam salvos.
        </div>
    <?php endif; ?>
</section>

<?php if (!empty($funcionalidades)): ?>
<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Funcionalidades extras</span><h3>O que o seu plano libera além dos módulos</h3></div>
    </div>
    <p class="page-subtitle">
        Recursos opcionais com cota mensal. Alguns podem estar liberados por campanha, com data para terminar.
    </p>
    <ul class="feature-user-list">
        <?php foreach ($funcionalidades as $chave => $f): ?>
            <li class="<?= $f['enabled'] ? 'is-on' : 'is-off' ?>">
                <div class="feature-user-main">
                    <strong><?= htmlspecialchars(\App\Support\Features::rotulo((string) $chave)) ?></strong>
                    <small><?= htmlspecialchars((string) $f['source_label']) ?></small>
                </div>
                <div class="feature-user-side">
                    <?php if (!$f['enabled']): ?>
                        <span class="status-badge status-inactive">não incluída</span>
                    <?php elseif ($f['remaining'] === null): ?>
                        <span class="status-badge status-active">sem limite</span>
                    <?php else: ?>
                        <span class="status-badge status-<?= (int) $f['remaining'] > 0 ? 'active' : 'pending' ?>">
                            <?= (int) $f['remaining'] ?> de <?= (int) $f['quota'] ?> <?= htmlspecialchars(\App\Support\Features::unidade((string) $chave, (int) $f['quota'])) ?>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($f['until'])): ?>
                        <small class="muted-text">até <?= date('d/m/Y', strtotime((string) $f['until'])) ?></small>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <p class="field-hint">
        Quer liberar antes? Fale com o suporte. A administração pode liberar por campanha ou direto no seu usuário,
        sem trocar o seu plano.
    </p>
</section>
<?php endif; ?>

<?php if ($voucherLigado): ?>
<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Código promocional</span><h3>Inserir voucher</h3></div>
    </div>
    <p class="page-subtitle">Digite o código de 6 caracteres que você recebeu. Ele libera o plano na hora.</p>
    <form method="post" action="/plano/resgatar" class="plan-code-form">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <input type="hidden" name="redirect" value="/perfil?tab=plano">
        <label class="field">
            <span>Código</span>
            <input type="text" name="code" class="code-input" maxlength="6" minlength="6" required
                   autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="A1B2C3">
        </label>
        <button class="button button-primary" type="submit">Aplicar código</button>
    </form>
</section>
<?php endif; ?>

<?php if ($meusVouchers): ?>
<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Seus códigos</span><h3>Vouchers da sua conta</h3></div>
    </div>
    <div class="data-table-wrap">
        <table class="data-table">
            <thead><tr><th>Código</th><th>Plano</th><th>Status</th><th>Validade</th></tr></thead>
            <tbody>
            <?php foreach ($meusVouchers as $v): ?>
                <tr>
                    <td data-label="Código"><code id="meu-voucher-<?= (int) $v->id ?>"><?= htmlspecialchars((string) $v->code) ?></code>
                        <button type="button" class="link-button" data-copy-target="#meu-voucher-<?= (int) $v->id ?>">copiar</button>
                    </td>
                    <td data-label="Plano"><?= htmlspecialchars((string) $v->plan_name) ?></td>
                    <td data-label="Status"><?= ['active' => 'Disponível', 'used' => 'Usado', 'canceled' => 'Cancelado', 'expired' => 'Vencido'][$v->status] ?? $v->status ?></td>
                    <td data-label="Validade"><?= $v->expires_at ? date('d/m/Y', strtotime((string) $v->expires_at)) : 'sem validade' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow">Histórico</span><h3>Seus planos</h3></div>
    </div>
    <?php if (!$historicoPlanos): ?>
        <p class="muted-text">Nenhum registro de plano ainda.</p>
    <?php else: ?>
        <div class="data-table-wrap">
            <table class="data-table">
                <thead><tr><th>Plano</th><th>Origem</th><th>Início</th><th>Vencimento</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($historicoPlanos as $h): ?>
                    <tr>
                        <td data-label="Plano"><?= htmlspecialchars((string) $h->plan_name) ?></td>
                        <td data-label="Origem"><?= \App\Services\PlanService::rotuloOrigem($h->source) ?></td>
                        <td data-label="Início"><?= date('d/m/Y', strtotime((string) $h->started_at)) ?></td>
                        <td data-label="Vencimento"><?= $h->expires_at ? date('d/m/Y', strtotime((string) $h->expires_at)) : 'sem prazo' ?></td>
                        <td data-label="Status"><?= ['active' => 'Ativo', 'expired' => 'Vencido', 'canceled' => 'Encerrado'][$h->status] ?? $h->status ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <p class="field-hint">Precisa de mais módulos ou de mais tempo? Fale com o administrador da conta.</p>
</section>

<?php elseif ($aba === 'senha'): ?>
<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Acesso</span><h3>Alterar senha</h3></div></div>
    <form method="post" action="/perfil/senha" class="form-card compact-form" autocomplete="off">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <div class="form-grid">
            <label class="field field-wide"><span>Senha atual</span>
                <span class="field-with-toggle">
                    <input type="password" name="current_password" id="senha-atual" placeholder="Digite a senha que você usa hoje" required autocomplete="current-password">
                    <button type="button" class="field-toggle" data-toggle-password aria-controls="senha-atual" aria-pressed="false" aria-label="mostrar senha">mostrar</button>
                </span>
            </label>
            <label class="field"><span>Nova senha</span>
                <span class="field-with-toggle">
                    <input type="password" name="new_password" id="senha-nova" placeholder="Nova senha" minlength="8" required autocomplete="new-password">
                    <button type="button" class="field-toggle" data-toggle-password aria-controls="senha-nova" aria-pressed="false" aria-label="mostrar senha">mostrar</button>
                </span>
                <small class="field-hint">Mínimo de 8 caracteres, com letras e números.</small>
            </label>
            <label class="field"><span>Repita a nova senha</span>
                <span class="field-with-toggle">
                    <input type="password" name="confirm_password" id="senha-repete" placeholder="Repita a nova senha" minlength="8" required autocomplete="new-password">
                    <button type="button" class="field-toggle" data-toggle-password aria-controls="senha-repete" aria-pressed="false" aria-label="mostrar senha">mostrar</button>
                </span>
            </label>
        </div>
        <div class="form-actions">
            <a class="button button-ghost" href="/dashboard">Cancelar</a>
            <button class="button button-primary" type="submit">Salvar nova senha</button>
        </div>
    </form>
</section>

<?php elseif ($aba === 'seguranca'): ?>
<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Segurança</span><h3>Verificação em duas etapas</h3></div>
        <span class="currency-chip <?= $doisFatores ? 'is-live' : 'is-muted' ?>"><?= $doisFatores ? 'Ativa' : 'Desativada' ?></span>
    </div>
    <p class="page-subtitle">Com o 2FA ativo, além da senha você digita um código de 6 dígitos gerado no celular. É a proteção mais eficaz contra senha vazada.</p>

    <?php if ($doisFatores): ?>
        <div class="info-note">O segundo fator está ativo desde <?= !empty($usuario->two_factor_confirmed_at) ? date('d/m/Y H:i', strtotime((string) $usuario->two_factor_confirmed_at)) : '—' ?>. No próximo login o sistema pede o código do aplicativo.</div>
        <form method="post" action="/perfil/2fa/desativar" class="form-card compact-form">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <div class="form-grid">
                <label class="field field-wide"><span>Confirme sua senha para desativar</span>
                    <input type="password" name="password" required autocomplete="current-password">
                </label>
            </div>
            <div class="form-actions"><button class="button button-danger" type="submit">Desativar 2FA</button></div>
        </form>
    <?php elseif ($segredo): ?>
        <div class="twofa-setup">
            <div class="twofa-steps">
                <h4>1. Abra o aplicativo autenticador</h4>
                <p>Google Authenticator, Microsoft Authenticator, Authy, 1Password ou Bitwarden.</p>
                <h4>2. Digite a chave abaixo</h4>
                <p class="secret-box"><code data-copy-target><?= htmlspecialchars((string) $segredoTexto) ?></code>
                    <button type="button" class="link-button" data-copy-secret>Copiar</button></p>
                <p class="field-hint">Se o aplicativo aceitar link, use: <code class="twofa-uri"><?= htmlspecialchars((string) $segredoUri) ?></code></p>
                <h4>3. Confirme com o código de 6 dígitos</h4>
                <form method="post" action="/perfil/2fa/confirmar" class="inline-form">
                    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                    <input type="text" name="code" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="000000" required class="code-input" autofocus>
                    <button class="button button-primary" type="submit">Ativar 2FA</button>
                </form>
            </div>
            <div class="twofa-qr">
                <img src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=<?= rawurlencode((string) $segredoUri) ?>" alt="QR code para configurar o 2FA" width="180" height="180" loading="lazy">
                <small>Aponte a câmera do celular para o código.</small>
            </div>
        </div>
    <?php else: ?>
        <div class="info-note">Ao gerar a chave, o sistema mostra um código QR e uma chave para digitar no aplicativo. Nada é ativado antes de você confirmar o primeiro código.</div>
        <form method="post" action="/perfil/2fa/iniciar">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <button class="button button-primary" type="submit">Ativar verificação em duas etapas</button>
        </form>
    <?php endif; ?>
</section>

<?php else: ?>
<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Personalização</span><h3>O que você quer receber</h3></div>
        <form method="post" action="/notificacoes/teste">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <button class="button button-ghost button-small" type="submit">Enviar aviso de teste</button>
        </form>
    </div>
    <p class="page-subtitle">Os avisos aparecem no sino ao lado do botão Novo e também em <a href="/notificacoes">Notificações</a>. Ajuste o que faz sentido para o seu jeito de acompanhar o dinheiro.</p>

    <form method="post" action="/perfil/notificacoes" class="notif-form">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">

        <div class="notif-group">
            <h4><span class="nav-icon" data-icon="trend" aria-hidden="true"></span>Dólar e câmbio</h4>
            <label class="checkbox-line">
                <input type="checkbox" name="daily_dollar" value="1" <?= (int) $prefs->daily_dollar === 1 ? 'checked' : '' ?>>
                <span><strong>Resumo diário do dólar</strong><small>Toda manhã um aviso com a cotação do dólar e do euro em real.</small></span>
            </label>
            <label class="checkbox-line">
                <input type="checkbox" name="dollar_alert" value="1" <?= (int) $prefs->dollar_alert === 1 ? 'checked' : '' ?>>
                <span><strong>Alerta de cotação</strong><small>Avisa quando o dólar passa do teto ou cai abaixo do piso que você definir.</small></span>
            </label>
            <div class="notif-inline">
                <label class="field"><span>Teto do dólar (R$)</span>
                    <input type="text" name="dollar_high" value="<?= number_format((float) ($prefs->dollar_high ?? 6), 2, ',', '.') ?>" inputmode="decimal" placeholder="Ex.: 6,00">
                </label>
                <label class="field"><span>Piso do dólar (R$)</span>
                    <input type="text" name="dollar_low" value="<?= number_format((float) ($prefs->dollar_low ?? 4.8), 2, ',', '.') ?>" inputmode="decimal" placeholder="Ex.: 4,80">
                </label>
            </div>
        </div>

        <div class="notif-group">
            <h4><span class="nav-icon" data-icon="chart" aria-hidden="true"></span>Investimentos</h4>
            <label class="checkbox-line">
                <input type="checkbox" name="investment_alerts" value="1" <?= (int) $prefs->investment_alerts === 1 ? 'checked' : '' ?>>
                <span><strong>Alertas de alta e baixa</strong><small>Avisa quando um investimento sobe ou cai além do percentual escolhido.</small></span>
            </label>
            <div class="notif-inline">
                <label class="field"><span>Avisar alta acima de (%)</span>
                    <input type="text" name="investment_rise_pct" value="<?= number_format((float) ($prefs->investment_rise_pct ?? 10), 2, ',', '.') ?>" inputmode="decimal" placeholder="Ex.: 10,00">
                </label>
                <label class="field"><span>Avisar baixa acima de (%)</span>
                    <input type="text" name="investment_drop_pct" value="<?= number_format((float) ($prefs->investment_drop_pct ?? 10), 2, ',', '.') ?>" inputmode="decimal" placeholder="Ex.: 10,00">
                </label>
            </div>
        </div>

        <div class="notif-group">
            <h4><span class="nav-icon" data-icon="calendar" aria-hidden="true"></span>Contas a pagar e a receber</h4>
            <label class="checkbox-line">
                <input type="checkbox" name="due_alerts" value="1" <?= (int) $prefs->due_alerts === 1 ? 'checked' : '' ?>>
                <span><strong>Avisar vencimentos</strong><small>Inclui faturas de cartão em aberto.</small></span>
            </label>
            <div class="notif-inline">
                <label class="field"><span>Avisar quantos dias antes</span>
                    <input type="number" name="due_days" min="0" max="30" value="<?= (int) ($prefs->due_days ?? 2) ?>">
                    <small class="field-hint">Padrão: 2 dias. No dia e depois, o aviso volta todos os dias.</small>
                </label>
                <label class="checkbox-line compact">
                    <input type="checkbox" name="due_repeat_daily" value="1" <?= (int) $prefs->due_repeat_daily === 1 ? 'checked' : '' ?>>
                    <span><strong>Repetir todo dia após o vencimento</strong><small>Enquanto a conta não for paga ou recebida.</small></span>
                </label>
            </div>
        </div>

        <div class="notif-group">
            <h4><span class="nav-icon" data-icon="wallet" aria-hidden="true"></span>Saldo das contas</h4>
            <label class="checkbox-line">
                <input type="checkbox" name="balance_alert" value="1" <?= (int) $prefs->balance_alert === 1 ? 'checked' : '' ?>>
                <span><strong>Avisar saldo baixo</strong><small>Quando a conta ficar abaixo do valor mínimo definido abaixo.</small></span>
            </label>
            <label class="field"><span>Saldo mínimo (R$)</span>
                <input type="text" name="balance_min" value="<?= $prefs->balance_min !== null ? number_format((float) $prefs->balance_min, 2, ',', '.') : '' ?>" inputmode="decimal" placeholder="Ex.: 500,00" data-money>
                <small class="field-hint">Deixe vazio para não receber este alerta.</small>
            </label>
        </div>

        <div class="notif-group">
            <h4><span class="nav-icon" data-icon="clipboard" aria-hidden="true"></span>Outros</h4>
            <label class="checkbox-line">
                <input type="checkbox" name="email_digest" value="1" <?= (int) $prefs->email_digest === 1 ? 'checked' : '' ?>>
                <span><strong>Resumo semanal por e-mail</strong><small>Guarda a preferência; o envio entra quando o servidor de e-mail estiver configurado.</small></span>
            </label>
        </div>

        <div class="form-actions">
            <button class="button button-primary" type="submit">Salvar preferências</button>
        </div>
    </form>

    <div class="panel-heading" style="margin-top:26px"><div><span class="eyebrow">Últimos avisos</span><h3>Como está sua caixa</h3></div><a class="link-button" href="/notificacoes">Abrir caixa de entrada</a></div>
    <?php if (!$ultimas): ?>
        <p class="muted-text">Nenhuma notificação ainda. Ao salvar, o sistema já gera os avisos do dia que se encaixarem nas suas regras.</p>
    <?php else: ?>
        <ul class="notif-preview">
            <?php foreach ($ultimas as $item): ?>
                <li class="level-<?= htmlspecialchars((string) $item->level) ?>">
                    <strong><?= htmlspecialchars((string) $item->title) ?></strong>
                    <span><?= htmlspecialchars((string) $item->message) ?></span>
                    <em><?= htmlspecialchars(\App\Controllers\NotificationController::quando((string) $item->created_at)) ?></em>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php endif; ?>
