-- ============================================================
-- SOMASE — versao PostgreSQL de 0014_exchange_rate_trend.sql
-- GERADO AUTOMATICAMENTE por tools/build_postgres_sql.py
-- Nao edite este arquivo a mao: altere database/migrations e rode
--   python3 tools/build_postgres_sql.py
-- origem: database/migrations/0014_exchange_rate_trend.sql
-- sha256: ba634e4082dc3cf2
-- ============================================================
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SET client_min_messages = warning;

-- funcao usada pelos gatilhos de updated_at (equivale ao ON UPDATE do MySQL)
CREATE OR REPLACE FUNCTION somase_set_updated_at() RETURNS trigger AS $$
BEGIN
    NEW.updated_at := CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

ALTER TABLE "exchange_rates" ADD COLUMN IF NOT EXISTS "day_open_rate" numeric(18,8) NULL DEFAULT NULL;

ALTER TABLE "exchange_rates" ADD COLUMN IF NOT EXISTS "day_open_date" date NULL DEFAULT NULL;

ALTER TABLE "exchange_rates" ADD COLUMN IF NOT EXISTS "previous_rate" numeric(18,8) NULL DEFAULT NULL;

ALTER TABLE "exchange_rates" ADD COLUMN IF NOT EXISTS "change_pct" numeric(10,4) NOT NULL DEFAULT 0.0000;

UPDATE "exchange_rates"
   SET "day_open_rate" = "rate",
       "day_open_date" = DATE("fetched_at"),
       "change_pct"    = 0
 WHERE "day_open_rate" IS NULL;

SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates'
          AND COLUMN_NAME IN ('day_open_rate','day_open_date','previous_rate','change_pct')) AS "colunas_0014";
