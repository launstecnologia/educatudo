<?php
/**
 * Webhook da Focus no host da escola. Sem sessão e sem CSRF.
 * A escola precisa estar com educa_fiscal ligado. Não emite nota.
 *
 * @var \App\Core\Router $router
 */

$router->post('/educa-fiscal/webhook', 'Modulos/educa-fiscal/WebhookFocusController@receber');
