-- ============================================================
-- SOMASE — ATUALIZACAO SEGURA DO BANCO (migration 0019)
-- Funcionalidades extras (campanha, cota) e leitura de documentos com IA
--
-- Use este arquivo quando o banco JA TEM dados (producao).
-- Ele NAO apaga nada: so cria o que estiver faltando.
-- Pode ser executado quantas vezes quiser (idempotente).
--
-- IMPORTANTE: selecione o banco antes de importar (USE banco; ou
-- clique no banco no phpMyAdmin). O script age no banco atual.
--
-- O que ele faz:
--   1. app_settings (interruptor geral, orcamento de IA, textos do leitor)
--   2. ai_providers (Claude e Gemini, chave criptografada, modelo, precos)
--   3. plan_features (funcionalidade liberada no plano + cota mensal)
--   4. feature_overrides (campanha por periodo ou liberacao por usuario)
--   5. feature_usage (consumo do mes) e feature_usage_log (historico)
--   6. users.ai_opt_out (o usuario pode recusar a IA em Meus dados)
--
-- Ao final, a consulta de conferencia deve mostrar
--   tabelas_0019 = 6, coluna_ai_opt_out = 1 e provedores = 2
-- ============================================================
SET NAMES utf8mb4;


-- 1. Configuração global ---------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_settings` (
    `setting_key` VARCHAR(80) NOT NULL,
    `value`       TEXT NULL DEFAULT NULL,
    `updated_at`  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Provedores de IA ------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_providers` (
    `id`                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `provider`               VARCHAR(20) NOT NULL,
    `enabled`                TINYINT(1) NOT NULL DEFAULT 0,
    `api_key_enc`            TEXT NULL DEFAULT NULL,
    `api_key_hint`           VARCHAR(40) NULL DEFAULT NULL,
    `model`                  VARCHAR(80) NULL DEFAULT NULL,
    `price_input_per_mtok`   DECIMAL(10,4) NOT NULL DEFAULT 0.0000,
    `price_output_per_mtok`  DECIMAL(10,4) NOT NULL DEFAULT 0.0000,
    `priority`               TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `last_test_at`           DATETIME NULL DEFAULT NULL,
    `last_test_ok`           TINYINT(1) NULL DEFAULT NULL,
    `last_test_message`      VARCHAR(255) NULL DEFAULT NULL,
    `updated_at`             TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_ai_providers_provider` (`provider`),
    KEY `idx_ai_providers_enabled` (`enabled`, `priority`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `ai_providers` (`provider`, `enabled`, `model`, `price_input_per_mtok`, `price_output_per_mtok`, `priority`)
SELECT 'claude', 0, 'claude-sonnet-4-5', 3.0000, 15.0000, 1
WHERE NOT EXISTS (SELECT 1 FROM `ai_providers` WHERE `provider` = 'claude');

INSERT INTO `ai_providers` (`provider`, `enabled`, `model`, `price_input_per_mtok`, `price_output_per_mtok`, `priority`)
SELECT 'gemini', 0, 'gemini-2.5-flash', 0.3000, 2.5000, 2
WHERE NOT EXISTS (SELECT 1 FROM `ai_providers` WHERE `provider` = 'gemini');

-- 3. Funcionalidades por plano --------------------------------------------
CREATE TABLE IF NOT EXISTS `plan_features` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `plan_id`       INT UNSIGNED NOT NULL,
    `feature_key`   VARCHAR(60) NOT NULL,
    `enabled`       TINYINT(1) NOT NULL DEFAULT 1,
    `monthly_quota` INT UNSIGNED NULL DEFAULT NULL,
    `created_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_plan_features` (`plan_id`, `feature_key`),
    KEY `idx_plan_features_feature` (`feature_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Campanhas e liberações por usuário -----------------------------------
CREATE TABLE IF NOT EXISTS `feature_overrides` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `feature_key`   VARCHAR(60) NOT NULL,
    `scope`         ENUM('global','plan','user') NOT NULL,
    `target_id`     INT UNSIGNED NULL DEFAULT NULL,
    `mode`          ENUM('allow','deny') NOT NULL DEFAULT 'allow',
    `monthly_quota` INT UNSIGNED NULL DEFAULT NULL,
    `starts_at`     DATETIME NULL DEFAULT NULL,
    `ends_at`       DATETIME NULL DEFAULT NULL,
    `reason`        VARCHAR(255) NULL DEFAULT NULL,
    `created_by`    INT NULL DEFAULT NULL,
    `created_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_feature_overrides_lookup` (`feature_key`, `scope`, `target_id`),
    KEY `idx_feature_overrides_window` (`feature_key`, `starts_at`, `ends_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Consumo do mês (cota) -------------------------------------------------
CREATE TABLE IF NOT EXISTS `feature_usage` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`     INT NOT NULL,
    `feature_key` VARCHAR(60) NOT NULL,
    `period`      CHAR(7) NOT NULL,
    `uses`        INT UNSIGNED NOT NULL DEFAULT 0,
    `cost_micros` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `updated_at`  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_feature_usage` (`user_id`, `feature_key`, `period`),
    KEY `idx_feature_usage_period` (`feature_key`, `period`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Histórico de leituras -------------------------------------------------
CREATE TABLE IF NOT EXISTS `feature_usage_log` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`       INT NOT NULL,
    `feature_key`   VARCHAR(60) NOT NULL,
    `provider`      VARCHAR(20) NULL DEFAULT NULL,
    `model`         VARCHAR(80) NULL DEFAULT NULL,
    `input_tokens`  INT UNSIGNED NOT NULL DEFAULT 0,
    `output_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
    `cost_micros`   BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `duration_ms`   INT UNSIGNED NOT NULL DEFAULT 0,
    `outcome`       ENUM('ok','error','quota','fallback') NOT NULL DEFAULT 'ok',
    `detail`        VARCHAR(255) NULL DEFAULT NULL,
    `created_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_feature_usage_log_user` (`user_id`, `created_at`),
    KEY `idx_feature_usage_log_month` (`feature_key`, `created_at`),
    KEY `idx_feature_usage_log_outcome` (`outcome`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Preferência do usuário ----------------------------------------------
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'ai_opt_out');
SET @sql := IF(@has = 0,
    'ALTER TABLE `users` ADD COLUMN `ai_opt_out` TINYINT(1) NOT NULL DEFAULT 0 AFTER `text_case`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 8. Configuração inicial -------------------------------------------------
INSERT INTO `app_settings` (`setting_key`, `value`)
SELECT 'feature_kill_switch.ai_ocr', '0'
WHERE NOT EXISTS (SELECT 1 FROM `app_settings` WHERE `setting_key` = 'feature_kill_switch.ai_ocr');
INSERT INTO `app_settings` (`setting_key`, `value`)
SELECT 'ai_monthly_budget_usd', '0'
WHERE NOT EXISTS (SELECT 1 FROM `app_settings` WHERE `setting_key` = 'ai_monthly_budget_usd');
INSERT INTO `app_settings` (`setting_key`, `value`)
SELECT 'ai_reader_hint_enabled', '1'
WHERE NOT EXISTS (SELECT 1 FROM `app_settings` WHERE `setting_key` = 'ai_reader_hint_enabled');
INSERT INTO `app_settings` (`setting_key`, `value`)
SELECT 'ai_reader_hint_text',
       'Dica: com a leitura por IA, cupons e contas amassados são reconhecidos com muito mais precisão. Fale com o suporte para liberar no seu plano.'
WHERE NOT EXISTS (SELECT 1 FROM `app_settings` WHERE `setting_key` = 'ai_reader_hint_text');
INSERT INTO `app_settings` (`setting_key`, `value`)
SELECT 'ai_privacy_notice',
       'A imagem é enviada a um serviço de inteligência artificial apenas para ler os dados deste documento e não fica guardada.'
WHERE NOT EXISTS (SELECT 1 FROM `app_settings` WHERE `setting_key` = 'ai_privacy_notice');

-- 9. Conferência ----------------------------------------------------------
SELECT (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('app_settings','ai_providers','plan_features','feature_overrides',
                             'feature_usage','feature_usage_log')) AS `tabelas_0019`,
       (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'users' AND COLUMN_NAME = 'ai_opt_out') AS `coluna_ai_opt_out`,
       (SELECT COUNT(*) FROM `ai_providers`) AS `provedores`;
