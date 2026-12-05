-- Tenant: operação CNAB 240 BB (F2–F8).
-- Isolamento pelo banco da escola. Sem coluna escola_id.
-- Depende de cnab_carteiras / cnab_sequencias (2026_12_05_cnab_bb_carteiras).

CREATE TABLE IF NOT EXISTS cnab_titulos (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    carteira_id INT NOT NULL,
    origem_tipo ENUM('parcela','cobranca') NOT NULL,
    origem_id INT NOT NULL,
    nosso_numero VARCHAR(20) NOT NULL,
    seu_numero VARCHAR(20) NOT NULL,
    valor_nominal DECIMAL(15,2) NOT NULL,
    valor_desconto DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    data_desconto DATE NULL,
    valor_juros_dia DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    valor_multa DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    valor_abatimento DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    data_vencimento DATE NOT NULL,
    pagador_nome VARCHAR(200) NOT NULL,
    pagador_documento VARCHAR(20) NOT NULL,
    pagador_tipo_doc TINYINT NOT NULL DEFAULT 1,
    pagador_logradouro VARCHAR(200) NULL,
    pagador_bairro VARCHAR(80) NULL,
    pagador_cep VARCHAR(8) NULL,
    pagador_cidade VARCHAR(80) NULL,
    pagador_uf CHAR(2) NULL,
    aluno_id INT NULL,
    snapshot_json JSON NULL,
    status_bancario ENUM(
        'rascunho','incluido_remessa','enviado','registrado','rejeitado',
        'liquidado','baixado','cancelado','alterado'
    ) NOT NULL DEFAULT 'rascunho',
    status_financeiro ENUM('aberto','pago','parcial','estornado','baixado_manual') NOT NULL DEFAULT 'aberto',
    codigo_barras VARCHAR(44) NULL,
    linha_digitavel VARCHAR(54) NULL,
    pdf_liberado TINYINT(1) NOT NULL DEFAULT 0,
    registrado_em DATETIME NULL,
    liquidado_em DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_cnab_titulo_origem_ativo (origem_tipo, origem_id, carteira_id),
    UNIQUE KEY uk_cnab_titulo_nosso (carteira_id, nosso_numero),
    KEY idx_cnab_titulo_status (status_bancario, status_financeiro),
    KEY idx_cnab_titulo_venc (data_vencimento),
    CONSTRAINT fk_cnab_titulos_carteira FOREIGN KEY (carteira_id) REFERENCES cnab_carteiras (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_remessas (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    carteira_id INT NOT NULL,
    sequencia_arquivo INT NOT NULL,
    nome_arquivo VARCHAR(120) NOT NULL,
    hash_sha256 CHAR(64) NOT NULL,
    caminho_relativo VARCHAR(255) NOT NULL,
    qtd_titulos INT NOT NULL DEFAULT 0,
    valor_total DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    status ENUM(
        'rascunho','gerada','exportada','envio_informado',
        'processada_parcialmente','processada','rejeitada','cancelada'
    ) NOT NULL DEFAULT 'rascunho',
    protocolo_envio VARCHAR(80) NULL,
    criado_por INT NULL,
    exportado_em DATETIME NULL,
    envio_informado_em DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_cnab_remessa_hash (hash_sha256),
    UNIQUE KEY uk_cnab_remessa_seq (carteira_id, sequencia_arquivo),
    KEY idx_cnab_remessa_status (status),
    CONSTRAINT fk_cnab_remessas_carteira FOREIGN KEY (carteira_id) REFERENCES cnab_carteiras (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_remessa_itens (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    remessa_id BIGINT NOT NULL,
    titulo_id BIGINT NOT NULL,
    movimento CHAR(2) NOT NULL DEFAULT '01',
    sequencial_lote INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_cnab_remessa_item (remessa_id, titulo_id),
    CONSTRAINT fk_cnab_remessa_itens_remessa FOREIGN KEY (remessa_id) REFERENCES cnab_remessas (id),
    CONSTRAINT fk_cnab_remessa_itens_titulo FOREIGN KEY (titulo_id) REFERENCES cnab_titulos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_retornos (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    carteira_id INT NULL,
    nome_arquivo VARCHAR(180) NOT NULL,
    hash_sha256 CHAR(64) NOT NULL,
    caminho_relativo VARCHAR(255) NOT NULL,
    banco_codigo CHAR(3) NULL,
    convenio VARCHAR(20) NULL,
    qtd_registros INT NOT NULL DEFAULT 0,
    valor_total DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    status ENUM(
        'recebido','validado','previa','processando','processado',
        'processado_parcial','rejeitado_estrutura','bloqueado'
    ) NOT NULL DEFAULT 'recebido',
    progresso_pct TINYINT NOT NULL DEFAULT 0,
    mensagem VARCHAR(255) NULL,
    importado_por INT NULL,
    processado_por INT NULL,
    processado_em DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_cnab_retorno_hash (hash_sha256),
    KEY idx_cnab_retorno_status (status),
    CONSTRAINT fk_cnab_retornos_carteira FOREIGN KEY (carteira_id) REFERENCES cnab_carteiras (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_retorno_itens (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    retorno_id BIGINT NOT NULL,
    titulo_id BIGINT NULL,
    lote INT NULL,
    sequencial INT NULL,
    nosso_numero VARCHAR(20) NULL,
    seu_numero VARCHAR(20) NULL,
    codigo_movimento VARCHAR(10) NULL,
    codigo_ocorrencia VARCHAR(20) NULL,
    descricao_ocorrencia VARCHAR(255) NULL,
    valor_nominal DECIMAL(15,2) NULL,
    valor_pago DECIMAL(15,2) NULL,
    valor_desconto DECIMAL(15,2) NULL,
    valor_juros DECIMAL(15,2) NULL,
    valor_tarifa DECIMAL(15,2) NULL,
    valor_liquido DECIMAL(15,2) NULL,
    data_ocorrencia DATE NULL,
    data_credito DATE NULL,
    identidade_evento VARCHAR(120) NOT NULL,
    status_item ENUM(
        'pendente','aplicado','ignorado','duplicado','desconhecido','erro','revisao'
    ) NOT NULL DEFAULT 'pendente',
    raw_segmentos JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_cnab_retorno_identidade (retorno_id, identidade_evento),
    KEY idx_cnab_retorno_item_status (status_item),
    KEY idx_cnab_retorno_item_titulo (titulo_id),
    CONSTRAINT fk_cnab_retorno_itens_retorno FOREIGN KEY (retorno_id) REFERENCES cnab_retornos (id),
    CONSTRAINT fk_cnab_retorno_itens_titulo FOREIGN KEY (titulo_id) REFERENCES cnab_titulos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_eventos (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    titulo_id BIGINT NOT NULL,
    retorno_item_id BIGINT NULL,
    tipo ENUM(
        'registro_aceito','registro_rejeitado','liquidacao','baixa',
        'alteracao','estorno','tarifa','desconhecido'
    ) NOT NULL,
    identidade_evento VARCHAR(120) NOT NULL,
    valor DECIMAL(15,2) NULL,
    dados_json JSON NULL,
    aplicado TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_cnab_evento_identidade (identidade_evento),
    KEY idx_cnab_evento_titulo (titulo_id),
    CONSTRAINT fk_cnab_eventos_titulo FOREIGN KEY (titulo_id) REFERENCES cnab_titulos (id),
    CONSTRAINT fk_cnab_eventos_item FOREIGN KEY (retorno_item_id) REFERENCES cnab_retorno_itens (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_inconsistencias (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    retorno_item_id BIGINT NULL,
    titulo_id BIGINT NULL,
    tipo VARCHAR(40) NOT NULL,
    severidade ENUM('info','aviso','erro') NOT NULL DEFAULT 'aviso',
    mensagem VARCHAR(500) NOT NULL,
    status ENUM('aberta','resolvida','ignorada') NOT NULL DEFAULT 'aberta',
    resolvido_por INT NULL,
    resolvido_em DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_cnab_inconsistencia_status (status),
    CONSTRAINT fk_cnab_inconsistencias_item FOREIGN KEY (retorno_item_id) REFERENCES cnab_retorno_itens (id),
    CONSTRAINT fk_cnab_inconsistencias_titulo FOREIGN KEY (titulo_id) REFERENCES cnab_titulos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_homologacao_itens (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    carteira_id INT NOT NULL,
    chave VARCHAR(60) NOT NULL,
    label VARCHAR(200) NOT NULL,
    obrigatorio TINYINT(1) NOT NULL DEFAULT 1,
    concluido TINYINT(1) NOT NULL DEFAULT 0,
    concluido_por INT NULL,
    concluido_em DATETIME NULL,
    observacao VARCHAR(500) NULL,
    UNIQUE KEY uk_cnab_homolog_chave (carteira_id, chave),
    CONSTRAINT fk_cnab_homolog_carteira FOREIGN KEY (carteira_id) REFERENCES cnab_carteiras (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_homologacao_evidencias (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    carteira_id INT NOT NULL,
    item_chave VARCHAR(60) NOT NULL,
    nome_arquivo VARCHAR(180) NOT NULL,
    hash_sha256 CHAR(64) NOT NULL,
    caminho_relativo VARCHAR(255) NOT NULL,
    enviado_por INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_cnab_evidencia_carteira (carteira_id, item_chave),
    CONSTRAINT fk_cnab_evidencias_carteira FOREIGN KEY (carteira_id) REFERENCES cnab_carteiras (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
