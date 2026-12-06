CREATE TABLE IF NOT EXISTS ec_departamentos (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    nome VARCHAR(120) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_equipe (
    departamento_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (departamento_id, usuario_id),
    FOREIGN KEY (departamento_id) REFERENCES ec_departamentos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_conversas (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    numero_meta VARCHAR(64) NOT NULL,
    contato VARCHAR(64) NOT NULL,
    departamento_id BIGINT UNSIGNED NULL,
    atendente_id BIGINT UNSIGNED NULL,
    ultima_entrada DATETIME NULL,
    versao INT UNSIGNED NOT NULL DEFAULT 0,
    estado VARCHAR(20) NOT NULL DEFAULT 'aguardando',
    UNIQUE (numero_meta, contato),
    FOREIGN KEY (departamento_id) REFERENCES ec_departamentos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_mensagens (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    conversa_id BIGINT UNSIGNED NOT NULL,
    numero_meta VARCHAR(64) NOT NULL,
    id_meta VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
    chave_cliente VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    direcao VARCHAR(12) NOT NULL,
    tipo VARCHAR(32) NOT NULL,
    conteudo JSON NOT NULL,
    estado VARCHAR(20) NOT NULL,
    criada_em DATETIME NOT NULL,
    tentativa_em DATETIME NULL,
    UNIQUE (numero_meta, id_meta),
    UNIQUE (conversa_id, chave_cliente),
    KEY historico (conversa_id, id),
    FOREIGN KEY (conversa_id) REFERENCES ec_conversas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
