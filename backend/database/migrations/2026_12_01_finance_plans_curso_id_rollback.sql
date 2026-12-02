-- Remove ciclo (curso_id) de finance_plans.

SET @db := DATABASE();

SET @tem_idx := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plans' AND INDEX_NAME = 'idx_curso'
);
SET @sql := IF(@tem_idx > 0, 'ALTER TABLE finance_plans DROP INDEX `idx_curso`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem_curso := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plans' AND COLUMN_NAME = 'curso_id'
);
SET @sql := IF(@tem_curso > 0, 'ALTER TABLE finance_plans DROP COLUMN `curso_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
