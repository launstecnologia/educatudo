<?php
/**
 * Rotas autenticadas do EducaShop.
 *
 * @var \App\Core\Router $router
 */

$router->get('/admin/educashop', 'Modulos/educashop/EducaShopAdminController@index');
$router->get('/admin/educashop/produtos', 'Modulos/educashop/EducaShopAdminController@produtos');
$router->get('/admin/educashop/produtos/novo', 'Modulos/educashop/EducaShopAdminController@produtoForm');
$router->post('/admin/educashop/produtos/salvar', 'Modulos/educashop/EducaShopAdminController@produtoSalvar');
$router->get('/admin/educashop/produtos/{id}/dados', 'Modulos/educashop/EducaShopAdminController@produtoDados');
$router->get('/admin/educashop/produtos/{id}/editar', 'Modulos/educashop/EducaShopAdminController@produtoForm');
$router->post('/admin/educashop/produtos/{id}/salvar', 'Modulos/educashop/EducaShopAdminController@produtoSalvar');
$router->post('/admin/educashop/produtos/{id}/estoque', 'Modulos/educashop/EducaShopAdminController@estoqueAjustar');
$router->get('/admin/educashop/financeiro', 'Modulos/educashop/EducaShopAdminController@financeiro');
$router->get('/admin/educashop/pdv', 'Modulos/educashop/EducaShopAdminController@pdv');
$router->get('/admin/educashop/pdv/buscar', 'Modulos/educashop/EducaShopAdminController@pdvBuscar');
$router->post('/admin/educashop/pdv/vender', 'Modulos/educashop/EducaShopAdminController@pdvVender');
$router->get('/admin/educashop/pedidos', 'Modulos/educashop/EducaShopAdminController@pedidos');
$router->get('/admin/educashop/pedidos/{id}', 'Modulos/educashop/EducaShopAdminController@pedidoShow');
$router->post('/admin/educashop/pedidos/{id}/atendimento', 'Modulos/educashop/EducaShopAdminController@pedidoAtendimento');
$router->post('/admin/educashop/pedidos/{id}/baixar-pagamento', 'Modulos/educashop/EducaShopAdminController@pedidoBaixarPagamento');
$router->get('/admin/educashop/config', 'Modulos/educashop/EducaShopAdminController@config');
$router->post('/admin/educashop/config', 'Modulos/educashop/EducaShopAdminController@config');
$router->get('/admin/educashop/vitrine', 'Modulos/educashop/EducaShopAdminController@vitrinePrevisualizacao');
$router->get('/admin/educashop/vitrine/produto/{id}', 'Modulos/educashop/EducaShopAdminController@vitrineProdutoPrevisualizacao');

$router->get('/educashop', 'Modulos/educashop/EducaShopAlunoController@index');
$router->get('/educashop/produto/{id}', 'Modulos/educashop/EducaShopAlunoController@produto');
$router->get('/educashop/carrinho', 'Modulos/educashop/EducaShopAlunoController@carrinho');
$router->post('/educashop/carrinho/adicionar', 'Modulos/educashop/EducaShopAlunoController@carrinhoAdicionar');
$router->post('/educashop/carrinho/atualizar', 'Modulos/educashop/EducaShopAlunoController@carrinhoAtualizar');
$router->post('/educashop/carrinho/remover', 'Modulos/educashop/EducaShopAlunoController@carrinhoRemover');
$router->post('/educashop/checkout', 'Modulos/educashop/EducaShopAlunoController@checkout');
$router->get('/educashop/pedidos', 'Modulos/educashop/EducaShopAlunoController@meusPedidos');
$router->get('/educashop/pedido/{id}/aguardando', 'Modulos/educashop/EducaShopAlunoController@pedidoAguardando');
$router->post('/educashop/pedido/{id}/pagar', 'Modulos/educashop/EducaShopAlunoController@pedidoPagar');
$router->post('/educashop/pedido/{id}/status', 'Modulos/educashop/EducaShopAlunoController@pedidoStatus');
