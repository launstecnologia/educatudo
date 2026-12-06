-- Rollback de 2026_12_06_educamail.sql (banco da escola).
-- Apaga o histórico do EducaMail desta escola; o legado (config_layout email_*) não é tocado.
DROP TABLE IF EXISTS educamail_auditoria;
DROP TABLE IF EXISTS educamail_campanha_destinatarios;
DROP TABLE IF EXISTS educamail_consentimentos;
DROP TABLE IF EXISTS educamail_descadastros;
DROP TABLE IF EXISTS educamail_supressoes;
DROP TABLE IF EXISTS educamail_eventos;
DROP TABLE IF EXISTS educamail_anexos;
DROP TABLE IF EXISTS educamail_destinatarios;
DROP TABLE IF EXISTS educamail_mensagens;
DROP TABLE IF EXISTS educamail_campanhas;
DROP TABLE IF EXISTS educamail_modelos;
DROP TABLE IF EXISTS educamail_remetentes;
DROP TABLE IF EXISTS educamail_config;
