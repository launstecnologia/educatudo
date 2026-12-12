<?php
/**
 * Nav do professor a partir da montagem livre (árvore em config_layout).
 * Variáveis do layout: $current_page, $user, URL, $csp_nonce_attr.
 */
use App\Dominio\Escola\Services\MontagemMenuProfessorService;

$menuArvore = MontagemMenuProfessorService::arvoreParaRender(false);
$uriAtual = (string) ($_SERVER['REQUEST_URI'] ?? '');
$paginaAtual = (string) ($current_page ?? '');

$ehAtivo = static function (array $meta) use ($paginaAtual, $uriAtual): bool {
    $active = $meta['active'] ?? null;
    if (is_string($active) && $active !== '' && $paginaAtual === $active) {
        return true;
    }
    if (is_array($active)) {
        foreach ($active as $a) {
            if ($paginaAtual === (string) $a) {
                return true;
            }
        }
    }
    $href = (string) ($meta['href'] ?? '');
    if ($href === '' || $href[0] !== '/') {
        return false;
    }
    $path = parse_url($href, PHP_URL_PATH);
    if (!is_string($path) || $path === '' || $path === '/') {
        return false;
    }

    return strpos($uriAtual, $path) !== false;
};

$renderLink = static function (array $meta, bool $submenu) use ($ehAtivo): void {
    if (($meta['partial'] ?? '') === 'biblioteca_portal') {
        include __DIR__ . '/biblioteca_portal.php';

        return;
    }

    $nome = (string) ($meta['nome_exibir'] ?? $meta['nome'] ?? '');
    $hrefRaw = (string) ($meta['href'] ?? '#');
    $icone = (string) ($meta['icone'] ?? 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1');
    $origem = (string) ($meta['origem'] ?? 'nativo');
    $novaGuia = !empty($meta['nova_guia']);
    $iconeImg = (string) ($meta['icone_img'] ?? '');
    $ativo = $ehAtivo($meta);

    if ($origem === 'link_custom') {
        if (preg_match('#^https?://#i', $hrefRaw)) {
            $href = $hrefRaw;
        } elseif ($hrefRaw !== '' && $hrefRaw[0] === '/') {
            $href = URL . $hrefRaw;
        } else {
            $href = '#';
        }
    } elseif ($origem === 'app_externo') {
        $href = URL . (strpos($hrefRaw, '/') === 0 ? $hrefRaw : '/' . ltrim($hrefRaw, '/'));
        if ($origem === 'app_externo' && ($meta['app_id'] ?? '') === 'educaprof') {
            $novaGuia = true;
        }
    } elseif ($hrefRaw !== '' && $hrefRaw[0] === '/') {
        $href = URL . $hrefRaw;
    } else {
        $href = '#';
    }

    $pad = $submenu ? 'px-4 py-2' : 'px-4 py-3';
    $round = $submenu ? 'rounded-lg' : 'rounded-xl hover:scale-105';
    $txt = $submenu ? 'text-sm' : '';
    $svgSize = $submenu ? 'w-4 h-4' : 'w-5 h-5';
    $cls = $ativo
        ? "flex items-center {$pad} text-white bg-white/20 {$round} transition-all duration-200"
        : "flex items-center {$pad} text-purple-100 hover:bg-white/20 hover:text-white {$round} transition-all duration-200";

    $target = $novaGuia ? ' target="_blank" rel="noopener noreferrer"' : '';
    echo '<a href="' . htmlspecialchars($href) . '"' . $target . ' class="' . $cls . '">';
    if ($iconeImg !== '') {
        $src = (strpos($iconeImg, 'http') === 0 || strpos($iconeImg, '//') === 0)
            ? $iconeImg
            : URL . $iconeImg;
        echo '<img src="' . htmlspecialchars($src) . '" alt="" class="mr-3 h-5 w-5 shrink-0 object-contain" width="20" height="20">';
    } else {
        echo '<svg class="' . $svgSize . ' mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">';
        echo '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="' . htmlspecialchars($icone) . '"></path>';
        echo '</svg>';
    }
    echo '<span class="sidebar-text ' . $txt . '">' . htmlspecialchars($nome) . '</span>';
    echo '</a>';
};

foreach ($menuArvore as $item) {
    if (($item['tipo'] ?? '') === 'grupo') {
        $grupoId = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) ($item['chave'] ?? 'grupo'))) ?: 'grupo';
        $nomeGrupo = (string) ($item['nome_exibir'] ?? 'Menu');
        $filhos = $item['filhos'] ?? [];
        if (!is_array($filhos) || $filhos === []) {
            continue;
        }
        ?>
        <div class="menu-group" data-menu-chave="<?= htmlspecialchars((string) ($item['chave'] ?? '')) ?>">
            <button type="button" data-csp-click="toggleMenuGroup" data-csp-arg="<?= htmlspecialchars($grupoId) ?>"
                    class="w-full flex items-center justify-between px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
                <div class="flex items-center">
                    <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path>
                    </svg>
                    <span class="sidebar-text"><?= htmlspecialchars($nomeGrupo) ?></span>
                </div>
                <svg id="<?= htmlspecialchars($grupoId) ?>-arrow" class="w-5 h-5 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
            </button>
            <div id="<?= htmlspecialchars($grupoId) ?>-submenu" class="hidden ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
                <?php foreach ($filhos as $filho) {
                    $renderLink($filho, true);
                } ?>
            </div>
        </div>
        <?php
        continue;
    }

    $renderLink($item, false);
}
?>
<!-- Logout -->
<a href="<?= URL ?>/logout?portal=professor" class="flex items-center px-4 py-3 text-red-200 hover:bg-red-500/20 hover:text-red-100 rounded-xl transition-all duration-200 hover:scale-105 mt-4">
    <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
    </svg>
    <span class="sidebar-text">Sair</span>
</a>
