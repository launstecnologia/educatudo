-- App Educa — vínculos conta global ↔ responsável de uma escola, e convites.
-- Alvo: banco MASTER. Idempotente. Sem FK para tenant: responsavel_id é o id em `responsaveis` do banco da escola.
-- Um responsável de uma escola só pode estar ativo em UMA conta (sem fusão automática por CPF).
-- Rollback: 2026_12_05_app_educa_vinculos_master_rollback.sql

CREATE TABLE IF NOT EXISTS app_educa_convites (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    escola_id INT UNSIGNED NOT NULL,
    responsavel_id INT UNSIGNED NOT NULL COMMENT 'responsaveis.id no tenant (validado ao criar e ao usar)',
    token_hash CHAR(64) NOT NULL COMMENT 'sha256 do token (o token em claro só é exibido na criação)',
    descricao VARCHAR(255) NULL,
    criado_por_usuario_id INT UNSIGNED NULL COMMENT 'usuarios.id do admin no tenant',
    status ENUM('ativo','usado','revogado','expirado') NOT NULL DEFAULT 'ativo',
    max_usos TINYINT UNSIGNED NOT NULL DEFAULT 1,
    usos TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expira_em DATETIME NOT NULL,
    usado_em DATETIME NULL,
    usado_por_conta_id BIGINT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_app_educa_convites_uuid (uuid),
    UNIQUE KEY uk_app_educa_convites_token (token_hash),
    KEY idx_app_educa_convites_escola (escola_id, status, expira_em),
    KEY idx_app_educa_convites_responsavel (escola_id, responsavel_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — convites de vínculo (master)';

CREATE TABLE IF NOT EXISTS app_educa_vinculos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL COMMENT 'Identificador público enviado pelo app em X-Vinculo',
    conta_id BIGINT UNSIGNED NOT NULL,
    escola_id INT UNSIGNED NOT NULL,
    responsavel_id INT UNSIGNED NOT NULL COMMENT 'responsaveis.id no tenant',
    status ENUM('ativo','pendente','revogado','bloqueado') NOT NULL DEFAULT 'ativo',
    origem ENUM('convite','codigo_escola','admin') NOT NULL,
    convite_id BIGINT UNSIGNED NULL,
    vinculado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revogado_em DATETIME NULL,
    revogado_por ENUM('conta','escola','master','sistema') NULL,
    ultimo_acesso_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_app_educa_vinculos_uuid (uuid),
    UNIQUE KEY uk_app_educa_vinculos_escola_responsavel (escola_id, responsavel_id),
    KEY idx_app_educa_vinculos_conta (conta_id, status),
    KEY idx_app_educa_vinculos_escola (escola_id, status),
    CONSTRAINT fk_app_educa_vinculos_conta
        FOREIGN KEY (conta_id) REFERENCES app_educa_contas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — vínculo conta global ↔ responsável da escola (master)';
