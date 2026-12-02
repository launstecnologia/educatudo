<?php
$hub_title = 'Financeiro';
$hub_subtitle = 'Contratos, cobranças, fluxo de caixa e relatórios da escola.';
$hub_cards = [
    // Ordem alinhada ao menu: visão → cadastro → operação → acompanhamento → config.
    // Temporário: Balanço Patrimonial, DFC, DLPA, DMPL, DRE e Fluxo de Caixa ocultos do hub.
    [
        'href' => URL . '/admin/finance',
        'title' => 'Dashboard',
        'description' => 'Visão geral de contratos, cobranças e inadimplência.',
        'icon' => 'fa-solid fa-gauge-high',
    ],
    [
        'href' => URL . '/admin/finance/plans',
        'title' => 'Planos educacionais',
        'description' => 'Configure planos, valores e tabela de preços.',
        'icon' => 'fa-solid fa-layer-group',
    ],
    [
        'href' => URL . '/admin/finance/discount-rules',
        'title' => 'Descontos',
        'description' => 'Regras e concessões de desconto nos contratos.',
        'icon' => 'fa-solid fa-percent',
    ],
    [
        'href' => URL . '/admin/finance/contracts',
        'title' => 'Contratos',
        'description' => 'Cadastre e gerencie os contratos de mensalidade.',
        'icon' => 'fa-solid fa-file-contract',
    ],
    [
        'href' => URL . '/admin/finance/charges',
        'title' => 'Cobrança',
        'description' => 'Gere cobranças pontuais fora do contrato mensal.',
        'icon' => 'fa-solid fa-bolt',
    ],
    [
        'href' => URL . '/admin/finance/charges/batch',
        'title' => 'Nova em Lote',
        'description' => 'Crie cobranças em lote para vários alunos.',
        'icon' => 'fa-solid fa-layer-group',
    ],
    [
        'href' => URL . '/admin/finance/bills',
        'title' => 'Contas a Pagar',
        'description' => 'Controle despesas e contas a pagar da escola.',
        'icon' => 'fa-solid fa-file-invoice-dollar',
    ],
    [
        'href' => URL . '/admin/finance/report/inadimplencia',
        'title' => 'Inadimplência',
        'description' => 'Alunos e contratos com mensalidades em atraso.',
        'icon' => 'fa-solid fa-chart-line',
    ],
    [
        'href' => URL . '/admin/finance/settings',
        'title' => 'Configurações',
        'description' => 'Parâmetros e integração do módulo financeiro.',
        'icon' => 'fa-solid fa-sliders',
    ],
];
include \App\Core\ViewPaths::adminPartial('hub_modulos.php');
