<?php
/**
 * Educa Fiscal — documentos fiscais via Focus NFe.
 * Sem card próprio no Master. Liga e desliga junto com o Financeiro.
 */
return [
    'chave' => 'educa-fiscal',
    'label' => 'Educa Fiscal',
    'namespace' => 'App\\Modulos\\EducaFiscal',
    'grupo' => 'gestao_escolar',
    'feature_keys' => [
        'admin' => 'educa_fiscal',
    ],
    'master_feature_keys' => [],
    'master_form_key' => '',
    'feature_defaults' => [
        'educa_fiscal' => '0',
    ],
    'feature_gate' => true,
    'rotas' => [
        '/admin/educa-fiscal' => 'educa_fiscal',
    ],
    'menu' => [
        'admin' => [
            [
                'label' => 'Educa Fiscal',
                'path' => '/admin/educa-fiscal',
                'feature_key' => 'educa_fiscal',
            ],
        ],
        'pais' => [
            [
                'label' => 'Notas fiscais',
                'path' => '/pais/filhos/{id}/educa-fiscal',
                'feature_key' => 'educa_fiscal',
            ],
        ],
    ],
    'controllers_dir' => __DIR__ . '/Controllers',
    'views_dir' => __DIR__ . '/Views',
];
