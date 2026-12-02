-- Esteira de Matrícula: visita → reserva (OTP) → ficha → análise → contrato (OTP) → efetivação.
-- Tenant. Idempotente. Rollback: 2026_12_01_matricula_esteira_rollback.sql
-- Dependência: 2026_08_06_matricula_processos_upgrade e 2026_08_15_matricula_secretaria_ciclo.

SET @db := DATABASE();
SET @has_mp := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos');

-- ── 1) Status: ENUM → VARCHAR(40) para comportar os estados da esteira ───────
SET @tipo := (SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='status');
SET @sql := IF(@has_mp>0 AND @tipo='enum',
  "ALTER TABLE matricula_processos MODIFY COLUMN `status` VARCHAR(40) NOT NULL DEFAULT 'rascunho'",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ── 2) Colunas da esteira no processo ────────────────────────────────────────
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='fluxo');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `fluxo` ENUM('legado','esteira') NOT NULL DEFAULT 'legado' AFTER `status`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='etapa_alterada_em');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `etapa_alterada_em` DATETIME NULL DEFAULT NULL AFTER `fluxo`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='responsavel_usuario_id');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `responsavel_usuario_id` INT(11) NULL DEFAULT NULL COMMENT 'Atendente da secretaria dono do card' AFTER `etapa_alterada_em`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='visita_em');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `visita_em` DATETIME NULL DEFAULT NULL AFTER `responsavel_usuario_id`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='visita_atendente_id');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `visita_atendente_id` INT(11) NULL DEFAULT NULL AFTER `visita_em`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='token_familia');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `token_familia` VARCHAR(64) NULL DEFAULT NULL AFTER `visita_atendente_id`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='token_familia_expira_em');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `token_familia_expira_em` DATETIME NULL DEFAULT NULL AFTER `token_familia`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='termo_assinado_em');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `termo_assinado_em` DATETIME NULL DEFAULT NULL AFTER `token_familia_expira_em`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='ficha_enviada_em');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `ficha_enviada_em` DATETIME NULL DEFAULT NULL AFTER `termo_assinado_em`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='motivo_encerramento');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `motivo_encerramento` VARCHAR(500) NULL DEFAULT NULL AFTER `ficha_enviada_em`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='encerrado_em');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `encerrado_em` DATETIME NULL DEFAULT NULL AFTER `motivo_encerramento`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='matricula_id');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `matricula_id` INT(11) NULL DEFAULT NULL COMMENT 'FK lógica → matricula.id (vínculo operacional)' AFTER `encerrado_em`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND COLUMN_NAME='efetivado_em');
SET @sql := IF(@has_mp>0 AND @col=0,
  "ALTER TABLE matricula_processos ADD COLUMN `efetivado_em` DATETIME NULL DEFAULT NULL AFTER `matricula_id`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Índices
SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND INDEX_NAME='uq_mp_token_familia');
SET @sql := IF(@has_mp>0 AND @idx=0,
  "ALTER TABLE matricula_processos ADD UNIQUE KEY `uq_mp_token_familia` (`token_familia`)",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos' AND INDEX_NAME='idx_mp_fluxo_status');
SET @sql := IF(@has_mp>0 AND @idx=0,
  "ALTER TABLE matricula_processos ADD KEY `idx_mp_fluxo_status` (`fluxo`, `status`)",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ── 3) Assinatura interna (OTP por e-mail) ───────────────────────────────────
CREATE TABLE IF NOT EXISTS `matricula_assinaturas` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `processo_id` INT(11) NOT NULL COMMENT 'FK lógica → matricula_processos.id',
  `tipo` ENUM('termo_reserva','contrato') NOT NULL,
  `processo_contrato_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'FK lógica → matricula_processos_contratos.id',
  `token` VARCHAR(64) NOT NULL,
  `status` ENUM('pendente','assinado','cancelado','expirado') NOT NULL DEFAULT 'pendente',
  `signatario_nome` VARCHAR(255) NOT NULL,
  `signatario_email` VARCHAR(255) NOT NULL,
  `signatario_cpf` VARCHAR(20) NULL DEFAULT NULL,
  `documento_path` VARCHAR(500) NULL DEFAULT NULL,
  `documento_hash` CHAR(64) NULL DEFAULT NULL,
  `otp_hash` VARCHAR(255) NULL DEFAULT NULL,
  `otp_expira_em` DATETIME NULL DEFAULT NULL,
  `otp_tentativas` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `otp_enviado_em` DATETIME NULL DEFAULT NULL,
  `assinado_em` DATETIME NULL DEFAULT NULL,
  `assinante_nome` VARCHAR(255) NULL DEFAULT NULL,
  `assinante_ip` VARCHAR(45) NULL DEFAULT NULL,
  `assinante_user_agent` VARCHAR(255) NULL DEFAULT NULL,
  `manifesto_path` VARCHAR(500) NULL DEFAULT NULL,
  `manifesto_hash` CHAR(64) NULL DEFAULT NULL,
  `expira_em` DATETIME NULL DEFAULT NULL,
  `criado_por` INT(11) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ma_token` (`token`),
  KEY `idx_ma_processo` (`processo_id`, `tipo`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `matricula_assinaturas_eventos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `assinatura_id` INT UNSIGNED NOT NULL,
  `evento` VARCHAR(40) NOT NULL,
  `ip` VARCHAR(45) NULL DEFAULT NULL,
  `user_agent` VARCHAR(255) NULL DEFAULT NULL,
  `detalhes` VARCHAR(500) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mae_assinatura` (`assinatura_id`, `evento`),
  KEY `idx_mae_ip` (`ip`, `evento`, `created_at`),
  CONSTRAINT `fk_mae_assinatura` FOREIGN KEY (`assinatura_id`) REFERENCES `matricula_assinaturas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 4) Interações, aprovações e pendências ───────────────────────────────────
CREATE TABLE IF NOT EXISTS `matricula_interacoes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `processo_id` INT(11) NOT NULL COMMENT 'FK lógica → matricula_processos.id',
  `tipo` VARCHAR(30) NOT NULL DEFAULT 'nota',
  `texto` TEXT NOT NULL,
  `usuario_id` INT(11) NULL DEFAULT NULL,
  `usuario_nome` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mi_processo` (`processo_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `matricula_aprovacoes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `processo_id` INT(11) NOT NULL COMMENT 'FK lógica → matricula_processos.id',
  `motivo` VARCHAR(40) NOT NULL DEFAULT 'outro',
  `descricao` TEXT NULL,
  `status` ENUM('pendente','aprovada','rejeitada') NOT NULL DEFAULT 'pendente',
  `solicitado_por` INT(11) NULL DEFAULT NULL,
  `solicitado_por_nome` VARCHAR(255) NULL DEFAULT NULL,
  `decidido_por` INT(11) NULL DEFAULT NULL,
  `decidido_por_nome` VARCHAR(255) NULL DEFAULT NULL,
  `decisao_observacao` TEXT NULL,
  `decidido_em` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_map_processo` (`processo_id`),
  KEY `idx_map_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `matricula_pendencias` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `processo_id` INT(11) NOT NULL COMMENT 'FK lógica → matricula_processos.id',
  `descricao` VARCHAR(500) NOT NULL,
  `documento_tipo` VARCHAR(80) NULL DEFAULT NULL,
  `status` ENUM('aberta','respondida','resolvida','cancelada') NOT NULL DEFAULT 'aberta',
  `resposta_familia` TEXT NULL,
  `respondida_em` DATETIME NULL DEFAULT NULL,
  `resolvida_em` DATETIME NULL DEFAULT NULL,
  `criado_por` INT(11) NULL DEFAULT NULL,
  `resolvido_por` INT(11) NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mpe_processo` (`processo_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 5) Regras de contrato: termo de reserva + assinador ──────────────────────
SET @has_mcr := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_contrato_regras');
SET @tipo_col := (SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_contrato_regras' AND COLUMN_NAME='tipo');
SET @sql := IF(@has_mcr>0 AND @tipo_col IS NOT NULL AND LOCATE('termo_reserva', @tipo_col)=0,
  "ALTER TABLE matricula_contrato_regras MODIFY COLUMN `tipo` ENUM('matricula','mensalidade','material_didatico','uniforme','taxa','outros','termo_reserva') NOT NULL DEFAULT 'matricula'",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_contrato_regras' AND COLUMN_NAME='assinador');
SET @sql := IF(@has_mcr>0 AND @col=0,
  "ALTER TABLE matricula_contrato_regras ADD COLUMN `assinador` ENUM('interno','zapsign') NOT NULL DEFAULT 'interno' AFTER `enviar_zapsign`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has_mpc := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos_contratos');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='matricula_processos_contratos' AND COLUMN_NAME='assinatura_id');
SET @sql := IF(@has_mpc>0 AND @col=0,
  "ALTER TABLE matricula_processos_contratos ADD COLUMN `assinatura_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'FK lógica → matricula_assinaturas.id' AFTER `assinante_nome`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
