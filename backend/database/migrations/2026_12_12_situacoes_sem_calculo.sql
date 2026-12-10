-- Item 0-C: situações do ano sem cálculo de nota, para quem nunca frequentou.
-- "Não compareceu" e "Deixou de frequentar" saem das pendências e não contam como aprovado.
-- Tenant. Idempotente (MODIFY com a lista completa).
-- Rollback: 2026_12_12_situacoes_sem_calculo_rollback.sql

SET @existe := (SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'resultado_situacoes_especiais');
SET @sql := IF(@existe = 1,
  'ALTER TABLE resultado_situacoes_especiais MODIFY COLUMN tipo ENUM(''dispensado'',''aproveitamento'',''progressao_parcial'',''dependencia'',''transferencia'',''classificacao'',''nao_compareceu'',''deixou_de_frequentar'') NOT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
