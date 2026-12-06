<?php
/**
 * EducaMail — envio de e-mail da escola (OCI Email Delivery ou SMTP próprio), fila, modelos e campanhas.
 * Default desligado no Master; a escola só envia depois de configurar, testar e ativar.
 */
return [
    'chave' => 'educamail',
    'label' => 'EducaMail',
    'namespace' => 'App\\Modulos\\EducaMail',
    'grupo' => 'comunicacao',
    'feature_keys' => [
        'admin' => 'educamail',
    ],
    'master_feature_keys' => ['educamail'],
    'master_form_key' => 'geral_educamail',
    'feature_defaults' => [
        'educamail' => '0',
    ],
    'feature_gate' => true,
    'rotas' => [
        '/admin/educamail' => 'educamail',
    ],
    'menu' => [
        'admin' => [
            ['label' => 'E-mail (EducaMail)', 'path' => '/admin/educamail', 'feature_key' => 'educamail'],
        ],
    ],
    'controllers_dir' => __DIR__ . '/Controllers',
    'views_dir' => __DIR__ . '/Views',
];
