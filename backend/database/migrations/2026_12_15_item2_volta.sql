-- Volta do Item 2 (parecer e OK do plano de 11/12/2026), escolha A1 do Matheus.
-- Aplicar depois de 2026_12_14_item2_conselho_anual.sql. Volta: 2026_12_15_item2_volta_rollback.sql.
--
-- 1. Regra de Aprovação: liberação da aprovação pelo conselho abaixo dos 75% da LDB (art. 24, VI).
--    Desligada por padrão (a lei). Ligar exige o motivo, que fica também na versão da regra
--    (regras_academicas_historico, com quem e quando).
-- 2. Deliberação do conselho: a marca contraria_lei, gravada em cada aprovação liberada.
-- Nenhum dado existente muda: as colunas novas nascem desligadas (0) e sem motivo.

ALTER TABLE regras_academicas
    ADD COLUMN conselho_abaixo_ldb TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN conselho_abaixo_ldb_motivo TEXT NULL;

ALTER TABLE conselho_deliberacoes
    ADD COLUMN contraria_lei TINYINT(1) NOT NULL DEFAULT 0;
