-- MASTER apenas. Histórico de execuções dos crons: uma linha por disparo.
-- Gravado por cron/executar_agendados.php (início e fim de cada job) e lido em Master > Crons > Logs.
-- Excluir um cron apaga o histórico dele (ON DELETE CASCADE).

CREATE TABLE IF NOT EXISTS `cron_execucoes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cron_job_id` INT UNSIGNED NOT NULL,
  `script` VARCHAR(64) NOT NULL,
  `motivo` ENUM('agendado','manual') NOT NULL,
  `inicio` DATETIME NOT NULL,
  `fim` DATETIME NULL,
  `status` ENUM('rodando','ok','erro','timeout') NOT NULL DEFAULT 'rodando',
  `codigo_saida` INT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cron_execucoes_job` (`cron_job_id`, `id`),
  CONSTRAINT `fk_cron_execucoes_job` FOREIGN KEY (`cron_job_id`) REFERENCES `cron_jobs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Histórico de execuções dos crons (cron/executar_agendados.php)';
