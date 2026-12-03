-- Tenant: EducaShop MVP — catálogo, estoque, carrinho, pedidos e categoria financeira.

CREATE TABLE IF NOT EXISTS `educashop_config` (
  `id` INT NOT NULL PRIMARY KEY,
  `nome_loja` VARCHAR(120) NOT NULL DEFAULT 'EducaShop',
  `ativa` TINYINT(1) NOT NULL DEFAULT 0,
  `pedido_minimo_centavos` INT NOT NULL DEFAULT 0,
  `prazo_reserva_minutos` INT NOT NULL DEFAULT 30,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `educashop_config` (`id`, `nome_loja`, `ativa`, `pedido_minimo_centavos`, `prazo_reserva_minutos`)
VALUES (1, 'EducaShop', 0, 0, 30);

CREATE TABLE IF NOT EXISTS `educashop_produtos` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(200) NOT NULL,
  `slug` VARCHAR(220) NOT NULL,
  `tipo` ENUM('fisico','digital','servico') NOT NULL DEFAULT 'fisico',
  `descricao_curta` VARCHAR(500) NULL,
  `descricao` TEXT NULL,
  `sku` VARCHAR(64) NULL,
  `preco_centavos` INT NOT NULL DEFAULT 0,
  `controla_estoque` TINYINT(1) NOT NULL DEFAULT 1,
  `estoque_fisico` INT NOT NULL DEFAULT 0,
  `estoque_reservado` INT NOT NULL DEFAULT 0,
  `estoque_minimo` INT NOT NULL DEFAULT 0,
  `status` ENUM('rascunho','ativo','inativo','arquivado') NOT NULL DEFAULT 'rascunho',
  `destaque` TINYINT(1) NOT NULL DEFAULT 0,
  `imagem_url` VARCHAR(512) NULL,
  `entrega_tipo` ENUM('retirada','digital','servico') NOT NULL DEFAULT 'retirada',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_educashop_produtos_slug` (`slug`),
  KEY `idx_educashop_produtos_status` (`status`),
  KEY `idx_educashop_produtos_tipo` (`tipo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educashop_estoque_movimentos` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `produto_id` INT NOT NULL,
  `tipo` ENUM('entrada','saida','ajuste','reserva','libera_reserva','baixa_venda') NOT NULL,
  `quantidade` INT NOT NULL,
  `saldo_fisico_apos` INT NOT NULL DEFAULT 0,
  `saldo_reservado_apos` INT NOT NULL DEFAULT 0,
  `pedido_id` INT NULL,
  `motivo` VARCHAR(255) NULL,
  `usuario_tipo` VARCHAR(32) NULL,
  `usuario_id` INT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_educashop_est_prod` (`produto_id`),
  KEY `idx_educashop_est_pedido` (`pedido_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educashop_carrinhos` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `comprador_tipo` ENUM('aluno') NOT NULL DEFAULT 'aluno',
  `comprador_id` INT NOT NULL,
  `status` ENUM('aberto','checkout','convertido','abandonado') NOT NULL DEFAULT 'aberto',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_educashop_carrinho_comprador` (`comprador_tipo`, `comprador_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educashop_carrinho_itens` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `carrinho_id` INT NOT NULL,
  `produto_id` INT NOT NULL,
  `quantidade` INT NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_educashop_carrinho_item` (`carrinho_id`, `produto_id`),
  KEY `idx_educashop_carrinho_item_prod` (`produto_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educashop_pedidos` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `numero` VARCHAR(32) NOT NULL,
  `comprador_tipo` ENUM('aluno') NOT NULL DEFAULT 'aluno',
  `comprador_id` INT NOT NULL,
  `status_comercial` ENUM('confirmado','cancelado','concluido') NOT NULL DEFAULT 'confirmado',
  `status_financeiro` ENUM('pendente','pago','vencido','cancelado') NOT NULL DEFAULT 'pendente',
  `status_atendimento` ENUM('nao_iniciado','separacao','retirada','entregue','cancelado') NOT NULL DEFAULT 'nao_iniciado',
  `subtotal_centavos` INT NOT NULL DEFAULT 0,
  `total_centavos` INT NOT NULL DEFAULT 0,
  `finance_charge_id` INT NULL,
  `asaas_payment_id` VARCHAR(64) NULL,
  `checkout_url` VARCHAR(1024) NULL,
  `billing_type` VARCHAR(32) NULL,
  `reserva_expira_em` DATETIME NULL,
  `pago_em` DATETIME NULL,
  `observacoes` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_educashop_pedidos_numero` (`numero`),
  UNIQUE KEY `uk_educashop_pedidos_asaas` (`asaas_payment_id`),
  KEY `idx_educashop_pedidos_comprador` (`comprador_tipo`, `comprador_id`),
  KEY `idx_educashop_pedidos_fin` (`status_financeiro`),
  KEY `idx_educashop_pedidos_reserva` (`reserva_expira_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educashop_pedido_itens` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `pedido_id` INT NOT NULL,
  `produto_id` INT NOT NULL,
  `nome_snapshot` VARCHAR(200) NOT NULL,
  `sku_snapshot` VARCHAR(64) NULL,
  `tipo_snapshot` VARCHAR(32) NOT NULL,
  `quantidade` INT NOT NULL,
  `preco_unitario_centavos` INT NOT NULL,
  `total_centavos` INT NOT NULL,
  KEY `idx_educashop_pit_pedido` (`pedido_id`),
  KEY `idx_educashop_pit_prod` (`produto_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educashop_pagamentos` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `pedido_id` INT NOT NULL,
  `billing_type` VARCHAR(32) NOT NULL DEFAULT 'PIX',
  `valor_centavos` INT NOT NULL,
  `status` ENUM('pending','paid','expired','cancelled') NOT NULL DEFAULT 'pending',
  `asaas_payment_id` VARCHAR(64) NULL,
  `pix_payload` TEXT NULL,
  `pix_qrcode` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `paid_at` DATETIME NULL,
  UNIQUE KEY `uk_educashop_pag_asaas` (`asaas_payment_id`),
  KEY `idx_educashop_pag_pedido` (`pedido_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- finance_charges: inclui categoria educashop (idempotente)
SET @fin_exists := (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'finance_charges'
);
SET @enum_has := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'finance_charges'
    AND COLUMN_NAME = 'categoria'
    AND COLUMN_TYPE LIKE '%educashop%'
);
SET @sql := IF(@fin_exists > 0 AND @enum_has = 0,
  'ALTER TABLE `finance_charges` MODIFY COLUMN `categoria` ENUM(''mensalidade'',''matricula'',''material_didatico'',''uniforme'',''taxa'',''passeio'',''ingresso'',''evento'',''outros'',''educashop'') NOT NULL DEFAULT ''outros''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
