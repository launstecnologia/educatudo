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
    <?php $capaUrl = biblioteca_capa_url($obra ?? []); ?>
    <style>
        /* Layout da ficha da obra em CSS próprio: o Tailwind do painel é compilado e não tem todas as classes. */
        .obra-topo { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; align-items: start; }
        .obra-capa { width: 150px; margin: 0 auto; }
        .obra-capa [hidden] { display: none !important; }
        .obra-capa .moldura { width: 150px; height: 214px; border-radius: .5rem; overflow: hidden; border: 1px solid #e5e7eb; background: #eff6ff; box-shadow: 0 1px 2px rgba(15, 23, 42, .08); }
        .obra-capa .moldura img { display: block; width: 100%; height: 100%; object-fit: cover; }
        .obra-capa .vazia { display: flex; width: 100%; height: 100%; align-items: center; justify-content: center; flex-direction: column; gap: .25rem; font-size: 2.25rem; color: #64748b; border: 1px dashed #bfdbfe; border-radius: .5rem; }
        .obra-capa .vazia small { font-size: .6875rem; }
        .obra-capa .acoes { display: grid; grid-template-columns: 1fr 1fr; gap: .375rem; margin-top: .5rem; }
        .obra-capa .acoes button { font-size: .75rem; line-height: 1rem; padding: .375rem .25rem; border-radius: .375rem; }
        .obra-capa .acoes button:not(.btn-primary-custom) { background: #fff; border: 1px solid #d1d5db; color: #1f2937; }
        .obra-capa .acoes .largo { grid-column: span 2; }
        .obra-capa .acoes .remover { color: #b91c1c; }
        .obra-capa .aviso { font-size: .6875rem; line-height: 1rem; color: #4b5563; margin-top: .375rem; }
        .obra-campos { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.25rem 1.5rem; }
        @media (min-width: 768px) {
            .obra-topo { grid-template-columns: 150px minmax(0, 1fr); }
            .obra-capa { margin: 0; }
            .obra-campos { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>
    <?php $capaUrl = biblioteca_capa_url($obra ?? []); ?>
    <div class="obra-topo">
        <div class="obra-capa" id="capa-obra" data-url="<?= biblioteca_h($base . '/admin/biblioteca/capa-online') ?>">
            <div class="moldura">
                <img data-capa-previa src="<?= biblioteca_h($capaUrl) ?>" <?= $capaUrl === '' ? 'hidden' : '' ?> alt="Capa da obra" width="150" height="214">
                <div class="vazia" data-capa-vazia <?= $capaUrl !== '' ? 'hidden' : '' ?>><span aria-hidden="true">📘</span><small>Sem capa</small></div>
            </div>
            <div class="acoes">
                <button type="button" data-capa-buscar class="btn-primary-custom largo">Buscar na internet</button>
                <button type="button" data-capa-foto>Tirar foto</button>
                <button type="button" data-capa-arquivo>Escolher foto</button>
                <button type="button" data-capa-remover class="largo remover" <?= $capaUrl === '' ? 'hidden' : '' ?>>Remover capa</button>
            </div>
            <input type="file" name="capa" accept="image/jpeg,image/png,image/webp" hidden>
            <input type="hidden" name="capa_online" value="">
            <input type="hidden" name="remover_capa" value="">
            <p role="status" data-capa-aviso class="aviso"><?= $capaUrl !== '' ? 'Capa salva.' : 'Busca pelo ISBN. Se não achar, tire uma foto.' ?></p>
            <script defer src="<?= biblioteca_h($base) ?>/assets/biblioteca/capa.js?v=1"></script>
        </div>
        <div class="obra-campos">
        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-1">Título</label>
            <input name="titulo" required value="<?= biblioteca_h($obra['titulo'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Subtítulo</label>
            <input name="subtitulo" value="<?= biblioteca_h($obra['subtitulo'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label for="isbn" class="block text-sm font-medium mb-1">ISBN</label>
            <div class="flex gap-2">
                <input id="isbn" name="isbn" value="<?= biblioteca_h($obra['isbn'] ?? '') ?>" class="flex-1 min-w-0 px-4 py-2 border border-gray-300 rounded-lg" placeholder="Opcional">
                <button type="button" id="abrir-identificacao" aria-haspopup="dialog" aria-controls="painel-identificacao" class="btn-primary-custom rounded-lg px-3 py-2 text-sm inline-flex items-center gap-2">
                    <svg class="w-5 h-5" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M3 8V3h5m8 0h5v5M3 16v5h5m8 0h5v-5M6 8v8m4-8v8m3-8v8m4-8v8"/>
                    </svg>
                    <?= $editando ? 'Ler ISBN' : 'Identificar' ?>
                </button>
            </div>
            <dialog id="painel-identificacao" aria-labelledby="titulo-identificacao">
                <header class="flex items-center justify-between gap-3 border-b p-5">
                    <h2 id="titulo-identificacao" class="text-xl font-semibold"><?= $editando ? 'Ler ISBN' : 'Identificar livro' ?></h2>
                    <button type="button" data-fechar aria-label="Fechar painel" class="rounded-lg px-3 py-2 text-xl">×</button>
                </header>
                <div class="conteudo-identificacao p-5 space-y-5">
                    <section>
                        <label for="isbn-painel" class="block font-semibold mb-2">ISBN</label>
                        <div class="flex gap-2">
                            <input id="isbn-painel" autofocus class="border rounded-lg px-3 py-2 min-w-0 flex-1" placeholder="Digite ou leia o código">
                            <?php if (!$editando): ?>
                                <button type="button" id="buscar-isbn" class="btn-primary-custom rounded-lg px-4 py-2 text-sm">Pesquisar</button>
                            <?php endif; ?>
                        </div>
                        <?php $campoCamera = 'isbn'; require __DIR__ . '/_camera.php'; ?>
                    </section>
                    <?php if (!$editando): ?>
                    <section id="identificar-livro" data-url="<?= biblioteca_h($base . '/admin/biblioteca/identificar') ?>" class="rounded-xl border p-4 space-y-3 bg-blue-50">
                        <h2 class="font-semibold text-base">Foto da capa</h2>
                        <p class="text-sm">Fotografe apenas a capa. A imagem será analisada pela IA e usada como capa do cadastro. A busca no Google Livros e na Open Library usa o ISBN ou o título e o autor.</p>
                        <div class="flex flex-wrap gap-3">
                            <button type="button" class="btn-primary-custom rounded-lg px-4 py-2" data-foto>Tirar foto da capa</button>
                            <button type="button" class="bg-white border rounded-lg px-4 py-2" data-arquivo>Escolher foto</button>
                            <button type="button" class="bg-white border rounded-lg px-4 py-2" data-ficha>Fotografar ficha catalográfica</button>
                        </div>
                        <input type="file" accept="image/*" capture="environment" hidden>
                        <img hidden width="104" alt="Prévia da capa" class="rounded-lg">
                        <p role="status" class="text-sm"></p>
                    </section>
                    <script defer src="<?= biblioteca_h($base) ?>/assets/biblioteca/cadastro.js?v=8"></script>
                    <?php endif; ?>
                </div>
                <footer class="border-t p-4 flex justify-end">
                    <button type="button" data-fechar class="btn-primary-custom px-5 py-2 rounded-lg">Voltar ao formulário</button>
                </footer>
            </dialog>
            <style>
                #painel-identificacao {position:fixed;inset:0 0 0 auto;margin:0;padding:0;border:0;width:min(100%,520px);max-width:100%;height:100%;height:100dvh;max-height:100%;background:white;color:inherit;box-shadow:-8px 0 32px #0f172a20}
                #painel-identificacao[open] {display:flex;flex-direction:column}
                #painel-identificacao::backdrop {background:rgba(15,23,42,.45)}
                #painel-identificacao .conteudo-identificacao {flex:1;overflow:auto;overscroll-behavior:contain}
                #painel-identificacao footer {padding-bottom:max(16px,env(safe-area-inset-bottom))}
                #painel-identificacao input {font-size:16px}
                html:has(#painel-identificacao[open]) {overflow:hidden}
                @media(prefers-reduced-motion:no-preference) {
                    #painel-identificacao[open] {animation:entrada-isbn .2s ease-out}
                    @keyframes entrada-isbn {from{transform:translateX(100%)}to{transform:translateX(0)}}
                }
            </style>
            <script defer src="<?= biblioteca_h($base) ?>/assets/biblioteca/painel-isbn.js"></script>
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Edição</label>
            <input name="edicao" value="<?= biblioteca_h($obra['edicao'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Ano</label>
            <input name="ano_publicacao" value="<?= biblioteca_h($obra['ano_publicacao'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-1">Autores</label>
            <textarea name="autores" rows="3" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="Um autor por linha"><?= biblioteca_h(str_replace(', ', "\n", (string) ($obra['autores'] ?? ''))) ?></textarea>
        </div>
        </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div>
            <label class="block text-sm font-medium mb-1">Idioma</label>
            <input name="idioma" value="<?= biblioteca_h($obra['idioma'] ?? 'pt-BR') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Páginas</label>
            <input name="paginas" value="<?= biblioteca_h($obra['paginas'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div>
            <?php if (!empty($usa_classificacao)): ?>
                <label class="block text-sm font-medium mb-1" for="classificacao_id">Classificação</label>
                <select id="classificacao_id" name="classificacao_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="">Sem classificação</option>
                    <?php foreach ($classificacoes as $classificacao):
                        $rotulo = \App\Modulos\Biblioteca\Services\BibliotecaClassificacaoLista::rotulo($classificacao);
                        if ((int) ($classificacao['ativo'] ?? 1) !== 1) {
                            $rotulo .= ' (inativa)';
                        } ?>
                        <option value="<?= (int) $classificacao['id'] ?>" <?= (int) ($obra['classificacao_id'] ?? 0) === (int) $classificacao['id'] ? 'selected' : '' ?>><?= biblioteca_h($rotulo) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php else: ?>
                <label class="block text-sm font-medium mb-1">Categoria</label>
                <select name="categoria_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="">Sem categoria</option>
                    <?php foreach ($categorias as $categoria): ?>
                        <option value="<?= (int) $categoria['id'] ?>" <?= (int) ($obra['categoria_id'] ?? 0) === (int) $categoria['id'] ? 'selected' : '' ?>><?= biblioteca_h($categoria['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input name="categoria_nome" placeholder="Ou crie uma categoria" class="mt-2 w-full px-4 py-2 border border-gray-300 rounded-lg">
            <?php endif; ?>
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
        <?php if (!empty($usa_ficha)):
            $origemFicha = (string) ($obra['origem_classificacao'] ?? '');
            $rotuloOrigem = \App\Modulos\Biblioteca\Services\BibliotecaFichaCampos::rotulo($origemFicha); ?>
        <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-6" id="ficha-catalogo" data-url="<?= biblioteca_h($base . '/admin/biblioteca/sugerir-classificacao') ?>">
            <div>
                <label class="block text-sm font-medium mb-1" for="autor_entrada">Entrada do autor</label>
                <input id="autor_entrada" name="autor_entrada" value="<?= biblioteca_h($obra['autor_entrada'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="Assis, Joaquim Maria Machado de">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1" for="cdd">CDD</label>
                <input id="cdd" name="cdd" value="<?= biblioteca_h($obra['cdd'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="028.5">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1" for="cdu">CDU</label>
                <input id="cdu" name="cdu" value="<?= biblioteca_h($obra['cdu'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1" for="cutter">Cutter</label>
                <input id="cutter" name="cutter" value="<?= biblioteca_h($obra['cutter'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg" placeholder="O58p">
            </div>
            <div class="md:col-span-2 flex flex-wrap items-center gap-3">
                <input type="hidden" name="origem_classificacao" value="<?= biblioteca_h($origemFicha) ?>">
                <button type="button" id="sugerir-classificacao" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm">Sugerir Cutter e classificação</button>
                <p id="origem-classificacao" class="text-sm text-gray-500"><?= $rotuloOrigem !== '' ? biblioteca_h($rotuloOrigem) : 'Campo preenchido à mão não é substituído.' ?></p>
            </div>
        </div>
        <script defer src="<?= biblioteca_h($base) ?>/assets/biblioteca/sugestao.js?v=2"></script>
        <?php endif; ?>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-1">Sinopse</label>
            <textarea name="descricao" rows="4" class="w-full px-4 py-2 border border-gray-300 rounded-lg"><?= biblioteca_h($obra['descricao'] ?? '') ?></textarea>
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Localização padrão</label>
            <input name="localizacao_padrao" value="<?= biblioteca_h($obra['localizacao_padrao'] ?? '') ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium mb-1">Observações</label>
            <textarea name="observacoes" rows="2" class="w-full px-4 py-2 border border-gray-300 rounded-lg"><?= biblioteca_h($obra['observacoes'] ?? '') ?></textarea>
        </div>
    </div>
    <div class="flex justify-end"><button class="btn-primary-custom px-5 py-2 rounded-lg" type="submit">Salvar</button></div>
</form>
