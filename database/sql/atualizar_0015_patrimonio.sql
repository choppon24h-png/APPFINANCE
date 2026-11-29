-- ============================================================
-- SOMASE · atualização 0015 — MÓDULO PATRIMÔNIO
--
-- Rode este arquivo no phpMyAdmin (aba SQL) uma única vez.
-- Pode rodar de novo sem medo: tudo é idempotente.
--
-- O que ele faz:
--   1. cria a tabela patrimony_assets (bens do usuário)
--   2. adiciona transactions.patrimony_id    (vínculo do lançamento)
--   3. adiciona transactions.patrimony_role  (aquisicao/custo/receita)
--   4. cria o índice do relatório de patrimônio
--
-- No fim aparecem duas colunas de conferência:
--   tabela_patrimony = 1   colunas_patrimony = 2
-- ============================================================

-- ------------------------------------------------------------
-- SOMASE · 0015 — Patrimônio (bens, custos vinculados e rendimento esperado)
--
-- O módulo Patrimônio guarda os bens do usuário (casa, carro, lote...) e
-- amarra cada lançamento a um bem, para saber quanto realmente está
-- investido nele:
--   patrimony_assets  o bem (valor de compra, forma de pagamento,
--                     parcelas, dados do imóvel, rendimento esperado e
--                     teto de alerta)
--   transactions.patrimony_id  vínculo opcional do lançamento com o bem
--   transactions.patrimony_role  papel do lançamento no bem:
--       aquisicao  parcela do próprio valor de compra (não soma de novo)
--       custo      gasto extra (muro, escritura, reforma) — soma no valor
--       receita    aluguel, venda parcial — abate do valor investido
--
-- O total investido é sempre calculado na hora:
--   valor de compra + despesas vinculadas - receitas vinculadas
--
-- Nada é apagado: uma tabela nova e uma coluna nova em transactions.
--
-- Idempotente: CREATE TABLE IF NOT EXISTS e confere o information_schema
-- antes de alterar a tabela de lançamentos.
-- ------------------------------------------------------------

-- 1. Tabela dos bens
CREATE TABLE IF NOT EXISTS `patrimony_assets` (
    `id`                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`                INT NOT NULL,
    `name`                   VARCHAR(120) NOT NULL,
    `kind`                   ENUM('imovel','veiculo','outro') NOT NULL DEFAULT 'outro',
    `asset_type`             VARCHAR(60) NOT NULL DEFAULT 'Outro',
    `purchase_value`         DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `purchase_date`          DATE NULL DEFAULT NULL,
    `payment_mode`           ENUM('cash','installments') NOT NULL DEFAULT 'cash',
    `installments`           SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `first_due_date`         DATE NULL DEFAULT NULL,
    `account_id`             INT NULL DEFAULT NULL,
    `category_id`            INT NULL DEFAULT NULL,
    `address`                VARCHAR(255) NULL DEFAULT NULL,
    `registration_number`    VARCHAR(80) NULL DEFAULT NULL,
    `deed`                   VARCHAR(80) NULL DEFAULT NULL,
    `expected_return_mode`   ENUM('percent','value') NOT NULL DEFAULT 'percent',
    `expected_return_period` ENUM('weekly','monthly','yearly') NOT NULL DEFAULT 'yearly',
    `expected_return_value`  DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `alert_mode`             ENUM('percent','value') NOT NULL DEFAULT 'percent',
    `alert_value`            DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `status`                 ENUM('active','sold','inactive') NOT NULL DEFAULT 'active',
    `notes`                  TEXT NULL DEFAULT NULL,
    `created_at`             TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`             TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_patrimony_user` (`user_id`, `status`),
    KEY `idx_patrimony_kind` (`user_id`, `kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. transactions.patrimony_id (vínculo do lançamento com o bem)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'patrimony_id');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD COLUMN `patrimony_id` INT NULL DEFAULT NULL AFTER `cost_center_id`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Índice para os relatórios do patrimônio
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND INDEX_NAME = 'idx_transactions_patrimony');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD INDEX `idx_transactions_patrimony` (`user_id`, `patrimony_id`)',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. transactions.patrimony_role (papel do lançamento dentro do bem)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'patrimony_role');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD COLUMN `patrimony_role` ENUM(''aquisicao'',''custo'',''receita'') NULL DEFAULT NULL AFTER `patrimony_id`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Conferência: tabela criada e coluna vinculada
SELECT (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patrimony_assets') AS `tabela_patrimony`,
       (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions'
          AND COLUMN_NAME IN ('patrimony_id','patrimony_role')) AS `colunas_patrimony`;
