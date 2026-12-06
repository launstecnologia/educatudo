-- EducaMail no banco da escola: configuração de envio, remetentes por departamento,
-- modelos personalizados, fila (outbox transacional), destinatários, anexos privados,
-- eventos de entrega, supressões, descadastros, consentimentos, campanhas e auditoria.

CREATE TABLE IF NOT EXISTS educamail_config (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    modalidade VARCHAR(20) NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'nao_configurado',
    dominio VARCHAR(190) NULL,
    smtp_host VARCHAR(190) NULL,
    smtp_porta SMALLINT UNSIGNED NULL,
    smtp_seguranca VARCHAR(10) NULL,
    smtp_usuario VARCHAR(190) NULL,
    smtp_senha_cifrada TEXT NULL,
    versao INT UNSIGNED NOT NULL DEFAULT 1,
    ultimo_teste_em DATETIME NULL,
    ultimo_teste_ok TINYINT(1) NULL,
    ultimo_teste_mensagem VARCHAR(500) NULL,
    ativado_em DATETIME NULL,
    erro_sanitizado VARCHAR(500) NULL,
    atualizado_por INT UNSIGNED NULL,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_remetentes (
    departamento VARCHAR(20) NOT NULL PRIMARY KEY,
    herdar_geral TINYINT(1) NOT NULL DEFAULT 1,
    email VARCHAR(190) NULL,
    nome VARCHAR(120) NULL,
    reply_to VARCHAR(190) NULL,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_modelos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    chave VARCHAR(80) NOT NULL,
    versao INT UNSIGNED NOT NULL,
    modulo VARCHAR(40) NOT NULL,
    assunto VARCHAR(255) NOT NULL,
    html MEDIUMTEXT NOT NULL,
    texto MEDIUMTEXT NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    criado_por INT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_modelo_versao (chave, versao),
    KEY idx_educamail_modelo_ativo (chave, ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_campanhas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(160) NOT NULL,
    departamento VARCHAR(20) NOT NULL DEFAULT 'marketing',
    assunto VARCHAR(255) NOT NULL,
    html MEDIUMTEXT NOT NULL,
    texto MEDIUMTEXT NOT NULL,
    segmento_json TEXT NOT NULL,
    base_legal VARCHAR(30) NOT NULL DEFAULT 'consentimento',
    estado VARCHAR(25) NOT NULL DEFAULT 'rascunho',
    agendada_para DATETIME NULL,
    fuso VARCHAR(40) NOT NULL DEFAULT 'America/Sao_Paulo',
    total_destinatarios INT UNSIGNED NOT NULL DEFAULT 0,
    total_enfileirados INT UNSIGNED NOT NULL DEFAULT 0,
    total_ignorados INT UNSIGNED NOT NULL DEFAULT 0,
    criado_por INT UNSIGNED NULL,
    editado_por INT UNSIGNED NULL,
    aprovado_por INT UNSIGNED NULL,
    aprovado_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_educamail_campanha_estado (estado, agendada_para)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A própria tabela é a outbox: gravada na mesma transação do negócio, consumida com SKIP LOCKED.
CREATE TABLE IF NOT EXISTS educamail_mensagens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    chave_idempotencia CHAR(64) NOT NULL,
    origem_modulo VARCHAR(40) NOT NULL,
    evento VARCHAR(60) NOT NULL,
    categoria VARCHAR(20) NOT NULL,
    departamento VARCHAR(20) NOT NULL DEFAULT 'geral',
    modelo_chave VARCHAR(80) NULL,
    modelo_versao INT UNSIGNED NULL,
    remetente_email VARCHAR(190) NULL,
    remetente_nome VARCHAR(120) NULL,
    reply_to VARCHAR(190) NULL,
    assunto VARCHAR(255) NOT NULL,
    corpo_html MEDIUMTEXT NULL,
    corpo_texto MEDIUMTEXT NULL,
    prioridade TINYINT UNSIGNED NOT NULL DEFAULT 5,
    estado VARCHAR(20) NOT NULL DEFAULT 'queued',
    fase VARCHAR(20) NULL,
    tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_tentativas TINYINT UNSIGNED NOT NULL DEFAULT 6,
    na_dlq TINYINT(1) NOT NULL DEFAULT 0,
    disponivel_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    bloqueado_ate DATETIME NULL,
    bloqueado_por CHAR(32) NULL,
    expira_em DATETIME NULL,
    provedor VARCHAR(40) NULL,
    id_provedor VARCHAR(255) NULL,
    message_id_header VARCHAR(255) NULL,
    erro_sanitizado VARCHAR(500) NULL,
    campanha_id INT UNSIGNED NULL,
    criado_por INT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    submetido_em DATETIME NULL,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_idempotencia (chave_idempotencia),
    KEY idx_educamail_fila (estado, na_dlq, prioridade, disponivel_em),
    KEY idx_educamail_lease (estado, bloqueado_ate),
    KEY idx_educamail_retencao (estado, criado_em),
    KEY idx_educamail_historico (criado_em, categoria),
    KEY idx_educamail_campanha (campanha_id, estado),
    UNIQUE KEY uq_educamail_message_id (message_id_header)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_destinatarios (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mensagem_id BIGINT UNSIGNED NOT NULL,
    email VARCHAR(190) NOT NULL,
    nome VARCHAR(120) NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'queued',
    erro_sanitizado VARCHAR(500) NULL,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_destinatario (mensagem_id, email),
    KEY idx_educamail_destinatario_email (email),
    CONSTRAINT fk_educamail_destinatario_mensagem FOREIGN KEY (mensagem_id) REFERENCES educamail_mensagens (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Anexo = referência a arquivo privado em storage/educamail/<TENANT_SLUG>/; nunca URL pública.
CREATE TABLE IF NOT EXISTS educamail_anexos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mensagem_id BIGINT UNSIGNED NOT NULL,
    nome VARCHAR(190) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    tamanho INT UNSIGNED NOT NULL,
    caminho_relativo VARCHAR(255) NOT NULL,
    sha256 CHAR(64) NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_educamail_anexo_mensagem (mensagem_id),
    CONSTRAINT fk_educamail_anexo_mensagem FOREIGN KEY (mensagem_id) REFERENCES educamail_mensagens (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_eventos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mensagem_id BIGINT UNSIGNED NOT NULL,
    tipo VARCHAR(20) NOT NULL,
    origem VARCHAR(20) NOT NULL,
    evento_externo_id VARCHAR(190) NULL,
    detalhe VARCHAR(500) NULL,
    ocorrido_em DATETIME NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_evento_externo (evento_externo_id),
    KEY idx_educamail_evento_mensagem (mensagem_id, ocorrido_em),
    CONSTRAINT fk_educamail_evento_mensagem FOREIGN KEY (mensagem_id) REFERENCES educamail_mensagens (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_supressoes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    motivo VARCHAR(20) NOT NULL,
    escopo VARCHAR(20) NOT NULL DEFAULT 'todos',
    origem VARCHAR(20) NOT NULL,
    contagem SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    expira_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_supressao (email, escopo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_descadastros (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    categoria VARCHAR(20) NOT NULL DEFAULT 'marketing',
    origem VARCHAR(20) NOT NULL,
    mensagem_id BIGINT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_descadastro (email, categoria)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_consentimentos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    base_legal VARCHAR(30) NOT NULL,
    origem VARCHAR(120) NOT NULL,
    registrado_por INT UNSIGNED NULL,
    registrado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revogado_em DATETIME NULL,
    UNIQUE KEY uq_educamail_consentimento (email, base_legal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_campanha_destinatarios (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    campanha_id INT UNSIGNED NOT NULL,
    email VARCHAR(190) NOT NULL,
    nome VARCHAR(120) NULL,
    usuario_id INT UNSIGNED NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendente',
    motivo VARCHAR(60) NULL,
    mensagem_id BIGINT UNSIGNED NULL,
    UNIQUE KEY uq_educamail_campanha_email (campanha_id, email),
    KEY idx_educamail_campanha_pendente (campanha_id, estado, id),
    CONSTRAINT fk_educamail_campanha_dest FOREIGN KEY (campanha_id) REFERENCES educamail_campanhas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_auditoria (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NULL,
    acao VARCHAR(60) NOT NULL,
    detalhe VARCHAR(1000) NULL,
    ip VARCHAR(45) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_educamail_auditoria_data (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO educamail_config (id) VALUES (1);
INSERT IGNORE INTO educamail_remetentes (departamento, herdar_geral) VALUES
    ('geral', 0), ('financeiro', 1), ('secretaria', 1), ('pedagogico', 1), ('matriculas', 1), ('marketing', 1);
