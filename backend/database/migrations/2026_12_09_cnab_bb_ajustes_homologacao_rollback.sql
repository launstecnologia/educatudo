-- Rollback de 2026_12_09_cnab_bb_ajustes_homologacao.
-- Remove as datas (valores de juros e multa continuam no título) e volta ao índice de um título por parcela.
-- Se alguma parcela já tiver um título rejeitado/cancelado e outro novo, o índice antigo não cabe:
-- o rollback para com erro de chave duplicada antes de remover o índice novo. Resolva os títulos antes.

SET @db := DATABASE();

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_titulos' AND COLUMN_NAME = 'data_juros');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE cnab_titulos DROP COLUMN data_juros');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_titulos' AND COLUMN_NAME = 'data_multa');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE cnab_titulos DROP COLUMN data_multa');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_titulos' AND INDEX_NAME = 'uk_cnab_titulo_origem_ativo');
SET @sql := IF(@has > 0, 'SELECT 1',
  'ALTER TABLE cnab_titulos ADD UNIQUE KEY uk_cnab_titulo_origem_ativo (origem_tipo, origem_id, carteira_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_titulos' AND INDEX_NAME = 'uk_cnab_titulo_origem_ativa');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE cnab_titulos DROP INDEX uk_cnab_titulo_origem_ativa');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_titulos' AND COLUMN_NAME = 'origem_ativa');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE cnab_titulos DROP COLUMN origem_ativa');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
