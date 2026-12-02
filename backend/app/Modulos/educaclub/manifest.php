<?php
/**
 * EducaClub — rede social escolar privada. Default desligado no Master.
 */
return [
    'chave' => 'educaclub',
    'label' => 'EducaClub',
    'namespace' => 'App\\Modulos\\EducaClub',
    'grupo' => 'comunicacao',
    'feature_keys' => [
        'admin' => 'educaclub',
        'professor' => 'educaclub',
        'pais' => 'educaclub',
    ],
    'master_feature_keys' => ['educaclub'],
    'master_form_key' => 'geral_educaclub',
    'feature_defaults' => [
        'educaclub' => '0',
    ],
    'feature_gate' => true,
    'rotas' => [
        '/admin/educaclub' => 'educaclub',
        '/professor/educaclub' => 'educaclub',
        '/pais/educaclub' => 'educaclub',
    ],
    'menu' => [
        'admin' => [
            ['label' => 'EducaClub', 'path' => '/admin/educaclub', 'feature_key' => 'educaclub'],
        ],
        'professor' => [
            ['label' => 'EducaClub', 'path' => '/professor/educaclub', 'feature_key' => 'educaclub'],
        ],
        'pais' => [
            ['label' => 'EducaClub', 'path' => '/pais/educaclub', 'feature_key' => 'educaclub'],
        ],
    ],
    'controllers_dir' => __DIR__ . '/Controllers',
    'views_dir' => __DIR__ . '/Views',
];
