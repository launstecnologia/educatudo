-- Rollback de 2026_12_06_financeiro_regua_mensagens.
-- DROP justificado: as duas tabelas e as duas colunas são só desta migration (modelos, etapas,
-- chave geral da régua e etapa do log). Perde os textos que a escola editou e as etapas que configurou.
-- O ENUM de billing_message_log.canal continua aceitando 'sms': estreitar o enum falharia se já
-- existirem registros de SMS, e um valor a mais no enum não prejudica a versão antiga.

SET @db := DATABASE();

DROP TABLE IF EXISTS financeiro_regua_etapas;
DROP TABLE IF EXISTS financeiro_modelos_mensagem;

SET @tem_cfg := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_config');
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_config' AND COLUMN_NAME = 'regua_ativa');
SET @sql := IF(@tem_cfg = 0 OR @has = 0, 'SELECT 1',
  'ALTER TABLE finance_config DROP COLUMN regua_ativa');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @tem_log := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'billing_message_log');

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'billing_message_log' AND INDEX_NAME = 'idx_billing_log_etapa');
SET @sql := IF(@tem_log = 0 OR @has = 0, 'SELECT 1',
  'ALTER TABLE billing_message_log DROP KEY idx_billing_log_etapa');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'billing_message_log' AND COLUMN_NAME = 'etapa_id');
SET @sql := IF(@tem_log = 0 OR @has = 0, 'SELECT 1',
  'ALTER TABLE billing_message_log DROP COLUMN etapa_id');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
