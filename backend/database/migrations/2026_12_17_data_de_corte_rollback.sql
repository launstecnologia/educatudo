-- Volta de 2026_12_17_data_de_corte.sql. Apaga as exceções gravadas e os prazos digitados.
DROP TABLE IF EXISTS `lancamento_excecoes`;
DELETE FROM config_layout WHERE config_key = 'prazo_lancamento_desde';
SET @db := DATABASE();
SET @col := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'ano_letivo_periodos' AND COLUMN_NAME = 'prazo_lancamento'
);
SET @sql := IF(@col = 1, 'ALTER TABLE `ano_letivo_periodos` DROP COLUMN `prazo_lancamento`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
