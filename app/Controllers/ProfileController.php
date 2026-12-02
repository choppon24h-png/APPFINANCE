<?php
namespace App\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Models\NotificationSetting;
use App\Models\UserPlan;
use App\Models\Voucher;
use App\Services\NotificationService;
use App\Services\PlanService;
use App\Support\TextCase;
use App\Support\Totp;
use Throwable;

/**
 * Painel do usuário: dados, senha, segurança (2FA) e notificações.
 *
 * Fica no menu do topo, ao lado do botão Novo, para o usuário resolver
 * tudo sem sair da tela em que está.
 */
class ProfileController extends Controller
{
    private function userId(): int
    {
        return (int) Auth::user()->id;
    }

    public function index(): void
    {
        // Recarrega do banco: o 2FA pode ter mudado desde o login.
        Auth::refreshSession();
        $usuario = Auth::user();
        $aba = (string) ($_GET['tab'] ?? 'dados');
        if (!in_array($aba, ['dados', 'senha', 'seguranca', 'notificacoes', 'plano'], true)) {
            $aba = 'dados';
        }
        $servico = new NotificationService();
        $servico->sync($this->userId());
        $prefs = $servico->settings($this->userId());
        $segredo = $_SESSION['_2fa_secret'] ?? null;

        // Plano de acesso (0017): resumo, histórico e códigos do usuário
        $plano = PlanService::resumo($this->userId());
        $historicoPlanos = (new UserPlan())->historico($this->userId(), 10);
        $meusVouchers = (new Voucher())->doUsuario($this->userId());
        // Funcionalidades extras (0019): o que o plano/campanha liberou para mim
        $funcionalidades = \App\Services\FeatureService::doUsuario($this->userId());
        $iaOptOut = (int) ($usuario->ai_opt_out ?? 0) === 1;

        $this->view('profile/index', [
            'title'        => 'Meu painel',
            'aba'          => $aba,
            'usuario'      => $usuario,
            'prefs'        => $prefs,
            'segredo'      => $segredo,
            'segredoUri'   => $segredo ? Totp::uri($segredo, (string) $usuario->email) : null,
            'segredoTexto' => $segredo ? Totp::formatar($segredo) : null,
            'csrf'         => $this->csrfToken(),
            'ultimas'      => $servico->feed($this->userId(), 8),
            'naoLidas'     => $servico->unread($this->userId()),
            'plano'        => $plano,
            'historicoPlanos' => $historicoPlanos,
            'meusVouchers' => $meusVouchers,
            'voucherLigado' => PlanService::voucherLigado(),
            'funcionalidades' => $funcionalidades,
            'iaOptOut'     => $iaOptOut,
        ]);
    }

    public function updatePassword(): void
    {
        try {
            $atual = (string) ($_POST['current_password'] ?? '');
            $nova = (string) ($_POST['new_password'] ?? '');
            $confirmacao = (string) ($_POST['confirm_password'] ?? '');
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $this->userId()]);
            $hash = (string) $stmt->fetchColumn();

            if ($hash === '' || !password_verify($atual, $hash)) {
                throw new \InvalidArgumentException('A senha atual não confere.');
            }
            if (mb_strlen($nova) < 8) {
                throw new \InvalidArgumentException('A nova senha precisa ter pelo menos 8 caracteres.');
            }
            if (!preg_match('/[A-Za-z]/', $nova) || !preg_match('/\d/', $nova)) {
                throw new \InvalidArgumentException('Use letras e números na nova senha.');
            }
            if ($nova !== $confirmacao) {
                throw new \InvalidArgumentException('A confirmação não é igual à nova senha.');
            }
            if (password_verify($nova, $hash)) {
                throw new \InvalidArgumentException('A nova senha precisa ser diferente da atual.');
            }
            $pdo->prepare('UPDATE users SET password = :senha, password_changed_at = NOW() WHERE id = :id')
                ->execute(['senha' => password_hash($nova, PASSWORD_DEFAULT), 'id' => $this->userId()]);
            AuditLogger::log('update', 'user_password', $this->userId());
            $this->flash('success', 'Senha alterada. Use a nova senha no próximo acesso.');
        } catch (Throwable $e) {
            $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível alterar a senha.');
        }
        $this->redirect('/perfil?tab=senha');
    }

    /** Gera o segredo e mostra o código para o app autenticador. */
    public function startTwoFactor(): void
    {
        try {
            if ((int) (Auth::user()->two_factor_enabled ?? 0) === 1) {
                $this->flash('info', 'O segundo fator já está ativo nesta conta.');
                $this->redirect('/perfil?tab=seguranca');
            }
            $_SESSION['_2fa_secret'] = Totp::gerarSegredo();
            $_SESSION['_2fa_secret_at'] = time();
            $this->flash('info', 'Escaneie o código ou digite a chave no aplicativo autenticador e confirme com o código de 6 dígitos.');
        } catch (Throwable $e) {
            $this->flash('error', 'Não foi possível iniciar a configuração do 2FA.');
        }
        $this->redirect('/perfil?tab=seguranca');
    }

    /** Confirma o primeiro código e liga o 2FA. */
    public function confirmTwoFactor(): void
    {
        try {
            $segredo = (string) ($_SESSION['_2fa_secret'] ?? '');
            $codigo = (string) ($_POST['code'] ?? '');
            if ($segredo === '') {
                throw new \InvalidArgumentException('Gere uma nova chave para configurar o 2FA.');
            }
            if (!Totp::validar($segredo, $codigo)) {
                throw new \InvalidArgumentException('Código inválido ou expirado. Confira o horário do celular e tente de novo.');
            }
            Database::getInstance()->prepare(
                'UPDATE users SET two_factor_enabled = 1, two_factor_secret = :segredo, two_factor_confirmed_at = NOW() WHERE id = :id'
            )->execute(['segredo' => $segredo, 'id' => $this->userId()]);
            unset($_SESSION['_2fa_secret'], $_SESSION['_2fa_secret_at']);
            Auth::refreshSession();
            AuditLogger::log('update', 'user_2fa', $this->userId(), ['enabled' => true]);
            $this->flash('success', 'Verificação em duas etapas ativada. Guarde o aplicativo autenticador: ele será pedido no próximo login.');
        } catch (Throwable $e) {
            $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível ativar o 2FA.');
        }
        $this->redirect('/perfil?tab=seguranca');
    }

    /** Desliga o 2FA exigindo a senha atual. */
    public function disableTwoFactor(): void
    {
        try {
            $senha = (string) ($_POST['password'] ?? '');
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $this->userId()]);
            if (!password_verify($senha, (string) $stmt->fetchColumn())) {
                throw new \InvalidArgumentException('Senha incorreta: o 2FA continua ativo.');
            }
            $pdo->prepare('UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL, two_factor_confirmed_at = NULL WHERE id = :id')
                ->execute(['id' => $this->userId()]);
            unset($_SESSION['_2fa_secret']);
            Auth::refreshSession();
            AuditLogger::log('update', 'user_2fa', $this->userId(), ['enabled' => false]);
            $this->flash('success', 'Verificação em duas etapas desativada.');
        } catch (Throwable $e) {
            $this->flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Não foi possível desativar o 2FA.');
        }
        $this->redirect('/perfil?tab=seguranca');
    }

    /** Salva as preferências de notificação e já gera os avisos do dia. */
    public function saveNotifications(): void
    {
        try {
            (new NotificationSetting())->salvar($this->userId(), $_POST);
            $novas = (new NotificationService())->sync($this->userId(), true);
            AuditLogger::log('update', 'notification_settings', $this->userId());
            $this->flash('success', 'Preferências salvas.' . ($novas > 0 ? " {$novas} aviso(s) novo(s) na sua caixa." : ''));
        } catch (Throwable $e) {
            $this->flash('error', 'Não foi possível salvar as preferências de notificação.');
        }
        $this->redirect('/perfil?tab=notificacoes');
    }

    /**
     * Preferências de exibição (0016): caixa do texto.
     */
    public function savePreferences(): void
    {
        try {
            $preferencia = TextCase::normalizarPreferencia($_POST['text_case'] ?? TextCase::UPPER);
            Database::getInstance()->prepare('UPDATE users SET text_case = :caixa WHERE id = :id')
                ->execute(['caixa' => $preferencia, 'id' => $this->userId()]);
            TextCase::limparCache();
            Auth::refreshSession();
            AuditLogger::log('update', 'user_preferences', $this->userId(), ['text_case' => $preferencia]);
            $this->flash('success', 'Preferência salva: os textos agora são gravados em ' . TextCase::rotulo($preferencia) . '.');
        } catch (Throwable $e) {
            $this->flash('error', 'Não foi possível salvar a preferência de caixa do texto.');
        }
        $this->redirect('/perfil?tab=dados');
    }

    /**
     * Opt-out da leitura com IA (0019): a foto deixa de sair do servidor.
     * O leitor padrão continua atendendo; só a chamada à IA é desligada.
     */
    public function saveAiOptOut(): void
    {
        try {
            $desligar = !empty($_POST['ai_opt_out']) ? 1 : 0;
            Database::getInstance()->prepare('UPDATE users SET ai_opt_out = :v WHERE id = :id')
                ->execute(['v' => $desligar, 'id' => $this->userId()]);
            Auth::refreshSession();
            AuditLogger::log('update', 'user_ai_opt_out', $this->userId(), ['ai_opt_out' => $desligar]);
            $this->flash('success', $desligar
                ? 'Leitura com IA desligada para você. O leitor padrão continua funcionando.'
                : 'Leitura com IA religada para você.');
        } catch (Throwable $e) {
            $this->flash('error', 'Não foi possível salvar a preferência de IA.');
        }
        $this->redirect('/perfil?tab=dados');
    }

    private function flash(string $type, string $message): void { \App\Core\Flash::set($type, $message); }
}
