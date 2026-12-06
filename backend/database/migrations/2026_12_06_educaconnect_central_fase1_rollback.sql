-- Rollback Fase 1 EducaConnect (colunas de lista/protocolo).
-- Atenção: DROP COLUMN perde dados de protocolo/preview/não lidas/prioridade;
-- reexecução da migration reconstrói protocolo/preview via backfill, mas não recupera nao_lidas históricas.
SET @db := DATABASE();

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas');

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND INDEX_NAME='idx_ec_conversas_lista');
SET @sql := IF(@has>0 AND @idx>0,
  "ALTER TABLE ec_conversas DROP KEY `idx_ec_conversas_lista`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND INDEX_NAME='uq_ec_conversas_protocolo');
SET @sql := IF(@has>0 AND @idx>0,
  "ALTER TABLE ec_conversas DROP KEY `uq_ec_conversas_protocolo`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='prioridade');
SET @sql := IF(@has>0 AND @col>0,
  "ALTER TABLE ec_conversas DROP COLUMN `prioridade`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='nao_lidas');
SET @sql := IF(@has>0 AND @col>0,
  "ALTER TABLE ec_conversas DROP COLUMN `nao_lidas`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='ultima_mensagem_resumo');
SET @sql := IF(@has>0 AND @col>0,
  "ALTER TABLE ec_conversas DROP COLUMN `ultima_mensagem_resumo`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='ultima_mensagem_em');
SET @sql := IF(@has>0 AND @col>0,
  "ALTER TABLE ec_conversas DROP COLUMN `ultima_mensagem_em`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='protocolo');
SET @sql := IF(@has>0 AND @col>0,
  "ALTER TABLE ec_conversas DROP COLUMN `protocolo`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
