-- ============================================================
-- SOMASE — ATUALIZACAO SEGURA DO BANCO (migration 0018)
-- Eventos: agrupar lancamentos por viagem, festa, obra, curso...
--
-- Use este arquivo quando o banco JA TEM dados (producao).
-- Ele NAO apaga nada: so cria o que estiver faltando.
-- Pode ser executado quantas vezes quiser (idempotente).
--
-- IMPORTANTE: selecione o banco antes de importar (USE banco; ou
-- clique no banco no phpMyAdmin). O script age no banco atual.
--
-- O que ele faz:
--   1. cria a tabela events (nome, tipo, periodo, orcamento, situacao)
--   2. cria transactions.event_id (vinculo do lancamento com o evento)
--   3. cria o indice idx_transactions_event
--
-- Ao final, a consulta de conferencia deve mostrar
--   tabela_events = 1 e coluna_event_id = 1
-- ============================================================
SET NAMES utf8mb4;

-- 1. Eventos
CREATE TABLE IF NOT EXISTS `events` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`     INT NOT NULL,
    `name`        VARCHAR(120) NOT NULL,
    `kind`        ENUM('viagem','festa','casamento','obra','curso','corporativo','projeto','outro')
                  NOT NULL DEFAULT 'outro',
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `start_date`  DATE NULL DEFAULT NULL,
    `end_date`    DATE NULL DEFAULT NULL,
    `budget`      DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `status`      ENUM('planned','active','done','canceled') NOT NULL DEFAULT 'active',
    `created_at`  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_events_user` (`user_id`, `status`, `start_date`),
    KEY `idx_events_kind` (`user_id`, `kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. transactions.event_id (vínculo do lançamento com o evento)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'event_id');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD COLUMN `event_id` INT UNSIGNED NULL DEFAULT NULL AFTER `patrimony_role`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Índice para os totais do evento (gastos, receitas e orçamento)
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND INDEX_NAME = 'idx_transactions_event');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD INDEX `idx_transactions_event` (`user_id`, `event_id`)',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Conferência: tabela criada e coluna vinculada
SELECT (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'events') AS `tabela_events`,
       (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions'
          AND COLUMN_NAME = 'event_id') AS `coluna_event_id`;
