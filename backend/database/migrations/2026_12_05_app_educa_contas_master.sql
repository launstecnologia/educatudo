-- App Educa — conta global do responsável, sessões, dispositivos e códigos de verificação.
-- Alvo: banco MASTER. Idempotente. CPF NÃO é armazenado na conta global (fica no tenant).
-- Rollback: 2026_12_05_app_educa_contas_master_rollback.sql

CREATE TABLE IF NOT EXISTS app_educa_contas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    nome VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL COMMENT 'Normalizado em minúsculas',
    email_verificado_em DATETIME NULL,
    telefone VARCHAR(20) NULL,
    senha_hash VARCHAR(255) NOT NULL,
    status ENUM('ativa','suspensa','exclusao_pendente','excluida') NOT NULL DEFAULT 'ativa',
    tentativas_login SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    bloqueada_ate DATETIME NULL,
    ultimo_login_em DATETIME NULL,
    excluida_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_app_educa_contas_uuid (uuid),
    UNIQUE KEY uk_app_educa_contas_email (email),
    KEY idx_app_educa_contas_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — conta global (master). Sem CPF.';

CREATE TABLE IF NOT EXISTS app_educa_dispositivos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id BIGINT UNSIGNED NOT NULL,
    device_id VARCHAR(128) NOT NULL,
    plataforma ENUM('android','ios') NOT NULL DEFAULT 'android',
    versao_app VARCHAR(50) NULL,
    ultimo_acesso_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_app_educa_dispositivos_conta_device (conta_id, device_id),
    CONSTRAINT fk_app_educa_dispositivos_conta
        FOREIGN KEY (conta_id) REFERENCES app_educa_contas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — aparelhos da conta (master)';

CREATE TABLE IF NOT EXISTS app_educa_sessoes (
    id CHAR(36) NOT NULL,
    conta_id BIGINT UNSIGNED NOT NULL,
    dispositivo_id BIGINT UNSIGNED NULL,
    vinculo_ativo_id BIGINT UNSIGNED NULL COMMENT 'Contexto escolar selecionado (app_educa_vinculos.id, sem FK)',
    refresh_token_hash CHAR(64) NOT NULL,
    refresh_anterior_hash CHAR(64) NULL COMMENT 'Detecção de reuso do refresh rotacionado',
    expira_em DATETIME NOT NULL,
    revogada_em DATETIME NULL,
    ip VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultimo_uso_em DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_app_educa_sessoes_refresh (refresh_token_hash),
    KEY idx_app_educa_sessoes_conta (conta_id, revogada_em),
    KEY idx_app_educa_sessoes_expira (expira_em),
    CONSTRAINT fk_app_educa_sessoes_conta
        FOREIGN KEY (conta_id) REFERENCES app_educa_contas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — sessões com refresh token rotativo (master)';

CREATE TABLE IF NOT EXISTS app_educa_codigos_verificacao (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id BIGINT UNSIGNED NOT NULL,
    finalidade ENUM('verificar_email','recuperar_senha') NOT NULL,
    codigo_hash CHAR(64) NOT NULL COMMENT 'sha256 do código (o código em claro nunca é gravado)',
    tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expira_em DATETIME NOT NULL,
    usado_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_app_educa_codigos_conta (conta_id, finalidade, usado_em),
    KEY idx_app_educa_codigos_expira (expira_em),
    CONSTRAINT fk_app_educa_codigos_conta
        FOREIGN KEY (conta_id) REFERENCES app_educa_contas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — códigos de verificação de e-mail e recuperação de senha (master)';
