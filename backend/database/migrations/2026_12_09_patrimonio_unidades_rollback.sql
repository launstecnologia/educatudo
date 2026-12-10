-- Desfaz 2026_12_09_patrimonio_unidades.sql.
-- Atenção: apaga as campanhas de inventário e o vínculo de unidade/categoria dos
-- ambientes e bens. Movimentações do tipo 'devolucao' viram 'transferencia'.

SET @db := DATABASE();

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_inventory_checks' AND COLUMN_NAME = 'campaign_id');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE patrimony_inventory_checks DROP KEY idx_patrimony_checks_campaign, DROP COLUMN campaign_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

DROP TABLE IF EXISTS patrimony_inventory_campaigns;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_movements' AND COLUMN_NAME = 'unidade_origem_id');
SET @sql := IF(@has = 0, 'SELECT 1',
  'ALTER TABLE patrimony_movements DROP KEY idx_patrimony_movements_unidades, DROP COLUMN unidade_origem_id, DROP COLUMN unidade_destino_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_movements');
SET @sql := IF(@has = 0, 'SELECT 1', 'UPDATE patrimony_movements SET tipo = ''transferencia'' WHERE tipo = ''devolucao''');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql := IF(@has = 0, 'SELECT 1',
  'ALTER TABLE patrimony_movements MODIFY tipo ENUM(''transferencia'',''emprestimo'',''manutencao_envio'',''manutencao_retorno'',''inventario'',''baixa'') NOT NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_assets' AND COLUMN_NAME = 'categoria_id');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE patrimony_assets DROP KEY idx_patrimony_assets_categoria_id, DROP COLUMN categoria_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_assets' AND COLUMN_NAME = 'unidade_id');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE patrimony_assets DROP KEY idx_patrimony_assets_unidade, DROP COLUMN unidade_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'school_locations' AND COLUMN_NAME = 'unidade_id');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE school_locations DROP KEY idx_school_locations_unidade, DROP COLUMN unidade_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
