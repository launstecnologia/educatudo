-- Texto da situação gravado no boletim do Colag, por aluno, ano e componente.
-- Tenant. Sem escola_id. Idempotente.
-- Rollback: 2026_12_10_boletim_colag_situacao_rollback.sql

CREATE TABLE IF NOT EXISTS `boletim_colag_situacoes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `aluno_id` INT NOT NULL,
  `ano` SMALLINT NOT NULL,
  `referencia` VARCHAR(180) NOT NULL,
  `situacao` VARCHAR(80) NOT NULL,
  `usuario_id` INT NOT NULL DEFAULT 0,
  `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_boletim_colag_situacao` (`aluno_id`, `ano`, `referencia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
