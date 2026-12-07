-- Desfaz liberação, suspensão e os campos de multa acrescentados na circulação.

SET @db := DATABASE();

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_suspensoes');
SET @sql := IF(@has > 0, 'DROP TABLE `biblioteca_suspensoes`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_liberacoes_bloqueio');
SET @sql := IF(@has > 0, 'DROP TABLE `biblioteca_liberacoes_bloqueio`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_pendencias' AND COLUMN_NAME = 'forma_pagamento');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_pendencias` DROP COLUMN `forma_pagamento`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes' AND COLUMN_NAME = 'suspensao_dias_por_atraso');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_configuracoes` DROP COLUMN `suspensao_dias_por_atraso`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes' AND COLUMN_NAME = 'teto_multa');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_configuracoes` DROP COLUMN `teto_multa`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'biblioteca_configuracoes' AND COLUMN_NAME = 'carencia_multa_dias');
SET @sql := IF(@col > 0, 'ALTER TABLE `biblioteca_configuracoes` DROP COLUMN `carencia_multa_dias`', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
