-- Rollback da fundação do Educa Fiscal no tenant. Apaga só tabelas fiscal_* desta migration.

DROP TABLE IF EXISTS fiscal_auditoria;
DROP TABLE IF EXISTS fiscal_webhook_eventos;
DROP TABLE IF EXISTS fiscal_outbox;
DROP TABLE IF EXISTS fiscal_documento_eventos;
DROP TABLE IF EXISTS fiscal_documentos;
DROP TABLE IF EXISTS fiscal_configuracoes;
DROP TABLE IF EXISTS fiscal_certificados;
DROP TABLE IF EXISTS fiscal_credenciais;
DROP TABLE IF EXISTS fiscal_integracoes;
DROP TABLE IF EXISTS fiscal_empresas;
