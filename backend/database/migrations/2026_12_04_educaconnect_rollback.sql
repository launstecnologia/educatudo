-- Reverte apenas as tabelas EducaConnect. Exportar os dados antes de reverter.
DROP TABLE IF EXISTS ec_mensagens;
DROP TABLE IF EXISTS ec_conversas;
DROP TABLE IF EXISTS ec_equipe;
DROP TABLE IF EXISTS ec_departamentos;
