-- EducaShop PDV: comprador aluno ou responsável + vínculo do aluno para financeiro
SET @col_tipo := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'educashop_pedidos'
    AND COLUMN_NAME = 'comprador_tipo'
);
SET @sql := IF(@col_tipo > 0,
  'ALTER TABLE `educashop_pedidos` MODIFY COLUMN `comprador_tipo` ENUM(''aluno'',''pai'') NOT NULL DEFAULT ''aluno''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_vinculo := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'educashop_pedidos'
    AND COLUMN_NAME = 'aluno_vinculo_id'
);
SET @sql := IF(@col_vinculo = 0 AND @col_tipo > 0,
  'ALTER TABLE `educashop_pedidos` ADD COLUMN `aluno_vinculo_id` INT NULL AFTER `comprador_id`, ADD KEY `idx_educashop_pedidos_aluno_vinculo` (`aluno_vinculo_id`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_origem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'educashop_pedidos'
    AND COLUMN_NAME = 'origem'
);
SET @sql := IF(@col_origem = 0 AND @col_tipo > 0,
  'ALTER TABLE `educashop_pedidos` ADD COLUMN `origem` VARCHAR(32) NOT NULL DEFAULT ''online'' AFTER `observacoes`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
