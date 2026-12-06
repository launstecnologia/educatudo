-- Foto/nome de contato WhatsApp (cache da uazapi) em ec_contatos.
SET @db := DATABASE();

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_contatos');

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_contatos' AND COLUMN_NAME='foto_url');
SET @sql := IF(@has>0 AND @col=0,
  "ALTER TABLE ec_contatos ADD COLUMN `foto_url` VARCHAR(1024) NULL AFTER `usuario_vinculado`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @col := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='ec_contatos' AND COLUMN_NAME='foto_em');
SET @sql := IF(@has>0 AND @col=0,
  "ALTER TABLE ec_contatos ADD COLUMN `foto_em` DATETIME NULL AFTER `foto_url`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
