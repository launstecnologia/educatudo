-- Ciclo do plano financeiro (curso: Ensino Médio, Fundamental…).
-- Substitui o uso de serie_id na UI; serie_id permanece por compatibilidade.

SET @db := DATABASE();

SET @tem_curso := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plans' AND COLUMN_NAME = 'curso_id'
);
SET @sql := IF(
  @tem_curso = 0,
  'ALTER TABLE finance_plans ADD COLUMN `curso_id` INT NULL DEFAULT NULL AFTER `ano_letivo_id`, ADD INDEX `idx_curso` (`curso_id`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Backfill a partir da série vinculada, quando existir.
UPDATE finance_plans fp
INNER JOIN serie s ON s.id = fp.serie_id
SET fp.curso_id = s.curso_id
WHERE fp.curso_id IS NULL
  AND fp.serie_id IS NOT NULL;
