<?php
/**
 * Rotas do EducaClub (sessão). A API dos responsáveis fica em config/routes/api_v1.php.
 *
 * @var Router $router
 */

$router->get('/admin/educaclub', 'Modulos/educaclub/AdminEducaClubController@index');
$router->get('/admin/educaclub/criar', 'Modulos/educaclub/AdminEducaClubController@criar');
$router->post('/admin/educaclub/salvar', 'Modulos/educaclub/AdminEducaClubController@salvar');
$router->get('/admin/educaclub/{id}/editar', 'Modulos/educaclub/AdminEducaClubController@editar');
$router->get('/admin/educaclub/{id}/interacoes', 'Modulos/educaclub/AdminEducaClubController@interacoes');
$router->post('/admin/educaclub/{id}/atualizar', 'Modulos/educaclub/AdminEducaClubController@atualizar');
$router->post('/admin/educaclub/{id}/excluir', 'Modulos/educaclub/AdminEducaClubController@excluir');
$router->get('/admin/educaclub/configuracoes', 'Modulos/educaclub/AdminEducaClubController@configuracoes');
$router->post('/admin/educaclub/configuracoes', 'Modulos/educaclub/AdminEducaClubController@salvarConfiguracoes');
$router->get('/admin/educaclub/midia/{id}', 'Modulos/educaclub/EducaClubMidiaController@admin');
$router->get('/admin/educaclub/aprovacoes', 'Modulos/educaclub/AdminEducaClubController@aprovacoes');
$router->post('/admin/educaclub/{id}/aprovar', 'Modulos/educaclub/AdminEducaClubController@aprovar');
$router->post('/admin/educaclub/{id}/rejeitar', 'Modulos/educaclub/AdminEducaClubController@rejeitar');
$router->post('/admin/educaclub/{id}/bloquear', 'Modulos/educaclub/AdminEducaClubController@bloquear');
$router->get('/admin/educaclub/moderacao', 'Modulos/educaclub/AdminEducaClubController@moderacao');
$router->post('/admin/educaclub/comentarios/{id}/moderar', 'Modulos/educaclub/AdminEducaClubController@moderarComentario');
$router->post('/admin/educaclub/denuncias/{id}/resolver', 'Modulos/educaclub/AdminEducaClubController@resolverDenuncia');
$router->get('/admin/educaclub/albuns', 'Modulos/educaclub/AdminEducaClubController@albuns');
$router->post('/admin/educaclub/albuns', 'Modulos/educaclub/AdminEducaClubController@salvarAlbum');
$router->get('/admin/educaclub/stories', 'Modulos/educaclub/AdminEducaClubController@stories');
$router->post('/admin/educaclub/stories', 'Modulos/educaclub/AdminEducaClubController@salvarStory');

$router->get('/professor/educaclub', 'Modulos/educaclub/ProfessorEducaClubController@index');
$router->get('/professor/educaclub/criar', 'Modulos/educaclub/ProfessorEducaClubController@criar');
$router->post('/professor/educaclub/salvar', 'Modulos/educaclub/ProfessorEducaClubController@salvar');
$router->get('/professor/educaclub/{id}/editar', 'Modulos/educaclub/ProfessorEducaClubController@editar');
$router->post('/professor/educaclub/{id}/atualizar', 'Modulos/educaclub/ProfessorEducaClubController@atualizar');
$router->post('/professor/educaclub/{id}/excluir', 'Modulos/educaclub/ProfessorEducaClubController@excluir');
$router->get('/professor/educaclub/midia/{id}', 'Modulos/educaclub/EducaClubMidiaController@professor');
$router->get('/professor/educaclub/albuns', 'Modulos/educaclub/ProfessorEducaClubController@albuns');
$router->post('/professor/educaclub/albuns', 'Modulos/educaclub/ProfessorEducaClubController@salvarAlbum');
$router->get('/professor/educaclub/stories', 'Modulos/educaclub/ProfessorEducaClubController@stories');
$router->post('/professor/educaclub/stories', 'Modulos/educaclub/ProfessorEducaClubController@salvarStory');

$router->get('/pais/educaclub', 'Modulos/educaclub/PaisEducaClubController@index');
$router->get('/pais/educaclub/midia/{id}', 'Modulos/educaclub/EducaClubMidiaController@pais');
$router->post('/pais/educaclub/{id}/reacao', 'Modulos/educaclub/PaisEducaClubController@reagir');
$router->post('/pais/educaclub/{id}/reacao/remover', 'Modulos/educaclub/PaisEducaClubController@removerReacao');
$router->post('/pais/educaclub/{id}/comentarios', 'Modulos/educaclub/PaisEducaClubController@comentar');
$router->post('/pais/educaclub/comentarios/{id}/excluir', 'Modulos/educaclub/PaisEducaClubController@excluirComentario');
$router->post('/pais/educaclub/denuncias', 'Modulos/educaclub/PaisEducaClubController@denunciar');
$router->get('/pais/educaclub/albuns', 'Modulos/educaclub/PaisEducaClubController@albuns');
$router->post('/pais/educaclub/stories/{id}/visto', 'Modulos/educaclub/PaisEducaClubController@verStory');
