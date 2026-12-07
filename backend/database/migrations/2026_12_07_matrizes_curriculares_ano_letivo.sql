-- Matriz curricular: adiciona ano_letivo opcional para diferenciar versões por ano.
-- Tenant. Idempotente. Rollback: 2026_12_07_matrizes_curriculares_ano_letivo_rollback.sql

SET @db := DATABASE();

SET @col_ano_letivo := (
    SELECT COUNT(*)
      FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = @db
       AND TABLE_NAME = 'matrizes_curriculares'
       AND COLUMN_NAME = 'ano_letivo'
);

SET @sql := IF(
    @col_ano_letivo = 0,
    "ALTER TABLE `matrizes_curriculares` ADD COLUMN `ano_letivo` INT NULL AFTER `serie_id`",
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
