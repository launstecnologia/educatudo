-- Rollback de 2026_12_06_bancario_contas_unidade.
-- Remove o vínculo com a unidade. Contas vinculadas recebem o CNPJ e a razão social da unidade
-- nas colunas legadas antes de voltarem a ser NOT NULL, para não perder o beneficiário.
-- unidade_id, tipo_conta e finalidade nasceram nesta migration e são descartados de propósito.
-- Unidade sem CNPJ deixa a coluna legada com '' (ela volta a ser NOT NULL).

SET @db := DATABASE();
SET @tem_unidades := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
                      WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'unidades');

-- cnab_carteiras
SET @tem_coluna := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_carteiras' AND COLUMN_NAME = 'unidade_id');

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_carteiras' AND CONSTRAINT_NAME = 'fk_cnab_carteiras_unidade');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE cnab_carteiras DROP FOREIGN KEY fk_cnab_carteiras_unidade');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@tem_coluna = 0 OR @tem_unidades = 0, 'SELECT 1',
  "UPDATE cnab_carteiras c INNER JOIN unidades u ON u.id = c.unidade_id
   SET c.documento_beneficiario = COALESCE(NULLIF(c.documento_beneficiario, ''), LEFT(REGEXP_REPLACE(COALESCE(u.cnpj, ''), '[^0-9]', ''), 20)),
       c.nome_beneficiario = COALESCE(NULLIF(c.nome_beneficiario, ''), LEFT(COALESCE(NULLIF(u.razao_social, ''), u.nome), 200))");
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_carteiras' AND COLUMN_NAME = 'documento_beneficiario' AND IS_NULLABLE = 'YES');
SET @sql := IF(@has = 0, 'SELECT 1',
  "UPDATE cnab_carteiras SET documento_beneficiario = COALESCE(documento_beneficiario, ''), nome_beneficiario = COALESCE(nome_beneficiario, '')");
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql := IF(@has = 0, 'SELECT 1',
  'ALTER TABLE cnab_carteiras MODIFY documento_beneficiario VARCHAR(20) NOT NULL, MODIFY nome_beneficiario VARCHAR(200) NOT NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_carteiras' AND INDEX_NAME = 'idx_cnab_carteiras_unidade');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE cnab_carteiras DROP KEY idx_cnab_carteiras_unidade');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@tem_coluna = 0, 'SELECT 1', 'ALTER TABLE cnab_carteiras DROP COLUMN unidade_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- bancario_contas
SET @tem_coluna := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND COLUMN_NAME = 'unidade_id');

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND CONSTRAINT_NAME = 'fk_bancario_contas_unidade');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE bancario_contas DROP FOREIGN KEY fk_bancario_contas_unidade');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@tem_coluna = 0 OR @tem_unidades = 0, 'SELECT 1',
  "UPDATE bancario_contas c INNER JOIN unidades u ON u.id = c.unidade_id
   SET c.documento_beneficiario = COALESCE(NULLIF(c.documento_beneficiario, ''), REGEXP_REPLACE(COALESCE(u.cnpj, ''), '[^0-9]', ''))");
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND COLUMN_NAME = 'documento_beneficiario' AND IS_NULLABLE = 'YES');
SET @sql := IF(@has = 0, 'SELECT 1',
  "UPDATE bancario_contas SET documento_beneficiario = '' WHERE documento_beneficiario IS NULL");
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql := IF(@has = 0, 'SELECT 1',
  'ALTER TABLE bancario_contas MODIFY documento_beneficiario VARCHAR(20) NOT NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND COLUMN_NAME = 'finalidade');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE bancario_contas DROP COLUMN finalidade');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND COLUMN_NAME = 'tipo_conta');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE bancario_contas DROP COLUMN tipo_conta');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND INDEX_NAME = 'idx_bancario_contas_unidade');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE bancario_contas DROP KEY idx_bancario_contas_unidade');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@tem_coluna = 0, 'SELECT 1', 'ALTER TABLE bancario_contas DROP COLUMN unidade_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
