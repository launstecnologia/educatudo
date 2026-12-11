-- Escopo do Item 2 (Matheus, 11/12/2026): liga o padrão Educa (decisões 23 a 29).
-- Rodar SÓ na Escola Educa (educa_007_escolaeduca). Escola criada do zero recebe a chave sozinha
-- (MysqlProvisioningService::ligarPadraoEduca). NÃO rodar nas escolas que já usavam a Educa.
-- Este arquivo fica fora de database/migrations de propósito: "Executar todas" do Master não o vê.
INSERT INTO config_layout (config_key, config_value) VALUES ('padrao_educa', '1')
ON DUPLICATE KEY UPDATE config_value = '1';
