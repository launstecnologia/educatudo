-- Biblioteca: modelo de folha, configuração da etiqueta e fila de impressão.
-- Depende de biblioteca_bibliotecas. Tenant. Idempotente.
-- Rollback: 2026_12_07_biblioteca_etiquetas_rollback.sql

SET @db := DATABASE();

SET @tem_bib := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_bibliotecas');
SET @sql := IF(@tem_bib = 0, 'SELECT `id` FROM `biblioteca_bibliotecas` WHERE 1 = 0', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_etiqueta_modelos');
SET @sql := IF(@tem_bib > 0 AND @has = 0,
  "CREATE TABLE `biblioteca_etiqueta_modelos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome` VARCHAR(80) NOT NULL,
    `papel_largura_mm` DECIMAL(6,2) NOT NULL,
    `papel_altura_mm` DECIMAL(6,2) NOT NULL,
    `colunas` TINYINT UNSIGNED NOT NULL,
    `linhas` TINYINT UNSIGNED NOT NULL,
    `etiqueta_largura_mm` DECIMAL(6,2) NOT NULL,
    `etiqueta_altura_mm` DECIMAL(6,2) NOT NULL,
    `margem_sup_mm` DECIMAL(6,2) NOT NULL,
    `margem_esq_mm` DECIMAL(6,2) NOT NULL,
    `espaco_col_mm` DECIMAL(6,2) NOT NULL,
    `espaco_lin_mm` DECIMAL(6,2) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_biblioteca_etiqueta_modelo_nome` (`nome`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_etiqueta_modelos');
SET @sql := IF(@has > 0,
  "INSERT INTO `biblioteca_etiqueta_modelos`
    (`nome`, `papel_largura_mm`, `papel_altura_mm`, `colunas`, `linhas`, `etiqueta_largura_mm`, `etiqueta_altura_mm`, `margem_sup_mm`, `margem_esq_mm`, `espaco_col_mm`, `espaco_lin_mm`)
   SELECT 'Colacril CC182', 215.90, 279.40, 2, 7, 101.60, 33.90, 21.05, 3.95, 4.80, 0.00
   FROM DUAL
   WHERE NOT EXISTS (SELECT 1 FROM `biblioteca_etiqueta_modelos` WHERE `nome` = 'Colacril CC182')",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_etiqueta_config');
SET @sql := IF(@tem_bib > 0 AND @has = 0,
  "CREATE TABLE `biblioteca_etiqueta_config` (
    `biblioteca_id` BIGINT UNSIGNED NOT NULL,
    `modelo_id` BIGINT UNSIGNED NOT NULL,
    `nome_escola` VARCHAR(80) NULL,
    `nome_biblioteca` VARCHAR(80) NULL,
    `logo_caminho` VARCHAR(255) NULL,
    `mostrar_nome_escola` TINYINT(1) NOT NULL DEFAULT 1,
    `mostrar_nome_biblioteca` TINYINT(1) NOT NULL DEFAULT 1,
    `mostrar_logo` TINYINT(1) NOT NULL DEFAULT 1,
    `mostrar_faixa_cor` TINYINT(1) NOT NULL DEFAULT 1,
    `imprimir_nome_cor` TINYINT(1) NOT NULL DEFAULT 0,
    `largura_lombada_mm` DECIMAL(4,1) NOT NULL DEFAULT 30.0,
    `ajuste_x_mm` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
    `ajuste_y_mm` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
    PRIMARY KEY (`biblioteca_id`),
    CONSTRAINT `fk_biblioteca_etiqueta_config_bib` FOREIGN KEY (`biblioteca_id`) REFERENCES `biblioteca_bibliotecas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_biblioteca_etiqueta_config_modelo` FOREIGN KEY (`modelo_id`) REFERENCES `biblioteca_etiqueta_modelos` (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_ex := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares');
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_fila_impressao');
SET @sql := IF(@tem_bib > 0 AND @has_ex > 0 AND @has = 0,
  "CREATE TABLE `biblioteca_fila_impressao` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `biblioteca_id` BIGINT UNSIGNED NOT NULL,
    `exemplar_id` BIGINT UNSIGNED NOT NULL,
    `adicionado_por` INT NULL,
    `adicionado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `impresso_em` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_biblioteca_fila_aberta` (`biblioteca_id`, `impresso_em`),
    CONSTRAINT `fk_biblioteca_fila_bib` FOREIGN KEY (`biblioteca_id`) REFERENCES `biblioteca_bibliotecas` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_biblioteca_fila_exemplar` FOREIGN KEY (`exemplar_id`) REFERENCES `biblioteca_exemplares` (`id`) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
