<?php
use App\Models\AiProviderConfig;
use App\Services\Ai\AiSettings;
use App\Support\Features;

$reais = static fn(float $usd): string => 'US$ ' . number_format($usd, 2, ',', '.');
$dataHoraBr = static fn(?string $dt): string => $dt ? date('d/m/Y H:i', strtotime($dt)) : '—';
$origemRotulo = [
    'env'   => 'Chave no servidor (.env)',
    'admin' => 'Chave salva aqui',
    'none'  => 'Sem chave',
];
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Administração · Inteligência artificial</span>
        <h2 class="page-heading">Leitura com IA</h2>
        <p class="page-subtitle">
            A foto do cupom é enviada para a Claude ou para o Gemini, que devolvem os campos em JSON.
            A chave fica criptografada no banco e nunca aparece inteira na tela, no log ou na auditoria.
        </p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/admin/funcionalidades/ai_ocr">Quem pode usar</a>
        <a class="button button-ghost" href="/admin/funcionalidades">Funcionalidades</a>
    </div>
</section>

<div class="admin-chips">
    <span class="chip">Período <b><?= htmlspecialchars($periodo) ?></b></span>
    <span class="chip">Leituras no mês <b><?= (int) $usos ?></b></span>
    <span class="chip">Custo no mês <b><?= $reais((float) $gasto) ?></b></span>
    <span class="chip">Orçamento <b><?= $orcamento > 0 ? $reais((float) $orcamento) : 'sem teto' ?></b></span>
    <span class="chip">Situação <b><?= $kill ? 'desligada' : 'ligada' ?></b></span>
</div>

<?php if ($kill): ?>
    <div class="alert alert-warning">
        A leitura com IA está <b>desligada para todos</b>. O leitor padrão continua funcionando.
        <a href="/admin/funcionalidades/ai_ocr">Religar</a>
    </div>
<?php endif; ?>

<?php if ((float) $orcamento > 0 && (float) $gasto >= (float) $orcamento): ?>
    <div class="alert alert-warning">
        O orçamento do mês foi atingido (<?= $reais((float) $gasto) ?> de <?= $reais((float) $orcamento) ?>).
        A leitura com IA está pausada até o próximo mês ou até o teto ser aumentado.
    </div>
<?php endif; ?>

<?php if (!$config->algumConfigurado()): ?>
    <div class="alert alert-info">
        Nenhum provedor tem chave. Enquanto isso, o leitor padrão (sem IA) atende todo mundo.
        Preencha a chave de um dos provedores abaixo ou defina <code>CLAUDE_API_KEY</code> /
        <code>GEMINI_API_KEY</code> no <code>.env</code> do servidor.
    </div>
<?php endif; ?>

<section class="ai-grid">
    <?php foreach ($cartoes as $chave => $card): ?>
        <?php
        $linha = $card['linha'];
        $meta = $card['meta'];
        $testeOk = $linha->last_test_ok;
        ?>
        <article class="panel ai-card">
            <div class="panel-heading">
                <div>
                    <span class="eyebrow"><?= htmlspecialchars((string) $meta['label']) ?></span>
                    <h3>
                        <?= (int) $linha->enabled === 1 ? 'Ligado' : 'Desligado' ?>
                        <?php if ((int) $linha->enabled === 1 && $card['temChave']): ?>
                            <span class="status-badge status-active">pronto</span>
                        <?php elseif ((int) $linha->enabled === 1): ?>
                            <span class="status-badge status-pending">falta a chave</span>
                        <?php endif; ?>
                    </h3>
                </div>
                <span class="chip">Prioridade <b><?= (int) $linha->priority ?></b></span>
            </div>

            <dl class="feature-facts">
                <div><dt>Chave</dt><dd><?= htmlspecialchars($origemRotulo[$card['origem']] ?? '—') ?></dd></div>
                <div><dt>Final da chave</dt><dd><code><?= htmlspecialchars($card['mascara'] !== '' ? $card['mascara'] : '—') ?></code></dd></div>
                <div><dt>Modelo em uso</dt><dd><code><?= htmlspecialchars($card['modelo']) ?></code></dd></div>
                <div>
                    <dt>Último teste</dt>
                    <dd>
                        <?php if ($linha->last_test_at === null): ?>
                            <span class="muted-text">nunca testado</span>
                        <?php else: ?>
                            <span class="status-badge status-<?= $testeOk ? 'active' : 'inactive' ?>">
                                <?= $testeOk ? 'ok' : 'falhou' ?>
                            </span>
                            <small class="muted-text"><?= $dataHoraBr($linha->last_test_at) ?></small>
                        <?php endif; ?>
                    </dd>
                </div>
            </dl>

            <?php if (!empty($linha->last_test_message)): ?>
                <p class="field-hint"><?= htmlspecialchars((string) $linha->last_test_message) ?></p>
            <?php endif; ?>

            <?php if (!empty($meta['aviso'])): ?>
                <p class="ai-warning"><?= htmlspecialchars((string) $meta['aviso']) ?></p>
            <?php endif; ?>

            <form method="post" action="/admin/ia" class="form-card compact-form">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <input type="hidden" name="provider" value="<?= htmlspecialchars($chave) ?>">

                <label class="invoice-radio field-wide">
                    <input type="checkbox" name="enabled" value="1" <?= (int) $linha->enabled === 1 ? 'checked' : '' ?>>
                    <span><strong>Usar este provedor</strong><small>Desligado, ele não é chamado nem como reserva.</small></span>
                </label>

                <div class="form-grid">
                    <label class="field field-wide">
                        <span>Chave da API</span>
                        <input type="password" name="api_key" autocomplete="new-password"
                               placeholder="<?= $card['origem'] === 'env' ? 'definida no .env (tem prioridade)' : 'cole a chave aqui' ?>">
                        <small class="field-hint">
                            <?php if ($card['origem'] === 'env'): ?>
                                A chave do <code>.env</code> tem prioridade. Trocar aqui só vale depois de remover a do servidor.
                            <?php else: ?>
                                Gravada criptografada (AES-256-GCM). Depois de salvar, só o final aparece.
                                Obtenha em <a href="<?= htmlspecialchars((string) $meta['doc']) ?>" target="_blank" rel="noopener"><?= htmlspecialchars((string) $meta['doc']) ?></a>.
                            <?php endif; ?>
                        </small>
                    </label>

                    <label class="field">
                        <span>Modelo</span>
                        <select name="model">
                            <?php
                            $modelos = (array) $meta['modelos'];
                            if (!in_array($card['modelo'], $modelos, true)) {
                                $modelos[] = $card['modelo'];
                            }
                            foreach ($modelos as $m):
                                ?>
                                <option value="<?= htmlspecialchars($m) ?>" <?= $m === $card['modelo'] ? 'selected' : '' ?>><?= htmlspecialchars($m) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="field">
                        <span>Prioridade</span>
                        <input type="number" name="priority" min="1" max="9" value="<?= (int) $linha->priority ?>">
                        <small class="field-hint">1 é tentado primeiro; o outro entra como reserva.</small>
                    </label>

                    <label class="field">
                        <span>Preço de entrada (US$ / milhão de tokens)</span>
                        <input type="text" name="price_input_per_mtok" inputmode="decimal"
                               value="<?= htmlspecialchars(number_format((float) $linha->price_input_per_mtok, 2, ',', '.')) ?>">
                    </label>

                    <label class="field">
                        <span>Preço de saída (US$ / milhão de tokens)</span>
                        <input type="text" name="price_output_per_mtok" inputmode="decimal"
                               value="<?= htmlspecialchars(number_format((float) $linha->price_output_per_mtok, 2, ',', '.')) ?>">
                        <small class="field-hint">Usado só para estimar o custo no painel.</small>
                    </label>
                </div>

                <div class="form-actions">
                    <?php if ($card['origem'] === 'admin'): ?>
                        <label class="invoice-radio">
                            <input type="checkbox" name="limpar_chave" value="1">
                            <span><strong>Apagar a chave salva</strong><small>Volta a ficar sem chave.</small></span>
                        </label>
                    <?php endif; ?>
                    <button class="button button-primary" type="submit">Salvar</button>
                </div>
            </form>

            <form method="post" action="/admin/ia/<?= htmlspecialchars($chave) ?>/testar" class="inline-form"
                  data-confirm="Enviar uma imagem mínima para testar a conexão?">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                <button class="button button-secondary" type="submit">Testar conexão</button>
            </form>
        </article>
    <?php endforeach; ?>
</section>

<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Controle de gasto</span><h3>Orçamento e textos do leitor</h3></div></div>
    <form method="post" action="/admin/ia/config" class="form-card">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <div class="form-grid">
            <label class="field">
                <span>Orçamento mensal (US$)</span>
                <input type="text" name="ai_monthly_budget_usd" inputmode="decimal"
                       value="<?= htmlspecialchars(number_format((float) $orcamento, 2, ',', '.')) ?>">
                <small class="field-hint">0 = sem teto. Ao atingir, a IA pausa sozinha e a administração é avisada.</small>
            </label>

            <label class="invoice-radio">
                <input type="checkbox" name="ai_reader_hint_enabled" value="1" <?= $config->dicaAtiva() ? 'checked' : '' ?>>
                <span><strong>Mostrar dica no leitor</strong><small>Convida quem não tem a funcionalidade a conhecer.</small></span>
            </label>

            <label class="field field-wide">
                <span>Texto da dica</span>
                <input type="text" name="ai_reader_hint_text" maxlength="200" data-no-case
                       value="<?= htmlspecialchars($config->dicaTexto()) ?>">
            </label>

            <label class="field field-wide">
                <span>Aviso de privacidade (aparece ao usar a IA)</span>
                <textarea name="ai_privacy_notice" rows="3" maxlength="400" data-no-case><?= htmlspecialchars($config->avisoPrivacidade()) ?></textarea>
            </label>
        </div>
        <div class="form-actions">
            <button class="button button-primary" type="submit">Salvar configuração</button>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-heading">
        <div><span class="eyebrow"><?= htmlspecialchars($periodo) ?></span><h3>Uso e custo</h3></div>
        <span class="chip"><?= htmlspecialchars(Features::textoCota('ai_ocr')) ?></span>
    </div>
    <div class="feature-facts">
        <div><dt>Leituras</dt><dd><?= (int) $usos ?></dd></div>
        <div><dt>Custo</dt><dd><?= $reais((float) $gasto) ?></dd></div>
        <?php foreach (['ok' => 'Sucesso', 'error' => 'Erro', 'quota' => 'Cota esgotada', 'fallback' => 'Reserva'] as $k => $rotulo): ?>
            <div><dt><?= $rotulo ?></dt><dd><?= (int) ($resumo[$k]['total'] ?? 0) ?></dd></div>
        <?php endforeach; ?>
    </div>

    <?php if ($ultimos): ?>
        <div class="data-table-wrap">
            <table class="data-table admin-table">
                <thead><tr><th>Quando</th><th>Usuário</th><th>Provedor</th><th>Tokens</th><th>Custo</th><th>Resultado</th></tr></thead>
                <tbody>
                <?php foreach ($ultimos as $l): ?>
                    <tr>
                        <td data-label="Quando"><?= $dataHoraBr($l->created_at) ?></td>
                        <td data-label="Usuário"><?= htmlspecialchars((string) ($l->user_name ?? '—')) ?></td>
                        <td data-label="Provedor"><code><?= htmlspecialchars((string) ($l->provider ?? '—')) ?></code></td>
                        <td data-label="Tokens"><?= (int) $l->input_tokens ?> / <?= (int) $l->output_tokens ?></td>
                        <td data-label="Custo"><?= $reais(\App\Models\FeatureUsage::deMicros((int) $l->cost_micros)) ?></td>
                        <td data-label="Resultado">
                            <span class="status-badge status-<?= $l->outcome === 'ok' ? 'active' : ($l->outcome === 'fallback' ? 'pending' : 'inactive') ?>">
                                <?= htmlspecialchars((string) $l->outcome) ?>
                            </span>
                            <?php if (!empty($l->detail)): ?>
                                <small class="muted-text"><?= htmlspecialchars(mb_substr((string) $l->detail, 0, 90)) ?></small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="field-hint">Nenhuma leitura com IA registrada neste mês.</p>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Referência</span><h3>Como o leitor decide</h3></div></div>
    <ol class="feature-rules">
        <li>Tenta o provedor ligado de <b>menor prioridade</b> com chave.</li>
        <li>Se der erro ou tempo esgotado, tenta o outro e registra <code>fallback</code>.</li>
        <li>Se os dois falharem, devolve a cota e entrega o resultado do <b>leitor padrão</b>, sem IA.</li>
        <li>O código de barras/QR continua tendo prioridade sobre a IA em valor e vencimento.</li>
        <li>Cada leitura consome 1 da cota mensal do usuário, exceto para administração.</li>
    </ol>
</section>
