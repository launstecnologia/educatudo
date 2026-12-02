-- Saúde e emergência informadas pela família na ficha de matrícula.

SET @db := DATABASE();

SET @tem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'matricula_processos' AND COLUMN_NAME = 'saude_json'
);
SET @sql := IF(
  @tem = 0,
  'ALTER TABLE matricula_processos ADD COLUMN `saude_json` TEXT NULL DEFAULT NULL AFTER `guarda_json`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
