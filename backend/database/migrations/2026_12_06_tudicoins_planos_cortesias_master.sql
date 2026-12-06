-- MASTER apenas. TudiCoins por escola: planos B2B (pacote de cota mensal) e cortesias com validade.
--  * creditos_planos_escola            catálogo de planos da escola (cota aluno/professor/admin/escola)
--  * escolas_creditos_plano_atual      plano em vigor em cada escola (no máximo um)
--  * escolas_creditos_plano_historico  trilha de quem aplicou/removeu plano e quando
--  * escolas_creditos_cortesias        cortesias concedidas (bônus de TudiCoins ou módulo grátis por período)
-- Não confundir com escolas_creditos_planos / creditos_planos_catalogo (planos B2C legados de assinatura do aluno/professor):
-- aqui o plano é B2B, uma cota mensal por perfil aplicada à escola inteira.
-- Idempotente: pode rodar mais de uma vez.

CREATE TABLE IF NOT EXISTS `creditos_planos_escola` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nome` VARCHAR(120) NOT NULL,
  `descricao` VARCHAR(255) NULL DEFAULT NULL,
  `cota_aluno` DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
  `cota_professor` DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
  `cota_admin` DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
  `cota_escola` DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
  `modo_pool` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = escola paga o consumo de todos (carteira institucional)',
  `tabela_custo_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Tabela de preço aplicada junto com o plano (opcional)',
  `ativo` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cpe_ativo` (`ativo`),
  KEY `idx_cpe_tabela` (`tabela_custo_id`),
  CONSTRAINT `fk_cpe_tabela` FOREIGN KEY (`tabela_custo_id`) REFERENCES `creditos_tabela_custo` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'Planos B2B de TudiCoins aplicáveis a uma escola';

CREATE TABLE IF NOT EXISTS `escolas_creditos_plano_atual` (
  `escola_id` INT UNSIGNED NOT NULL,
  `plano_id` INT UNSIGNED NOT NULL,
  `aplicado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `aplicado_por` VARCHAR(120) NULL DEFAULT NULL,
  PRIMARY KEY (`escola_id`),
  KEY `idx_ecpa_plano` (`plano_id`),
  CONSTRAINT `fk_ecpa_plano` FOREIGN KEY (`plano_id`) REFERENCES `creditos_planos_escola` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'Plano B2B vigente por escola';

CREATE TABLE IF NOT EXISTS `escolas_creditos_plano_historico` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `escola_id` INT UNSIGNED NOT NULL,
  `plano_id` INT UNSIGNED NULL DEFAULT NULL,
  `plano_nome` VARCHAR(120) NOT NULL,
  `acao` ENUM('aplicado','removido') NOT NULL,
  `snapshot_json` TEXT NULL COMMENT 'Valores do plano no momento da aplicação',
  `observacao` VARCHAR(255) NULL DEFAULT NULL,
  `executado_por` VARCHAR(120) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ecph_escola` (`escola_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'Histórico de planos B2B aplicados/removidos por escola';

CREATE TABLE IF NOT EXISTS `escolas_creditos_cortesias` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `escola_id` INT UNSIGNED NOT NULL,
  `tipo` ENUM('bonus','modulo_gratis') NOT NULL,
  `alvo` ENUM('escola','aluno','professor','admin','todos') NOT NULL,
  `valor` DECIMAL(14,4) NULL DEFAULT NULL COMMENT 'Bônus: TudiCoins por carteira alvo',
  `modulo_keys` TEXT NULL COMMENT 'Módulo grátis: chaves separadas por vírgula; vazio = todos os módulos',
  `inicio_em` DATETIME NOT NULL,
  `fim_em` DATETIME NOT NULL,
  `motivo` VARCHAR(255) NULL DEFAULT NULL,
  `status` ENUM('ativa','cancelada') NOT NULL DEFAULT 'ativa',
  `usuarios_afetados` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_concedido` DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
  `criado_por` VARCHAR(120) NULL DEFAULT NULL,
  `cancelada_em` DATETIME NULL DEFAULT NULL,
  `cancelada_por` VARCHAR(120) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ecc_escola` (`escola_id`, `status`, `fim_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'Cortesias de TudiCoins por escola (bônus com validade ou módulo grátis por período)';
