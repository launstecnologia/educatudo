-- Tenant: ajustes do CNAB BB para a homologação com o banco.
-- 1) Datas de juros e multa no título, para respeitar os dias de carência do Financeiro
--    (Segmentos P e R). Títulos antigos ficam com NULL: a remessa usa o dia seguinte ao vencimento.
-- 2) Um título ativo por parcela, em vez de um título por parcela para sempre: depois de
--    rejeitado ou cancelado no banco, a parcela pode receber um título novo.

SET @db := DATABASE();

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_titulos' AND COLUMN_NAME = 'data_juros');
SET @sql := IF(@has > 0, 'SELECT 1',
  'ALTER TABLE cnab_titulos ADD COLUMN data_juros DATE NULL AFTER valor_juros_dia');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_titulos' AND COLUMN_NAME = 'data_multa');
SET @sql := IF(@has > 0, 'SELECT 1',
  'ALTER TABLE cnab_titulos ADD COLUMN data_multa DATE NULL AFTER valor_multa');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- origem_ativa = 1 enquanto o título vale; NULL quando rejeitado/cancelado (NULL não conflita no índice único).
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_titulos' AND COLUMN_NAME = 'origem_ativa');
SET @sql := IF(@has > 0, 'SELECT 1',
  'ALTER TABLE cnab_titulos ADD COLUMN origem_ativa TINYINT GENERATED ALWAYS AS (IF(status_bancario IN (''cancelado'',''rejeitado''), NULL, 1)) STORED');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_titulos' AND INDEX_NAME = 'uk_cnab_titulo_origem_ativa');
SET @sql := IF(@has > 0, 'SELECT 1',
  'ALTER TABLE cnab_titulos ADD UNIQUE KEY uk_cnab_titulo_origem_ativa (origem_tipo, origem_id, carteira_id, origem_ativa)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cnab_titulos' AND INDEX_NAME = 'uk_cnab_titulo_origem_ativo');
SET @sql := IF(@has = 0, 'SELECT 1', 'ALTER TABLE cnab_titulos DROP INDEX uk_cnab_titulo_origem_ativo');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
