-- Desfaz 2026_12_07_biblioteca_classificacoes.sql
-- A obra perde o vínculo com a classificação local. A categoria antiga permanece.
-- Tenant. Idempotente.

SET @db := DATABASE();

SET @fk := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND CONSTRAINT_NAME = 'fk_biblioteca_obra_classificacao');
SET @sql := IF(@fk > 0, 'ALTER TABLE `biblioteca_obras` DROP FOREIGN KEY `fk_biblioteca_obra_classificacao`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND INDEX_NAME = 'fk_biblioteca_obra_classificacao');
SET @sql := IF(@idx > 0, 'ALTER TABLE `biblioteca_obras` DROP INDEX `fk_biblioteca_obra_classificacao`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'classificacao_id');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_obras` DROP COLUMN `classificacao_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_classificacoes');
SET @sql := IF(@has > 0, 'DROP TABLE `biblioteca_classificacoes`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
