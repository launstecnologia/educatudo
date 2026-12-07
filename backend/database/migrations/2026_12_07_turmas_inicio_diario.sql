-- Período sem diário eletrônico: data a partir da qual a turma entra no diário/chamadas.
-- Tenant. Idempotente. Rollback: 2026_12_07_turmas_inicio_diario_rollback.sql

SET @db := DATABASE();

SET @col := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'turmas' AND COLUMN_NAME = 'inicio_diario'
);
SET @sql := IF(@col = 0,
  'ALTER TABLE `turmas` ADD COLUMN `inicio_diario` DATE NULL COMMENT ''Aulas anteriores não entram em pendências de diário/fechamento'' AFTER `ano_letivo_id`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;