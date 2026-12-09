-- Motivo de quem foi marcado na recuperação fora da regra.
-- Tenant. Sem escola_id. Idempotente.
-- Rollback: 2026_12_09_eventos_avaliativos_alunos_motivo_rollback.sql

SET @db := DATABASE();
SET @col := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db
    AND TABLE_NAME = 'eventos_avaliativos_alunos'
    AND COLUMN_NAME = 'motivo'
);
SET @sql := IF(
  @col = 0,
  'ALTER TABLE `eventos_avaliativos_alunos`
     ADD COLUMN `motivo` VARCHAR(255) NULL DEFAULT NULL
       COMMENT ''Motivo quando a marcação foge da regra de convocação''
     AFTER `materia_id`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
