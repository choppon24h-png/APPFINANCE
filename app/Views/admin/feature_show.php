<?php
use App\Models\FeatureOverride;
use App\Support\Features;

$dataBr = static fn(?string $dt): string => $dt ? date('d/m/Y', strtotime($dt)) : '—';
$dataHoraBr = static fn(?string $dt): string => $dt ? date('d/m/Y H:i', strtotime($dt)) : '—';
$hoje = date('Y-m-d');
$daqui30 = date('Y-m-d', strtotime('+30 days'));
$reais = static fn(float $usd): string => 'US$ ' . number_format($usd, 2, ',', '.');
$alvoNome = static function (object $o): string {
    if ($o->scope === 'global') {
        return 'Todos os usuários';
    }
    if ($o->scope === 'plan') {
        return (string) ($o->plan_name ?? ('Plano #' . (int) $o->target_id));
    }
    return (string) ($o->user_name ?? ('Usuário #' . (int) $o->target_id));
};
?>
<section class="hero-row compact-hero">
    <div>
        <span class="eyebrow">Administração · Funcionalidades</span>
        <h2 class="page-heading"><?= htmlspecialchars($config['label']) ?></h2>
        <p class="page-subtitle"><?= htmlspecialchars((string) $config['desc']) ?></p>
    </div>
    <div class="hero-actions">
        <a class="button button-ghost" href="/admin/funcionalidades">Voltar</a>
        <?php if (!empty($config['admin_route'])): ?>
            <a class="button button-secondary" href="<?= htmlspecialchars((string) $config['admin_route']) ?>">Chaves e modelos</a>
        <?php endif; ?>
    </div>
</section>

<div class="admin-chips">
    <span class="chip">Período <b><?= htmlspecialchars($periodo) ?></b></span>
    <span class="chip">Usos no mês <b><?= (int) $usos ?></b></span>
    <span class="chip">Custo <b><?= $reais((float) $custo) ?></b></span>
    <span class="chip">Cota padrão <b><?= htmlspecialchars(Features::textoCota($chave)) ?></b></span>
    <span class="chip">Situação <b><?= $kill ? 'desligada' : 'ligada' ?></b></span>
</div>

<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Emergência</span><h3>Interruptor geral</h3></div></div>
    <p class="page-subtitle">
        Desligar aqui vale para todos, inclusive superadmin, e ignora plano, campanha e liberação individual.
        O leitor padrão (sem IA) continua disponível.
    </p>
    <form method="post" action="/admin/funcionalidades/<?= htmlspecialchars($chave) ?>/kill" class="inline-form"
          data-confirm="<?= $kill ? 'Religar para quem tem liberação?' : 'Desligar para TODOS agora?' ?>">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <?php if ($kill): ?>
            <button class="button button-secondary" type="submit">Religar</button>
        <?php else: ?>
            <input type="hidden" name="desligar" value="1">
            <button class="button button-danger" type="submit">Desligar para todos</button>
        <?php endif; ?>
    </form>
</section>

<section class="panel" id="campanhas">
    <div class="panel-heading"><div><span class="eyebrow">Sem trocar plano</span><h3>Campanha por período</h3></div></div>
    <p class="page-subtitle">
        Libera para todos os usuários ou só para um plano, entre duas datas. É assim que o Plano Livre
        ganha o recurso por tempo limitado sem virar um plano pago.
    </p>
    <form method="post" action="/admin/funcionalidades/<?= htmlspecialchars($chave) ?>/campanha" class="form-card">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <div class="form-grid">
            <label class="field">
                <span>Quem recebe</span>
                <select name="scope">
                    <option value="global">Todos os usuários</option>
                    <option value="plan">Um plano</option>
                </select>
            </label>
            <label class="field">
                <span>Plano (quando “um plano”)</span>
                <select name="plan_id">
                    <option value="0">—</option>
                    <?php foreach ($planosTodos as $p): ?>
                        <option value="<?= (int) $p->id ?>"><?= htmlspecialchars((string) $p->name) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span>Começa em</span>
                <input type="date" name="starts_at" value="<?= $hoje ?>" required>
            </label>
            <label class="field">
                <span>Termina em</span>
                <input type="date" name="ends_at" value="<?= $daqui30 ?>" required>
                <small class="field-hint">O fim vale até 23:59 do dia escolhido.</small>
            </label>
            <label class="field">
                <span>Cota mensal por usuário</span>
                <input type="number" min="0" step="1" name="monthly_quota" placeholder="<?= (int) Features::cotaPadrao($chave) ?>">
                <small class="field-hint">Vazio usa a cota padrão da funcionalidade.</small>
            </label>
            <label class="field">
                <span>Motivo (aparece na auditoria)</span>
                <input type="text" name="reason" maxlength="180" placeholder="Ex.: liberação de fim de ano">
            </label>
            <label class="invoice-radio field-wide">
                <input type="checkbox" name="deny" value="1">
                <span><strong>Campanha de bloqueio</strong><small>Em vez de liberar, bloqueia no período.</small></span>
            </label>
        </div>
        <div class="form-actions">
            <button class="button button-primary" type="submit">Criar campanha</button>
        </div>
    </form>

    <?php foreach (['ativa' => 'Ativas agora', 'agendada' => 'Agendadas', 'vencida' => 'Vencidas'] as $situacao => $titulo): ?>
        <?php if (!empty($campanhas[$situacao])): ?>
            <h4 class="form-section-title"><?= $titulo ?></h4>
            <div class="data-table-wrap">
                <table class="data-table admin-table">
                    <thead><tr><th>Alvo</th><th>Período</th><th>Cota</th><th>Modo</th><th>Motivo</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($campanhas[$situacao] as $c): ?>
                        <tr>
                            <td data-label="Alvo"><?= htmlspecialchars($alvoNome($c)) ?></td>
                            <td data-label="Período"><?= $dataHoraBr($c->starts_at) ?> → <?= $dataHoraBr($c->ends_at) ?></td>
                            <td data-label="Cota"><?= $c->monthly_quota === null ? 'padrão' : (int) $c->monthly_quota . '/mês' ?></td>
                            <td data-label="Modo">
                                <span class="status-badge status-<?= $c->mode === 'deny' ? 'inactive' : 'active' ?>">
                                    <?= $c->mode === 'deny' ? 'Bloqueio' : 'Liberada' ?>
                                </span>
                            </td>
                            <td data-label="Motivo"><?= htmlspecialchars((string) ($c->reason ?? '—')) ?></td>
                            <td class="row-actions">
                                <?php if ($situacao !== 'vencida'): ?>
                                    <form method="post" action="/admin/funcionalidades/<?= htmlspecialchars($chave) ?>/campanha/<?= (int) $c->id ?>/encerrar"
                                          data-confirm="Encerrar esta campanha agora?">
                                        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                        <button class="button button-ghost button-small" type="submit">Encerrar</button>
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
    <?php endforeach; ?>
</section>

<section class="panel" id="usuarios">
    <div class="panel-heading"><div><span class="eyebrow">Ajuste fino</span><h3>Uma pessoa específica</h3></div></div>
    <p class="page-subtitle">Libere para quem pediu, bloqueie quem abusou ou dê uma cota maior. O bloqueio vence plano e campanha.</p>
    <form method="post" action="/admin/funcionalidades/<?= htmlspecialchars($chave) ?>/usuario" class="form-card">
        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <div class="form-grid">
            <label class="field field-wide">
                <span>Usuário</span>
                <select name="user_id" required>
                    <option value="0">Escolha…</option>
                    <?php foreach ($usuarios as $u): ?>
                        <option value="<?= (int) $u->id ?>"><?= htmlspecialchars((string) $u->name) ?> · <?= htmlspecialchars((string) $u->email) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span>O que fazer</span>
                <select name="mode">
                    <option value="allow">Liberar</option>
                    <option value="deny">Bloquear</option>
                </select>
            </label>
            <label class="field">
                <span>Cota mensal</span>
                <input type="number" min="0" step="1" name="monthly_quota" placeholder="padrão">
            </label>
            <label class="field">
                <span>Começa em (opcional)</span>
                <input type="date" name="starts_at">
            </label>
            <label class="field">
                <span>Termina em (opcional)</span>
                <input type="date" name="ends_at">
                <small class="field-hint">Vazio = sem prazo.</small>
            </label>
            <label class="field field-wide">
                <span>Motivo</span>
                <input type="text" name="reason" maxlength="180" placeholder="Ex.: suporte liberou por 7 dias">
            </label>
        </div>
        <div class="form-actions">
            <button class="button button-primary" type="submit">Aplicar ao usuário</button>
        </div>
    </form>

    <?php $individuais = array_merge($campanhas['ativa'], $campanhas['agendada'], $campanhas['vencida']); ?>
    <?php $individuais = array_values(array_filter($individuais, static fn($o) => $o->scope === 'user')); ?>
    <?php if ($individuais): ?>
        <div class="data-table-wrap">
            <table class="data-table admin-table">
                <thead><tr><th>Usuário</th><th>Modo</th><th>Período</th><th>Cota</th><th>Motivo</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($individuais as $o): ?>
                    <?php $sit = FeatureOverride::situacao($o); ?>
                    <tr>
                        <td data-label="Usuário">
                            <strong><?= htmlspecialchars((string) ($o->user_name ?? ('#' . (int) $o->target_id))) ?></strong>
                            <small class="muted-text"><?= htmlspecialchars((string) ($o->user_email ?? '')) ?></small>
                        </td>
                        <td data-label="Modo">
                            <span class="status-badge status-<?= $o->mode === 'deny' ? 'inactive' : 'active' ?>">
                                <?= $o->mode === 'deny' ? 'Bloqueado' : 'Liberado' ?>
                            </span>
                        </td>
                        <td data-label="Período">
                            <?= $dataBr($o->starts_at) ?> → <?= $dataBr($o->ends_at) ?>
                            <small class="muted-text"><?= FeatureOverride::situacaoLabel($sit) ?></small>
                        </td>
                        <td data-label="Cota"><?= $o->monthly_quota === null ? 'padrão' : (int) $o->monthly_quota . '/mês' ?></td>
                        <td data-label="Motivo"><?= htmlspecialchars((string) ($o->reason ?? '—')) ?></td>
                        <td class="row-actions">
                            <form method="post" action="/admin/funcionalidades/<?= htmlspecialchars($chave) ?>/usuario/<?= (int) $o->id ?>/remover"
                                  data-confirm="Remover este ajuste do usuário?">
                                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                <button class="button button-ghost button-small" type="submit">Remover</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="field-hint">Nenhum ajuste individual. Todos seguem plano e campanha.</p>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow">Planos</span><h3>Quem já tem no plano</h3></div></div>
    <?php if ($planos): ?>
        <div class="data-table-wrap">
            <table class="data-table admin-table">
                <thead><tr><th>Plano</th><th>Cota</th><th>Situação</th></tr></thead>
                <tbody>
                <?php foreach ($planos as $p): ?>
                    <tr>
                        <td data-label="Plano"><a href="/admin/planos/<?= (int) $p['plan_id'] ?>"><?= htmlspecialchars($p['name']) ?></a></td>
                        <td data-label="Cota"><?= $p['quota'] === null ? 'sem limite' : (int) $p['quota'] . '/mês' ?></td>
                        <td data-label="Situação">
                            <span class="status-badge status-<?= $p['enabled'] && $p['status'] === 'active' ? 'active' : 'inactive' ?>">
                                <?= $p['enabled'] ? ($p['status'] === 'active' ? 'Liberado' : 'Plano inativo') : 'Desligado' ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="field-hint">Nenhum plano marcou esta funcionalidade. Marque em <a href="/admin/planos">Planos → Funcionalidades extras</a>.</p>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-heading"><div><span class="eyebrow"><?= htmlspecialchars($periodo) ?></span><h3>Uso do mês</h3></div></div>
    <div class="feature-facts">
        <div><dt>Leituras</dt><dd><?= (int) $usos ?></dd></div>
        <div><dt>Custo</dt><dd><?= $reais((float) $custo) ?></dd></div>
        <?php foreach (['ok' => 'Sucesso', 'error' => 'Erro', 'quota' => 'Cota esgotada', 'fallback' => 'Provedor reserva'] as $k => $rotulo): ?>
            <div><dt><?= $rotulo ?></dt><dd><?= (int) ($resumo[$k]['total'] ?? 0) ?></dd></div>
        <?php endforeach; ?>
    </div>

    <?php if ($ranking): ?>
        <h4 class="form-section-title">Quem mais usou</h4>
        <div class="data-table-wrap">
            <table class="data-table admin-table">
                <thead><tr><th>Usuário</th><th>Usos</th></tr></thead>
                <tbody>
                <?php foreach ($ranking as $r): ?>
                    <tr>
                        <td data-label="Usuário"><?= htmlspecialchars((string) $r->name) ?> <small class="muted-text"><?= htmlspecialchars((string) $r->email) ?></small></td>
                        <td data-label="Usos"><?= (int) $r->uses ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="field-hint">Nenhuma leitura registrada neste mês.</p>
    <?php endif; ?>

    <?php if ($porDia): ?>
        <h4 class="form-section-title">Por dia</h4>
        <div class="feature-bars">
            <?php $maior = max(array_values($porDia)) ?: 1; ?>
            <?php foreach ($porDia as $dia => $total): ?>
                <div class="feature-bar" title="Dia <?= (int) $dia ?>: <?= (int) $total ?>">
                    <span style="height: <?= max(4, (int) round(((int) $total / $maior) * 100)) ?>%"></span>
                    <small><?= (int) $dia ?></small>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
