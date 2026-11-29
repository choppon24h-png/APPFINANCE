-- ============================================================
-- SOMASE — versao PostgreSQL de 0016_user_text_case.sql
-- GERADO AUTOMATICAMENTE por tools/build_postgres_sql.py
-- Nao edite este arquivo a mao: altere database/migrations e rode
--   python3 tools/build_postgres_sql.py
-- origem: database/migrations/0016_user_text_case.sql
-- sha256: b6d6802b875d6c38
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

ALTER TABLE "users" ADD COLUMN IF NOT EXISTS "text_case" varchar(12) NOT NULL DEFAULT 'upper' CHECK ("text_case" IN ('upper', 'lower'));
