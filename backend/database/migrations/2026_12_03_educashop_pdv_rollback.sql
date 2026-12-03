-- Rollback EducaShop PDV
UPDATE `educashop_pedidos`
SET `comprador_tipo` = 'aluno',
    `comprador_id` = COALESCE(`aluno_vinculo_id`, `comprador_id`)
WHERE `comprador_tipo` = 'pai';

SET @col_origem := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'educashop_pedidos'
    AND COLUMN_NAME = 'origem'
);
SET @sql := IF(@col_origem > 0,
  'ALTER TABLE `educashop_pedidos` DROP COLUMN `origem`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx_vinculo := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'educashop_pedidos'
    AND INDEX_NAME = 'idx_educashop_pedidos_aluno_vinculo'
);
SET @sql := IF(@idx_vinculo > 0,
  'ALTER TABLE `educashop_pedidos` DROP INDEX `idx_educashop_pedidos_aluno_vinculo`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_vinculo := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'educashop_pedidos'
    AND COLUMN_NAME = 'aluno_vinculo_id'
);
SET @sql := IF(@col_vinculo > 0,
  'ALTER TABLE `educashop_pedidos` DROP COLUMN `aluno_vinculo_id`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_tipo := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'educashop_pedidos'
    AND COLUMN_NAME = 'comprador_tipo'
);
SET @sql := IF(@col_tipo > 0,
  'ALTER TABLE `educashop_pedidos` MODIFY COLUMN `comprador_tipo` ENUM(''aluno'') NOT NULL DEFAULT ''aluno''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
