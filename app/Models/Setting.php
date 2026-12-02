<?php
namespace App\Models;

use App\Core\Model;

/**
 * Configurações globais chave/valor (tabela app_settings).
 *
 * Usada para o que vale para o sistema inteiro e precisa mudar sem deploy:
 * kill switch da IA, orçamento mensal, textos de dica e aviso de privacidade.
 */
class Setting extends Model
{
    protected string $table = 'app_settings';

    /** Cache em memória por requisição. */
    private static ?array $cache = null;

    public function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $mapa = [];
        try {
            foreach ($this->pdo->query('SELECT setting_key, value FROM app_settings')->fetchAll() as $linha) {
                $mapa[(string) $linha->setting_key] = $linha->value;
            }
        } catch (\Throwable $e) {
            $mapa = [];
        }
        return self::$cache = $mapa;
    }

    public function get(string $chave, ?string $padrao = null): ?string
    {
        $todos = $this->all();
        $valor = $todos[$chave] ?? null;
        return ($valor === null || $valor === '') ? $padrao : (string) $valor;
    }

    public function bool(string $chave, bool $padrao = false): bool
    {
        $valor = $this->get($chave);
        if ($valor === null) {
            return $padrao;
        }
        return in_array(strtolower(trim($valor)), ['1', 'true', 'on', 'sim', 'yes'], true);
    }

    public function numero(string $chave, float $padrao = 0.0): float
    {
        $valor = $this->get($chave);
        if ($valor === null || !is_numeric(str_replace(',', '.', $valor))) {
            return $padrao;
        }
        return (float) str_replace(',', '.', $valor);
    }

    public function set(string $chave, ?string $valor): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO app_settings (setting_key, value) VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE value = VALUES(value)'
        );
        $stmt->execute(['k' => $chave, 'v' => $valor]);
        self::$cache = null;
    }

    public function setMany(array $valores): void
    {
        foreach ($valores as $chave => $valor) {
            $this->set((string) $chave, $valor === null ? null : (string) $valor);
        }
    }

    /** Limpa o cache (usado nos testes e depois de salvar pela administração). */
    public static function limparCache(): void
    {
        self::$cache = null;
    }
}
