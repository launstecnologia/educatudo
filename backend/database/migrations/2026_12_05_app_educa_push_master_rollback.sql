-- Rollback do App Educa — push.
-- DROP justificado: tabelas criadas por 2026_12_05_app_educa_push_master.sql (apenas filas/tokens, sem dado acadêmico).
DROP TABLE IF EXISTS app_educa_push_marcadores;
DROP TABLE IF EXISTS app_educa_eventos_notificacao;
DROP TABLE IF EXISTS app_educa_tokens_push;
