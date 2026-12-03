-- Desfaz 2026_11_23_biblioteca.sql. Apaga o acervo e o histórico da biblioteca desta escola.

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `biblioteca_auditoria`;
DROP TABLE IF EXISTS `biblioteca_configuracoes`;
DROP TABLE IF EXISTS `biblioteca_inventario_itens`;
DROP TABLE IF EXISTS `biblioteca_inventarios`;
DROP TABLE IF EXISTS `biblioteca_pendencias`;
DROP TABLE IF EXISTS `biblioteca_reservas`;
DROP TABLE IF EXISTS `biblioteca_renovacoes`;
DROP TABLE IF EXISTS `biblioteca_emprestimos`;
DROP TABLE IF EXISTS `biblioteca_leitores`;
DROP TABLE IF EXISTS `biblioteca_exemplares`;
DROP TABLE IF EXISTS `biblioteca_obras_autores`;
DROP TABLE IF EXISTS `biblioteca_obras`;
DROP TABLE IF EXISTS `biblioteca_autores`;
DROP TABLE IF EXISTS `biblioteca_editoras`;
DROP TABLE IF EXISTS `biblioteca_categorias`;
SET FOREIGN_KEY_CHECKS = 1;
