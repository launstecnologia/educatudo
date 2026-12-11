<?php
/**
 * Telas da escola para escolher o banco de recebimento.
 *
 * @var \App\Core\Router $router
 */

$router->get('/admin/finance/bancario', 'Modulos/bancario/BancarioAdminController@index');
$router->get('/admin/finance/bancario/nova', 'Modulos/bancario/BancarioAdminController@nova');
$router->post('/admin/finance/bancario/salvar', 'Modulos/bancario/BancarioAdminController@salvar');
$router->post('/admin/finance/bancario/testar', 'Modulos/bancario/BancarioAdminController@testar');
$router->post('/admin/finance/bancario/ativar', 'Modulos/bancario/BancarioAdminController@ativar');
$router->post('/admin/finance/bancario/suspender', 'Modulos/bancario/BancarioAdminController@suspender');
$router->post('/admin/finance/bancario/vincular-unidade', 'Modulos/bancario/BancarioAdminController@vincularUnidade');
$router->get('/admin/finance/bancario/rotas', 'Modulos/bancario/BancarioAdminController@rotas');
$router->post('/admin/finance/bancario/rotas/salvar', 'Modulos/bancario/BancarioAdminController@salvarRota');
$router->post('/admin/finance/bancario/rotas/{id}/ativo', 'Modulos/bancario/BancarioAdminController@definirRotaAtiva');
$router->get('/admin/finance/bancario/perfis', 'Modulos/bancario/BancarioAdminController@perfis');
$router->post('/admin/finance/bancario/perfis/salvar', 'Modulos/bancario/BancarioAdminController@salvarPerfil');
$router->get('/admin/finance/bancario/emissao', 'Modulos/bancario/BancarioAdminController@emissao');
$router->post('/admin/finance/bancario/emissao/lote', 'Modulos/bancario/BancarioAdminController@emissaoLote');
$router->get('/admin/finance/bancario/logs', 'Modulos/bancario/BancarioAdminController@logs');
$router->get('/admin/finance/bancario/sandbox', 'Modulos/bancario/BancarioAdminController@sandbox');
$router->post('/admin/finance/bancario/sandbox/salvar', 'Modulos/bancario/BancarioAdminController@emitirSandbox');
$router->post('/admin/finance/bancario/sandbox/consultar', 'Modulos/bancario/BancarioAdminController@consultarSandbox');
