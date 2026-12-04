-- Rollback do núcleo bancário no tenant. Apaga só tabelas bancario_* criadas na migration correspondente.

DROP TABLE IF EXISTS bancario_outbox;
DROP TABLE IF EXISTS bancario_fila;
DROP TABLE IF EXISTS bancario_auditoria;
DROP TABLE IF EXISTS bancario_logs;
DROP TABLE IF EXISTS bancario_devolucoes;
DROP TABLE IF EXISTS bancario_conciliacoes;
DROP TABLE IF EXISTS bancario_webhook_eventos;
DROP TABLE IF EXISTS bancario_transacoes;
DROP TABLE IF EXISTS bancario_titulo_eventos;
DROP TABLE IF EXISTS bancario_titulos;
DROP TABLE IF EXISTS bancario_operacoes;
DROP TABLE IF EXISTS bancario_rotas;
DROP TABLE IF EXISTS bancario_perfis_cobranca;
DROP TABLE IF EXISTS bancario_certificados;
DROP TABLE IF EXISTS bancario_credenciais;
DROP TABLE IF EXISTS bancario_integracoes;
DROP TABLE IF EXISTS bancario_contas;
