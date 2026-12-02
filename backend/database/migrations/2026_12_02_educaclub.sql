-- EducaClub: publicação, público, mídia, reações, comentários, álbuns e stories.
-- Banco do tenant. Sem escola_id: o isolamento é a conexão da escola.

CREATE TABLE IF NOT EXISTS `educaclub_configuracoes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `feed_habilitado` tinyint(1) NOT NULL DEFAULT 1,
  `fotos_habilitadas` tinyint(1) NOT NULL DEFAULT 1,
  `exigir_aprovacao` tinyint(1) NOT NULL DEFAULT 0,
  `comentarios_habilitados` tinyint(1) NOT NULL DEFAULT 0,
  `comentarios_modo` enum('desligado','livre','aprovacao') NOT NULL DEFAULT 'desligado',
  `reacoes_habilitadas` tinyint(1) NOT NULL DEFAULT 0,
  `stories_habilitados` tinyint(1) NOT NULL DEFAULT 0,
  `albuns_habilitados` tinyint(1) NOT NULL DEFAULT 0,
  `videos_habilitados` tinyint(1) NOT NULL DEFAULT 0,
  `acesso_aluno` tinyint(1) NOT NULL DEFAULT 0,
  `publicacao_individual` tinyint(1) NOT NULL DEFAULT 0,
  `exigir_autorizacao_imagem` tinyint(1) NOT NULL DEFAULT 0,
  `max_midias` int NOT NULL DEFAULT 20,
  `max_foto_mb` int NOT NULL DEFAULT 15,
  `max_video_mb` int NOT NULL DEFAULT 100,
  `max_video_segundos` int NOT NULL DEFAULT 180,
  `story_horas` int NOT NULL DEFAULT 24,
  `retencao_dias` int NOT NULL DEFAULT 0,
  `armazenamento_max_mb` int NOT NULL DEFAULT 0,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `educaclub_configuracoes` (`id`) VALUES (1);

CREATE TABLE IF NOT EXISTS `educaclub_categorias` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nome` varchar(80) NOT NULL,
  `cor` varchar(7) NOT NULL DEFAULT '#0f766e',
  `icone` varchar(60) NOT NULL DEFAULT 'fa-solid fa-camera',
  `ordem` int NOT NULL DEFAULT 0,
  `ativo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_educaclub_categoria_nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `educaclub_categorias` (`nome`, `cor`, `icone`, `ordem`) VALUES
('Atividades pedagógicas', '#0f766e', 'fa-solid fa-book-open', 10),
('Projetos escolares', '#0369a1', 'fa-solid fa-lightbulb', 20),
('Vivências', '#7c3aed', 'fa-solid fa-heart', 30),
('Eventos', '#b45309', 'fa-solid fa-calendar-day', 40),
('Experiências', '#0e7490', 'fa-solid fa-flask', 50),
('Esportes', '#15803d', 'fa-solid fa-futbol', 60),
('Artes e cultura', '#be185d', 'fa-solid fa-palette', 70),
('Conquistas', '#a16207', 'fa-solid fa-award', 80),
('Passeios', '#1d4ed8', 'fa-solid fa-bus', 90),
('Datas comemorativas', '#be123c', 'fa-solid fa-gift', 100),
('Dia a dia da turma', '#334155', 'fa-solid fa-users', 110);

CREATE TABLE IF NOT EXISTS `educaclub_publicacoes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `autor_tipo` enum('professor','admin') NOT NULL,
  `autor_id` int NOT NULL,
  `categoria_id` int DEFAULT NULL,
  `titulo` varchar(180) DEFAULT NULL,
  `texto` text,
  `alcance` enum('turma','serie','curso','etapa','escola','aluno') NOT NULL DEFAULT 'turma',
  `status` enum('rascunho','aguardando_aprovacao','rejeitada','agendada','publicada','arquivada','excluida') NOT NULL DEFAULT 'rascunho',
  `permite_comentarios` tinyint(1) NOT NULL DEFAULT 0,
  `permite_reacoes` tinyint(1) NOT NULL DEFAULT 1,
  `interacoes_bloqueadas` tinyint(1) NOT NULL DEFAULT 0,
  `enviar_notificacao` tinyint(1) NOT NULL DEFAULT 1,
  `fixada` tinyint(1) NOT NULL DEFAULT 0,
  `data_atividade` date DEFAULT NULL,
  `agendada_para` datetime DEFAULT NULL,
  `publicada_em` datetime DEFAULT NULL,
  `excluida_em` datetime DEFAULT NULL,
  `motivo_rejeicao` varchar(500) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_educaclub_pub_feed` (`status`, `fixada`, `publicada_em`, `id`),
  KEY `idx_educaclub_pub_autor` (`autor_tipo`, `autor_id`, `status`),
  KEY `idx_educaclub_pub_agendada` (`status`, `agendada_para`),
  KEY `idx_educaclub_pub_categoria` (`categoria_id`),
  CONSTRAINT `fk_educaclub_pub_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `educaclub_categorias` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_publicacao_publicos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `publicacao_id` int NOT NULL,
  `tipo` enum('turma','serie','curso','etapa','escola','aluno') NOT NULL,
  `referencia_id` int NOT NULL DEFAULT 0,
  `referencia_texto` varchar(40) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_educaclub_publico` (`publicacao_id`, `tipo`, `referencia_id`, `referencia_texto`),
  KEY `idx_educaclub_publico_ref` (`tipo`, `referencia_id`),
  KEY `idx_educaclub_publico_texto` (`tipo`, `referencia_texto`),
  CONSTRAINT `fk_educaclub_publico_pub` FOREIGN KEY (`publicacao_id`) REFERENCES `educaclub_publicacoes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_albuns` (
  `id` int NOT NULL AUTO_INCREMENT,
  `autor_tipo` enum('professor','admin') NOT NULL,
  `autor_id` int NOT NULL,
  `titulo` varchar(180) NOT NULL,
  `descricao` text,
  `alcance` enum('turma','serie','curso','etapa','escola','aluno') NOT NULL DEFAULT 'turma',
  `status` enum('rascunho','publicada','excluida') NOT NULL DEFAULT 'rascunho',
  `data_evento` date DEFAULT NULL,
  `excluida_em` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_educaclub_album_feed` (`status`, `id`),
  KEY `idx_educaclub_album_autor` (`autor_tipo`, `autor_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_album_publicos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `album_id` int NOT NULL,
  `tipo` enum('turma','serie','curso','etapa','escola','aluno') NOT NULL,
  `referencia_id` int NOT NULL DEFAULT 0,
  `referencia_texto` varchar(40) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_educaclub_album_publico` (`album_id`, `tipo`, `referencia_id`, `referencia_texto`),
  KEY `idx_educaclub_album_publico_ref` (`tipo`, `referencia_id`),
  CONSTRAINT `fk_educaclub_album_publico` FOREIGN KEY (`album_id`) REFERENCES `educaclub_albuns` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_stories` (
  `id` int NOT NULL AUTO_INCREMENT,
  `autor_tipo` enum('professor','admin') NOT NULL,
  `autor_id` int NOT NULL,
  `texto` varchar(280) DEFAULT NULL,
  `alcance` enum('turma','serie','curso','etapa','escola','aluno') NOT NULL DEFAULT 'turma',
  `status` enum('publicada','expirada','excluida') NOT NULL DEFAULT 'publicada',
  `expira_em` datetime NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_educaclub_story_feed` (`status`, `expira_em`, `id`),
  KEY `idx_educaclub_story_autor` (`autor_tipo`, `autor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_story_publicos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `story_id` int NOT NULL,
  `tipo` enum('turma','serie','curso','etapa','escola','aluno') NOT NULL,
  `referencia_id` int NOT NULL DEFAULT 0,
  `referencia_texto` varchar(40) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_educaclub_story_publico` (`story_id`, `tipo`, `referencia_id`, `referencia_texto`),
  CONSTRAINT `fk_educaclub_story_publico` FOREIGN KEY (`story_id`) REFERENCES `educaclub_stories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_story_visualizacoes` (
  `story_id` int NOT NULL,
  `usuario_tipo` enum('responsavel','professor','admin') NOT NULL,
  `usuario_id` int NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`story_id`, `usuario_tipo`, `usuario_id`),
  CONSTRAINT `fk_educaclub_story_view` FOREIGN KEY (`story_id`) REFERENCES `educaclub_stories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_midias` (
  `id` int NOT NULL AUTO_INCREMENT,
  `publicacao_id` int DEFAULT NULL,
  `album_id` int DEFAULT NULL,
  `story_id` int DEFAULT NULL,
  `tipo` enum('foto','video') NOT NULL DEFAULT 'foto',
  `chave` varchar(500) NOT NULL,
  `miniatura_chave` varchar(500) DEFAULT NULL,
  `mime` varchar(100) NOT NULL,
  `tamanho` int unsigned NOT NULL DEFAULT 0,
  `largura` int unsigned DEFAULT NULL,
  `altura` int unsigned DEFAULT NULL,
  `duracao_segundos` int DEFAULT NULL,
  `ordem` int NOT NULL DEFAULT 0,
  `capa` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('pronta','processando','falha') NOT NULL DEFAULT 'pronta',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_educaclub_midia_pub` (`publicacao_id`, `ordem`),
  KEY `idx_educaclub_midia_album` (`album_id`),
  KEY `idx_educaclub_midia_story` (`story_id`),
  KEY `idx_educaclub_midia_video` (`tipo`, `status`),
  CONSTRAINT `fk_educaclub_midia_pub` FOREIGN KEY (`publicacao_id`) REFERENCES `educaclub_publicacoes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_educaclub_midia_album` FOREIGN KEY (`album_id`) REFERENCES `educaclub_albuns` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_educaclub_midia_story` FOREIGN KEY (`story_id`) REFERENCES `educaclub_stories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_midia_alunos` (
  `midia_id` int NOT NULL,
  `aluno_id` int NOT NULL,
  PRIMARY KEY (`midia_id`, `aluno_id`),
  KEY `idx_educaclub_midia_aluno` (`aluno_id`),
  CONSTRAINT `fk_educaclub_midia_aluno_midia` FOREIGN KEY (`midia_id`) REFERENCES `educaclub_midias` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_educaclub_midia_aluno_aluno` FOREIGN KEY (`aluno_id`) REFERENCES `alunos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_imagem_alunos` (
  `aluno_id` int NOT NULL,
  `permitido` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`aluno_id`),
  CONSTRAINT `fk_educaclub_imagem_aluno` FOREIGN KEY (`aluno_id`) REFERENCES `alunos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_eventos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `publicacao_id` int NOT NULL,
  `status_anterior` varchar(40) DEFAULT NULL,
  `status_novo` varchar(40) NOT NULL,
  `usuario_tipo` varchar(20) NOT NULL,
  `usuario_id` int NOT NULL DEFAULT 0,
  `detalhe` varchar(500) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_educaclub_evento_pub` (`publicacao_id`, `id`),
  CONSTRAINT `fk_educaclub_evento_pub` FOREIGN KEY (`publicacao_id`) REFERENCES `educaclub_publicacoes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_fila` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tipo` enum('notificacao') NOT NULL DEFAULT 'notificacao',
  `publicacao_id` int NOT NULL,
  `payload` text,
  `status` enum('pendente','processando','concluida','falha') NOT NULL DEFAULT 'pendente',
  `tentativas` int NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `processada_em` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_educaclub_fila_pub` (`publicacao_id`, `tipo`),
  KEY `idx_educaclub_fila_status` (`status`, `id`),
  CONSTRAINT `fk_educaclub_fila_pub` FOREIGN KEY (`publicacao_id`) REFERENCES `educaclub_publicacoes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_reacoes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `publicacao_id` int NOT NULL,
  `usuario_tipo` enum('responsavel','professor','admin') NOT NULL,
  `usuario_id` int NOT NULL,
  `tipo` enum('curtir','amei','parabens','incrivel') NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_educaclub_reacao` (`publicacao_id`, `usuario_tipo`, `usuario_id`),
  CONSTRAINT `fk_educaclub_reacao_pub` FOREIGN KEY (`publicacao_id`) REFERENCES `educaclub_publicacoes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_comentarios` (
  `id` int NOT NULL AUTO_INCREMENT,
  `publicacao_id` int NOT NULL,
  `comentario_pai_id` int DEFAULT NULL,
  `autor_tipo` enum('responsavel','professor','admin') NOT NULL,
  `autor_id` int NOT NULL,
  `texto` varchar(1000) NOT NULL,
  `status` enum('publicado','aguardando','rejeitado','excluido') NOT NULL DEFAULT 'publicado',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_educaclub_comentario_pub` (`publicacao_id`, `status`, `id`),
  KEY `idx_educaclub_comentario_pai` (`comentario_pai_id`),
  CONSTRAINT `fk_educaclub_comentario_pub` FOREIGN KEY (`publicacao_id`) REFERENCES `educaclub_publicacoes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_educaclub_comentario_pai` FOREIGN KEY (`comentario_pai_id`) REFERENCES `educaclub_comentarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_denuncias` (
  `id` int NOT NULL AUTO_INCREMENT,
  `alvo_tipo` enum('publicacao','comentario') NOT NULL,
  `alvo_id` int NOT NULL,
  `autor_tipo` enum('responsavel','professor','admin') NOT NULL,
  `autor_id` int NOT NULL,
  `motivo` varchar(500) NOT NULL,
  `status` enum('aberta','procedente','improcedente') NOT NULL DEFAULT 'aberta',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_educaclub_denuncia` (`alvo_tipo`, `alvo_id`, `autor_tipo`, `autor_id`),
  KEY `idx_educaclub_denuncia_status` (`status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_visualizacoes` (
  `publicacao_id` int NOT NULL,
  `usuario_tipo` enum('responsavel','professor','admin') NOT NULL,
  `usuario_id` int NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`publicacao_id`, `usuario_tipo`, `usuario_id`),
  CONSTRAINT `fk_educaclub_view_pub` FOREIGN KEY (`publicacao_id`) REFERENCES `educaclub_publicacoes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `educaclub_avisos` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tipo` varchar(40) NOT NULL,
  `destino_tipo` enum('responsavel') NOT NULL,
  `destino_id` int NOT NULL,
  `titulo` varchar(80) NOT NULL,
  `corpo` varchar(180) NOT NULL,
  `url` varchar(200) NOT NULL,
  `status` enum('pendente','concluida','falha') NOT NULL DEFAULT 'pendente',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_educaclub_aviso_status` (`status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
