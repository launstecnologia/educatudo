<?php

// Descadastro de campanhas: link assinado (HMAC) no rodapé e List-Unsubscribe-Post one-click (RFC 8058), sem login nem CSRF.
$router->get('/educamail/descadastro/{token}', 'Modulos/educamail/DescadastroController@exibir');
$router->post('/educamail/descadastro/{token}', 'Modulos/educamail/DescadastroController@confirmar');
