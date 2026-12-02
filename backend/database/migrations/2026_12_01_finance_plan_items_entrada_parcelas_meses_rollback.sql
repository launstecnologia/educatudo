-- Rollback de 2026_12_01_finance_plan_items_entrada_parcelas_meses.sql
SET @db := DATABASE();

SET @tem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'entrada_meses'
);
SET @sql := IF(@tem > 0, 'ALTER TABLE finance_plan_items DROP COLUMN `entrada_meses`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
