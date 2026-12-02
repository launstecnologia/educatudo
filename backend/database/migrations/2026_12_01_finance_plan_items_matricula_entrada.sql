-- Matrícula (13ª) no plano: entrada na reserva, parcelas restantes e desconto.
-- valor_entrada: valor cobrado na reserva (NULL = usa valor_base / 1ª parcela).
-- ano_cobranca: meses da matrícula no ano letivo ou no ano anterior (nov/dez).
-- permite_desconto: se regras de desconto da visita/contrato podem cair sobre a matrícula.

SET @db := DATABASE();

SET @tem_valor_entrada := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'valor_entrada'
);
SET @sql := IF(
  @tem_valor_entrada = 0,
  'ALTER TABLE finance_plan_items ADD COLUMN `valor_entrada` DECIMAL(10,2) NULL DEFAULT NULL AFTER `valor_base`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem_ano_cobranca := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'ano_cobranca'
);
SET @sql := IF(
  @tem_ano_cobranca = 0,
  'ALTER TABLE finance_plan_items ADD COLUMN `ano_cobranca` ENUM(''ano_letivo'',''ano_anterior'') NOT NULL DEFAULT ''ano_letivo'' AFTER `mes_fim`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem_permite_desconto := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'permite_desconto'
);
SET @sql := IF(
  @tem_permite_desconto = 0,
  'ALTER TABLE finance_plan_items ADD COLUMN `permite_desconto` TINYINT(1) NOT NULL DEFAULT 1 AFTER `ano_cobranca`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
