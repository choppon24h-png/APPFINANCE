<?php
use App\Support\Features;

$reais = static fn(float $usd): string => 'US$ ' . number_format($usd, 2, ',', '.');
$dataBr = static fn(?string $dt): string => $dt ? date('d/m/Y', strtotime($dt)) : '—';
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Administração</span>
        <h2 class="page-heading">Funcionalidades</h2>
        <p class="page-subtitle">
            Recursos opcionais com cota mensal, liberados por plano, por campanha com prazo ou por usuário.
            Desligado é o padrão: sem liberação, o recurso não aparece para ninguém.
        </p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/admin/planos">Planos</a>
        <a class="button button-ghost" href="/admin/ia">Configurar IA</a>
    </div>
</section>

<div class="admin-chips">
    <span class="chip">Período <b><?= htmlspecialchars($periodo) ?></b></span>
    <span class="chip">Funcionalidades <b><?= count($linhas) ?></b></span>
    <?php foreach ($linhas as $linha): ?>
        <span class="chip"><?= htmlspecialchars(Features::curto($linha['chave'])) ?> no mês <b><?= (int) $linha['usos'] ?></b></span>
    <?php endforeach; ?>
</div>

<?php foreach ($linhas as $linha): $cfg = $linha['config']; $chave = $linha['chave']; ?>
<section class="panel feature-panel">
    <div class="panel-heading">
        <div>
            <span class="eyebrow"><?= $linha['kill'] ? 'Desligada para todos' : 'Funcionalidade' ?></span>
            <h3><?= htmlspecialchars($cfg['label']) ?></h3>
        </div>
        <div class="hero-actions">
            <a class="button button-secondary" href="/admin/funcionalidades/<?= htmlspecialchars($chave) ?>">Gerenciar</a>
            <?php if (!empty($cfg['admin_route'])): ?>
                <a class="button button-ghost" href="<?= htmlspecialchars((string) $cfg['admin_route']) ?>">Chaves e modelos</a>
            <?php endif; ?>
        </div>
    </div>

    <p class="page-subtitle"><?= htmlspecialchars((string) $cfg['desc']) ?></p>

    <dl class="feature-facts">
        <div>
            <dt>Situação geral</dt>
            <dd>
                <?php if ($linha['kill']): ?>
                    <span class="status-badge status-inactive">Desligada para todos</span>
                <?php else: ?>
                    <span class="status-badge status-active">Ligada</span>
                <?php endif; ?>
            </dd>
        </div>
        <div><dt>Cota padrão</dt><dd><?= htmlspecialchars(Features::textoCota($chave)) ?></dd></div>
        <div><dt>Planos que liberam</dt><dd><?= count($linha['planos']) ?></dd></div>
        <div><dt>Campanhas vigentes</dt><dd><?= count($linha['campanhas']) ?></dd></div>
        <div><dt>Usos no mês</dt><dd><?= (int) $linha['usos'] ?></dd></div>
        <div><dt>Custo no mês</dt><dd><?= $reais((float) $linha['custo']) ?></dd></div>
    </dl>

    <?php if ($linha['planos']): ?>
        <div class="feature-tags">
            <?php foreach ($linha['planos'] as $p): ?>
                <span class="chip<?= $p['enabled'] ? '' : ' is-off' ?>">
                    <?= htmlspecialchars($p['name']) ?>
                    · <?= $p['quota'] === null ? 'sem limite' : (int) $p['quota'] . '/mês' ?>
                    <?= $p['status'] !== 'active' ? ' (inativo)' : '' ?>
                </span>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="field-hint">Nenhum plano libera esta funcionalidade. Use uma campanha abaixo para liberar sem trocar o plano de ninguém.</p>
    <?php endif; ?>

    <?php if ($linha['campanhas']): ?>
        <div class="data-table-wrap">
            <table class="data-table admin-table">
                <thead><tr><th>Campanha</th><th>Alvo</th><th>Período</th><th>Cota</th><th>Situação</th></tr></thead>
                <tbody>
                <?php foreach ($linha['campanhas'] as $c): ?>
                    <tr>
                        <td data-label="Campanha"><?= htmlspecialchars((string) ($c->reason ?: 'Campanha')) ?></td>
                        <td data-label="Alvo"><?= $c->scope === 'global' ? 'Todos os usuários' : 'Plano #' . (int) $c->target_id ?></td>
                        <td data-label="Período"><?= $dataBr($c->starts_at) ?> a <?= $dataBr($c->ends_at) ?></td>
                        <td data-label="Cota"><?= $c->monthly_quota === null ? 'padrão' : (int) $c->monthly_quota . '/mês' ?></td>
                        <td data-label="Situação">
                            <span class="status-badge status-<?= $c->mode === 'deny' ? 'inactive' : 'active' ?>">
                                <?= $c->mode === 'deny' ? 'Bloqueio' : 'Liberada' ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($linha['individuais']): ?>
        <p class="field-hint">
            <?= count($linha['individuais']) ?> ajuste(s) individual(is) vigente(s).
            <a href="/admin/funcionalidades/<?= htmlspecialchars($chave) ?>#usuarios">Ver pessoas</a>
        </p>
    <?php endif; ?>

    <?php if ($linha['erros'] || $linha['fallback']): ?>
        <p class="field-hint">
            No mês: <?= (int) $linha['erros'] ?> falha(s) de provedor e <?= (int) $linha['fallback'] ?> leitura(s) com provedor reserva.
        </p>
    <?php endif; ?>

    <form method="post" action="/admin/funcionalidades/<?= htmlspecialchars($chave) ?>/kill" class="inline-form feature-kill"
          data-confirm="<?= $linha['kill'] ? 'Religar a funcionalidade para quem tem liberação?' : 'Desligar para TODOS, inclusive administração?' ?>">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <?php if ($linha['kill']): ?>
            <button class="button button-secondary" type="submit">Religar para todos</button>
        <?php else: ?>
            <input type="hidden" name="desligar" value="1">
            <button class="button button-danger" type="submit">Desligar para todos</button>
        <?php endif; ?>
    </form>
</section>
<?php endforeach; ?>

<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Como funciona</span><h3>Ordem das regras</h3></div></div>
    <ol class="feature-rules">
        <li><b>Interruptor geral</b> — desliga para todos, inclusive superadmin. É o botão de emergência.</li>
        <li><b>Orçamento mensal</b> — ao atingir o teto em dólar, a leitura com IA pausa sozinha e avisa a administração.</li>
        <li><b>Módulo</b> — se o plano não libera o módulo de lançamentos, a funcionalidade também não abre.</li>
        <li><b>Usuário</b> — liberação ou bloqueio individual, com prazo e cota próprios. Bloqueio vence tudo.</li>
        <li><b>Campanha</b> — vale por período para todos ou para um plano, sem mexer no plano de ninguém.</li>
        <li><b>Plano</b> — o que estiver marcado em <a href="/admin/planos">Planos</a> → Funcionalidades extras.</li>
        <li><b>Sem nada disso</b> — negado. O leitor padrão (sem IA) continua funcionando sempre.</li>
    </ol>
</section>
