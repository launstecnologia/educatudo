-- Horários de visita da esteira: a coordenação libera ou trava; a recepção marca o lead.

CREATE TABLE IF NOT EXISTS `matricula_visita_agenda` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `inicio` DATETIME NOT NULL,
  `fim` DATETIME NOT NULL,
  `situacao` ENUM('liberado','travado') NOT NULL DEFAULT 'liberado',
  `processo_id` INT UNSIGNED NULL DEFAULT NULL,
  `criado_por` INT NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_visita_agenda_inicio` (`inicio`),
  KEY `idx_visita_agenda_processo` (`processo_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
