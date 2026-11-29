-- ------------------------------------------------------------
-- SOMASE · 0012 — moeda, corretora, investimento no exterior e cotação
--
-- Conta de investimento passa a dizer em que moeda ela está (real, dólar,
-- euro ou cripto), em qual corretora, se é investimento no exterior e se
-- deve acompanhar a cotação em tempo real.
--
-- Também cria o cache de cotações (exchange_rates) e o catálogo de ativos
-- (investment_catalog), alimentado por APIs públicas (B3 via brapi e
-- cripto via CoinGecko).
--
-- Idempotente: confere o information_schema antes de alterar.
-- ------------------------------------------------------------

-- 1. accounts.currency
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'currency');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `currency` VARCHAR(8) NOT NULL DEFAULT ''BRL'' AFTER `account_type`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. accounts.broker (corretora: NOMAD, XP, Clear, Rico, Binance…)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'broker');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `broker` VARCHAR(80) NULL DEFAULT NULL AFTER `bank_code`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. accounts.is_foreign (investimento fora do Brasil)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'is_foreign');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `is_foreign` TINYINT(1) NOT NULL DEFAULT 0 AFTER `broker`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. accounts.live_quote (acompanhar cotação em tempo real)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'live_quote');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `live_quote` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_foreign`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. accounts.asset_symbol (BTC, ETH, PETR4…)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'asset_symbol');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `asset_symbol` VARCHAR(30) NULL DEFAULT NULL AFTER `live_quote`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6. accounts.quote_rate (cotação usada por último)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'quote_rate');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `quote_rate` DECIMAL(15,6) NULL DEFAULT NULL AFTER `asset_symbol`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 7. accounts.quote_updated_at
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'quote_updated_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `quote_updated_at` DATETIME NULL DEFAULT NULL AFTER `quote_rate`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 7b. accounts.balance_original (saldo na moeda da conta)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'balance_original');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `balance_original` DECIMAL(15,2) NULL DEFAULT NULL AFTER `quote_updated_at`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 8. investments.currency
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'currency');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `currency` VARCHAR(8) NOT NULL DEFAULT ''BRL'' AFTER `amount_invested`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 9. investments.original_amount (valor na moeda de origem)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'original_amount');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `original_amount` DECIMAL(15,2) NULL DEFAULT NULL AFTER `currency`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 10. investments.quote_rate (cotação no momento da aplicação)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'quote_rate');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `quote_rate` DECIMAL(15,6) NULL DEFAULT NULL AFTER `original_amount`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 11. investments.asset_symbol
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'asset_symbol');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `asset_symbol` VARCHAR(30) NULL DEFAULT NULL AFTER `quote_rate`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 12. investments.quantity
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'quantity');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `quantity` DECIMAL(18,8) NULL DEFAULT NULL AFTER `asset_symbol`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 13. investments.quote_updated_at
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'quote_updated_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `quote_updated_at` DATETIME NULL DEFAULT NULL AFTER `quantity`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 14. Cache de cotações (1 real por unidade da moeda base)
CREATE TABLE IF NOT EXISTS `exchange_rates` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `base`       VARCHAR(10) NOT NULL,
    `quote`      VARCHAR(10) NOT NULL DEFAULT 'BRL',
    `rate`       DECIMAL(18,8) NOT NULL,
    `source`     VARCHAR(40) NULL,
    `fetched_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_exchange_rate` (`base`, `quote`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 15. Catálogo de ativos para cadastro (B3, cripto e renda fixa)
CREATE TABLE IF NOT EXISTS `investment_catalog` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `symbol`     VARCHAR(40) NOT NULL,
    `name`       VARCHAR(160) NOT NULL,
    `market`     VARCHAR(30) NOT NULL DEFAULT 'b3',
    `kind`       VARCHAR(30) NULL,
    `currency`   VARCHAR(8) NOT NULL DEFAULT 'BRL',
    `source`     VARCHAR(30) NULL,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_catalog_symbol` (`symbol`, `market`),
    KEY `idx_catalog_market` (`market`),
    KEY `idx_catalog_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 16. Semente de renda fixa e moedas (o que não tem ticker em bolsa)
INSERT INTO `investment_catalog` (`symbol`, `name`, `market`, `kind`, `currency`, `source`) VALUES
    ('TESOURO-SELIC', 'Tesouro Selic', 'tesouro', 'titulo', 'BRL', 'seed'),
    ('TESOURO-IPCA', 'Tesouro IPCA+', 'tesouro', 'titulo', 'BRL', 'seed'),
    ('TESOURO-PRE', 'Tesouro Prefixado', 'tesouro', 'titulo', 'BRL', 'seed'),
    ('CDB', 'CDB (Certificado de Depósito Bancário)', 'renda_fixa', 'cdb', 'BRL', 'seed'),
    ('LCI', 'LCI (Letra de Crédito Imobiliário)', 'renda_fixa', 'lci', 'BRL', 'seed'),
    ('LCA', 'LCA (Letra de Crédito do Agronegócio)', 'renda_fixa', 'lca', 'BRL', 'seed'),
    ('CRI', 'CRI (Certificado de Recebíveis Imobiliários)', 'renda_fixa', 'cri', 'BRL', 'seed'),
    ('CRA', 'CRA (Certificado de Recebíveis do Agronegócio)', 'renda_fixa', 'cra', 'BRL', 'seed'),
    ('DEBENTURE', 'Debênture', 'renda_fixa', 'debenture', 'BRL', 'seed'),
    ('FUNDO', 'Fundo de investimento', 'fundo', 'fundo', 'BRL', 'seed'),
    ('PREVIDENCIA', 'Previdência privada', 'fundo', 'previdencia', 'BRL', 'seed'),
    ('POUPANCA', 'Poupança', 'renda_fixa', 'poupanca', 'BRL', 'seed'),
    ('USD', 'Dólar americano', 'moeda', 'moeda', 'USD', 'seed'),
    ('EUR', 'Euro', 'moeda', 'moeda', 'EUR', 'seed'),
    ('BTC', 'Bitcoin', 'crypto', 'cripto', 'CRYPTO', 'seed'),
    ('ETH', 'Ethereum', 'crypto', 'cripto', 'CRYPTO', 'seed'),
    ('SOL', 'Solana', 'crypto', 'cripto', 'CRYPTO', 'seed'),
    ('USDT', 'Tether (dólar digital)', 'crypto', 'stablecoin', 'CRYPTO', 'seed')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 17. Conferência: 8 colunas em accounts, 6 em investments, 2 tabelas
SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts'
          AND COLUMN_NAME IN ('currency','broker','is_foreign','live_quote','asset_symbol','quote_rate','quote_updated_at','balance_original')) AS `colunas_accounts`,
       (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments'
          AND COLUMN_NAME IN ('currency','original_amount','quote_rate','asset_symbol','quantity','quote_updated_at')) AS `colunas_investments`,
       (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('exchange_rates','investment_catalog')) AS `tabelas_0012`,
       (SELECT COUNT(*) FROM `investment_catalog`) AS `catalogo`;
