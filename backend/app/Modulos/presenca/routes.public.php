<?php
/**
 * Webhook de catraca/reconhecimento, sem sessão.
 *
 * @var Router $router
 */

$router->post('/api/webhooks/presenca', 'Modulos/presenca/PresencaWebhookController@receber');
$router->post('/api/webhooks/presenca/{provedor}', 'Modulos/presenca/PresencaWebhookController@receber');
$router->get('/api/webhooks/presenca/alunos', 'Modulos/presenca/PresencaWebhookController@alunos');
$router->get('/api/webhooks/presenca/turmas', 'Modulos/presenca/PresencaWebhookController@turmas');
$router->get('/api/webhooks/presenca/responsaveis', 'Modulos/presenca/PresencaWebhookController@responsaveis');
$router->get('/api/webhooks/presenca/{provedor}/alunos', 'Modulos/presenca/PresencaWebhookController@alunos');
$router->get('/api/webhooks/presenca/{provedor}/turmas', 'Modulos/presenca/PresencaWebhookController@turmas');
$router->get('/api/webhooks/presenca/{provedor}/responsaveis', 'Modulos/presenca/PresencaWebhookController@responsaveis');
