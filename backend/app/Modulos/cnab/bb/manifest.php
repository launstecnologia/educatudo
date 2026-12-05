<?php
/**
 * Remessa e Retorno CNAB 240 — Banco do Brasil (001).
 * Nativo do Financeiro: sem feature flag própria no Master.
 * Spec: SPEC_Remessa_Retorno_CNAB_BB.md
 */
return [
    'chave' => 'cnab-bb',
    'label' => 'Remessa e Retorno (BB)',
    'namespace' => 'App\\Modulos\\Cnab\\Bb',
    'grupo' => 'gestao_escolar',
    'feature_keys' => [],
    'master_feature_keys' => [],
    'master_form_key' => '',
    'feature_gate' => false,
    'rotas' => [
        '/admin/finance/cnab' => null,
    ],
    'menu' => [
        'admin' => [
            [
                'label' => 'Remessa e Retorno',
                'path' => '/admin/finance/cnab',
                'feature_key' => null,
            ],
        ],
    ],
    'controllers_dir' => __DIR__ . '/Controllers',
    'views_dir' => __DIR__ . '/Views',
];
