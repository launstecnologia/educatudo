-- Remove números, fila de webhooks e cotas do EducaConnect no master.
-- Exportar os dados antes de reverter.
DROP TABLE IF EXISTS ec_quotas;
DROP TABLE IF EXISTS ec_eventos_recebidos;
DROP TABLE IF EXISTS ec_ativos;
