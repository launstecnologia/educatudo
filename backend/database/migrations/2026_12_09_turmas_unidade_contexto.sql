-- Turma passa a pertencer a uma unidade. O aluno da turma principal acompanha.
-- Quem pode ver só alguns campi fica em usuarios_unidades.
-- Turma em que todos os alunos já estão na mesma unidade recebe essa unidade.
-- Turma misturada fica sem unidade até a escola escolher. Não copia o primeiro aluno.
-- Idempotente. Rollback: 2026_12_09_turmas_unidade_contexto_rollback.sql

SET @db := DATABASE();

SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'turmas' AND COLUMN_NAME = 'unidade_id'
);
SET @sql := IF(@has > 0, 'SELECT 1',
  'ALTER TABLE turmas ADD COLUMN unidade_id INT NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'turmas' AND INDEX_NAME = 'idx_turmas_unidade'
);
SET @sql := IF(@has > 0, 'SELECT 1',
  'ALTER TABLE turmas ADD KEY idx_turmas_unidade (unidade_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has_fk := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'turmas'
    AND CONSTRAINT_NAME = 'fk_turmas_unidade' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @tem_unidades := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'unidades'
);
SET @sql := IF(@has_fk > 0 OR @tem_unidades = 0, 'SELECT 1',
  'ALTER TABLE turmas ADD CONSTRAINT fk_turmas_unidade FOREIGN KEY (unidade_id) REFERENCES unidades (id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS `usuarios_unidades` (
  `usuario_id` INT NOT NULL,
  `unidade_id` INT NOT NULL,
  PRIMARY KEY (`usuario_id`, `unidade_id`),
  KEY `idx_usuarios_unidades_unidade` (`unidade_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @has_fk := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'usuarios_unidades'
    AND CONSTRAINT_NAME = 'fk_usuarios_unidades_usuario' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @tem_usuarios := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'usuarios'
);
SET @sql := IF(@has_fk > 0 OR @tem_usuarios = 0, 'SELECT 1',
  'ALTER TABLE usuarios_unidades ADD CONSTRAINT fk_usuarios_unidades_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE CASCADE');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has_fk := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'usuarios_unidades'
    AND CONSTRAINT_NAME = 'fk_usuarios_unidades_unidade' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql := IF(@has_fk > 0 OR @tem_unidades = 0, 'SELECT 1',
  'ALTER TABLE usuarios_unidades ADD CONSTRAINT fk_usuarios_unidades_unidade FOREIGN KEY (unidade_id) REFERENCES unidades (id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @tem_aluno_unidade := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'alunos' AND COLUMN_NAME = 'unidade_id'
);
SET @sql := IF(@tem_unidades = 0 OR @tem_aluno_unidade = 0, 'SELECT 1',
  'UPDATE turmas t
   INNER JOIN (
     SELECT turma_id, MIN(unidade_id) AS unidade_id
     FROM alunos
     WHERE turma_id IS NOT NULL
     GROUP BY turma_id
     HAVING COUNT(*) > 0
        AND SUM(CASE WHEN unidade_id IS NULL OR unidade_id = 0 THEN 1 ELSE 0 END) = 0
        AND COUNT(DISTINCT unidade_id) = 1
   ) x ON x.turma_id = t.id
   SET t.unidade_id = x.unidade_id
   WHERE t.unidade_id IS NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@tem_aluno_unidade = 0, 'SELECT 1',
  'UPDATE alunos a
   INNER JOIN turmas t ON t.id = a.turma_id
   SET a.unidade_id = t.unidade_id
   WHERE t.unidade_id IS NOT NULL AND t.unidade_id > 0
     AND (a.unidade_id IS NULL OR a.unidade_id <> t.unidade_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
