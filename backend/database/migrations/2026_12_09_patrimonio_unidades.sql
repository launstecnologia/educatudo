-- Patrimônio por unidade escolar, categorias cadastráveis e campanhas de inventário.
--
-- 1. school_locations.unidade_id e patrimony_assets.unidade_id: ambiente e bem
--    pertencem a uma unidade. O bem segue a unidade do ambiente onde está.
--    Escola com uma unidade só: o que já existe vai para ela. Com várias, o bem
--    herda a unidade do ambiente; o resto fica sem unidade até a escola escolher.
-- 2. patrimony_assets.categoria_id -> inventory_categories (tipo 'patrimonio').
--    A coluna ENUM antiga continua existindo.
-- 3. patrimony_movements: tipo 'devolucao' (fim do empréstimo) e as unidades de
--    origem e destino, para o histórico de transferência entre unidades.
-- 4. patrimony_inventory_campaigns + patrimony_inventory_checks.campaign_id:
--    inventário por campanha (unidade e, se quiser, um ambiente só).
--
-- Rodar depois de 2026_12_09_almoxarifado_unidades.sql (cria inventory_categories).
-- Executar em cada banco de escola. Idempotente.
-- Rollback: 2026_12_09_patrimonio_unidades_rollback.sql

SET @db := DATABASE();

SET @tem_unidades := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'unidades');
SET @tem_ambientes := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'school_locations');
SET @tem_bens := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_assets');
SET @tem_movs := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_movements');
SET @tem_checks := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_inventory_checks');
SET @tem_categorias := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'inventory_categories');

-- ------------------------------------------------------------
-- Ambiente -> unidade
-- ------------------------------------------------------------
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'school_locations' AND COLUMN_NAME = 'unidade_id');
SET @sql := IF(@tem_ambientes = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE school_locations ADD COLUMN unidade_id INT NULL AFTER tipo, ADD KEY idx_school_locations_unidade (unidade_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ------------------------------------------------------------
-- Bem -> unidade e categoria
-- ------------------------------------------------------------
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_assets' AND COLUMN_NAME = 'unidade_id');
SET @sql := IF(@tem_bens = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE patrimony_assets ADD COLUMN unidade_id INT NULL AFTER location_id, ADD KEY idx_patrimony_assets_unidade (unidade_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_assets' AND COLUMN_NAME = 'categoria_id');
SET @sql := IF(@tem_bens = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE patrimony_assets ADD COLUMN categoria_id INT NULL AFTER categoria, ADD KEY idx_patrimony_assets_categoria_id (categoria_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Escola com uma unidade só: ambientes e bens vão para ela.
SET @unidades_ativas := 0;
SET @sql := IF(@tem_unidades = 0, 'SELECT 0 INTO @unidades_ativas',
  'SELECT COUNT(*) INTO @unidades_ativas FROM unidades WHERE ativo = 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@tem_ambientes = 0 OR @tem_unidades = 0 OR @unidades_ativas <> 1, 'SELECT 1',
  'UPDATE school_locations SET unidade_id = (SELECT id FROM unidades WHERE ativo = 1 LIMIT 1) WHERE unidade_id IS NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Bem herda a unidade do ambiente; sem ambiente, a única unidade (se for o caso).
SET @sql := IF(@tem_bens = 0 OR @tem_ambientes = 0, 'SELECT 1',
  'UPDATE patrimony_assets a JOIN school_locations l ON l.id = a.location_id
   SET a.unidade_id = l.unidade_id
   WHERE a.unidade_id IS NULL AND l.unidade_id IS NOT NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@tem_bens = 0 OR @tem_unidades = 0 OR @unidades_ativas <> 1, 'SELECT 1',
  'UPDATE patrimony_assets SET unidade_id = (SELECT id FROM unidades WHERE ativo = 1 LIMIT 1) WHERE unidade_id IS NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Categoria antiga (ENUM) -> categoria cadastrada.
SET @sql := IF(@tem_bens = 0 OR @tem_categorias = 0, 'SELECT 1',
  'UPDATE patrimony_assets a
   JOIN inventory_categories c ON c.tipo = ''patrimonio'' AND c.nome = CASE a.categoria
        WHEN ''mobiliario'' THEN ''Mobiliário''
        WHEN ''informatica'' THEN ''Informática''
        WHEN ''projetor'' THEN ''Projetor''
        WHEN ''climatizacao'' THEN ''Climatização''
        WHEN ''laboratorio'' THEN ''Laboratório''
        WHEN ''veiculo'' THEN ''Veículo''
        WHEN ''instrumento'' THEN ''Instrumento''
        ELSE ''Outro'' END
   SET a.categoria_id = c.id
   WHERE a.categoria_id IS NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ------------------------------------------------------------
-- Movimentações: devolução e unidades de origem/destino
-- ------------------------------------------------------------
SET @sql := IF(@tem_movs = 0, 'SELECT 1',
  'ALTER TABLE patrimony_movements MODIFY tipo ENUM(''transferencia'',''emprestimo'',''devolucao'',''manutencao_envio'',''manutencao_retorno'',''inventario'',''baixa'') NOT NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_movements' AND COLUMN_NAME = 'unidade_origem_id');
SET @sql := IF(@tem_movs = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE patrimony_movements
     ADD COLUMN unidade_origem_id INT NULL AFTER location_destino_id,
     ADD COLUMN unidade_destino_id INT NULL AFTER unidade_origem_id,
     ADD KEY idx_patrimony_movements_unidades (unidade_origem_id, unidade_destino_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@tem_movs = 0 OR @tem_bens = 0, 'SELECT 1',
  'UPDATE patrimony_movements m JOIN patrimony_assets a ON a.id = m.asset_id
   SET m.unidade_origem_id = a.unidade_id, m.unidade_destino_id = a.unidade_id
   WHERE m.unidade_origem_id IS NULL AND m.unidade_destino_id IS NULL');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ------------------------------------------------------------
-- Campanhas de inventário
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS patrimony_inventory_campaigns (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    unidade_id INT NULL,
    location_id INT NULL,
    status ENUM('aberta','encerrada','cancelada') NOT NULL DEFAULT 'aberta',
    observacoes VARCHAR(255) NULL,
    aberta_por INT NULL,
    encerrada_por INT NULL,
    encerrada_em DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_patrimony_campaigns_status (status),
    KEY idx_patrimony_campaigns_unidade (unidade_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'patrimony_inventory_checks' AND COLUMN_NAME = 'campaign_id');
SET @sql := IF(@tem_checks = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE patrimony_inventory_checks ADD COLUMN campaign_id INT NULL AFTER id, ADD KEY idx_patrimony_checks_campaign (campaign_id, asset_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
