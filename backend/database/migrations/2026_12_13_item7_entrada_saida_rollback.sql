-- Rollback de 2026_12_13_item7_entrada_saida.sql.
-- Antes de voltar numero_chamada para NOT NULL, as linhas sem número saem (são as que o Item 7
-- devolveu à lista: quem saiu antes do Item 7).
DROP TABLE IF EXISTS frequencia_origem_resolucao;
DROP TABLE IF EXISTS escola_config_academica;
DROP TABLE IF EXISTS escola_motivos_saida;
DELETE FROM alunos_turma_chamada WHERE numero_chamada IS NULL;
ALTER TABLE alunos_turma_chamada DROP COLUMN restaurado_em;
ALTER TABLE alunos_turma_chamada MODIFY COLUMN numero_chamada SMALLINT UNSIGNED NOT NULL;
ALTER TABLE matricula DROP COLUMN motivo_saida;
