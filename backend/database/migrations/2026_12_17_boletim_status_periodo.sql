-- Decisão 26 do Item 2 (11/12/2026): o boletim do período deixa de mostrar status por padrão a
-- partir do ano letivo 2027. Boletins de 2026 ou antes ficam como hoje. Layout personalizado não muda.
-- A escola escolhe por ano em Configuração do boletim (config_layout boletim_status_periodo_<ano>).
-- Volta: DELETE FROM config_layout WHERE config_key = 'boletim_status_periodo_sem_desde';
INSERT INTO config_layout (config_key, config_value)
VALUES ('boletim_status_periodo_sem_desde', '2027')
ON DUPLICATE KEY UPDATE config_value = config_value;
