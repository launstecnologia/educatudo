-- Resultado final gravado no boletim do Colag, na mesma linha da situação.
-- Tenant. Sem escola_id. Idempotente. Roda depois de 2026_12_10_boletim_colag_situacao.sql.
-- Rollback: 2026_12_10_boletim_colag_situacao_resultado_rollback.sql

SET @db := DATABASE();
SET @tem := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
   WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'boletim_colag_situacoes'
);
SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @db
     AND TABLE_NAME = 'boletim_colag_situacoes'
     AND COLUMN_NAME = 'resultado_final'
);
SET @sql := IF(@tem = 1 AND @has = 0,
  'ALTER TABLE boletim_colag_situacoes ADD COLUMN resultado_final DECIMAL(4,1) NULL DEFAULT NULL AFTER situacao',
  'SELECT 1');
PREPARE stmt_boletim_colag_resultado FROM @sql;
EXECUTE stmt_boletim_colag_resultado;
DEALLOCATE PREPARE stmt_boletim_colag_resultado;
