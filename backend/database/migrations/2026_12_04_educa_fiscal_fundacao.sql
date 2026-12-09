-- Tenant: fundação do Educa Fiscal (Fase 1).
-- Isolamento pelo banco da escola. Nenhuma coluna de escola nesta migration.
-- Não altera tabelas do financeiro escolar nem do EducaShop.
-- Token, senha de certificado e CSC não ficam em texto puro.

CREATE TABLE IF NOT EXISTS fiscal_empresas (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    unidade_id INT NULL,
    cnpj CHAR(14) NOT NULL,
    razao_social VARCHAR(200) NOT NULL,
    endereco_json JSON NULL,
    codigo_ibge CHAR(7) NULL,
    inscricao_municipal VARCHAR(20) NULL,
    inscricao_estadual VARCHAR(20) NULL,
    crt CHAR(1) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_fiscal_empresas_cnpj (cnpj),
    KEY idx_fiscal_empresas_unidade (unidade_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_integracoes (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT NOT NULL,
    provedor VARCHAR(40) NOT NULL,
    ambiente ENUM('homologacao','producao') NOT NULL,
    provedor_empresa_id VARCHAR(40) NULL,
    habilitada TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_fiscal_integracoes (empresa_id, provedor, ambiente),
    KEY idx_fiscal_integracoes_ambiente (ambiente, habilitada),
    CONSTRAINT fk_fiscal_integracoes_empresa FOREIGN KEY (empresa_id) REFERENCES fiscal_empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_credenciais (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NOT NULL,
    versao INT NOT NULL,
    key_id VARCHAR(64) NOT NULL,
    nonce VARBINARY(16) NOT NULL,
    tag VARBINARY(16) NOT NULL,
    ciphertext MEDIUMBLOB NOT NULL,
    aad VARCHAR(255) NOT NULL,
    proposito VARCHAR(40) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_fiscal_credenciais_versao (integracao_id, versao, proposito),
    CONSTRAINT fk_fiscal_credenciais_integracao FOREIGN KEY (integracao_id) REFERENCES fiscal_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_certificados (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT NOT NULL,
    fingerprint CHAR(64) NOT NULL,
    valido_ate DATETIME NULL,
    status_provedor VARCHAR(40) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_fiscal_certificados_empresa (empresa_id),
    CONSTRAINT fk_fiscal_certificados_empresa FOREIGN KEY (empresa_id) REFERENCES fiscal_empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_configuracoes (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT NOT NULL,
    ambiente ENUM('homologacao','producao') NOT NULL,
    tipo VARCHAR(40) NOT NULL,
    config_json JSON NOT NULL,
    versao INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_fiscal_configuracoes_versao (empresa_id, ambiente, tipo, versao),
    CONSTRAINT fk_fiscal_configuracoes_empresa FOREIGN KEY (empresa_id) REFERENCES fiscal_empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_documentos (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT NOT NULL,
    integracao_id INT NOT NULL,
    ambiente ENUM('homologacao','producao') NOT NULL,
    tipo ENUM('nfse','nfsen','nfe','nfce') NOT NULL,
    referencia VARCHAR(64) NOT NULL,
    chave_negocio VARCHAR(191) NOT NULL,
    situacao ENUM(
        'rascunho','validado','na_fila','transmitindo','processando',
        'desconhecido','autorizado','rejeitado','cancelamento_pendente','cancelado'
    ) NOT NULL DEFAULT 'rascunho',
    competencia CHAR(7) NOT NULL,
    total DECIMAL(15,2) NOT NULL,
    base_tributavel DECIMAL(15,2) NOT NULL,
    snapshot_json JSON NOT NULL,
    snapshot_congelado TINYINT(1) NOT NULL DEFAULT 0,
    status_provedor VARCHAR(60) NULL,
    chave_acesso VARCHAR(44) NULL,
    protocolo VARCHAR(60) NULL,
    emitido_em DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_fiscal_documentos_ref (integracao_id, referencia),
    UNIQUE KEY uk_fiscal_documentos_intencao (integracao_id, tipo, chave_negocio),
    KEY idx_fiscal_documentos_situacao (empresa_id, situacao, competencia),
    CONSTRAINT fk_fiscal_documentos_empresa FOREIGN KEY (empresa_id) REFERENCES fiscal_empresas (id),
    CONSTRAINT fk_fiscal_documentos_integracao FOREIGN KEY (integracao_id) REFERENCES fiscal_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_documento_eventos (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    documento_id BIGINT NOT NULL,
    tipo VARCHAR(40) NOT NULL,
    situacao VARCHAR(40) NOT NULL,
    protocolo VARCHAR(60) NULL,
    payload_sanitizado JSON NULL,
    ocorrido_em DATETIME NOT NULL,
    KEY idx_fiscal_documento_eventos_doc (documento_id, ocorrido_em),
    CONSTRAINT fk_fiscal_documento_eventos_doc FOREIGN KEY (documento_id) REFERENCES fiscal_documentos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_outbox (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NOT NULL,
    documento_id BIGINT NOT NULL,
    tipo_evento VARCHAR(40) NOT NULL,
    payload JSON NOT NULL,
    tentativas INT NOT NULL DEFAULT 0,
    proxima_tentativa_em DATETIME NOT NULL,
    lease_ate DATETIME NULL,
    trabalhador VARCHAR(64) NULL,
    status ENUM('pendente','processando','concluido','falhou') NOT NULL DEFAULT 'pendente',
    ultimo_erro VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_fiscal_outbox_pronta (status, proxima_tentativa_em, lease_ate),
    CONSTRAINT fk_fiscal_outbox_integracao FOREIGN KEY (integracao_id) REFERENCES fiscal_integracoes (id),
    CONSTRAINT fk_fiscal_outbox_documento FOREIGN KEY (documento_id) REFERENCES fiscal_documentos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_webhook_eventos (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NOT NULL,
    chave_dedup VARCHAR(191) NOT NULL,
    payload_protegido JSON NOT NULL,
    recebido_em DATETIME NOT NULL,
    processado_em DATETIME NULL,
    UNIQUE KEY uk_fiscal_webhook_dedup (integracao_id, chave_dedup),
    CONSTRAINT fk_fiscal_webhook_integracao FOREIGN KEY (integracao_id) REFERENCES fiscal_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiscal_auditoria (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    empresa_id INT NOT NULL,
    ator_id INT NULL,
    acao VARCHAR(80) NOT NULL,
    alvo_tipo VARCHAR(40) NOT NULL,
    alvo_id BIGINT NULL,
    alteracoes_sanitizadas JSON NULL,
    ocorrido_em DATETIME NOT NULL,
    KEY idx_fiscal_auditoria_empresa (empresa_id, ocorrido_em),
    CONSTRAINT fk_fiscal_auditoria_empresa FOREIGN KEY (empresa_id) REFERENCES fiscal_empresas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
