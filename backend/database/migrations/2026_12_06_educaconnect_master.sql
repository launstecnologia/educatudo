-- EducaConnect no banco master: números vinculados, fila de webhooks e cota de números.
CREATE TABLE IF NOT EXISTS ec_ativos (
    tipo VARCHAR(32) NOT NULL,
    identificador VARCHAR(64) NOT NULL,
    escola_id INT UNSIGNED NOT NULL,
    conta_mensagens VARCHAR(64) NOT NULL,
    credencial_cifrada TEXT NULL,
    ativo TINYINT NOT NULL DEFAULT 0,
    PRIMARY KEY (tipo, identificador),
    KEY escola_ativos (escola_id, ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_eventos_recebidos (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    chave CHAR(64) NOT NULL UNIQUE,
    conteudo_cifrado MEDIUMTEXT NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendente',
    tentativas INT UNSIGNED NOT NULL DEFAULT 0,
    disponivel_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY fila (estado, disponivel_em, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ec_quotas (
    escola_id INT UNSIGNED PRIMARY KEY,
    max_numeros INT UNSIGNED NOT NULL DEFAULT 10
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
