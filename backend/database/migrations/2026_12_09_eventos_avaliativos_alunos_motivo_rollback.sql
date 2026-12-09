-- Rollback de 2026_12_09_eventos_avaliativos_alunos_motivo.sql

SET @db := DATABASE();
SET @col := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db
    AND TABLE_NAME = 'eventos_avaliativos_alunos'
    AND COLUMN_NAME = 'motivo'
);
SET @sql := IF(
  @col > 0,
  'ALTER TABLE `eventos_avaliativos_alunos` DROP COLUMN `motivo`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
