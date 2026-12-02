<?php
namespace App\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Logger;
use App\Models\FeatureOverride;
use App\Models\FeatureUsage;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Setting;
use App\Models\User;
use App\Services\FeatureService;
use App\Support\Features;
use Throwable;

/**
 * Funcionalidades extras no painel administrativo.
 *
 * Aqui o dono libera uma funcionalidade sem criar ou trocar plano:
 *  - interruptor geral (desliga para todos, inclusive administração);
 *  - campanha por período (todos os usuários ou um plano);
 *  - liberação/bloqueio de uma pessoa;
 *  - acompanhamento de uso e custo do mês.
 */
class AdminFeatureController extends Controller
{
    /* ================================ LISTA ================================= */

    public function index(): void
    {
        $uso = new FeatureUsage();
        $planos = new PlanFeature();
        $overrides = new FeatureOverride();
        $linhas = [];

        foreach (Features::todas() as $chave => $cfg) {
            $vigentes = $overrides->vigentes($chave);
            $campanhas = array_values(array_filter($vigentes, static fn ($o) => $o->scope !== 'user'));
            $individuais = array_values(array_filter($vigentes, static fn ($o) => $o->scope === 'user'));
            $resumo = $uso->resumoMes($chave);
            $linhas[] = [
                'chave'        => $chave,
                'config'       => $cfg,
                'planos'       => $planos->porPlano($chave),
                'campanhas'    => $campanhas,
                'individuais'  => $individuais,
                'usos'         => $uso->totalMes($chave),
                'custo'        => $uso->custoMes($chave),
                'erros'        => $resumo['error']['total'] ?? 0,
                'fallback'     => $resumo['fallback']['total'] ?? 0,
                'kill'         => $this->killDesligada($chave),
            ];
        }

        $this->view('admin/features', [
            'title'    => 'Funcionalidades',
            'linhas'   => $linhas,
            'periodo'  => FeatureUsage::periodo(),
            'csrf'     => $this->csrfToken(),
        ]);
    }

    /* ================================ DETALHE =============================== */

    public function show(string $key): void
    {
        $feature = $this->featureOu404($key);
        $overrides = new FeatureOverride();
        $uso = new FeatureUsage();

        $lista = $overrides->porFuncionalidade($key);
        $porSituacao = ['ativa' => [], 'agendada' => [], 'vencida' => []];
        foreach ($lista as $linha) {
            $porSituacao[FeatureOverride::situacao($linha)][] = $linha;
        }

        $this->view('admin/feature_show', [
            'title'     => Features::rotulo($key),
            'chave'     => $key,
            'config'    => $feature,
            'kill'      => $this->killDesligada($key),
            'campanhas' => $porSituacao,
            'planos'    => (new PlanFeature())->porPlano($key),
            'planosTodos' => (new Plan())->todos(),
            'ranking'   => $uso->ranking($key, null, 10),
            'porDia'    => $uso->porDia($key),
            'resumo'    => $uso->resumoMes($key),
            'usos'      => $uso->totalMes($key),
            'custo'     => $uso->custoMes($key),
            'periodo'   => FeatureUsage::periodo(),
            'usuarios'  => (new User())->all(),
            'csrf'      => $this->csrfToken(),
        ]);
    }

    /* ============================== AÇÕES ================================== */

    /** Liga/desliga a funcionalidade para TODOS (inclusive superadmin). */
    public function killSwitch(string $key): void
    {
        $this->featureOu404($key);
        $ligar = !empty($_POST['desligar']);
        $chaveSetting = 'feature_kill_switch.' . $key;
        (new Setting())->set($chaveSetting, $ligar ? '1' : '0');
        FeatureService::limparCache();

        AuditLogger::log('feature_kill_switch', 'feature', null, [
            'feature' => $key,
            'desligada' => $ligar ? 1 : 0,
            'por' => (int) (Auth::user()->id ?? 0),
        ]);
        Flash::success($ligar
            ? 'Funcionalidade desligada para todos, inclusive administração.'
            : 'Funcionalidade religada. As liberações de plano e campanha voltam a valer.');
        $this->redirect('/admin/funcionalidades/' . $key);
    }

    /** Cria campanha (todos os usuários ou um plano) com período e cota. */
    public function campanha(string $key): void
    {
        $this->featureOu404($key);
        try {
            $escopo = ($_POST['scope'] ?? 'global') === 'plan' ? 'plan' : 'global';
            $alvo = $escopo === 'plan' ? (int) ($_POST['plan_id'] ?? 0) : null;
            if ($escopo === 'plan' && $alvo <= 0) {
                throw new \InvalidArgumentException('Escolha o plano da campanha.');
            }
            $inicio = trim((string) ($_POST['starts_at'] ?? ''));
            $fim = trim((string) ($_POST['ends_at'] ?? ''));
            if ($inicio === '' || $fim === '') {
                throw new \InvalidArgumentException('Informe o início e o fim da campanha.');
            }
            $inicioDt = FeatureOverride::dataHora($inicio, false);
            $fimDt = FeatureOverride::dataHora($fim, true);
            if ($inicioDt === null || $fimDt === null || strtotime($fimDt) <= strtotime($inicioDt)) {
                throw new \InvalidArgumentException('O fim da campanha precisa ser depois do início.');
            }

            $id = (new FeatureOverride())->create([
                'feature_key'   => $key,
                'scope'         => $escopo,
                'target_id'     => $alvo,
                'mode'          => !empty($_POST['deny']) ? 'deny' : 'allow',
                'monthly_quota' => $this->inteiroOuNulo($_POST['monthly_quota'] ?? null),
                'starts_at'     => $inicioDt,
                'ends_at'       => $fimDt,
                'reason'        => trim((string) ($_POST['reason'] ?? '')) ?: 'Campanha pelo painel',
                'created_by'    => (int) (Auth::user()->id ?? 0),
            ]);
            FeatureService::limparCache();
            AuditLogger::log('feature_campaign_create', 'feature', $id, [
                'feature' => $key, 'scope' => $escopo, 'target' => $alvo,
                'inicio' => $inicioDt, 'fim' => $fimDt,
            ]);
            Flash::success('Campanha criada: vale de ' . date('d/m/Y', strtotime($inicioDt))
                . ' a ' . date('d/m/Y', strtotime($fimDt)) . '.');
        } catch (Throwable $e) {
            Logger::warning('feature.campanha_falhou', ['erro' => $e->getMessage()]);
            Flash::error($e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível criar a campanha.');
        }
        $this->redirect('/admin/funcionalidades/' . $key . '#campanhas');
    }

    public function encerrarCampanha(string $key, string $id): void
    {
        $this->featureOu404($key);
        (new FeatureOverride())->encerrar((int) $id);
        FeatureService::limparCache();
        AuditLogger::log('feature_campaign_close', 'feature', (int) $id, ['feature' => $key]);
        Flash::success('Campanha encerrada agora.');
        $this->redirect('/admin/funcionalidades/' . $key . '#campanhas');
    }

    /** Libera ou bloqueia uma pessoa, com período e cota próprios. */
    public function usuario(string $key): void
    {
        $this->featureOu404($key);
        try {
            $userId = (int) ($_POST['user_id'] ?? 0);
            if ($userId <= 0) {
                throw new \InvalidArgumentException('Escolha o usuário.');
            }
            if (!(new User())->findById($userId)) {
                throw new \InvalidArgumentException('Usuário não encontrado.');
            }
            $id = (new FeatureOverride())->create([
                'feature_key'   => $key,
                'scope'         => 'user',
                'target_id'     => $userId,
                'mode'          => ($_POST['mode'] ?? 'allow') === 'deny' ? 'deny' : 'allow',
                'monthly_quota' => $this->inteiroOuNulo($_POST['monthly_quota'] ?? null),
                'starts_at'     => FeatureOverride::dataHora($_POST['starts_at'] ?? null, false),
                'ends_at'       => FeatureOverride::dataHora($_POST['ends_at'] ?? null, true),
                'reason'        => trim((string) ($_POST['reason'] ?? '')) ?: 'Ajuste pelo painel',
                'created_by'    => (int) (Auth::user()->id ?? 0),
            ]);
            FeatureService::limparCache();
            AuditLogger::log('feature_user_override', 'feature', $id, [
                'feature' => $key, 'user_id' => $userId, 'modo' => $_POST['mode'] ?? 'allow',
            ]);
            Flash::success('Funcionalidade ajustada para o usuário.');
        } catch (Throwable $e) {
            Flash::error($e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível ajustar o usuário.');
        }
        $this->redirect('/admin/funcionalidades/' . $key . '#usuarios');
    }

    public function removerUsuario(string $key, string $id): void
    {
        $this->featureOu404($key);
        (new FeatureOverride())->delete((int) $id);
        FeatureService::limparCache();
        AuditLogger::log('feature_user_override_delete', 'feature', (int) $id, ['feature' => $key]);
        Flash::success('Liberação individual removida.');
        $this->redirect('/admin/funcionalidades/' . $key . '#usuarios');
    }

    /* ================================ APOIO ================================= */

    private function featureOu404(string $key): array
    {
        $feature = Features::get($key);
        if ($feature === null) {
            Flash::error('Funcionalidade desconhecida.');
            $this->redirect('/admin/funcionalidades');
        }
        return $feature;
    }

    private function killDesligada(string $key): bool
    {
        return (new Setting())->bool('feature_kill_switch.' . $key, false);
    }

    private function inteiroOuNulo(mixed $valor): ?int
    {
        $texto = trim((string) ($valor ?? ''));
        if ($texto === '') {
            return null;
        }
        $numero = (int) preg_replace('/\D+/', '', $texto);
        return $numero > 0 ? $numero : null;
    }
}
