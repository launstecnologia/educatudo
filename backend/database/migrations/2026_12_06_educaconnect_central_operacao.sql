-- EducaConnect fases 2–4: etiquetas, respostas rápidas, SLA, horários, motivos, auditoria e agendamentos.
SET @db := DATABASE();

CREATE TABLE IF NOT EXISTS ec_etiquetas (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    nome VARCHAR(40) NOT NULL,
    cor VARCHAR(16) NOT NULL DEFAULT '#64748b',
    UNIQUE KEY uq_ec_etiquetas_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_conversa_etiquetas (
    conversa_id BIGINT UNSIGNED NOT NULL,
    etiqueta_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (conversa_id, etiqueta_id),
    KEY idx_ec_ce_etiqueta (etiqueta_id),
    CONSTRAINT fk_ec_ce_conversa FOREIGN KEY (conversa_id) REFERENCES ec_conversas(id),
    CONSTRAINT fk_ec_ce_etiqueta FOREIGN KEY (etiqueta_id) REFERENCES ec_etiquetas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_respostas_rapidas (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    atalho VARCHAR(32) NOT NULL,
    titulo VARCHAR(80) NOT NULL,
    texto VARCHAR(4096) NOT NULL,
    UNIQUE KEY uq_ec_rr_atalho (atalho)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_horarios (
    dia TINYINT UNSIGNED NOT NULL,
    inicio TIME NOT NULL,
    fim TIME NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (dia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_motivos_encerramento (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    nome VARCHAR(80) NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_ec_motivos_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_auditoria (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    usuario_id BIGINT UNSIGNED NULL,
    conversa_id BIGINT UNSIGNED NULL,
    acao VARCHAR(40) NOT NULL,
    detalhe VARCHAR(255) NOT NULL DEFAULT '',
    criada_em DATETIME NOT NULL,
    KEY idx_ec_aud_conversa (conversa_id, id),
    KEY idx_ec_aud_criada (criada_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_agendamentos (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    conversa_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    texto VARCHAR(4096) NOT NULL,
    enviar_em DATETIME NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'queued',
    criada_em DATETIME NOT NULL,
    KEY idx_ec_ag_fila (estado, enviar_em),
    CONSTRAINT fk_ec_ag_conversa FOREIGN KEY (conversa_id) REFERENCES ec_conversas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_departamentos');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_departamentos' AND COLUMN_NAME='sla_minutos');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_departamentos ADD COLUMN `sla_minutos` INT UNSIGNED NULL AFTER `nome`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_departamentos' AND COLUMN_NAME='distribuicao');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_departamentos ADD COLUMN `distribuicao` VARCHAR(16) NOT NULL DEFAULT 'manual' AFTER `sla_minutos`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='sla_vence_em');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_conversas ADD COLUMN `sla_vence_em` DATETIME NULL AFTER `prioridade`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='motivo_id');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_conversas ADD COLUMN `motivo_id` BIGINT UNSIGNED NULL AFTER `sla_vence_em`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
