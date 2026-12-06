-- ROLLBACK da 2026_12_06_cron_jobs_execucoes_master.sql
-- Remove só o histórico dos crons gerenciados. Os agendamentos (cron_jobs) não são afetados.
-- Nunca apaga cron_execucoes (histórico da Fila IA).
--
-- ATENÇÃO: exporte a tabela antes de reverter, porque o histórico some junto:
--   mysqldump --no-create-info banco_master cron_jobs_execucoes > cron_jobs_execucoes_backup.sql

DROP TABLE IF EXISTS `cron_jobs_execucoes`;
