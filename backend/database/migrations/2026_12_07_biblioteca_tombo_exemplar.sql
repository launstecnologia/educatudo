-- Biblioteca: tombo único por biblioteca e número do exemplar (EX:n).
-- Depende de biblioteca_bibliotecas e de biblioteca_id em biblioteca_obras.
-- Tenant. Idempotente. Rollback: 2026_12_07_biblioteca_tombo_exemplar_rollback.sql

SET @db := DATABASE();

SET @tem_bib := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_bibliotecas');
SET @tem_obra_bib := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'biblioteca_id');
-- Falha de propósito se a migration das bibliotecas ainda não rodou.
SET @sql := IF(@tem_bib = 0 OR @tem_obra_bib = 0, 'SELECT `id` FROM `biblioteca_bibliotecas` WHERE 1 = 0', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_ex := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@tem_bib > 0 AND @has_ex > 0 AND @col = 0,
  'ALTER TABLE `biblioteca_exemplares` ADD COLUMN `biblioteca_id` BIGINT UNSIGNED NULL AFTER `obra_id`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0,
  'UPDATE `biblioteca_exemplares` ex INNER JOIN `biblioteca_obras` o ON o.id = ex.obra_id SET ex.biblioteca_id = o.biblioteca_id WHERE ex.biblioteca_id IS NULL AND o.biblioteca_id IS NOT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND CONSTRAINT_NAME = 'fk_biblioteca_exemplar_biblioteca');
SET @sql := IF(@col > 0 AND @fk = 0 AND @tem_bib > 0,
  'ALTER TABLE `biblioteca_exemplares` ADD CONSTRAINT `fk_biblioteca_exemplar_biblioteca` FOREIGN KEY (`biblioteca_id`) REFERENCES `biblioteca_bibliotecas` (`id`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @num_antes := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND COLUMN_NAME = 'numero_exemplar');
SET @sql := IF(@has_ex > 0 AND @num_antes = 0,
  'ALTER TABLE `biblioteca_exemplares` ADD COLUMN `numero_exemplar` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `tombo`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @num_depois := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND COLUMN_NAME = 'numero_exemplar');
SET @sql := IF(@num_antes = 0 AND @num_depois > 0,
  'UPDATE `biblioteca_exemplares` ex INNER JOIN (SELECT id, ROW_NUMBER() OVER (PARTITION BY obra_id ORDER BY id) AS n FROM `biblioteca_exemplares`) seq ON seq.id = ex.id SET ex.numero_exemplar = seq.n',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@has_ex > 0,
  'UPDATE `biblioteca_exemplares` SET codigo_barras = NULL WHERE codigo_barras = \'\'',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND INDEX_NAME = 'uk_biblioteca_tombo');
SET @sql := IF(@idx > 0, 'ALTER TABLE `biblioteca_exemplares` DROP INDEX `uk_biblioteca_tombo`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND INDEX_NAME = 'uk_biblioteca_barras');
SET @sql := IF(@idx > 0, 'ALTER TABLE `biblioteca_exemplares` DROP INDEX `uk_biblioteca_barras`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND INDEX_NAME = 'uk_biblioteca_exemplar_tombo');
SET @sql := IF(@col > 0 AND @idx = 0,
  'ALTER TABLE `biblioteca_exemplares` ADD UNIQUE KEY `uk_biblioteca_exemplar_tombo` (`biblioteca_id`, `tombo`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND INDEX_NAME = 'uk_biblioteca_exemplar_barras');
SET @sql := IF(@col > 0 AND @idx = 0,
  'ALTER TABLE `biblioteca_exemplares` ADD UNIQUE KEY `uk_biblioteca_exemplar_barras` (`biblioteca_id`, `codigo_barras`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
