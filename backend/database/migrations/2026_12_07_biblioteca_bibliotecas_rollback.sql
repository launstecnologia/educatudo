-- Desfaz 2026_12_07_biblioteca_bibliotecas.sql
-- O acervo permanece; só sai o vínculo com a biblioteca.
-- Tenant. Idempotente.

SET @db := DATABASE();

SET @expr := (
  SELECT GENERATION_EXPRESSION FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_inventarios' AND COLUMN_NAME = 'chave_inventario_aberto'
);
SET @muda := IF(@expr IS NOT NULL AND @expr LIKE '%biblioteca_id%', 1, 0);
SET @sql := IF(@muda = 1, 'ALTER TABLE `biblioteca_inventarios` DROP INDEX `uk_biblioteca_inv_aberta`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql := IF(@muda = 1, 'ALTER TABLE `biblioteca_inventarios` DROP COLUMN `chave_inventario_aberto`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql := IF(@muda = 1,
  "ALTER TABLE `biblioteca_inventarios` ADD COLUMN `chave_inventario_aberto` CHAR(1) GENERATED ALWAYS AS (CASE WHEN `status` = 'aberta' THEN '1' ELSE NULL END) STORED, ADD UNIQUE KEY `uk_biblioteca_inv_aberta` (`chave_inventario_aberto`)",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND CONSTRAINT_NAME = 'fk_biblioteca_obra_biblioteca');
SET @sql := IF(@fk > 0, 'ALTER TABLE `biblioteca_obras` DROP FOREIGN KEY `fk_biblioteca_obra_biblioteca`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND INDEX_NAME = 'idx_biblioteca_obra_biblioteca');
SET @sql := IF(@idx > 0, 'ALTER TABLE `biblioteca_obras` DROP INDEX `idx_biblioteca_obra_biblioteca`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_obras` DROP COLUMN `biblioteca_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_emprestimos' AND INDEX_NAME = 'idx_biblioteca_emp_biblioteca');
SET @sql := IF(@idx > 0, 'ALTER TABLE `biblioteca_emprestimos` DROP INDEX `idx_biblioteca_emp_biblioteca`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_emprestimos' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_emprestimos` DROP COLUMN `biblioteca_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_reservas' AND INDEX_NAME = 'idx_biblioteca_reserva_biblioteca');
SET @sql := IF(@idx > 0, 'ALTER TABLE `biblioteca_reservas` DROP INDEX `idx_biblioteca_reserva_biblioteca`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_reservas' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_reservas` DROP COLUMN `biblioteca_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_pendencias' AND INDEX_NAME = 'idx_biblioteca_pend_biblioteca');
SET @sql := IF(@idx > 0, 'ALTER TABLE `biblioteca_pendencias` DROP INDEX `idx_biblioteca_pend_biblioteca`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_pendencias' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_pendencias` DROP COLUMN `biblioteca_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_inventarios' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_inventarios` DROP COLUMN `biblioteca_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes' AND INDEX_NAME = 'uk_biblioteca_config_biblioteca');
SET @sql := IF(@idx > 0, 'ALTER TABLE `biblioteca_configuracoes` DROP INDEX `uk_biblioteca_config_biblioteca`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_configuracoes` DROP COLUMN `biblioteca_id`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_equipe');
SET @sql := IF(@has > 0, 'DROP TABLE `biblioteca_equipe`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_bibliotecas');
SET @sql := IF(@has > 0, 'DROP TABLE `biblioteca_bibliotecas`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
