<?php
$router->get('/captura-biblioteca/{token}', 'Modulos/biblioteca/CapturaBibliotecaController@abrir');
$router->post('/captura-biblioteca/{token}', 'Modulos/biblioteca/CapturaBibliotecaController@enviar');
