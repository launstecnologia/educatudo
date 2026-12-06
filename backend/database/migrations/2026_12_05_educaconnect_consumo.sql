CREATE TABLE IF NOT EXISTS ec_orcamento (
    id TINYINT UNSIGNED PRIMARY KEY,
    teto DECIMAL(16,6) NOT NULL DEFAULT 0,
    moeda CHAR(3) NOT NULL DEFAULT 'BRL'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO ec_orcamento (id) VALUES (1) ON DUPLICATE KEY UPDATE id=id;

CREATE TABLE IF NOT EXISTS ec_tarifas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mercado CHAR(2) NOT NULL,
    categoria VARCHAR(25) NOT NULL,
    moeda CHAR(3) NOT NULL,
    preco DECIMAL(16,6) NOT NULL,
    vigencia DATE NOT NULL,
    fonte VARCHAR(500) NOT NULL,
    UNIQUE (mercado,categoria,moeda,vigencia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_reservas (
    mensagem_id BIGINT UNSIGNED PRIMARY KEY,
    tarifa_id BIGINT UNSIGNED NOT NULL,
    competencia DATE NOT NULL,
    estimado DECIMAL(16,6) NOT NULL,
    conciliado DECIMAL(16,6) NULL,
    estado VARCHAR(16) NOT NULL DEFAULT 'reservado',
    referencia_fatura VARCHAR(120) NULL,
    KEY periodo (competencia,estado),
    FOREIGN KEY (mensagem_id) REFERENCES ec_mensagens(id),
    FOREIGN KEY (tarifa_id) REFERENCES ec_tarifas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_contatos (
    telefone VARCHAR(64) PRIMARY KEY,
    nome VARCHAR(160) NOT NULL,
    mercado CHAR(2) NOT NULL,
    usuario_vinculado BIGINT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
