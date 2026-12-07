-- Biblioteca: tabela de classificação de cada biblioteca (código, descrição e cor).
-- A obra ganha classificacao_id. A categoria antiga permanece no banco.
-- Depende de biblioteca_bibliotecas (2026_12_07_biblioteca_bibliotecas.sql).
-- Tenant. Idempotente. Rollback: 2026_12_07_biblioteca_classificacoes_rollback.sql

SET @db := DATABASE();

SET @tem_bib := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_bibliotecas');
-- Falha de propósito se a migration das bibliotecas ainda não rodou, para o painel não marcar este arquivo como executado.
SET @sql := IF(@tem_bib = 0, 'SELECT `id` FROM `biblioteca_bibliotecas` WHERE 1 = 0', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_classificacoes');
SET @sql := IF(@tem_bib > 0 AND @has = 0,
  "CREATE TABLE `biblioteca_classificacoes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `biblioteca_id` BIGINT UNSIGNED NOT NULL,
    `codigo` VARCHAR(20) NULL,
    `descricao` VARCHAR(160) NOT NULL,
    `cor_nome` VARCHAR(30) NULL,
    `cor_hex` CHAR(7) NULL,
    `faixas_cdd` JSON NULL,
    `ordem` INT NOT NULL DEFAULT 0,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_biblioteca_class_ordem` (`biblioteca_id`, `ordem`),
    CONSTRAINT `fk_biblioteca_classificacao_biblioteca` FOREIGN KEY (`biblioteca_id`) REFERENCES `biblioteca_bibliotecas` (`id`) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem_class := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_classificacoes');
SET @has_obras := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'classificacao_id');
SET @pos := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'categoria_id');
SET @sql := IF(@tem_class > 0 AND @has_obras > 0 AND @col = 0 AND @pos > 0,
  'ALTER TABLE `biblioteca_obras` ADD COLUMN `classificacao_id` BIGINT UNSIGNED NULL AFTER `categoria_id`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'classificacao_id');
SET @sql := IF(@tem_class > 0 AND @has_obras > 0 AND @col = 0,
  'ALTER TABLE `biblioteca_obras` ADD COLUMN `classificacao_id` BIGINT UNSIGNED NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @tem_class := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_classificacoes');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND COLUMN_NAME = 'classificacao_id');
SET @fk := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_obras' AND CONSTRAINT_NAME = 'fk_biblioteca_obra_classificacao');
SET @sql := IF(@tem_class > 0 AND @col > 0 AND @fk = 0,
  'ALTER TABLE `biblioteca_obras` ADD CONSTRAINT `fk_biblioteca_obra_classificacao` FOREIGN KEY (`classificacao_id`) REFERENCES `biblioteca_classificacoes` (`id`) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
