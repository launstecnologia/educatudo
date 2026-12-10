<?php
/**
 * Rotas admin do módulo Patrimônio (almoxarifado e bens).
 *
 * @var Router $router
 */

// Almoxarifado
$router->get('/admin/almoxarifado', 'Modulos/patrimonio/InventoryAdminController@index');
$router->get('/admin/almoxarifado/itens', 'Modulos/patrimonio/InventoryAdminController@itens');
$router->post('/admin/almoxarifado/itens/salvar', 'Modulos/patrimonio/InventoryAdminController@salvarItem');
$router->post('/admin/almoxarifado/itens/{id}/atualizar', 'Modulos/patrimonio/InventoryAdminController@salvarItem');
$router->post('/admin/almoxarifado/itens/{id}/situacao', 'Modulos/patrimonio/InventoryAdminController@alternarItem');
$router->get('/admin/almoxarifado/estoque', 'Modulos/patrimonio/InventoryAdminController@estoque');
$router->get('/admin/almoxarifado/movimentacoes', 'Modulos/patrimonio/InventoryAdminController@movimentacoes');
$router->post('/admin/almoxarifado/movimentacoes', 'Modulos/patrimonio/InventoryAdminController@storeMovement');
$router->get('/admin/almoxarifado/requisicoes', 'Modulos/patrimonio/InventoryAdminController@requisicoes');
$router->post('/admin/almoxarifado/requisicoes/salvar', 'Modulos/patrimonio/InventoryAdminController@storeRequisition');
$router->post('/admin/almoxarifado/requisicoes/{id}/aprovar', 'Modulos/patrimonio/InventoryAdminController@approve');
$router->post('/admin/almoxarifado/requisicoes/{id}/rejeitar', 'Modulos/patrimonio/InventoryAdminController@reject');
$router->post('/admin/almoxarifado/requisicoes/{id}/cancelar', 'Modulos/patrimonio/InventoryAdminController@cancel');
$router->post('/admin/almoxarifado/requisicoes/{id}/atender', 'Modulos/patrimonio/InventoryAdminController@fulfill');
$router->get('/admin/almoxarifado/depositos', 'Modulos/patrimonio/InventoryAdminController@depositos');
$router->post('/admin/almoxarifado/depositos/salvar', 'Modulos/patrimonio/InventoryAdminController@salvarDeposito');
$router->post('/admin/almoxarifado/depositos/{id}/atualizar', 'Modulos/patrimonio/InventoryAdminController@salvarDeposito');
$router->post('/admin/almoxarifado/depositos/{id}/situacao', 'Modulos/patrimonio/InventoryAdminController@alternarDeposito');
$router->get('/admin/almoxarifado/fornecedores', 'Modulos/patrimonio/InventoryAdminController@fornecedores');
$router->post('/admin/almoxarifado/fornecedores/salvar', 'Modulos/patrimonio/InventoryAdminController@salvarFornecedor');
$router->post('/admin/almoxarifado/fornecedores/{id}/atualizar', 'Modulos/patrimonio/InventoryAdminController@salvarFornecedor');
$router->post('/admin/almoxarifado/fornecedores/{id}/situacao', 'Modulos/patrimonio/InventoryAdminController@alternarFornecedor');
$router->get('/admin/almoxarifado/categorias', 'Modulos/patrimonio/InventoryAdminController@categorias');
$router->post('/admin/almoxarifado/categorias/salvar', 'Modulos/patrimonio/InventoryAdminController@salvarCategoria');
$router->post('/admin/almoxarifado/categorias/{id}/atualizar', 'Modulos/patrimonio/InventoryAdminController@salvarCategoria');
$router->post('/admin/almoxarifado/categorias/{id}/situacao', 'Modulos/patrimonio/InventoryAdminController@alternarCategoria');
$router->get('/admin/almoxarifado/exportar/{tipo}', 'Modulos/patrimonio/InventoryAdminController@exportar');

// Patrimônio
$router->get('/admin/patrimonio', 'Modulos/patrimonio/PatrimonyAdminController@index');
$router->post('/admin/patrimonio/ambientes', 'Modulos/patrimonio/PatrimonyAdminController@storeLocation');
$router->post('/admin/patrimonio/bens', 'Modulos/patrimonio/PatrimonyAdminController@storeAsset');
$router->post('/admin/patrimonio/movimentacoes', 'Modulos/patrimonio/PatrimonyAdminController@moveAsset');
$router->post('/admin/patrimonio/conferencias', 'Modulos/patrimonio/PatrimonyAdminController@checkAsset');
