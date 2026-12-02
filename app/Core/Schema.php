<?php
namespace App\Core;

use PDO;

/**
 * Verifica quais migrations o banco ja recebeu.
 *
 * A checagem usa "sentinels": a tabela ou coluna que cada migration cria.
 * Assim o sistema consegue dizer exatamente o que falta (por exemplo,
 * "0007: tabela payment_methods") em vez de um erro generico de SQL, e o
 * /_atualizar.php sabe quais arquivos precisa aplicar.
 *
 * A migration 0004 continua sendo a unica que bloqueia o acesso inteiro
 * (accessReady); as demais sao checadas para aviso e para o atualizador.
 */
class Schema
{
    /** Cache das migrations pendentes (calculado uma vez por requisicao). */
    private static ?array $pendentes = null;

    /** Cache do mapa de tabelas/colunas lido do information_schema. */
    private static ?array $estado = null;

    /** Motivo da ultima falha ao consultar o schema (para diagnostico). */
    private static ?string $ultimoErro = null;

    /** Aviso ja registrado no log nesta requisicao (evita repetir). */
    private static bool $logado = false;

    /**
     * Cada migration com as estruturas que ela cria.
     * `columns` usa tabela => lista de colunas; `tables` e a lista de tabelas;
     * `seeds` confere se um registro obrigatorio existe.
     */
    private const MIGRATIONS = [
        [
            'file'  => '0004_user_registration.sql',
            'label' => '0004 (acesso, login social e painel)',
            'tables' => ['user_identities', 'auth_attempts'],
            'columns' => [
                'users' => ['birth_date', 'auth_provider', 'avatar_url', 'email_verified_at', 'terms_accepted_at', 'registration_ip'],
            ],
            'seeds' => [
                ['table' => 'permissions', 'column' => 'slug', 'value' => 'access_admin_panel'],
            ],
        ],
        [
            'file'  => '0005_banks.sql',
            'label' => '0005 (catalogo de bancos)',
            'tables' => ['banks'],
            'min_rows' => ['banks' => 100],
        ],
        [
            'file'  => '0006_documents_properties.sql',
            'label' => '0006 (documentos, imoveis e importacao)',
            'columns' => [
                'cost_centers' => ['kind', 'address', 'identifiers'],
                'transactions' => ['document_code', 'import_ref', 'attachment_path'],
            ],
        ],
        [
            'file'  => '0007_cep_payments_investments.sql',
            'label' => '0007 (CEP, formas de pagamento e investimentos)',
            'tables' => ['payment_methods', 'investment_types'],
            'columns' => [
                'cost_centers' => ['zip_code', 'street', 'address_number', 'complement', 'neighborhood', 'city', 'state'],
                'investments'  => ['investment_type_id', 'benchmark_rate', 'rate_period'],
                'accounts'     => ['investment_type_id', 'investment_rate', 'investment_rate_period'],
            ],
        ],
        [
            'file'  => '0008_account_groups.sql',
            'label' => '0008 (modalidades da mesma conta)',
            'columns' => [
                'accounts' => ['parent_id'],
            ],
        ],
        [
            'file'  => '0009_credit_cards.sql',
            'label' => '0009 (cartão de crédito e memória da importação)',
            'tables' => ['import_rules'],
            'columns' => [
                'accounts' => ['credit_limit', 'credit_available', 'card_last4', 'card_brand', 'invoice_due_day'],
            ],
        ],
        [
            'file'  => '0010_card_invoice_payments.sql',
            'label' => '0010 (pagamento de fatura do cartão)',
            'tables' => ['card_invoice_payments', 'card_invoice_payment_items', 'card_invoice_payment_sources'],
        ],
        [
            'file'  => '0011_onboarding_manual.sql',
            'label' => '0011 (primeiros passos e manual do sistema)',
            'columns' => [
                'users' => ['onboarding_dismissed_at'],
            ],
        ],
        [
            'file'  => '0012_investment_currency_brokers.sql',
            'label' => '0012 (moeda, corretora, investimento no exterior e cotação)',
            'tables' => ['exchange_rates', 'investment_catalog'],
            'columns' => [
                'accounts' => ['currency', 'broker', 'is_foreign', 'live_quote', 'asset_symbol', 'quote_rate', 'quote_updated_at', 'balance_original'],
                'investments' => ['currency', 'original_amount', 'quote_rate', 'asset_symbol', 'quantity', 'quote_updated_at'],
            ],
        ],
        [
            'file'  => '0013_notifications_profile_2fa.sql',
            'label' => '0013 (notificações, painel do usuário e 2FA)',
            'tables' => ['user_notification_settings', 'notifications'],
            'columns' => [
                'users' => ['two_factor_enabled', 'two_factor_secret', 'two_factor_confirmed_at', 'password_changed_at'],
            ],
        ],
        [
            'file'  => '0014_exchange_rate_trend.sql',
            'label' => '0014 (variação das cotações na barra do topo)',
            'columns' => [
                'exchange_rates' => ['day_open_rate', 'day_open_date', 'previous_rate', 'change_pct'],
            ],
        ],
        [
            'file'  => '0015_patrimony_assets.sql',
            'label' => '0015 (patrimônio: bens, custos vinculados e rendimento esperado)',
            'tables' => ['patrimony_assets'],
            'columns' => [
                'transactions' => ['patrimony_id', 'patrimony_role'],
            ],
        ],
        [
            'file'  => '0016_user_text_case.sql',
            'label' => '0016 (caixa do texto: MAIÚSCULAS ou minúsculas por usuário)',
            'columns' => [
                'users' => ['text_case'],
            ],
        ],
        [
            'file'  => '0017_plans_vouchers.sql',
            'label' => '0017 (planos, voucher promocional e controle de acesso)',
            'tables' => ['plans', 'user_plans', 'vouchers', 'voucher_redemptions', 'plan_settings'],
            'min_rows' => ['plans' => 1],
        ],
        [
            'file'  => '0018_events.sql',
            'label' => '0018 (eventos: viagens, festas, obras e projetos)',
            'tables' => ['events'],
            'columns' => [
                'transactions' => ['event_id'],
            ],
        ],
        [
            'file'  => '0019_features_ai.sql',
            'label' => '0019 (funcionalidades extras, campanhas e leitura de documentos com IA)',
            'tables' => ['app_settings', 'ai_providers', 'plan_features', 'feature_overrides',
                         'feature_usage', 'feature_usage_log'],
            'columns' => [
                'users' => ['ai_opt_out'],
            ],
            'min_rows' => ['ai_providers' => 2],
        ],
        [
            'file'  => '0020_investment_valuations.sql',
            'label' => '0020 (atualização manual do valor dos investimentos e relatório da carteira)',
            'tables' => ['investment_valuations'],
        ],
    ];

    /** Nome do arquivo da migration que criou a tabela (para a tela de erro). */
    private const TABLE_MIGRATION = [
        'payment_methods'    => '0007_cep_payments_investments.sql',
        'investment_types'   => '0007_cep_payments_investments.sql',
        'user_identities'    => '0004_user_registration.sql',
        'auth_attempts'      => '0004_user_registration.sql',
        'banks'              => '0005_banks.sql',
        'import_rules'       => '0009_credit_cards.sql',
        'card_invoice_payments'        => '0010_card_invoice_payments.sql',
        'card_invoice_payment_items'   => '0010_card_invoice_payments.sql',
        'card_invoice_payment_sources' => '0010_card_invoice_payments.sql',
        'user_notification_settings'   => '0013_notifications_profile_2fa.sql',
        'notifications'                => '0013_notifications_profile_2fa.sql',
        'patrimony_assets'             => '0015_patrimony_assets.sql',
        'plans'                        => '0017_plans_vouchers.sql',
        'user_plans'                   => '0017_plans_vouchers.sql',
        'vouchers'                     => '0017_plans_vouchers.sql',
        'voucher_redemptions'          => '0017_plans_vouchers.sql',
        'plan_settings'                => '0017_plans_vouchers.sql',
        'events'                       => '0018_events.sql',
        'app_settings'                 => '0019_features_ai.sql',
        'ai_providers'                 => '0019_features_ai.sql',
        'plan_features'                => '0019_features_ai.sql',
        'feature_overrides'            => '0019_features_ai.sql',
        'feature_usage'                => '0019_features_ai.sql',
        'feature_usage_log'            => '0019_features_ai.sql',
        'investment_valuations'        => '0020_investment_valuations.sql',
    ];

    /** Lista de migrations conhecidas (arquivo + rotulo). */
    public static function migrations(): array
    {
        return array_map(
            static fn (array $m): array => ['file' => $m['file'], 'label' => $m['label']],
            self::MIGRATIONS
        );
    }

    /**
     * Le tabelas e colunas do banco conectado.
     * @return array{tables:array<int,string>,columns:array<string,array<int,string>>}|null
     */
    private static function estado(): ?array
    {
        if (self::$estado !== null) {
            return self::$estado;
        }

        try {
            $pdo = Database::getInstance();
            $banco = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
            if ($banco === '') {
                $banco = (string) ($_ENV['DB_DATABASE'] ?? '');
            }

            $stmt = $pdo->prepare('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = :banco');
            $stmt->execute(['banco' => $banco]);
            $tabelas = [];
            $colunas = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
                $tabela = strtolower((string) $linha['TABLE_NAME']);
                $tabelas[$tabela] = true;
                $colunas[$tabela][] = strtolower((string) $linha['COLUMN_NAME']);
            }

            self::$estado = [
                'tables'  => array_keys($tabelas),
                'columns' => $colunas,
                'pdo'     => $pdo,
            ];
        } catch (\Throwable $e) {
            self::$ultimoErro = get_class($e) . ': ' . $e->getMessage();
            Logger::warning('Nao foi possivel verificar o schema', [
                'excecao' => get_class($e),
                'codigo'  => (string) $e->getCode(),
                'erro'    => $e->getMessage(),
                'arquivo' => $e->getFile() . ':' . $e->getLine(),
            ]);
            return null;
        }

        return self::$estado;
    }

    /** @return array<int,string> pendencias da migration (vazio = aplicada) */
    private static function missingFor(array $migration): array
    {
        $estado = self::estado();
        if ($estado === null) {
            return [];
        }

        $faltando = [];
        foreach ($migration['tables'] ?? [] as $tabela) {
            if (!in_array($tabela, $estado['tables'], true)) {
                $faltando[] = 'tabela ' . $tabela;
            }
        }

        foreach ($migration['columns'] ?? [] as $tabela => $colunas) {
            if (!in_array($tabela, $estado['tables'], true)) {
                $faltando[] = 'tabela ' . $tabela;
                continue;
            }
            $existentes = $estado['columns'][$tabela] ?? [];
            foreach ($colunas as $coluna) {
                if (!in_array(strtolower($coluna), $existentes, true)) {
                    $faltando[] = $tabela . '.' . $coluna;
                }
            }
        }

        foreach ($migration['min_rows'] ?? [] as $tabela => $minimo) {
            if (!in_array($tabela, $estado['tables'], true)) {
                continue; // ja reportada acima
            }
            try {
                $total = (int) $estado['pdo']->query('SELECT COUNT(*) FROM `' . $tabela . '`')->fetchColumn();
                if ($total < $minimo) {
                    $faltando[] = $tabela . ' incompleta (' . $total . ')';
                }
            } catch (\Throwable $e) {
                $faltando[] = $tabela . ' ilegivel';
            }
        }

        foreach ($migration['seeds'] ?? [] as $seed) {
            if (!in_array($seed['table'], $estado['tables'], true)) {
                continue;
            }
            try {
                $stmt = $estado['pdo']->prepare('SELECT COUNT(*) FROM `' . $seed['table'] . '` WHERE `' . $seed['column'] . '` = :valor');
                $stmt->execute(['valor' => $seed['value']]);
                if ((int) $stmt->fetchColumn() === 0) {
                    $faltando[] = 'registro ' . $seed['value'];
                }
            } catch (\Throwable $e) {
                $faltando[] = 'registro ' . $seed['value'];
            }
        }

        return $faltando;
    }

    /**
     * Migrations pendentes, na ordem de execucao.
     * @return array<int,array{file:string,label:string,missing:array<int,string>}>
     */
    public static function pending(): array
    {
        if (self::$pendentes !== null) {
            return self::$pendentes;
        }

        $pendentes = [];
        foreach (self::MIGRATIONS as $migration) {
            $faltando = self::missingFor($migration);
            if ($faltando !== []) {
                $pendentes[] = [
                    'file'    => $migration['file'],
                    'label'   => $migration['label'],
                    'missing' => $faltando,
                ];
            }
        }

        self::$pendentes = $pendentes;

        if ($pendentes !== [] && !self::$logado) {
            self::$logado = true;
            Logger::warning('schema.migration_pendente', [
                'pendencias' => array_map(
                    static fn (array $p): array => ['migration' => $p['file'], 'faltando' => array_slice($p['missing'], 0, 8)],
                    $pendentes
                ),
            ]);
        }

        return self::$pendentes;
    }

    /** Arquivos das migrations pendentes. @return array<int,string> */
    public static function pendingFiles(): array
    {
        return array_map(static fn (array $p): string => $p['file'], self::pending());
    }

    /**
     * Texto curto das pendencias, usado nas telas de erro e no aviso do topo.
     * Ex.: "0007 (CEP...): tabela payment_methods, tabela investment_types".
     */
    public static function missingLabel(int $limite = 6): string
    {
        $partes = [];
        foreach (self::pending() as $pendente) {
            $itens = array_slice($pendente['missing'], 0, $limite);
            $partes[] = $pendente['label'] . ': ' . implode(', ', $itens);
        }
        return implode(' | ', $partes);
    }

    /** Ha alguma migration pendente? */
    public static function hasPending(): bool
    {
        return self::pending() !== [];
    }

    /**
     * Versao de schema que este codigo espera (ultima migration conhecida).
     * Ex.: "0009". Muda sozinha quando uma migration nova entra na lista.
     */
    public static function version(): string
    {
        $ultima = self::MIGRATIONS[count(self::MIGRATIONS) - 1] ?? null;
        $arquivo = is_array($ultima) ? (string) ($ultima['file'] ?? '') : '';
        return substr($arquivo, 0, 4) !== '' ? substr($arquivo, 0, 4) : '0000';
    }

    /** Arquivo de cache que evita consultar o information_schema a cada visita. */
    private static function bootCachePath(): string
    {
        return STORAGE_PATH . '/cache/schema.json';
    }

    /** Grava/atualiza o cache de verificacao do schema. */
    public static function markBootCache(bool $ok): void
    {
        $pasta = dirname(self::bootCachePath());
        if (!is_dir($pasta)) {
            @mkdir($pasta, 0775, true);
        }
        @file_put_contents(
            self::bootCachePath(),
            json_encode([
                'version' => self::version(),
                'ok'      => $ok,
                'ts'      => time(),
                'quando'  => date('Y-m-d H:i:s'),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }

    /**
     * Verificacao de entrada: garante que o banco esta na versao do codigo.
     *
     * Roda uma vez por versao (e no maximo a cada 30 minutos), nao a cada
     * requisicao: o resultado fica em storage/cache/schema.json. Quando o
     * cache esta na versao atual, custa apenas ler um arquivo.
     *
     * E aqui que o envio de arquivos passa a bastar: a primeira pagina aberta
     * depois do deploy aplica as migrations pendentes sozinha.
     */
    public static function boot(): void
    {
        if (!Migrator::enabled()) {
            return;
        }

        $cache = self::bootCachePath();
        if (is_file($cache)) {
            $dados = json_decode((string) @file_get_contents($cache), true);
            if (is_array($dados)
                && ($dados['version'] ?? '') === self::version()
                && !empty($dados['ok'])
                && (time() - (int) ($dados['ts'] ?? 0)) < 1800) {
                return;
            }
        }

        try {
            if (!self::hasPending()) {
                self::markBootCache(true);
                return;
            }
            $r = Migrator::autoApply('entrada');
            self::markBootCache(($r['resultado']['ok'] ?? false) === true);
        } catch (\Throwable $e) {
            Logger::warning('schema.boot_falhou', [
                'excecao' => get_class($e),
                'erro'    => $e->getMessage(),
            ]);
        }
    }

    /**
     * Limpa os caches de schema e de pendencias.
     * O Migrator chama isto depois de aplicar algo, para que a mesma
     * requisicao ja enxergue as colunas/tabelas recem-criadas.
     */
    public static function reset(): void
    {
        self::$pendentes = null;
        self::$estado = null;
        self::$ultimoErro = null;
        self::$logado = false;
    }

    /** Nome da migration que criou a tabela citada no erro, se conhecida. */
    public static function migrationForTable(?string $tabela): ?string
    {
        if ($tabela === null || $tabela === '') {
            return null;
        }
        return self::TABLE_MIGRATION[strtolower($tabela)] ?? null;
    }

    /** Migration 0004 aplicada? (unica que bloqueia o acesso) */
    public static function missingAccess(): array
    {
        foreach (self::MIGRATIONS as $migration) {
            if ($migration['file'] === '0004_user_registration.sql') {
                return self::missingFor($migration);
            }
        }
        return [];
    }

    /** Motivo (classe + mensagem) da falha ao consultar o schema, se houve. */
    public static function lastError(): string
    {
        self::estado();
        return (string) (self::$ultimoErro ?? '');
    }

    public static function accessReady(): bool
    {
        return self::missingAccess() === [];
    }
}
