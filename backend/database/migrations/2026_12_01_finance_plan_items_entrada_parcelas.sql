-- Parcelamento da entrada/13ª na mensalidade (sem misturar com os meses das 12 parcelas).
-- entrada_num_parcelas / entrada_mes_inicio / entrada_mes_fim: só da cobrança antecipada.

SET @db := DATABASE();

SET @tem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'entrada_num_parcelas'
);
SET @sql := IF(
  @tem = 0,
  'ALTER TABLE finance_plan_items ADD COLUMN `entrada_num_parcelas` INT NULL DEFAULT NULL AFTER `valor_entrada`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'entrada_mes_inicio'
);
SET @sql := IF(
  @tem = 0,
  'ALTER TABLE finance_plan_items ADD COLUMN `entrada_mes_inicio` TINYINT NULL DEFAULT NULL AFTER `entrada_num_parcelas`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'entrada_mes_fim'
);
SET @sql := IF(
  @tem = 0,
  'ALTER TABLE finance_plan_items ADD COLUMN `entrada_mes_fim` TINYINT NULL DEFAULT NULL AFTER `entrada_mes_inicio`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
