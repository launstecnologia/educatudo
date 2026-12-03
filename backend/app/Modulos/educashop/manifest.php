<?php
/**
 * EducaShop — e-commerce escolar (produtos, estoque, carrinho, pedidos).
 * Opcional por escola. Default desligado.
 */
return [
    'chave' => 'educashop',
    'label' => 'EducaShop',
    'namespace' => 'App\\Modulos\\EducaShop',
    'grupo' => 'gestao_escolar',
    'feature_keys' => [
        'admin' => 'educashop',
        'aluno' => 'educashop',
    ],
    'master_feature_keys' => ['educashop'],
    'master_form_key' => 'geral_educashop',
    'feature_defaults' => [
        'educashop' => '0',
    ],
    'feature_gate' => true,
    'rotas' => [
        '/admin/educashop' => 'educashop',
        '/educashop' => 'educashop',
    ],
    'menu' => [
        'admin' => [
            [
                'label' => 'EducaShop',
                'path' => '/admin/educashop',
                'feature_key' => 'educashop',
            ],
        ],
        'aluno' => [
            [
                'label' => 'EducaShop',
                'path' => '/educashop',
                'feature_key' => 'educashop',
            ],
        ],
    ],
    'controllers_dir' => __DIR__ . '/Controllers',
    'views_dir' => __DIR__ . '/Views',
];
