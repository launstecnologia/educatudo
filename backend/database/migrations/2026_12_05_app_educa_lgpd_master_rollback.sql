-- Rollback do App Educa — LGPD.
-- DROP justificado: tabelas criadas por 2026_12_05_app_educa_lgpd_master.sql.
-- Atenção: remove a trilha de auditoria e os registros de consentimento.
DROP TABLE IF EXISTS app_educa_solicitacoes_exclusao;
DROP TABLE IF EXISTS app_educa_consentimentos;
DROP TABLE IF EXISTS app_educa_auditoria;
