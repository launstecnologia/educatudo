<?php
/**
 * Rotas do módulo App Educa — admin da escola.
 * Carregado dentro dos blocos Auth + CSRF (config/routes.php).
 *
 * @var Router $router
 */

$ctl = 'Modulos/app-educa/AppEducaAdminController';
$base = '/admin/configuracoes/aplicativos/app-educa';

$router->get($base, $ctl . '@index');
$router->post($base . '/habilitar', $ctl . '@habilitar');
$router->post($base . '/codigo/gerar', $ctl . '@gerarCodigo');

$router->get($base . '/identidade', $ctl . '@identidade');
$router->post($base . '/identidade', $ctl . '@salvarIdentidade');

$router->get($base . '/funcionalidades', $ctl . '@funcionalidades');
$router->post($base . '/funcionalidades', $ctl . '@salvarFuncionalidades');

$router->get($base . '/convites', $ctl . '@convites');
$router->post($base . '/convites', $ctl . '@criarConvite');
$router->get($base . '/convites/responsaveis', $ctl . '@buscarResponsaveis');
$router->post($base . '/convites/{id}/revogar', $ctl . '@revogarConvite');

$router->get($base . '/vinculos', $ctl . '@vinculos');
$router->post($base . '/vinculos/{id}/revogar', $ctl . '@revogarVinculo');
$router->post($base . '/vinculos/{id}/bloquear', $ctl . '@bloquearVinculo');
$router->post($base . '/vinculos/{id}/desbloquear', $ctl . '@desbloquearVinculo');
