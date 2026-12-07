-- Biblioteca: liberação de bloqueio, suspensão, carência, teto de multa e forma do recibo.
-- Depende de biblioteca_bibliotecas. Tenant. Idempotente.
-- Rollback: 2026_12_07_biblioteca_circulacao_ajustes_rollback.sql

SET @db := DATABASE();

SET @tem_bib := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_bibliotecas');
SET @sql := IF(@tem_bib = 0, 'SELECT `id` FROM `biblioteca_bibliotecas` WHERE 1 = 0', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_cfg := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes' AND COLUMN_NAME = 'carencia_multa_dias');
SET @sql := IF(@has_cfg > 0 AND @col = 0, 'ALTER TABLE `biblioteca_configuracoes` ADD COLUMN `carencia_multa_dias` INT NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes' AND COLUMN_NAME = 'teto_multa');
SET @sql := IF(@has_cfg > 0 AND @col = 0, 'ALTER TABLE `biblioteca_configuracoes` ADD COLUMN `teto_multa` DECIMAL(10,2) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes' AND COLUMN_NAME = 'suspensao_dias_por_atraso');
SET @sql := IF(@has_cfg > 0 AND @col = 0, 'ALTER TABLE `biblioteca_configuracoes` ADD COLUMN `suspensao_dias_por_atraso` INT NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_pen := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_pendencias');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_pendencias' AND COLUMN_NAME = 'forma_pagamento');
SET @sql := IF(@has_pen > 0 AND @col = 0, 'ALTER TABLE `biblioteca_pendencias` ADD COLUMN `forma_pagamento` VARCHAR(20) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_lei := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_leitores');
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_liberacoes_bloqueio');
SET @sql := IF(@tem_bib > 0 AND @has_lei > 0 AND @has = 0,
  "CREATE TABLE `biblioteca_liberacoes_bloqueio` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `biblioteca_id` BIGINT UNSIGNED NOT NULL,
    `leitor_id` BIGINT UNSIGNED NOT NULL,
    `valida_ate` DATE NOT NULL,
    `justificativa` VARCHAR(255) NOT NULL,
    `usuario_id` INT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_biblioteca_liberacao_leitor` (`biblioteca_id`, `leitor_id`, `valida_ate`),
    CONSTRAINT `fk_biblioteca_liberacao_bib` FOREIGN KEY (`biblioteca_id`) REFERENCES `biblioteca_bibliotecas` (`id`),
    CONSTRAINT `fk_biblioteca_liberacao_leitor` FOREIGN KEY (`leitor_id`) REFERENCES `biblioteca_leitores` (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_suspensoes');
SET @sql := IF(@tem_bib > 0 AND @has_lei > 0 AND @has = 0,
  "CREATE TABLE `biblioteca_suspensoes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `biblioteca_id` BIGINT UNSIGNED NOT NULL,
    `leitor_id` BIGINT UNSIGNED NOT NULL,
    `ate` DATE NOT NULL,
    `motivo` VARCHAR(255) NOT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_biblioteca_suspensao_leitor` (`biblioteca_id`, `leitor_id`, `ate`),
    CONSTRAINT `fk_biblioteca_suspensao_bib` FOREIGN KEY (`biblioteca_id`) REFERENCES `biblioteca_bibliotecas` (`id`),
    CONSTRAINT `fk_biblioteca_suspensao_leitor` FOREIGN KEY (`leitor_id`) REFERENCES `biblioteca_leitores` (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
