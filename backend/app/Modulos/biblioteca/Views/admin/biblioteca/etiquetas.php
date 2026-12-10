<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Etiquetas';
$page_header_subtitle = 'Imprima em tamanho real (100%), sem ajustar à página.';
$page_header_icon = 'fa-solid fa-tags';
include __DIR__ . '/_cabecalho.php';
$abaAtual = (string) ($aba ?? 'fila');
$posicaoAtual = (int) ($posicao ?? 1);
$marcados = array_fill_keys($selecionados ?? [], true);
$queryPdf = http_build_query([
    'exemplares' => implode(',', array_map('intval', $selecionados ?? [])),
    'posicao' => $posicaoAtual,
]);
?>
<?php
$semCor = [];
foreach ($itens ?? [] as $item) {
    $motivo = \App\Modulos\Biblioteca\Services\BibliotecaEtiquetaFolha::motivoSemCor($item);
    if ($motivo !== '') {
        $semCor[$motivo] = ($semCor[$motivo] ?? 0) + 1;
    }
}
?>
<?php if (empty($pronta)): ?>
    <div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">A fila de etiquetas ainda não está no banco. Rode as migrations da biblioteca no Master.</div>
<?php endif; ?>
<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <?php foreach (['fila' => 'Fila de impressão', 'todos' => 'Todos os exemplares', 'periodo' => 'Por período', 'tombo' => 'Por tombo', 'obra' => 'Por obra'] as $chave => $rotulo): ?>
        <a class="rounded-full px-3 py-1 <?= $abaAtual === $chave ? 'bg-primary text-white' : 'bg-white border' ?>" href="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas?aba=' . $chave) ?>"><?= biblioteca_h($rotulo) ?></a>
    <?php endforeach; ?>
</div>
<?php if (!in_array($abaAtual, ['fila', 'todos'], true)): ?>
<form method="get" class="bg-white rounded-xl shadow-sm p-4 mb-4 grid grid-cols-1 md:grid-cols-4 gap-3">
    <input type="hidden" name="aba" value="<?= biblioteca_h($abaAtual) ?>">
    <?php if ($abaAtual === 'periodo'): ?>
        <input type="date" name="inicio" value="<?= biblioteca_h($filtros['inicio'] ?? '') ?>" class="px-3 py-2 border border-gray-300 rounded-lg">
        <input type="date" name="fim" value="<?= biblioteca_h($filtros['fim'] ?? '') ?>" class="px-3 py-2 border border-gray-300 rounded-lg">
    <?php elseif ($abaAtual === 'tombo'): ?>
        <input name="de" value="<?= biblioteca_h($filtros['de'] ?? '') ?>" placeholder="Tombo inicial" class="px-3 py-2 border border-gray-300 rounded-lg">
        <input name="ate" value="<?= biblioteca_h($filtros['ate'] ?? '') ?>" placeholder="Tombo final" class="px-3 py-2 border border-gray-300 rounded-lg">
    <?php elseif ($abaAtual === 'obra'): ?>
        <input name="obra" value="<?= biblioteca_h($filtros['obra'] ?? '') ?>" placeholder="Título da obra" class="md:col-span-2 px-3 py-2 border border-gray-300 rounded-lg">
    <?php endif; ?>
        <button class="btn-primary-custom rounded-lg px-4 py-2" type="submit">Buscar</button>
</form>
<?php endif; ?>
<form method="get" action="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas/pdf') ?>" target="_blank" class="bg-white rounded-xl shadow-lg p-6 w-full" id="etiquetas-selecao">
    <?php if (!empty($itens) && empty($faixa_ligada)): ?>
        <div class="mb-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
            A faixa de cor está desligada em <a class="underline" href="<?= biblioteca_h($base . '/admin/biblioteca/configuracoes/etiqueta') ?>">Configurações → Etiqueta</a>. Nenhuma etiqueta sai com cor.
        </div>
    <?php elseif ($semCor !== []): ?>
        <div class="mb-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <p class="font-medium"><?= array_sum($semCor) ?> de <?= count($itens) ?> exemplar(es) desta lista vão sair sem faixa de cor:</p>
            <ul class="mt-1 list-disc pl-5">
                <?php foreach ($semCor as $motivo => $quantos): ?>
                    <li><?= biblioteca_h($motivo) ?>: <?= (int) $quantos ?></li>
                <?php endforeach; ?>
            </ul>
            <p class="mt-1">Escolha a Classificação ou preencha o CDD na obra. As cores e as faixas de CDD ficam na aba <a class="underline" href="<?= biblioteca_h($base . '/admin/biblioteca/classificacoes') ?>">Classificação</a>.</p>
        </div>
    <?php endif; ?>
    <?php if (!empty($itens)): ?>
    <div class="mb-3 flex flex-wrap items-center gap-3 text-sm">
        <button type="button" data-marcar="todos" class="rounded-lg border px-3 py-1.5">Selecionar todos (<?= count($itens) ?>)</button>
        <button type="button" data-marcar="nenhum" class="rounded-lg border px-3 py-1.5">Limpar seleção</button>
        <span data-contagem class="text-gray-600"></span>
        <?php if (count($itens) >= \App\Modulos\Biblioteca\Services\BibliotecaEtiquetaService::LIMITE): ?>
            <span class="text-amber-700">Mostrando os primeiros <?= \App\Modulos\Biblioteca\Services\BibliotecaEtiquetaService::LIMITE ?>. Use as abas para filtrar o resto.</span>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="overflow-x-auto mb-4">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-500"><tr>
                <th class="px-4 py-3"><input type="checkbox" data-marcar-todos aria-label="Selecionar todos os exemplares"></th>
                <th class="px-4 py-3">Tombo</th><th class="px-4 py-3">Exemplar</th><th class="px-4 py-3">Obra</th><th class="px-4 py-3">Cor</th><th class="px-4 py-3" title="Quantas etiquetas imprimir deste exemplar">Qtd</th>
            </tr></thead>
            <tbody>
            <?php if (empty($itens)): ?>
                <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Nenhum exemplar nesta lista.</td></tr>
            <?php else: foreach ($itens as $item): ?>
                <tr class="border-t border-gray-100">
                    <td class="px-4 py-3"><input data-ex type="checkbox" name="exemplares[]" value="<?= (int) $item['id'] ?>" <?= isset($marcados[(int) $item['id']]) ? 'checked' : '' ?>></td>
                    <td class="px-4 py-3"><?= biblioteca_h($item['tombo']) ?></td>
                    <td class="px-4 py-3"><?= !empty($item['numero_exemplar']) ? 'EX:' . (int) $item['numero_exemplar'] : '—' ?></td>
                    <td class="px-4 py-3"><?= biblioteca_h($item['titulo']) ?></td>
                    <td class="px-4 py-3">
                        <?php $corItem = \App\Modulos\Biblioteca\Services\BibliotecaEtiquetaFolha::cor($item); ?>
                        <?php if ($corItem !== ''): ?>
                            <span class="inline-flex items-center gap-2"><?= biblioteca_cor_bolinha($corItem, (string) ($item['classificacao_cor_nome'] ?? '')) ?><?= biblioteca_h((string) ($item['classificacao_cor_nome'] ?? $corItem)) ?></span>
                        <?php else: ?>
                            <span class="text-amber-700" title="<?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaEtiquetaFolha::motivoSemCor($item)) ?>">Sem cor</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3"><input data-qtd type="number" name="qtd[<?= (int) $item['id'] ?>]" value="1" min="1" max="<?= \App\Modulos\Biblioteca\Services\BibliotecaEtiquetaFolha::MAX_COPIAS ?>" class="rounded-lg border border-gray-300 px-2 py-1" style="width:4.5rem" aria-label="Quantidade de etiquetas de <?= biblioteca_h($item['tombo']) ?>"></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <p class="text-sm font-medium mb-2">Posição inicial na folha</p>
    <div class="grid grid-cols-2 gap-1 max-w-xs mb-4">
        <?php for ($i = 1; $i <= 14; $i++): ?>
            <label class="border rounded px-2 py-1 text-xs <?= $i < $posicaoAtual ? 'bg-gray-200 text-gray-500' : 'bg-white' ?>">
                <input type="radio" name="posicao" value="<?= $i ?>" <?= $i === $posicaoAtual ? 'checked' : '' ?>> <?= $i ?>
            </label>
        <?php endfor; ?>
    </div>
    <div class="flex flex-wrap gap-2">
        <button class="rounded-lg border px-4 py-2 text-sm" type="submit" formaction="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas') ?>" formtarget="_self">Atualizar prévia</button>
        <button class="btn-primary-custom rounded-lg px-4 py-2 text-sm" type="submit">Gerar PDF</button>
    </div>
</form>
<script defer src="<?= biblioteca_h($base) ?>/assets/biblioteca/etiquetas.js?v=2"></script>
<?php if (!empty($selecionados)): ?>
    <div class="bg-white rounded-xl shadow-lg p-4 mt-4">
        <p class="text-sm text-gray-600 mb-2">Prévia igual ao PDF. Imprima em 100%.</p>
        <iframe class="w-full border" style="height:640px" title="Prévia das etiquetas" src="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas/pdf?' . $queryPdf) ?>"></iframe>
        <form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas/impresso') ?>" class="mt-3">
            <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
            <?php foreach ($selecionados as $exemplarId): ?>
                <input type="hidden" name="exemplares[]" value="<?= (int) $exemplarId ?>">
            <?php endforeach; ?>
            <button class="rounded-lg border px-4 py-2 text-sm" type="submit">Imprimi</button>
        </form>
    </div>
<?php endif; ?>
<?php if ($abaAtual === 'fila' && !empty($itens)): ?>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas/fila/remover') ?>" class="mt-4">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <?php foreach ($itens as $item): if (empty($item['fila_id'])) continue; ?>
        <input type="hidden" name="fila[]" value="<?= (int) $item['fila_id'] ?>">
    <?php endforeach; ?>
    <button class="text-sm text-red-700" type="submit">Esvaziar a fila ainda não impressa</button>
</form>
<?php endif; ?>
