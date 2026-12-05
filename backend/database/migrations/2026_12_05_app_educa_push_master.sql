-- App Educa — tokens push, eventos de notificação e marcadores de sincronização.
-- Alvo: banco MASTER. Idempotente. Credenciais FCM/APNs do App Educa são separadas do white label (via env).
-- Rollback: 2026_12_05_app_educa_push_master_rollback.sql

CREATE TABLE IF NOT EXISTS app_educa_tokens_push (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id BIGINT UNSIGNED NOT NULL,
    dispositivo_id BIGINT UNSIGNED NULL,
    token_hash CHAR(64) NOT NULL COMMENT 'sha256 do token FCM (chave de unicidade)',
    fcm_token TEXT NULL COMMENT 'NULL quando desativado',
    plataforma ENUM('android','ios') NOT NULL DEFAULT 'android',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    ultimo_envio_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_app_educa_tokens_hash (token_hash),
    KEY idx_app_educa_tokens_conta (conta_id, ativo),
    KEY idx_app_educa_tokens_dispositivo (dispositivo_id),
    CONSTRAINT fk_app_educa_tokens_conta
        FOREIGN KEY (conta_id) REFERENCES app_educa_contas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — tokens FCM por conta/aparelho (master)';

CREATE TABLE IF NOT EXISTS app_educa_eventos_notificacao (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    escola_id INT UNSIGNED NOT NULL,
    responsavel_id INT UNSIGNED NOT NULL COMMENT 'responsaveis.id no tenant',
    aluno_id INT UNSIGNED NULL,
    tipo VARCHAR(60) NOT NULL DEFAULT 'geral',
    titulo VARCHAR(160) NOT NULL,
    corpo VARCHAR(500) NOT NULL,
    dados_json JSON NULL,
    origem_tipo VARCHAR(40) NOT NULL DEFAULT 'manual',
    origem_id BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Idempotência: id da origem no tenant',
    status ENUM('pendente','enviado','falhou','ignorado') NOT NULL DEFAULT 'pendente',
    tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    enviar_apos DATETIME NULL,
    enviado_em DATETIME NULL,
    lido_em DATETIME NULL,
    erro VARCHAR(255) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_app_educa_eventos_uuid (uuid),
    UNIQUE KEY uk_app_educa_eventos_origem (escola_id, responsavel_id, origem_tipo, origem_id),
    KEY idx_app_educa_eventos_fila (status, enviar_apos),
    KEY idx_app_educa_eventos_destino (escola_id, responsavel_id, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — fila/histórico central de notificações (master)';

CREATE TABLE IF NOT EXISTS app_educa_push_marcadores (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    escola_id INT UNSIGNED NOT NULL,
    fonte VARCHAR(40) NOT NULL COMMENT 'Ex.: notificacoes_push_envios',
    ultimo_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_app_educa_marcadores (escola_id, fonte)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — cursor de sincronização do cron de push por escola (master)';
