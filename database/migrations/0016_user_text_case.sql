-- ------------------------------------------------------------
-- SOMASE · 0016 — Caixa do texto (MAIÚSCULAS ou minúsculas)
--
-- O usuário escolhe em Meus dados → "Configurações e personalize" como
-- os textos são gravados: MAIÚSCULAS (padrão, deixa os lançamentos mais
-- visíveis) ou minúsculas. A preferência vale para lançamentos,
-- patrimônio, contas, categorias, centros de custo e formas de pagamento.
--
--   users.text_case  'upper' (padrão) | 'lower'
--
-- Idempotente: confere o information_schema antes do ALTER TABLE.
-- ------------------------------------------------------------
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'text_case');
SET @sql := IF(@has = 0,
    "ALTER TABLE `users` ADD COLUMN `text_case` ENUM('upper','lower') NOT NULL DEFAULT 'upper' AFTER `two_factor_confirmed_at`",
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
