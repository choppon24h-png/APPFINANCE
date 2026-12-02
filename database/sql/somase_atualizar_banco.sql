-- ============================================================
-- SOMASE — ATUALIZACAO SEGURA DO BANCO (migration 0004)
-- Cadastro de usuarios, login social (Google/Microsoft) e painel admin.
--
-- Use este arquivo quando o banco JA TEM dados (producao).
-- Ele NAO apaga nada: so cria o que estiver faltando.
-- Pode ser executado quantas vezes quiser (idempotente).
--
-- Requer MySQL 5.7+/8 ou MariaDB 10.3+ e usuario com permissao de
-- ALTER/CREATE no banco. Nao usa procedures: cada passo consulta o
-- information_schema e so executa o ALTER quando necessario.
--
-- IMPORTANTE: selecione o banco antes de importar (USE banco; ou
-- clique no banco no phpMyAdmin). O script age sempre no banco atual.
-- ============================================================

SET NAMES utf8mb4;

-- ---------- 0. o banco tem a tabela users? ----------
SET @tem_users := (SELECT COUNT(*) FROM information_schema.TABLES
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users');
SET @msg := IF(@tem_users = 0,
    'ERRO: a tabela users nao existe neste banco. Importe somase_instalacao_completa.sql.',
    'OK: tabela users encontrada.');
SELECT @msg AS verificacao_inicial;

-- users.birth_date
SET @sql := (SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `birth_date` DATE NULL AFTER `status`',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'birth_date');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- users.auth_provider
SET @sql := (SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `auth_provider` ENUM(''local'',''google'',''microsoft'') NOT NULL DEFAULT ''local'' AFTER `birth_date`',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'auth_provider');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- users.avatar_url
SET @sql := (SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `avatar_url` VARCHAR(255) NULL AFTER `auth_provider`',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'avatar_url');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- users.email_verified_at
SET @sql := (SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `email_verified_at` DATETIME NULL AFTER `avatar_url`',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email_verified_at');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- users.terms_accepted_at
SET @sql := (SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `terms_accepted_at` DATETIME NULL AFTER `email_verified_at`',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'terms_accepted_at');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- users.registration_ip
SET @sql := (SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `registration_ip` VARCHAR(45) NULL AFTER `terms_accepted_at`',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'registration_ip');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- indice users.idx_users_provider
SET @sql := (SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `users` ADD INDEX `idx_users_provider` (`auth_provider`)',
        'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'idx_users_provider');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- indice users.idx_users_created
SET @sql := (SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `users` ADD INDEX `idx_users_created` (`created_at`)',
        'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'idx_users_created');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------- vinculo OAuth (Google/Microsoft) ----------
CREATE TABLE IF NOT EXISTS `user_identities` (
    `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`          INT UNSIGNED NOT NULL,
    `provider`         ENUM('google','microsoft') NOT NULL,
    `provider_user_id` VARCHAR(191) NOT NULL,
    `email`            VARCHAR(255) NULL,
    `last_login_at`    DATETIME NULL,
    `created_at`       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_identity_provider` (`provider`, `provider_user_id`),
    KEY `idx_identity_user` (`user_id`),
    KEY `idx_identity_email` (`email`),
    CONSTRAINT `fk_identity_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- tentativas de autenticacao (rate-limit) ----------
CREATE TABLE IF NOT EXISTS `auth_attempts` (
    `id`         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ip`         VARCHAR(45) NOT NULL,
    `email`      VARCHAR(255) NULL,
    `action`     ENUM('login','register','oauth') NOT NULL,
    `success`    TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_attempts_lookup` (`action`, `ip`, `email`, `created_at`),
    KEY `idx_attempts_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- permissao do painel administrativo ----------
INSERT INTO `permissions` (`slug`, `name`, `group_name`)
VALUES ('access_admin_panel', 'Acessar painel administrativo', 'administracao')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `group_name` = VALUES(`group_name`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r, `permissions` p
WHERE r.slug = 'admin' AND p.slug = 'access_admin_panel';

-- ---------- categorias e centros de custo padrao (se o banco estiver vazio) ----------
INSERT INTO `categories` (`user_id`, `name`, `type`, `icon`, `color`, `status`)
SELECT NULL, 'Alimentacao', 'expense', 'utensils', '#ef4444', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `categories` WHERE `user_id` IS NULL);

INSERT INTO `cost_centers` (`user_id`, `name`, `status`)
SELECT NULL, 'Geral', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `cost_centers` WHERE `user_id` IS NULL);

-- ============================================================
-- VERIFICACAO — o esperado e 2 tabelas novas, 6 colunas novas em
-- users e a permissao do painel presente.
-- ============================================================
SELECT
    (SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('user_identities','auth_attempts')) AS tabelas_oauth,
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
        AND COLUMN_NAME IN ('birth_date','auth_provider','avatar_url','email_verified_at',
                            'terms_accepted_at','registration_ip')) AS colunas_novas,
    (SELECT COUNT(*) FROM `permissions` WHERE `slug` = 'access_admin_panel') AS permissao_painel;

SELECT 'Atualizacao concluida. Abra /login e entre com sua conta.' AS resultado;

-- ============================================================
-- 0005 — CATALOGO DE BANCOS BRASILEIROS (codigo COMPE)
-- Alimenta o autocomplete do formulario de conta.
-- Idempotente: pode ser executado novamente sem duplicar registros.
-- ============================================================
CREATE TABLE IF NOT EXISTS `banks` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `compe`      CHAR(3)      NULL COMMENT 'Codigo COMPE (3 digitos, ex.: 001)',
    `ispb`       CHAR(8)      NULL COMMENT 'Identificador padrao bancario',
    `name`       VARCHAR(120) NOT NULL COMMENT 'Nome da instituicao (BCB)',
    `full_name`  VARCHAR(160) NULL COMMENT 'Nome completo/fantasia',
    `aliases`    VARCHAR(200) NULL COMMENT 'Marcas/nomes populares (nubank, itau, c6...)',
    `logo_url`   VARCHAR(255) NULL COMMENT 'Logotipo (opcional, CDN publica)',
    `active`     TINYINT(1)   NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_banks_compe` (`compe`),
    UNIQUE KEY `uq_banks_ispb` (`ispb`),
    KEY `idx_banks_name` (`name`),
    KEY `idx_banks_full` (`full_name`),
    KEY `idx_banks_aliases` (`aliases`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Bancos brasileiros com codigo COMPE para autocomplete';
SET @sql := (SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `accounts` ADD COLUMN `bank_code` CHAR(3) NULL AFTER `bank_name`',
        'DO 0')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'bank_code');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql := (SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `accounts` ADD INDEX `idx_accounts_bank` (`bank_code`)',
        'DO 0')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND INDEX_NAME = 'idx_accounts_bank');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
INSERT INTO `banks` (`compe`, `ispb`, `name`, `full_name`, `aliases`, `logo_url`) VALUES
('000', '60934221', 'Câmbio B3', 'Câmara de Câmbio B3', NULL, NULL),
('001', '00000000', 'BCO DO BRASIL S.A.', 'Banco do Brasil S.A.', 'Banco do Brasil | BB', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/00000000.svg'),
('003', '04902979', 'BCO DA AMAZONIA S.A.', 'BANCO DA AMAZONIA S.A.', 'Banco da Amazônia | BASA', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/04902979.svg'),
('004', '07237373', 'BCO DO NORDESTE DO BRASIL S.A.', 'Banco do Nordeste do Brasil S.A.', 'Banco do Nordeste | BNB', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/07237373.svg'),
('007', '33657248', 'BNDES', 'BANCO NACIONAL DE DESENVOLVIMENTO ECONOMICO E SOCIAL', NULL, NULL),
('009', '00394460', 'STN', 'Secretaria do Tesouro Nacional - STN', NULL, NULL),
('010', '81723108', 'CREDICOAMO', 'CREDICOAMO CREDITO RURAL COOPERATIVA', NULL, NULL),
('011', '61809182', 'UBS (BRASIL) CORRETORA DE VALORES S.A.', 'UBS (BRASIL) CORRETORA DE VALORES S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/61809182.png'),
('012', '04866275', 'BANCO INBURSA', 'Banco Inbursa S.A.', NULL, NULL),
('014', '09274232', 'STATE STREET BR S.A. BCO COMERCIAL', 'STATE STREET BRASIL S.A. - BANCO COMERCIAL', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/09274232.png'),
('015', '02819125', 'UBS BB CCTVM S.A.', 'UBS BB CORRETORA DE CÂMBIO, TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/02819125.png'),
('016', '04715685', 'CCM DESP TRÂNS SC E RS', 'COOPERATIVA DE CRÉDITO MÚTUO DOS DESPACHANTES DE TRÂNSITO DE SANTA CATARINA E RIO GRANDE DO SUL - SICOOB CREDITRAN', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/04891850.svg'),
('017', '42272526', 'BNY MELLON BCO S.A.', 'BNY Mellon Banco S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/42272526.png'),
('018', '57839805', 'BCO TRICURY S.A.', 'Banco Tricury S.A.', NULL, NULL),
('021', '28127603', 'BCO BANESTES S.A.', 'BANESTES S.A. BANCO DO ESTADO DO ESPIRITO SANTO', 'Banestes', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/28127603.svg'),
('023', '53720128', 'CONTA SIMPLES SCD S.A.', 'CONTA SIMPLES SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('024', '10866788', 'BCO BANDEPE S.A.', 'Banco Bandepe S.A.', NULL, NULL),
('025', '03323840', 'BCO ALFA S.A.', 'Banco Alfa S.A.', NULL, NULL),
('033', '90400888', 'BCO SANTANDER (BRASIL) S.A.', 'BANCO SANTANDER (BRASIL) S.A.', 'Santander', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/90400888.svg'),
('036', '06271464', 'BCO BBI S.A.', 'Banco Bradesco BBI S.A.', 'Bradesco BBI', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/06271464.svg'),
('037', '04913711', 'BCO DO EST. DO PA S.A.', 'Banco do Estado do Pará S.A.', 'Banpará', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/04913711.svg'),
('040', '03609817', 'BCO CARGILL S.A.', 'Banco Cargill S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/03609817.png'),
('041', '92702067', 'BCO DO ESTADO DO RS S.A.', 'Banco do Estado do Rio Grande do Sul S.A.', 'Banrisul', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/92702067.svg'),
('047', '13009717', 'BCO DO EST. DE SE S.A.', 'Banco do Estado de Sergipe S.A.', 'Banese', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/13009717.svg'),
('060', '04913129', 'CONFIDENCE CC S.A.', 'CONFIDENCE SOCIEDADE CORRETORA DE CAMBIO S.A.', NULL, NULL),
('063', '04184779', 'BANCO BRADESCARD', 'Banco Bradescard S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/04184779.svg'),
('064', '04332281', 'GOLDMAN SACHS DO BRASIL BM S.A', 'GOLDMAN SACHS DO BRASIL BANCO MULTIPLO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/04332281.png'),
('065', '48795256', 'BCO ANDBANK S.A.', 'Banco AndBank (Brasil) S.A.', NULL, NULL),
('066', '02801938', 'BCO MORGAN STANLEY S.A.', 'BANCO MORGAN STANLEY S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/02801938.png'),
('069', '61033106', 'BCO CREFISA S.A.', 'Banco Crefisa S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/61033106.svg'),
('070', '00000208', 'BRB - BCO DE BRASILIA S.A.', 'BRB - BANCO DE BRASILIA S.A.', 'BRB | Banco de Brasília', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/00000208.svg'),
('074', '03017677', 'BCO. J.SAFRA S.A.', 'Banco J. Safra S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/03017677.svg'),
('075', '03532415', 'BANCO ABN AMRO CLEARING S.A.', 'BANCO ABN AMRO CLEARING S.A.', NULL, NULL),
('076', '07656500', 'BCO KDB BRASIL S.A.', 'Banco KDB do Brasil S.A.', NULL, NULL),
('077', '00416968', 'BANCO INTER', 'Banco Inter S.A.', 'Inter | Banco Inter | Intermedium', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/00416968.svg'),
('078', '34111187', 'HAITONG BI DO BRASIL S.A.', 'Haitong Banco de Investimento do Brasil S.A.', NULL, NULL),
('079', '09516419', 'PICPAY BANK - BANCO MÚLTIPLO S.A', 'PICPAY BANK - BANCO MÚLTIPLO S.A', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/09516419.svg'),
('080', '73622748', 'BT CC LTDA.', 'BT CORRETORA DE CÂMBIO LTDA.', NULL, NULL),
('081', '10264663', 'BANCOSEGURO S.A.', 'BancoSeguro S.A.', NULL, NULL),
('082', '07679404', 'BANCO TOPÁZIO S.A.', 'BANCO TOPÁZIO S.A.', NULL, NULL),
('083', '10690848', 'BCO DA CHINA BRASIL S.A.', 'Banco da China Brasil S.A.', NULL, NULL),
('084', '02398976', 'SISPRIME DO BRASIL - COOP', 'SISPRIME DO BRASIL - COOPERATIVA DE CRÉDITO', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/02398976.svg'),
('085', '05463212', 'COOPCENTRAL AILOS', 'Cooperativa Central de Crédito - Ailos', 'Ailos | Cecred', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/05463212.svg'),
('089', '62109566', 'CREDISAN CC', 'CREDISAN COOPERATIVA DE CRÉDITO', NULL, NULL),
('093', '07945233', 'POLOCRED SCMEPP LTDA.', 'PÓLOCRED   SOCIEDADE DE CRÉDITO AO MICROEMPREENDEDOR E À EMPRESA DE PEQUENO PORTE LTDA.', NULL, NULL),
('094', '11758741', 'BANCO FINAXIS', 'Banco Finaxis S.A.', 'Finaxis', NULL),
('095', '11703662', 'BANCO TRAVELEX S.A.', 'BANCO TRAVELEX S.A.', NULL, NULL),
('096', '00997185', 'BCO B3 S.A.', 'Banco B3 S.A.', NULL, NULL),
('097', '04632856', 'CREDISIS - CENTRAL DE COOPERATIVAS DE CRÉDITO', 'CREDISIS - CENTRAL DE COOPERATIVAS DE CRÉDITO', 'Credisis', NULL),
('099', '03046391', 'UNIPRIME COOPCENTRAL LTDA.', 'UNIPRIME CENTRAL NACIONAL - CENTRAL NACIONAL DE COOPERATIVA DE CREDITO', NULL, NULL),
('100', '00806535', 'PLANNER CV S.A.', 'Planner Corretora de Valores S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/00806535.png'),
('101', '62287735', 'WARREN RENA DTVM', 'WARREN RENA DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/62287735.png'),
('102', '02332886', 'XP INVESTIMENTOS CCTVM S/A', 'XP INVESTIMENTOS CORRETORA DE CÂMBIO,TÍTULOS E VALORES MOBILIÁRIOS S/A', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/02332886.svg'),
('104', '00360305', 'CAIXA ECONOMICA FEDERAL', 'CAIXA ECONOMICA FEDERAL', 'Caixa | Caixa Econômica Federal | CEF | Caixa Econômica', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/00360305.svg'),
('105', '07652226', 'LECCA CFI S.A.', 'Lecca Crédito, Financiamento e Investimento S/A', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/07652226.png'),
('107', '15114366', 'BCO BOCOM BBM S.A.', 'Banco Bocom BBM S.A.', NULL, NULL),
('111', '36113876', 'OLIVEIRA TRUST DTVM S.A.', 'OLIVEIRA TRUST DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIARIOS S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/36113876.png'),
('113', '61723847', 'NEON CTVM S.A.', 'NEON CORRETORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/61723847.svg'),
('119', '13720915', 'BCO WESTERN UNION', 'Banco Western Union do Brasil S.A.', NULL, NULL),
('120', '33603457', 'BCO RODOBENS S.A.', 'BANCO RODOBENS S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/33603457.png'),
('121', '10664513', 'BCO AGIBANK S.A.', 'Banco Agibank S.A.', 'Agibank | Agi', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/10664513.svg'),
('122', '33147315', 'BCO BRADESCO BERJ S.A.', 'Banco Bradesco BERJ S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/33147315.svg'),
('124', '15357060', 'BCO WOORI BANK DO BRASIL S.A.', 'Banco Woori Bank do Brasil S.A.', NULL, NULL),
('125', '45246410', 'BANCO GENIAL', 'BANCO GENIAL S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/45246410.svg'),
('126', '13220493', 'BR PARTNERS BI', 'BR Partners Banco de Investimento S.A.', NULL, NULL),
('127', '09512542', 'CODEPE CVC S.A.', 'Codepe Corretora de Valores e Câmbio S.A.', NULL, NULL),
('128', '19307785', 'BRAZA BANK S.A. BCO DE CÂMBIO', 'BRAZA BANK S.A. BANCO DE CÂMBIO', NULL, NULL),
('129', '18520834', 'UBS BB BI S.A.', 'UBS BB BANCO DE INVESTIMENTO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/18520834.png'),
('130', '09313766', 'CARUANA SCFI', 'CARUANA S.A. - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('131', '61747085', 'TULLETT PREBON BRASIL CVC LTDA', 'TULLETT PREBON BRASIL CORRETORA DE VALORES E CÂMBIO LTDA', NULL, NULL),
('132', '17453575', 'ICBC DO BRASIL BM S.A.', 'ICBC do Brasil Banco Múltiplo S.A.', NULL, NULL),
('133', '10398952', 'CRESOL CONFEDERAÇÃO', 'CONFEDERAÇÃO NACIONAL DAS COOPERATIVAS CENTRAIS DE CRÉDITO E ECONOMIA FAMILIAR E SOLIDÁRIA - CRESOL CONFEDERAÇÃO', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/10398952.svg'),
('134', '33862244', 'BGC LIQUIDEZ DTVM LTDA', 'BGC LIQUIDEZ DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA', NULL, NULL),
('136', '00315557', 'UNICRED DO BRASIL', 'COOPERATIVA CENTRAL DE CRÉDITO UNICRED DO BRASIL - UNICRED DO BRASIL', 'Unicred', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/00315557.svg'),
('138', '10853017', 'GET MONEY CC LTDA.', 'GET MONEY SOCIEDADE CORRETORA DE CÂMBIO S.A.', NULL, NULL),
('139', '55230916', 'INTESA SANPAOLO BRASIL S.A. BM', 'Intesa Sanpaolo Brasil S.A. - Banco Múltiplo', NULL, NULL),
('140', '62169875', 'NU INVESTIMENTOS S.A. - CTVM', 'NU INVESTIMENTOS S.A. - CORRETORA DE TÍTULOS E VALORES MOBILIÁRIOS', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/62169875.svg'),
('141', '09526594', 'MASTER BI S.A. - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'BANCO MASTER DE INVESTIMENTO S.A. - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('142', '16944141', 'BROKER BRASIL CC LTDA.', 'Broker Brasil Corretora de Câmbio Ltda.', NULL, NULL),
('143', '02992317', 'INTEX BANK BCO DE CÂMBIO S.A.', 'INTEX BANK BANCO DE CÂMBIO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/02992317.png'),
('144', '13059145', 'EBURY BCO DE CÂMBIO S.A.', 'EBURY BANCO DE CÂMBIO S.A.', NULL, NULL),
('145', '50579044', 'LEVYCAM CCV LTDA', 'LEVYCAM - CORRETORA DE CAMBIO E VALORES LTDA.', NULL, NULL),
('146', '24074692', 'GUITTA CC LTDA', 'GUITTA CORRETORA DE CAMBIO LTDA.', NULL, NULL),
('149', '15581638', 'FACTA S.A. CFI', 'Facta Financeira S.A. - Crédito Financiamento e Investimento', NULL, NULL),
('157', '09105360', 'ICAP DO BRASIL CTVM LTDA.', 'ICAP do Brasil Corretora de Títulos e Valores Mobiliários Ltda.', NULL, NULL),
('159', '05442029', 'CASA CREDITO S.A. SCM', 'Casa do Crédito S.A. Sociedade de Crédito ao Microempreendedor', NULL, NULL),
('173', '13486793', 'APEX GROUP DTVM', 'APEX GROUP DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, NULL),
('174', '43180355', 'PEFISA S.A. - C.F.I.', 'PEFISA S.A. - CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/43180355.svg'),
('180', '02685483', 'CM CAPITAL MARKETS CCTVM LTDA', 'CM CAPITAL MARKETS CORRETORA DE CÂMBIO, TÍTULOS E VALORES MOBILIÁRIOS LTDA', NULL, NULL),
('183', '09210106', 'SOCRED SA - SCMEPP', 'SOCRED S.A. - SOCIEDADE DE CRÉDITO AO MICROEMPREENDEDOR E À EMPRESA DE PEQUENO PORTE', NULL, NULL),
('188', '33775974', 'ATIVA S.A. INVESTIMENTOS CCTVM', 'ATIVA INVESTIMENTOS S.A. CORRETORA DE TÍTULOS, CÂMBIO E VALORES', NULL, NULL),
('190', '03973814', 'SERVICOOP', 'SERVICOOP - COOPERATIVA DE CRÉDITO DOS SERVIDORES PÚBLICOS ESTADUAIS E MUNICIPAIS DO RIO GRANDE DO SUL', NULL, NULL),
('191', '04257795', 'NOVA FUTURA CTVM LTDA.', 'Nova Futura Corretora de Títulos e Valores Mobiliários Ltda.', NULL, NULL),
('194', '20155248', 'UNIDA DTVM LTDA', 'UNIDA DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA.', NULL, NULL),
('195', '07799277', 'VALOR S/A SCFI', 'VALOR S/A SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('196', '32648370', 'FAIR SOCIEDADE CC', 'FAIR SOCIEDADE CORRETORA DE CÂMBIO S.A.', NULL, NULL),
('197', '16501555', 'STONE IP S.A.', 'STONE INSTITUIÇÃO DE PAGAMENTO S.A.', 'Stone | Stone Pagamentos', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/16501555.svg'),
('208', '30306294', 'BANCO BTG PACTUAL S.A.', 'Banco BTG Pactual S.A.', 'BTG | BTG Pactual', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/30306294.svg'),
('212', '92894922', 'BANCO ORIGINAL', 'Banco Original S.A.', 'Original | Banco Original', NULL),
('213', '54403563', 'BCO ARBI S.A.', 'Banco Arbi S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/54403563.svg')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `full_name` = VALUES(`full_name`), `aliases` = VALUES(`aliases`), `logo_url` = VALUES(`logo_url`), `active` = 1;
INSERT INTO `banks` (`compe`, `ispb`, `name`, `full_name`, `aliases`, `logo_url`) VALUES
('217', '91884981', 'BANCO JOHN DEERE S.A.', 'Banco John Deere S.A.', NULL, NULL),
('218', '71027866', 'BCO BS2 S.A.', 'Banco BS2 S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/71027866.png'),
('222', '75647891', 'BCO CRÉDIT AGRICOLE BR S.A.', 'BANCO CRÉDIT AGRICOLE BRASIL S.A.', NULL, NULL),
('224', '58616418', 'BCO FIBRA S.A.', 'Banco Fibra S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/58616418.png'),
('233', '62421979', 'BANCO BMG SOLUÇÕES FINANCEIRAS S.A.', 'BANCO BMG SOLUÇÕES FINANCEIRAS S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/62421979.svg'),
('237', '60746948', 'BCO BRADESCO S.A.', 'Banco Bradesco S.A.', 'Bradesco | Next | Next Bank', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/60746948.svg'),
('241', '31597552', 'BCO CLASSICO S.A.', 'BANCO CLASSICO S.A.', NULL, NULL),
('243', '33923798', 'BANCO MASTER - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'BANCO MASTER S/A - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('246', '28195667', 'BCO ABC BRASIL S.A.', 'Banco ABC Brasil S.A.', 'ABC Brasil', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/28195667.svg'),
('249', '61182408', 'BANCO INVESTCRED UNIBANCO S.A.', 'Banco Investcred Unibanco S.A.', NULL, NULL),
('250', '50585090', 'BANCO BMG CONSIGNADO S.A.', 'BANCO BMG CONSIGNADO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/50585090.svg'),
('254', '14388334', 'PARANA BCO S.A.', 'PARANÁ BANCO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/14388334.png'),
('259', '08609934', 'MONEYCORP BCO DE CÂMBIO S.A.', 'MONEYCORP BANCO DE CÂMBIO S.A.', NULL, NULL),
('260', '18236120', 'NU PAGAMENTOS - IP', 'NU PAGAMENTOS S.A. - INSTITUIÇÃO DE PAGAMENTO', 'Nubank | Nu | Nu Pagamentos | NuBank | Nubank PJ', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/18236120.svg'),
('265', '33644196', 'BCO FATOR S.A.', 'Banco Fator S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/33644196.png'),
('266', '33132044', 'BCO CEDULA S.A.', 'BANCO CEDULA S.A.', NULL, NULL),
('268', '14511781', 'BARI CIA HIPOTECÁRIA', 'BARI COMPANHIA HIPOTECÁRIA', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/14511781.png'),
('269', '53518684', 'BCO HSBC S.A.', 'BANCO HSBC S.A.', NULL, NULL),
('271', '27842177', 'BPY CCTVM S.A.', 'BPY CORRETORA DE CÂMBIO, TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, NULL),
('272', '00250699', 'AGK CC S.A.', 'AGK CORRETORA DE CAMBIO S.A.', NULL, NULL),
('273', '08253539', 'COOP SULCREDI AMPLEA', 'COOPERATIVA DE CREDITO SULCREDI AMPLEA', NULL, NULL),
('274', '11581339', 'BMP SCMEPP LTDA', 'BMP SOCIEDADE DE CRÉDITO AO MICROEMPREENDEDOR E A EMPRESA DE PEQUENO PORTE LTDA.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/11581339.svg'),
('276', '11970623', 'BCO SENFF S.A.', 'BANCO SENFF S.A.', NULL, NULL),
('280', '23862762', 'WILL FINANCEIRA S.A.CFI - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'WILL FINANCEIRA S.A. CRÉDITO, FINANCIAMENTO E INVESTIMENTO - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('281', '76461557', 'CCR COOPAVEL', 'Cooperativa de Crédito Rural Coopavel', NULL, NULL),
('283', '89960090', 'RB INVESTIMENTOS DTVM LTDA.', 'RB INVESTIMENTOS DISTRIBUIDORA DE TITULOS E VALORES MOBILIARIOS LIMITADA', NULL, NULL),
('288', '62237649', 'CAROL DTVM LTDA.', 'CAROL DISTRIBUIDORA DE TITULOS E VALORES MOBILIARIOS LTDA.', NULL, NULL),
('289', '94968518', 'EFX CC LTDA.', 'EFX CORRETORA DE CÂMBIO LTDA.', NULL, NULL),
('290', '08561701', 'PAGSEGURO INTERNET IP S.A.', 'PAGSEGURO INTERNET INSTITUIÇÃO DE PAGAMENTO S.A.', 'PagBank | PagSeguro', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/08561701.svg'),
('292', '28650236', 'GALAPAGOS DTVM S.A.', 'GALAPAGOS CAPITAL DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/28650236.png'),
('293', '71590442', 'LASTRO RDV DTVM LTDA', 'Lastro RDV Distribuidora de Títulos e Valores Mobiliários Ltda.', NULL, NULL),
('296', '04062902', 'OZ CÂMBIO', 'OZ SOCIEDADE CORRETORA DE CÂMBIO S.A.', NULL, NULL),
('298', '17772370', 'VIPS CC S.A.', 'VIPS CORRETORA DE CÂMBIO S.A.', NULL, NULL),
('299', '04814563', 'BCO AFINZ S.A. - BM', 'BANCO AFINZ S.A. - BANCO MÚLTIPLO', 'Afinz', NULL),
('300', '33042151', 'BCO LA NACION ARGENTINA', 'Banco de la Nacion Argentina', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/33042151.svg'),
('301', '13370835', 'DOCK IP S.A.', 'DOCK INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/13370835.svg'),
('305', '40353377', 'FOURTRADE COR. DE CAMBIO LTDA', 'FOURTRADE CORRETORA DE CÂMBIO LTDA.', NULL, NULL),
('307', '03751794', 'TERRA INVESTIMENTOS DTVM', 'Terra Investimentos Distribuidora de Títulos e Valores Mobiliários Ltda.', NULL, NULL),
('310', '22610500', 'VORTX DTVM LTDA.', 'VORTX DISTRIBUIDORA DE TITULOS E VALORES MOBILIARIOS LTDA.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/22610500.png'),
('312', '07693858', 'HSCM SCMEPP LTDA.', 'HSCM - SOCIEDADE DE CRÉDITO AO MICROEMPREENDEDOR E À EMPRESA DE PEQUENO PORTE LTDA.', NULL, NULL),
('318', '61186680', 'BCO BMG S.A.', 'Banco BMG S.A.', 'BMG', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/61186680.svg'),
('319', '11495073', 'OM DTVM LTDA', 'OM DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA', NULL, NULL),
('320', '07450604', 'BOC BRASIL', 'BANK OF CHINA (BRASIL) BANCO MÚLTIPLO S/A', NULL, NULL),
('321', '18188384', 'CREFAZ SCMEPP SA', 'CREFAZ SOCIEDADE DE CRÉDITO AO MICROEMPREENDEDOR E A EMPRESA DE PEQUENO PORTE S.A.', NULL, NULL),
('322', '01073966', 'CCR DE ABELARDO LUZ', 'Cooperativa de Crédito Rural de Abelardo Luz - Sulcredi/Crediluz', NULL, NULL),
('323', '10573521', 'MERCADO PAGO IP LTDA.', 'MERCADO PAGO INSTITUIÇÃO DE PAGAMENTO LTDA.', 'Mercado Pago | Mercado Livre', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/10573521.svg'),
('324', '21332862', 'CARTOS SCD S.A.', 'CARTOS SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('326', '03311443', 'MEUTUDO SCFI', 'MEUTUDO S.A - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/03311443.svg'),
('329', '32402502', 'QI SCD S.A.', 'QI Sociedade de Crédito Direto S.A.', 'QI | Qi Tech', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/32402502.svg'),
('330', '00556603', 'BANCO BARI S.A.', 'BANCO BARI DE INVESTIMENTOS E FINANCIAMENTOS S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/00556603.png'),
('331', '13673855', 'OSLO CAPITAL DTVM SA', 'OSLO CAPITAL DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A', NULL, NULL),
('332', '13140088', 'ACESSO SOLUÇÕES DE PAGAMENTO S.A. - INSTITUIÇÃO DE PAGAMENTO', 'ACESSO SOLUÇÕES DE PAGAMENTO S.A. - INSTITUIÇÃO DE PAGAMENTO', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/13140088.svg'),
('334', '15124464', 'BANCO BESA S.A.', 'BANCO BESA S.A.', NULL, NULL),
('335', '27098060', 'BANCO DIGIO', 'Banco Digio S.A.', 'Digio', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/27098060.svg'),
('336', '31872495', 'BCO C6 S.A.', 'Banco C6 S.A.', 'C6 | C6 Bank | C6 Pay', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/31872495.svg'),
('341', '60701190', 'ITAÚ UNIBANCO S.A.', 'ITAÚ UNIBANCO S.A.', 'Itaú Unibanco | Itaú | Itau', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/60701190.svg'),
('342', '32997490', 'CREDITAS SCD', 'Creditas Sociedade de Crédito Direto S.A.', NULL, NULL),
('348', '33264668', 'BCO XP S.A.', 'Banco XP S.A.', 'XP | XP Investimentos', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/33264668.svg'),
('349', '27214112', 'AL5 S.A. SCFI', 'AL5 S.A. SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('350', '01330387', 'COOPERATIVA DE CRÉDITO POPULAR DO BRASIL', 'COOPERATIVA DE CRÉDITO POPULAR DO BRASIL - CREHNOR', NULL, NULL),
('352', '29162769', 'SANTANDER CTVM S.A.', 'SANTANDER CORRETORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/29162769.svg'),
('355', '34335592', 'ÓTIMO SCD S.A.', 'ÓTIMO SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('358', '09464032', 'MIDWAY S.A. - SCFI', 'MIDWAY S.A. - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/09464032.svg'),
('359', '05351887', 'ZEMA CFI S/A', 'ZEMA CRÉDITO, FINANCIAMENTO E INVESTIMENTO S/A', NULL, NULL),
('360', '02276653', 'TRINUS CAPITAL DTVM', 'TRINUS CAPITAL DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, NULL),
('362', '01027058', 'CIELO IP S.A.', 'CIELO S.A. - INSTITUIÇÃO DE PAGAMENTO', 'Cielo', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/01027058.svg'),
('363', '62285390', 'QI CTVM S.A.', 'QI CORRETORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/62285390.svg'),
('364', '09089356', 'EFÍ S.A. - IP', 'EFÍ S.A. - INSTITUIÇÃO DE PAGAMENTO', 'Efí | Gerencianet', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/09089356.svg'),
('365', '68757681', 'BINANCE BRASIL', 'BINANCE BRASIL CORRETORA DE CÂMBIO E VALORES MOBILIÁRIOS S.A.', 'Binance', NULL),
('366', '61533584', 'BCO SOCIETE GENERALE BRASIL', 'BANCO SOCIETE GENERALE BRASIL S.A.', NULL, NULL),
('368', '08357240', 'BCO CSF S.A.', 'Banco CSF S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/08357240.svg'),
('370', '61088183', 'BCO MIZUHO S.A.', 'Banco Mizuho do Brasil S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/61088183.png'),
('373', '35977097', 'UP.P SEP S.A.', 'UP.P SOCIEDADE DE EMPRÉSTIMO ENTRE PESSOAS S.A.', NULL, NULL),
('374', '27351731', 'REALIZE SCFI S.A.', 'REALIZE SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/27351731.svg'),
('376', '33172537', 'BCO J.P. MORGAN S.A.', 'BANCO J.P. MORGAN S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/33172537.png'),
('377', '17826860', 'BMS SCD S.A.', 'BMS SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('378', '01852137', 'BCO BRASILEIRO DE CRÉDITO S.A.', 'BANCO BRASILEIRO DE CRÉDITO SOCIEDADE ANÔNIMA', NULL, NULL),
('379', '01658426', 'COOP COOPERFORTE LTDA.', 'COOPERFORTE COOPERATIVA DE CRÉDITO E INVESTIMENTOS LTDA', 'Cooperforte', NULL),
('380', '22896431', 'PICPAY', 'PICPAY INSTITUIçãO DE PAGAMENTO S.A.', 'PicPay | Pic Pay', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/22896431.svg'),
('381', '60814191', 'BCO MERCEDES-BENZ S.A.', 'BANCO MERCEDES-BENZ DO BRASIL S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/60814191.png'),
('382', '04307598', 'FIDUCIA SCMEPP LTDA', 'FIDÚCIA SOCIEDADE DE CRÉDITO AO MICROEMPREENDEDOR E À EMPRESA DE PEQUENO PORTE LIMITADA.', 'Fidúcia', NULL),
('383', '21018182', 'EBANX IP LTDA.', 'EBANX INSTITUICAO DE PAGAMENTOS LTDA.', 'EBANX', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/21018182.svg'),
('384', '11165756', 'GLOBAL SCM LTDA', 'GLOBAL FINANÇAS SOCIEDADE DE CRÉDITO AO MICROEMPREENDEDOR E À EMPRESA DE PEQUENO PORTE LTDA.', NULL, NULL),
('385', '03844699', 'CECM DOS TRAB.PORT. DA G.VITOR', 'COOPERATIVA DE ECONOMIA E CREDITO MUTUO DOS TRABALHADORES PORTUARIOS DA GRANDE VITORIA - CREDESTIVA.', NULL, NULL),
('386', '30680829', 'NU FINANCEIRA S.A. CFI', 'NU FINANCEIRA S.A. - Sociedade de Crédito, Financiamento e Investimento', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/30680829.svg'),
('389', '17184037', 'BCO MERCANTIL DO BRASIL S.A.', 'Banco Mercantil do Brasil S.A.', 'Mercantil', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/17184037.svg'),
('390', '59274605', 'BCO GM S.A.', 'BANCO GM S.A.', NULL, NULL),
('391', '08240446', 'CCR DE IBIAM', 'COOPERATIVA DE CREDITO RURAL DE IBIAM - SULCREDI/IBIAM', NULL, NULL),
('393', '59109165', 'BCO VOLKSWAGEN S.A', 'Banco Volkswagen S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/59109165.png'),
('394', '07207996', 'BCO BRADESCO FINANC. S.A.', 'Banco Bradesco Financiamentos S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/07207996.png'),
('395', '08673569', 'F D GOLD DTVM LTDA', 'F.D''GOLD - DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA.', NULL, NULL),
('396', '13884775', 'MAGALUPAY', 'MAGALUPAY INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/13884775.svg'),
('397', '34088029', 'LISTO SCD S.A.', 'LISTO SOCIEDADE DE CREDITO DIRETO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/34088029.svg'),
('398', '31749596', 'IDEAL CTVM S.A.', 'IDEAL CORRETORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, NULL),
('399', '01701201', 'Kirton Bank', 'Kirton Bank S.A. - Banco Múltiplo', NULL, NULL),
('400', '05491616', 'COOP CREDITAG - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'COOPERATIVA DE CRÉDITO, POUPANÇA E SERVIÇOS FINANCEIROS - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('401', '15111975', 'IUGU IP S.A.', 'IUGU INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/15111975.svg'),
('402', '36947229', 'COBUCCIO S.A. SCFI', 'COBUCCIO S/A - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTOS', NULL, NULL),
('403', '37880206', 'CORA SCFI', 'CORA SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO S.A.', 'Cora', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/37880206.svg'),
('404', '37241230', 'SUMUP SCFI S.A', 'SUMUP SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO S.A.', 'SumUp', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/37241230.svg')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `full_name` = VALUES(`full_name`), `aliases` = VALUES(`aliases`), `logo_url` = VALUES(`logo_url`), `active` = 1;
INSERT INTO `banks` (`compe`, `ispb`, `name`, `full_name`, `aliases`, `logo_url`) VALUES
('406', '37715993', 'ACCREDITO SCD S.A.', 'ACCREDITO - SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/37715993.svg'),
('407', '00329598', 'SEFER INVESTIMENTOS DTVM LTDA - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'SEFER INVESTIMENTOS DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/00329598.svg'),
('408', '36586946', 'BONUSPAGO SCD S.A.', 'BONUSPAGO SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('410', '05684234', 'PLANNER SOCIEDADE DE CRÉDITO DIRETO', 'PLANNER SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('411', '05192316', 'VIA CERTA FINANCIADORA S.A. - CFI', 'Via Certa Financiadora S.A. - Crédito, Financiamento e Investimentos', NULL, NULL),
('412', '15173776', 'SOCIAL BANK S/A', 'SOCIAL BANK BANCO MÚLTIPLO S/A', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/15173776.png'),
('413', '01858774', 'BCO BV S.A.', 'BANCO BV S.A.', 'BV | Banco BV | Votorantim', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/01858774.svg'),
('414', '37526080', 'LEND SCD S.A.', 'LEND SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('415', '17157777', 'BCO NACIONAL', 'BANCO NACIONAL S.A.', NULL, NULL),
('416', '19324634', 'LAMARA SCD S.A.', 'LAMARA SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('418', '37414009', 'ZIPDIN SCD S.A.', 'ZIPDIN SOLUÇÕES DIGITAIS SOCIEDADE DE CRÉDITO DIRETO S/A', NULL, NULL),
('419', '38129006', 'NUMBRS SCD S.A.', 'NUMBRS SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('421', '39343350', 'CC LAR CREDI', 'LAR COOPERATIVA DE CRÉDITO - LAR CREDI', NULL, NULL),
('422', '58160789', 'BCO SAFRA S.A.', 'Banco Safra S.A.', 'Safra', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/58160789.svg'),
('423', '00460065', 'COLUNA S.A. DTVM', 'COLUNA S/A DISTRIBUIDORA DE TITULOS E VALORES MOBILIÁRIOS', NULL, NULL),
('425', '03881423', 'SOCINAL S.A. CFI', 'SOCINAL S.A. - CRÉDITO, FINANCIAMENTO E INVESTIMENTO', 'Socinal', NULL),
('426', '11285104', 'NEON FINANCEIRA - SCFI S.A.', 'NEON FINANCEIRA - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO S.A', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/11285104.svg'),
('427', '27302181', 'CRED.UFES', 'COOPERATIVA DE CRÉDITO DOS SERVIDORES DA UNIVERSIDADE FEDERAL DO ESPIRITO SANTO', NULL, NULL),
('428', '39664698', 'CREDSYSTEM SCD S.A.', 'CREDSYSTEM SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/39664698.svg'),
('430', '00204963', 'CCR SEARA', 'COOPERATIVA DE CREDITO RURAL SEARA - CREDISEARA', NULL, NULL),
('433', '44077014', 'BR-CAPITAL DTVM S.A.', 'BR-CAPITAL DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, NULL),
('435', '38224857', 'DELFINANCE SCD S.A.', 'DELFINANCE SOCIEDADE DE CREDITO DIRETO S.A.', NULL, NULL),
('438', '67030395', 'TRUSTEE DTVM LTDA. - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'TRUSTEE DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA. - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('439', '16695922', 'ID CTVM', 'ID CORRETORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, NULL),
('440', '82096447', 'COOP CREDI&GENTE', 'CREDI&GENTE - COOPERATIVA DE CRÉDITO E INVESTIMENTOS', NULL, NULL),
('443', '39416705', 'OCTA SCD S.A. - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'OCTA SOCIEDADE DE CRÉDITO DIRETO S.A. - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('444', '40654622', 'TRINUS SCD S.A.', 'TRINUS SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('445', '35551187', 'PLANTAE CFI', 'PLANTAE S.A. - CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('447', '12392983', 'MIRAE ASSET (BRASIL) CCTVM LTDA.', 'MIRAE ASSET (BRASIL) CORRETORA DE CÂMBIO, TÍTULOS  E VALORES MOBILIÁRIOS LTDA.', NULL, NULL),
('448', '39669186', 'HEMERA DTVM LTDA.', 'HEMERA DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA.', NULL, NULL),
('449', '37555231', 'DM', 'DM SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('450', '13203354', 'FITS IP', 'FITS INSTITUIÇÃO DE PAGAMENTO S.A.', 'Fits', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/13203354.svg'),
('451', '40475846', 'J17 - SCD S/A', 'J17 - SOCIEDADE DE CRÉDITO DIRETO S/A', NULL, NULL),
('452', '39676772', 'CREDIFIT SCD S.A.', 'CREDIFIT SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('454', '41592532', 'MÉRITO DTVM LTDA.', 'MÉRITO DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA.', NULL, NULL),
('456', '60498557', 'BCO MUFG BRASIL S.A.', 'Banco MUFG Brasil S.A.', NULL, NULL),
('457', '39587424', 'UY3 SCD S/A', 'UY3 SOCIEDADE DE CRÉDITO DIRETO S/A', NULL, NULL),
('458', '07253654', 'HEDGE INVESTMENTS DTVM LTDA.', 'HEDGE INVESTMENTS DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA.', NULL, NULL),
('460', '42047025', 'UNAVANTI SCD S/A', 'UNAVANTI SOCIEDADE DE CRÉDITO DIRETO S/A', NULL, NULL),
('461', '19540550', 'ASAAS IP S.A.', 'ASAAS GESTÃO FINANCEIRA INSTITUIÇÃO DE PAGAMENTO S.A.', 'Asaas', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/19540550.svg'),
('462', '39908427', 'STARK SCD S.A.', 'STARK SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('463', '40434681', 'AZUMI DTVM', 'AZUMI DISTRIBUIDORA DE TíTULOS E VALORES MOBILIáRIOS LTDA.', NULL, NULL),
('464', '60518222', 'BCO SUMITOMO MITSUI BRASIL S.A.', 'Banco Sumitomo Mitsui Brasileiro S.A.', 'Sumitomo Mitsui | SMBC', NULL),
('465', '40083667', 'CAPITAL CONSIG SCD S.A.', 'CAPITAL CONSIG SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('467', '33886862', 'MASTER S/A CCTVM - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'MASTER S/A CORRETORA DE CÂMBIO, TÍTULOS E VALORES MOBILIÁRIOS - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('468', '04862600', 'PORTOSEG S.A. CFI', 'PORTOSEG S.A. - CREDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('469', '07138049', 'PICPAY INVEST', 'PICPAY INVEST DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/07138049.svg'),
('470', '18394228', 'CDC SCD S.A.', 'CDC SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('473', '33466988', 'BCO CAIXA GERAL BRASIL S.A.', 'Banco Caixa Geral - Brasil S.A.', NULL, NULL),
('475', '10371492', 'BCO YAMAHA MOTOR S.A.', 'Banco Yamaha Motor do Brasil S.A.', NULL, NULL),
('476', '45860531', 'IDEA MAKER IP LTDA', 'IDEA MAKER INSTITUICAO DE PAGAMENTO LTDA', NULL, NULL),
('477', '33042953', 'CITIBANK N.A.', 'Citibank N.A.', 'Citibank | Citi', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/33042953.svg'),
('478', '11760553', 'GAZINCRED S.A. SCFI', 'GAZINCRED S.A. SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('479', '60394079', 'BCO ITAUBANK S.A.', 'Banco ItauBank S.A.', 'ItaúBank', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/60394079.svg'),
('481', '43599047', 'SUPERLÓGICA SCD S.A.', 'SUPERLÓGICA SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('482', '42259084', 'ARTTA SCD', 'ARTTA SOCIEDADE DE CRÉDITO DIRETO S.A', NULL, NULL),
('484', '36864992', 'APEX DTVM', 'APEX DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, NULL),
('487', '62331228', 'DEUTSCHE BANK S.A.BCO ALEMAO', 'DEUTSCHE BANK S.A. - BANCO ALEMAO', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/62331228.png'),
('488', '46518205', 'JPMORGAN CHASE BANK', 'JPMorgan Chase Bank, National Association', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/46518205.png'),
('495', '44189447', 'BCO LA PROVINCIA B AIRES BCE', 'Banco de La Provincia de Buenos Aires', NULL, NULL),
('496', '45283173', 'BBVA BRASIL BI S.A.', 'BBVA BRASIL BANCO DE INVESTIMENTO S.A.', NULL, NULL),
('505', '32062580', 'BCO UBS BRASIL', 'BANCO UBS (BRASIL) S.A.', 'UBS', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/32062580.png'),
('506', '42066258', 'RJI', 'RJI CORRETORA DE TITULOS E VALORES MOBILIARIOS LTDA', NULL, NULL),
('507', '37229413', 'SCFI EFÍ S.A.', 'SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO EFÍ S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/37229413.svg'),
('508', '61384004', 'AVENUE SECURITIES BI S.A.', 'AVENUE SECURITIES BANCO DE INVESTIMENTO S.A.', NULL, NULL),
('509', '13935893', 'CELCOIN IP S.A.', 'CELCOIN INSTITUICAO DE PAGAMENTO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/13935893.svg'),
('510', '39738065', 'FFCRED SCD S.A.', 'FFCRED SOCIEDADE DE CRÉDITO DIRETO S.A..', NULL, NULL),
('511', '44683140', 'MAGNUM SCD', 'MAGNUM SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('512', '36266751', 'FINVEST DTVM', 'FINVEST DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA.', NULL, NULL),
('513', '44728700', 'ATF SCD S.A.', 'ATF SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('514', '73302408', 'EXIM SCC', 'EXIM SOCIEDADE CORRETORA DE CÂMBIO LTDA', NULL, NULL),
('516', '36583700', 'PLACARPAY S.A - SCFI', 'PLACARPAY S.A. - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('517', '03816413', 'PAGUEVELOZ IP LTDA.', 'PAGUEVELOZ INSTITUIÇÃO DE PAGAMENTO LTDA.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/03816413.svg'),
('518', '37679449', 'MERCADO CRÉDITO SCFI S.A.', 'MERCADO CRÉDITO SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/37679449.svg'),
('519', '40768766', 'LIONS TRUST DTVM', 'LIONS TRUST DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA.', NULL, NULL),
('520', '44705774', 'SOMAPAY SCD S.A.', 'SOMAPAY SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('521', '44019481', 'PEAK SEP S.A.', 'PEAK SOCIEDADE DE EMPRÉSTIMO ENTRE PESSOAS S.A.', NULL, NULL),
('522', '47593544', 'RED SCD S.A.', 'RED SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('523', '44292580', 'HR DIGITAL SCD', 'HR DIGITAL - SOCIEDADE DE CRÉDITO DIRETO S/A', NULL, NULL),
('524', '45854066', 'WNT CAPITAL DTVM', 'WNT CAPITAL DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, NULL),
('526', '46026562', 'MONETARIE SCD', 'MONETARIE SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('527', '44478623', 'ATICCA SCD S.A.', 'ATICCA - SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('528', '34829992', 'CBSF DTVM -EM LIQUIDAÇÃO EXTRAJUDICIAL', 'CBSF DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.- EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('529', '17079937', 'PINBANK IP', 'PINBANK BRASIL INSTITUIÇÃO DE PAGAMENTO S.A.', 'PinBank', NULL),
('530', '47873449', 'SER FINANCE SCD S.A.', 'SER FINANCE SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('531', '34337707', 'BMP SCD S.A.', 'BMP SOCIEDADE DE CRÉDITO DIRETO S.A', NULL, NULL),
('532', '45745537', 'FUTURO SCD', 'FUTURO SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('533', '22575466', 'SRM BANK', 'SRM BANK INSTITUIÇÃO DE PAGAMENTO S/A', NULL, NULL),
('534', '00714671', 'EWALLY IP S.A.', 'EWALLY INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/00714671.png'),
('535', '39519944', 'OPEA SCD', 'OPEA SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('536', '20855875', 'NEON PAGAMENTOS S.A. IP', 'NEON PAGAMENTOS S.A. - INSTITUIÇÃO DE PAGAMENTO', 'Neon | Neon Pagamentos', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/20855875.svg'),
('537', '45756448', 'SELECT CREDIT SCMEPP LTDA.', 'SELECT CREDIT SOCIEDADE DE CRÉDITO AO MICROEMPREENDEDOR E À EMPRESA DE PEQUENO PORTE LTDA.', NULL, NULL),
('538', '20251847', 'SUDACRED SCD S.A.', 'SUDACRED SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('539', '00122327', 'SANTINVEST S.A. - CFI', 'SANTINVEST S.A. - CREDITO, FINANCIAMENTO E INVESTIMENTOS', NULL, NULL),
('540', '04849745', 'HBI SCD', 'HBI SOCIEDADE DE CRÉDITO DIRETO S/A.', NULL, NULL),
('541', '00954288', 'FDO GARANTIDOR CRÉDITOS', 'FUNDO GARANTIDOR DE CREDITOS - FGC', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/00954288.svg'),
('542', '18189547', 'CLOUDWALK IP LTDA', 'CLOUDWALK INSTITUIÇÃO DE PAGAMENTO E SERVICOS LTDA', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/18189547.svg'),
('543', '92825397', 'COOPCRECE', 'COOPERATIVA DE ECONOMIA E CRÉDITO MÚTUO DOS ELETRICITÁRIOS E DOS TRABALHADORES DAS EMPRESAS DO SETOR DE ENERGIA - COOPCRECE', NULL, NULL),
('544', '38593706', 'MULTICRED SCD S.A.', 'MULTICRED SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('546', '30980539', 'OKTO IP', 'OKTO INSTITUIÇÃO DE PAGAMENTO S.A.', 'Okto', NULL)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `full_name` = VALUES(`full_name`), `aliases` = VALUES(`aliases`), `logo_url` = VALUES(`logo_url`), `active` = 1;
INSERT INTO `banks` (`compe`, `ispb`, `name`, `full_name`, `aliases`, `logo_url`) VALUES
('547', '45331622', 'BNK DIGITAL SCD S.A.', 'BNK DIGITAL SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('548', '06249129', 'RPW S.A. SCFI', 'RPW S/A SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('550', '32074986', 'BEETELLER IP LTDA.', 'BEETELLER INSTITUIÇÃO DE PAGAMENTO LTDA.', NULL, NULL),
('551', '48967968', 'VERT DTVM LTDA.', 'VERT DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA', NULL, NULL),
('552', '32192325', 'UZZIPAY IP S.A.', 'UZZIPAY INSTITUIÇÃO DE PAGAMENTO S.A.', 'UzziPay', NULL),
('553', '48707451', 'PERCAPITAL SCD S.A.', 'PERCAPITAL SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('554', '28811341', 'BCO STONEX S.A.', 'BANCO STONEX S.A.', NULL, NULL),
('555', '02682287', 'PAN FINAN', 'PAN FINANCEIRA S.A. - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTOS', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/02682287.svg'),
('556', '40333582', 'SAYGO CC S.A.', 'SAYGO SOCIEDADE CORRETORA DE CÂMBIO S.A.', NULL, NULL),
('557', '30944783', 'PAGPRIME IP', 'PAGPRIME INSTITUICAO DE PAGAMENTO LTDA', NULL, NULL),
('559', '49288113', 'KANASTRA CFI', 'KANASTRA FINANCEIRA S.A, CREDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('560', '21995256', 'MAG IP LTDA.', 'MAG INSTITUICAO DE PAGAMENTO LTDA', NULL, NULL),
('561', '20757199', 'PAY4FUN IP S.A.', 'PAY4FUN INSTITUICAO DE PAGAMENTO S.A.', NULL, NULL),
('562', '18684408', 'AZIMUT BRASIL DTVM LTDA', 'AZIMUT BRASIL DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA', NULL, NULL),
('563', '40276692', 'PROTEGE CASH', 'PROTEGE CASH INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, NULL),
('564', '63019146', 'ANKOR CFI S.A.', 'ANKOR CAPITAL - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO S/A', NULL, NULL),
('565', '74014747', 'ÁGORA CTVM S.A.', 'ÁGORA CORRETORA DE TITULOS E VALORES MOBILIARIOS S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/74014747.png'),
('566', '23114447', 'FLAGSHIP IP LTDA', 'FLAGSHIP INSTITUICAO DE PAGAMENTO LTDA', NULL, NULL),
('567', '33040601', 'MERCANTIL FINANCEIRA', 'MERCANTIL FINANCEIRA S.A. - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/33040601.svg'),
('569', '12473687', 'CONTA PRONTA IP', 'CONTA PRONTA INSTITUICAO DE PAGAMENTO LTDA', NULL, NULL),
('571', '50489148', 'MONTE BRAVO CTVM S.A.', 'MONTE BRAVO CORRETORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, NULL),
('572', '51414521', 'ALL IN CRED SCD S.A.', 'ALL IN CRED SOCIEDADE DE CREDITO DIRETO S.A.', NULL, NULL),
('573', '18282093', 'OXY CH', 'OXY COMPANHIA HIPOTECÁRIA', NULL, NULL),
('574', '48756121', 'A55 SCD S.A.', 'A55 SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('575', '48584954', 'DGBK CREDIT S.A. - SOCIEDADE DE CRÉDITO DIRETO.', 'DGBK CREDIT S.A. - SOCIEDADE DE CRÉDITO DIRETO.', NULL, NULL),
('576', '11351086', 'MERCADO BITCOIN IP LTDA', 'MERCADO BITCOIN INSTITUICAO DE PAGAMENTO LTDA', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/11351086.svg'),
('577', '10663610', 'AF DESENVOLVE SP S.A.', 'DESENVOLVE SP - AGÊNCIA DE FOMENTO DO ESTADO DE SÃO PAULO S.A.', NULL, NULL),
('579', '49555647', 'QUADRA SCD', 'QUADRA SOCIEDADE DE CRÉDITO DIRETO S.A.', 'Quadra', NULL),
('585', '50946592', 'SETHI SCD SA', 'SETHI SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('586', '35810871', 'Z1 IP LTDA.', 'Z1 INSTITUIÇÃO DE PAGAMENTO LTDA.', NULL, NULL),
('587', '37678915', 'FIDD DTVM LTDA.', 'FIDD DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA.', NULL, NULL),
('588', '20308187', 'AVANCARD PROVER IP LTDA', 'AVANCARD PROVER INSTITUIÇÃO DE PAGAMENTO LTDA', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/20308187.svg'),
('589', '51212088', 'G5 SCD SA', 'G5 SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('590', '40473435', 'REPASSES FINANCEIROS E SOLUCOES TECNOLOGICAS IP S.A.', 'REPASSES FINANCEIROS E SOLUCOES TECNOLOGICAS INSTITUICAO DE PAGAMENTO S.A.', NULL, NULL),
('591', '02671743', 'BANVOX DTVM - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'BANVOX DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('592', '45548763', 'MAPS IP LTDA.', 'INSTITUIÇÃO DE PAGAMENTOS MAPS LTDA.', NULL, NULL),
('593', '27084098', 'TRANSFEERA IP S.A.', 'TRANSFEERA INSTITUIÇÃO DE PAGAMENTO S.A', NULL, NULL),
('594', '48703388', 'ASA SCFI S.A.', 'ASA SOCIEDADE DE CRÉDITO FINANCIAMENTO E INVESTIMENTO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/48703388.svg'),
('595', '19468242', 'IFOOD PAGO IP', 'IFOOD PAGO INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/19468242.svg'),
('596', '39696395', 'CACTVS IP S.A.', 'CACTVS INSTITUICAO DE PAGAMENTO S.A', NULL, NULL),
('597', '34747388', 'ISSUER IP LTDA.', 'ISSUER INSTITUICAO DE PAGAMENTO LTDA.', NULL, NULL),
('598', '50626276', 'KONECT SCD S/A', 'KONECT SOCIEDADE DE CRÉDITO DIRETO S/A', NULL, NULL),
('599', '36321990', 'AGORACRED S/A SCFI', 'AGORACRED S/A SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('600', '59118133', 'BCO LUSO BRASILEIRO S.A.', 'Banco Luso Brasileiro S.A.', 'Luso Brasileiro', NULL),
('604', '31895683', 'BCO INDUSTRIAL DO BRASIL S.A.', 'Banco Industrial do Brasil S.A.', NULL, NULL),
('610', '78626983', 'BCO VR S.A.', 'Banco VR S.A.', 'VR', NULL),
('611', '61820817', 'BCO PAULISTA S.A.', 'Banco Paulista S.A.', 'Paulista', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/61820817.png'),
('612', '31880826', 'BCO GUANABARA S.A.', 'Banco Guanabara S.A.', 'Guanabara', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/31880826.svg'),
('613', '60850229', 'OMNI BANCO S.A.', 'Omni Banco S.A.', 'Omni', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/60850229.png'),
('614', '52440987', 'SANTS SCD S.A.', 'SANTS SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('615', '37470405', 'SMART SOLUTIONS GROUP IP LTDA', 'SMART SOLUTIONS GROUP INSTITUICAO DE PAGAMENTO LTDA', NULL, NULL),
('619', '49931906', 'TRIO IP LTDA.', 'TRIO INSTITUICAO DE PAGAMENTO LTDA.', NULL, NULL),
('620', '51342763', 'REVOLUT SCD S.A.', 'REVOLUT SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/51342763.svg'),
('623', '59285411', 'BANCO PAN', 'Banco Pan S.A.', 'Pan | Banco Pan', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/59285411.svg'),
('626', '61348538', 'BCO C6 CONSIG', 'BANCO C6 CONSIGNADO S.A.', 'C6 Consignado', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/61348538.svg'),
('630', '58497702', 'BANCO LETSBANK S.A. - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'BANCO LETSBANK S.A. - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('632', '52586293', 'Z-ON SCD S.A.', 'Z-ON SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('633', '68900810', 'BCO RENDIMENTO S.A.', 'Banco Rendimento S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/68900810.svg'),
('634', '17351180', 'BCO TRIANGULO S.A.', 'BANCO TRIANGULO S.A.', NULL, NULL),
('636', '40112555', 'GIRO - SCD S/A', 'GIRO - SOCIEDADE DE CRÉDITO DIRETO S/A', NULL, NULL),
('637', '60889128', 'BCO SOFISA S.A.', 'BANCO SOFISA S.A.', 'Sofisa | Sofisa Direto', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/60889128.svg'),
('643', '62144175', 'BCO PINE S.A.', 'Banco Pine S.A.', 'Pine', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/62144175.svg'),
('644', '54647259', '321 SCD S.A.', '321 SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('646', '91669747', 'DM SCFI', 'DM SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO S.A', NULL, NULL),
('651', '25104230', 'PAGARE IP S.A.', 'PAGARE INSTITUICAO DE PAGAMENTO S.A.', NULL, NULL),
('653', '61024352', 'BM PLENO S.A. - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'BANCO PLENO S.A. - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('654', '92874270', 'BCO DIGIMAIS S.A.', 'BANCO DIGIMAIS S.A.', 'Digimais', NULL),
('655', '59588111', 'BCO VOTORANTIM S.A.', 'Banco Votorantim S.A.', 'Votorantim', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/59588111.svg'),
('659', '35210410', 'ONEKEY PAYMENTS IP S.A.', 'ONEKEY PAYMENTS INSTITUICAO DE PAGAMENTO SA', NULL, NULL),
('660', '34471744', 'PAGME IP LTDA', 'PAGME INSTITUIÇÃO DE PAGAMENTO LTDA.', 'PagMe', NULL),
('661', '55428859', 'FREEX SCC S.A.', 'FREEX SOCIEDADE CORRETORA DE CÂMBIO S.A.', NULL, NULL),
('662', '32708748', 'WE PAY OUT IP LTDA.', 'WE PAY OUT INSTITUICAO DE PAGAMENTO LTDA.', NULL, NULL),
('663', '44782130', 'ACTUAL DTVM S.A.', 'ACTUAL DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS S.A.', NULL, NULL),
('665', '20018183', 'STARK BANK S.A. - IP', 'STARK BANK S.A. - INSTITUICAO DE PAGAMENTO', 'Stark Bank', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/20018183.png'),
('668', '48632754', 'CELCOIN SCD', 'CELCOIN SOCIEDADE DE CRÉDITO DIRETO S.A.', 'Celcoin', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/48632754.svg'),
('669', '47133056', 'TRANSFERO IP LTDA.', 'TRANSFERO INSTITUICAO DE PAGAMENTO LTDA.', NULL, NULL),
('670', '11491029', 'BSN', 'BSN PAGAMENTOS INSTITUIÇÃO DE PAGAMENTO LTDA', NULL, NULL),
('671', '26264220', 'ZERO IP', 'ZERO INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, NULL),
('672', '53505601', 'STONE CFI S.A.', 'STONE SOCIEDADE DE CREDITO, FINANCIAMENTO E INVESTIMENTO S.A.', 'Stone', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/53505601.svg'),
('673', '08482873', 'CCR DO AGRESTE ALAGOANO - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'COOPERATIVA DE CRÉDITO RURAL DO AGRESTE ALAGOANO - COOPERAGRE - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('674', '27970567', 'HINOVA PAY IP S.A.', 'HINOVA PAY INSTITUICAO DE PAGAMENTO S.A.', NULL, NULL),
('675', '30723871', 'CASAS BAHIA PAY IP LTDA.', 'CASAS BAHIA PAY INSTITUIÇÃO DE PAGAMENTO LTDA.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/30723871.svg'),
('676', '35479592', 'DUFRIO CFI S.A.', 'DUFRIO FINANCEIRA, CRÉDITO, FINANCIAMENTO E INVESTIMENTOS S.A.', NULL, NULL),
('677', '33630661', 'GOWD IP LTDA.', 'GOWD INSTITUIÇÃO DE PAGAMENTO LTDA.', NULL, NULL),
('678', '45716916', 'FIDEM SCD S/A', 'FIDEM SOCIEDADE DE CRÉDITO DIRETO S/A', NULL, NULL),
('679', '36690516', 'PAY IP S.A.', 'PAY INSTITUICAO DE PAGAMENTO S.A.', NULL, NULL),
('680', '55823094', 'DELTA GLOBAL SCD S.A.', 'DELTA GLOBAL SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('681', '50871921', 'MT IP S.A.', 'MT INSTITUICAO DE PAGAMENTO SA', NULL, NULL),
('682', '46505612', 'MONERY IP S.A.', 'MONERY INSTITUICAO DE PAGAMENTO S.A.', NULL, NULL),
('683', '30507541', 'BRASIL CASH IP S.A.', 'BRASIL CASH INSTITUICAO DE PAGAMENTO S.A', NULL, NULL),
('684', '56392166', 'HARMOS S.A. - SCFI', 'HARMOS S.A. - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('685', '26615279', 'TYCOON TECHNOLOGY IIP S.A', 'TYCOON TECHNOLOGY INSTITUICAO DE PAGAMENTO S.A', NULL, NULL),
('686', '12481100', 'BIZ IP LTDA.', 'BIZ INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, NULL),
('687', '35340796', 'INCO SEP S.A.', 'INCO SOCIEDADE DE EMPRÉSTIMO ENTRE PESSOAS S.A.', NULL, NULL),
('688', '43978697', 'KIKAI SCD S.A.', 'KIKAI SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('690', '16814330', 'BK IP S.A.', 'BK INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, NULL),
('692', '56198117', 'ZYDI', 'ZYDI SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('693', '32820711', 'EFEX IP', 'EFEX INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, NULL),
('694', '54811417', 'WOOVI IP LTDA.', 'WOOVI INSTITUICAO DE PAGAMENTO LTDA', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/54811417.png'),
('695', '35523352', 'BEES IP LTDA.', 'BEES INSTITUICAO DE PAGAMENTO LTDA.', NULL, NULL)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `full_name` = VALUES(`full_name`), `aliases` = VALUES(`aliases`), `logo_url` = VALUES(`logo_url`), `active` = 1;
INSERT INTO `banks` (`compe`, `ispb`, `name`, `full_name`, `aliases`, `logo_url`) VALUES
('696', '50032584', 'LOAN BRASIL SCD S.A.', 'LOAN BRASIL SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('697', '45056494', 'JM CORRETORA DE CÂMBIO', 'JM CORRETORA DE CÂMBIO LTDA.', NULL, NULL),
('698', '58367961', 'BIT SCD S.A.', 'BIT SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('699', '59396084', 'BFC SCD S.A.', 'BFC SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('700', '53822116', 'MW IP LTDA. - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'MW INSTITUICAO DE PAGAMENTO LTDA - EM LIQUIDAÇÃO EXTRAJUDICIAL', NULL, NULL),
('701', '51118615', 'INTEGRAÇÃO DE CRÉDITO E COBRANÇA SCD', 'INTEGRAÇÃO DE CRÉDITO E COBRANÇA SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('703', '10440482', 'GETNET IP', 'GETNET ADQUIRÊNCIA E SERVIÇOS PARA MEIOS DE PAGAMENTO S.A. INSTITUIÇÃO DE PAGAMENTO', 'GetNet', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/10440482.svg'),
('704', '44663846', 'FESTOR IP LTDA.', 'FESTOR INSTITUIÇÃO DE PAGAMENTO LTDA.', NULL, NULL),
('707', '62232889', 'BCO DAYCOVAL S.A', 'Banco Daycoval S.A.', 'Daycoval', NULL),
('708', '33588252', 'BCO INDUSCRED DE INVESTIM. S/A', 'BANCO INDUSCRED DE INVESTIMENTO S.A.', NULL, NULL),
('712', '78632767', 'OURIBANK S.A.', 'OURIBANK S.A. BANCO MÚLTIPLO', 'Ouribank', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/78632767.png'),
('714', '00411939', 'FINAMAX S.A. CFI', 'FINAMAX S.A. - CREDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('719', '33884941', 'BANCO MASTER MÚLTIPLO - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'BANCO MASTER MÚLTIPLO S.A. - EM LIQUIDAÇÃO EXTRAJUDICIAL', 'Master', NULL),
('741', '00517645', 'BCO RIBEIRAO PRETO S.A.', 'BANCO RIBEIRAO PRETO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/00517645.svg'),
('743', '00795423', 'BANCO SEMEAR', 'Banco Semear S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/00795423.svg'),
('745', '33479023', 'BCO CITIBANK S.A.', 'Banco Citibank S.A.', 'Citibank', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/33479023.svg'),
('747', '01023570', 'BCO RABOBANK INTL BRASIL S.A.', 'Banco Rabobank International Brasil S.A.', 'Rabobank', NULL),
('748', '01181521', 'BANCO COOPERATIVO SICREDI', 'BANCO COOPERATIVO SICREDI S.A.', 'Sicredi', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/01181521.svg'),
('751', '29030467', 'Scotiabank Brasil', 'Scotiabank Brasil S.A. Banco Múltiplo', 'Scotiabank', NULL),
('752', '01522368', 'BCO BNP PARIBAS BRASIL S A', 'Banco BNP Paribas Brasil S.A.', 'BNP Paribas', NULL),
('753', '74828799', 'NOVO BCO CONTINENTAL S.A. - BM', 'Novo Banco Continental S.A. - Banco Múltiplo', NULL, NULL),
('754', '76543115', 'BANCO SISTEMA', 'Banco Sistema S.A.', 'Banco Sistema', NULL),
('755', '62073200', 'BOFA MERRILL LYNCH BM S.A.', 'Bank of America Merrill Lynch Banco Múltiplo S.A.', 'Bank of America | BOFA', NULL),
('756', '02038232', 'BANCO SICOOB S.A.', 'BANCO COOPERATIVO SICOOB S.A. - BANCO SICOOB', 'Sicoob', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/02038232.svg'),
('757', '02318507', 'BCO KEB HANA DO BRASIL S.A.', 'BANCO KEB HANA DO BRASIL S.A.', 'KEB Hana', NULL),
('759', '42963742', 'BANSUR JM SCD S.A.', 'BANSUR JM SOCIEDADE DE CRÉDITO DIRETO S/A', NULL, NULL),
('760', '34139916', 'EMCASH SERV FINANC SEP S.A.', 'EMCASH SERVIÇOS FINANCEIROS SOCIEDADE DE EMPRÉSTIMO ENTRE PESSOAS S.A.', NULL, NULL),
('761', '53842122', 'URBANO S.A. SCFI', 'URBANO S.A. - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('763', '56106523', 'VUE IP S.A.', 'VUE INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, NULL),
('764', '04306351', 'INDEPENDÊNCIA CC', 'INDEPENDÊNCIA COOPERATIVA DE CRÉDITO E INVESTIMENTO - INDEPENDÊNCIA COOPERATIVA DE CRÉDITO', 'Independência', NULL),
('765', '37753531', 'PAGSMILE IP LTDA.', 'PAGSMILE INSTITUIÇÃO DE PAGAMENTO LTDA.', NULL, NULL),
('766', '52833288', 'LB PAY IP LTDA', 'LB PAY INSTITUIÇÃO DE PAGAMENTO LTDA', NULL, NULL),
('767', '62264924', 'QORE', 'QORE DISTRIBUIDORA DE TITULOS E VALORES MOBILIÁRIOS LTDA', NULL, NULL),
('768', '20443996', 'BECKER FINANCEIRA SA - CFI', 'BECKER FINANCEIRA S.A. - CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('769', '24313102', '99PAY IP S.A.', '99PAY INSTITUICAO DE PAGAMENTO S.A.', '99Pay | 99', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/24313102.svg'),
('770', '38320462', 'V3 IP S.A.', 'V3 INSTITUICAO DE PAGAMENTO S.A.', NULL, NULL),
('771', '57824223', 'WX IP LTDA.', 'WX INSTITUICAO DE PAGAMENTO LTDA', NULL, NULL),
('773', '53908413', 'KIWIFY IP', 'KIWIFY INSTITUICAO DE PAGAMENTO LTDA', 'Kiwify', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/53908413.svg'),
('774', '33959738', 'MOVA SEP S.A.', 'MOVA SOCIEDADE DE EMPRÉSTIMO ENTRE PESSOAS S.A.', NULL, NULL),
('775', '47381104', 'CONTAAZUL IP LTDA.', 'CONTAAZUL INSTITUICAO DE PAGAMENTO LTDA.', 'ContaAzul', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/png/47381104.png'),
('776', '44650156', 'ONCRED - SCD S.A.', 'ONCRED - SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('778', '58674454', 'PB SCD', 'PB SOCIEDADE DE CREDITO DIRETO S.A.', NULL, NULL),
('780', '12102128', 'SAFETYPAY BRASIL IP LTDA', 'SAFETYPAY BRASIL INSTITUICAO DE PAGAMENTO LTDA', NULL, NULL),
('781', '58006471', 'BASE DTVM', 'BASE DISTRIBUIDORA DE TÍTULOS E VALORES MOBILIÁRIOS LTDA.', NULL, NULL),
('783', '31680151', 'SWAP IP S.A.', 'SWAP INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/31680151.svg'),
('784', '17768068', 'PINPAG IP S.A.', 'PINPAG INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, NULL),
('785', '53058329', 'LA FINTECA IP LTDA', 'LA FINTECA INSTITUICAO DE PAGAMENTO LTDA', NULL, NULL),
('786', '52076716', 'AWX BRASIL IP LTDA.', 'AWX BRASIL  INSTITUICAO DE PAGAMENTO LTDA', NULL, NULL),
('787', '10789035', 'ATTRUS IP S/A', 'ATTRUS INSTITUIÇÃO DE PAGAMENTO S/A', NULL, NULL),
('788', '35713491', 'PROTOTYPE IP S.A.', 'PROTOTYPE INSTITUICAO DE PAGAMENTO S.A.', NULL, NULL),
('789', '57654096', 'APUSDIGITAL IP LTDA.', 'APUSDIGITAL INSTITUICAO DE PAGAMENTO LTDA', NULL, NULL),
('790', '54024532', 'MAX IP', 'MAX INSTITUIÇÃO DE PAGAMENTO LTDA', NULL, NULL),
('791', '62448932', 'MULTIPLIKE FINANCEIRA S.A. SCFI', 'MULTIPLIKE FINANCEIRA S.A. SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO', NULL, NULL),
('792', '44921281', 'NIXFIN SCD', 'NIXFIN SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('793', '61021673', 'MAGALUPAY SCFI S.A.', 'MAGALUPAY - SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO S.A.', 'MagaluPay | Magalu', 'https://cdn.jsdelivr.net/npm/logos-bancos-br@0/logos/svg/61021673.svg'),
('794', '44323831', 'ATUAL CC LTDA', 'ATUAL SOCIEDADE CORRETORA DE CÂMBIO LTDA', NULL, NULL),
('795', '52067630', 'BANCO TRATON BRASIL S.A.', 'BANCO TRATON BRASIL S.A.', 'Traton', NULL),
('796', '48786608', 'ASAAS CFI S.A', 'ASAAS SOCIEDADE DE CRÉDITO, FINANCIAMENTO E INVESTIMENTO S.A.', NULL, NULL),
('798', '01648418', 'NSTECH IP S.A.', 'NSTECH IP INSTITUICAO DE PAGAMENTO S.A.', NULL, NULL),
('803', '25021356', 'DLOCAL BRASIL IP S.A.', 'DLOCAL BRASIL INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, NULL),
('804', '32343119', 'MÊNTORE IP S.A.', 'MÊNTORE INSTITUIÇÃO DE PAGAMENTO S.A.', NULL, NULL),
('805', '38486817', 'BCO DES. DE MG S.A.', 'BANCO DE DESENVOLVIMENTO DE MINAS GERAIS S.A.-BDMG', 'Desenvolve MG', NULL),
('807', '63822040', 'GUARDIAN SCD S.A.', 'GUARDIAN SOCIEDADE DE CRÉDITO DIRETO S.A.', NULL, NULL),
('808', '40867163', 'RENDIMENTO SCD', 'RENDIMENTO SOCIEDADE DE CRÉDITO DIRETO S.A.', 'Rendimento', NULL)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `full_name` = VALUES(`full_name`), `aliases` = VALUES(`aliases`), `logo_url` = VALUES(`logo_url`), `active` = 1;
SELECT COUNT(*) AS bancos_carregados FROM `banks`;

-- ============================================================
-- 0006_documents_properties.sql — incluída integralmente (idempotente)
-- ============================================================
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers' AND COLUMN_NAME = 'kind');
SET @sql := IF(@has = 0,
    'ALTER TABLE `cost_centers` ADD COLUMN `kind` VARCHAR(20) NOT NULL DEFAULT ''general'' AFTER `name`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers' AND COLUMN_NAME = 'address');
SET @sql := IF(@has = 0,
    'ALTER TABLE `cost_centers` ADD COLUMN `address` VARCHAR(255) NULL AFTER `kind`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers' AND COLUMN_NAME = 'identifiers');
SET @sql := IF(@has = 0,
    'ALTER TABLE `cost_centers` ADD COLUMN `identifiers` VARCHAR(500) NULL AFTER `address`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'document_code');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD COLUMN `document_code` VARCHAR(64) NULL AFTER `notes`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'import_ref');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD COLUMN `import_ref` VARCHAR(100) NULL AFTER `document_code`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'attachment_path');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD COLUMN `attachment_path` VARCHAR(255) NULL AFTER `import_ref`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND INDEX_NAME = 'idx_transactions_document');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD INDEX `idx_transactions_document` (`user_id`, `document_code`)',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND INDEX_NAME = 'idx_transactions_import');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD INDEX `idx_transactions_import` (`user_id`, `account_id`, `import_ref`)',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers' AND INDEX_NAME = 'idx_cost_centers_kind');
SET @sql := IF(@has = 0,
    'ALTER TABLE `cost_centers` ADD INDEX `idx_cost_centers_kind` (`user_id`, `kind`)',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ============================================================
-- 0007_cep_payments_investments.sql — incluída integralmente (idempotente)
-- ============================================================
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers' AND COLUMN_NAME = 'zip_code');
SET @sql := IF(@has = 0,
    'ALTER TABLE `cost_centers` ADD COLUMN `zip_code` VARCHAR(9) NULL AFTER `address`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers' AND COLUMN_NAME = 'street');
SET @sql := IF(@has = 0,
    'ALTER TABLE `cost_centers` ADD COLUMN `street` VARCHAR(160) NULL AFTER `zip_code`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers' AND COLUMN_NAME = 'address_number');
SET @sql := IF(@has = 0,
    'ALTER TABLE `cost_centers` ADD COLUMN `address_number` VARCHAR(20) NULL AFTER `street`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers' AND COLUMN_NAME = 'complement');
SET @sql := IF(@has = 0,
    'ALTER TABLE `cost_centers` ADD COLUMN `complement` VARCHAR(80) NULL AFTER `address_number`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers' AND COLUMN_NAME = 'neighborhood');
SET @sql := IF(@has = 0,
    'ALTER TABLE `cost_centers` ADD COLUMN `neighborhood` VARCHAR(80) NULL AFTER `complement`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers' AND COLUMN_NAME = 'city');
SET @sql := IF(@has = 0,
    'ALTER TABLE `cost_centers` ADD COLUMN `city` VARCHAR(80) NULL AFTER `neighborhood`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers' AND COLUMN_NAME = 'state');
SET @sql := IF(@has = 0,
    'ALTER TABLE `cost_centers` ADD COLUMN `state` CHAR(2) NULL AFTER `city`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
CREATE TABLE IF NOT EXISTS `payment_methods` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`    INT UNSIGNED NULL,
    `name`       VARCHAR(80) NOT NULL,
    `slug`       VARCHAR(40) NOT NULL,
    `kind`       VARCHAR(20) NOT NULL DEFAULT 'other',
    `icon`       VARCHAR(20) NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `status`     ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_payment_methods_user_slug` (`user_id`, `slug`),
    INDEX `idx_payment_methods_user` (`user_id`, `status`, `sort_order`),
    CONSTRAINT `fk_payment_methods_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO `payment_methods` (`user_id`, `name`, `slug`, `kind`, `sort_order`, `status`)
SELECT NULL, 'PIX', 'pix', 'bank', 1, 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `payment_methods` WHERE `user_id` IS NULL AND `slug` = 'pix');
INSERT INTO `payment_methods` (`user_id`, `name`, `slug`, `kind`, `sort_order`, `status`)
SELECT NULL, 'DÉBITO EM CONTA', 'debito_conta', 'bank', 2, 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `payment_methods` WHERE `user_id` IS NULL AND `slug` = 'debito_conta');
INSERT INTO `payment_methods` (`user_id`, `name`, `slug`, `kind`, `sort_order`, `status`)
SELECT NULL, 'DÉBITO AUTOMÁTICO', 'debito_automatico', 'bank', 3, 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `payment_methods` WHERE `user_id` IS NULL AND `slug` = 'debito_automatico');
INSERT INTO `payment_methods` (`user_id`, `name`, `slug`, `kind`, `sort_order`, `status`)
SELECT NULL, 'CARTÃO DE DÉBITO', 'cartao_debito', 'card', 4, 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `payment_methods` WHERE `user_id` IS NULL AND `slug` = 'cartao_debito');
INSERT INTO `payment_methods` (`user_id`, `name`, `slug`, `kind`, `sort_order`, `status`)
SELECT NULL, 'CARTÃO DE CRÉDITO', 'cartao_credito', 'card', 5, 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `payment_methods` WHERE `user_id` IS NULL AND `slug` = 'cartao_credito');
INSERT INTO `payment_methods` (`user_id`, `name`, `slug`, `kind`, `sort_order`, `status`)
SELECT NULL, 'BOLETO', 'boleto', 'bank', 6, 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `payment_methods` WHERE `user_id` IS NULL AND `slug` = 'boleto');
INSERT INTO `payment_methods` (`user_id`, `name`, `slug`, `kind`, `sort_order`, `status`)
SELECT NULL, 'DINHEIRO', 'dinheiro', 'cash', 7, 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `payment_methods` WHERE `user_id` IS NULL AND `slug` = 'dinheiro');
INSERT INTO `payment_methods` (`user_id`, `name`, `slug`, `kind`, `sort_order`, `status`)
SELECT NULL, 'TRANSFERÊNCIA', 'transferencia', 'transfer', 8, 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `payment_methods` WHERE `user_id` IS NULL AND `slug` = 'transferencia');
INSERT INTO `payment_methods` (`user_id`, `name`, `slug`, `kind`, `sort_order`, `status`)
SELECT NULL, 'OUTRO', 'outro', 'other', 9, 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `payment_methods` WHERE `user_id` IS NULL AND `slug` = 'outro');
CREATE TABLE IF NOT EXISTS `investment_types` (
    `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`             INT UNSIGNED NULL,
    `name`                VARCHAR(80) NOT NULL,
    `slug`                VARCHAR(40) NOT NULL,
    `benchmark`           VARCHAR(20) NOT NULL DEFAULT 'none',
    `default_rate`        DECIMAL(12,6) NULL,
    `default_rate_period` ENUM('annual','monthly') NOT NULL DEFAULT 'annual',
    `status`              ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at`          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at`          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_investment_types_user_slug` (`user_id`, `slug`),
    INDEX `idx_investment_types_user` (`user_id`, `status`),
    CONSTRAINT `fk_investment_types_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'CDB', 'cdb', 'cdi', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'cdb');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'LCI', 'lci', 'cdi', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'lci');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'LCA', 'lca', 'cdi', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'lca');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'Tesouro Selic', 'tesouro_selic', 'selic', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'tesouro_selic');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'Tesouro IPCA+', 'tesouro_ipca', 'ipca', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'tesouro_ipca');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'Tesouro Prefixado', 'tesouro_prefixado', 'prefixado', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'tesouro_prefixado');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'CDI', 'cdi', 'cdi', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'cdi');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'Poupança', 'poupanca', 'none', 0.500000, 'monthly', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'poupanca');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'Fundo DI', 'fundo_di', 'cdi', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'fundo_di');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'Ações', 'acoes', 'none', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'acoes');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'ETF', 'etf', 'none', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'etf');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'Previdência', 'previdencia', 'none', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'previdencia');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'Cripto', 'cripto', 'none', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'cripto');
INSERT INTO `investment_types` (`user_id`, `name`, `slug`, `benchmark`, `default_rate`, `default_rate_period`, `status`)
SELECT NULL, 'Outros', 'outros', 'none', NULL, 'annual', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `investment_types` WHERE `user_id` IS NULL AND `slug` = 'outros');
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'investment_type_id');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `investment_type_id` INT UNSIGNED NULL AFTER `investment_type`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'benchmark_rate');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `benchmark_rate` DECIMAL(12,6) NULL AFTER `rate_type`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'rate_period');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `rate_period` VARCHAR(10) NOT NULL DEFAULT ''annual'' AFTER `benchmark_rate`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND INDEX_NAME = 'idx_investments_type');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD INDEX `idx_investments_type` (`user_id`, `investment_type_id`)',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'investment_type_id');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `investment_type_id` INT UNSIGNED NULL AFTER `account_type`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'investment_rate');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `investment_rate` DECIMAL(12,6) NULL AFTER `investment_type_id`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'investment_rate_period');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `investment_rate_period` VARCHAR(10) NOT NULL DEFAULT ''annual'' AFTER `investment_rate`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ============================================================
-- 0008_account_groups.sql — incluída integralmente (idempotente)
-- ============================================================
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'parent_id');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `parent_id` INT UNSIGNED NULL AFTER `user_id`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND INDEX_NAME = 'idx_accounts_parent');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD INDEX `idx_accounts_parent` (`parent_id`)',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts'
               AND CONSTRAINT_NAME = 'fk_accounts_parent' AND CONSTRAINT_TYPE = 'FOREIGN KEY');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD CONSTRAINT `fk_accounts_parent` FOREIGN KEY (`parent_id`) REFERENCES `accounts` (`id`) ON DELETE SET NULL',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ============================================================
-- 0009_credit_cards.sql — incluída integralmente (idempotente)
-- ============================================================
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts'
               AND COLUMN_NAME = 'account_type' AND COLUMN_TYPE LIKE '%credit_card%');
SET @sql := IF(@has = 0,
    "ALTER TABLE `accounts` MODIFY COLUMN `account_type`
        ENUM('checking','savings','investment','cash','other','credit_card')
        NOT NULL DEFAULT 'checking'",
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'credit_limit');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `credit_limit` DECIMAL(15,2) NULL AFTER `account_number`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'credit_available');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `credit_available` DECIMAL(15,2) NULL AFTER `credit_limit`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'card_last4');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `card_last4` CHAR(4) NULL AFTER `credit_available`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'card_brand');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `card_brand` VARCHAR(30) NULL AFTER `card_last4`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'invoice_due_day');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `invoice_due_day` TINYINT UNSIGNED NULL AFTER `card_brand`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
CREATE TABLE IF NOT EXISTS `import_rules` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`        INT UNSIGNED NOT NULL,
    `account_id`     INT UNSIGNED NULL,
    `type`           ENUM('expense','income') NOT NULL DEFAULT 'expense',
    `pattern`        VARCHAR(160) NOT NULL,
    `category_id`    INT UNSIGNED NULL,
    `cost_center_id` INT UNSIGNED NULL,
    `hits`           INT UNSIGNED NOT NULL DEFAULT 1,
    `last_used_at`   DATETIME NULL,
    `created_at`     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_import_rules_pattern` (`user_id`, `type`, `pattern`),
    KEY `idx_import_rules_user` (`user_id`),
    CONSTRAINT `fk_import_rules_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_import_rules_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_import_rules_cost_center` FOREIGN KEY (`cost_center_id`) REFERENCES `cost_centers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ============================================================
-- 0010_card_invoice_payments.sql — incluída integralmente (idempotente)
-- ============================================================
CREATE TABLE IF NOT EXISTS `card_invoice_payments` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`         INT UNSIGNED NOT NULL,
    `card_account_id` INT UNSIGNED NOT NULL,
    `paid_on`         DATE NOT NULL,
    `amount`          DECIMAL(15,2) NOT NULL,
    `note`            VARCHAR(255) NULL,
    `created_at`      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_card_payments_user` (`user_id`),
    KEY `idx_card_payments_card` (`card_account_id`, `paid_on`),
    CONSTRAINT `fk_card_payments_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_card_payments_account` FOREIGN KEY (`card_account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `card_invoice_payment_items` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `payment_id`     INT UNSIGNED NOT NULL,
    `transaction_id` BIGINT UNSIGNED NOT NULL,
    `amount`         DECIMAL(15,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_card_payment_item` (`payment_id`, `transaction_id`),
    KEY `idx_card_payment_items_tx` (`transaction_id`),
    CONSTRAINT `fk_card_payment_items_payment` FOREIGN KEY (`payment_id`) REFERENCES `card_invoice_payments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_card_payment_items_tx` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `card_invoice_payment_sources` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `payment_id`       INT UNSIGNED NOT NULL,
    `account_id`       INT UNSIGNED NOT NULL,
    `amount`           DECIMAL(15,2) NOT NULL,
    `transaction_id`   BIGINT UNSIGNED NULL,
    `transfer_id`      VARCHAR(64) NULL,
    PRIMARY KEY (`id`),
    KEY `idx_card_payment_sources_payment` (`payment_id`),
    CONSTRAINT `fk_card_payment_sources_payment` FOREIGN KEY (`payment_id`) REFERENCES `card_invoice_payments` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_card_payment_sources_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions'
               AND INDEX_NAME = 'idx_transactions_card_invoice');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD INDEX `idx_transactions_card_invoice` (`account_id`, `type`, `status`)',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ============================================================
-- 0011_onboarding_manual.sql — incluída integralmente (idempotente)
-- ============================================================
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
               AND COLUMN_NAME = 'onboarding_dismissed_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE `users` ADD COLUMN `onboarding_dismissed_at` DATETIME NULL AFTER `last_login_at`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
          AND COLUMN_NAME = 'onboarding_dismissed_at') AS `coluna_0011`;

-- ============================================================
-- 0012_investment_currency_brokers.sql — incluída integralmente (idempotente)
-- ============================================================
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'currency');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `currency` VARCHAR(8) NOT NULL DEFAULT ''BRL'' AFTER `account_type`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'broker');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `broker` VARCHAR(80) NULL DEFAULT NULL AFTER `bank_code`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'is_foreign');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `is_foreign` TINYINT(1) NOT NULL DEFAULT 0 AFTER `broker`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'live_quote');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `live_quote` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_foreign`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'asset_symbol');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `asset_symbol` VARCHAR(30) NULL DEFAULT NULL AFTER `live_quote`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'quote_rate');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `quote_rate` DECIMAL(15,6) NULL DEFAULT NULL AFTER `asset_symbol`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'quote_updated_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `quote_updated_at` DATETIME NULL DEFAULT NULL AFTER `quote_rate`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'balance_original');
SET @sql := IF(@has = 0,
    'ALTER TABLE `accounts` ADD COLUMN `balance_original` DECIMAL(15,2) NULL DEFAULT NULL AFTER `quote_updated_at`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'currency');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `currency` VARCHAR(8) NOT NULL DEFAULT ''BRL'' AFTER `amount_invested`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'original_amount');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `original_amount` DECIMAL(15,2) NULL DEFAULT NULL AFTER `currency`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'quote_rate');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `quote_rate` DECIMAL(15,6) NULL DEFAULT NULL AFTER `original_amount`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'asset_symbol');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `asset_symbol` VARCHAR(30) NULL DEFAULT NULL AFTER `quote_rate`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'quantity');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `quantity` DECIMAL(18,8) NULL DEFAULT NULL AFTER `asset_symbol`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments' AND COLUMN_NAME = 'quote_updated_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE `investments` ADD COLUMN `quote_updated_at` DATETIME NULL DEFAULT NULL AFTER `quantity`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
CREATE TABLE IF NOT EXISTS `exchange_rates` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `base`       VARCHAR(10) NOT NULL,
    `quote`      VARCHAR(10) NOT NULL DEFAULT 'BRL',
    `rate`       DECIMAL(18,8) NOT NULL,
    `source`     VARCHAR(40) NULL,
    `fetched_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_exchange_rate` (`base`, `quote`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `investment_catalog` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `symbol`     VARCHAR(40) NOT NULL,
    `name`       VARCHAR(160) NOT NULL,
    `market`     VARCHAR(30) NOT NULL DEFAULT 'b3',
    `kind`       VARCHAR(30) NULL,
    `currency`   VARCHAR(8) NOT NULL DEFAULT 'BRL',
    `source`     VARCHAR(30) NULL,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_catalog_symbol` (`symbol`, `market`),
    KEY `idx_catalog_market` (`market`),
    KEY `idx_catalog_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
INSERT INTO `investment_catalog` (`symbol`, `name`, `market`, `kind`, `currency`, `source`) VALUES
    ('TESOURO-SELIC', 'Tesouro Selic', 'tesouro', 'titulo', 'BRL', 'seed'),
    ('TESOURO-IPCA', 'Tesouro IPCA+', 'tesouro', 'titulo', 'BRL', 'seed'),
    ('TESOURO-PRE', 'Tesouro Prefixado', 'tesouro', 'titulo', 'BRL', 'seed'),
    ('CDB', 'CDB (Certificado de Depósito Bancário)', 'renda_fixa', 'cdb', 'BRL', 'seed'),
    ('LCI', 'LCI (Letra de Crédito Imobiliário)', 'renda_fixa', 'lci', 'BRL', 'seed'),
    ('LCA', 'LCA (Letra de Crédito do Agronegócio)', 'renda_fixa', 'lca', 'BRL', 'seed'),
    ('CRI', 'CRI (Certificado de Recebíveis Imobiliários)', 'renda_fixa', 'cri', 'BRL', 'seed'),
    ('CRA', 'CRA (Certificado de Recebíveis do Agronegócio)', 'renda_fixa', 'cra', 'BRL', 'seed'),
    ('DEBENTURE', 'Debênture', 'renda_fixa', 'debenture', 'BRL', 'seed'),
    ('FUNDO', 'Fundo de investimento', 'fundo', 'fundo', 'BRL', 'seed'),
    ('PREVIDENCIA', 'Previdência privada', 'fundo', 'previdencia', 'BRL', 'seed'),
    ('POUPANCA', 'Poupança', 'renda_fixa', 'poupanca', 'BRL', 'seed'),
    ('USD', 'Dólar americano', 'moeda', 'moeda', 'USD', 'seed'),
    ('EUR', 'Euro', 'moeda', 'moeda', 'EUR', 'seed'),
    ('BTC', 'Bitcoin', 'crypto', 'cripto', 'CRYPTO', 'seed'),
    ('ETH', 'Ethereum', 'crypto', 'cripto', 'CRYPTO', 'seed'),
    ('SOL', 'Solana', 'crypto', 'cripto', 'CRYPTO', 'seed'),
    ('USDT', 'Tether (dólar digital)', 'crypto', 'stablecoin', 'CRYPTO', 'seed')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);
SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts'
          AND COLUMN_NAME IN ('currency','broker','is_foreign','live_quote','asset_symbol','quote_rate','quote_updated_at','balance_original')) AS `colunas_accounts`,
       (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investments'
          AND COLUMN_NAME IN ('currency','original_amount','quote_rate','asset_symbol','quantity','quote_updated_at')) AS `colunas_investments`,
       (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('exchange_rates','investment_catalog')) AS `tabelas_0012`,
       (SELECT COUNT(*) FROM `investment_catalog`) AS `catalogo`;

-- ============================================================
-- 0013_notifications_profile_2fa.sql — incluída integralmente (idempotente)
-- ============================================================
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'two_factor_enabled');
SET @sql := IF(@has = 0,
    'ALTER TABLE `users` ADD COLUMN `two_factor_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `avatar_url`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'two_factor_secret');
SET @sql := IF(@has = 0,
    'ALTER TABLE `users` ADD COLUMN `two_factor_secret` VARCHAR(64) NULL DEFAULT NULL AFTER `two_factor_enabled`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'two_factor_confirmed_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE `users` ADD COLUMN `two_factor_confirmed_at` DATETIME NULL DEFAULT NULL AFTER `two_factor_secret`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'password_changed_at');
SET @sql := IF(@has = 0,
    'ALTER TABLE `users` ADD COLUMN `password_changed_at` DATETIME NULL DEFAULT NULL AFTER `two_factor_confirmed_at`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
CREATE TABLE IF NOT EXISTS `user_notification_settings` (
    `user_id`                 INT UNSIGNED NOT NULL,
    `daily_dollar`            TINYINT(1) NOT NULL DEFAULT 1,
    `dollar_alert`            TINYINT(1) NOT NULL DEFAULT 1,
    `dollar_high`             DECIMAL(10,4) NULL DEFAULT 6.0000,
    `dollar_low`              DECIMAL(10,4) NULL DEFAULT 4.8000,
    `investment_alerts`       TINYINT(1) NOT NULL DEFAULT 1,
    `investment_rise_pct`     DECIMAL(6,2) NOT NULL DEFAULT 10.00,
    `investment_drop_pct`     DECIMAL(6,2) NOT NULL DEFAULT 10.00,
    `due_alerts`              TINYINT(1) NOT NULL DEFAULT 1,
    `due_days`                TINYINT UNSIGNED NOT NULL DEFAULT 2,
    `due_repeat_daily`        TINYINT(1) NOT NULL DEFAULT 1,
    `balance_alert`           TINYINT(1) NOT NULL DEFAULT 1,
    `balance_min`             DECIMAL(15,2) NULL DEFAULT NULL,
    `email_digest`            TINYINT(1) NOT NULL DEFAULT 0,
    `created_at`              TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`              TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS `notifications` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT UNSIGNED NOT NULL,
    `kind`       VARCHAR(40) NOT NULL,
    `level`      VARCHAR(20) NOT NULL DEFAULT 'info',
    `title`      VARCHAR(160) NOT NULL,
    `message`    VARCHAR(500) NOT NULL,
    `url`        VARCHAR(255) NULL DEFAULT NULL,
    `dedupe_key` VARCHAR(120) NOT NULL,
    `read_at`    DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_notification_dedupe` (`user_id`, `dedupe_key`),
    KEY `idx_notification_user_read` (`user_id`, `read_at`),
    KEY `idx_notification_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
          AND COLUMN_NAME IN ('two_factor_enabled','two_factor_secret','two_factor_confirmed_at','password_changed_at')) AS `colunas_users`,
       (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('user_notification_settings','notifications')) AS `tabelas_0013`;

-- ============================================================
-- 0014_exchange_rate_trend.sql — incluída integralmente (idempotente)
-- ============================================================
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates' AND COLUMN_NAME = 'day_open_rate');
SET @sql := IF(@has = 0,
    'ALTER TABLE `exchange_rates` ADD COLUMN `day_open_rate` DECIMAL(18,8) NULL DEFAULT NULL AFTER `source`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates' AND COLUMN_NAME = 'day_open_date');
SET @sql := IF(@has = 0,
    'ALTER TABLE `exchange_rates` ADD COLUMN `day_open_date` DATE NULL DEFAULT NULL AFTER `day_open_rate`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates' AND COLUMN_NAME = 'previous_rate');
SET @sql := IF(@has = 0,
    'ALTER TABLE `exchange_rates` ADD COLUMN `previous_rate` DECIMAL(18,8) NULL DEFAULT NULL AFTER `day_open_date`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates' AND COLUMN_NAME = 'change_pct');
SET @sql := IF(@has = 0,
    'ALTER TABLE `exchange_rates` ADD COLUMN `change_pct` DECIMAL(10,4) NOT NULL DEFAULT 0.0000 AFTER `previous_rate`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
UPDATE `exchange_rates`
   SET `day_open_rate` = `rate`,
       `day_open_date` = DATE(`fetched_at`),
       `change_pct`    = 0
 WHERE `day_open_rate` IS NULL;
SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'exchange_rates'
          AND COLUMN_NAME IN ('day_open_rate','day_open_date','previous_rate','change_pct')) AS `colunas_0014`;

-- ============================================================
-- 0015_patrimony_assets.sql — incluída integralmente (idempotente)
-- ============================================================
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
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'patrimony_id');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD COLUMN `patrimony_id` INT NULL DEFAULT NULL AFTER `cost_center_id`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND INDEX_NAME = 'idx_transactions_patrimony');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD INDEX `idx_transactions_patrimony` (`user_id`, `patrimony_id`)',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'patrimony_role');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD COLUMN `patrimony_role` ENUM(''aquisicao'',''custo'',''receita'') NULL DEFAULT NULL AFTER `patrimony_id`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SELECT (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patrimony_assets') AS `tabela_patrimony`,
       (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions'
          AND COLUMN_NAME IN ('patrimony_id','patrimony_role')) AS `colunas_patrimony`;

-- ============================================================
-- 0016_user_text_case.sql — incluída integralmente (idempotente)
-- ============================================================
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'text_case');
SET @sql := IF(@has = 0,
    "ALTER TABLE `users` ADD COLUMN `text_case` ENUM('upper','lower') NOT NULL DEFAULT 'upper' AFTER `two_factor_confirmed_at`",
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ============================================================
-- 0017_plans_vouchers.sql — incluída integralmente (idempotente)
-- ============================================================
CREATE TABLE IF NOT EXISTS `plans` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`           VARCHAR(120) NOT NULL,
    `slug`           VARCHAR(120) NOT NULL,
    `description`    VARCHAR(255) NULL DEFAULT NULL,
    `price_cents`    INT UNSIGNED NOT NULL DEFAULT 0,
    `billing_period` ENUM('monthly','yearly','lifetime','free') NOT NULL DEFAULT 'monthly',
    `duration_days`  INT UNSIGNED NULL DEFAULT NULL,
    `modules`        JSON NULL DEFAULT NULL,
    `is_free`        TINYINT(1) NOT NULL DEFAULT 0,
    `is_default`     TINYINT(1) NOT NULL DEFAULT 0,
    `status`         ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `sort_order`     INT NOT NULL DEFAULT 0,
    `created_at`     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_plans_slug` (`slug`),
    KEY `idx_plans_status` (`status`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `user_plans` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT NOT NULL,
    `plan_id`    INT UNSIGNED NOT NULL,
    `status`     ENUM('active','expired','canceled') NOT NULL DEFAULT 'active',
    `started_at` DATETIME NOT NULL,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `source`     ENUM('signup','free','voucher','manual') NOT NULL DEFAULT 'signup',
    `voucher_id` INT UNSIGNED NULL DEFAULT NULL,
    `notes`      VARCHAR(255) NULL DEFAULT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_user_plans_user` (`user_id`, `status`),
    KEY `idx_user_plans_plan` (`plan_id`, `status`),
    KEY `idx_user_plans_expira` (`status`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `vouchers` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`          CHAR(6) NOT NULL,
    `plan_id`       INT UNSIGNED NOT NULL,
    `user_id`       INT NULL DEFAULT NULL,
    `duration_days` INT UNSIGNED NULL DEFAULT NULL,
    `max_uses`      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `uses`          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `status`        ENUM('active','used','expired','canceled') NOT NULL DEFAULT 'active',
    `campaign`      VARCHAR(80) NULL DEFAULT NULL,
    `expires_at`    DATETIME NULL DEFAULT NULL,
    `used_at`       DATETIME NULL DEFAULT NULL,
    `used_by`       INT NULL DEFAULT NULL,
    `created_by`    INT NULL DEFAULT NULL,
    `created_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_vouchers_code` (`code`),
    KEY `idx_vouchers_plan` (`plan_id`, `status`),
    KEY `idx_vouchers_user` (`user_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `voucher_redemptions` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `voucher_id`  INT UNSIGNED NOT NULL,
    `user_id`     INT NOT NULL,
    `plan_id`     INT UNSIGNED NOT NULL,
    `days`        INT UNSIGNED NULL DEFAULT NULL,
    `ip`          VARCHAR(45) NULL DEFAULT NULL,
    `redeemed_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_voucher_redemptions_voucher` (`voucher_id`),
    KEY `idx_voucher_redemptions_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `plan_settings` (
    `id`                 TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `free_plan_id`       INT UNSIGNED NULL DEFAULT NULL,
    `voucher_enabled`    TINYINT(1) NOT NULL DEFAULT 0,
    `voucher_days`       INT UNSIGNED NULL DEFAULT NULL,
    `voucher_valid_days` INT UNSIGNED NULL DEFAULT NULL,
    `lock_expired`       TINYINT(1) NOT NULL DEFAULT 1,
    `updated_at`         TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `plans` (`name`, `slug`, `description`, `price_cents`, `billing_period`,
                     `duration_days`, `modules`, `is_free`, `is_default`, `status`, `sort_order`)
SELECT 'Plano Livre', 'livre',
       'Todas as funcionalidades do SOMASE, sem custo.',
       0, 'free', 60, NULL, 1, 1, 'active', 0
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `plans` WHERE `slug` = 'livre');
INSERT INTO `plan_settings` (`id`, `free_plan_id`, `voucher_enabled`, `voucher_days`, `voucher_valid_days`, `lock_expired`)
SELECT 1, (SELECT `id` FROM `plans` WHERE `slug` = 'livre' LIMIT 1), 0, NULL, NULL, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `plan_settings` WHERE `id` = 1);
UPDATE `plan_settings`
   SET `free_plan_id` = (SELECT `id` FROM `plans` WHERE `slug` = 'livre' LIMIT 1)
 WHERE `id` = 1 AND `free_plan_id` IS NULL;
INSERT INTO `user_plans` (`user_id`, `plan_id`, `status`, `started_at`, `expires_at`, `source`, `notes`)
SELECT u.`id`,
       p.`id`,
       'active',
       NOW(),
       DATE_ADD(NOW(), INTERVAL p.`duration_days` DAY),
       'free',
       'Plano livre concedido na atualização 0017 (60 dias)'
FROM `users` u
JOIN `plans` p ON p.`slug` = 'livre'
WHERE p.`duration_days` IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `user_plans` up WHERE up.`user_id` = u.`id`);
INSERT INTO `user_plans` (`user_id`, `plan_id`, `status`, `started_at`, `expires_at`, `source`, `notes`)
SELECT u.`id`, p.`id`, 'active', NOW(), NULL, 'free',
       'Plano livre concedido na atualização 0017 (sem prazo)'
FROM `users` u
JOIN `plans` p ON p.`slug` = 'livre'
WHERE p.`duration_days` IS NULL
  AND NOT EXISTS (SELECT 1 FROM `user_plans` up WHERE up.`user_id` = u.`id`);

-- ============================================================
-- 0018_events.sql — incluída integralmente (idempotente)
-- ============================================================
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
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'event_id');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD COLUMN `event_id` INT UNSIGNED NULL DEFAULT NULL AFTER `patrimony_role`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND INDEX_NAME = 'idx_transactions_event');
SET @sql := IF(@has = 0,
    'ALTER TABLE `transactions` ADD INDEX `idx_transactions_event` (`user_id`, `event_id`)',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SELECT (SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'events') AS `tabela_events`,
       (SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions'
          AND COLUMN_NAME = 'event_id') AS `coluna_event_id`;

-- ============================================================
-- 0019_features_ai.sql — incluída integralmente (idempotente)
-- ============================================================
CREATE TABLE IF NOT EXISTS `app_settings` (
    `setting_key` VARCHAR(80) NOT NULL,
    `value`       TEXT NULL DEFAULT NULL,
    `updated_at`  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `ai_providers` (
    `id`                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `provider`               VARCHAR(20) NOT NULL,
    `enabled`                TINYINT(1) NOT NULL DEFAULT 0,
    `api_key_enc`            TEXT NULL DEFAULT NULL,
    `api_key_hint`           VARCHAR(40) NULL DEFAULT NULL,
    `model`                  VARCHAR(80) NULL DEFAULT NULL,
    `price_input_per_mtok`   DECIMAL(10,4) NOT NULL DEFAULT 0.0000,
    `price_output_per_mtok`  DECIMAL(10,4) NOT NULL DEFAULT 0.0000,
    `priority`               TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `last_test_at`           DATETIME NULL DEFAULT NULL,
    `last_test_ok`           TINYINT(1) NULL DEFAULT NULL,
    `last_test_message`      VARCHAR(255) NULL DEFAULT NULL,
    `updated_at`             TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_ai_providers_provider` (`provider`),
    KEY `idx_ai_providers_enabled` (`enabled`, `priority`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `ai_providers` (`provider`, `enabled`, `model`, `price_input_per_mtok`, `price_output_per_mtok`, `priority`)
SELECT 'claude', 0, 'claude-sonnet-4-5', 3.0000, 15.0000, 1
WHERE NOT EXISTS (SELECT 1 FROM `ai_providers` WHERE `provider` = 'claude');
INSERT INTO `ai_providers` (`provider`, `enabled`, `model`, `price_input_per_mtok`, `price_output_per_mtok`, `priority`)
SELECT 'gemini', 0, 'gemini-2.5-flash', 0.3000, 2.5000, 2
WHERE NOT EXISTS (SELECT 1 FROM `ai_providers` WHERE `provider` = 'gemini');
CREATE TABLE IF NOT EXISTS `plan_features` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `plan_id`       INT UNSIGNED NOT NULL,
    `feature_key`   VARCHAR(60) NOT NULL,
    `enabled`       TINYINT(1) NOT NULL DEFAULT 1,
    `monthly_quota` INT UNSIGNED NULL DEFAULT NULL,
    `created_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_plan_features` (`plan_id`, `feature_key`),
    KEY `idx_plan_features_feature` (`feature_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `feature_overrides` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `feature_key`   VARCHAR(60) NOT NULL,
    `scope`         ENUM('global','plan','user') NOT NULL,
    `target_id`     INT UNSIGNED NULL DEFAULT NULL,
    `mode`          ENUM('allow','deny') NOT NULL DEFAULT 'allow',
    `monthly_quota` INT UNSIGNED NULL DEFAULT NULL,
    `starts_at`     DATETIME NULL DEFAULT NULL,
    `ends_at`       DATETIME NULL DEFAULT NULL,
    `reason`        VARCHAR(255) NULL DEFAULT NULL,
    `created_by`    INT NULL DEFAULT NULL,
    `created_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_feature_overrides_lookup` (`feature_key`, `scope`, `target_id`),
    KEY `idx_feature_overrides_window` (`feature_key`, `starts_at`, `ends_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `feature_usage` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`     INT NOT NULL,
    `feature_key` VARCHAR(60) NOT NULL,
    `period`      CHAR(7) NOT NULL,
    `uses`        INT UNSIGNED NOT NULL DEFAULT 0,
    `cost_micros` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `updated_at`  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_feature_usage` (`user_id`, `feature_key`, `period`),
    KEY `idx_feature_usage_period` (`feature_key`, `period`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `feature_usage_log` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`       INT NOT NULL,
    `feature_key`   VARCHAR(60) NOT NULL,
    `provider`      VARCHAR(20) NULL DEFAULT NULL,
    `model`         VARCHAR(80) NULL DEFAULT NULL,
    `input_tokens`  INT UNSIGNED NOT NULL DEFAULT 0,
    `output_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
    `cost_micros`   BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `duration_ms`   INT UNSIGNED NOT NULL DEFAULT 0,
    `outcome`       ENUM('ok','error','quota','fallback') NOT NULL DEFAULT 'ok',
    `detail`        VARCHAR(255) NULL DEFAULT NULL,
    `created_at`    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_feature_usage_log_user` (`user_id`, `created_at`),
    KEY `idx_feature_usage_log_month` (`feature_key`, `created_at`),
    KEY `idx_feature_usage_log_outcome` (`outcome`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'ai_opt_out');
SET @sql := IF(@has = 0,
    'ALTER TABLE `users` ADD COLUMN `ai_opt_out` TINYINT(1) NOT NULL DEFAULT 0 AFTER `text_case`',
    'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
INSERT INTO `app_settings` (`setting_key`, `value`)
SELECT 'feature_kill_switch.ai_ocr', '0'
WHERE NOT EXISTS (SELECT 1 FROM `app_settings` WHERE `setting_key` = 'feature_kill_switch.ai_ocr');
INSERT INTO `app_settings` (`setting_key`, `value`)
SELECT 'ai_monthly_budget_usd', '0'
WHERE NOT EXISTS (SELECT 1 FROM `app_settings` WHERE `setting_key` = 'ai_monthly_budget_usd');
INSERT INTO `app_settings` (`setting_key`, `value`)
SELECT 'ai_reader_hint_enabled', '1'
WHERE NOT EXISTS (SELECT 1 FROM `app_settings` WHERE `setting_key` = 'ai_reader_hint_enabled');
INSERT INTO `app_settings` (`setting_key`, `value`)
SELECT 'ai_reader_hint_text',
       'Dica: com a leitura por IA, cupons e contas amassados são reconhecidos com muito mais precisão. Fale com o suporte para liberar no seu plano.'
WHERE NOT EXISTS (SELECT 1 FROM `app_settings` WHERE `setting_key` = 'ai_reader_hint_text');
INSERT INTO `app_settings` (`setting_key`, `value`)
SELECT 'ai_privacy_notice',
       'A imagem é enviada a um serviço de inteligência artificial apenas para ler os dados deste documento e não fica guardada.'
WHERE NOT EXISTS (SELECT 1 FROM `app_settings` WHERE `setting_key` = 'ai_privacy_notice');
SELECT (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME IN ('app_settings','ai_providers','plan_features','feature_overrides',
                             'feature_usage','feature_usage_log')) AS `tabelas_0019`,
       (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'users' AND COLUMN_NAME = 'ai_opt_out') AS `coluna_ai_opt_out`,
       (SELECT COUNT(*) FROM `ai_providers`) AS `provedores`;

-- ============================================================
-- 0020_investment_valuations.sql — incluída integralmente (idempotente)
-- ============================================================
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

-- ============================================================
-- VERIFICACAO FINAL — esperado: 1 em cada coluna abaixo
-- ============================================================
SELECT
    (SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_methods') AS tabela_formas_pagamento,
    (SELECT COUNT(*) FROM information_schema.TABLES
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'investment_types') AS tabela_tipos_investimento,
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cost_centers'
        AND COLUMN_NAME = 'zip_code') AS coluna_cep,
    (SELECT COUNT(*) FROM `payment_methods`) AS formas_cadastradas,
    (SELECT COUNT(*) FROM `investment_types`) AS tipos_cadastrados;

SELECT 'Atualizacao concluida. Recarregue o sistema e teste as telas.' AS resultado;
