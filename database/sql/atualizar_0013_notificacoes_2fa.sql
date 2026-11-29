-- ============================================================
-- SOMASE — ATUALIZACAO SEGURA DO BANCO (migration 0013)
-- Notificacoes personalizadas, painel do usuario e 2FA (TOTP).
--
-- Use este arquivo quando o banco JA TEM dados (producao).
-- Ele NAO apaga nada: so cria o que estiver faltando.
-- Pode ser executado quantas vezes quiser (idempotente).
--
-- Requer MySQL 5.7+/8 ou MariaDB 10.3+. Nao usa procedures: cada
-- passo consulta o information_schema e so executa quando precisa.
--
-- IMPORTANTE: selecione o banco antes de importar (USE banco; ou
-- clique no banco no phpMyAdmin). O script age no banco atual.
--
-- Ao final, a consulta de conferencia deve mostrar
--   colunas_users = 4   tabelas_0013 = 2
-- ============================================================
SET NAMES utf8mb4;

-- 1. users.two_factor_enabled
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'two_factor_enabled');
SET @sql := IF(@has = 0,
    'ALTER TABLE `users` ADD COLUMN `two_factor_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `avatar_url`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. users.two_factor_secret
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'two_factor_secret');
SET @sql := IF(@has = 0,
    'ALTER TABLE `users` ADD COLUMN `two_factor_secret` VARCHAR(64) NULL DEFAULT NULL AFTER `two_factor_enabled`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. users.two_factor_confirmed_at
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'two_factor_confirmed_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE `users` ADD COLUMN `two_factor_confirmed_at` DATETIME NULL DEFAULT NULL AFTER `two_factor_secret`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. users.password_changed_at
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'password_changed_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE `users` ADD COLUMN `password_changed_at` DATETIME NULL DEFAULT NULL AFTER `two_factor_confirmed_at`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. Preferências de notificação (uma linha por usuário)
CREATE TABLE IF NOT EXISTS `user_notification_settings` (
    `user_id`                 INT UNSIGNED NOT NULL,
    `daily_dollar`            TINYINT(1) NOT NULL DEFAULT 1,
    `dollar_alert`            TINYINT(1) NOT NULL DEFAULT 1,
    `dollar_high`             DECIMAL(10,4) NULL DEFAULT 6.0000,
    `dollar_low`              DECIMAL(10,4) NULL DEFAULT 4.8000,
    `investment_alerts`       TINYINT(1) NOT NULL DEFAULT 1,
    `investment_rise_pct`     DECIMAL(6,2) NOT NULL DEFAULT 10.00,
    `investment_drop_pct`     DECIMAL(6,2) NOT NULL DEFAULT 10.00,
    `due_alerts`              TINYINT(1) NOT NULL DEFAULT 1,
    `due_days`                TINYINT UNSIGNED NOT NULL DEFAULT 2,
    `due_repeat_daily`        TINYINT(1) NOT NULL DEFAULT 1,
    `balance_alert`           TINYINT(1) NOT NULL DEFAULT 1,
    `balance_min`             DECIMAL(15,2) NULL DEFAULT NULL,
    `email_digest`            TINYINT(1) NOT NULL DEFAULT 0,
    `created_at`              TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`              TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 6. Caixa de entrada de notificações
CREATE TABLE IF NOT EXISTS `notifications` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT UNSIGNED NOT NULL,
    `kind`       VARCHAR(40) NOT NULL,
    `level`      VARCHAR(20) NOT NULL DEFAULT 'info',
    `title`      VARCHAR(160) NOT NULL,
    `message`    VARCHAR(500) NOT NULL,
    `url`        VARCHAR(255) NULL DEFAULT NULL,
    `dedupe_key` VARCHAR(120) NOT NULL,
    `read_at`    DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_notification_dedupe` (`user_id`, `dedupe_key`),
    KEY `idx_notification_user_read` (`user_id`, `read_at`),
    KEY `idx_notification_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- 7. Conferencia: 4 colunas novas em users + 2 tabelas
SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
          AND COLUMN_NAME IN ('two_factor_enabled','two_factor_secret','two_factor_confirmed_at','password_changed_at')) AS `colunas_users`,
       (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('user_notification_settings','notifications')) AS `tabelas_0013`;
