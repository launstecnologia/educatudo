-- Tenant: conta bancária e carteira CNAB vinculadas a uma unidade existente.
-- Isolamento pelo banco da escola. Sem coluna escola_id. Não cria tabela de unidades nem de beneficiário.
-- Razão social, CNPJ e endereço passam a vir de `unidades`. As colunas de beneficiário antigas
-- ficam só para contas ainda não vinculadas e por isso aceitam NULL.
-- Não altera títulos, remessas nem cobranças já emitidos.

SET @db := DATABASE();

-- bancario_contas.unidade_id
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND COLUMN_NAME = 'unidade_id');
SET @sql := IF(@has > 0, 'SELECT 1',
  'ALTER TABLE bancario_contas ADD COLUMN unidade_id INT NULL AFTER id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND INDEX_NAME = 'idx_bancario_contas_unidade');
SET @sql := IF(@has > 0, 'SELECT 1',
  'ALTER TABLE bancario_contas ADD KEY idx_bancario_contas_unidade (unidade_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- bancario_contas.tipo_conta
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND COLUMN_NAME = 'tipo_conta');
SET @sql := IF(@has > 0, 'SELECT 1',
  "ALTER TABLE bancario_contas ADD COLUMN tipo_conta ENUM('corrente','poupanca','pagamento') NOT NULL DEFAULT 'corrente' AFTER digito_conta");
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- bancario_contas.finalidade
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND COLUMN_NAME = 'finalidade');
SET @sql := IF(@has > 0, 'SELECT 1',
  'ALTER TABLE bancario_contas ADD COLUMN finalidade VARCHAR(120) NULL AFTER tipo_conta');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- bancario_contas.documento_beneficiario: legado, aceita NULL
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND COLUMN_NAME = 'documento_beneficiario' AND IS_NULLABLE = 'NO');
SET @sql := IF(@has = 0, 'SELECT 1',
  'ALTER TABLE bancario_contas MODIFY documento_beneficiario VARCHAR(20) NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- FK para unidades, só quando a tabela existe no tenant
SET @tem_unidades := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
                      WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'unidades');
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bancario_contas' AND CONSTRAINT_NAME = 'fk_bancario_contas_unidade');
SET @sql := IF(@tem_unidades = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE bancario_contas ADD CONSTRAINT fk_bancario_contas_unidade FOREIGN KEY (unidade_id) REFERENCES unidades (id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- cnab_carteiras (só se o CNAB já foi instalado)
SET @tem_cnab := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
                  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_carteiras');

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_carteiras' AND COLUMN_NAME = 'unidade_id');
SET @sql := IF(@tem_cnab = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE cnab_carteiras ADD COLUMN unidade_id INT NULL AFTER bancario_conta_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_carteiras' AND INDEX_NAME = 'idx_cnab_carteiras_unidade');
SET @sql := IF(@tem_cnab = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE cnab_carteiras ADD KEY idx_cnab_carteiras_unidade (unidade_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_carteiras' AND COLUMN_NAME = 'documento_beneficiario' AND IS_NULLABLE = 'NO');
SET @sql := IF(@tem_cnab = 0 OR @has = 0, 'SELECT 1',
  'ALTER TABLE cnab_carteiras MODIFY documento_beneficiario VARCHAR(20) NULL, MODIFY nome_beneficiario VARCHAR(200) NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_carteiras' AND CONSTRAINT_NAME = 'fk_cnab_carteiras_unidade');
SET @sql := IF(@tem_cnab = 0 OR @tem_unidades = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE cnab_carteiras ADD CONSTRAINT fk_cnab_carteiras_unidade FOREIGN KEY (unidade_id) REFERENCES unidades (id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
