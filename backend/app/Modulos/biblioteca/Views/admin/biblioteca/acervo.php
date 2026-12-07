<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Acervo';
$page_header_subtitle = 'Obras bibliográficas. A exclusão é lógica quando há histórico.';
$page_header_icon = 'fa-solid fa-book-open';
$page_header_actions = '<a href="' . biblioteca_h($base . '/admin/biblioteca/acervo/nova') . '" class="btn-primary-custom px-4 py-2 rounded-lg text-sm">Nova obra</a>';
include __DIR__ . '/_cabecalho.php';
?>
<?php $filtros['visual'] = ($_GET['visual'] ?? '') === 'lista' ? 'lista' : 'capas'; ?>
<nav aria-label="Visualização do acervo" class="mb-3 flex gap-2">
    <?php foreach (['capas' => 'Com capas', 'lista' => 'Só lista'] as $modo => $rotulo):
        $atual = $modo === $filtros['visual'];
        $consulta = array_merge($filtros, ['visual' => $modo, 'page' => $pagination['page'] ?? 1]); ?>
        <a href="?<?= biblioteca_h(http_build_query($consulta)) ?>" aria-current="<?= $atual ? 'true' : 'false' ?>"
           class="rounded-lg px-3 py-2 text-sm <?= $atual ? 'bg-primary text-white' : 'bg-white border' ?>"><?= $rotulo ?></a>
    <?php endforeach; ?>
</nav>
<form method="get" class="bg-white rounded-xl shadow-sm p-4 mb-4 grid grid-cols-1 md:grid-cols-4 gap-3">
    <input type="hidden" name="visual" value="<?= $filtros['visual'] ?>">
    <input name="q" value="<?= biblioteca_h($filtros['q'] ?? '') ?>" placeholder="Título, autor, ISBN ou tombo" class="md:col-span-2 w-full px-4 py-2 border border-gray-300 rounded-lg">
    <?php if (!empty($usa_classificacao)): ?>
        <select name="classificacao_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
            <option value="">Todas as classificações</option>
            <?php foreach ($classificacoes as $classificacao):
                $rotulo = \App\Modulos\Biblioteca\Services\BibliotecaClassificacaoLista::rotulo($classificacao);
                if ((int) ($classificacao['ativo'] ?? 1) !== 1) {
                    $rotulo .= ' (inativa)';
                } ?>
                <option value="<?= (int) $classificacao['id'] ?>" <?= (int) ($filtros['classificacao_id'] ?? 0) === (int) $classificacao['id'] ? 'selected' : '' ?>><?= biblioteca_h($rotulo) ?></option>
            <?php endforeach; ?>
        </select>
    <?php else: ?>
        <select name="categoria_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
            <option value="">Todas as categorias</option>
            <?php foreach ($categorias as $categoria): ?>
                <option value="<?= (int) $categoria['id'] ?>" <?= (int) ($filtros['categoria_id'] ?? 0) === (int) $categoria['id'] ? 'selected' : '' ?>><?= biblioteca_h($categoria['nome']) ?></option>
            <?php endforeach; ?>
        </select>
    <?php endif; ?>
    <button class="btn-primary-custom rounded-lg px-4 py-2" type="submit">Filtrar</button>
</form>
<div class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500">
            <tr>
                <th class="px-4 py-3">Título</th>
                <th class="px-4 py-3">Autores</th>
                <th class="px-4 py-3">ISBN</th>
                <th class="px-4 py-3"><?= !empty($usa_classificacao) ? 'Classificação' : 'Categoria' ?></th>
                <th class="px-4 py-3">Exemplares</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($obras)): ?>
            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">Nenhuma obra encontrada.</td></tr>
        <?php else: foreach ($obras as $obra): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3"><a class="flex items-center gap-3 text-accent font-medium" href="<?= biblioteca_h($base . '/admin/biblioteca/acervo/' . (int) $obra['id']) ?>">
                    <?= $filtros['visual'] === 'capas' ? biblioteca_miniatura($obra) : '' ?>
                    <?= biblioteca_h($obra['titulo']) ?>
                </a></td>
                <td class="px-4 py-3"><?= biblioteca_h($obra['autores']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($obra['isbn']) ?></td>
                <td class="px-4 py-3"><?php if (!empty($usa_classificacao)):
                    $rotulo = \App\Modulos\Biblioteca\Services\BibliotecaClassificacaoLista::rotulo($obra);
                    if ($rotulo !== '' && (int) ($obra['classificacao_ativa'] ?? 1) !== 1) {
                        $rotulo .= ' (inativa)';
                    }
                    if ($rotulo === '') {
                        echo '—';
                    } else {
                        echo biblioteca_cor_bolinha((string) ($obra['classificacao_cor_hex'] ?? ''), (string) ($obra['classificacao_cor_nome'] ?? ''));
                        echo ' ' . biblioteca_h($rotulo);
                    }
                else: ?>
                    <?= biblioteca_h($obra['categoria_nome']) ?>
                <?php endif; ?></td>
                <td class="px-4 py-3"><?= (int) $obra['disponiveis'] ?>/<?= (int) $obra['exemplares'] ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
<?php biblioteca_paginas($pagination, array_filter($filtros)); ?>
