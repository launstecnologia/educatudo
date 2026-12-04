<?php
/**
 * Webhook de baixa operacional. O UUID não autentica.
 * Sem mTLS verificado pelo proxy, o corpo é só um sinal e a confirmação sai na consulta de sandbox.
 *
 * @var \App\Core\Router $router
 */

$router->post('/api/webhooks/banking/{provedor}/{uuid}', 'Modulos/bancario/BancarioWebhookController@receber');
