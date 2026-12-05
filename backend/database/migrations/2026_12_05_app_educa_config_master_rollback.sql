-- Rollback do App Educa — configuração master.
-- DROP justificado: tabelas criadas por 2026_12_05_app_educa_config_master.sql.
-- Rodar antes os rollbacks de vinculos/push/lgpd/contas (dependências lógicas).
DROP TABLE IF EXISTS app_educa_escolas_config;
DROP TABLE IF EXISTS app_educa_config_global;
