<?php require __DIR__ . '/_styles.php'; ?>
<?php
if (($aba_aparencia ?? '') === 'menu') {
    header('Location: ' . URL . '/admin/dev/aparencia/menu');
    exit;
}
$aba_aparencia = (string) ($aba_aparencia ?? 'links');
include __DIR__ . '/_aparencia_abas.php';

$customLinksJson = \App\Core\LayoutHelper::get('menu_links_submenu', '[]');
$customLinks = json_decode($customLinksJson, true);
if (!is_array($customLinks)) {
    $customLinks = [];
}
foreach ($customLinks as $i => $link) {
    if (!is_array($link)) {
        unset($customLinks[$i]);
        continue;
    }
    if (trim((string) ($link['id'] ?? '')) === '') {
        $customLinks[$i]['id'] = 'l' . substr(md5((string) $i . '|' . ($link['nome'] ?? '') . '|' . ($link['url'] ?? '')), 0, 8);
    }
}
$customLinks = array_values($customLinks);
?>

<?php
$flash_message = $flash_message ?? '';
$flash_type = $flash_type ?? 'info';
if ($flash_message !== ''):
    $bg = $flash_type === 'success' ? 'bg-green-50 border-green-200 text-green-800' : ($flash_type === 'error' ? 'bg-red-50 border-red-200 text-red-800' : 'bg-blue-50 border-blue-200 text-blue-800');
?>
<div class="mb-6 p-4 rounded-lg border <?= $bg ?>">
    <?= htmlspecialchars($flash_message) ?>
</div>
<?php endif; ?>

<?php if (($aba_aparencia ?? '') === 'links'): ?>
<style>
.lx-row {
    border: 1px solid #e5e7eb;
    background: #f9fafb;
    border-radius: 0.75rem;
    padding: 1rem;
}
.lx-fields {
    display: grid;
    grid-template-columns: 1fr;
    gap: 0.75rem;
}
@media (min-width: 768px) {
    .lx-fields { grid-template-columns: 1fr 1.4fr; }
}
.lx-field label {
    display: block;
    font-size: 0.75rem;
    font-weight: 500;
    color: #6b7280;
    margin-bottom: 0.25rem;
}
.lx-field input[type="text"] {
    width: 100%;
    border: 1px solid #d1d5db;
    border-radius: 0.5rem;
    padding: 0.5rem 0.75rem;
    font-size: 0.875rem;
    background: #fff;
}
.lx-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-top: 0.75rem;
    padding-top: 0.75rem;
    border-top: 1px solid #e5e7eb;
}
.lx-flags { display: flex; flex-wrap: wrap; gap: 0.75rem 1.25rem; align-items: center; }
.lx-flag {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
    color: #4b5563;
    font-size: 0.8125rem;
    font-weight: 500;
    cursor: pointer;
    user-select: none;
}
.lx-flag input { position: absolute; opacity: 0; pointer-events: none; width: 0; height: 0; }
.lx-flag .lx-switch {
    position: relative;
    width: 2.25rem;
    height: 1.25rem;
    border-radius: 9999px;
    background: #d1d5db;
    flex-shrink: 0;
    transition: background 0.15s ease;
}
.lx-flag .lx-switch::after {
    content: '';
    position: absolute;
    top: 0.125rem;
    left: 0.125rem;
    width: 1rem;
    height: 1rem;
    border-radius: 9999px;
    background: #fff;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.2);
    transition: transform 0.15s ease;
}
.lx-flag.is-on { color: var(--primary-color); }
.lx-flag.is-on .lx-switch { background: var(--primary-color); }
.lx-flag.is-on .lx-switch::after { transform: translateX(1rem); }
.lx-remove {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    border: 1px solid #fecaca;
    background: #fff;
    color: #dc2626;
    border-radius: 0.5rem;
    padding: 0.35rem 0.7rem;
    font-size: 0.8125rem;
    font-weight: 500;
}
.lx-remove:hover { background: #fef2f2; }
</style>

<div class="bg-white rounded-xl shadow-lg p-6 w-full">
    <h2 class="text-lg font-semibold text-gray-900">Links externos</h2>
    <p class="text-sm text-gray-600 mt-1 mb-4">Cadastre links personalizados. Depois de salvar, eles entram na <strong>Paleta</strong> da Navbar (Aluno/Professor) para arrastar na posição certa.</p>

    <p class="mb-6 text-sm text-blue-800 bg-blue-50 border border-blue-100 rounded-lg px-3 py-2">
        Ative os flags do portal desejado. O link não entra sozinho no menu — abra a Navbar e arraste da paleta para a árvore.
    </p>

    <form id="menu-links-form" method="post" action="<?= URL ?>/admin/dev/layout/save" class="space-y-4">
        <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
        <input type="hidden" name="config[menu_links_submenu]" id="menu-links-json" value="<?= htmlspecialchars(json_encode($customLinks, JSON_UNESCAPED_UNICODE)) ?>">

        <div id="menu-links-list" class="space-y-3">
            <?php if ($customLinks === []): ?>
                <div id="menu-links-empty" class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-8 text-center">
                    <p class="text-sm font-medium text-gray-800">Nenhum link cadastrado</p>
                    <p class="text-xs text-gray-500 mt-1">Use “Adicionar link” para criar o primeiro.</p>
                </div>
            <?php else: ?>
                <?php foreach ($customLinks as $link): ?>
                    <?php
                    $linkId = (string) ($link['id'] ?? '');
                    $linkNome = (string) ($link['nome'] ?? '');
                    $linkUrl = (string) ($link['url'] ?? '');
                    $onAluno = !empty($link['aluno']);
                    $onProfessor = !empty($link['professor']);
                    $onNovaGuia = !empty($link['nova_guia']);
                    ?>
                    <div class="menu-link-row lx-row" data-id="<?= htmlspecialchars($linkId) ?>">
                        <div class="lx-fields">
                            <div class="lx-field">
                                <label>Nome no menu</label>
                                <input type="text" class="menu-link-nome" placeholder="Ex.: Biblioteca digital" value="<?= htmlspecialchars($linkNome) ?>">
                            </div>
                            <div class="lx-field">
                                <label>URL</label>
                                <input type="text" class="menu-link-url" placeholder="https://... ou /caminho-interno" value="<?= htmlspecialchars($linkUrl) ?>">
                            </div>
                        </div>
                        <div class="lx-meta">
                            <div class="lx-flags">
                                <label class="lx-flag menu-link-flag <?= $onAluno ? 'is-on' : '' ?>">
                                    <input type="checkbox" class="menu-link-aluno" <?= $onAluno ? 'checked' : '' ?>>
                                    <span class="lx-switch" aria-hidden="true"></span>
                                    Aluno
                                </label>
                                <label class="lx-flag menu-link-flag <?= $onProfessor ? 'is-on' : '' ?>">
                                    <input type="checkbox" class="menu-link-professor" <?= $onProfessor ? 'checked' : '' ?>>
                                    <span class="lx-switch" aria-hidden="true"></span>
                                    Professor
                                </label>
                                <label class="lx-flag menu-link-flag <?= $onNovaGuia ? 'is-on' : '' ?>">
                                    <input type="checkbox" class="menu-link-nova-guia" <?= $onNovaGuia ? 'checked' : '' ?>>
                                    <span class="lx-switch" aria-hidden="true"></span>
                                    Nova guia
                                </label>
                            </div>
                            <button type="button" class="menu-link-remove lx-remove">
                                <i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i>
                                Remover
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-gray-100">
            <button type="button" id="add-menu-link" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50">
                <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
                Adicionar link
            </button>
            <button type="submit" class="btn-primary-custom inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90">
                Salvar links
            </button>
        </div>
    </form>
</div>
<?php endif; ?>

<script>
(function() {
    const form = document.getElementById('menu-links-form');
    const list = document.getElementById('menu-links-list');
    const addButton = document.getElementById('add-menu-link');
    const jsonInput = document.getElementById('menu-links-json');
    if (!form || !list || !addButton || !jsonInput) return;

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    function novoId() {
        if (window.crypto && crypto.getRandomValues) {
            var buf = new Uint8Array(4);
            crypto.getRandomValues(buf);
            return 'l' + Array.from(buf).map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
        }
        return 'l' + Math.random().toString(16).slice(2, 10);
    }

    function limparEmpty() {
        var empty = document.getElementById('menu-links-empty');
        if (empty) empty.remove();
    }

    function syncFlagState(flag) {
        var input = flag.querySelector('input[type="checkbox"]');
        flag.classList.toggle('is-on', !!(input && input.checked));
    }

    function bindRow(row) {
        row.querySelectorAll('.menu-link-flag').forEach(function (flag) {
            var input = flag.querySelector('input[type="checkbox"]');
            if (!input) return;
            input.addEventListener('change', function () { syncFlagState(flag); });
            syncFlagState(flag);
        });
        var btn = row.querySelector('.menu-link-remove');
        if (btn) {
            btn.addEventListener('click', function () {
                row.remove();
                if (!list.querySelector('.menu-link-row')) {
                    list.innerHTML = '<div id="menu-links-empty" class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-8 text-center"><p class="text-sm font-medium text-gray-800">Nenhum link cadastrado</p><p class="text-xs text-gray-500 mt-1">Use “Adicionar link” para criar o primeiro.</p></div>';
                }
            });
        }
    }

    function createRow(data) {
        data = data || {};
        var id = data.id || novoId();
        var row = document.createElement('div');
        row.className = 'menu-link-row lx-row';
        row.setAttribute('data-id', id);
        row.innerHTML =
            '<div class="lx-fields">' +
            '<div class="lx-field"><label>Nome no menu</label>' +
            '<input type="text" class="menu-link-nome" placeholder="Ex.: Biblioteca digital" value="' + escapeHtml(data.nome || '') + '"></div>' +
            '<div class="lx-field"><label>URL</label>' +
            '<input type="text" class="menu-link-url" placeholder="https://... ou /caminho-interno" value="' + escapeHtml(data.url || '') + '"></div>' +
            '</div>' +
            '<div class="lx-meta"><div class="lx-flags">' +
            '<label class="lx-flag menu-link-flag' + (data.aluno ? ' is-on' : '') + '"><input type="checkbox" class="menu-link-aluno"' + (data.aluno ? ' checked' : '') + '><span class="lx-switch" aria-hidden="true"></span>Aluno</label>' +
            '<label class="lx-flag menu-link-flag' + (data.professor ? ' is-on' : '') + '"><input type="checkbox" class="menu-link-professor"' + (data.professor ? ' checked' : '') + '><span class="lx-switch" aria-hidden="true"></span>Professor</label>' +
            '<label class="lx-flag menu-link-flag' + (data.nova_guia ? ' is-on' : '') + '"><input type="checkbox" class="menu-link-nova-guia"' + (data.nova_guia ? ' checked' : '') + '><span class="lx-switch" aria-hidden="true"></span>Nova guia</label>' +
            '</div>' +
            '<button type="button" class="menu-link-remove lx-remove"><i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i> Remover</button>' +
            '</div>';
        bindRow(row);
        return row;
    }

    list.querySelectorAll('.menu-link-row').forEach(bindRow);

    addButton.addEventListener('click', function () {
        limparEmpty();
        var row = createRow({ aluno: true, professor: false, nova_guia: false });
        list.appendChild(row);
        var nome = row.querySelector('.menu-link-nome');
        if (nome) nome.focus();
    });

    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var rows = list.querySelectorAll('.menu-link-row');
        var links = [];
        var invalido = false;
        rows.forEach(function (row) {
            var nome = ((row.querySelector('.menu-link-nome') || {}).value || '').trim();
            var url = ((row.querySelector('.menu-link-url') || {}).value || '').trim();
            var aluno = !!(row.querySelector('.menu-link-aluno') || {}).checked;
            var professor = !!(row.querySelector('.menu-link-professor') || {}).checked;
            var novaGuia = !!(row.querySelector('.menu-link-nova-guia') || {}).checked;
            var id = row.getAttribute('data-id') || novoId();
            if (!nome && !url) return;
            if (!nome || !url || (!aluno && !professor)) {
                invalido = true;
                return;
            }
            links.push({ id: id, nome: nome, url: url, aluno: aluno, professor: professor, nova_guia: novaGuia });
        });
        if (invalido) {
            alert('Preencha nome e URL, e ative pelo menos o flag Aluno ou Professor.');
            return;
        }
        jsonInput.value = JSON.stringify(links);
        var formData = new FormData(form);
        fetch(form.action, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data && data.success) {
                alert('Links salvos. Abra a Navbar e arraste o item da Paleta para a árvore.');
                window.location.reload();
            } else if (data && data.error) {
                alert('Erro: ' + data.error);
            } else {
                alert('Erro inesperado ao salvar links');
            }
        })
        .catch(function () { alert('Falha na conexão ao salvar links'); });
    });
})();
</script>
