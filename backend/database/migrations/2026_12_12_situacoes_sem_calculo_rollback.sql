-- Rollback de 2026_12_12_situacoes_sem_calculo.sql. Só rode se nenhum registro usa os tipos novos.
DELETE FROM resultado_situacoes_especiais WHERE tipo IN ('nao_compareceu', 'deixou_de_frequentar');
ALTER TABLE resultado_situacoes_especiais MODIFY COLUMN tipo ENUM('dispensado','aproveitamento','progressao_parcial','dependencia','transferencia','classificacao') NOT NULL;
