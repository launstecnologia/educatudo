<?php
/**
 * Captação, contrato e webhook ZapSign, sem sessão de admin.
 *
 * @var Router $router
 */

$router->get('/matricula/interesse', 'Modulos/matricula/MatriculaPublicoController@captacaoForm');
$router->post('/matricula/interesse', 'Modulos/matricula/MatriculaPublicoController@captacaoStore');
$router->get('/matricula/contrato/{token}', 'Modulos/matricula/MatriculaPublicoController@verContrato');
$router->post('/matricula/contrato/{token}/dados', 'Modulos/matricula/MatriculaPublicoController@confirmarDados');
$router->post('/matricula/contrato/{token}/assinar', 'Modulos/matricula/MatriculaPublicoController@assinar');
$router->get('/matricula/contrato/{token}/pdf', 'Modulos/matricula/MatriculaPublicoController@downloadPdf');
// Esteira: portal da família e assinatura interna com código por e-mail.
$router->get('/matricula/f/{token}', 'Modulos/matricula/MatriculaFamiliaPublicoController@portal');
$router->get('/matricula/f/{token}/ficha', 'Modulos/matricula/MatriculaFamiliaPublicoController@fichaForm');
$router->post('/matricula/f/{token}/ficha', 'Modulos/matricula/MatriculaFamiliaPublicoController@fichaSalvar');
$router->post('/matricula/f/{token}/documentos', 'Modulos/matricula/MatriculaFamiliaPublicoController@documentos');
$router->post('/matricula/f/{token}/pendencias/{pendenciaId}', 'Modulos/matricula/MatriculaFamiliaPublicoController@responderPendencia');
$router->post('/matricula/f/{token}/enviar', 'Modulos/matricula/MatriculaFamiliaPublicoController@enviar');
$router->get('/matricula/assinar/{token}', 'Modulos/matricula/MatriculaAssinaturaPublicoController@ver');
$router->get('/matricula/assinar/{token}/documento', 'Modulos/matricula/MatriculaAssinaturaPublicoController@documento');
$router->get('/matricula/assinar/{token}/manifesto', 'Modulos/matricula/MatriculaAssinaturaPublicoController@manifesto');
$router->get('/matricula/assinar/{token}/codigo', 'Modulos/matricula/MatriculaAssinaturaPublicoController@codigoForm');
$router->post('/matricula/assinar/{token}/codigo', 'Modulos/matricula/MatriculaAssinaturaPublicoController@enviarCodigo');
$router->post('/matricula/assinar/{token}/confirmar', 'Modulos/matricula/MatriculaAssinaturaPublicoController@confirmar');
$router->post('/webhooks/zapsign/{tenant_slug}', 'Modulos/matricula/ZapSignWebhookController@handle');
$router->post('/webhooks/zapsign', 'Modulos/matricula/ZapSignWebhookController@handle');
