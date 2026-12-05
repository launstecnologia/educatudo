-- Rollback tenant: operação CNAB 240 BB (F2–F8).

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS cnab_homologacao_evidencias;
DROP TABLE IF EXISTS cnab_homologacao_itens;
DROP TABLE IF EXISTS cnab_inconsistencias;
DROP TABLE IF EXISTS cnab_eventos;
DROP TABLE IF EXISTS cnab_retorno_itens;
DROP TABLE IF EXISTS cnab_retornos;
DROP TABLE IF EXISTS cnab_remessa_itens;
DROP TABLE IF EXISTS cnab_remessas;
DROP TABLE IF EXISTS cnab_titulos;
SET FOREIGN_KEY_CHECKS = 1;
