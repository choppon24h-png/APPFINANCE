-- ============================================================
-- SOMASE — ATUALIZACAO SEGURA DO BANCO (migration 0014)
-- Variacao das cotacoes na barra do topo (dolar, euro e USDT).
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
--   colunas_0014 = 4
-- ============================================================
SET NAMES utf8mb4;
-- 1. exchange_rates.day_open_rate
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates' AND COLUMN_NAME = 'day_open_rate');
SET @sql := IF(@has = 0,
    'ALTER TABLE `exchange_rates` ADD COLUMN `day_open_rate` DECIMAL(18,8) NULL DEFAULT NULL AFTER `source`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. exchange_rates.day_open_date
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates' AND COLUMN_NAME = 'day_open_date');
SET @sql := IF(@has = 0,
    'ALTER TABLE `exchange_rates` ADD COLUMN `day_open_date` DATE NULL DEFAULT NULL AFTER `day_open_rate`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. exchange_rates.previous_rate
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates' AND COLUMN_NAME = 'previous_rate');
SET @sql := IF(@has = 0,
    'ALTER TABLE `exchange_rates` ADD COLUMN `previous_rate` DECIMAL(18,8) NULL DEFAULT NULL AFTER `day_open_date`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. exchange_rates.change_pct
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates' AND COLUMN_NAME = 'change_pct');
SET @sql := IF(@has = 0,
    'ALTER TABLE `exchange_rates` ADD COLUMN `change_pct` DECIMAL(10,4) NOT NULL DEFAULT 0.0000 AFTER `previous_rate`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. Primeira carga: usa a cotação atual como abertura do dia, para a
--    barra não começar com variação inventada.
UPDATE `exchange_rates`
   SET `day_open_rate` = `rate`,
       `day_open_date` = DATE(`fetched_at`),
       `change_pct`    = 0
 WHERE `day_open_rate` IS NULL;

-- 6. Conferência: 4 colunas novas em exchange_rates
SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates'
          AND COLUMN_NAME IN ('day_open_rate','day_open_date','previous_rate','change_pct')) AS `colunas_0014`;
