CREATE TABLE IF NOT EXISTS ec_transferencias (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    conversa_id BIGINT UNSIGNED NOT NULL,
    origem_id BIGINT UNSIGNED NOT NULL,
    destino_id BIGINT UNSIGNED NOT NULL,
    usuario_id BIGINT UNSIGNED NOT NULL,
    motivo VARCHAR(255) NOT NULL,
    versao INT UNSIGNED NOT NULL,
    criada_em DATETIME NOT NULL,
    UNIQUE (conversa_id, versao),
    FOREIGN KEY (conversa_id) REFERENCES ec_conversas(id),
    FOREIGN KEY (origem_id) REFERENCES ec_departamentos(id),
    FOREIGN KEY (destino_id) REFERENCES ec_departamentos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
