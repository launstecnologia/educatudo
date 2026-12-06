<?php

$router->get('/api/webhooks/educaconnect', 'Modulos/educaconnect/RetornoMetaController@verificar');
$router->post('/api/webhooks/educaconnect', 'Modulos/educaconnect/RetornoMetaController@receber');
$router->post('/api/webhooks/educaconnect-zapi', 'Modulos/educaconnect/RetornoQrTesteController@receber');
$router->post('/api/webhooks/educaconnect-teste', 'Modulos/educaconnect/RetornoQrTesteController@receber');
