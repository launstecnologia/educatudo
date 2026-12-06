-- MASTER apenas. Agendamento e último status dos crons, editados em Master > Crons.
-- Quem dispara é o cron/executar_agendados.php (um único crontab por minuto no servidor).
-- expressao NULL = sem agendamento automático (só roda por "Executar agora").

CREATE TABLE IF NOT EXISTS `cron_jobs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `script` VARCHAR(64) NOT NULL COMMENT 'Arquivo em backend/cron, ex.: finance_regua.php',
  `nome` VARCHAR(120) NOT NULL,
  `descricao` VARCHAR(255) NULL,
  `expressao` VARCHAR(60) NULL COMMENT 'Crontab de 5 campos, fuso America/Sao_Paulo',
  `ativo` TINYINT(1) NOT NULL DEFAULT 1,
  `timeout_min` SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `solicitado_em` DATETIME NULL COMMENT 'Pedido de execução manual, consumido pelo dispatcher',
  `ultimo_inicio` DATETIME NULL,
  `ultimo_fim` DATETIME NULL,
  `ultimo_status` ENUM('rodando','ok','erro','timeout') NULL,
  `ultimo_codigo_saida` INT NULL,
  `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cron_jobs_script` (`script`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Crons gerenciados pelo dispatcher (cron/executar_agendados.php)';

INSERT IGNORE INTO `cron_jobs` (`script`, `nome`, `descricao`, `expressao`, `ativo`, `timeout_min`) VALUES
('process_ai_jobs.php', 'Fila de IA', 'Processa os jobs de IA de todas as escolas', '* * * * *', 1, 10),
('process_master_jobs.php', 'Jobs do Master', 'Clonar escola e dump/restore de banco', '* * * * *', 1, 60),
('app_educa_push_sincronizar.php', 'App Educa: push', 'Copia a fila de push dos responsáveis e envia FCM', '* * * * *', 1, 10),
('app_educa_lgpd_expurgo.php', 'App Educa: LGPD', 'Exclui contas vencidas após a carência', '30 3 * * *', 1, 30),
('asaas_cancelar_pendentes.php', 'Asaas: cobranças pendentes', 'Cancela cobranças de TudiCoins pendentes há mais de 1 hora', '*/15 * * * *', 1, 10),
('atualizar_status_jornadas.php', 'Status das jornadas', 'Atualiza o status das jornadas pelas datas', '0 * * * *', 1, 15),
('dashboard_jornadas_resumo.php', 'Resumo de jornadas', 'Pré-cálculo do resumo de jornadas do dashboard', '0 0,12 * * *', 1, 30),
('educaclub_fila.php', 'EducaClub: fila', 'Publica agendamentos e envia avisos do EducaClub', '*/5 * * * *', 1, 10),
('finance_daily.php', 'Financeiro: diário', 'Parcelas vencidas e débito automático', '5 0 * * *', 1, 60),
('finance_regua.php', 'Financeiro: régua de cobrança', 'Lembrete, boleto e cobrança (WhatsApp, SMS e e-mail)', '0 9 * * *', 1, 120),
('llm_usage_daily.php', 'Custos de IA: diário', 'Registro diário de custos de IA', '0 0 * * *', 1, 30),
('master_dashboard_kpis.php', 'KPIs do Master', 'Agrega os KPIs do dashboard Master', '0 0 * * *', 1, 60),
('matricula_reservas_expirar.php', 'Matrícula: reservas', 'Expira reservas de matrícula vencidas', '0 * * * *', 1, 10),
('presenca_corte.php', 'Presença: corte', 'Corte de presença no horário escolar', '*/15 6-20 * * 1-6', 1, 10),
('processar_leitor_gabarito.php', 'Leitor de gabarito', 'Processa o que sobrou do leitor de gabarito', '* * * * *', 1, 10),
('rss_update.php', 'Notícias RSS', 'Atualiza as notícias RSS', '0,15,30,45 * * * *', 1, 10),
('tudicoins_recarga_mensal.php', 'TudiCoins: recarga mensal', 'Recarga mensal de TudiCoins em cada escola', '0 1 1 * *', 1, 120),
('verificar_dominios_escolas.php', 'Domínios das escolas', 'Verifica HTTPS dos domínios das escolas', '0 0,6,12,18 * * *', 1, 15),
('bancario_fila.php', 'Núcleo bancário: fila', 'Fila do núcleo bancário (lease e sinais de webhook)', NULL, 1, 15),
('educaconnect_enviar.php', 'EducaConnect: envio', 'Envia as mensagens pendentes do EducaConnect', NULL, 1, 10),
('educaconnect_receber.php', 'EducaConnect: recebimento', 'Recebe as mensagens do EducaConnect', NULL, 1, 10),
('backup.php', 'Backup', 'Backup do banco e dos arquivos', NULL, 1, 120),
('send_metrics.php', 'Métricas', 'Envia métricas agregadas para a API central', NULL, 1, 10);
