-- Parecer do Item 1, ponto 9b: texto da deliberação para os documentos oficiais.
-- A justificativa continua registro interno; só texto_documento sai na ficha individual.
-- Campo opcional, vazio por padrão (nada é impresso). Tenant. Idempotente.
-- Rollback: 2026_12_11_conselho_texto_documento_rollback.sql

SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'conselho_deliberacoes'
                   AND COLUMN_NAME = 'texto_documento');
SET @sql := IF(@existe = 0,
  'ALTER TABLE conselho_deliberacoes ADD COLUMN texto_documento TEXT NULL AFTER justificativa',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
