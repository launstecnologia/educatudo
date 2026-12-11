-- Item 7: entrada e saída de aluno no meio do ano (decisões 11 a 17).
-- Tenant. Idempotente. Campo novo nasce com o padrão de hoje: matrícula antiga sem motivo
-- continua aparecendo como "TR" (transferência).
-- Rollback: 2026_12_13_item7_entrada_saida_rollback.sql

-- Motivo da saída na matrícula (TR, RM, AB, DS, CA, FA, NC). A data real vai em data_saida.
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'matricula' AND COLUMN_NAME = 'motivo_saida');
SET @sql := IF(@col = 0, 'ALTER TABLE matricula ADD COLUMN motivo_saida VARCHAR(30) NULL DEFAULT NULL AFTER data_saida', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Lista de chamada: quem saiu antes do Item 7 volta sem número (decisão 17).
SET @tab := (SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alunos_turma_chamada');
SET @sql := IF(@tab = 1, 'ALTER TABLE alunos_turma_chamada MODIFY COLUMN numero_chamada SMALLINT UNSIGNED NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alunos_turma_chamada' AND COLUMN_NAME = 'restaurado_em');
SET @sql := IF(@tab = 1 AND @col = 0, 'ALTER TABLE alunos_turma_chamada ADD COLUMN restaurado_em DATE NULL DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Siglas da escola: nome e sigla editáveis; destino no Censo fixo (decisão 16).
CREATE TABLE IF NOT EXISTS escola_motivos_saida (
  motivo VARCHAR(30) NOT NULL,
  sigla VARCHAR(5) NOT NULL,
  nome VARCHAR(60) NOT NULL,
  censo VARCHAR(30) NOT NULL,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (motivo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Padrões acadêmicos da escola (chave/valor): ordem e "Data limite" da lista, mostrar quem
-- saiu e o que vale para as aulas de antes da entrada sem dado da origem (decisão 15).
CREATE TABLE IF NOT EXISTS escola_config_academica (
  chave VARCHAR(60) NOT NULL,
  valor VARCHAR(255) NULL,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Como a escola resolveu as faltas da escola de origem de quem chegou (decisões 11 e 15).
CREATE TABLE IF NOT EXISTS frequencia_origem_resolucao (
  id INT NOT NULL AUTO_INCREMENT,
  aluno_id INT NOT NULL,
  turma_id INT NOT NULL,
  ano_letivo INT NOT NULL,
  modo VARCHAR(30) NOT NULL,
  usuario_id INT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_freq_origem (aluno_id, turma_id, ano_letivo),
  KEY idx_freq_origem_turma (turma_id, ano_letivo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
