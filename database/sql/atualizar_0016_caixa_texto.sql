-- ============================================================
-- SOMASE — ATUALIZACAO SEGURA DO BANCO (migration 0016)
-- Caixa do texto: MAIÚSCULAS (padrão) ou minúsculas por usuário.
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
--   colunas_0016 = 1 e padrao_0016 = upper
-- ============================================================
SET NAMES utf8mb4;
-- 1. users.text_case (upper = MAIÚSCULAS, lower = minúsculas)
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'text_case');
SET @sql := IF(@has = 0,
    "ALTER TABLE `users` ADD COLUMN `text_case` ENUM('upper','lower') NOT NULL DEFAULT 'upper' AFTER `two_factor_confirmed_at`",
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- 2. Conferência: coluna criada e padrão MAIÚSCULAS
SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
          AND COLUMN_NAME = 'text_case') AS `colunas_0016`,
       TRIM("'" FROM (SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
          AND COLUMN_NAME = 'text_case')) AS `padrao_0016`;
