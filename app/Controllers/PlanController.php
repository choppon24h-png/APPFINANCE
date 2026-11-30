<?php
namespace App\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Logger;
use App\Services\PlanService;
use App\Support\PlanModules;
use Throwable;

/**
 * Telas do plano do usuário: aviso de vencimento, módulo fora do plano e o
 * resgate do código promocional.
 */
class PlanController extends Controller
{
    private function userId(): int
    {
        return (int) (Auth::user()->id ?? 0);
    }

    /** Plano vencido: o sistema trava e esta é a única porta para liberar. */
    public function expirado(): void
    {
        $resumo = PlanService::resumo($this->userId(), false);
        if (!$resumo['vencido']) {
            $this->redirect('/dashboard');
        }

        $this->view('plan/expired', [
            'title'    => 'Período encerrado',
            'resumo'   => $resumo,
            'voucher'  => PlanService::voucherLigado(),
            'csrf'     => $this->csrfToken(),
            'usuario'  => Auth::user(),
        ]);
    }

    /** Módulo que o plano atual não libera. */
    public function semAcesso(): void
    {
        $modulo = (string) ($_GET['modulo'] ?? '');
        $resumo = PlanService::resumo($this->userId(), false);
        if ($resumo['isento'] || ($resumo['modulos'] === null && !$resumo['bloqueado'])) {
            $this->redirect('/dashboard');
        }

        $this->view('plan/no_access', [
            'title'   => 'Módulo não incluído',
            'resumo'  => $resumo,
            'modulo'  => $modulo,
            'rotulo'  => $modulo !== '' ? PlanModules::rotulo($modulo) : 'Este módulo',
            'modulos' => PlanModules::MODULOS,
            'voucher' => PlanService::voucherLigado(),
            'csrf'    => $this->csrfToken(),
        ]);
    }

    /** Resgate do voucher promocional (6 caracteres). */
    public function resgatar(): void
    {
        $destino = (string) ($_POST['redirect'] ?? '/perfil?tab=plano');
        if (!str_starts_with($destino, '/') || str_starts_with($destino, '//')) {
            $destino = '/perfil?tab=plano';
        }

        try {
            $codigo = (string) ($_POST['code'] ?? '');
            $resultado = PlanService::resgatar($this->userId(), $codigo, $_SERVER['REMOTE_ADDR'] ?? null);

            if (!$resultado['ok']) {
                Flash::error($resultado['mensagem']);
                $this->redirect($destino);
            }

            AuditLogger::log('plan_redeem', 'voucher', null, [
                'codigo' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? ''),
                'plano'  => $resultado['plano'] ?? null,
                'dias'   => $resultado['dias'] ?? null,
            ]);
            Flash::success($resultado['mensagem']);
            $this->redirect('/perfil?tab=plano');
        } catch (Throwable $e) {
            Logger::error('plan.resgate_falhou', ['erro' => $e->getMessage()]);
            Flash::error('Não foi possível aplicar o código agora. Tente novamente.');
            $this->redirect($destino);
        }
    }
}
