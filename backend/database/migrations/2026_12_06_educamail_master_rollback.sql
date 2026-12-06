-- Rollback de 2026_12_06_educamail_master.sql.
-- Remove só as tabelas criadas pelo EducaMail; recursos já criados na OCI permanecem lá.
DROP TABLE IF EXISTS educamail_auditoria_master;
DROP TABLE IF EXISTS educamail_envios_institucionais;
DROP TABLE IF EXISTS educamail_checkpoints;
DROP TABLE IF EXISTS educamail_eventos_oci;
DROP TABLE IF EXISTS educamail_supressoes_globais;
DROP TABLE IF EXISTS educamail_uso_minuto;
DROP TABLE IF EXISTS educamail_uso_diario;
DROP TABLE IF EXISTS educamail_escolas;
DROP TABLE IF EXISTS educamail_enderecos_reservados;
DROP TABLE IF EXISTS educamail_remetentes_aprovados;
DROP TABLE IF EXISTS educamail_dns_registros;
DROP TABLE IF EXISTS educamail_dominios;
DROP TABLE IF EXISTS educamail_credenciais;
DROP TABLE IF EXISTS educamail_provedor;
