-- Decisão 27 do Item 2 (11/12/2026): lista automática da recuperação do período.
-- Tenant. Idempotente. Volta: 2026_12_17_recuperacao_automatica_rollback.sql.
-- Eventos que já existem ficam com lista_automatica = 0 (a lista feita à mão). Só os novos são automáticos.

SET @db := DATABASE();
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'eventos_avaliativos' AND COLUMN_NAME = 'lista_automatica');
SET @sql := IF(@col = 0,
  'ALTER TABLE `eventos_avaliativos` ADD COLUMN `lista_automatica` TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''Decisão 27: lista da recuperação do período pela média da Regra''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS `eventos_avaliativos_alunos_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `evento_id` INT NOT NULL,
  `aluno_id` INT NOT NULL,
  `materia_id` INT NOT NULL,
  `acao` VARCHAR(30) NOT NULL COMMENT 'posto, tirado, entrou_automatico, saiu_automatico',
  `motivo` TEXT NULL,
  `usuario_id` INT NULL,
  `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ev_alunos_log_evento` (`evento_id`, `aluno_id`, `materia_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
