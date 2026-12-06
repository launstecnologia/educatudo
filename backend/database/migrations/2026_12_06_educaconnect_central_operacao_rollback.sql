-- Rollback fases 2–4 do EducaConnect.
-- Atenção: remove etiquetas, respostas rápidas, horários, motivos, auditoria e agendamentos.
SET @db := DATABASE();

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='motivo_id');
SET @sql := IF(@has>0 AND @col>0, "ALTER TABLE ec_conversas DROP COLUMN `motivo_id`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='sla_vence_em');
SET @sql := IF(@has>0 AND @col>0, "ALTER TABLE ec_conversas DROP COLUMN `sla_vence_em`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_departamentos');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_departamentos' AND COLUMN_NAME='distribuicao');
SET @sql := IF(@has>0 AND @col>0, "ALTER TABLE ec_departamentos DROP COLUMN `distribuicao`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_departamentos' AND COLUMN_NAME='sla_minutos');
SET @sql := IF(@has>0 AND @col>0, "ALTER TABLE ec_departamentos DROP COLUMN `sla_minutos`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

DROP TABLE IF EXISTS ec_agendamentos;
DROP TABLE IF EXISTS ec_auditoria;
DROP TABLE IF EXISTS ec_motivos_encerramento;
DROP TABLE IF EXISTS ec_horarios;
DROP TABLE IF EXISTS ec_respostas_rapidas;
DROP TABLE IF EXISTS ec_conversa_etiquetas;
DROP TABLE IF EXISTS ec_etiquetas;
