-- Desfaz 2026_12_07_biblioteca_ficha_obra.sql
-- A obra perde CDD, CDU, Cutter e a entrada de autor. A classificação local permanece.
-- Tenant. Idempotente.

SET @db := DATABASE();

SET @has_obras := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras');

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'origem_classificacao');
SET @sql := IF(@has_obras > 0 AND @col > 0, 'ALTER TABLE `biblioteca_obras` DROP COLUMN `origem_classificacao`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'autor_entrada');
SET @sql := IF(@has_obras > 0 AND @col > 0, 'ALTER TABLE `biblioteca_obras` DROP COLUMN `autor_entrada`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'cutter');
SET @sql := IF(@has_obras > 0 AND @col > 0, 'ALTER TABLE `biblioteca_obras` DROP COLUMN `cutter`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'cdu');
SET @sql := IF(@has_obras > 0 AND @col > 0, 'ALTER TABLE `biblioteca_obras` DROP COLUMN `cdu`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'cdd');
SET @sql := IF(@has_obras > 0 AND @col > 0, 'ALTER TABLE `biblioteca_obras` DROP COLUMN `cdd`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_cutter_sanborn');
SET @sql := IF(@has > 0, 'DROP TABLE `biblioteca_cutter_sanborn`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
