-- Desfaz 2026_12_10_boletim_colag_situacao_resultado.sql.
-- Só remove a coluna do resultado final. A situação gravada permanece.

SET @db := DATABASE();
SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @db
     AND TABLE_NAME = 'boletim_colag_situacoes'
     AND COLUMN_NAME = 'resultado_final'
);
SET @sql := IF(@has = 1,
  'ALTER TABLE boletim_colag_situacoes DROP COLUMN resultado_final',
  'SELECT 1');
PREPARE stmt_boletim_colag_resultado_rollback FROM @sql;
EXECUTE stmt_boletim_colag_resultado_rollback;
DEALLOCATE PREPARE stmt_boletim_colag_resultado_rollback;
