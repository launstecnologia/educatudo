<?php
/**
 * Núcleo de integração bancária.
 * Sem card próprio no Master — entra no toggle único "Financeiro".
 */
return [
    'chave' => 'bancario',
    'label' => 'Integração bancária',
    'namespace' => 'App\\Modulos\\Bancario',
    'grupo' => 'gestao_escolar',
    'feature_keys' => [
        'admin' => 'bancario',
    ],
    'master_feature_keys' => [],
    'master_form_key' => '',
    'feature_defaults' => [
        'bancario' => '0',
    ],
    'feature_gate' => true,
    'rotas' => [
        '/admin/finance/bancario' => 'bancario',
    ],
    'controllers_dir' => __DIR__ . '/Controllers',
    'views_dir' => __DIR__ . '/Views',
];
