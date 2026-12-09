-- Desfaz turma.unidade_id e o vínculo do usuário com a unidade.
-- Não apaga unidades nem alunos.unidade_id, que já existiam.

SET @db := DATABASE();

SET @has_fk := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'usuarios_unidades'
    AND CONSTRAINT_NAME = 'fk_usuarios_unidades_unidade' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql := IF(@has_fk = 0, 'SELECT 1',
  'ALTER TABLE usuarios_unidades DROP FOREIGN KEY fk_usuarios_unidades_unidade');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has_fk := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'usuarios_unidades'
    AND CONSTRAINT_NAME = 'fk_usuarios_unidades_usuario' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql := IF(@has_fk = 0, 'SELECT 1',
  'ALTER TABLE usuarios_unidades DROP FOREIGN KEY fk_usuarios_unidades_usuario');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

DROP TABLE IF EXISTS `usuarios_unidades`;

SET @has_fk := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'turmas'
    AND CONSTRAINT_NAME = 'fk_turmas_unidade' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql := IF(@has_fk = 0, 'SELECT 1',
  'ALTER TABLE turmas DROP FOREIGN KEY fk_turmas_unidade');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'turmas' AND INDEX_NAME = 'idx_turmas_unidade'
);
SET @sql := IF(@has = 0, 'SELECT 1',
  'ALTER TABLE turmas DROP INDEX idx_turmas_unidade');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'turmas' AND COLUMN_NAME = 'unidade_id'
);
SET @sql := IF(@has = 0, 'SELECT 1',
  'ALTER TABLE turmas DROP COLUMN unidade_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
