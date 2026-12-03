<?php
/**
 * Biblioteca escolar: acervo, circulação, reservas e inventário.
 * Opcional por escola. Default ligado.
 */
return [
    'chave' => 'biblioteca',
    'label' => 'Biblioteca',
    'namespace' => 'App\\Modulos\\Biblioteca',
    'grupo' => 'gestao_escolar',
    'feature_keys' => [
        'admin' => 'biblioteca',
        'professor' => 'biblioteca',
        'aluno' => 'biblioteca',
    ],
    'master_feature_keys' => ['biblioteca'],
    'master_form_key' => 'geral_biblioteca',
    'feature_defaults' => [
        'biblioteca' => '1',
    ],
    'feature_gate' => true,
    'rotas' => [
        '/admin/biblioteca' => 'biblioteca',
        '/professor/biblioteca' => 'biblioteca',
        '/biblioteca' => 'biblioteca',
    ],
    'menu' => [
        'admin' => [
            [
                'label' => 'Biblioteca',
                'path' => '/admin/biblioteca',
                'feature_key' => 'biblioteca',
            ],
        ],
        'professor' => [
            [
                'label' => 'Biblioteca',
                'path' => '/professor/biblioteca',
                'feature_key' => 'biblioteca',
            ],
        ],
        'aluno' => [
            [
                'label' => 'Biblioteca',
                'path' => '/biblioteca',
                'feature_key' => 'biblioteca',
            ],
        ],
    ],
    'controllers_dir' => __DIR__ . '/Controllers',
    'views_dir' => __DIR__ . '/Views',
];
