-- Rollback: remove o índice idx_cron_exec_iniciado (MASTER).

SET @sql := (
    SELECT IF(
        EXISTS(
            SELECT 1
            FROM INFORMATION_SCHEMA.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'cron_execucoes'
              AND INDEX_NAME = 'idx_cron_exec_iniciado'
        ),
        'ALTER TABLE cron_execucoes DROP INDEX idx_cron_exec_iniciado',
        'SELECT 1'
    )
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
