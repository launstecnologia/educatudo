<?php

$router->get('/admin/educaconnect', 'Modulos/educaconnect/AtendimentoController@index');
$router->get('/admin/educaconnect/configuracao', 'Modulos/educaconnect/AtendimentoController@configuracao');
$router->post('/admin/educaconnect/configuracao/vincular', 'Modulos/educaconnect/AtendimentoController@vincular');

$router->post('/admin/educaconnect/assumir', 'Modulos/educaconnect/AtendimentoController@assumir');
$router->post('/admin/educaconnect/enviar', 'Modulos/educaconnect/AtendimentoController@enviar');
$router->post('/admin/educaconnect/iniciar', 'Modulos/educaconnect/AtendimentoController@iniciar');
$router->post('/admin/educaconnect/configuracao/equipe', 'Modulos/educaconnect/AtendimentoController@equipe');
$router->post('/admin/educaconnect/configuracao/preferencias', 'Modulos/educaconnect/AtendimentoController@salvarPreferencias');
$router->post('/admin/educaconnect/configuracao/desconectar', 'Modulos/educaconnect/AtendimentoController@desconectar');
$router->post('/admin/educaconnect/configuracao/assinar', 'Modulos/educaconnect/AtendimentoController@assinar');
$router->post('/admin/educaconnect/configuracao/qr', 'Modulos/educaconnect/AtendimentoController@parearTeste');
$router->post('/admin/educaconnect/configuracao/zapi', 'Modulos/educaconnect/AtendimentoController@salvarZapi');
$router->post('/admin/educaconnect/configuracao/zapi/desativar', 'Modulos/educaconnect/AtendimentoController@desativarZapi');
$router->post('/admin/educaconnect/transferir', 'Modulos/educaconnect/AtendimentoController@transferir');
$router->post('/admin/educaconnect/assumir/concluir', 'Modulos/educaconnect/AtendimentoController@concluir');
$router->post('/admin/educaconnect/configuracao/cadastro', 'Modulos/educaconnect/AtendimentoController@concluirCadastro');
$router->get('/admin/educaconnect/custos', 'Modulos/educaconnect/ConsumoController@index');
$router->post('/admin/educaconnect/custos/salvar', 'Modulos/educaconnect/ConsumoController@salvar');
$router->get('/admin/educaconnect/enviar/modelos', 'Modulos/educaconnect/AtendimentoController@modelos');
$router->post('/admin/educaconnect/enviar/modelos', 'Modulos/educaconnect/AtendimentoController@modelos');
$router->post('/admin/educaconnect/configuracao/contato', 'Modulos/educaconnect/AtendimentoController@contato');
$router->post('/admin/educaconnect/enviar/anexo', 'Modulos/educaconnect/AnexoController@enviar');
$router->get('/admin/educaconnect/anexo', 'Modulos/educaconnect/AnexoController@baixar');
$router->get('/admin/educaconnect/tempo-real', 'Modulos/educaconnect/AtendimentoController@tempoReal');
$router->get('/admin/educaconnect/sincronizar', 'Modulos/educaconnect/AtendimentoController@sincronizar');
$router->post('/admin/educaconnect/nota', 'Modulos/educaconnect/AtendimentoController@nota');
$router->post('/admin/educaconnect/ler', 'Modulos/educaconnect/AtendimentoController@ler');
