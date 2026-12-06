-- ROLLBACK da 2026_12_06_cron_jobs_master.sql
-- Remove o agendamento gerenciado. Depois do rollback, os crons voltam a depender
-- só do crontab do servidor (ver cron/README.md, seção "Crons gerenciados").
--
-- ATENÇÃO: exporte a tabela antes de reverter (expressões, timeouts e status editados no Master
-- ficam só nela). Ex.: mysqldump --no-create-info banco_master cron_jobs > cron_jobs_backup.sql

DROP TABLE IF EXISTS `cron_jobs`;
