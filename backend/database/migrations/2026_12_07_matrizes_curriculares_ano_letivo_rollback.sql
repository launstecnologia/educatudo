-- Rollback da coluna ano_letivo adicionada em matrizes_curriculares.
-- Remove apenas a coluna criada por 2026_12_07_matrizes_curriculares_ano_letivo.sql.

SET @db := DATABASE();

SET @col_ano_letivo := (
    SELECT COUNT(*)
      FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = @db
       AND TABLE_NAME = 'matrizes_curriculares'
       AND COLUMN_NAME = 'ano_letivo'
);

SET @sql := IF(
    @col_ano_letivo > 0,
    "ALTER TABLE `matrizes_curriculares` DROP COLUMN `ano_letivo`",
    'SELECT 1'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
