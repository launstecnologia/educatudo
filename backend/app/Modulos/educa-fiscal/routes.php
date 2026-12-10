<?php
/**
 * Central fiscal, configuração da empresa na Focus e portal dos pais. Não emite nota.
 *
 * @var \App\Core\Router $router
 */

$router->get('/admin/educa-fiscal', 'Modulos/educa-fiscal/CentralFiscalAdminController@index');
$router->get('/admin/educa-fiscal/configurar', 'Modulos/educa-fiscal/ConfiguracaoFiscalAdminController@form');
$router->post('/admin/educa-fiscal/configurar', 'Modulos/educa-fiscal/ConfiguracaoFiscalAdminController@salvar');
$router->get('/admin/educa-fiscal/nota-teste', 'Modulos/educa-fiscal/NotaTesteFiscalAdminController@form');
$router->post('/admin/educa-fiscal/nota-teste', 'Modulos/educa-fiscal/NotaTesteFiscalAdminController@emitir');
$router->post('/admin/educa-fiscal/nota-teste/{id}/consultar', 'Modulos/educa-fiscal/NotaTesteFiscalAdminController@consultar');
$router->get('/admin/educa-fiscal/exportar/{id}/xml', 'Modulos/educa-fiscal/CentralFiscalAdminController@xml');
$router->get('/admin/educa-fiscal/{id}', 'Modulos/educa-fiscal/CentralFiscalAdminController@detalhe');
$router->get('/pais/filhos/{id}/educa-fiscal', 'Modulos/educa-fiscal/CentralFiscalPaisController@index');
$router->get('/pais/filhos/{id}/educa-fiscal/{documentoId}/xml', 'Modulos/educa-fiscal/CentralFiscalPaisController@xml');
