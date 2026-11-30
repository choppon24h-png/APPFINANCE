<?php
namespace App\Middlewares;

use App\Core\Auth;
use App\Core\Flash;
use App\Core\Logger;
use App\Core\Middleware;
use App\Services\PlanService;
use App\Support\PlanModules;
use Throwable;

/**
 * Trava por plano de acesso.
 *
 * Roda depois do login e antes do controller:
 *  - administração (superadmin ou quem tem access_admin_panel) passa direto;
 *  - plano vencido => manda para /plano/expirado (onde o usuário insere o
 *    voucher), liberando painel do usuário, manual, notificações e saída;
 *  - módulo fora do plano => manda para /plano/sem-acesso.
 *
 * Falha de banco nunca derruba a navegação: em erro a requisição segue,
 * porque travar o sistema por causa de uma consulta seria pior.
 */
class PlanAccessMiddleware extends Middleware
{
    public function handle(): void
    {
        if (!Auth::check()) {
            return;
        }

        $uri = (string) strtok($_SERVER['REQUEST_URI'] ?? '/', '?');

        try {
            if (PlanService::isento()) {
                return;
            }

            // Rotas de administração têm o próprio middleware (AdminMiddleware)
            if (str_starts_with($uri, '/admin')) {
                return;
            }

            $userId = (int) (Auth::user()->id ?? 0);
            if ($userId <= 0) {
                return;
            }

            $resumo = PlanService::resumo($userId);

            if ($resumo['bloqueado']) {
                if (PlanModules::rotaLiberada($uri)) {
                    return;
                }
                Logger::info('plano.bloqueado', [
                    'user_id' => $userId,
                    'uri'     => $uri,
                    'expira'  => $resumo['expira'],
                ]);
                Flash::set('error', 'Seu período de uso terminou. Insira um código promocional para liberar o sistema novamente.');
                header('Location: /plano/expirado');
                exit;
            }

            if (PlanModules::rotaLiberada($uri)) {
                return;
            }

            $modulo = PlanModules::moduloDaRota($uri);
            if ($modulo === null) {
                return;
            }

            if (!PlanService::podeModulo($userId, $modulo)) {
                Logger::info('plano.modulo_bloqueado', [
                    'user_id' => $userId,
                    'modulo'  => $modulo,
                    'uri'     => $uri,
                ]);
                header('Location: /plano/sem-acesso?modulo=' . urlencode($modulo));
                exit;
            }
        } catch (Throwable $e) {
            Logger::warning('plano.middleware_erro', [
                'uri'     => $uri,
                'erro'    => $e->getMessage(),
                'excecao' => get_class($e),
            ]);
            return;
        }
    }
}
