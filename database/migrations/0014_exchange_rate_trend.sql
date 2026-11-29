-- ------------------------------------------------------------
-- SOMASE · 0014 — variação das cotações na barra do topo
--
-- A barra mostra dólar, euro e USDT com seta de alta/baixa. Para
-- saber se subiu ou desceu o sistema guarda, por par:
--   day_open_rate  primeira cotação do dia (base da variação)
--   day_open_date  dia a que essa abertura se refere
--   previous_rate  cotação imediatamente anterior (histórico curto)
--   change_pct     variação percentual em relação à abertura do dia
--
-- Nada é apagado: são quatro colunas novas em exchange_rates, a
-- tabela de cache criada na 0012.
--
-- Idempotente: confere o information_schema antes de alterar.
-- ------------------------------------------------------------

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
