-- Tenant: núcleo bancário (Fase 02).
-- Isolamento pelo banco da escola. Nenhuma coluna de escola nesta migration.
-- Não altera tabelas do financeiro escolar nem do EducaShop.
-- finance_bank_accounts continua sendo conta de caixa do razão, distinta de bancario_contas.

CREATE TABLE IF NOT EXISTS bancario_contas (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    provedor_codigo VARCHAR(40) NOT NULL,
    documento_beneficiario VARCHAR(20) NOT NULL,
    agencia VARCHAR(10) NOT NULL,
    digito_agencia VARCHAR(2) NULL,
    numero_conta VARCHAR(20) NOT NULL,
    digito_conta VARCHAR(2) NULL,
    metadados JSON NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bancario_contas_provedor (provedor_codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_integracoes (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL,
    conta_id INT NOT NULL,
    provedor_codigo VARCHAR(40) NOT NULL,
    nome VARCHAR(120) NOT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NOT NULL,
    status ENUM('rascunho','validando','ativo','erro','suspenso') NOT NULL DEFAULT 'rascunho',
    configuracoes JSON NULL,
    capacidades JSON NULL,
    versao_credencial INT NOT NULL DEFAULT 1,
    padrao TINYINT(1) NOT NULL DEFAULT 0,
    ultima_conexao_em DATETIME NULL,
    ultimo_sucesso_em DATETIME NULL,
    ultimo_erro_em DATETIME NULL,
    criado_por INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_bancario_integracoes_uuid (uuid),
    KEY idx_bancario_integracoes_conta (conta_id),
    KEY idx_bancario_integracoes_ambiente (ambiente, status),
    CONSTRAINT fk_bancario_integracoes_conta FOREIGN KEY (conta_id) REFERENCES bancario_contas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_credenciais (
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
    UNIQUE KEY uk_bancario_credenciais_versao (integracao_id, versao, proposito),
    CONSTRAINT fk_bancario_credenciais_integracao FOREIGN KEY (integracao_id) REFERENCES bancario_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_certificados (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NOT NULL,
    versao INT NOT NULL,
    fingerprint CHAR(64) NOT NULL,
    validade DATE NULL,
    caminho_relativo VARCHAR(255) NOT NULL,
    senha_key_id VARCHAR(64) NULL,
    senha_nonce VARBINARY(16) NULL,
    senha_tag VARBINARY(16) NULL,
    senha_ciphertext VARBINARY(512) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_bancario_certificados_versao (integracao_id, versao),
    CONSTRAINT fk_bancario_certificados_integracao FOREIGN KEY (integracao_id) REFERENCES bancario_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_perfis_cobranca (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    desconto_tipo ENUM('nenhum','fixo','percentual') NOT NULL DEFAULT 'nenhum',
    desconto_valor DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    desconto_data DATE NULL,
    multa_percentual DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    juros_percentual_mes DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    abatimento DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    dia_vencimento TINYINT NULL,
    dias_limite_recebimento INT NULL,
    estrategia_emissao ENUM('sob_demanda','mensal','antecipada','manual','lote') NOT NULL DEFAULT 'sob_demanda',
    dias_antecipacao INT NULL,
    vigencia_inicio DATE NOT NULL,
    vigencia_fim DATE NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_rotas (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    finalidade ENUM('mensalidade','educashop','avulsa') NOT NULL,
    categoria VARCHAR(40) NULL,
    unidade_id INT NULL,
    modalidade VARCHAR(40) NOT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NOT NULL,
    integracao_id INT NOT NULL,
    prioridade INT NOT NULL DEFAULT 100,
    vigencia_inicio DATE NOT NULL,
    vigencia_fim DATE NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bancario_rotas_busca (finalidade, ambiente, modalidade, ativo),
    CONSTRAINT fk_bancario_rotas_integracao FOREIGN KEY (integracao_id) REFERENCES bancario_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_operacoes (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NOT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NOT NULL,
    origem_tipo ENUM('parcela','cobranca') NOT NULL,
    origem_id INT NOT NULL,
    versao INT NOT NULL,
    operacao VARCHAR(40) NOT NULL,
    chave_idempotencia VARCHAR(191) NOT NULL,
    status ENUM('reservada','enviada','desconhecido','concluida','falha','falha_configuracao') NOT NULL DEFAULT 'reservada',
    titulo_id BIGINT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_bancario_operacao (integracao_id, ambiente, origem_tipo, origem_id, versao, operacao),
    KEY idx_bancario_operacoes_chave (chave_idempotencia),
    CONSTRAINT fk_bancario_operacoes_integracao FOREIGN KEY (integracao_id) REFERENCES bancario_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_titulos (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NOT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NOT NULL,
    origem_tipo ENUM('parcela','cobranca') NOT NULL,
    origem_id INT NOT NULL,
    versao INT NOT NULL,
    metodo VARCHAR(40) NOT NULL,
    id_externo VARCHAR(64) NULL,
    nosso_numero VARCHAR(30) NULL,
    seu_numero VARCHAR(30) NULL,
    txid VARCHAR(64) NULL,
    valor_original DECIMAL(15,2) NOT NULL,
    valor_desconto DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    valor_multa DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    valor_juros DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    valor_pago DECIMAL(15,2) NULL,
    data_vencimento DATE NOT NULL,
    expira_em DATETIME NULL,
    codigo_barras VARCHAR(54) NULL,
    linha_digitavel VARCHAR(60) NULL,
    pix_copia_cola TEXT NULL,
    status ENUM('pendente','processando','emitido','vencido','parcialmente_pago','pago','liquidado','cancelamento_solicitado','cancelado','expirado','falhou','desconhecido') NOT NULL DEFAULT 'pendente',
    status_provedor VARCHAR(40) NULL,
    emitido_em DATETIME NULL,
    pago_em DATETIME NULL,
    cancelado_em DATETIME NULL,
    snapshot_regras JSON NULL,
    trava_ativa VARCHAR(96) GENERATED ALWAYS AS (
        IF(status IN ('pendente','processando','emitido','vencido','parcialmente_pago','pago','liquidado','cancelamento_solicitado','desconhecido'),
           CONCAT(origem_tipo, '|', origem_id, '|', ambiente),
           NULL)
    ) STORED,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_bancario_titulos_trava (trava_ativa),
    UNIQUE KEY uk_bancario_titulos_externo (integracao_id, ambiente, id_externo),
    KEY idx_bancario_titulos_origem (origem_tipo, origem_id, ambiente),
    CONSTRAINT fk_bancario_titulos_integracao FOREIGN KEY (integracao_id) REFERENCES bancario_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_titulo_eventos (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    titulo_id BIGINT NOT NULL,
    evento VARCHAR(40) NOT NULL,
    status_anterior VARCHAR(40) NULL,
    status_novo VARCHAR(40) NULL,
    correlation_id CHAR(36) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bancario_titulo_eventos (titulo_id),
    CONSTRAINT fk_bancario_titulo_eventos_titulo FOREIGN KEY (titulo_id) REFERENCES bancario_titulos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_transacoes (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NOT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NOT NULL,
    id_transacao_externa VARCHAR(64) NOT NULL,
    e2eid VARCHAR(64) NULL,
    titulo_id BIGINT NULL,
    valor_bruto DECIMAL(15,2) NOT NULL,
    tarifa DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    valor_liquido DECIMAL(15,2) NOT NULL,
    data_pagamento DATE NOT NULL,
    data_liquidacao DATE NULL,
    moeda CHAR(3) NOT NULL DEFAULT 'BRL',
    status VARCHAR(40) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_bancario_transacoes_externa (integracao_id, ambiente, id_transacao_externa),
    KEY idx_bancario_transacoes_titulo (titulo_id),
    CONSTRAINT fk_bancario_transacoes_integracao FOREIGN KEY (integracao_id) REFERENCES bancario_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_webhook_eventos (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NOT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NOT NULL,
    chave_dedup VARCHAR(191) NOT NULL,
    payload_hash CHAR(64) NOT NULL,
    autenticado TINYINT(1) NOT NULL DEFAULT 0,
    status VARCHAR(40) NOT NULL,
    tentativas INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_bancario_webhook_dedup (integracao_id, ambiente, chave_dedup),
    CONSTRAINT fk_bancario_webhook_integracao FOREIGN KEY (integracao_id) REFERENCES bancario_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_conciliacoes (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    transacao_id BIGINT NULL,
    titulo_id BIGINT NULL,
    origem_tipo ENUM('parcela','cobranca') NOT NULL,
    origem_id INT NOT NULL,
    tipo_divergencia VARCHAR(40) NOT NULL,
    resolucao VARCHAR(40) NULL,
    operador_id INT NULL,
    evidencia VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bancario_conciliacoes_origem (origem_tipo, origem_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_devolucoes (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NOT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NOT NULL,
    transacao_id BIGINT NOT NULL,
    id_externo VARCHAR(64) NULL,
    chave_idempotencia VARCHAR(191) NOT NULL,
    valor DECIMAL(15,2) NOT NULL,
    status ENUM('solicitada','parcial','devolvida','falhou') NOT NULL DEFAULT 'solicitada',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_bancario_devolucoes_chave (integracao_id, ambiente, chave_idempotencia),
    KEY idx_bancario_devolucoes_transacao (transacao_id),
    CONSTRAINT fk_bancario_devolucoes_integracao FOREIGN KEY (integracao_id) REFERENCES bancario_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_logs (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NULL,
    ator VARCHAR(80) NULL,
    acao VARCHAR(80) NOT NULL,
    correlation_id CHAR(36) NULL,
    resultado VARCHAR(40) NOT NULL,
    detalhe VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bancario_logs_integracao (integracao_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_auditoria (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NULL,
    ator VARCHAR(80) NULL,
    acao VARCHAR(80) NOT NULL,
    correlation_id CHAR(36) NULL,
    resultado VARCHAR(40) NOT NULL,
    detalhe VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bancario_auditoria_integracao (integracao_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_fila (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NOT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NOT NULL,
    tipo VARCHAR(40) NOT NULL,
    payload JSON NOT NULL,
    status ENUM('pendente','processando','concluido','falha','dlq') NOT NULL DEFAULT 'pendente',
    tentativas INT NOT NULL DEFAULT 0,
    max_tentativas INT NOT NULL DEFAULT 5,
    disponivel_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    lease_ate DATETIME NULL,
    trabalhador VARCHAR(64) NULL,
    ultimo_erro VARCHAR(255) NULL,
    correlation_id CHAR(36) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bancario_fila_pronta (status, disponivel_em, lease_ate),
    CONSTRAINT fk_bancario_fila_integracao FOREIGN KEY (integracao_id) REFERENCES bancario_integracoes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bancario_outbox (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    integracao_id INT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NULL,
    tipo VARCHAR(40) NOT NULL,
    payload_hash CHAR(64) NOT NULL,
    status ENUM('pendente','publicado','falhou') NOT NULL DEFAULT 'pendente',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bancario_outbox_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
