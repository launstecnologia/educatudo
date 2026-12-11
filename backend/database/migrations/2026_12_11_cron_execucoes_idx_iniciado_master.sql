-- MASTER apenas. Índice para a limpeza de histórico do cron
-- (CronExecucaoService::limparAntigas: DELETE ... WHERE iniciado_em < NOW() - INTERVAL 30 DAY).
-- Sem ele o DELETE lia a tabela inteira (~43 mil linhas, 51 ms) a cada minuto.
-- Idempotente: só cria se ainda não existir. Online no InnoDB (sem travar a tabela).

SET @sql := (
    SELECT IF(
        EXISTS(
            SELECT 1
            FROM INFORMATION_SCHEMA.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'cron_execucoes'
              AND INDEX_NAME = 'idx_cron_exec_iniciado'
        ),
        'SELECT 1',
        'ALTER TABLE cron_execucoes ADD INDEX idx_cron_exec_iniciado (iniciado_em), ALGORITHM=INPLACE, LOCK=NONE'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
