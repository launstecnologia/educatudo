-- Remove o vínculo do aluno na nota. As notas permanecem.

SET @db := DATABASE();

SET @tem := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'fiscal_documentos' AND INDEX_NAME = 'idx_fiscal_documentos_aluno'
);
SET @sql := IF(@tem > 0, 'ALTER TABLE fiscal_documentos DROP INDEX idx_fiscal_documentos_aluno', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem_coluna := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'fiscal_documentos' AND COLUMN_NAME = 'aluno_id'
);
SET @sql_coluna := IF(@tem_coluna > 0, 'ALTER TABLE fiscal_documentos DROP COLUMN aluno_id', 'SELECT 1');
PREPARE stmt FROM @sql_coluna; EXECUTE stmt; DEALLOCATE PREPARE stmt;
