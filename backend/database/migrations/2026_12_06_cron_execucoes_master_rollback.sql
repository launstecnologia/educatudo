-- ROLLBACK da 2026_12_06_cron_execucoes_master.sql
-- Remove o histórico de execuções. Os agendamentos (cron_jobs) não são afetados.
--
-- ATENÇÃO: exporte a tabela antes de reverter, porque o histórico some junto:
--   mysqldump --no-create-info banco_master cron_execucoes > cron_execucoes_backup.sql

DROP TABLE IF EXISTS `cron_execucoes`;
