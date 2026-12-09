-- Tenant: liga a nota fiscal ao aluno para o portal dos pais.
-- Sem esta coluna o responsável não recebe documento. Não guarda CPF nem token.

SET @db := DATABASE();

SET @tem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'fiscal_documentos' AND COLUMN_NAME = 'aluno_id'
);
SET @sql := IF(
  @tem = 0,
  'ALTER TABLE fiscal_documentos ADD COLUMN aluno_id INT NULL DEFAULT NULL AFTER emitido_em, ADD KEY idx_fiscal_documentos_aluno (aluno_id, situacao)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
