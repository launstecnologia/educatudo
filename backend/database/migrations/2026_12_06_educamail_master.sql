-- EducaMail no banco master: provedor global, credenciais cifradas, domínios OCI,
-- controle por escola, quotas atômicas, supressões globais, eventos de log e auditoria.
-- Segredos ficam cifrados com chave derivada de MASTER_ENCRYPTION_KEY (fora do banco).

CREATE TABLE IF NOT EXISTS educamail_provedor (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    regiao VARCHAR(40) NULL,
    tenancy_ocid VARCHAR(255) NULL,
    usuario_ocid VARCHAR(255) NULL,
    compartimento_ocid VARCHAR(255) NULL,
    fingerprint VARCHAR(64) NULL,
    endpoint_http VARCHAR(255) NULL,
    endpoint_smtp VARCHAR(255) NULL,
    smtp_porta SMALLINT UNSIGNED NOT NULL DEFAULT 587,
    smtp_seguranca VARCHAR(10) NOT NULL DEFAULT 'starttls',
    modo_envio VARCHAR(10) NOT NULL DEFAULT 'https',
    dominio_compartilhado VARCHAR(190) NULL,
    dominio_marketing VARCHAR(190) NULL,
    remetente_institucional VARCHAR(190) NULL,
    remetente_institucional_nome VARCHAR(120) NULL,
    institucional_para_master TINYINT(1) NOT NULL DEFAULT 0,
    return_path_habilitado TINYINT(1) NOT NULL DEFAULT 0,
    limite_global_minuto INT UNSIGNED NOT NULL DEFAULT 600,
    reserva_critica_percentual TINYINT UNSIGNED NOT NULL DEFAULT 20,
    limite_global_diario INT UNSIGNED NOT NULL DEFAULT 45000,
    retencao_dias_padrao SMALLINT UNSIGNED NOT NULL DEFAULT 180,
    logs_habilitados TINYINT(1) NOT NULL DEFAULT 0,
    estado VARCHAR(20) NOT NULL DEFAULT 'nao_configurado',
    teste_api_em DATETIME NULL,
    teste_api_ok TINYINT(1) NULL,
    teste_api_mensagem VARCHAR(500) NULL,
    teste_smtp_em DATETIME NULL,
    teste_smtp_ok TINYINT(1) NULL,
    teste_smtp_mensagem VARCHAR(500) NULL,
    teste_envio_em DATETIME NULL,
    teste_envio_ok TINYINT(1) NULL,
    teste_envio_mensagem VARCHAR(500) NULL,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_credenciais (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tipo VARCHAR(30) NOT NULL,
    versao INT UNSIGNED NOT NULL,
    valor_cifrado TEXT NOT NULL,
    mascara VARCHAR(40) NOT NULL DEFAULT '',
    criado_por VARCHAR(120) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revogado_em DATETIME NULL,
    UNIQUE KEY uq_educamail_credencial_versao (tipo, versao),
    KEY idx_educamail_credencial_ativa (tipo, revogado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_dominios (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    escola_id INT UNSIGNED NULL,
    dominio VARCHAR(190) NOT NULL,
    tipo VARCHAR(20) NOT NULL,
    finalidade VARCHAR(20) NOT NULL DEFAULT 'transacional',
    estado VARCHAR(20) NOT NULL DEFAULT 'pendente_dns',
    oci_dominio_id VARCHAR(255) NULL,
    oci_dkim_id VARCHAR(255) NULL,
    oci_return_path_id VARCHAR(255) NULL,
    oci_work_request_id VARCHAR(255) NULL,
    dkim_seletor VARCHAR(80) NULL,
    oci_estado_dominio VARCHAR(30) NULL,
    oci_estado_dkim VARCHAR(30) NULL,
    spf_ok TINYINT(1) NOT NULL DEFAULT 0,
    dkim_ok TINYINT(1) NOT NULL DEFAULT 0,
    dmarc_ok TINYINT(1) NOT NULL DEFAULT 0,
    return_path_ok TINYINT(1) NOT NULL DEFAULT 0,
    tentativas_verificacao INT UNSIGNED NOT NULL DEFAULT 0,
    proxima_verificacao_em DATETIME NULL,
    ultima_verificacao_em DATETIME NULL,
    erro_sanitizado VARCHAR(500) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_dominio (dominio),
    KEY idx_educamail_dominio_escola (escola_id, estado),
    KEY idx_educamail_dominio_verificacao (estado, proxima_verificacao_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_dns_registros (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    dominio_id INT UNSIGNED NOT NULL,
    finalidade VARCHAR(20) NOT NULL,
    tipo VARCHAR(10) NOT NULL,
    nome VARCHAR(255) NOT NULL,
    valor TEXT NOT NULL,
    verificado TINYINT(1) NOT NULL DEFAULT 0,
    valor_encontrado TEXT NULL,
    verificado_em DATETIME NULL,
    UNIQUE KEY uq_educamail_dns (dominio_id, finalidade),
    CONSTRAINT fk_educamail_dns_dominio FOREIGN KEY (dominio_id) REFERENCES educamail_dominios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_remetentes_aprovados (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    dominio_id INT UNSIGNED NOT NULL,
    escola_id INT UNSIGNED NULL,
    email VARCHAR(190) NOT NULL,
    oci_sender_id VARCHAR(255) NULL,
    oci_estado VARCHAR(30) NULL,
    spf_ok TINYINT(1) NOT NULL DEFAULT 0,
    erro_sanitizado VARCHAR(500) NULL,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_remetente_email (email),
    KEY idx_educamail_remetente_escola (escola_id),
    CONSTRAINT fk_educamail_remetente_dominio FOREIGN KEY (dominio_id) REFERENCES educamail_dominios (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Endereços do domínio compartilhado: unicidade global impede colisão e spoofing entre escolas.
CREATE TABLE IF NOT EXISTS educamail_enderecos_reservados (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    escola_id INT UNSIGNED NOT NULL,
    slug VARCHAR(64) NOT NULL,
    email VARCHAR(190) NOT NULL,
    departamento VARCHAR(20) NOT NULL DEFAULT 'geral',
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_endereco (email),
    UNIQUE KEY uq_educamail_escola_departamento (escola_id, departamento),
    KEY idx_educamail_endereco_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_escolas (
    escola_id INT UNSIGNED NOT NULL PRIMARY KEY,
    habilitado TINYINT(1) NOT NULL DEFAULT 0,
    suspenso TINYINT(1) NOT NULL DEFAULT 0,
    motivo_suspensao VARCHAR(255) NULL,
    slug VARCHAR(64) NULL,
    url_publica VARCHAR(255) NULL,
    modalidade VARCHAR(20) NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'nao_configurado',
    limite_diario_transacional INT UNSIGNED NOT NULL DEFAULT 2000,
    limite_diario_marketing INT UNSIGNED NOT NULL DEFAULT 1000,
    limite_diario_critico INT UNSIGNED NOT NULL DEFAULT 2000,
    limite_por_minuto INT UNSIGNED NOT NULL DEFAULT 60,
    peso_prioridade TINYINT UNSIGNED NOT NULL DEFAULT 1,
    retencao_dias SMALLINT UNSIGNED NULL,
    permite_fallback_critico TINYINT(1) NOT NULL DEFAULT 1,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_escola_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quota diária atômica: UPDATE condicional em (escola, dia, categoria).
CREATE TABLE IF NOT EXISTS educamail_uso_diario (
    escola_id INT UNSIGNED NOT NULL,
    dia DATE NOT NULL,
    categoria VARCHAR(20) NOT NULL,
    reservados INT UNSIGNED NOT NULL DEFAULT 0,
    aceitos INT UNSIGNED NOT NULL DEFAULT 0,
    falhas INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (escola_id, dia, categoria),
    KEY idx_educamail_uso_dia (dia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Taxa global por minuto (escola_id 0) e por escola, com reserva para mensagens críticas.
CREATE TABLE IF NOT EXISTS educamail_uso_minuto (
    escola_id INT UNSIGNED NOT NULL,
    minuto DATETIME NOT NULL,
    enviados INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (escola_id, minuto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Supressões no escopo real do provedor (lista OCI é por compartimento/região) e bloqueios do Master.
CREATE TABLE IF NOT EXISTS educamail_supressoes_globais (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email_hash CHAR(64) NOT NULL,
    email VARCHAR(190) NOT NULL,
    motivo VARCHAR(20) NOT NULL,
    origem VARCHAR(20) NOT NULL,
    oci_suppression_id VARCHAR(255) NULL,
    escola_origem_id INT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_supressao_global (email_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_eventos_oci (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    evento_id VARCHAR(190) NOT NULL,
    acao VARCHAR(30) NOT NULL,
    message_id VARCHAR(255) NULL,
    escola_id INT UNSIGNED NULL,
    mensagem_id BIGINT UNSIGNED NULL,
    destinatario_hash CHAR(64) NULL,
    tipo_erro VARCHAR(60) NULL,
    detalhe VARCHAR(500) NULL,
    conciliado TINYINT(1) NOT NULL DEFAULT 0,
    ocorrido_em DATETIME NOT NULL,
    recebido_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_educamail_evento (evento_id),
    KEY idx_educamail_evento_conciliar (conciliado, escola_id, ocorrido_em),
    KEY idx_educamail_evento_retencao (conciliado, recebido_em),
    KEY idx_educamail_evento_escola (escola_id, ocorrido_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_checkpoints (
    fonte VARCHAR(40) NOT NULL PRIMARY KEY,
    ate DATETIME NOT NULL,
    ultima_execucao_em DATETIME NULL,
    ultima_execucao_ok TINYINT(1) NULL,
    mensagem VARCHAR(500) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Envios síncronos do remetente institucional (código do Master, App Educa). Nunca guarda código.
CREATE TABLE IF NOT EXISTS educamail_envios_institucionais (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    finalidade VARCHAR(40) NOT NULL,
    destinatario_hash CHAR(64) NOT NULL,
    estado VARCHAR(20) NOT NULL,
    id_provedor VARCHAR(255) NULL,
    message_id VARCHAR(255) NULL,
    erro_sanitizado VARCHAR(500) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_educamail_institucional_data (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS educamail_auditoria_master (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ator VARCHAR(120) NOT NULL,
    acao VARCHAR(60) NOT NULL,
    escola_id INT UNSIGNED NULL,
    detalhe VARCHAR(1000) NULL,
    ip VARCHAR(45) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_educamail_auditoria_master_data (criado_em),
    KEY idx_educamail_auditoria_master_escola (escola_id, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO educamail_provedor (id) VALUES (1);
