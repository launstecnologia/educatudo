-- Tenant. Idempotente. Rollback: 2026_12_01_finance_plan_items_entrada_parcelas_meses_rollback.sql
-- Cronograma livre da entrada/matrícula: lista JSON (0 = Entrada/reserva, 1–12 = mês).
-- Depende de entrada_mes_fim (migration finance_plan_items_entrada_parcelas).
SET @db := DATABASE();

SET @tem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'entrada_meses'
);
SET @tem_ref := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_plan_items' AND COLUMN_NAME = 'entrada_mes_fim'
);
SET @sql := IF(
  @tem = 0 AND @tem_ref > 0,
  'ALTER TABLE finance_plan_items ADD COLUMN `entrada_meses` JSON NULL DEFAULT NULL AFTER `entrada_mes_fim`',
  IF(
    @tem = 0,
    'ALTER TABLE finance_plan_items ADD COLUMN `entrada_meses` JSON NULL DEFAULT NULL',
    'SELECT 1'
  )
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
