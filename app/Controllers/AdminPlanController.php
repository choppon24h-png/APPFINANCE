<?php
namespace App\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Logger;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\UserPlan;
use App\Models\Voucher;
use App\Services\FeatureService;
use App\Services\PlanService;
use App\Support\Features;
use App\Support\PlanModules;
use Throwable;

/**
 * Planos de acesso no painel administrativo.
 *
 * Aqui o administrador cria o plano livre, os planos personalizados (nome,
 * preço e módulos), liga a campanha de voucher promocional, gera os códigos
 * de 6 caracteres, copia/compartilha e ajusta o plano de cada usuário.
 */
class AdminPlanController extends Controller
{
    /* ================================= LISTA ================================= */

    public function index(): void
    {
        $planos = new Plan();
        $lista = $planos->todos();
        $planFeatures = new PlanFeature();

        $cards = [];
        foreach ($lista as $plano) {
            $modulos = $planos->modulos($plano);
            $cards[] = (object) [
                'plano'    => $plano,
                'modulos'  => $modulos,
                'features' => $planFeatures->forPlan((int) $plano->id),
                'usuarios' => $planos->usuariosAtivos((int) $plano->id),
            ];
        }

        $vouchers = new Voucher();
        $config = PlanService::settings();

        $this->view('admin/plans', [
            'title'      => 'Planos',
            'cards'      => $cards,
            'planoLivre' => $planos->padrao(),
            'config'     => $config,
            'contadores' => $vouchers->contadores(),
            'resgates'   => $vouchers->resgates(8),
            'totalAtivos'=> (new UserPlan())->totalAtivos(),
            'csrf'       => $this->csrfToken(),
            'modulos'    => PlanModules::MODULOS,
            'funcionalidades' => Features::todas(),
        ]);
    }

    /* ================================ CRIAR ================================== */

    public function create(): void
    {
        $this->view('admin/plan_form', [
            'title'   => 'Novo plano',
            'plano'   => null,
            'modulos' => PlanModules::MODULOS,
            'funcionalidades' => Features::todas(),
            'features' => [],
            'usuarios'=> [],
            'vouchers'=> [],
            'config'  => PlanService::settings(),
            'csrf'    => $this->csrfToken(),
        ]);
    }

    public function store(): void
    {
        try {
            $dados = $this->dadosDoFormulario(null);
            $id = (new Plan())->criar($dados);
            (new PlanFeature())->sync($id, $this->funcionalidadesDoFormulario());
            FeatureService::limparCache();
            if ((int) $dados['is_default'] === 1) {
                (new Plan())->definirPadrao($id);
            }
            AuditLogger::log('plan_create', 'plan', $id, [
                'nome'    => $dados['name'],
                'preco'   => $dados['price_cents'],
                'modulos' => $dados['modules'] ?? 'todos',
                'funcionalidades' => array_keys($this->funcionalidadesDoFormulario()),
            ]);
            Flash::success('Plano criado.');
            $this->redirect('/admin/planos/' . $id);
        } catch (Throwable $e) {
            Logger::warning('plan.store_falhou', ['erro' => $e->getMessage()]);
            Flash::error($e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível criar o plano.');
            $this->redirect('/admin/planos/novo');
        }
    }

    /* ============================== DETALHE/EDIÇÃO =========================== */

    public function show(int $id): void
    {
        $planos = new Plan();
        $plano = $planos->buscar($id);
        if (!$plano) {
            Flash::error('Plano não encontrado.');
            $this->redirect('/admin/planos');
        }

        $this->view('admin/plan_form', [
            'title'    => 'Plano · ' . $plano->name,
            'plano'    => $plano,
            'modulos'  => PlanModules::MODULOS,
            'selecionados' => $planos->modulos($plano),
            'funcionalidades' => Features::todas(),
            'features' => (new PlanFeature())->forPlan((int) $plano->id),
            'usuarios' => $planos->usuariosDoPlano((int) $plano->id),
            'vouchers' => (new Voucher())->doPlano((int) $plano->id),
            'config'   => PlanService::settings(),
            'csrf'     => $this->csrfToken(),
        ]);
    }

    public function update(int $id): void
    {
        $planos = new Plan();
        $plano = $planos->buscar($id);
        if (!$plano) {
            Flash::error('Plano não encontrado.');
            $this->redirect('/admin/planos');
        }
        try {
            $dados = $this->dadosDoFormulario($plano);
            $planos->atualizar($id, $dados);
            $features = $this->funcionalidadesDoFormulario();
            (new PlanFeature())->sync($id, $features);
            FeatureService::limparCache();
            if ((int) $dados['is_default'] === 1) {
                $planos->definirPadrao($id);
            }
            PlanService::limparCache();
            AuditLogger::log('plan_update', 'plan', $id, [
                'nome'    => $dados['name'],
                'preco'   => $dados['price_cents'],
                'modulos' => $dados['modules'] ?? 'todos',
                'funcionalidades' => array_keys($features),
            ]);
            Flash::success('Plano atualizado.');
        } catch (Throwable $e) {
            Logger::warning('plan.update_falhou', ['id' => $id, 'erro' => $e->getMessage()]);
            Flash::error($e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível salvar o plano.');
        }
        $this->redirect('/admin/planos/' . $id);
    }

    public function toggle(int $id): void
    {
        $plano = (new Plan())->buscar($id);
        if ($plano && (int) $plano->is_free === 1) {
            Flash::error('O plano livre não pode ser desativado: ele é o padrão de todo novo cadastro.');
            $this->redirect('/admin/planos/' . $id);
        }
        $novo = (new Plan())->alternarStatus($id);
        PlanService::limparCache();
        AuditLogger::log('plan_toggle', 'plan', $id, ['status' => $novo]);
        Flash::success($novo === 'active' ? 'Plano ativado.' : 'Plano desativado.');
        $this->redirect('/admin/planos/' . $id);
    }

    public function destroy(int $id): void
    {
        $ok = (new Plan())->excluir($id);
        AuditLogger::log('plan_delete', 'plan', $id, ['ok' => $ok]);
        if ($ok) {
            PlanService::limparCache();
            Flash::success('Plano removido.');
            $this->redirect('/admin/planos');
        }
        Flash::error('Não é possível excluir: o plano é o padrão do cadastro ou já tem usuários/histórico. Desative-o.');
        $this->redirect('/admin/planos/' . $id);
    }

    /* ============================== CONFIGURAÇÃO ============================= */

    /** Liga/desliga a campanha de voucher e define a duração do resgate. */
    public function settings(): void
    {
        try {
            $freePlanId = (int) ($_POST['free_plan_id'] ?? 0);
            $dias = $this->inteiroOuNulo($_POST['voucher_days'] ?? null);
            $validade = $this->inteiroOuNulo($_POST['voucher_valid_days'] ?? null);

            PlanService::salvarSettings([
                'free_plan_id'       => $freePlanId ?: null,
                'voucher_enabled'    => empty($_POST['voucher_enabled']) ? 0 : 1,
                'voucher_days'       => $dias,
                'voucher_valid_days' => $validade,
                'lock_expired'       => empty($_POST['lock_expired']) ? 0 : 1,
            ]);
            AuditLogger::log('plan_settings_update', 'plan', null, [
                'voucher' => empty($_POST['voucher_enabled']) ? 0 : 1,
                'dias'    => $dias,
                'trava'   => empty($_POST['lock_expired']) ? 0 : 1,
            ]);
            Flash::success('Configuração de planos salva.');
        } catch (Throwable $e) {
            Logger::warning('plan.settings_falhou', ['erro' => $e->getMessage()]);
            Flash::error('Não foi possível salvar a configuração.');
        }
        $this->redirect('/admin/planos');
    }

    /* ================================ VOUCHERS =============================== */

    /**
     * Gera os códigos. Sem user_id: um código para cada usuário com o plano
     * ativo (a campanha do plano livre). Com user_id: código só daquele usuário.
     */
    public function gerarVouchers(int $id): void
    {
        $planos = new Plan();
        $plano = $planos->buscar($id);
        if (!$plano) {
            Flash::error('Plano não encontrado.');
            $this->redirect('/admin/planos');
        }

        try {
            $userId = (int) ($_POST['user_id'] ?? 0);
            $dias = $this->inteiroOuNulo($_POST['duration_days'] ?? null);
            $validade = $this->inteiroOuNulo($_POST['valid_days'] ?? null);
            $config = PlanService::settings();

            if ($dias === null && $config['voucher_days'] !== null) {
                $dias = (int) $config['voucher_days'];
            }
            if ($validade === null && $config['voucher_valid_days'] !== null) {
                $validade = (int) $config['voucher_valid_days'];
            }

            if ($userId > 0) {
                $usuarios = [$userId];
            } else {
                $usuarios = array_map(
                    static fn($u) => (int) $u->id,
                    $planos->usuariosDoPlano((int) $plano->id, 5000)
                );
            }

            if (!$usuarios) {
                Flash::error('Nenhum usuário com este plano ativo para gerar código.');
                $this->redirect('/admin/planos/' . $id);
            }

            $resultado = PlanService::gerarVouchers((int) $plano->id, $usuarios, $dias, $validade, (int) Auth::user()->id);
            AuditLogger::log('plan_vouchers_generate', 'plan', $id, [
                'criados'    => count($resultado['criados']),
                'existentes' => $resultado['existentes'],
                'dias'       => $dias,
            ]);

            $mensagem = count($resultado['criados']) . ' código(s) gerado(s).';
            if ($resultado['existentes'] > 0) {
                $mensagem .= ' ' . $resultado['existentes'] . ' usuário(s) já tinham código ativo.';
            }
            Flash::success($mensagem);
        } catch (Throwable $e) {
            Logger::error('plan.vouchers_falhou', ['id' => $id, 'erro' => $e->getMessage()]);
            Flash::error('Não foi possível gerar os códigos.');
        }
        $this->redirect('/admin/planos/' . $id . '#vouchers');
    }

    public function cancelarVoucher(int $voucherId): void
    {
        $voucher = (new Voucher())->buscar($voucherId);
        if (!$voucher) {
            Flash::error('Código não encontrado.');
            $this->redirect('/admin/planos');
        }
        (new Voucher())->cancelar($voucherId);
        AuditLogger::log('plan_voucher_cancel', 'voucher', $voucherId, ['code' => $voucher->code]);
        Flash::success('Código ' . $voucher->code . ' cancelado.');
        $this->redirect('/admin/planos/' . (int) $voucher->plan_id . '#vouchers');
    }

    public function vouchersCsv(int $id): void
    {
        $plano = (new Plan())->buscar($id);
        if (!$plano) {
            $this->redirect('/admin/planos');
        }
        $linhas = (new Voucher())->doPlano($id, 5000);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="somase-vouchers-' . $plano->slug . '-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fprintf($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Código', 'Plano', 'Usuário', 'E-mail', 'Dias', 'Status', 'Validade', 'Criado em', 'Usado em'], ';');
        foreach ($linhas as $v) {
            fputcsv($out, [
                $v->code,
                $plano->name,
                $v->user_name ?? '',
                $v->user_email ?? '',
                $v->duration_days ?? 'plano',
                $v->status,
                $v->expires_at ? date('d/m/Y', strtotime($v->expires_at)) : '',
                date('d/m/Y H:i', strtotime($v->created_at)),
                $v->used_at ? date('d/m/Y H:i', strtotime($v->used_at)) : '',
            ], ';');
        }
        fclose($out);
        AuditLogger::log('plan_vouchers_export', 'plan', $id);
        exit;
    }

    /* ============================ PRAZO EM LOTE ============================== */

    /** Reaplica o prazo do plano a todos os usuários com ele ativo. */
    public function prazoTodos(int $id): void
    {
        $plano = (new Plan())->buscar($id);
        if (!$plano) {
            Flash::error('Plano não encontrado.');
            $this->redirect('/admin/planos');
        }
        try {
            $dias = $this->inteiroOuNulo($_POST['days'] ?? null);
            if ($dias === null) {
                $dias = $plano->duration_days === null ? null : (int) $plano->duration_days;
            }
            $pdo = Database::getInstance();
            $sql = $dias === null
                ? "UPDATE user_plans SET expires_at = NULL, status = 'active', updated_at = NOW()
                   WHERE plan_id = :plan AND status = 'active'"
                : "UPDATE user_plans SET expires_at = DATE_ADD(NOW(), INTERVAL :dias DAY), status = 'active', updated_at = NOW()
                   WHERE plan_id = :plan AND status = 'active'";
            $params = $dias === null ? ['plan' => $id] : ['plan' => $id, 'dias' => $dias];
            $pdo->prepare($sql)->execute($params);

            AuditLogger::log('plan_prazo_todos', 'plan', $id, ['dias' => $dias]);
            PlanService::limparCache();
            Flash::success('Prazo atualizado para os usuários com este plano ativo'
                . ($dias === null ? ' (sem prazo).' : " ({$dias} dias corridos)."));
        } catch (Throwable $e) {
            Logger::error('plan.prazo_todos_falhou', ['id' => $id, 'erro' => $e->getMessage()]);
            Flash::error('Não foi possível atualizar o prazo.');
        }
        $this->redirect('/admin/planos/' . $id);
    }

    /* =========================== PLANO DO USUÁRIO =========================== */

    /** Atribui (ou troca) o plano de um usuário a partir da ficha dele. */
    public function atribuir(int $userId): void
    {
        try {
            $planId = (int) ($_POST['plan_id'] ?? 0);
            $plano = (new Plan())->buscar($planId);
            if (!$plano) {
                throw new \InvalidArgumentException('Escolha um plano válido.');
            }
            $dias = $this->inteiroOuNulo($_POST['days'] ?? null);
            if ($dias === null && $plano->duration_days !== null) {
                $dias = (int) $plano->duration_days;
            }

            PlanService::aplicar($userId, $planId, $dias, 'manual',
                null, 'Ajuste pelo painel administrativo', (int) Auth::user()->id);

            AuditLogger::log('plan_assign_user', 'user', $userId, [
                'plano' => $plano->name,
                'dias'  => $dias,
            ]);
            Flash::success('Plano ' . $plano->name . ' aplicado'
                . ($dias === null ? ' sem prazo.' : " por {$dias} dias."));
        } catch (Throwable $e) {
            Flash::error($e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível aplicar o plano.');
        }
        $this->redirect('/admin/usuarios/' . $userId);
    }

    /* ================================ APOIO ================================= */

    /**
     * Lê e valida o formulário do plano.
     * @return array<string,mixed>
     */
    private function dadosDoFormulario(?object $atual): array
    {
        $nome = trim((string) ($_POST['name'] ?? ''));
        if (mb_strlen($nome) < 2) {
            throw new \InvalidArgumentException('Informe o nome do plano.');
        }

        $gratuito = !empty($_POST['is_free']);
        $preco = $gratuito ? 0 : $this->centavos($_POST['price'] ?? '0');
        $periodo = (string) ($_POST['billing_period'] ?? 'monthly');
        if (!in_array($periodo, ['monthly', 'yearly', 'lifetime', 'free'], true)) {
            $periodo = 'monthly';
        }
        if ($gratuito) {
            $periodo = 'free';
        }

        $modoDuracao = ($_POST['duration_mode'] ?? 'indefinido') === 'dias' ? 'dias' : 'indefinido';
        $dias = $modoDuracao === 'dias' ? $this->inteiroOuNulo($_POST['duration_days'] ?? null) : null;
        if ($modoDuracao === 'dias' && ($dias === null || $dias < 1)) {
            throw new \InvalidArgumentException('Informe quantos dias corridos o plano vale (ou marque indefinido).');
        }

        $todos = !empty($_POST['modules_all']);
        $modulos = $todos ? null : PlanModules::normalizar((array) ($_POST['modules'] ?? []));

        $planos = new Plan();
        $slug = $atual
            ? $planos->slugUnico($nome !== '' ? $nome : (string) $atual->slug, (int) $atual->id)
            : $planos->slugUnico($nome);

        return [
            'name'           => $nome,
            'slug'           => $slug,
            'description'    => trim((string) ($_POST['description'] ?? '')) ?: null,
            'price_cents'    => $preco,
            'billing_period' => $periodo,
            'duration_days'  => $dias,
            'modules'        => $modulos,
            'is_free'        => $gratuito ? 1 : 0,
            'is_default'     => !empty($_POST['is_default']) ? 1 : 0,
            'status'         => ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
            'sort_order'     => (int) ($_POST['sort_order'] ?? 0),
        ];
    }

    /**
     * Funcionalidades marcadas no formulário do plano.
     * Cada uma traz a própria cota mensal (vazio = sem limite).
     * @return array<string,int|null>
     */
    private function funcionalidadesDoFormulario(): array
    {
        $marcadas = (array) ($_POST['features'] ?? []);
        $cotas = (array) ($_POST['feature_quota'] ?? []);
        $out = [];
        foreach (Features::chaves() as $chave) {
            if (!in_array($chave, $marcadas, true)) {
                continue;
            }
            $cota = trim((string) ($cotas[$chave] ?? ''));
            $out[$chave] = ($cota === '' || (int) $cota <= 0) ? null : (int) $cota;
        }
        return $out;
    }

    /** "1.234,56" / "99,90" / "99.90" => centavos */
    private function centavos(mixed $valor): int
    {
        $texto = preg_replace('/[^\d,.]/', '', (string) $valor) ?? '';
        if ($texto === '') {
            return 0;
        }
        if (str_contains($texto, ',')) {
            $texto = str_replace('.', '', $texto);
            $texto = str_replace(',', '.', $texto);
        }
        return max(0, (int) round(((float) $texto) * 100));
    }

    private function inteiroOuNulo(mixed $valor): ?int
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        $numero = (int) preg_replace('/\D/', '', $texto);
        return $numero > 0 ? $numero : null;
    }
}
