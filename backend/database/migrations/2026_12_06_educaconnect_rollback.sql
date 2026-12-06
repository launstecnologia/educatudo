-- Remove o EducaConnect inteiro desta escola, inclusive conversas e mensagens.
-- Exportar os dados antes de reverter.
DROP TABLE IF EXISTS ec_agendamentos;
DROP TABLE IF EXISTS ec_auditoria;
DROP TABLE IF EXISTS ec_conversa_etiquetas;
DROP TABLE IF EXISTS ec_etiquetas;
DROP TABLE IF EXISTS ec_respostas_rapidas;
DROP TABLE IF EXISTS ec_horarios;
DROP TABLE IF EXISTS ec_motivos_encerramento;
DROP TABLE IF EXISTS ec_reservas;
DROP TABLE IF EXISTS ec_tarifas;
DROP TABLE IF EXISTS ec_orcamento;
DROP TABLE IF EXISTS ec_transferencias;
DROP TABLE IF EXISTS ec_mensagens;
DROP TABLE IF EXISTS ec_contatos;
DROP TABLE IF EXISTS ec_equipe;
DROP TABLE IF EXISTS ec_conversas;
DROP TABLE IF EXISTS ec_departamentos;
