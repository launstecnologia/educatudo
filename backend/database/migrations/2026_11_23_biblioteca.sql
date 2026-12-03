-- Biblioteca: acervo, exemplares, leitores, circulação, reservas, pendências e inventário.
-- Tenant. Sem escola_id: cada escola já tem o próprio banco.
-- Idempotente. Rollback: 2026_11_23_biblioteca_rollback.sql

SET @db := DATABASE();

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_categorias');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_categorias` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome` VARCHAR(120) NOT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_biblioteca_categoria_nome` (`nome`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_editoras');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_editoras` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome` VARCHAR(160) NOT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_biblioteca_editora_nome` (`nome`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_autores');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_autores` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome` VARCHAR(180) NOT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_biblioteca_autor_nome` (`nome`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_obras');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_obras` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `titulo` VARCHAR(255) NOT NULL,
    `subtitulo` VARCHAR(255) NULL,
    `isbn` VARCHAR(20) NULL,
    `edicao` VARCHAR(40) NULL,
    `ano_publicacao` SMALLINT NULL,
    `idioma` VARCHAR(20) NOT NULL DEFAULT 'pt-BR',
    `descricao` TEXT NULL,
    `categoria_id` BIGINT UNSIGNED NULL,
    `editora_id` BIGINT UNSIGNED NULL,
    `colecao` VARCHAR(160) NULL,
    `volume` VARCHAR(40) NULL,
    `paginas` INT UNSIGNED NULL,
    `capa` VARCHAR(500) NULL,
    `localizacao_padrao` VARCHAR(160) NULL,
    `observacoes` TEXT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `criado_por` INT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_biblioteca_obra_titulo` (`titulo`),
    KEY `idx_biblioteca_obra_isbn` (`isbn`),
    KEY `idx_biblioteca_obra_categoria` (`categoria_id`),
    KEY `idx_biblioteca_obra_ativo` (`ativo`),
    CONSTRAINT `fk_biblioteca_obra_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `biblioteca_categorias` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_biblioteca_obra_editora` FOREIGN KEY (`editora_id`) REFERENCES `biblioteca_editoras` (`id`) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_obras_autores');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_obras_autores` (
    `obra_id` BIGINT UNSIGNED NOT NULL,
    `autor_id` BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (`obra_id`, `autor_id`),
    KEY `idx_biblioteca_oa_autor` (`autor_id`),
    CONSTRAINT `fk_biblioteca_oa_obra` FOREIGN KEY (`obra_id`) REFERENCES `biblioteca_obras` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_biblioteca_oa_autor` FOREIGN KEY (`autor_id`) REFERENCES `biblioteca_autores` (`id`) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_exemplares');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_exemplares` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `obra_id` BIGINT UNSIGNED NOT NULL,
    `tombo` VARCHAR(40) NOT NULL,
    `codigo_barras` VARCHAR(80) NULL,
    `localizacao` VARCHAR(160) NULL,
    `data_entrada` DATE NULL,
    `origem` VARCHAR(160) NULL,
    `condicao` ENUM('novo','bom','regular','danificado') NOT NULL DEFAULT 'bom',
    `status` ENUM('disponivel','emprestado','reservado','danificado','perdido','baixado') NOT NULL DEFAULT 'disponivel',
    `observacoes` TEXT NULL,
    `motivo_baixa` VARCHAR(255) NULL,
    `baixado_em` DATETIME NULL,
    `baixado_por` INT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_biblioteca_tombo` (`tombo`),
    UNIQUE KEY `uk_biblioteca_barras` (`codigo_barras`),
    KEY `idx_biblioteca_exemplar_obra` (`obra_id`),
    KEY `idx_biblioteca_exemplar_status` (`status`),
    CONSTRAINT `fk_biblioteca_exemplar_obra` FOREIGN KEY (`obra_id`) REFERENCES `biblioteca_obras` (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_leitores');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_leitores` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tipo_referencia` ENUM('aluno','professor','usuario') NOT NULL,
    `referencia_id` INT NOT NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_biblioteca_leitor_ref` (`tipo_referencia`, `referencia_id`),
    KEY `idx_biblioteca_leitor_ativo` (`ativo`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_emprestimos');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_emprestimos` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `exemplar_id` BIGINT UNSIGNED NOT NULL,
    `leitor_id` BIGINT UNSIGNED NOT NULL,
    `emprestado_em` DATETIME NOT NULL,
    `previsto_para` DATE NOT NULL,
    `devolvido_em` DATETIME NULL,
    `status` ENUM('ativo','devolvido','perdido','cancelado') NOT NULL DEFAULT 'ativo',
    `condicao_devolucao` VARCHAR(40) NULL,
    `observacao` TEXT NULL,
    `excecao_motivo` VARCHAR(255) NULL,
    `operador_id` INT NULL,
    `operador_tipo` VARCHAR(20) NULL,
    `chave_emprestimo_ativo` VARCHAR(24) GENERATED ALWAYS AS (
      CASE WHEN `status` = 'ativo' THEN CONCAT('e', `exemplar_id`) ELSE NULL END
    ) STORED,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_biblioteca_emprestimo_ativo` (`chave_emprestimo_ativo`),
    KEY `idx_biblioteca_emp_leitor` (`leitor_id`, `status`),
    KEY `idx_biblioteca_emp_exemplar` (`exemplar_id`, `status`),
    KEY `idx_biblioteca_emp_vencimento` (`status`, `previsto_para`),
    CONSTRAINT `fk_biblioteca_emp_exemplar` FOREIGN KEY (`exemplar_id`) REFERENCES `biblioteca_exemplares` (`id`),
    CONSTRAINT `fk_biblioteca_emp_leitor` FOREIGN KEY (`leitor_id`) REFERENCES `biblioteca_leitores` (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_renovacoes');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_renovacoes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `emprestimo_id` BIGINT UNSIGNED NOT NULL,
    `vencimento_anterior` DATE NOT NULL,
    `vencimento_novo` DATE NOT NULL,
    `operador_id` INT NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_biblioteca_renovacao_emp` (`emprestimo_id`),
    CONSTRAINT `fk_biblioteca_renovacao_emp` FOREIGN KEY (`emprestimo_id`) REFERENCES `biblioteca_emprestimos` (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_reservas');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_reservas` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `obra_id` BIGINT UNSIGNED NOT NULL,
    `leitor_id` BIGINT UNSIGNED NOT NULL,
    `exemplar_id` BIGINT UNSIGNED NULL,
    `status` ENUM('aguardando','disponibilizada','atendida','cancelada','expirada') NOT NULL DEFAULT 'aguardando',
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `disponibilizado_em` DATETIME NULL,
    `expira_em` DATETIME NULL,
    `atendido_em` DATETIME NULL,
    `operador_id` INT NULL,
    `chave_reserva_ativa` VARCHAR(40) GENERATED ALWAYS AS (
      CASE WHEN `status` IN ('aguardando','disponibilizada')
        THEN CONCAT('o', `obra_id`, 'l', `leitor_id`) ELSE NULL END
    ) STORED,
    `chave_exemplar_reservado` VARCHAR(24) GENERATED ALWAYS AS (
      CASE WHEN `status` = 'disponibilizada' AND `exemplar_id` IS NOT NULL
        THEN CONCAT('e', `exemplar_id`) ELSE NULL END
    ) STORED,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_biblioteca_reserva_ativa` (`chave_reserva_ativa`),
    UNIQUE KEY `uk_biblioteca_reserva_exemplar` (`chave_exemplar_reservado`),
    KEY `idx_biblioteca_reserva_fila` (`obra_id`, `status`, `criado_em`),
    KEY `idx_biblioteca_reserva_leitor` (`leitor_id`, `status`),
    CONSTRAINT `fk_biblioteca_reserva_obra` FOREIGN KEY (`obra_id`) REFERENCES `biblioteca_obras` (`id`),
    CONSTRAINT `fk_biblioteca_reserva_leitor` FOREIGN KEY (`leitor_id`) REFERENCES `biblioteca_leitores` (`id`),
    CONSTRAINT `fk_biblioteca_reserva_exemplar` FOREIGN KEY (`exemplar_id`) REFERENCES `biblioteca_exemplares` (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_pendencias');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_pendencias` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `leitor_id` BIGINT UNSIGNED NOT NULL,
    `emprestimo_id` BIGINT UNSIGNED NULL,
    `tipo` ENUM('atraso','multa','dano','perda') NOT NULL,
    `valor` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('aberta','regularizada','isentada') NOT NULL DEFAULT 'aberta',
    `motivo` VARCHAR(255) NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `regularizado_em` DATETIME NULL,
    `regularizado_por` INT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_biblioteca_pend_leitor` (`leitor_id`, `status`),
    KEY `idx_biblioteca_pend_emp` (`emprestimo_id`),
    CONSTRAINT `fk_biblioteca_pend_leitor` FOREIGN KEY (`leitor_id`) REFERENCES `biblioteca_leitores` (`id`),
    CONSTRAINT `fk_biblioteca_pend_emp` FOREIGN KEY (`emprestimo_id`) REFERENCES `biblioteca_emprestimos` (`id`) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_inventarios');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_inventarios` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `iniciado_em` DATETIME NOT NULL,
    `finalizado_em` DATETIME NULL,
    `operador_id` INT NULL,
    `status` ENUM('aberta','fechada') NOT NULL DEFAULT 'aberta',
    `observacao` VARCHAR(255) NULL,
    `chave_inventario_aberto` CHAR(1) GENERATED ALWAYS AS (
      CASE WHEN `status` = 'aberta' THEN '1' ELSE NULL END
    ) STORED,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_biblioteca_inv_aberta` (`chave_inventario_aberto`),
    KEY `idx_biblioteca_inv_status` (`status`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_inventario_itens');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_inventario_itens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `inventario_id` BIGINT UNSIGNED NOT NULL,
    `exemplar_id` BIGINT UNSIGNED NOT NULL,
    `situacao` ENUM('conferido','nao_localizado','divergente') NOT NULL,
    `localizacao_observada` VARCHAR(160) NULL,
    `observacao` VARCHAR(255) NULL,
    `observado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_biblioteca_inv_item` (`inventario_id`, `exemplar_id`),
    CONSTRAINT `fk_biblioteca_inv_item_sessao` FOREIGN KEY (`inventario_id`) REFERENCES `biblioteca_inventarios` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_biblioteca_inv_item_exemplar` FOREIGN KEY (`exemplar_id`) REFERENCES `biblioteca_exemplares` (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_configuracoes');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_configuracoes` (
    `id` TINYINT UNSIGNED NOT NULL,
    `prazo_dias` INT NOT NULL DEFAULT 14,
    `limite_aluno` INT NOT NULL DEFAULT 3,
    `limite_professor` INT NOT NULL DEFAULT 5,
    `limite_usuario` INT NOT NULL DEFAULT 3,
    `limite_renovacoes` INT NOT NULL DEFAULT 2,
    `prazo_retirada_dias` INT NOT NULL DEFAULT 2,
    `bloquear_atrasados` TINYINT(1) NOT NULL DEFAULT 1,
    `multas_ativas` TINYINT(1) NOT NULL DEFAULT 0,
    `valor_multa_dia` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `contagem_prazo` ENUM('corridos','uteis') NOT NULL DEFAULT 'corridos',
    `reserva_aluno` TINYINT(1) NOT NULL DEFAULT 1,
    `reserva_professor` TINYINT(1) NOT NULL DEFAULT 1,
    `reserva_usuario` TINYINT(1) NOT NULL DEFAULT 1,
    `danificado_empresta` TINYINT(1) NOT NULL DEFAULT 0,
    `atualizado_por` INT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO `biblioteca_configuracoes` (`id`) VALUES (1);

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=@db AND TABLE_NAME='biblioteca_auditoria');
SET @sql := IF(@has=0,
  "CREATE TABLE `biblioteca_auditoria` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `entidade` VARCHAR(40) NOT NULL,
    `entidade_id` BIGINT UNSIGNED NOT NULL,
    `acao` VARCHAR(40) NOT NULL,
    `operador_id` INT NULL,
    `antes` JSON NULL,
    `depois` JSON NULL,
    `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_biblioteca_aud_entidade` (`entidade`, `entidade_id`),
    KEY `idx_biblioteca_aud_data` (`criado_em`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
