-- ------------------------------------------------------------
-- SOMASE · 0017 — Planos, voucher promocional e controle de acesso
--
-- O que entra aqui:
--   plans                os planos (o Livre + os personalizados), com
--                        preço, periodicidade, duração e os módulos liberados
--   user_plans           o plano de cada usuário (histórico): quando começou,
--                        quando expira (NULL = indefinido) e de onde veio
--                        (cadastro, plano livre, voucher ou ajuste do admin)
--   vouchers             códigos de 6 caracteres alfanuméricos, um por usuário
--                        quando a campanha está ligada; o código pode valer
--                        a duração do plano ou um número de dias corridos
--   voucher_redemptions  quem usou qual código e quando
--   plan_settings        configuração única: plano livre, campanha de voucher,
--                        duração aplicada no resgate e trava por vencimento
--
-- Regra do plano livre: todos os módulos (modules NULL = tudo liberado) e
-- todos os usuários já cadastrados recebem 60 dias corridos a partir da
-- aplicação desta migration. Quem se cadastra depois entra no plano livre
-- automaticamente (PlanService::garantirPlanoLivre).
--
-- Idempotente: CREATE TABLE IF NOT EXISTS + INSERT ... WHERE NOT EXISTS.
-- Rodar de novo não duplica plano, não recria assinatura e não estende prazo.
-- ------------------------------------------------------------

-- 1. Planos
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
