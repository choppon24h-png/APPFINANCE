<?php
namespace App\Support;

use App\Core\Auth;
use App\Core\Database;
use PDO;
use Throwable;

/**
 * Caixa do texto (0016).
 *
 * Cada usuário escolhe em Meus dados → "Configurações e personalize" se os
 * textos são gravados em MAIÚSCULAS (padrão) ou em minúsculas. A regra vale
 * para tudo que é digitado pelo usuário: descrição de lançamento, observação,
 * nome de bem do patrimônio, conta, categoria, centro de custo e forma de
 * pagamento.
 *
 * O servidor é a fonte da verdade: mesmo que o navegador esteja com o JS
 * desligado, o valor é normalizado antes de gravar. O JS só ajuda a ver o
 * resultado enquanto digita.
 */
final class TextCase
{
    public const UPPER = 'upper';
    public const LOWER = 'lower';

    /** Preferência já resolvida nesta requisição, por usuário. */
    private static array $cache = [];

    /** Aceita 'upper'/'lower' (e variações) e cai no padrão MAIÚSCULAS. */
    public static function normalizarPreferencia(mixed $valor): string
    {
        $texto = mb_strtolower(trim((string) $valor), 'UTF-8');
        return in_array($texto, [self::LOWER, 'lower', 'minuscula', 'minúscula', 'minusculas', 'minúsculas'], true)
            ? self::LOWER
            : self::UPPER;
    }

    /** Preferência do usuário (sessão primeiro, banco depois, padrão no fim). */
    public static function preferencia(?int $userId = null): string
    {
        $userId = $userId ?? self::usuarioAtual();
        if ($userId === null || $userId <= 0) {
            return self::UPPER;
        }
        if (isset(self::$cache[$userId])) {
            return self::$cache[$userId];
        }
        $preferencia = self::UPPER;
        try {
            $usuario = Auth::user();
            if ($usuario && (int) ($usuario->id ?? 0) === $userId && isset($usuario->text_case)) {
                $preferencia = self::normalizarPreferencia($usuario->text_case);
            } else {
                $stmt = Database::getInstance()->prepare('SELECT text_case FROM users WHERE id = :id LIMIT 1');
                $stmt->execute(['id' => $userId]);
                $valor = $stmt->fetchColumn();
                if ($valor !== false && $valor !== null) {
                    $preferencia = self::normalizarPreferencia($valor);
                }
            }
        } catch (Throwable $e) {
            // Banco antigo (sem a coluna 0016) ou sessão sem usuário: mantém o
            // padrão do sistema, que é MAIÚSCULAS.
            $preferencia = self::UPPER;
        }
        self::$cache[$userId] = $preferencia;
        return $preferencia;
    }

    /** Aplica a caixa escolhida a um texto (não mexe em nulos/vazios). */
    public static function aplicar(?string $texto, string $preferencia = self::UPPER): ?string
    {
        if ($texto === null || $texto === '') {
            return $texto;
        }
        return self::normalizarPreferencia($preferencia) === self::LOWER
            ? mb_strtolower($texto, 'UTF-8')
            : mb_strtoupper($texto, 'UTF-8');
    }

    /** Atalho: aplica a preferência do usuário informado (ou do logado). */
    public static function doUsuario(?string $texto, ?int $userId = null): ?string
    {
        return self::aplicar($texto, self::preferencia($userId));
    }

    /** Rótulo para a tela de perfil. */
    public static function rotulo(string $preferencia): string
    {
        return self::normalizarPreferencia($preferencia) === self::LOWER ? 'minúsculas' : 'MAIÚSCULAS';
    }

    /** Limpa o cache (usado depois de salvar a preferência e nos testes). */
    public static function limparCache(): void
    {
        self::$cache = [];
    }

    private static function usuarioAtual(): ?int
    {
        try {
            $usuario = Auth::user();
            return $usuario ? (int) ($usuario->id ?? 0) : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}
