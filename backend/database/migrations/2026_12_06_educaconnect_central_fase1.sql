-- EducaConnect Fase 1: protocolo, preview da última mensagem e contador de não lidas.
SET @db := DATABASE();

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas');

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='protocolo');
SET @sql := IF(@has>0 AND @col=0,
  "ALTER TABLE ec_conversas ADD COLUMN `protocolo` VARCHAR(32) NULL AFTER `id`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND INDEX_NAME='uq_ec_conversas_protocolo');
SET @sql := IF(@has>0 AND @idx=0,
  "ALTER TABLE ec_conversas ADD UNIQUE KEY `uq_ec_conversas_protocolo` (`protocolo`)",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='ultima_mensagem_em');
SET @sql := IF(@has>0 AND @col=0,
  "ALTER TABLE ec_conversas ADD COLUMN `ultima_mensagem_em` DATETIME NULL AFTER `ultima_entrada`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='ultima_mensagem_resumo');
SET @sql := IF(@has>0 AND @col=0,
  "ALTER TABLE ec_conversas ADD COLUMN `ultima_mensagem_resumo` VARCHAR(160) NULL AFTER `ultima_mensagem_em`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='nao_lidas');
SET @sql := IF(@has>0 AND @col=0,
  "ALTER TABLE ec_conversas ADD COLUMN `nao_lidas` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `ultima_mensagem_resumo`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND COLUMN_NAME='prioridade');
SET @sql := IF(@has>0 AND @col=0,
  "ALTER TABLE ec_conversas ADD COLUMN `prioridade` VARCHAR(16) NOT NULL DEFAULT 'normal' AFTER `nao_lidas`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @idx := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_conversas' AND INDEX_NAME='idx_ec_conversas_lista');
SET @sql := IF(@has>0 AND @idx=0,
  "ALTER TABLE ec_conversas ADD KEY `idx_ec_conversas_lista` (`estado`, `ultima_mensagem_em`, `id`)",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Backfill leve: protocolo a partir do id e preview da última mensagem.
UPDATE ec_conversas
SET protocolo = CONCAT('EC', LPAD(id, 10, '0'))
WHERE protocolo IS NULL OR protocolo = '';

UPDATE ec_conversas c
LEFT JOIN (
    SELECT m1.conversa_id, m1.criada_em, m1.tipo, m1.direcao, m1.conteudo
    FROM ec_mensagens m1
    INNER JOIN (
        SELECT conversa_id, MAX(id) AS max_id
        FROM ec_mensagens
        GROUP BY conversa_id
    ) u ON u.conversa_id = m1.conversa_id AND u.max_id = m1.id
) ult ON ult.conversa_id = c.id
SET
    c.ultima_mensagem_em = COALESCE(ult.criada_em, c.ultima_entrada),
    c.ultima_mensagem_resumo = CASE
        WHEN ult.tipo IN ('nota_interna', 'sistema') THEN LEFT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ult.conteudo, '$.body')), ult.tipo), 160)
        WHEN ult.tipo = 'text' THEN LEFT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(ult.conteudo, '$.body')), 'Mensagem'), 160)
        WHEN ult.tipo = 'image' THEN 'Imagem'
        WHEN ult.tipo = 'audio' THEN 'Áudio'
        WHEN ult.tipo = 'video' THEN 'Vídeo'
        WHEN ult.tipo = 'document' THEN 'Documento'
        WHEN ult.direcao IS NULL THEN c.ultima_mensagem_resumo
        ELSE LEFT(COALESCE(ult.tipo, 'Mensagem'), 160)
    END
WHERE c.ultima_mensagem_em IS NULL;
