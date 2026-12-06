<?php
/**
 * EducaConnect — atendimento escolar pelo WhatsApp. Default desligado no Master.
 */
return [
    'chave' => 'educaconnect',
    'label' => 'EducaConnect',
    'namespace' => 'App\\Modulos\\EducaConnect',
    'grupo' => 'comunicacao',
    'feature_keys' => [
        'admin' => 'educaconnect',
    ],
    'master_feature_keys' => ['educaconnect'],
    'master_form_key' => 'geral_educaconnect',
    'feature_defaults' => [
        'educaconnect' => '0',
    ],
    'feature_gate' => true,
    'rotas' => [
        '/admin/educaconnect' => 'educaconnect',
    ],
    'menu' => [
        'admin' => [
            ['label' => 'EducaConnect', 'path' => '/admin/educaconnect', 'feature_key' => 'educaconnect'],
        ],
    ],
    'controllers_dir' => __DIR__ . '/Controllers',
    'views_dir' => __DIR__ . '/Views',
];
