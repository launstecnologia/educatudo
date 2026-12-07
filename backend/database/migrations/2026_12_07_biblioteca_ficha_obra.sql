-- Biblioteca: CDD, CDU, Cutter e entrada de autor na obra.
-- A tabela Cutter-Sanborn completa das edições modernas não entra aqui (direito autoral).
-- O seed traz os prefixos dos exemplos conferidos: O'Neill → 58 e Assis → 848.
-- Novas linhas podem ser inseridas em biblioteca_cutter_sanborn (prefixo, numero).
-- Tenant. Idempotente. Rollback: 2026_12_07_biblioteca_ficha_obra_rollback.sql

SET @db := DATABASE();

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_cutter_sanborn');
SET @sql := IF(@has = 0,
  "CREATE TABLE `biblioteca_cutter_sanborn` (
    `prefixo` VARCHAR(16) NOT NULL,
    `numero` CHAR(3) NOT NULL,
    PRIMARY KEY (`prefixo`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_cutter_sanborn');
SET @sql := IF(@has > 0,
  "INSERT INTO `biblioteca_cutter_sanborn` (`prefixo`, `numero`)
   SELECT 'onei', '58' FROM DUAL
   WHERE NOT EXISTS (SELECT 1 FROM `biblioteca_cutter_sanborn` WHERE `prefixo` = 'onei')",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql := IF(@has > 0,
  "INSERT INTO `biblioteca_cutter_sanborn` (`prefixo`, `numero`)
   SELECT 'assi', '848' FROM DUAL
   WHERE NOT EXISTS (SELECT 1 FROM `biblioteca_cutter_sanborn` WHERE `prefixo` = 'assi')",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_obras := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras');

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'cdd');
SET @sql := IF(@has_obras > 0 AND @col = 0, 'ALTER TABLE `biblioteca_obras` ADD COLUMN `cdd` VARCHAR(20) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'cdu');
SET @sql := IF(@has_obras > 0 AND @col = 0, 'ALTER TABLE `biblioteca_obras` ADD COLUMN `cdu` VARCHAR(40) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'cutter');
SET @sql := IF(@has_obras > 0 AND @col = 0, 'ALTER TABLE `biblioteca_obras` ADD COLUMN `cutter` VARCHAR(12) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'autor_entrada');
SET @sql := IF(@has_obras > 0 AND @col = 0, 'ALTER TABLE `biblioteca_obras` ADD COLUMN `autor_entrada` VARCHAR(160) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'origem_classificacao');
SET @sql := IF(@has_obras > 0 AND @col = 0,
  "ALTER TABLE `biblioteca_obras` ADD COLUMN `origem_classificacao` ENUM('ficha','catalogo','ia','manual') NULL",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
