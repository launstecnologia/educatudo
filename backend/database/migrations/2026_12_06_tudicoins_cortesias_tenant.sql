-- TENANT (banco de cada escola). Cortesias de TudiCoins concedidas pelo Master.
--  * carteira_cortesia_lotes     bônus com validade: lote por carteira, consumido antes da cota e do saldo comprado.
--                                A renovação mensal não mexe nos lotes; fora da janela inicio_em/expira_em o lote não conta.
--  * tudicoins_cortesias_modulo  janelas de módulo grátis: o item não debita TudiCoins enquanto a janela estiver aberta.
-- cortesia_id = id em escolas_creditos_cortesias (banco master).
-- Idempotente: pode rodar mais de uma vez.

CREATE TABLE IF NOT EXISTS `carteira_cortesia_lotes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cortesia_id` INT UNSIGNED NOT NULL,
  `user_type` ENUM('aluno','professor','escola','admin') NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `valor_inicial` DECIMAL(14,4) NOT NULL,
  `valor_restante` DECIMAL(14,4) NOT NULL,
  `inicio_em` DATETIME NOT NULL,
  `expira_em` DATETIME NOT NULL,
  `cancelado` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ccl_carteira` (`user_type`, `user_id`, `expira_em`),
  UNIQUE KEY `uk_ccl_cortesia_carteira` (`cortesia_id`, `user_type`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'Lotes de TudiCoins de cortesia com validade';

CREATE TABLE IF NOT EXISTS `tudicoins_cortesias_modulo` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cortesia_id` INT UNSIGNED NOT NULL,
  `alvo` ENUM('todos','aluno','professor','admin') NOT NULL DEFAULT 'todos',
  `modulo_keys` TEXT NULL COMMENT 'Chaves separadas por vírgula; vazio = todos os módulos',
  `inicio_em` DATETIME NOT NULL,
  `fim_em` DATETIME NOT NULL,
  `cancelada` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_tcm_cortesia` (`cortesia_id`),
  KEY `idx_tcm_janela` (`cancelada`, `inicio_em`, `fim_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'Janelas de módulo grátis (cortesia por período)';
