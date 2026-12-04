<?php
/**
 * Núcleo de integração bancária. Opcional por escola. Default desligado.
 * A escola escolhe o banco em /admin/finance/bancario. Sem HTTP nesta fase.
 */
return [
    'chave' => 'bancario',
    'label' => 'Integração bancária',
    'namespace' => 'App\\Modulos\\Bancario',
    'grupo' => 'gestao_escolar',
    'feature_keys' => [
        'admin' => 'bancario',
    ],
    'master_feature_keys' => ['bancario'],
    'master_form_key' => 'geral_bancario',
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
