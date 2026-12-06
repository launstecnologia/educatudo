<?php

$router->get('/admin/educamail', 'Modulos/educamail/ConfiguracaoController@index');
$router->post('/admin/educamail/compartilhado', 'Modulos/educamail/ConfiguracaoController@compartilhado');
$router->post('/admin/educamail/dominio', 'Modulos/educamail/ConfiguracaoController@dominio');
$router->post('/admin/educamail/dominio/verificar', 'Modulos/educamail/ConfiguracaoController@verificarDominio');
$router->post('/admin/educamail/smtp', 'Modulos/educamail/ConfiguracaoController@smtp');
$router->post('/admin/educamail/remetentes', 'Modulos/educamail/ConfiguracaoController@remetentes');
$router->post('/admin/educamail/teste', 'Modulos/educamail/ConfiguracaoController@teste');
$router->post('/admin/educamail/ativar', 'Modulos/educamail/ConfiguracaoController@ativar');
$router->post('/admin/educamail/desativar', 'Modulos/educamail/ConfiguracaoController@desativar');

$router->get('/admin/educamail/modelos', 'Modulos/educamail/ModelosController@index');
$router->get('/admin/educamail/modelos/editar', 'Modulos/educamail/ModelosController@editar');
$router->post('/admin/educamail/modelos/salvar', 'Modulos/educamail/ModelosController@salvar');
$router->post('/admin/educamail/modelos/restaurar', 'Modulos/educamail/ModelosController@restaurar');
$router->post('/admin/educamail/modelos/testar', 'Modulos/educamail/ModelosController@testar');

$router->get('/admin/educamail/historico', 'Modulos/educamail/HistoricoController@index');
$router->get('/admin/educamail/historico/{id}', 'Modulos/educamail/HistoricoController@detalhe');
$router->post('/admin/educamail/fila/{id}/reprocessar', 'Modulos/educamail/HistoricoController@reprocessar');
$router->post('/admin/educamail/fila/{id}/cancelar', 'Modulos/educamail/HistoricoController@cancelar');
$router->get('/admin/educamail/exportar', 'Modulos/educamail/HistoricoController@exportar');
$router->get('/admin/educamail/auditoria', 'Modulos/educamail/HistoricoController@auditoria');

$router->get('/admin/educamail/supressoes', 'Modulos/educamail/SupressoesController@index');
$router->post('/admin/educamail/supressoes/adicionar', 'Modulos/educamail/SupressoesController@adicionar');
$router->post('/admin/educamail/supressoes/excluir', 'Modulos/educamail/SupressoesController@remover');
$router->post('/admin/educamail/supressoes/consentimento', 'Modulos/educamail/SupressoesController@consentimento');
$router->post('/admin/educamail/supressoes/consentimento/revogar', 'Modulos/educamail/SupressoesController@revogarConsentimento');

$router->get('/admin/educamail/campanhas', 'Modulos/educamail/CampanhasController@index');
$router->get('/admin/educamail/campanhas/nova', 'Modulos/educamail/CampanhasController@formulario');
$router->post('/admin/educamail/campanhas/salvar', 'Modulos/educamail/CampanhasController@salvar');
$router->get('/admin/educamail/campanhas/{id}', 'Modulos/educamail/CampanhasController@detalhe');
$router->get('/admin/educamail/campanhas/{id}/editar', 'Modulos/educamail/CampanhasController@formulario');
$router->post('/admin/educamail/campanhas/{id}/acao', 'Modulos/educamail/CampanhasController@acao');
$router->post('/admin/educamail/aprovacoes/{id}', 'Modulos/educamail/CampanhasController@aprovar');
