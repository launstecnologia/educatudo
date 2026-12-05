-- Rollback do App Educa — vínculos e convites.
-- DROP justificado: tabelas criadas por 2026_12_05_app_educa_vinculos_master.sql.
-- Perde vínculos e convites. Dados acadêmicos permanecem nos bancos das escolas.
DROP TABLE IF EXISTS app_educa_vinculos;
DROP TABLE IF EXISTS app_educa_convites;
