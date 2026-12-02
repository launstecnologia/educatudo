-- Rollback: remove parcelamento da entrada/13ª em finance_plan_items.

SET @db := DATABASE();

SET @tem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'entrada_mes_fim'
);
SET @sql := IF(@tem > 0, 'ALTER TABLE finance_plan_items DROP COLUMN `entrada_mes_fim`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'entrada_mes_inicio'
);
SET @sql := IF(@tem > 0, 'ALTER TABLE finance_plan_items DROP COLUMN `entrada_mes_inicio`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'entrada_num_parcelas'
);
SET @sql := IF(@tem > 0, 'ALTER TABLE finance_plan_items DROP COLUMN `entrada_num_parcelas`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
