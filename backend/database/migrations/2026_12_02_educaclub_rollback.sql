-- Desfaz o EducaClub. Apaga publicações, mídias, álbuns, stories e configurações deste módulo.
-- A mídia é removida antes de álbum, story e publicação porque referencia as três.

DROP TABLE IF EXISTS `educaclub_avisos`;
DROP TABLE IF EXISTS `educaclub_visualizacoes`;
DROP TABLE IF EXISTS `educaclub_denuncias`;
DROP TABLE IF EXISTS `educaclub_comentarios`;
DROP TABLE IF EXISTS `educaclub_reacoes`;
DROP TABLE IF EXISTS `educaclub_fila`;
DROP TABLE IF EXISTS `educaclub_eventos`;
DROP TABLE IF EXISTS `educaclub_imagem_alunos`;
DROP TABLE IF EXISTS `educaclub_midia_alunos`;
DROP TABLE IF EXISTS `educaclub_midias`;
DROP TABLE IF EXISTS `educaclub_story_visualizacoes`;
DROP TABLE IF EXISTS `educaclub_story_publicos`;
DROP TABLE IF EXISTS `educaclub_stories`;
DROP TABLE IF EXISTS `educaclub_album_publicos`;
DROP TABLE IF EXISTS `educaclub_albuns`;
DROP TABLE IF EXISTS `educaclub_publicacao_publicos`;
DROP TABLE IF EXISTS `educaclub_publicacoes`;
DROP TABLE IF EXISTS `educaclub_categorias`;
DROP TABLE IF EXISTS `educaclub_configuracoes`;
