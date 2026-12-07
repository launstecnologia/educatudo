<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = (string) ($obra['titulo'] ?? 'Obra');
$page_header_subtitle = trim((string) ($obra['autores'] ?? ''));
$page_header_icon = 'fa-solid fa-book-open';
$page_header_actions = '<a href="' . biblioteca_h($base . '/admin/biblioteca/acervo/' . (int) $obra['id'] . '/editar') . '" class="px-4 py-2 rounded-lg border text-sm">Editar</a>';
include __DIR__ . '/_cabecalho.php';
?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-lg p-5 lg:col-span-2 text-sm text-gray-700 space-y-2">
        <?= biblioteca_miniatura($obra) ?>
        <h2 class="font-semibold"><?= biblioteca_h($obra['titulo']) ?></h2>
        <p><span class="text-gray-500">ISBN:</span> <?= biblioteca_h($obra['isbn'] ?: '—') ?></p>
        <?php if (array_key_exists('cdd', $obra)): ?>
            <p><span class="text-gray-500">Entrada:</span> <?= biblioteca_h($obra['autor_entrada'] ?: '—') ?></p>
            <p><span class="text-gray-500">CDD:</span> <?= biblioteca_h($obra['cdd'] ?: '—') ?>
                · <span class="text-gray-500">CDU:</span> <?= biblioteca_h($obra['cdu'] ?: '—') ?>
                · <span class="text-gray-500">Cutter:</span> <?= biblioteca_h($obra['cutter'] ?: '—') ?>
                <?php $rotuloOrigem = \App\Modulos\Biblioteca\Services\BibliotecaFichaCampos::rotulo($obra['origem_classificacao'] ?? null); ?>
                <?= $rotuloOrigem !== '' ? '· ' . biblioteca_h($rotuloOrigem) : '' ?>
            </p>
        <?php endif; ?>
        <p><span class="text-gray-500">Editora:</span> <?= biblioteca_h($obra['editora_nome'] ?: '—') ?> · <?= biblioteca_h($obra['edicao'] ?: 'sem edição') ?> · <?= biblioteca_h($obra['ano_publicacao'] ?: '—') ?></p>
        <?php if (array_key_exists('classificacao_codigo', $obra)):
            $rotuloClassificacao = \App\Modulos\Biblioteca\Services\BibliotecaClassificacaoLista::rotulo($obra);
            if ($rotuloClassificacao !== '' && (int) ($obra['classificacao_ativa'] ?? 1) !== 1) {
                $rotuloClassificacao .= ' (inativa)';
            } ?>
            <p><span class="text-gray-500">Classificação:</span>
                <?php if ($rotuloClassificacao === ''): ?>—<?php else: ?>
                    <?= biblioteca_cor_bolinha((string) ($obra['classificacao_cor_hex'] ?? ''), (string) ($obra['classificacao_cor_nome'] ?? '')) ?>
                    <?= biblioteca_h($rotuloClassificacao) ?>
                <?php endif; ?>
            </p>
        <?php else: ?>
            <p><span class="text-gray-500">Categoria:</span> <?= biblioteca_h($obra['categoria_nome'] ?: '—') ?></p>
        <?php endif; ?>
        <?php if (!empty($obra['descricao'])): ?><p class="pt-2"><?= nl2br(biblioteca_h($obra['descricao'])) ?></p><?php endif; ?>
    </div>
    <div class="bg-white rounded-xl shadow-lg p-5">
        <?php if ((int) ($obra['ativo'] ?? 0) === 1): ?>
        <form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/acervo/' . (int) $obra['id'] . '/desativar') ?>">
            <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
            <button class="w-full border border-red-200 text-red-700 rounded-lg px-4 py-2 text-sm" type="submit">Desativar obra</button>
        </form>
        <?php else: ?>
            <p class="text-sm text-gray-500">Obra desativada.</p>
        <?php endif; ?>
        <a class="mt-3 block text-center text-sm text-accent" href="<?= biblioteca_h($base . '/admin/biblioteca/exemplares/novo?obra_id=' . (int) $obra['id']) ?>">Novo exemplar</a>
        <?php if ((int) ($obra['ativo'] ?? 0) === 1): ?>
        <form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/acervo/' . (int) $obra['id'] . '/exemplares-lote') ?>" class="mt-4 space-y-2 text-sm">
            <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
            <p class="font-medium text-gray-800">Adicionar exemplares</p>
            <label class="block text-gray-600">Quantidade
                <input type="number" name="quantidade" min="1" max="30" value="1" required class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-lg">
            </label>
            <input name="localizacao" value="<?= biblioteca_h($obra['localizacao_padrao'] ?? '') ?>" placeholder="Localização" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
            <input name="origem" placeholder="Origem" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
            <select name="condicao" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                <?php foreach (['novo' => 'Novo', 'bom' => 'Bom', 'regular' => 'Regular', 'danificado' => 'Danificado'] as $valor => $rotulo): ?>
                    <option value="<?= $valor ?>" <?= $valor === 'bom' ? 'selected' : '' ?>><?= $rotulo ?></option>
                <?php endforeach; ?>
            </select>
            <button class="w-full btn-primary-custom rounded-lg px-4 py-2" type="submit">Criar exemplares</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php
$idsCriados = array_fill_keys(array_map('intval', $criados ?? []), true);
$recem = [];
foreach ($obra['exemplares'] ?? [] as $exemplarCriado) {
    if (isset($idsCriados[(int) $exemplarCriado['id']])) {
        $recem[] = $exemplarCriado;
    }
}
?>
<?php if ($recem !== []): ?>
<div class="bg-white rounded-xl shadow-lg p-5 mb-6">
    <p class="font-medium mb-2">Exemplares criados</p>
    <p class="text-sm text-gray-600 mb-3"><?php foreach ($recem as $exemplarCriado): ?>EX:<?= (int) ($exemplarCriado['numero_exemplar'] ?? 0) ?> · <?= biblioteca_h($exemplarCriado['tombo']) ?> <?php endforeach; ?></p>
    <div class="flex flex-wrap gap-2">
        <a class="btn-primary-custom px-4 py-2 rounded-lg text-sm" href="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas?exemplares=' . implode(',', array_map(static fn (array $item): int => (int) $item['id'], $recem))) ?>">Imprimir etiqueta(s) agora</a>
        <form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/etiquetas/fila') ?>">
            <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
            <?php foreach ($recem as $exemplarCriado): ?>
                <input type="hidden" name="exemplares[]" value="<?= (int) $exemplarCriado['id'] ?>">
            <?php endforeach; ?>
            <input type="hidden" name="voltar" value="<?= biblioteca_h('/admin/biblioteca/acervo/' . (int) $obra['id']) ?>">
            <button class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm" type="submit">Adicionar à fila de impressão</button>
        </form>
    </div>
</div>
<?php endif; ?>
<div class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-3">Tombo</th><th class="px-4 py-3">Exemplar</th><th class="px-4 py-3">Local</th><th class="px-4 py-3">Condição</th><th class="px-4 py-3">Situação</th></tr></thead>
        <tbody>
        <?php if (empty($obra['exemplares'])): ?>
            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">Nenhum exemplar.</td></tr>
        <?php else: foreach ($obra['exemplares'] as $exemplar): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3"><a class="text-accent" href="<?= biblioteca_h($base . '/admin/biblioteca/exemplares/' . (int) $exemplar['id'] . '/editar') ?>"><?= biblioteca_h($exemplar['tombo']) ?></a></td>
                <td class="px-4 py-3"><?= !empty($exemplar['numero_exemplar']) ? 'EX:' . (int) $exemplar['numero_exemplar'] : '—' ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($exemplar['localizacao']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo((string) $exemplar['condicao'])) ?></td>
                <td class="px-4 py-3"><?= biblioteca_badge((string) $exemplar['status']) ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
