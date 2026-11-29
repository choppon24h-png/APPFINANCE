<?php
namespace App\Models;

use App\Core\Model;
use PDO;

/**
 * Preferências de notificação de cada usuário.
 *
 * A linha é criada sob demanda com os padrões da casa: dólar do dia ligado,
 * alerta de cotação entre R$ 4,80 e R$ 6,00, aviso de investimento com
 * variação de 10% e vencimentos avisados 2 dias antes (repetindo todo dia).
 */
class NotificationSetting extends Model
{
    protected string $table = 'user_notification_settings';

    public const DEFAULTS = [
        'daily_dollar'        => 1,
        'dollar_alert'        => 1,
        'dollar_high'         => 6.0000,
        'dollar_low'          => 4.8000,
        'investment_alerts'   => 1,
        'investment_rise_pct' => 10.00,
        'investment_drop_pct' => 10.00,
        'due_alerts'          => 1,
        'due_days'            => 2,
        'due_repeat_daily'    => 1,
        'balance_alert'       => 1,
        'balance_min'         => null,
        'email_digest'        => 0,
    ];

    /** Lê as preferências, criando a linha padrão na primeira visita. */
    public function forUser(int $userId): object
    {
        $stmt = $this->pdo->prepare('SELECT * FROM user_notification_settings WHERE user_id = :user_id LIMIT 1');
        $stmt->execute(['user_id' => $userId]);
        $linha = $stmt->fetch();
        if ($linha) {
            return $linha;
        }
        $this->garantir($userId);
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetch() ?: (object) array_merge(['user_id' => $userId], self::DEFAULTS);
    }

    /** Garante a existência da linha sem sobrescrever o que o usuário escolheu. */
    public function garantir(int $userId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO user_notification_settings (user_id) VALUES (:user_id)
             ON DUPLICATE KEY UPDATE user_id = user_id'
        );
        $stmt->execute(['user_id' => $userId]);
    }

    /**
     * Normaliza o que veio do formulário e grava.
     * @param array<string,mixed> $input
     */
    public function salvar(int $userId, array $input): object
    {
        $this->garantir($userId);
        $dados = [
            'daily_dollar'        => !empty($input['daily_dollar']) ? 1 : 0,
            'dollar_alert'        => !empty($input['dollar_alert']) ? 1 : 0,
            'dollar_high'         => $this->decimal($input['dollar_high'] ?? null, 0.01, 99),
            'dollar_low'          => $this->decimal($input['dollar_low'] ?? null, 0.01, 99),
            'investment_alerts'   => !empty($input['investment_alerts']) ? 1 : 0,
            'investment_rise_pct' => $this->decimal($input['investment_rise_pct'] ?? null, 0.1, 1000) ?? 10.00,
            'investment_drop_pct' => $this->decimal($input['investment_drop_pct'] ?? null, 0.1, 1000) ?? 10.00,
            'due_alerts'          => !empty($input['due_alerts']) ? 1 : 0,
            'due_days'            => max(0, min(30, (int) ($input['due_days'] ?? 2))),
            'due_repeat_daily'    => !empty($input['due_repeat_daily']) ? 1 : 0,
            'balance_alert'       => !empty($input['balance_alert']) ? 1 : 0,
            'balance_min'         => $this->decimal($input['balance_min'] ?? null, 0, 999999999),
            'email_digest'        => !empty($input['email_digest']) ? 1 : 0,
        ];
        $sql = 'UPDATE user_notification_settings SET '
            . implode(', ', array_map(static fn(string $campo): string => "$campo = :$campo", array_keys($dados)))
            . ' WHERE user_id = :user_id';
        $dados['user_id'] = $userId;
        $this->pdo->prepare($sql)->execute($dados);
        return $this->forUser($userId);
    }

    /** Converte "6,05" ou "6.05" em decimal, respeitando faixa. */
    private function decimal(mixed $valor, float $minimo, float $maximo): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (is_string($valor)) {
            $valor = trim($valor);
            if (str_contains($valor, ',')) {
                // Formato brasileiro: 1.234,56
                $valor = str_replace(['.', ' '], '', $valor);
                $valor = str_replace(',', '.', $valor);
            } else {
                $valor = str_replace(' ', '', $valor);
            }
        }
        $numero = (float) $valor;
        if ($numero < $minimo || $numero > $maximo) {
            return null;
        }
        return round($numero, 4);
    }
}
