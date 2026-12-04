-- Master: catálogo de provedores e mapa uuid -> escola.
-- Sem segredo, certificado ou ciphertext. O PDO da escola continua em MasterTenantConnection.

CREATE TABLE IF NOT EXISTS bancario_provedores (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL,
    nome VARCHAR(120) NOT NULL,
    adaptador VARCHAR(120) NOT NULL,
    versao_contrato VARCHAR(40) NOT NULL,
    habilitado TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_bancario_provedores_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO bancario_provedores (codigo, nome, adaptador, versao_contrato, habilitado) VALUES
('banco_do_brasil', 'Banco do Brasil', 'DescritorBancoDoBrasil', 'cobrancas-3.2.2', 1),
('simulado', 'Provedor simulado', 'ProvedorSimulado', 'fase-02', 0);

CREATE TABLE IF NOT EXISTS bancario_mapa_integracoes (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL,
    escola_id INT UNSIGNED NOT NULL,
    ambiente ENUM('sandbox','homologacao','producao') NOT NULL,
    provedor_codigo VARCHAR(40) NOT NULL,
    status_saude VARCHAR(40) NULL,
    certificado_expira_em DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_bancario_mapa_uuid (uuid),
    KEY idx_bancario_mapa_escola (escola_id, ambiente)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
