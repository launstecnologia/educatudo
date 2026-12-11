-- Volta da 2026_12_16_aviso_risco.sql. Os limites voltam ao padrão.

ALTER TABLE regras_academicas
    DROP COLUMN risco_motivo,
    DROP COLUMN risco_materias_perigo,
    DROP COLUMN risco_freq_perigo,
    DROP COLUMN risco_freq_atencao;
