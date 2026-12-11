-- MASTER apenas. Agenda o cron da data de corte (decisões 24 e 28 do Item 2): lembrete 2 dias antes
-- do corte e aviso do deploy. Volta: DELETE FROM cron_jobs WHERE script = 'prazo_lancamento.php';
INSERT IGNORE INTO `cron_jobs` (`script`, `nome`, `descricao`, `expressao`, `ativo`, `timeout_min`) VALUES
('prazo_lancamento.php', 'Prazo de lançamento', 'Lembrete 2 dias antes do corte e aviso do deploy da data de corte', '0 7 * * *', 1, 15);
