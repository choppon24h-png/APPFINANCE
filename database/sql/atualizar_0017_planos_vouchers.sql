-- ============================================================
-- SOMASE — ATUALIZACAO SEGURA DO BANCO (migration 0017)
-- Planos, voucher promocional e controle de acesso por modulo.
--
-- Use este arquivo quando o banco JA TEM dados (producao).
-- Ele NAO apaga nada: so cria o que estiver faltando.
-- Pode ser executado quantas vezes quiser (idempotente).
--
-- Requer MySQL 5.7+/8 ou MariaDB 10.3+ (usa JSON e TIMESTAMP).
--
-- IMPORTANTE: selecione o banco antes de importar (USE banco; ou
-- clique no banco no phpMyAdmin). O script age no banco atual.
--
-- O que ele faz:
--   1. cria plans, user_plans, vouchers, voucher_redemptions e plan_settings
--   2. cria o Plano Livre (todas as funcionalidades, 60 dias, padrao)
--   3. liga a configuracao ao plano livre
--   4. da 60 dias de plano livre a todos os usuarios ja cadastrados
--      (somente quem nunca teve assinatura registrada)
--
-- Ao final, a consulta de conferencia deve mostrar
--   tabelas_0017 = 5, plano_livre = 1 e usuarios_com_plano > 0
-- ============================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `plans` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`           VARCHAR(120) NOT NULL,
    `slug`           VARCHAR(120) NOT NULL,
    `description`    VARCHAR(255) NULL DEFAULT NULL,
    `price_cents`    INT UNSIGNED NOT NULL DEFAULT 0,
    `billing_period` ENUM('monthly','yearly','lifetime','free') NOT NULL DEFAULT 'monthly',
    `duration_days`  INT UNSIGNED NULL DEFAULT NULL,
    `modules`        JSON NULL DEFAULT NULL,
    `is_free`        TINYINT(1) NOT NULL DEFAULT 0,
    `is_default`     TINYINT(1) NOT NULL DEFAULT 0,
    `status`         ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `sort_order`     INT NOT NULL DEFAULT 0,
    `created_at`     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_plans_slug` (`slug`),
    KEY `idx_plans_status` (`status`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Plano de cada usuário (histórico de assinaturas)
CREATE TABLE IF NOT EXISTS `user_plans` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT NOT NULL,
    `plan_id`    INT UNSIGNED NOT NULL,
    `status`     ENUM('active','expired','canceled') NOT NULL DEFAULT 'active',
    `started_at` DATETIME NOT NULL,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `source`     ENUM('signup','free','voucher','manual') NOT NULL DEFAULT 'signup',
    `voucher_id` INT UNSIGNED NULL DEFAULT NULL,
    `notes`      VARCHAR(255) NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_user_plans_user` (`user_id`, `status`),
    KEY `idx_user_plans_plan` (`plan_id`, `status`),
    KEY `idx_user_plans_expira` (`status`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Vouchers (código de 6 caracteres)
CREATE TABLE IF NOT EXISTS `vouchers` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`          CHAR(6) NOT NULL,
    `plan_id`       INT UNSIGNED NOT NULL,
    `user_id`       INT NULL DEFAULT NULL,
    `duration_days` INT UNSIGNED NULL DEFAULT NULL,
    `max_uses`      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `uses`          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `status`        ENUM('active','used','expired','canceled') NOT NULL DEFAULT 'active',
    `campaign`      VARCHAR(80) NULL DEFAULT NULL,
    `expires_at`    DATETIME NULL DEFAULT NULL,
    `used_at`       DATETIME NULL DEFAULT NULL,
    `used_by`       INT NULL DEFAULT NULL,
    `created_by`    INT NULL DEFAULT NULL,
    `created_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_vouchers_code` (`code`),
    KEY `idx_vouchers_plan` (`plan_id`, `status`),
    KEY `idx_vouchers_user` (`user_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Resgates
CREATE TABLE IF NOT EXISTS `voucher_redemptions` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `voucher_id`  INT UNSIGNED NOT NULL,
    `user_id`     INT NOT NULL,
    `plan_id`     INT UNSIGNED NOT NULL,
    `days`        INT UNSIGNED NULL DEFAULT NULL,
    `ip`          VARCHAR(45) NULL DEFAULT NULL,
    `redeemed_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_voucher_redemptions_voucher` (`voucher_id`),
    KEY `idx_voucher_redemptions_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Configuração única (linha id = 1)
CREATE TABLE IF NOT EXISTS `plan_settings` (
    `id`                 TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `free_plan_id`       INT UNSIGNED NULL DEFAULT NULL,
    `voucher_enabled`    TINYINT(1) NOT NULL DEFAULT 0,
    `voucher_days`       INT UNSIGNED NULL DEFAULT NULL,
    `voucher_valid_days` INT UNSIGNED NULL DEFAULT NULL,
    `lock_expired`       TINYINT(1) NOT NULL DEFAULT 1,
    `updated_at`         TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Plano Livre (todos os módulos, 60 dias por padrão, padrão de cadastro)
INSERT INTO `plans` (`name`, `slug`, `description`, `price_cents`, `billing_period`,
                     `duration_days`, `modules`, `is_free`, `is_default`, `status`, `sort_order`)
SELECT 'Plano Livre', 'livre',
       'Todas as funcionalidades do SOMASE, sem custo.',
       0, 'free', 60, NULL, 1, 1, 'active', 0
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `plans` WHERE `slug` = 'livre');

-- 7. Configuração inicial apontando para o plano livre
INSERT INTO `plan_settings` (`id`, `free_plan_id`, `voucher_enabled`, `voucher_days`, `voucher_valid_days`, `lock_expired`)
SELECT 1, (SELECT `id` FROM `plans` WHERE `slug` = 'livre' LIMIT 1), 0, NULL, NULL, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `plan_settings` WHERE `id` = 1);

-- Se a linha já existia sem plano livre, completa agora
UPDATE `plan_settings`
   SET `free_plan_id` = (SELECT `id` FROM `plans` WHERE `slug` = 'livre' LIMIT 1)
 WHERE `id` = 1 AND `free_plan_id` IS NULL;

-- 8. Todos os usuários já cadastrados entram no plano livre por 60 dias
--    (somente quem nunca teve nenhuma assinatura registrada)
INSERT INTO `user_plans` (`user_id`, `plan_id`, `status`, `started_at`, `expires_at`, `source`, `notes`)
SELECT u.`id`,
       p.`id`,
       'active',
       NOW(),
       DATE_ADD(NOW(), INTERVAL p.`duration_days` DAY),
       'free',
       'Plano livre concedido na atualização 0017 (60 dias)'
FROM `users` u
JOIN `plans` p ON p.`slug` = 'livre'
WHERE p.`duration_days` IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `user_plans` up WHERE up.`user_id` = u.`id`);

-- Usuários cujo plano livre é indefinido (duration_days NULL) entram sem prazo
INSERT INTO `user_plans` (`user_id`, `plan_id`, `status`, `started_at`, `expires_at`, `source`, `notes`)
SELECT u.`id`, p.`id`, 'active', NOW(), NULL, 'free',
       'Plano livre concedido na atualização 0017 (sem prazo)'
FROM `users` u
JOIN `plans` p ON p.`slug` = 'livre'
WHERE p.`duration_days` IS NULL
  AND NOT EXISTS (SELECT 1 FROM `user_plans` up WHERE up.`user_id` = u.`id`);

-- ============================================================
-- CONFERENCIA — esperado: tabelas_0017 = 5, plano_livre = 1
-- ============================================================
SELECT
    (SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME IN ('plans','user_plans','vouchers','voucher_redemptions','plan_settings')) AS `tabelas_0017`,
    (SELECT COUNT(*) FROM `plans` WHERE `slug` = 'livre') AS `plano_livre`,
    (SELECT COUNT(*) FROM `plan_settings` WHERE `id` = 1) AS `configuracao`,
    (SELECT COUNT(DISTINCT `user_id`) FROM `user_plans` WHERE `status` = 'active') AS `usuarios_com_plano`,
    (SELECT COUNT(*) FROM `vouchers`) AS `vouchers_gerados`;
SELECT 'Atualizacao 0017 concluida. Abra /admin/planos para configurar a campanha de voucher.' AS resultado;
