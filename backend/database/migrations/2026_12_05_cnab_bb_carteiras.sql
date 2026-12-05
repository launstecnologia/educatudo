-- Tenant: carteiras e sequências CNAB 240 BB (F1).
-- Isolamento pelo banco da escola. Sem coluna escola_id.
-- Não altera financeiro escolar nem bancario_*.

CREATE TABLE IF NOT EXISTS cnab_carteiras (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    codigo_banco CHAR(3) NOT NULL DEFAULT '001',
    documento_beneficiario VARCHAR(20) NOT NULL,
    nome_beneficiario VARCHAR(200) NOT NULL,
    agencia VARCHAR(10) NOT NULL,
    digito_agencia VARCHAR(2) NULL,
    numero_conta VARCHAR(20) NOT NULL,
    digito_conta VARCHAR(2) NULL,
    convenio VARCHAR(20) NOT NULL,
    carteira_cobranca VARCHAR(10) NOT NULL,
    variacao VARCHAR(10) NULL,
    modalidade VARCHAR(10) NULL,
    versao_layout VARCHAR(40) NOT NULL DEFAULT 'cnab240',
    codigo_emissao VARCHAR(5) NULL,
    codigo_distribuicao VARCHAR(5) NULL,
    ambiente_operacional ENUM('homologacao','producao') NOT NULL DEFAULT 'homologacao',
    status ENUM('rascunho','em_homologacao','homologada','suspensa') NOT NULL DEFAULT 'rascunho',
    padrao TINYINT(1) NOT NULL DEFAULT 0,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    bancario_conta_id INT NULL,
    snapshot_config JSON NULL,
    criado_por INT NULL,
    atualizado_por INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_cnab_carteiras_status (status, ativo),
    KEY idx_cnab_carteiras_convenio (convenio),
    KEY idx_cnab_carteiras_bancario_conta (bancario_conta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_sequencias (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    carteira_id INT NOT NULL,
    proxima_remessa INT NOT NULL DEFAULT 1,
    proximo_nosso_numero BIGINT NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_cnab_sequencias_carteira (carteira_id),
    CONSTRAINT fk_cnab_sequencias_carteira FOREIGN KEY (carteira_id) REFERENCES cnab_carteiras (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
