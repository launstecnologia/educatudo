-- Tenant: modelos de mensagem (WhatsApp, SMS, e-mail) e etapas da régua de cobrança do Financeiro.
-- Isolamento pelo banco da escola. Sem coluna escola_id.
-- Não altera parcelas, contratos nem mensagens já enviadas. A régua antiga (billing_rule_config)
-- continua na base, sem uso. A régua nova nasce desligada (regua_ativa = 0): nada é enviado
-- até a escola ligar em Financeiro > Configurações > Régua de cobrança.

SET @db := DATABASE();

-- Modelos de mensagem: um por tipo (lembrete, boleto, cobrança) e canal.
CREATE TABLE IF NOT EXISTS financeiro_modelos_mensagem (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('lembrete','boleto','cobranca') NOT NULL,
    canal ENUM('whatsapp','sms','email') NOT NULL,
    assunto VARCHAR(200) NULL,
    corpo MEDIUMTEXT NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_financeiro_modelo_tipo_canal (tipo, canal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Etapas da régua. Lembrete e boleto disparam "dias" antes do vencimento (0 = no dia).
-- Cobrança dispara "dias" depois do vencimento (mínimo 1).
CREATE TABLE IF NOT EXISTS financeiro_regua_etapas (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('lembrete','boleto','cobranca') NOT NULL,
    dias SMALLINT UNSIGNED NOT NULL,
    usa_whatsapp TINYINT(1) NOT NULL DEFAULT 0,
    usa_sms TINYINT(1) NOT NULL DEFAULT 0,
    usa_email TINYINT(1) NOT NULL DEFAULT 1,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_financeiro_regua_tipo_dias (tipo, dias)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Os textos padrão dos modelos ficam no código (MensagemCobrancaService::padrao). Sem linha na tabela,
-- a tela e a régua usam o padrão; a linha nasce quando a escola salva o modelo.

-- Etapas iniciais: lembrete 3 dias antes, boleto 5 dias antes, cobrança 3 e 10 dias depois.
INSERT IGNORE INTO financeiro_regua_etapas (tipo, dias, usa_whatsapp, usa_sms, usa_email) VALUES
('lembrete', 3, 1, 0, 1),
('boleto', 5, 0, 0, 1),
('cobranca', 3, 1, 0, 1),
('cobranca', 10, 1, 0, 1);

-- finance_config.regua_ativa: chave geral da régua. Nasce desligada.
SET @tem_cfg := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_config');
SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'finance_config' AND COLUMN_NAME = 'regua_ativa');
SET @sql := IF(@tem_cfg = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE finance_config ADD COLUMN regua_ativa TINYINT(1) NOT NULL DEFAULT 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- billing_message_log: aceita o canal SMS e guarda a etapa que gerou a mensagem.
SET @tem_log := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'billing_message_log');

SET @sem_sms := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'billing_message_log' AND COLUMN_NAME = 'canal'
                   AND COLUMN_TYPE NOT LIKE '%''sms''%');
SET @sql := IF(@tem_log = 0 OR @sem_sms = 0, 'SELECT 1',
  "ALTER TABLE billing_message_log MODIFY canal ENUM('app','email','whatsapp','sms') NOT NULL");
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'billing_message_log' AND COLUMN_NAME = 'etapa_id');
SET @sql := IF(@tem_log = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE billing_message_log ADD COLUMN etapa_id INT NULL AFTER template_usado');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'billing_message_log' AND INDEX_NAME = 'idx_billing_log_etapa');
SET @sql := IF(@tem_log = 0 OR @has > 0, 'SELECT 1',
  'ALTER TABLE billing_message_log ADD KEY idx_billing_log_etapa (installment_id, canal, etapa_id)');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
