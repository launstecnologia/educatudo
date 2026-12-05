-- App Educa (multiescola) — configuração global e por escola.
-- Alvo: banco MASTER. Idempotente. Sem FK para bancos de tenant.
-- Rollback: 2026_12_05_app_educa_config_master_rollback.sql

-- 1. Configuração global (chave/valor) — liga/desliga o produto e catálogo de features no nível master.
CREATE TABLE IF NOT EXISTS app_educa_config_global (
    chave VARCHAR(100) NOT NULL,
    valor TEXT NULL,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — configuração global (master)';

INSERT IGNORE INTO app_educa_config_global (chave, valor) VALUES
    ('app_ativo', '1'),
    ('cadastro_aberto', '1'),
    ('features_master', '{}'),
    ('termos_versao', '1.0'),
    ('privacidade_versao', '1.0');

-- 2. Configuração por escola. Padrão: App Educa DESLIGADO (master não autoriza, escola não habilita).
-- escola_id referencia escolas.id do mesmo master, sem FK (escola pode ser removida sem cascata de contas).
CREATE TABLE IF NOT EXISTS app_educa_escolas_config (
    escola_id INT UNSIGNED NOT NULL,
    master_autoriza TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = master autorizou a escola no App Educa',
    escola_habilita TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = admin da escola habilitou',
    codigo_escola VARCHAR(16) NULL COMMENT 'Código público curto (QR/descoberta)',
    nome_exibicao VARCHAR(160) NULL,
    cor_primaria CHAR(7) NULL COMMENT '#RRGGBB',
    logo_url VARCHAR(500) NULL,
    mensagem_boas_vindas VARCHAR(500) NULL,
    permite_codigo TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Vínculo por código da escola + CPF/senha',
    permite_convite TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Vínculo por convite',
    features_master JSON NULL COMMENT 'Features liberadas/bloqueadas pelo master para a escola',
    features_escola JSON NULL COMMENT 'Features ligadas/desligadas pela escola',
    master_autorizado_em DATETIME NULL,
    master_autorizado_por INT UNSIGNED NULL COMMENT 'usuarios_master.id',
    escola_habilitada_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (escola_id),
    UNIQUE KEY uk_app_educa_escolas_codigo (codigo_escola),
    KEY idx_app_educa_escolas_ativas (master_autoriza, escola_habilita)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'App Educa — habilitação e identidade por escola (master)';
