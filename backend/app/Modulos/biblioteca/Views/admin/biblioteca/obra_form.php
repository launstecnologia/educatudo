<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$editando = !empty($obra['id']);
$page_header_title = $editando ? 'Editar obra' : 'Nova obra';
$page_header_subtitle = 'ISBN é opcional. Vários exemplares podem compartilhar a mesma obra.';
$page_header_icon = 'fa-solid fa-book-open';
include __DIR__ . '/_cabecalho.php';
$action = $editando ? $base . '/admin/biblioteca/acervo/' . (int) $obra['id'] . '/atualizar' : $base . '/admin/biblioteca/acervo/salvar';
?>
<div class="mb-4"><a class="text-sm text-gray-600" href="<?= biblioteca_h($base . '/admin/biblioteca/acervo') ?>">← Voltar ao acervo</a></div>
<form method="post" action="<?= biblioteca_h($action) ?>" enctype="multipart/form-data" class="bg-white rounded-xl shadow-lg p-6 w-full space-y-6">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <?php if (!$editando): ?>
    <section id="identificar-livro" data-url="<?= biblioteca_h($base . '/admin/biblioteca/identificar') ?>" class="rounded-xl border p-4 space-y-3 bg-blue-50">
        <h2 class="font-semibold text-lg">Cadastrar pela capa ou pelo ISBN</h2>
        <p class="text-sm">Fotografe apenas a capa. A imagem será analisada pela IA e usada como capa do cadastro. A busca no Google Livros e na Open Library usa o ISBN ou o título e o autor.</p>
        <div class="flex flex-wrap gap-3">
            <button type="button" class="btn-primary-custom rounded-lg px-4 py-2" data-foto>Tirar foto da capa</button>
            <button type="button" class="bg-white border rounded-lg px-4 py-2" data-arquivo>Escolher foto</button>
        </div>
        <input type="file" accept="image/*" capture="environment" hidden>
        <img hidden width="104" alt="Prévia da capa" class="rounded-lg">
        <p role="status" class="text-sm"></p>
    </section>
    <script defer src="<?= biblioteca_h($base) ?>/assets/biblioteca/cadastro.js?v=4"></script>
    <?php endif; ?>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-1">Título</label>
            <input name="titulo" required value="<?= biblioteca_h($obra['titulo'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Subtítulo</label>
            <input name="subtitulo" value="<?= biblioteca_h($obra['subtitulo'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">ISBN</label>
            <input name="isbn" value="<?= biblioteca_h($obra['isbn'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="Opcional">
            <?php if (!$editando): ?><button type="button" id="buscar-isbn" class="text-accent text-sm mt-2">Pesquisar ISBN</button><?php endif; ?>
            <?php $campoCamera = 'isbn'; require __DIR__ . '/_camera.php'; ?>
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Edição</label>
            <input name="edicao" value="<?= biblioteca_h($obra['edicao'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Ano</label>
            <input name="ano_publicacao" value="<?= biblioteca_h($obra['ano_publicacao'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Idioma</label>
            <input name="idioma" value="<?= biblioteca_h($obra['idioma'] ?? 'pt-BR') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Páginas</label>
            <input name="paginas" value="<?= biblioteca_h($obra['paginas'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Categoria</label>
            <select name="categoria_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                <option value="">Sem categoria</option>
                <?php foreach ($categorias as $categoria): ?>
                    <option value="<?= (int) $categoria['id'] ?>" <?= (int) ($obra['categoria_id'] ?? 0) === (int) $categoria['id'] ? 'selected' : '' ?>><?= biblioteca_h($categoria['nome']) ?></option>
                <?php endforeach; ?>
            </select>
            <input name="categoria_nome" placeholder="Ou crie uma categoria" class="mt-2 w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Editora</label>
            <select name="editora_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                <option value="">Sem editora</option>
                <?php foreach ($editoras as $editora): ?>
                    <option value="<?= (int) $editora['id'] ?>" <?= (int) ($obra['editora_id'] ?? 0) === (int) $editora['id'] ? 'selected' : '' ?>><?= biblioteca_h($editora['nome']) ?></option>
                <?php endforeach; ?>
            </select>
            <input name="editora_nome" placeholder="Ou crie uma editora" class="mt-2 w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Coleção</label>
            <input name="colecao" value="<?= biblioteca_h($obra['colecao'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Volume</label>
            <input name="volume" value="<?= biblioteca_h($obra['volume'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-1">Autores</label>
            <textarea name="autores" rows="3" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="Um autor por linha"><?= biblioteca_h(str_replace(', ', "\n", (string) ($obra['autores'] ?? ''))) ?></textarea>
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-1">Sinopse</label>
            <textarea name="descricao" rows="4" class="w-full px-4 py-2 border border-gray-300 rounded-lg"><?= biblioteca_h($obra['descricao'] ?? '') ?></textarea>
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Localização padrão</label>
            <input name="localizacao_padrao" value="<?= biblioteca_h($obra['localizacao_padrao'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Capa</label>
            <input type="file" name="capa" accept="image/jpeg,image/png,image/webp" class="w-full text-sm">
            <?php if (!empty($obra['capa'])): ?><p class="text-xs text-gray-500 mt-1">Capa atual salva.</p><?php endif; ?>
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-1">Observações</label>
            <textarea name="observacoes" rows="2" class="w-full px-4 py-2 border border-gray-300 rounded-lg"><?= biblioteca_h($obra['observacoes'] ?? '') ?></textarea>
        </div>
    </div>
    <div class="flex justify-end"><button class="btn-primary-custom px-5 py-2 rounded-lg" type="submit">Salvar</button></div>
</form>
