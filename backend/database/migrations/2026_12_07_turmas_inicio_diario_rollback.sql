-- Rollback de 2026_12_07_turmas_inicio_diario.sql

SET @db := DATABASE();

SET @col := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'turmas' AND COLUMN_NAME = 'inicio_diario'
);
SET @sql := IF(@col > 0,
  'ALTER TABLE `turmas` DROP COLUMN `inicio_diario`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;