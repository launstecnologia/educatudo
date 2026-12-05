<?php
/**
 * Manifest do módulo App Educa (aplicativo multiescola dos responsáveis).
 *
 * Sem feature_gate por rota: a habilitação é por escola e mora no MASTER
 * (app_educa_escolas_config: master autoriza E escola habilita), não em config_layout.
 * O controller bloqueia a escola que o master ainda não autorizou.
 */
return [
    'chave' => 'app_educa',
    'label' => 'App Educa',
    'namespace' => 'App\\Modulos\\AppEduca',
    'feature_gate' => false,
    'feature_keys' => [],
    'master_feature_keys' => [],
    'master_form_key' => '',
    'rotas' => [],
    'controllers_dir' => __DIR__ . '/Controllers',
    'views_dir' => __DIR__ . '/Views',
];
