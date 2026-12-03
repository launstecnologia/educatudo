-- Rollback EducaShop MVP (tenant).

DROP TABLE IF EXISTS `educashop_pagamentos`;
DROP TABLE IF EXISTS `educashop_pedido_itens`;
DROP TABLE IF EXISTS `educashop_pedidos`;
DROP TABLE IF EXISTS `educashop_carrinho_itens`;
DROP TABLE IF EXISTS `educashop_carrinhos`;
DROP TABLE IF EXISTS `educashop_estoque_movimentos`;
DROP TABLE IF EXISTS `educashop_produtos`;
DROP TABLE IF EXISTS `educashop_config`;

-- Reverte ENUM (remove educashop). Charges já gravados com educashop precisam estar em 'outros' antes.
SET @fin_exists := (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'finance_charges'
);
SET @sql := IF(@fin_exists > 0,
  'UPDATE `finance_charges` SET `categoria` = ''outros'' WHERE `categoria` = ''educashop''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @enum_has := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'finance_charges'
    AND COLUMN_NAME = 'categoria'
    AND COLUMN_TYPE LIKE '%educashop%'
);
SET @sql := IF(@fin_exists > 0 AND @enum_has > 0,
  'ALTER TABLE `finance_charges` MODIFY COLUMN `categoria` ENUM(''mensalidade'',''matricula'',''material_didatico'',''uniforme'',''taxa'',''passeio'',''ingresso'',''evento'',''outros'') NOT NULL DEFAULT ''outros''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
