-- App Educa — auditoria, consentimentos e solicitações de exclusão (LGPD).
-- Alvo: banco MASTER. Idempotente. Auditoria não grava CPF, senha, token nem código de verificação.
-- Rollback: 2026_12_05_app_educa_lgpd_master_rollback.sql

CREATE TABLE IF NOT EXISTS app_educa_auditoria (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id BIGINT UNSIGNED NULL,
    escola_id INT UNSIGNED NULL,
    vinculo_id BIGINT UNSIGNED NULL,
    acao VARCHAR(80) NOT NULL,
    ator ENUM('conta','escola','master','sistema') NOT NULL DEFAULT 'conta',
    ator_id INT UNSIGNED NULL COMMENT 'usuario_master/usuarios.id quando ator = master/escola',
    ip VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    request_id VARCHAR(80) NULL,
    detalhes_json JSON NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_app_educa_auditoria_conta (conta_id, criado_em),
    KEY idx_app_educa_auditoria_escola (escola_id, criado_em),
    KEY idx_app_educa_auditoria_acao (acao, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — trilha de auditoria (master). Sem FK: sobrevive à exclusão da conta.';

CREATE TABLE IF NOT EXISTS app_educa_consentimentos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id BIGINT UNSIGNED NOT NULL,
    tipo VARCHAR(40) NOT NULL COMMENT 'termos_uso | politica_privacidade | push',
    versao VARCHAR(20) NOT NULL,
    aceito TINYINT(1) NOT NULL DEFAULT 1,
    ip VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revogado_em DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_app_educa_consent_conta (conta_id, tipo, criado_em),
    CONSTRAINT fk_app_educa_consent_conta
        FOREIGN KEY (conta_id) REFERENCES app_educa_contas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — consentimentos da conta (master)';

CREATE TABLE IF NOT EXISTS app_educa_solicitacoes_exclusao (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    conta_id BIGINT UNSIGNED NOT NULL,
    status ENUM('pendente','cancelada','executada') NOT NULL DEFAULT 'pendente',
    motivo VARCHAR(255) NULL,
    solicitado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    executar_apos DATETIME NOT NULL COMMENT 'Fim do período de carência',
    cancelada_em DATETIME NULL,
    executada_em DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_app_educa_exclusao_uuid (uuid),
    KEY idx_app_educa_exclusao_fila (status, executar_apos),
    KEY idx_app_educa_exclusao_conta (conta_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — pedidos de exclusão de conta (master). Sem FK: registro sobrevive à conta anonimizada.';
