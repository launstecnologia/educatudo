-- Volta da 2026_12_15_item2_volta.sql. Apaga a liberação e a marca; as deliberações ficam.

ALTER TABLE conselho_deliberacoes DROP COLUMN contraria_lei;

ALTER TABLE regras_academicas
    DROP COLUMN conselho_abaixo_ldb_motivo,
    DROP COLUMN conselho_abaixo_ldb;
