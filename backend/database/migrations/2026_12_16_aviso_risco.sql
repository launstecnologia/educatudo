-- Aviso de risco durante o ano (decisão 21 do Item 2), plano aprovado em 11/12/2026.
-- Aplicar depois de 2026_12_15_item2_volta.sql. Volta: 2026_12_16_aviso_risco_rollback.sql.
--
-- Limites do aviso na Regra de Aprovação. Vazio = padrão (atenção abaixo de 80% de frequência,
-- perigo abaixo dos 75% da lei, perigo a partir de 3 matérias abaixo da média parcial).
-- Mudar os limites exige o motivo, que fica também na versão da regra (regras_academicas_historico).
-- Nenhum dado existente muda: as colunas nascem vazias.

ALTER TABLE regras_academicas
    ADD COLUMN risco_freq_atencao DECIMAL(5,2) NULL,
    ADD COLUMN risco_freq_perigo DECIMAL(5,2) NULL,
    ADD COLUMN risco_materias_perigo INT NULL,
    ADD COLUMN risco_motivo TEXT NULL;
