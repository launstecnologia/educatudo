-- Almoxarifado por unidade escolar e categorias cadastráveis.
--
-- 1. inventory_warehouses.unidade_id: o depósito pertence a uma unidade.
--    O estoque, as requisições e as movimentações herdam a unidade do depósito.
--    Se a escola tem só uma unidade, os depósitos já existentes vão para ela.
--    Com mais de uma, ficam sem unidade até a escola escolher (a tela avisa).
-- 2. inventory_categories: categorias cadastradas pela escola (consumo e patrimônio).
--    inventory_items.categoria_id aponta para elas. A coluna ENUM antiga continua
--    existindo para não quebrar relatórios antigos.
--
-- Executar em cada banco de escola. Idempotente.
-- Rollback: 2026_12_09_almoxarifado_unidades_rollback.sql

SET @db := DATABASE();

SET @tem_unidades := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'unidades'
);
SET @tem_depositos := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'inventory_warehouses'
);
SET @tem_itens := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'inventory_items'
);

-- ------------------------------------------------------------
-- Depósito -> unidade
-- ------------------------------------------------------------
SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'inventory_warehouses' AND COLUMN_NAME = 'unidade_id'
);
SET @sql := IF(@tem_depositos = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE inventory_warehouses ADD COLUMN unidade_id INT NULL AFTER tipo');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'inventory_warehouses' AND INDEX_NAME = 'idx_inventory_warehouses_unidade'
);
SET @sql := IF(@tem_depositos = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE inventory_warehouses ADD KEY idx_inventory_warehouses_unidade (unidade_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Escola com uma unidade só: depósitos antigos vão para ela.
SET @unidades_ativas := 0;
SET @sql := IF(@tem_unidades = 0, 'SELECT 0 INTO @unidades_ativas',
  'SELECT COUNT(*) INTO @unidades_ativas FROM unidades WHERE ativo = 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@tem_depositos = 0 OR @tem_unidades = 0 OR @unidades_ativas <> 1, 'SELECT 1',
  'UPDATE inventory_warehouses
   SET unidade_id = (SELECT id FROM unidades WHERE ativo = 1 LIMIT 1)
   WHERE unidade_id IS NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ------------------------------------------------------------
-- Categorias cadastráveis
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inventory_categories` (
  `id`         INT NOT NULL AUTO_INCREMENT,
  `tipo`       ENUM('consumo','patrimonio') NOT NULL DEFAULT 'consumo',
  `nome`       VARCHAR(80) NOT NULL,
  `ativo`      TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventory_categories_tipo_nome` (`tipo`, `nome`),
  KEY `idx_inventory_categories_ativo` (`ativo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO inventory_categories (tipo, nome) VALUES
  ('consumo', 'Limpeza'),
  ('consumo', 'Escritório'),
  ('consumo', 'Didático'),
  ('consumo', 'Merenda'),
  ('consumo', 'Higiene'),
  ('consumo', 'Laboratório'),
  ('consumo', 'Outro'),
  ('patrimonio', 'Mobiliário'),
  ('patrimonio', 'Informática'),
  ('patrimonio', 'Projetor'),
  ('patrimonio', 'Climatização'),
  ('patrimonio', 'Laboratório'),
  ('patrimonio', 'Veículo'),
  ('patrimonio', 'Instrumento'),
  ('patrimonio', 'Outro');

SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'inventory_items' AND COLUMN_NAME = 'categoria_id'
);
SET @sql := IF(@tem_itens = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE inventory_items ADD COLUMN categoria_id INT NULL AFTER categoria');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'inventory_items' AND INDEX_NAME = 'idx_inventory_items_categoria_id'
);
SET @sql := IF(@tem_itens = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE inventory_items ADD KEY idx_inventory_items_categoria_id (categoria_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Liga os itens antigos à categoria de mesmo nome.
SET @sql := IF(@tem_itens = 0, 'SELECT 1',
  'UPDATE inventory_items i
   INNER JOIN inventory_categories c ON c.tipo = ''consumo'' AND c.nome = CASE i.categoria
       WHEN ''limpeza'' THEN ''Limpeza''
       WHEN ''escritorio'' THEN ''Escritório''
       WHEN ''didatico'' THEN ''Didático''
       WHEN ''merenda'' THEN ''Merenda''
       WHEN ''higiene'' THEN ''Higiene''
       WHEN ''laboratorio'' THEN ''Laboratório''
       ELSE ''Outro''
     END
   SET i.categoria_id = c.id
   WHERE i.categoria_id IS NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
