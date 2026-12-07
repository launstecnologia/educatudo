-- Biblioteca: uma escola pode ter várias bibliotecas (unidade → biblioteca).
-- Acervo, regras, empréstimos, reservas, pendências e inventário passam a pertencer à biblioteca.
-- Quem já tinha o módulo ganha uma biblioteca "Biblioteca" com todo o acervo atual.
-- Tenant. Idempotente. Rollback: 2026_12_07_biblioteca_bibliotecas_rollback.sql

SET @db := DATABASE();

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_bibliotecas');
SET @sql := IF(@has = 0,
  "CREATE TABLE `biblioteca_bibliotecas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `unidade_id` INT NULL,
    `nome` VARCHAR(120) NOT NULL,
    `segmentos` JSON NOT NULL,
    `esquema_classificacao` ENUM('cdd','cdd_cor','cor','cdu') NOT NULL DEFAULT 'cdd',
    `tombo_prefixo` VARCHAR(10) NULL,
    `tombo_proximo` INT UNSIGNED NOT NULL DEFAULT 1,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_biblioteca_biblioteca_unidade` (`unidade_id`),
    KEY `idx_biblioteca_biblioteca_ativo` (`ativo`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_equipe');
SET @sql := IF(@has = 0,
  "CREATE TABLE `biblioteca_equipe` (
    `biblioteca_id` BIGINT UNSIGNED NOT NULL,
    `usuario_id` INT NOT NULL,
    PRIMARY KEY (`biblioteca_id`, `usuario_id`),
    KEY `idx_biblioteca_equipe_usuario` (`usuario_id`),
    CONSTRAINT `fk_biblioteca_equipe_biblioteca` FOREIGN KEY (`biblioteca_id`) REFERENCES `biblioteca_bibliotecas` (`id`) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@has > 0 AND @col = 0,
  'ALTER TABLE `biblioteca_obras` ADD COLUMN `biblioteca_id` BIGINT UNSIGNED NULL AFTER `id`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_emprestimos');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_emprestimos' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@has > 0 AND @col = 0,
  'ALTER TABLE `biblioteca_emprestimos` ADD COLUMN `biblioteca_id` BIGINT UNSIGNED NULL AFTER `id`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_reservas');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_reservas' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@has > 0 AND @col = 0,
  'ALTER TABLE `biblioteca_reservas` ADD COLUMN `biblioteca_id` BIGINT UNSIGNED NULL AFTER `id`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_pendencias');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_pendencias' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@has > 0 AND @col = 0,
  'ALTER TABLE `biblioteca_pendencias` ADD COLUMN `biblioteca_id` BIGINT UNSIGNED NULL AFTER `id`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_inventarios');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_inventarios' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@has > 0 AND @col = 0,
  'ALTER TABLE `biblioteca_inventarios` ADD COLUMN `biblioteca_id` BIGINT UNSIGNED NULL AFTER `id`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@has > 0 AND @col = 0,
  'ALTER TABLE `biblioteca_configuracoes` ADD COLUMN `biblioteca_id` BIGINT UNSIGNED NULL AFTER `id`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes' AND INDEX_NAME = 'uk_biblioteca_config_biblioteca');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0 AND @has = 0,
  'ALTER TABLE `biblioteca_configuracoes` ADD UNIQUE KEY `uk_biblioteca_config_biblioteca` (`biblioteca_id`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Unidade principal, quando o cadastro de sedes existe. Sem unidade, a biblioteca fica da escola inteira.
SET @unidade := NULL;
SET @tem_unidades := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'unidades');
SET @sql := IF(@tem_unidades > 0,
  'SELECT `id` INTO @unidade FROM `unidades` WHERE `ativo` = 1 ORDER BY (`tipo` = ''matriz'') DESC, `id` ASC LIMIT 1',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem_bib := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_bibliotecas');
SET @sql := IF(@tem_bib > 0,
  "INSERT INTO `biblioteca_bibliotecas` (`unidade_id`, `nome`, `segmentos`, `esquema_classificacao`, `tombo_proximo`, `ativo`)
   SELECT @unidade, 'Biblioteca', JSON_ARRAY('infantil','fund1','fund2','medio'), 'cdd', 1, 1
   FROM DUAL
   WHERE NOT EXISTS (SELECT 1 FROM `biblioteca_bibliotecas`)",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @bib := (SELECT `id` FROM `biblioteca_bibliotecas` ORDER BY `id` ASC LIMIT 1);

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0 AND @bib IS NOT NULL,
  'UPDATE `biblioteca_obras` SET `biblioteca_id` = @bib WHERE `biblioteca_id` IS NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_emprestimos' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0,
  'UPDATE `biblioteca_emprestimos` em
   INNER JOIN `biblioteca_exemplares` ex ON ex.id = em.exemplar_id
   INNER JOIN `biblioteca_obras` o ON o.id = ex.obra_id
   SET em.biblioteca_id = o.biblioteca_id
   WHERE em.biblioteca_id IS NULL AND o.biblioteca_id IS NOT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_reservas' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0,
  'UPDATE `biblioteca_reservas` r
   INNER JOIN `biblioteca_obras` o ON o.id = r.obra_id
   SET r.biblioteca_id = o.biblioteca_id
   WHERE r.biblioteca_id IS NULL AND o.biblioteca_id IS NOT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_pendencias' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0,
  'UPDATE `biblioteca_pendencias` p
   INNER JOIN `biblioteca_emprestimos` em ON em.id = p.emprestimo_id
   SET p.biblioteca_id = em.biblioteca_id
   WHERE p.biblioteca_id IS NULL AND em.biblioteca_id IS NOT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_inventarios' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0 AND @bib IS NOT NULL,
  'UPDATE `biblioteca_inventarios` SET `biblioteca_id` = @bib WHERE `biblioteca_id` IS NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Tombo seguinte: maior número já usado + 1, quando o tombo é só dígitos.
SET @tem_ex := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_exemplares');
SET @sql := IF(@bib IS NOT NULL AND @tem_ex > 0,
  'UPDATE `biblioteca_bibliotecas` b
   INNER JOIN (
     SELECT o.biblioteca_id AS biblioteca_id, COALESCE(MAX(CAST(ex.tombo AS UNSIGNED)), 0) + 1 AS proximo
     FROM `biblioteca_exemplares` ex
     INNER JOIN `biblioteca_obras` o ON o.id = ex.obra_id
     WHERE ex.tombo REGEXP ''^[0-9]+$'' AND o.biblioteca_id IS NOT NULL
     GROUP BY o.biblioteca_id
   ) t ON t.biblioteca_id = b.id
   SET b.tombo_proximo = t.proximo
   WHERE b.tombo_proximo <= 1',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @nulos := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'biblioteca_id' AND IS_NULLABLE = 'YES');
SET @faltam := 1;
SET @sql := IF(@nulos > 0,
  'SELECT COUNT(*) INTO @faltam FROM `biblioteca_obras` WHERE `biblioteca_id` IS NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql := IF(@nulos > 0 AND @faltam = 0,
  'ALTER TABLE `biblioteca_obras` MODIFY `biblioteca_id` BIGINT UNSIGNED NOT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @fk := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND CONSTRAINT_NAME = 'fk_biblioteca_obra_biblioteca');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'biblioteca_id' AND IS_NULLABLE = 'NO');
SET @sql := IF(@fk = 0 AND @col > 0,
  'ALTER TABLE `biblioteca_obras` ADD CONSTRAINT `fk_biblioteca_obra_biblioteca` FOREIGN KEY (`biblioteca_id`) REFERENCES `biblioteca_bibliotecas` (`id`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_emprestimos' AND INDEX_NAME = 'idx_biblioteca_emp_biblioteca');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_emprestimos' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0 AND @idx = 0,
  'ALTER TABLE `biblioteca_emprestimos` ADD KEY `idx_biblioteca_emp_biblioteca` (`biblioteca_id`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_reservas' AND INDEX_NAME = 'idx_biblioteca_reserva_biblioteca');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_reservas' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0 AND @idx = 0,
  'ALTER TABLE `biblioteca_reservas` ADD KEY `idx_biblioteca_reserva_biblioteca` (`biblioteca_id`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_pendencias' AND INDEX_NAME = 'idx_biblioteca_pend_biblioteca');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_pendencias' AND COLUMN_NAME = 'biblioteca_id');
SET @sql := IF(@col > 0 AND @idx = 0,
  'ALTER TABLE `biblioteca_pendencias` ADD KEY `idx_biblioteca_pend_biblioteca` (`biblioteca_id`)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Um inventário aberto por biblioteca, no lugar do único da escola.
SET @expr := (
  SELECT GENERATION_EXPRESSION FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_inventarios' AND COLUMN_NAME = 'chave_inventario_aberto'
);
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_inventarios' AND COLUMN_NAME = 'biblioteca_id');
SET @muda := IF(@col > 0 AND @expr IS NOT NULL AND @expr NOT LIKE '%biblioteca_id%', 1, 0);
SET @sql := IF(@muda = 1, 'ALTER TABLE `biblioteca_inventarios` DROP INDEX `uk_biblioteca_inv_aberta`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql := IF(@muda = 1, 'ALTER TABLE `biblioteca_inventarios` DROP COLUMN `chave_inventario_aberto`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql := IF(@muda = 1,
  "ALTER TABLE `biblioteca_inventarios` ADD COLUMN `chave_inventario_aberto` VARCHAR(24) GENERATED ALWAYS AS (CASE WHEN `status` = 'aberta' THEN CONCAT('b', `biblioteca_id`) ELSE NULL END) STORED, ADD UNIQUE KEY `uk_biblioteca_inv_aberta` (`chave_inventario_aberto`)",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
