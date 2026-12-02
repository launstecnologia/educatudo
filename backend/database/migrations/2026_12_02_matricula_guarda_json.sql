-- Guarda do aluno informada na ficha da família (tipo, responsáveis e se há decisão).

SET @db := DATABASE();

SET @tem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'matricula_processos' AND COLUMN_NAME = 'guarda_json'
);
SET @sql := IF(
  @tem = 0,
  'ALTER TABLE matricula_processos ADD COLUMN `guarda_json` TEXT NULL DEFAULT NULL AFTER `aluno_nome_pai`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
