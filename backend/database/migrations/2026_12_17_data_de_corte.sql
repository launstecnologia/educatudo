-- Data de corte do lançamento por período (decisões 24 e 28 do Item 2, 11/12/2026).
-- Tenant. Idempotente. Volta: 2026_12_17_data_de_corte_rollback.sql.
--
-- 1) ano_letivo_periodos.prazo_lancamento: o prazo que a escola grava. Vazio = fim do período + 7 dias.
-- 2) config_layout 'prazo_lancamento_desde' = o dia em que esta migração roda (o deploy).
--    Decisão 28: só ganham corte os períodos cujo fim + 7 cai nesse dia ou depois; os anteriores
--    ficam "sem corte" até a escola gravar um prazo. Nenhum dado de nota, chamada ou falta muda.
-- 3) lancamento_excecoes: a exceção por turma e matéria, com prazo, motivo e log.

SET @db := DATABASE();
SET @col := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'ano_letivo_periodos' AND COLUMN_NAME = 'prazo_lancamento'
);
SET @sql := IF(
  @col = 0,
  'ALTER TABLE `ano_letivo_periodos`
     ADD COLUMN `prazo_lancamento` DATE NULL DEFAULT NULL
       COMMENT ''Prazo de lançamento (corte). Vazio = fim + 7 dias''
     AFTER `data_fim`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO config_layout (config_key, config_value)
VALUES ('prazo_lancamento_desde', DATE_FORMAT(CURDATE(), '%Y-%m-%d'))
ON DUPLICATE KEY UPDATE config_value = config_value;

CREATE TABLE IF NOT EXISTS `lancamento_excecoes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `turma_id` INT NOT NULL,
  `materia_id` INT NOT NULL,
  `ano_letivo` SMALLINT UNSIGNED NOT NULL,
  `periodo_numero` TINYINT UNSIGNED NOT NULL,
  `ate` DATE NOT NULL COMMENT 'Último dia em que a exceção libera o lançamento',
  `motivo` TEXT NOT NULL,
  `criado_por` INT NULL,
  `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revogado_por` INT NULL,
  `revogado_em` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_lancamento_excecoes_busca` (`turma_id`, `materia_id`, `ano_letivo`, `periodo_numero`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
