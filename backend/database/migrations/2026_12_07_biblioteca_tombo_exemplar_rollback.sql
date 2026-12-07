-- Desfaz tombo por biblioteca e número do exemplar.
-- Se duas bibliotecas já usarem o mesmo tombo, o índice único da escola não volta (os dados ficam).

SET @db := DATABASE();

SET @fk := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND CONSTRAINT_NAME = 'fk_biblioteca_exemplar_biblioteca');
SET @sql := IF(@fk > 0, 'ALTER TABLE `biblioteca_exemplares` DROP FOREIGN KEY `fk_biblioteca_exemplar_biblioteca`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND INDEX_NAME = 'uk_biblioteca_exemplar_tombo');
SET @sql := IF(@idx > 0, 'ALTER TABLE `biblioteca_exemplares` DROP INDEX `uk_biblioteca_exemplar_tombo`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND INDEX_NAME = 'uk_biblioteca_exemplar_barras');
SET @sql := IF(@idx > 0, 'ALTER TABLE `biblioteca_exemplares` DROP INDEX `uk_biblioteca_exemplar_barras`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @dup_tombo := (
  SELECT COUNT(*) FROM (
    SELECT `tombo` FROM `biblioteca_exemplares` GROUP BY `tombo` HAVING COUNT(*) > 1
  ) AS repetidos
);
SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND INDEX_NAME = 'uk_biblioteca_tombo');
SET @sql := IF(@idx = 0 AND @dup_tombo = 0, 'ALTER TABLE `biblioteca_exemplares` ADD UNIQUE KEY `uk_biblioteca_tombo` (`tombo`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @dup_barras := (
  SELECT COUNT(*) FROM (
    SELECT `codigo_barras` FROM `biblioteca_exemplares` WHERE `codigo_barras` IS NOT NULL GROUP BY `codigo_barras` HAVING COUNT(*) > 1
  ) AS repetidos
);
SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND INDEX_NAME = 'uk_biblioteca_barras');
SET @sql := IF(@idx = 0 AND @dup_barras = 0, 'ALTER TABLE `biblioteca_exemplares` ADD UNIQUE KEY `uk_biblioteca_barras` (`codigo_barras`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND COLUMN_NAME = 'numero_exemplar');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_exemplares` DROP COLUMN `numero_exemplar`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_exemplares` DROP COLUMN `biblioteca_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
