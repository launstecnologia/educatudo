-- MASTER apenas (nome contém "master"). Banco administrativo.
-- Token da conta de revenda da Focus NFe, usado pelo Educa Fiscal para cadastrar a empresa
-- e o certificado A1 de cada escola. Cifrado com MasterSecretVault (MASTER_ENCRYPTION_KEY).

CREATE TABLE IF NOT EXISTS `focus_nfe_master_config` (
  `id` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `token_revenda_encrypted` TEXT NULL COMMENT 'Token de revenda Focus (criptografado)',
  `token_final` CHAR(4) NULL COMMENT 'Últimos 4 caracteres, só para conferência na tela',
  `ultimo_teste_ok` TINYINT(1) NULL,
  `ultimo_teste_em` DATETIME NULL,
  `ultimo_teste_msg` VARCHAR(255) NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `focus_nfe_master_config` (`id`) VALUES (1);
