<?php
/**
 * Helpers de view do Patrimônio. Reaproveita os do Almoxarifado (mesmo padrão
 * de UI) e acrescenta os rótulos e links próprios dos bens.
 */

use App\Modulos\Patrimonio\Models\PatrimonioModel;

require_once dirname(__DIR__) . '/almoxarifado/_funcoes.php';
require_once dirname(__DIR__, 3) . '/Models/PatrimonioModel.php';

if (!function_exists('patri_url')) {
    function patri_url(string $caminho = '', array $query = []): string
    {
        $q = array_filter($query, static fn ($v) => $v !== '' && $v !== null && $v !== 0);

        return (defined('URL') ? URL : '') . '/admin/patrimonio' . $caminho . ($q ? '?' . http_build_query($q) : '');
    }

    function patri_badge_status(string $status): string
    {
        $map = [
            'ativo' => 'ativo',
            'emprestado' => 'info',
            'manutencao' => 'pendente',
            'nao_localizado' => 'erro',
            'baixado' => 'transferido',
        ];

        return almox_badge($map[$status] ?? 'neutro', PatrimonioModel::STATUS_BEM[$status] ?? $status);
    }

    function patri_badge_movimento(string $tipo): string
    {
        $map = [
            'transferencia' => 'neutro',
            'emprestimo' => 'info',
            'devolucao' => 'ativo',
            'manutencao_envio' => 'pendente',
            'manutencao_retorno' => 'ativo',
            'inventario' => 'rascunho',
            'baixa' => 'erro',
        ];

        return almox_badge($map[$tipo] ?? 'neutro', PatrimonioModel::TIPOS_MOVIMENTO[$tipo] ?? $tipo);
    }

    function patri_badge_conferencia(?string $status): string
    {
        if ($status === null || $status === '') {
            return almox_badge('neutro', 'Pendente');
        }
        $map = ['ok' => 'ativo', 'local_errado' => 'pendente', 'avariado' => 'pendente', 'sem_plaqueta' => 'pendente', 'nao_localizado' => 'erro'];

        return almox_badge($map[$status] ?? 'neutro', PatrimonioModel::STATUS_CONFERENCIA[$status] ?? $status);
    }

    /** "Sala 3 · Bloco A" */
    function patri_local(array $b): string
    {
        $nome = (string) ($b['ambiente_nome'] ?? '');
        if ($nome === '') {
            return 'Sem ambiente';
        }

        return $nome . (!empty($b['ambiente_bloco']) ? ' · ' . $b['ambiente_bloco'] : '');
    }

    /** Dados do bem para preencher o offcanvas de movimentação. */
    function patri_registro_movimento(array $b, string $tipo): string
    {
        return almox_abrir('movimentoForm', patri_url('/movimentacoes'), PatrimonioModel::TIPOS_MOVIMENTO[$tipo] . ' — ' . $b['numero_patrimonio'], [
            'asset_id' => (int) $b['id'],
            'tipo' => $tipo,
            'bem_rotulo' => $b['numero_patrimonio'] . ' — ' . $b['descricao'],
            'local_atual' => patri_local($b) . (!empty($b['responsavel_nome']) ? ' · ' . $b['responsavel_nome'] : ''),
        ]);
    }

    /** Itens do menu "Ações" de movimentação, conforme a situação do bem. */
    function patri_menu_movimentos(array $b): string
    {
        $icones = [
            'transferencia' => 'fa-solid fa-right-left',
            'emprestimo' => 'fa-solid fa-hand-holding',
            'devolucao' => 'fa-solid fa-rotate-left',
            'manutencao_envio' => 'fa-solid fa-screwdriver-wrench',
            'manutencao_retorno' => 'fa-solid fa-circle-check',
        ];
        $html = '';
        foreach ($icones as $tipo => $icone) {
            if (in_array($b['status'], PatrimonioModel::ORIGEM_PERMITIDA[$tipo], true)) {
                $html .= almox_item_menu(PatrimonioModel::TIPOS_MOVIMENTO[$tipo], $icone, ['attrs' => patri_registro_movimento($b, $tipo)]);
            }
        }
        if (in_array($b['status'], PatrimonioModel::ORIGEM_PERMITIDA['baixa'], true)) {
            $html .= '<div class="border-t border-gray-100 my-1"></div>'
                . almox_item_menu('Dar baixa', 'fa-solid fa-box-archive', ['attrs' => patri_registro_movimento($b, 'baixa'), 'perigo' => true]);
        }

        return $html;
    }
}
