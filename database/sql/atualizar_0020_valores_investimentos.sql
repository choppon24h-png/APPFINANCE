-- ============================================================
-- SOMASE — ATUALIZACAO SEGURA DO BANCO (migration 0020)
-- Atualização manual do valor dos investimentos e relatório
--
-- Use este arquivo quando o banco JA TEM dados (producao).
-- Ele NAO apaga nada: so cria o que estiver faltando.
-- Pode ser executado quantas vezes quiser (idempotente).
--
-- IMPORTANTE: selecione o banco antes de importar (USE banco; ou
-- clique no banco no phpMyAdmin). O script age no banco atual.
--
-- O que ele faz:
--   1. investment_valuations (histórico de "atualizei o valor agora":
--      valor anterior, valor novo, variação em R$ e %, rendimento do mês)
--
-- Nenhuma coluna existente é alterada. Os investimentos continuam usando
-- investment_returns para o rendimento do mês.
--
-- Ao final, a consulta de conferencia deve mostrar tabela_valores = 1.
-- ============================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `investment_valuations` (
    `id`                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`                 INT UNSIGNED NOT NULL,
    `account_id`              INT UNSIGNED NOT NULL,
    `investment_id`           INT UNSIGNED NULL DEFAULT NULL,
    `valuation_date`          DATE NOT NULL,
    `previous_value`          DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `new_value`               DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `change_amount`           DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `change_percentage`       DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
    `month_return_amount`     DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `month_return_percentage` DECIMAL(12,6) NOT NULL DEFAULT 0.000000,
    `reference_month`         TINYINT UNSIGNED NULL DEFAULT NULL,
    `reference_year`          SMALLINT UNSIGNED NULL DEFAULT NULL,
    `source`                  ENUM('manual','quote') NOT NULL DEFAULT 'manual',
    `notes`                   VARCHAR(255) NULL DEFAULT NULL,
    `created_at`              TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`              TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_investment_valuations_user` (`user_id`,`valuation_date`),
    KEY `idx_investment_valuations_investment` (`investment_id`,`valuation_date`),
    KEY `idx_investment_valuations_account` (`account_id`,`valuation_date`),
    KEY `idx_investment_valuations_period` (`reference_year`,`reference_month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conferencia: deve retornar tabela_valores = 1
SELECT
    (SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investment_valuations') AS tabela_valores,
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investment_valuations'
        AND COLUMN_NAME = 'month_return_percentage') AS coluna_percentual_mes;
