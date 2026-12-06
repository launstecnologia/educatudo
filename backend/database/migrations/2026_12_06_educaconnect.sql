-- EducaConnect da escola: schema único (conversas, mídia, consumo, central).
-- Idempotente: instalação nova cria as tabelas, e banco que já rodou as migrations antigas só completa colunas e tabelas faltantes.
SET @db := DATABASE();

CREATE TABLE IF NOT EXISTS ec_departamentos (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    nome VARCHAR(120) NOT NULL UNIQUE,
    sla_minutos INT UNSIGNED NULL,
    distribuicao VARCHAR(16) NOT NULL DEFAULT 'manual'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_departamentos');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_departamentos' AND COLUMN_NAME='sla_minutos');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_departamentos ADD COLUMN `sla_minutos` INT UNSIGNED NULL AFTER `nome`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_departamentos' AND COLUMN_NAME='distribuicao');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_departamentos ADD COLUMN `distribuicao` VARCHAR(16) NOT NULL DEFAULT 'manual' AFTER `sla_minutos`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS ec_equipe (
    departamento_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (departamento_id, usuario_id),
    FOREIGN KEY (departamento_id) REFERENCES ec_departamentos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_conversas (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    protocolo VARCHAR(32) NULL,
    numero_meta VARCHAR(64) NOT NULL,
    contato VARCHAR(64) NOT NULL,
    departamento_id BIGINT UNSIGNED NULL,
    atendente_id BIGINT UNSIGNED NULL,
    ultima_entrada DATETIME NULL,
    ultima_mensagem_em DATETIME NULL,
    ultima_mensagem_resumo VARCHAR(160) NULL,
    nao_lidas INT UNSIGNED NOT NULL DEFAULT 0,
    prioridade VARCHAR(16) NOT NULL DEFAULT 'normal',
    sla_vence_em DATETIME NULL,
    motivo_id BIGINT UNSIGNED NULL,
    versao INT UNSIGNED NOT NULL DEFAULT 0,
    estado VARCHAR(20) NOT NULL DEFAULT 'aguardando',
    UNIQUE (numero_meta, contato),
    UNIQUE KEY uq_ec_conversas_protocolo (protocolo),
    KEY idx_ec_conversas_lista (estado, ultima_mensagem_em, id),
    FOREIGN KEY (departamento_id) REFERENCES ec_departamentos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='protocolo');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_conversas ADD COLUMN `protocolo` VARCHAR(32) NULL AFTER `id`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND INDEX_NAME='uq_ec_conversas_protocolo');
SET @sql := IF(@has>0 AND @idx=0, "ALTER TABLE ec_conversas ADD UNIQUE KEY `uq_ec_conversas_protocolo` (`protocolo`)", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='ultima_mensagem_em');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_conversas ADD COLUMN `ultima_mensagem_em` DATETIME NULL AFTER `ultima_entrada`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='ultima_mensagem_resumo');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_conversas ADD COLUMN `ultima_mensagem_resumo` VARCHAR(160) NULL AFTER `ultima_mensagem_em`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='nao_lidas');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_conversas ADD COLUMN `nao_lidas` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `ultima_mensagem_resumo`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='prioridade');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_conversas ADD COLUMN `prioridade` VARCHAR(16) NOT NULL DEFAULT 'normal' AFTER `nao_lidas`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND INDEX_NAME='idx_ec_conversas_lista');
SET @sql := IF(@has>0 AND @idx=0, "ALTER TABLE ec_conversas ADD KEY `idx_ec_conversas_lista` (`estado`, `ultima_mensagem_em`, `id`)", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='sla_vence_em');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_conversas ADD COLUMN `sla_vence_em` DATETIME NULL AFTER `prioridade`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='motivo_id');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_conversas ADD COLUMN `motivo_id` BIGINT UNSIGNED NULL AFTER `sla_vence_em`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS ec_mensagens (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    conversa_id BIGINT UNSIGNED NOT NULL,
    numero_meta VARCHAR(64) NOT NULL,
    id_meta VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
    chave_cliente VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    direcao VARCHAR(12) NOT NULL,
    tipo VARCHAR(32) NOT NULL,
    conteudo JSON NOT NULL,
    estado VARCHAR(20) NOT NULL,
    criada_em DATETIME NOT NULL,
    tentativa_em DATETIME NULL,
    UNIQUE (numero_meta, id_meta),
    UNIQUE (conversa_id, chave_cliente),
    KEY historico (conversa_id, id),
    FOREIGN KEY (conversa_id) REFERENCES ec_conversas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_transferencias (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    conversa_id BIGINT UNSIGNED NOT NULL,
    origem_id BIGINT UNSIGNED NOT NULL,
    destino_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    motivo VARCHAR(255) NOT NULL,
    versao INT UNSIGNED NOT NULL,
    criada_em DATETIME NOT NULL,
    UNIQUE (conversa_id, versao),
    FOREIGN KEY (conversa_id) REFERENCES ec_conversas(id),
    FOREIGN KEY (origem_id) REFERENCES ec_departamentos(id),
    FOREIGN KEY (destino_id) REFERENCES ec_departamentos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_orcamento (
    id TINYINT UNSIGNED PRIMARY KEY,
    teto DECIMAL(16,6) NOT NULL DEFAULT 0,
    moeda CHAR(3) NOT NULL DEFAULT 'BRL'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO ec_orcamento (id) VALUES (1) ON DUPLICATE KEY UPDATE id=id;

CREATE TABLE IF NOT EXISTS ec_tarifas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mercado CHAR(2) NOT NULL,
    categoria VARCHAR(25) NOT NULL,
    moeda CHAR(3) NOT NULL,
    preco DECIMAL(16,6) NOT NULL,
    vigencia DATE NOT NULL,
    fonte VARCHAR(500) NOT NULL,
    UNIQUE (mercado,categoria,moeda,vigencia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_reservas (
    mensagem_id BIGINT UNSIGNED PRIMARY KEY,
    tarifa_id BIGINT UNSIGNED NOT NULL,
    competencia DATE NOT NULL,
    estimado DECIMAL(16,6) NOT NULL,
    conciliado DECIMAL(16,6) NULL,
    estado VARCHAR(16) NOT NULL DEFAULT 'reservado',
    referencia_fatura VARCHAR(120) NULL,
    KEY periodo (competencia,estado),
    FOREIGN KEY (mensagem_id) REFERENCES ec_mensagens(id),
    FOREIGN KEY (tarifa_id) REFERENCES ec_tarifas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_contatos (
    telefone VARCHAR(64) PRIMARY KEY,
    nome VARCHAR(160) NOT NULL,
    mercado CHAR(2) NOT NULL,
    usuario_vinculado BIGINT UNSIGNED NULL,
    foto_url VARCHAR(1024) NULL,
    foto_em DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_contatos');
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_contatos' AND COLUMN_NAME='foto_url');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_contatos ADD COLUMN `foto_url` VARCHAR(1024) NULL AFTER `usuario_vinculado`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_contatos' AND COLUMN_NAME='foto_em');
SET @sql := IF(@has>0 AND @col=0, "ALTER TABLE ec_contatos ADD COLUMN `foto_em` DATETIME NULL AFTER `foto_url`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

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

UPDATE ec_conversas
SET protocolo = CONCAT('EC', LPAD(id, 10, '0'))
WHERE protocolo IS NULL OR protocolo = '';

UPDATE ec_conversas c
LEFT JOIN (
    SELECT m1.conversa_id, m1.criada_em, m1.tipo, m1.direcao, m1.conteudo
    FROM ec_mensagens m1
    INNER JOIN (
        SELECT conversa_id, MAX(id) AS max_id
        FROM ec_mensagens
        GROUP BY conversa_id
    ) u ON u.conversa_id = m1.conversa_id AND u.max_id = m1.id
) ult ON ult.conversa_id = c.id
SET
    c.ultima_mensagem_em = COALESCE(ult.criada_em, c.ultima_entrada),
    c.ultima_mensagem_resumo = CASE
        WHEN ult.tipo IN ('nota_interna', 'sistema') THEN LEFT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ult.conteudo, '$.body')), ult.tipo), 160)
        WHEN ult.tipo = 'text' THEN LEFT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ult.conteudo, '$.body')), 'Mensagem'), 160)
        WHEN ult.tipo = 'image' THEN 'Imagem'
        WHEN ult.tipo = 'audio' THEN 'Áudio'
        WHEN ult.tipo = 'video' THEN 'Vídeo'
        WHEN ult.tipo = 'document' THEN 'Documento'
        WHEN ult.direcao IS NULL THEN c.ultima_mensagem_resumo
        ELSE LEFT(COALESCE(ult.tipo, 'Mensagem'), 160)
    END
WHERE c.ultima_mensagem_em IS NULL;
