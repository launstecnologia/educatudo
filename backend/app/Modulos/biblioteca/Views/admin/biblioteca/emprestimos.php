<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Empréstimos';
$page_header_subtitle = 'O prazo sugerido vem da configuração e pode ser ajustado neste empréstimo.';
$page_header_icon = 'fa-solid fa-arrow-right-arrow-left';
include __DIR__ . '/_cabecalho.php';
$prazoSugerido = (string) ($prazo_sugerido ?? date('Y-m-d', strtotime('+14 days')));
$campo = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500';
$label = 'block text-sm font-medium text-gray-700 mb-1';
?>
<form method="get" class="bg-white rounded-xl shadow-sm p-4 mb-4 grid grid-cols-1 md:grid-cols-4 gap-3">
    <input name="q" value="<?= biblioteca_h($filtros['q'] ?? '') ?>" placeholder="Leitor, título ou tombo" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    <select name="situacao" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="">Situação</option>
            <?php $escolha = ($filtros['situacao'] ?? '') === 'atrasado' ? 'atrasado' : ($filtros['status'] ?? ''); ?>
            <option value="atrasado" <?= $escolha === 'atrasado' ? 'selected' : '' ?>>Atrasados</option>
        <?php foreach (['ativo','devolvido','perdido','cancelado'] as $status): ?>
            <option value="<?= $status ?>" <?= $escolha === $status ? 'selected' : '' ?>><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo($status)) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="turma_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="">Turma</option>
        <?php foreach ($turmas as $turma): ?>
            <option value="<?= (int) $turma['id'] ?>" <?= (int) ($filtros['turma_id'] ?? 0) === (int) $turma['id'] ? 'selected' : '' ?>><?= biblioteca_h($turma['nome'] . ' · ' . $turma['ano_letivo']) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn-primary-custom rounded-lg" type="submit">Filtrar</button>
</form>
<div class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-3">Leitor</th><th class="px-4 py-3">Obra</th><th class="px-4 py-3">Tombo</th><th class="px-4 py-3">Previsto</th><th class="px-4 py-3">Situação</th><th class="px-4 py-3"></th></tr></thead>
        <tbody>
        <?php if (empty($emprestimos)): ?>
            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Nenhum empréstimo.</td></tr>
        <?php else: foreach ($emprestimos as $linha): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3"><?= biblioteca_h($linha['nome']) ?><div class="text-xs text-gray-500"><?= biblioteca_h($linha['turma_nome'] ?? '') ?></div></td>
                <td class="px-4 py-3"><?= biblioteca_h($linha['titulo']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($linha['tombo']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_data($linha['previsto_para']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_badge((string) $linha['status'], (string) $hoje, (string) $linha['previsto_para']) ?></td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <?php if ($linha['status'] === 'ativo'): ?>
                    <form class="inline" method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/emprestimos/' . (int) $linha['id'] . '/renovar') ?>">
                        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
                        <button class="text-accent text-xs" type="submit">Renovar</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
<?php biblioteca_paginas($pagination, array_filter([
    'q' => $filtros['q'] ?? '',
    'situacao' => $escolha ?? '',
    'turma_id' => $filtros['turma_id'] ?? '',
])); ?>

<div id="emprestimoDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeEmprestimoDrawer"></div>
<aside id="emprestimoDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-3xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <div>
            <h2 id="emprestimoDrawerTitle" class="text-xl font-bold text-gray-900">Novo empréstimo</h2>
            <p class="text-sm text-gray-500 mt-0.5">Escolha o leitor, o exemplar e a data de devolução.</p>
        </div>
        <button type="button" data-csp-click="closeEmprestimoDrawer" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>

    <form id="emprestimo-form" method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/emprestimos/salvar') ?>" class="flex flex-col flex-1 overflow-hidden" data-mode="create">
        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
        <input type="hidden" name="tipo_referencia" id="emprestimo_tipo_referencia" value="">
        <input type="hidden" name="referencia_id" id="emprestimo_referencia_id" value="">
        <input type="hidden" name="leitor_id" id="emprestimo_leitor_id" value="">
        <input type="hidden" name="exemplar_id" id="emprestimo_exemplar_id" value="">
        <input type="hidden" name="codigo" id="emprestimo_codigo" value="">

        <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-8">
            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Leitor</h3>
                <div class="space-y-3">
                    <div>
                        <label for="emprestimo_busca_leitor" class="<?= $label ?>">Buscar aluno, professor ou usuário <span class="text-red-500">*</span></label>
                        <input type="search" id="emprestimo_busca_leitor" autocomplete="off" placeholder="Digite pelo menos 2 letras"
                               class="<?= $campo ?>">
                    </div>
                    <div id="emprestimo_leitor_escolhido" class="hidden rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900"></div>
                    <div id="emprestimo_leitor_resultados" class="hidden overflow-hidden rounded-xl border border-gray-200 bg-white divide-y divide-gray-100"></div>
                </div>
            </section>

            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Exemplar</h3>
                <div class="space-y-3">
                    <div>
                        <label for="emprestimo_busca_exemplar" class="<?= $label ?>">Buscar tombo, código ou título <span class="text-red-500">*</span></label>
                        <input type="search" id="emprestimo_busca_exemplar" autocomplete="off" placeholder="Ex.: tombo ou nome da obra"
                               class="<?= $campo ?>">
            <?php $campoCamera = 'emprestimo_busca_exemplar'; require __DIR__ . '/_camera.php'; ?>
                    </div>
                    <div id="emprestimo_exemplar_escolhido" class="hidden rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900"></div>
                    <div id="emprestimo_exemplar_resultados" class="hidden overflow-hidden rounded-xl border border-gray-200 bg-white divide-y divide-gray-100"></div>
                </div>
            </section>

            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Devolução</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <label for="emprestimo_previsto_para" class="<?= $label ?>">Devolver até <span class="text-red-500">*</span></label>
                        <input type="date" id="emprestimo_previsto_para" name="previsto_para" required
                               min="<?= biblioteca_h($hoje ?? date('Y-m-d')) ?>"
                               value="<?= biblioteca_h($prazoSugerido) ?>"
                               class="<?= $campo ?>">
                        <p class="mt-1 text-xs text-gray-500">Sugestão com base no prazo da biblioteca. Você pode alterar.</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="excecao" id="emprestimo_excecao" value="1" data-csp-change="emprestimoToggleExcecao">
                            Exceção administrativa (limite, atraso ou fila)
                        </label>
                        <input type="text" name="motivo_excecao" id="emprestimo_motivo_excecao" placeholder="Motivo da exceção"
                               class="mt-3 hidden <?= $campo ?>">
                    </div>
                </div>
            </section>
        </div>

        <div class="px-6 sm:px-8 py-5 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
            <button type="button" data-csp-click="closeEmprestimoDrawer"
                    class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                Cancelar
            </button>
            <button type="submit" class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                Emprestar
            </button>
        </div>
    </form>
</aside>

<script>
(function () {
    var base = <?= json_encode($base, JSON_UNESCAPED_SLASHES) ?>;
    var prazoPadrao = <?= json_encode($prazoSugerido) ?>;
    var abrirAgora = <?= !empty($abrir_emprestimo) ? 'true' : 'false' ?>;
    var timerLeitor = null;
    var timerExemplar = null;

    function el(id) { return document.getElementById(id); }

    function mostrarDrawer() {
        var backdrop = el('emprestimoDrawerBackdrop');
        var drawer = el('emprestimoDrawer');
        if (!backdrop || !drawer) return;
        backdrop.classList.remove('hidden');
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
        var busca = el('emprestimo_busca_leitor');
        if (busca) setTimeout(function () { busca.focus(); }, 180);
    }

    function esconderDrawer() {
        var backdrop = el('emprestimoDrawerBackdrop');
        var drawer = el('emprestimoDrawer');
        if (!backdrop || !drawer) return;
        backdrop.classList.add('hidden');
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
    }

    function limparFormulario() {
        var form = el('emprestimo-form');
        if (form) form.reset();
        ['emprestimo_tipo_referencia', 'emprestimo_referencia_id', 'emprestimo_leitor_id', 'emprestimo_exemplar_id', 'emprestimo_codigo'].forEach(function (id) {
            var campo = el(id);
            if (campo) campo.value = '';
        });
        var previsto = el('emprestimo_previsto_para');
        if (previsto) previsto.value = prazoPadrao;
        var leitorBox = el('emprestimo_leitor_escolhido');
        var exemplarBox = el('emprestimo_exemplar_escolhido');
        var leitorRes = el('emprestimo_leitor_resultados');
        var exemplarRes = el('emprestimo_exemplar_resultados');
        if (leitorBox) { leitorBox.classList.add('hidden'); leitorBox.textContent = ''; }
        if (exemplarBox) { exemplarBox.classList.add('hidden'); exemplarBox.textContent = ''; }
        if (leitorRes) { leitorRes.classList.add('hidden'); leitorRes.innerHTML = ''; }
        if (exemplarRes) { exemplarRes.classList.add('hidden'); exemplarRes.innerHTML = ''; }
        emprestimoToggleExcecao();
    }

    window.openEmprestimoDrawer = function () {
        limparFormulario();
        mostrarDrawer();
    };

    window.closeEmprestimoDrawer = function () {
        esconderDrawer();
    };

    window.emprestimoToggleExcecao = function () {
        var check = el('emprestimo_excecao');
        var motivo = el('emprestimo_motivo_excecao');
        if (!check || !motivo) return;
        if (check.checked) {
            motivo.classList.remove('hidden');
            motivo.required = true;
        } else {
            motivo.classList.add('hidden');
            motivo.required = false;
            motivo.value = '';
        }
    };

    function rotuloTipo(tipo) {
        if (tipo === 'aluno') return 'Aluno';
        if (tipo === 'professor') return 'Professor';
        if (tipo === 'usuario') return 'Usuário';
        return tipo || '';
    }

    function selecionarLeitor(item) {
        el('emprestimo_tipo_referencia').value = item.tipo_referencia || '';
        el('emprestimo_referencia_id').value = String(item.referencia_id || '');
        el('emprestimo_leitor_id').value = item.leitor_id ? String(item.leitor_id) : '';
        var detalhe = [rotuloTipo(item.tipo_referencia), item.identificador, item.serie, item.turma_nome]
            .filter(function (v) { return v && String(v).trim() !== ''; })
            .join(' · ');
        var box = el('emprestimo_leitor_escolhido');
        box.textContent = (item.nome || 'Leitor') + (detalhe ? ' — ' + detalhe : '');
        box.classList.remove('hidden');
        el('emprestimo_leitor_resultados').classList.add('hidden');
        el('emprestimo_leitor_resultados').innerHTML = '';
        el('emprestimo_busca_leitor').value = item.nome || '';
    }

    function selecionarExemplar(item) {
        el('emprestimo_exemplar_id').value = String(item.id || '');
        el('emprestimo_codigo').value = item.tombo || '';
        var box = el('emprestimo_exemplar_escolhido');
        box.textContent = (item.titulo || 'Obra') + ' — tombo ' + (item.tombo || '') + (item.localizacao ? ' · ' + item.localizacao : '');
        box.classList.remove('hidden');
        el('emprestimo_exemplar_resultados').classList.add('hidden');
        el('emprestimo_exemplar_resultados').innerHTML = '';
        el('emprestimo_busca_exemplar').value = item.tombo || item.titulo || '';
    }

    function renderLista(containerId, itens, onPick, vazio) {
        var box = el(containerId);
        if (!box) return;
        box.innerHTML = '';
        if (!itens || !itens.length) {
            box.innerHTML = '<div class="px-4 py-3 text-sm text-gray-500">' + vazio + '</div>';
            box.classList.remove('hidden');
            return;
        }
        itens.forEach(function (item) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'w-full text-left px-4 py-3 hover:bg-gray-50 transition-colors';
            btn.innerHTML = '<div class="text-sm font-medium text-gray-900"></div><div class="text-xs text-gray-500 mt-0.5"></div>';
            btn.querySelector('div').textContent = item.titulo_linha;
            btn.querySelectorAll('div')[1].textContent = item.subtitulo;
            btn.addEventListener('click', function () { onPick(item.raw); });
            box.appendChild(btn);
        });
        box.classList.remove('hidden');
    }

    function buscarLeitores(termo) {
        if (termo.length < 2) {
            el('emprestimo_leitor_resultados').classList.add('hidden');
            return;
        }
        fetch(base + '/admin/biblioteca/emprestimos/buscar-leitores?q=' + encodeURIComponent(termo), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var itens = (data.itens || []).map(function (item) {
                    return {
                        raw: item,
                        titulo_linha: item.nome || '',
                        subtitulo: [rotuloTipo(item.tipo_referencia), item.identificador, item.serie, item.turma_nome]
                            .filter(function (v) { return v && String(v).trim() !== ''; })
                            .join(' · ')
                    };
                });
                renderLista('emprestimo_leitor_resultados', itens, selecionarLeitor, 'Nenhum cadastro encontrado.');
            })
            .catch(function () {
                renderLista('emprestimo_leitor_resultados', [], selecionarLeitor, 'Não foi possível buscar leitores.');
            });
    }

    function buscarExemplares(termo) {
        if (termo.length < 1) {
            el('emprestimo_exemplar_resultados').classList.add('hidden');
            return;
        }
        fetch(base + '/admin/biblioteca/emprestimos/buscar-exemplares?q=' + encodeURIComponent(termo), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var itens = (data.itens || []).map(function (item) {
                    return {
                        raw: item,
                        titulo_linha: (item.titulo || '') + ' · ' + (item.tombo || ''),
                        subtitulo: (item.status || '') + (item.localizacao ? ' · ' + item.localizacao : '')
                    };
                });
                renderLista('emprestimo_exemplar_resultados', itens, selecionarExemplar, 'Nenhum exemplar disponível encontrado.');
            })
            .catch(function () {
                renderLista('emprestimo_exemplar_resultados', [], selecionarExemplar, 'Não foi possível buscar exemplares.');
            });
    }

    var buscaLeitor = el('emprestimo_busca_leitor');
    if (buscaLeitor) {
        buscaLeitor.addEventListener('input', function () {
            el('emprestimo_tipo_referencia').value = '';
            el('emprestimo_referencia_id').value = '';
            el('emprestimo_leitor_id').value = '';
            el('emprestimo_leitor_escolhido').classList.add('hidden');
            clearTimeout(timerLeitor);
            var termo = this.value.trim();
            timerLeitor = setTimeout(function () { buscarLeitores(termo); }, 250);
        });
    }

    var buscaExemplar = el('emprestimo_busca_exemplar');
    if (buscaExemplar) {
        buscaExemplar.addEventListener('input', function () {
            el('emprestimo_exemplar_id').value = '';
            el('emprestimo_codigo').value = this.value.trim().toUpperCase();
            el('emprestimo_exemplar_escolhido').classList.add('hidden');
            clearTimeout(timerExemplar);
            var termo = this.value.trim();
            timerExemplar = setTimeout(function () { buscarExemplares(termo); }, 250);
        });
    }

    var form = el('emprestimo-form');
    if (form) {
        form.addEventListener('submit', function (e) {
            var temLeitor = el('emprestimo_referencia_id').value || el('emprestimo_leitor_id').value;
            var temExemplar = el('emprestimo_exemplar_id').value || el('emprestimo_codigo').value;
            if (!temLeitor || !temExemplar) {
                e.preventDefault();
                alert('Selecione o leitor e o exemplar antes de emprestar.');
            }
        });
    }

    if (abrirAgora) {
        openEmprestimoDrawer();
    }
})();
</script>
