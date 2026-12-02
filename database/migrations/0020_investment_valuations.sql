-- ============================================================================
-- SOMASE · Migration 0020 · Atualização manual do valor dos investimentos
-- ----------------------------------------------------------------------------
-- Guarda cada "atualizei o valor agora" com o retrato do antes e do depois:
--
-- 1. investment_valuations : histórico de avaliações (data, valor anterior,
--    valor novo, variação em R$ e %, rendimento do mês em R$ e %);
--    investment_id NULL = avaliação feita direto na conta de investimento
--    (conta sem aplicação detalhada), account_id sempre preenchido.
--
-- O rendimento do mês continua na investment_returns (uma linha por mês),
-- que é o que alimenta os indicadores e o histórico do investimento.
-- Idempotente: pode ser importada quantas vezes for preciso, sem erro.
-- ============================================================================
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
    KEY `idx_investment_valuations_period` (`reference_year`,`reference_month`),
    CONSTRAINT `fk_investment_valuations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_investment_valuations_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_investment_valuations_investment` FOREIGN KEY (`investment_id`) REFERENCES `investments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
