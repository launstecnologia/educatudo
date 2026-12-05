-- Rollback do App Educa — contas globais.
-- DROP justificado: tabelas criadas por 2026_12_05_app_educa_contas_master.sql.
-- Rodar antes os rollbacks de vinculos, push e lgpd (FK/dependências para app_educa_contas).
DROP TABLE IF EXISTS app_educa_codigos_verificacao;
DROP TABLE IF EXISTS app_educa_sessoes;
DROP TABLE IF EXISTS app_educa_dispositivos;
DROP TABLE IF EXISTS app_educa_contas;
