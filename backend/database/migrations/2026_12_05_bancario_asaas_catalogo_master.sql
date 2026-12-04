-- Master: Asaas entra no catálogo de instituições que a escola pode escolher.
-- Sem chave e sem material cifrado. Não altera o faturamento da plataforma.

INSERT IGNORE INTO bancario_provedores (codigo, nome, adaptador, versao_contrato, habilitado) VALUES
('asaas', 'Asaas', 'DescritorAsaas', 'escola', 1);
