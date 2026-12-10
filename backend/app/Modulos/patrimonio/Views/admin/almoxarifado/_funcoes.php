<?php
/**
 * Helpers de view do Almoxarifado. Usam os partials do design system
 * (Views/admin/_partials/ui) para manter o padrão visual do admin.
 */

use App\Modulos\Patrimonio\Services\RecursosUnidade;

require_once dirname(__DIR__, 3) . '/Services/RecursosUnidade.php';

if (!function_exists('almox_h')) {
    function almox_ui(string $partial): string
    {
        return dirname(__DIR__, 5) . '/Views/admin/_partials/ui/' . $partial . '.php';
    }

    function almox_h($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    function almox_url(string $caminho = '', array $query = []): string
    {
        $q = array_filter($query, static fn ($v) => $v !== '' && $v !== null && $v !== 0);

        return (defined('URL') ? URL : '') . '/admin/almoxarifado' . $caminho . ($q ? '?' . http_build_query($q) : '');
    }

    /** Caminho relativo da página atual (com filtros), para voltar depois do POST. */
    function almox_voltar(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $pos = strpos($uri, '/admin/');

        return $pos === false ? '/admin/almoxarifado' : substr($uri, $pos);
    }

    function almox_qtd($v): string
    {
        $n = (float) $v;

        return rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',') ?: '0';
    }

    function almox_moeda($v): string
    {
        return 'R$ ' . number_format((float) $v, 2, ',', '.');
    }

    function almox_data($v, bool $hora = false): string
    {
        $ts = $v ? strtotime((string) $v) : false;

        return $ts ? date($hora ? 'd/m/Y H:i' : 'd/m/Y', $ts) : '—';
    }

    function almox_unidade($id): string
    {
        $nome = RecursosUnidade::nome(isset($id) ? (int) $id : null);

        return $nome !== '' ? $nome : 'Sem unidade';
    }

    function almox_badge(string $variante, string $rotulo): string
    {
        ob_start();
        $ui_badge_variant = $variante;
        $ui_badge_label = $rotulo;
        include almox_ui('badge');

        return (string) ob_get_clean();
    }

    /** @param array<string,mixed> $o variant, icon, href, type, attrs, class, id */
    function almox_btn(string $rotulo, array $o = []): string
    {
        ob_start();
        $ui_btn_variant = $o['variant'] ?? 'primary';
        $ui_btn_label = $rotulo;
        $ui_btn_icon = $o['icon'] ?? '';
        $ui_btn_href = $o['href'] ?? '';
        $ui_btn_type = $o['type'] ?? 'button';
        $ui_btn_attrs = $o['attrs'] ?? '';
        $ui_btn_class = $o['class'] ?? '';
        $ui_btn_id = $o['id'] ?? '';
        include almox_ui('btn');

        return (string) ob_get_clean();
    }

    /**
     * Campo de formulário do design system.
     *
     * @param array<string,mixed> $o tipo, valor, obrigatorio, opcoes, ajuda, id, span, placeholder, attrs
     */
    function almox_campo(string $rotulo, string $nome, array $o = []): void
    {
        $ui_form_campo_label = $rotulo;
        $ui_form_campo_name = $nome;
        $ui_form_campo_tipo = $o['tipo'] ?? 'text';
        $ui_form_campo_value = (string) ($o['valor'] ?? '');
        $ui_form_campo_obrigatorio = !empty($o['obrigatorio']);
        $ui_form_campo_opcoes = $o['opcoes'] ?? [];
        $ui_form_campo_ajuda = $o['ajuda'] ?? '';
        $ui_form_campo_id = $o['id'] ?? $nome;
        $ui_form_campo_span = $o['span'] ?? 'half';
        $ui_form_campo_placeholder = $o['placeholder'] ?? '';
        $ui_form_campo_mb = '';
        $ui_form_campo_class = $o['class'] ?? '';
        $ui_form_campo_rows = $o['rows'] ?? 3;
        $extra = (string) ($o['attrs'] ?? '');
        if ($extra === '') {
            include almox_ui('form_campo');
            return;
        }
        // Atributos extras (step, min…) entram no primeiro input/select/textarea.
        ob_start();
        include almox_ui('form_campo');
        $html = (string) ob_get_clean();
        echo preg_replace('/<(input|select|textarea)\b/', '<$1 ' . $extra, $html, 1);
    }

    /** @return array<string,string> */
    function almox_opcoes(array $linhas, string $chaveRotulo, string $vazio = 'Selecione…', ?callable $rotulo = null): array
    {
        $saida = ['' => $vazio];
        foreach ($linhas as $l) {
            $saida[(string) $l['id']] = $rotulo ? $rotulo($l) : (string) $l[$chaveRotulo];
        }

        return $saida;
    }

    /** Botão "Ações" com dropdown, do design system. */
    function almox_acoes(string $id, string $itensHtml): string
    {
        if (trim($itensHtml) === '') {
            return '';
        }
        ob_start();
        $row_actions_dropdown_id = $id;
        $row_actions_dropdown_items = $itensHtml;
        include dirname(__DIR__, 5) . '/Views/admin/_partials/row_actions_dropdown.php';

        return (string) ob_get_clean();
    }

    function almox_item_menu(string $rotulo, string $icone, array $o = []): string
    {
        $cor = !empty($o['perigo']) ? 'text-red-600 hover:bg-red-50' : 'text-gray-700 hover:bg-gray-50';
        $corIcone = !empty($o['perigo']) ? 'text-red-400' : 'text-gray-400';
        $conteudo = '<i class="' . almox_h($icone) . ' ' . $corIcone . ' w-4 text-center"></i> ' . almox_h($rotulo);
        if (!empty($o['post'])) {
            return '<form method="post" action="' . almox_h($o['post']) . '"'
                . (!empty($o['confirmar']) ? ' data-almox-confirmar="' . almox_h($o['confirmar']) . '"' : '') . '>'
                . '<input type="hidden" name="_token" value="' . almox_h($o['token'] ?? '') . '">'
                . '<input type="hidden" name="_voltar" value="' . almox_h(almox_voltar()) . '">'
                . '<button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm ' . $cor . '">' . $conteudo . '</button></form>';
        }

        if (!empty($o['href'])) {
            return '<a href="' . almox_h($o['href']) . '" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm ' . $cor . '">' . $conteudo . '</a>';
        }

        return '<button type="button" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm ' . $cor . '" ' . ($o['attrs'] ?? '') . '>' . $conteudo . '</button>';
    }

    /** Número para value de input (ponto decimal, sem zeros sobrando). */
    function almox_num($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.') ?: '0';
    }

    /** Atributos do botão que abre um offcanvas de cadastro/edição. */
    function almox_abrir(string $form, string $acao, string $titulo, array $registro = []): string
    {
        return 'data-almox-abrir="' . almox_h($form) . '" data-acao="' . almox_h($acao) . '" data-titulo="' . almox_h($titulo) . '"'
            . ' data-registro="' . almox_h(json_encode($registro, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"';
    }

    function almox_vazio(int $colunas, string $mensagem, string $icone = 'fa-solid fa-inbox', string $cta = ''): string
    {
        ob_start();
        $ui_tabela_vazia_colspan = $colunas;
        $ui_tabela_vazia_icone = $icone;
        $ui_tabela_vazia_mensagem = $mensagem;
        $ui_tabela_vazia_cta_html = $cta;
        include almox_ui('tabela_vazia');

        return (string) ob_get_clean();
    }

    /** @param list<string|array{label:string,class?:string}> $colunas */
    function almox_tabela(array $colunas, string $corpo): void
    {
        $ui_tabela_colunas = $colunas;
        $ui_tabela_body = $corpo;
        include almox_ui('tabela');
    }

    function almox_th_direita(string $rotulo): array
    {
        return ['label' => $rotulo, 'class' => 'px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider'];
    }

    function almox_paginas(array $p, array $filtros = []): void
    {
        if ((int) ($p['paginas'] ?? 1) <= 1) {
            if ((int) ($p['total'] ?? 0) > 0) {
                echo '<p class="mt-3 text-sm text-gray-500">' . (int) $p['total'] . ' registro(s)</p>';
            }
            return;
        }
        $path = strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?') ?: '';
        $pag = (int) $p['pagina'];
        $link = static function (int $n) use ($path, $filtros): string {
            return almox_h($path . '?' . http_build_query(array_filter($filtros + ['page' => $n], static fn ($v) => $v !== '' && $v !== 0)));
        };
        $cls = 'px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-700 hover:bg-gray-50';
        echo '<div class="mt-4 flex items-center justify-between text-sm text-gray-600">';
        echo '<span>' . (int) $p['total'] . ' registro(s) · página ' . $pag . ' de ' . (int) $p['paginas'] . '</span><div class="flex gap-2">';
        if ($pag > 1) {
            echo '<a class="' . $cls . '" href="' . $link($pag - 1) . '">Anterior</a>';
        }
        if ($pag < (int) $p['paginas']) {
            echo '<a class="' . $cls . '" href="' . $link($pag + 1) . '">Próxima</a>';
        }
        echo '</div></div>';
    }

    /** Cartão de indicador do painel. */
    function almox_kpi(string $rotulo, string $valor, string $icone, string $tom = 'slate', string $href = ''): string
    {
        $tons = [
            'slate' => ['bg-slate-100 text-slate-600', 'text-gray-900'],
            'red' => ['bg-red-100 text-red-600', 'text-red-700'],
            'amber' => ['bg-amber-100 text-amber-600', 'text-amber-700'],
            'blue' => ['bg-blue-100 text-blue-600', 'text-gray-900'],
            'green' => ['bg-green-100 text-green-600', 'text-gray-900'],
        ];
        [$icCls, $valCls] = $tons[$tom] ?? $tons['slate'];
        $tag = $href !== '' ? 'a' : 'div';
        $hrefAttr = $href !== '' ? ' href="' . almox_h($href) . '"' : '';

        return '<' . $tag . $hrefAttr . ' class="block bg-white rounded-xl shadow-sm border border-gray-200 p-5' . ($href !== '' ? ' hover:border-gray-300 hover:shadow-md transition-all' : '') . '">'
            . '<div class="flex items-center gap-4"><div class="w-11 h-11 rounded-lg ' . $icCls . ' flex items-center justify-center flex-shrink-0"><i class="' . almox_h($icone) . '"></i></div>'
            . '<div class="min-w-0"><p class="text-xs font-medium uppercase tracking-wider text-gray-500">' . almox_h($rotulo) . '</p>'
            . '<p class="text-2xl font-bold ' . $valCls . '">' . almox_h($valor) . '</p></div></div></' . $tag . '>';
    }

    function almox_badge_movimento(string $tipo, float $qtd = 0): string
    {
        $map = [
            'entrada' => ['ativo', 'Entrada'],
            'saida' => ['info', 'Saída'],
            'transferencia' => ['neutro', 'Transferência'],
            'ajuste' => ['pendente', $qtd < 0 ? 'Ajuste (−)' : 'Ajuste (+)'],
            'baixa' => ['erro', 'Baixa'],
        ];
        [$v, $r] = $map[$tipo] ?? ['neutro', $tipo];

        return almox_badge($v, $r);
    }

    function almox_badge_requisicao(string $status): string
    {
        $map = [
            'pendente' => ['pendente', 'Pendente'],
            'aprovada' => ['info', 'Aprovada'],
            'atendida' => ['ativo', 'Atendida'],
            'rejeitada' => ['erro', 'Rejeitada'],
            'cancelada' => ['transferido', 'Cancelada'],
        ];
        [$v, $r] = $map[$status] ?? ['neutro', $status];

        return almox_badge($v, $r);
    }

    /**
     * Offcanvas com formulário POST (design system: _partials/ui/offcanvas.php).
     *
     * @param callable():void $campos imprime os campos
     * @param array<string,mixed> $o submit, max_w, form_attrs, metodo ('post' | 'get')
     */
    function almox_drawer(string $id, string $titulo, string $acao, string $token, callable $campos, array $o = []): void
    {
        $formId = $id . 'Form';
        $fn = preg_replace('/[^a-zA-Z0-9]/', '', ucwords(str_replace(['-', '_'], ' ', $id)));
        ob_start();
        ?>
        <?php $get = ($o['metodo'] ?? 'post') === 'get'; ?>
        <form id="<?= almox_h($formId) ?>" method="<?= $get ? 'get' : 'post' ?>" action="<?= almox_h($acao) ?>" class="flex flex-col flex-1 overflow-hidden" <?= $o['form_attrs'] ?? '' ?>>
            <?php if (!$get): ?>
            <input type="hidden" name="_token" value="<?= almox_h($token) ?>">
            <input type="hidden" name="_voltar" value="<?= almox_h(almox_voltar()) ?>">
            <?php endif; ?>
            <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5">
                    <?php $campos(); ?>
                </div>
            </div>
            <div class="px-6 sm:px-8 py-4 border-t border-gray-200 bg-gray-50/50 flex justify-end gap-3">
                <?= almox_btn('Cancelar', ['variant' => 'secondary', 'attrs' => 'onclick="close' . $fn . 'Drawer()"']) ?>
                <?= almox_btn((string) ($o['submit'] ?? 'Salvar'), ['type' => 'submit']) ?>
            </div>
        </form>
        <?php
        $ui_offcanvas_id = $id;
        $ui_offcanvas_titulo = $titulo;
        $ui_offcanvas_body = (string) ob_get_clean();
        $ui_offcanvas_max_w = (string) ($o['max_w'] ?? 'max-w-2xl');
        include almox_ui('offcanvas');
    }

    /** Barra de filtros (GET) no padrão das listagens. */
    function almox_filtros_abre(): void
    {
        echo '<form method="get" class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-4 flex flex-wrap items-end gap-3">';
    }

    function almox_filtros_fecha(string $limparHref): void
    {
        echo '<div class="flex gap-2 ml-auto">'
            . almox_btn('Limpar', ['variant' => 'link', 'href' => $limparHref, 'class' => 'px-3'])
            . almox_btn('Filtrar', ['variant' => 'complementar', 'type' => 'submit', 'icon' => 'fa-solid fa-filter'])
            . '</div></form>';
    }

    function almox_filtro_input(string $rotulo, string $nome, string $valor, array $o = []): void
    {
        $id = 'f_' . $nome;
        echo '<div class="' . almox_h($o['class'] ?? 'w-full sm:w-auto') . '"><label for="' . $id . '" class="block text-xs font-medium text-gray-500 mb-1">' . almox_h($rotulo) . '</label>';
        if (isset($o['opcoes'])) {
            echo '<select id="' . $id . '" name="' . almox_h($nome) . '" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">';
            foreach ($o['opcoes'] as $v => $r) {
                echo '<option value="' . almox_h($v) . '"' . ((string) $v === $valor ? ' selected' : '') . '>' . almox_h($r) . '</option>';
            }
            echo '</select>';
        } else {
            echo '<input id="' . $id . '" type="' . almox_h($o['tipo'] ?? 'text') . '" name="' . almox_h($nome) . '" value="' . almox_h($valor) . '" placeholder="' . almox_h($o['placeholder'] ?? '') . '" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">';
        }
        echo '</div>';
    }
}
