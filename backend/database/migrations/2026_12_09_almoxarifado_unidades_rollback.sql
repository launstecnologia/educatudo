-- Desfaz 2026_12_09_almoxarifado_unidades.sql.
-- Não apaga depósitos, itens nem movimentações: só as colunas e a tabela novas.

SET @db := DATABASE();

SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'inventory_items' AND INDEX_NAME = 'idx_inventory_items_categoria_id'
);
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE inventory_items DROP INDEX idx_inventory_items_categoria_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'inventory_items' AND COLUMN_NAME = 'categoria_id'
);
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE inventory_items DROP COLUMN categoria_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

DROP TABLE IF EXISTS `inventory_categories`;

SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'inventory_warehouses' AND INDEX_NAME = 'idx_inventory_warehouses_unidade'
);
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE inventory_warehouses DROP INDEX idx_inventory_warehouses_unidade');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'inventory_warehouses' AND COLUMN_NAME = 'unidade_id'
);
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE inventory_warehouses DROP COLUMN unidade_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
