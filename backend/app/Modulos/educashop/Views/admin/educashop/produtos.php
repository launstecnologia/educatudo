<?php
$produtos = $produtos ?? [];
require __DIR__ . '/_nav.php';
$inputCls = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500';
?>
<div class="w-full space-y-6">
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-gray-600">
                <tr>
                    <th class="text-left px-4 py-3 w-16">Foto</th>
                    <th class="text-left px-4 py-3">Nome</th>
                    <th class="text-left px-4 py-3">Tipo</th>
                    <th class="text-left px-4 py-3">Preço</th>
                    <th class="text-left px-4 py-3">Estoque</th>
                    <th class="text-left px-4 py-3">Status</th>
                    <th class="text-right px-4 py-3">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($produtos)): ?>
                <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">Nenhum produto cadastrado.</td></tr>
                <?php endif; ?>
                <?php foreach ($produtos as $p): ?>
                <tr class="border-t border-gray-100">
                    <td class="px-4 py-3">
                        <?php if (!empty($p['imagem_src'])): ?>
                        <img src="<?= htmlspecialchars((string) $p['imagem_src']) ?>" alt="" class="h-10 w-10 rounded-lg object-cover border border-gray-200">
                        <?php else: ?>
                        <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-gray-100 text-gray-400">
                            <i class="fa-solid fa-image text-sm" aria-hidden="true"></i>
                        </span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 font-medium text-gray-900"><?= htmlspecialchars((string) $p['nome']) ?></td>
                    <td class="px-4 py-3"><?= htmlspecialchars((string) $p['tipo']) ?></td>
                    <td class="px-4 py-3"><?= htmlspecialchars((string) ($p['preco_display'] ?? '')) ?></td>
                    <td class="px-4 py-3">
                        <?php if (!empty($p['controla_estoque'])): ?>
                            Disp. <?= (int) ($p['disponivel'] ?? 0) ?>
                            <span class="text-gray-400">(F <?= (int) $p['estoque_fisico'] ?> / R <?= (int) $p['estoque_reservado'] ?>)</span>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3">
                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium bg-gray-100 text-gray-700"><?= htmlspecialchars((string) $p['status']) ?></span>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <button type="button" data-csp-click="openProdutoDrawer" data-csp-arg="<?= (int) $p['id'] ?>" class="text-accent hover:underline text-sm font-medium">Editar</button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="produtoDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeProdutoDrawer"></div>
<aside id="produtoDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-3xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <h2 id="produtoDrawerTitle" class="text-xl font-bold text-gray-900">Novo produto</h2>
        <button type="button" data-csp-click="closeProdutoDrawer" class="text-gray-400 hover:text-gray-600 p-1">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>

    <form id="produto-form" class="flex flex-col flex-1 overflow-hidden" data-mode="create" enctype="multipart/form-data">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
        <input type="hidden" id="prod_id" value="">
        <input type="hidden" name="imagem_url" id="prod_imagem_url" value="">
        <input type="hidden" name="remover_imagem" id="prod_remover_imagem" value="0">

        <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-8">
            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Foto do produto</h3>
                <div class="flex flex-col sm:flex-row gap-5 items-start">
                    <div id="prod_foto_preview_wrap" class="h-28 w-28 rounded-xl border border-dashed border-gray-300 bg-gray-50 overflow-hidden flex items-center justify-center">
                        <img id="prod_foto_preview" src="" alt="" class="hidden h-full w-full object-cover">
                        <i id="prod_foto_placeholder" class="fa-solid fa-camera text-2xl text-gray-300" aria-hidden="true"></i>
                    </div>
                    <div class="flex-1 space-y-3">
                        <div>
                            <label for="prod_imagem" class="block text-sm font-medium text-gray-700 mb-1">Enviar foto</label>
                            <input type="file" id="prod_imagem" name="imagem" accept="image/jpeg,image/png,image/webp,image/gif"
                                   class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200">
                            <p class="mt-1 text-xs text-gray-500">JPG, PNG, WEBP ou GIF · máx. 5 MB</p>
                        </div>
                        <button type="button" id="prod_remover_foto_btn" data-csp-click="removerFotoProduto"
                                class="hidden text-sm font-medium text-red-600 hover:text-red-700">Remover foto</button>
                    </div>
                </div>
            </section>

            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Dados principais</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div class="sm:col-span-2">
                        <label for="prod_nome" class="block text-sm font-medium text-gray-700 mb-1">Nome <span class="text-red-500">*</span></label>
                        <input type="text" id="prod_nome" name="nome" required class="<?= $inputCls ?>">
                    </div>
                    <div>
                        <label for="prod_tipo" class="block text-sm font-medium text-gray-700 mb-1">Tipo</label>
                        <select id="prod_tipo" name="tipo" class="<?= $inputCls ?>">
                            <option value="fisico">Físico</option>
                            <option value="digital">Digital</option>
                            <option value="servico">Serviço</option>
                        </select>
                    </div>
                    <div>
                        <label for="prod_status" class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                        <select id="prod_status" name="status" class="<?= $inputCls ?>">
                            <option value="rascunho">rascunho</option>
                            <option value="ativo">ativo</option>
                            <option value="inativo">inativo</option>
                            <option value="arquivado">arquivado</option>
                        </select>
                    </div>
                    <div>
                        <label for="prod_preco" class="block text-sm font-medium text-gray-700 mb-1">Preço (R$) <span class="text-red-500">*</span></label>
                        <input type="text" id="prod_preco" name="preco_reais" required placeholder="0,00" class="<?= $inputCls ?>">
                    </div>
                    <div>
                        <label for="prod_sku" class="block text-sm font-medium text-gray-700 mb-1">SKU</label>
                        <input type="text" id="prod_sku" name="sku" class="<?= $inputCls ?>">
                    </div>
                    <div>
                        <label for="prod_entrega" class="block text-sm font-medium text-gray-700 mb-1">Entrega</label>
                        <select id="prod_entrega" name="entrega_tipo" class="<?= $inputCls ?>">
                            <option value="retirada">Retirada</option>
                            <option value="digital">Digital</option>
                            <option value="servico">Serviço</option>
                        </select>
                    </div>
                    <div id="prod-create-estoque-wrap">
                        <label for="prod_estoque" class="block text-sm font-medium text-gray-700 mb-1">Estoque inicial</label>
                        <input type="number" id="prod_estoque" name="estoque_fisico" min="0" value="0" class="<?= $inputCls ?>">
                    </div>
                    <div class="sm:col-span-2 flex flex-wrap items-center gap-5 pt-1">
                        <input type="hidden" name="controla_estoque_enviado" value="1">
                        <input type="hidden" name="destaque_enviado" value="1">
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" id="prod_controla_estoque" name="controla_estoque" value="1" checked class="rounded border-gray-300">
                            Controla estoque
                        </label>
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" id="prod_destaque" name="destaque" value="1" class="rounded border-gray-300">
                            Destaque na vitrine
                        </label>
                    </div>
                </div>
            </section>

            <section id="prod-edit-estoque-section" class="hidden">
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Estoque</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <label for="prod_estoque_edit" class="block text-sm font-medium text-gray-700 mb-1">Estoque físico</label>
                        <input type="number" id="prod_estoque_edit" name="estoque_fisico_edit" min="0" class="<?= $inputCls ?>">
                        <p id="prod_estoque_info" class="mt-1 text-xs text-gray-500"></p>
                    </div>
                    <div>
                        <label for="prod_estoque_motivo" class="block text-sm font-medium text-gray-700 mb-1">Motivo do ajuste</label>
                        <input type="text" id="prod_estoque_motivo" name="estoque_motivo" value="Ajuste manual" class="<?= $inputCls ?>">
                    </div>
                </div>
            </section>

            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Descrição</h3>
                <div class="space-y-5">
                    <div>
                        <label for="prod_descricao_curta" class="block text-sm font-medium text-gray-700 mb-1">Descrição curta</label>
                        <input type="text" id="prod_descricao_curta" name="descricao_curta" maxlength="500" class="<?= $inputCls ?>">
                    </div>
                    <div>
                        <label for="prod_descricao" class="block text-sm font-medium text-gray-700 mb-1">Descrição</label>
                        <textarea id="prod_descricao" name="descricao" rows="4" class="<?= $inputCls ?>"></textarea>
                    </div>
                </div>
            </section>
        </div>

        <div class="px-6 sm:px-8 py-5 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
            <button type="button" data-csp-click="closeProdutoDrawer"
                    class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                Cancelar
            </button>
            <button type="submit" class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                <span id="produto-form-submit-label">Salvar</span>
            </button>
        </div>
    </form>
</aside>

<script>
(function () {
    var URL_BASE = <?= json_encode(rtrim((string) URL, '/'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    function el(id) { return document.getElementById(id); }

    function setFotoPreview(src) {
        var img = el('prod_foto_preview');
        var ph = el('prod_foto_placeholder');
        var btn = el('prod_remover_foto_btn');
        if (src) {
            img.src = src;
            img.classList.remove('hidden');
            ph.classList.add('hidden');
            btn.classList.remove('hidden');
        } else {
            img.removeAttribute('src');
            img.classList.add('hidden');
            ph.classList.remove('hidden');
            btn.classList.add('hidden');
        }
    }

    window.removerFotoProduto = function () {
        el('prod_imagem').value = '';
        el('prod_imagem_url').value = '';
        el('prod_remover_imagem').value = '1';
        setFotoPreview('');
    };

    window.showProdutoDrawer = function () {
        el('produtoDrawerBackdrop').classList.remove('hidden');
        var drawer = el('produtoDrawer');
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    };

    window.closeProdutoDrawer = function () {
        el('produtoDrawerBackdrop').classList.add('hidden');
        var drawer = el('produtoDrawer');
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };

    window.openProdutoDrawer = function (id) {
        var form = el('produto-form');
        form.reset();
        el('prod_id').value = '';
        el('prod_imagem_url').value = '';
        el('prod_remover_imagem').value = '0';
        el('prod_controla_estoque').checked = true;
        el('prod_destaque').checked = false;
        setFotoPreview('');

        el('prod-edit-estoque-section').classList.add('hidden');
        el('prod_estoque_edit').value = '';
        el('prod_estoque_motivo').value = 'Ajuste manual';
        el('prod_estoque_info').textContent = '';

        if (!id) {
            form.dataset.mode = 'create';
            el('produtoDrawerTitle').textContent = 'Novo produto';
            el('produto-form-submit-label').textContent = 'Salvar';
            el('prod-create-estoque-wrap').classList.remove('hidden');
            el('prod_estoque').disabled = false;
            el('prod_estoque_edit').disabled = true;
            showProdutoDrawer();
            return;
        }

        form.dataset.mode = 'edit';
        el('produtoDrawerTitle').textContent = 'Editar produto';
        el('produto-form-submit-label').textContent = 'Salvar alterações';
        el('prod-create-estoque-wrap').classList.add('hidden');
        el('prod_estoque').disabled = true;
        el('prod_estoque_edit').disabled = false;
        showProdutoDrawer();

        fetch(URL_BASE + '/admin/educashop/produtos/' + id + '/dados', {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success) {
                    alert('Erro: ' + (data.error || 'Não foi possível carregar'));
                    closeProdutoDrawer();
                    return;
                }
                var item = data.item;
                el('prod_id').value = item.id;
                el('prod_nome').value = item.nome || '';
                el('prod_tipo').value = item.tipo || 'fisico';
                el('prod_status').value = item.status || 'rascunho';
                el('prod_preco').value = item.preco_reais || '';
                el('prod_sku').value = item.sku || '';
                el('prod_entrega').value = item.entrega_tipo || 'retirada';
                el('prod_controla_estoque').checked = !!item.controla_estoque;
                el('prod_destaque').checked = !!item.destaque;
                el('prod_descricao_curta').value = item.descricao_curta || '';
                el('prod_descricao').value = item.descricao || '';
                el('prod_imagem_url').value = item.imagem_url || '';
                el('prod_remover_imagem').value = '0';
                setFotoPreview(item.imagem_src || '');
                if (item.controla_estoque) {
                    el('prod-edit-estoque-section').classList.remove('hidden');
                    el('prod_estoque_edit').value = String(item.estoque_fisico || 0);
                    el('prod_estoque_info').textContent =
                        'Reservado: ' + (item.estoque_reservado || 0) +
                        ' · Disponível: ' + (item.disponivel || 0);
                } else {
                    el('prod-edit-estoque-section').classList.add('hidden');
                }
            })
            .catch(function () {
                alert('Erro de conexão ao carregar o produto.');
                closeProdutoDrawer();
            });
    };

    el('prod_imagem').addEventListener('change', function () {
        var file = this.files && this.files[0];
        if (!file) return;
        el('prod_remover_imagem').value = '0';
        var reader = new FileReader();
        reader.onload = function (e) { setFotoPreview(e.target.result); };
        reader.readAsDataURL(file);
    });

    el('produto-form').addEventListener('submit', function (e) {
        e.preventDefault();
        var mode = this.dataset.mode;
        var id = el('prod_id').value;
        var url = mode === 'create'
            ? URL_BASE + '/admin/educashop/produtos/salvar'
            : URL_BASE + '/admin/educashop/produtos/' + id + '/salvar';
        var fd = new FormData(this);
        fetch(url, {
            method: 'POST',
            body: fd,
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (res.j && res.j.success) {
                    window.location.reload();
                    return;
                }
                alert('Erro: ' + ((res.j && res.j.error) || 'Falha ao salvar'));
            })
            .catch(function () { alert('Erro de conexão. Tente novamente.'); });
    });

    document.querySelectorAll('[data-open-produto-drawer]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            openProdutoDrawer(null);
        });
    });

    var params = new URLSearchParams(window.location.search);
    if (params.get('novo') === '1') {
        openProdutoDrawer(null);
    } else if (params.get('editar')) {
        openProdutoDrawer(params.get('editar'));
    }
})();
</script>
