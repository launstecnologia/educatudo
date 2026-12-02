-- Rollback: remove campos da matrícula/entrada em finance_plan_items.

SET @db := DATABASE();

SET @tem_permite_desconto := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'permite_desconto'
);
SET @sql := IF(
  @tem_permite_desconto > 0,
  'ALTER TABLE finance_plan_items DROP COLUMN `permite_desconto`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem_ano_cobranca := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'ano_cobranca'
);
SET @sql := IF(
  @tem_ano_cobranca > 0,
  'ALTER TABLE finance_plan_items DROP COLUMN `ano_cobranca`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem_valor_entrada := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'valor_entrada'
);
SET @sql := IF(
  @tem_valor_entrada > 0,
  'ALTER TABLE finance_plan_items DROP COLUMN `valor_entrada`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
