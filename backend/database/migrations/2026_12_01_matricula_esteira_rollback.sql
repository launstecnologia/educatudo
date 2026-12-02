-- Rollback da 2026_12_01_matricula_esteira.sql
-- DROP justificado: reverte tabelas e colunas introduzidas nesta migration.
-- UPDATE/DELETE justificados: o ENUM antigo não aceita os estados da esteira nem o tipo termo_reserva.
-- sem normalizar os dados o MODIFY falha em modo estrito.

SET @db := DATABASE();

-- ── 5) Regras de contrato ────────────────────────────────────────────────────
SET @has_mpc := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos_contratos');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos_contratos' AND COLUMN_NAME='assinatura_id');
SET @sql := IF(@has_mpc>0 AND @col>0, "ALTER TABLE matricula_processos_contratos DROP COLUMN `assinatura_id`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has_mcr := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_contrato_regras');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_contrato_regras' AND COLUMN_NAME='assinador');
SET @sql := IF(@has_mcr>0 AND @col>0, "ALTER TABLE matricula_contrato_regras DROP COLUMN `assinador`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @tipo_col := (SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_contrato_regras' AND COLUMN_NAME='tipo');
SET @sql := IF(@has_mcr>0 AND @tipo_col IS NOT NULL AND LOCATE('termo_reserva', @tipo_col)>0,
  "DELETE FROM matricula_contrato_regras WHERE `tipo` = 'termo_reserva'",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql := IF(@has_mcr>0 AND @tipo_col IS NOT NULL AND LOCATE('termo_reserva', @tipo_col)>0,
  "ALTER TABLE matricula_contrato_regras MODIFY COLUMN `tipo` ENUM('matricula','mensalidade','material_didatico','uniforme','taxa','outros') NOT NULL DEFAULT 'matricula'",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ── 4/3) Tabelas novas ───────────────────────────────────────────────────────
DROP TABLE IF EXISTS `matricula_pendencias`;
DROP TABLE IF EXISTS `matricula_aprovacoes`;
DROP TABLE IF EXISTS `matricula_interacoes`;
DROP TABLE IF EXISTS `matricula_assinaturas_eventos`;
DROP TABLE IF EXISTS `matricula_assinaturas`;

-- ── 2) Colunas e índices do processo ─────────────────────────────────────────
SET @has_mp := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos');

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND INDEX_NAME='idx_mp_fluxo_status');
SET @sql := IF(@has_mp>0 AND @idx>0, "ALTER TABLE matricula_processos DROP INDEX `idx_mp_fluxo_status`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND INDEX_NAME='uq_mp_token_familia');
SET @sql := IF(@has_mp>0 AND @idx>0, "ALTER TABLE matricula_processos DROP INDEX `uq_mp_token_familia`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ── 1) Status de volta para ENUM (estados da esteira viram 'cancelada') ──────
SET @tipo := (SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='status');
SET @sql := IF(@has_mp>0 AND @tipo='varchar',
  "UPDATE matricula_processos SET `status` = 'cancelada'
   WHERE `status` NOT IN ('rascunho','aguardando_contrato','aguardando_assinatura','confirmada','enturmada','abandonada','cancelada','lista_espera')",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql := IF(@has_mp>0 AND @tipo='varchar',
  "ALTER TABLE matricula_processos MODIFY COLUMN `status` ENUM('rascunho','aguardando_contrato','aguardando_assinatura','confirmada','enturmada','abandonada','cancelada','lista_espera') NOT NULL DEFAULT 'rascunho'",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='efetivado_em');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `efetivado_em`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='matricula_id');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `matricula_id`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='encerrado_em');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `encerrado_em`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='motivo_encerramento');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `motivo_encerramento`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='ficha_enviada_em');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `ficha_enviada_em`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='termo_assinado_em');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `termo_assinado_em`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='token_familia_expira_em');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `token_familia_expira_em`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='token_familia');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `token_familia`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='visita_atendente_id');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `visita_atendente_id`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='visita_em');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `visita_em`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='responsavel_usuario_id');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `responsavel_usuario_id`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='etapa_alterada_em');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `etapa_alterada_em`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='fluxo');
SET @sql := IF(@has_mp>0 AND @col>0, "ALTER TABLE matricula_processos DROP COLUMN `fluxo`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
