-- Rollback de 2026_12_11_conselho_texto_documento.sql
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'conselho_deliberacoes'
                   AND COLUMN_NAME = 'texto_documento');
SET @sql := IF(@existe = 1, 'ALTER TABLE conselho_deliberacoes DROP COLUMN texto_documento', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
