-- Volta de 2026_12_17_recuperacao_automatica.sql. Apaga o registro das mudanças nas listas.
DROP TABLE IF EXISTS `eventos_avaliativos_alunos_log`;
SET @db := DATABASE();
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'eventos_avaliativos' AND COLUMN_NAME = 'lista_automatica');
SET @sql := IF(@col = 1, 'ALTER TABLE `eventos_avaliativos` DROP COLUMN `lista_automatica`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
