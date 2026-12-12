<?php
use App\Dominio\Escola\Services\MontagemMenuProfessorService;

$menuMontagem = is_array($menu_montagem ?? null) ? $menu_montagem : MontagemMenuProfessorService::lerMontagemParaAdmin();
$menuCatalogo = is_array($menu_catalogo ?? null) ? $menu_catalogo : MontagemMenuProfessorService::catalogoParaAdmin();
$csrf = htmlspecialchars((string) ($csrf_token ?? ''));
$soMenu = !empty($somente_montagem_menu);
$sbBg = preg_match('/^#[0-9A-Fa-f]{3,8}$/', (string) ($sidebar_preview_bg ?? ''))
    ? (string) $sidebar_preview_bg
    : '#4c1d95';
$sbText = preg_match('/^#[0-9A-Fa-f]{3,8}$/', (string) ($sidebar_preview_text ?? ''))
    ? (string) $sidebar_preview_text
    : '#ffffff';
$sbBgEsc = htmlspecialchars($sbBg, ENT_QUOTES, 'UTF-8');
$sbTextEsc = htmlspecialchars($sbText, ENT_QUOTES, 'UTF-8');
$sbLogo = htmlspecialchars((string) ($sidebar_preview_logo ?? ''), ENT_QUOTES, 'UTF-8');
$sbEscola = htmlspecialchars((string) ($sidebar_preview_escola ?? 'Escola'), ENT_QUOTES, 'UTF-8');
$iconeGrupoPadrao = 'M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10';
$iconeSair = 'M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1';
$iconePadrao = 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1';

$catalogoPorChave = [];
foreach ($menuCatalogo as $itemCat) {
    $catalogoPorChave[(string) ($itemCat['chave'] ?? '')] = $itemCat;
}
?>
<?php
$aba_aparencia = 'professor';
$subaba_perfil = 'navbar';
$somente_montagem_menu = $soMenu;
$somente_montagem_aluno = false;
$somente_montagem_professor = $soMenu;
include __DIR__ . '/_aparencia_abas.php';
?>
<div class="mb-4">
    <h3 class="text-lg font-semibold text-gray-900">Navbar</h3>
    <p class="text-sm text-gray-600 mt-1">Montagem livre do menu do professor (mesma lógica do aluno). Só entram itens com módulo habilitado. Sair fica sempre no fim.</p>
</div>

<?php
$flash_message = $flash_message ?? '';
$flash_type = $flash_type ?? 'info';
if ($flash_message !== ''):
    $bg = $flash_type === 'success' ? 'bg-green-50 border-green-200 text-green-800' : ($flash_type === 'error' ? 'bg-red-50 border-red-200 text-red-800' : 'bg-blue-50 border-blue-200 text-blue-800');
?>
<div class="mb-6 p-4 rounded-lg border <?= $bg ?>"><?= htmlspecialchars((string) $flash_message) ?></div>
<?php endif; ?>

<style>
.menu-builder-drop { min-height: 2.5rem; }
.menu-builder-drop.drag-over { outline: 2px dashed #6366f1; background: rgba(99,102,241,.06); }
.menu-builder-layout {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
}
@media (min-width: 1280px) {
    .menu-builder-layout {
        flex-direction: row;
        align-items: flex-start;
    }
    .menu-builder-paleta { width: 16rem; flex: 0 0 16rem; }
    .menu-builder-arvore { flex: 1 1 auto; min-width: 0; }
    .menu-builder-previa { width: 20rem; flex: 0 0 20rem; }
}
.menu-builder-previa-card { width: 100%; }
#previa-menu-shell {
    --pv-bg: <?= $sbBgEsc ?>;
    --pv-fg: <?= $sbTextEsc ?>;
    width: 100%;
    min-width: 18rem;
    background: var(--pv-bg);
    color: var(--pv-fg);
    border-radius: 1rem;
    padding: 0.85rem 0.7rem 1rem;
    min-height: 28rem;
    max-height: 75vh;
    overflow-x: hidden;
    overflow-y: auto;
    box-sizing: border-box;
}
#previa-menu-shell .pv-logo {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.85rem;
    padding: 0 0.35rem;
}
#previa-menu-shell .pv-logo img {
    max-height: 2.25rem;
    max-width: 9rem;
    width: auto;
    object-fit: contain;
}
#previa-menu-shell .pv-logo-nome {
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    text-transform: uppercase;
    opacity: 0.95;
    line-height: 1.2;
}
#previa-menu-shell .pv-user {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    background: rgba(255,255,255,0.12);
    border-radius: 0.75rem;
    padding: 0.65rem 0.75rem;
    margin-bottom: 0.85rem;
}
#previa-menu-shell .pv-avatar {
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 9999px;
    background: rgba(255,255,255,0.2);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.7rem;
    font-weight: 700;
    flex-shrink: 0;
}
#previa-menu-shell .pv-user-txt strong {
    display: block;
    font-size: 0.8rem;
    font-weight: 600;
}
#previa-menu-shell .pv-user-txt span {
    font-size: 0.65rem;
    opacity: 0.8;
}
#previa-menu-shell .pv-nav { display: flex; flex-direction: column; gap: 0.15rem; }
#previa-menu-shell .pv-item,
#previa-menu-shell .pv-group-head,
#previa-menu-shell .pv-child,
#previa-menu-shell .pv-sair {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    width: 100%;
    box-sizing: border-box;
    padding: 0.7rem 0.85rem;
    border-radius: 0.75rem;
    color: var(--pv-fg);
    font-size: 0.875rem;
    font-weight: 500;
    line-height: 1.25;
    min-width: 0;
}
#previa-menu-shell .pv-item.is-active {
    background: rgba(255,255,255,0.2);
}
#previa-menu-shell .pv-ico {
    width: 1.35rem;
    height: 1.35rem;
    flex-shrink: 0;
    opacity: 0.95;
}
#previa-menu-shell .pv-ico svg {
    width: 100%;
    height: 100%;
    display: block;
}
#previa-menu-shell .pv-label {
    flex: 1 1 auto;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
#previa-menu-shell .pv-group {
    display: block;
    width: 100%;
    box-sizing: border-box;
    margin: 0.1rem 0;
}
#previa-menu-shell .pv-group-head {
    justify-content: flex-start;
    width: 100%;
    background: transparent;
}
#previa-menu-shell .pv-group-head .pv-chev {
    margin-left: auto;
    width: 1rem;
    height: 1rem;
    flex-shrink: 0;
    opacity: 0.9;
}
#previa-menu-shell .pv-group-body {
    margin: 0.15rem 0 0.35rem 0.85rem;
    padding-left: 0.55rem;
    border-left: 2px solid rgba(255,255,255,0.22);
    display: flex;
    flex-direction: column;
    gap: 0.05rem;
}
#previa-menu-shell .pv-child {
    padding: 0.45rem 0.65rem;
    font-size: 0.8rem;
    border-radius: 0.5rem;
}
#previa-menu-shell .pv-child .pv-ico {
    width: 1.1rem;
    height: 1.1rem;
}
#previa-menu-shell .pv-sair {
    margin-top: 0.65rem;
    color: #fecaca;
    font-weight: 600;
}
#previa-menu-shell .pv-sair .pv-ico { color: #fecaca; }
</style>

<form id="form-montagem-menu" method="post" action="<?= URL ?>/admin/dev/aparencia/professor/navbar/salvar">
    <input type="hidden" name="_token" value="<?= $csrf ?>">
    <input type="hidden" name="menu_json" id="menu_json" value="">

    <div class="menu-builder-layout">
        <aside class="menu-builder-paleta">
            <div class="bg-white rounded-xl shadow-lg p-4 sticky top-4 max-h-[80vh] overflow-y-auto">
                <h2 class="text-sm font-semibold text-gray-900 mb-1">Paleta</h2>
                <p class="text-xs text-gray-500 mb-3">Só módulos liberados. Arraste para a árvore ou para um dropdown.</p>
                <ul id="paleta-menu" class="space-y-2 min-h-[3rem]">
                    <?php foreach ($menuCatalogo as $itemCat): ?>
                        <?php
                        $chave = (string) ($itemCat['chave'] ?? '');
                        $modOk = !isset($itemCat['modulo_ok']) || !empty($itemCat['modulo_ok']);
                        $noCanvas = !empty($itemCat['no_canvas']);
                        ?>
                        <li class="paleta-item <?= $noCanvas ? 'hidden' : '' ?>"
                            draggable="<?= $modOk ? 'true' : 'false' ?>"
                            data-chave="<?= htmlspecialchars($chave) ?>"
                            data-nome="<?= htmlspecialchars((string) ($itemCat['nome'] ?? $chave)) ?>"
                            data-modulo-ok="<?= $modOk ? '1' : '0' ?>">
                            <div class="flex items-start gap-2 p-2 rounded-lg border border-dashed border-gray-300 bg-gray-50 <?= $modOk ? 'cursor-move hover:border-indigo-400' : 'opacity-50 cursor-not-allowed' ?>">
                                <span class="text-gray-400 select-none">⠿</span>
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars((string) ($itemCat['nome'] ?? $chave)) ?></p>
                                    <p class="text-[10px] text-gray-400"><?= htmlspecialchars($chave) ?><?= !$modOk ? ' · módulo off' : '' ?></p>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </aside>

        <div class="menu-builder-arvore">
            <div class="bg-white rounded-xl shadow-lg p-4 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">Árvore do menu</h2>
                        <p class="text-xs text-gray-500">Arraste para reordenar. Solte dentro de um dropdown para aninhar.</p>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" id="btn-add-grupo" class="px-3 py-2 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-sm font-medium hover:bg-indigo-100">+ Dropdown</button>
                        <button type="submit" name="restaurar" value="1" class="px-3 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm hover:bg-gray-50" data-csp-confirm="Restaurar o menu padrão do professor?">Restaurar</button>
                        <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg font-medium text-sm hover:opacity-90">Salvar</button>
                    </div>
                </div>

                <ul id="arvore-menu" class="space-y-2 menu-builder-drop min-h-[20rem] rounded-xl border border-gray-200 bg-gray-50/60 p-3">
                    <?php foreach ($menuMontagem['itens'] ?? [] as $item): ?>
                        <?php if (($item['tipo'] ?? '') === 'grupo'): ?>
                            <?php
                            $gChave = (string) ($item['chave'] ?? '');
                            $gNome = (string) ($item['nome'] ?? 'Menu');
                            ?>
                            <li class="arvore-item arvore-grupo rounded-xl border border-indigo-200 bg-white p-3" draggable="true" data-tipo="grupo" data-chave="<?= htmlspecialchars($gChave) ?>">
                                <div class="flex items-center gap-2 mb-2">
                                    <span class="text-gray-400 cursor-move">⠿</span>
                                    <input type="text" class="grupo-nome flex-1 text-sm border border-gray-300 rounded-lg px-2 py-1.5" value="<?= htmlspecialchars($gNome) ?>" placeholder="Nome do dropdown">
                                    <button type="button" class="btn-remover-item text-xs text-red-600 hover:text-red-800">Remover</button>
                                </div>
                                <ul class="grupo-filhos space-y-1 ml-4 pl-3 border-l-2 border-indigo-100 menu-builder-drop min-h-[2.5rem]">
                                    <?php foreach ($item['filhos'] ?? [] as $filho): ?>
                                        <?php
                                        $fChave = (string) ($filho['chave'] ?? '');
                                        $meta = $catalogoPorChave[$fChave] ?? null;
                                        $fNome = trim((string) ($filho['nome'] ?? ''));
                                        if ($fNome === '') {
                                            $fNome = (string) ($meta['nome'] ?? $fChave);
                                        }
                                        ?>
                                        <li class="arvore-item arvore-link flex items-center gap-2 p-2 rounded-lg border border-gray-200 bg-gray-50" draggable="true" data-tipo="link" data-chave="<?= htmlspecialchars($fChave) ?>">
                                            <span class="text-gray-400 cursor-move">⠿</span>
                                            <input type="text" class="link-nome flex-1 text-sm border border-gray-300 rounded-lg px-2 py-1" value="<?= htmlspecialchars($fNome) ?>" placeholder="<?= htmlspecialchars((string) ($meta['nome'] ?? $fChave)) ?>">
                                            <button type="button" class="btn-remover-item text-xs text-red-600">×</button>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </li>
                        <?php else: ?>
                            <?php
                            $lChave = (string) ($item['chave'] ?? '');
                            $meta = $catalogoPorChave[$lChave] ?? null;
                            $lNome = trim((string) ($item['nome'] ?? ''));
                            if ($lNome === '') {
                                $lNome = (string) ($meta['nome'] ?? $lChave);
                            }
                            ?>
                            <li class="arvore-item arvore-link flex items-center gap-2 p-2.5 rounded-xl border border-gray-200 bg-white" draggable="true" data-tipo="link" data-chave="<?= htmlspecialchars($lChave) ?>">
                                <span class="text-gray-400 cursor-move">⠿</span>
                                <input type="text" class="link-nome flex-1 text-sm border border-gray-300 rounded-lg px-2 py-1.5" value="<?= htmlspecialchars($lNome) ?>" placeholder="<?= htmlspecialchars((string) ($meta['nome'] ?? $lChave)) ?>">
                                <button type="button" class="btn-remover-item text-xs text-red-600 hover:text-red-800">Remover</button>
                            </li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="menu-builder-previa">
            <div class="menu-builder-previa-card bg-white rounded-xl shadow-lg p-4 sticky top-4">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <h2 class="text-sm font-semibold text-gray-900 shrink-0">Prévia</h2>
                    <span class="inline-flex items-center gap-1.5 text-[10px] text-gray-500 whitespace-nowrap">
                        <span class="w-3 h-3 rounded-full border border-gray-200 shrink-0" style="background:<?= $sbBgEsc ?>"></span>
                        Cor da escola
                    </span>
                </div>
                <div id="previa-menu-shell"
                     data-logo="<?= $sbLogo ?>"
                     data-escola="<?= $sbEscola ?>"
                     data-icone-grupo="<?= htmlspecialchars($iconeGrupoPadrao, ENT_QUOTES, 'UTF-8') ?>"
                     data-icone-sair="<?= htmlspecialchars($iconeSair, ENT_QUOTES, 'UTF-8') ?>"
                     data-icone-padrao="<?= htmlspecialchars($iconePadrao, ENT_QUOTES, 'UTF-8') ?>">
                    <div id="previa-menu"></div>
                </div>
                <p class="text-[11px] text-gray-400 mt-2">Após salvar, o portal usa esta árvore.</p>
            </div>
        </div>
    </div>
</form>

<script type="application/json" id="menu-catalogo-json"><?= json_encode($catalogoPorChave, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?></script>
<script>
(function () {
    var arvore = document.getElementById('arvore-menu');
    var paleta = document.getElementById('paleta-menu');
    var form = document.getElementById('form-montagem-menu');
    var menuJson = document.getElementById('menu_json');
    var previa = document.getElementById('previa-menu');
    var shell = document.getElementById('previa-menu-shell');
    var catalogo = {};
    try {
        catalogo = JSON.parse(document.getElementById('menu-catalogo-json').textContent || '{}');
    } catch (e) { catalogo = {}; }
    if (!arvore || !paleta || !form || !menuJson) return;

    var dragging = null;
    var dragFrom = null;
    var icoGrupo = (shell && shell.getAttribute('data-icone-grupo')) || '';
    var icoSair = (shell && shell.getAttribute('data-icone-sair')) || '';
    var icoPadrao = (shell && shell.getAttribute('data-icone-padrao')) || '';
    var logoUrl = (shell && shell.getAttribute('data-logo')) || '';
    var nomeEscola = (shell && shell.getAttribute('data-escola')) || 'Escola';

    function esc(s) {
        return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function svgIco(pathD) {
        var d = pathD || icoPadrao;
        return '<span class="pv-ico" aria-hidden="true"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="' + esc(d) + '"></path></svg></span>';
    }

    function chevronIco() {
        return '<span class="pv-chev" aria-hidden="true"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg></span>';
    }

    function syncPaleta() {
        var noCanvas = {};
        arvore.querySelectorAll('.arvore-link').forEach(function (el) {
            noCanvas[el.getAttribute('data-chave')] = true;
        });
        paleta.querySelectorAll('.paleta-item').forEach(function (el) {
            el.classList.toggle('hidden', !!noCanvas[el.getAttribute('data-chave')]);
        });
    }

    function filhosDiretos(el) {
        return Array.prototype.filter.call(el.children || [], function (c) {
            return c.nodeType === 1;
        });
    }

    function coletarMontagem() {
        var itens = [];
        filhosDiretos(arvore).forEach(function (el) {
            if (!el.classList.contains('arvore-item')) return;
            var tipo = el.getAttribute('data-tipo');
            if (tipo === 'grupo') {
                var filhos = [];
                var ul = el.querySelector('.grupo-filhos');
                if (ul) {
                    filhosDiretos(ul).forEach(function (f) {
                        if (!f.classList.contains('arvore-link')) return;
                        var input = f.querySelector('.link-nome');
                        filhos.push({
                            tipo: 'link',
                            chave: f.getAttribute('data-chave'),
                            nome: input ? input.value.trim() : '',
                            visivel: true
                        });
                    });
                }
                var nomeG = el.querySelector('.grupo-nome');
                itens.push({
                    tipo: 'grupo',
                    chave: el.getAttribute('data-chave'),
                    nome: nomeG ? nomeG.value.trim() : 'Menu',
                    visivel: true,
                    filhos: filhos
                });
            } else if (tipo === 'link') {
                var inputL = el.querySelector('.link-nome');
                itens.push({
                    tipo: 'link',
                    chave: el.getAttribute('data-chave'),
                    nome: inputL ? inputL.value.trim() : '',
                    visivel: true
                });
            }
        });
        return { versao: 1, itens: itens };
    }

    function syncJson() {
        menuJson.value = JSON.stringify(coletarMontagem());
    }

    function syncPrevia() {
        if (!previa) return;
        var data = coletarMontagem();
        var html = '';
        html += '<div class="pv-logo">';
        if (logoUrl) {
            html += '<img src="' + esc(logoUrl) + '" alt="">';
        }
        html += '<div class="pv-logo-nome">' + esc(nomeEscola) + '</div></div>';
        html += '<div class="pv-user"><div class="pv-avatar">PR</div><div class="pv-user-txt"><strong>Olá, Professor!</strong><span>Professor</span></div></div>';
        html += '<div class="pv-nav">';
        var primeiro = true;
        data.itens.forEach(function (item) {
            if (item.tipo === 'grupo') {
                var filhosHtml = '';
                (item.filhos || []).forEach(function (f) {
                    var meta = catalogo[f.chave];
                    if (!meta) return;
                    var nome = f.nome || meta.nome || f.chave;
                    filhosHtml += '<div class="pv-child">' + svgIco(meta.icone) + '<span class="pv-label">' + esc(nome) + '</span></div>';
                });
                if (!filhosHtml) return;
                html += '<div class="pv-group">';
                html += '<div class="pv-group-head">' + svgIco(icoGrupo) + '<span class="pv-label">' + esc(item.nome || 'Menu') + '</span>' + chevronIco() + '</div>';
                html += '<div class="pv-group-body">' + filhosHtml + '</div></div>';
            } else {
                var meta2 = catalogo[item.chave];
                if (!meta2) return;
                var cls = 'pv-item' + (primeiro ? ' is-active' : '');
                primeiro = false;
                html += '<div class="' + cls + '">' + svgIco(meta2.icone) + '<span class="pv-label">' + esc(item.nome || meta2.nome || item.chave) + '</span></div>';
            }
        });
        html += '<div class="pv-sair">' + svgIco(icoSair) + '<span class="pv-label">Sair</span></div>';
        html += '</div>';
        previa.innerHTML = html;
        syncJson();
    }

    function criarLinkEl(chave, nome) {
        var meta = catalogo[chave] || {};
        var li = document.createElement('li');
        li.className = 'arvore-item arvore-link flex items-center gap-2 p-2.5 rounded-xl border border-gray-200 bg-white';
        li.draggable = true;
        li.setAttribute('data-tipo', 'link');
        li.setAttribute('data-chave', chave);
        li.innerHTML = '<span class="text-gray-400 cursor-move">⠿</span>' +
            '<input type="text" class="link-nome flex-1 text-sm border border-gray-300 rounded-lg px-2 py-1.5" value="' + esc(nome || meta.nome || chave) + '" placeholder="' + esc(meta.nome || chave) + '">' +
            '<button type="button" class="btn-remover-item text-xs text-red-600 hover:text-red-800">Remover</button>';
        return li;
    }

    function criarGrupoEl(chave, nome) {
        var li = document.createElement('li');
        li.className = 'arvore-item arvore-grupo rounded-xl border border-indigo-200 bg-white p-3';
        li.draggable = true;
        li.setAttribute('data-tipo', 'grupo');
        li.setAttribute('data-chave', chave || ('grupo_' + Math.random().toString(36).slice(2, 8)));
        li.innerHTML = '<div class="flex items-center gap-2 mb-2">' +
            '<span class="text-gray-400 cursor-move">⠿</span>' +
            '<input type="text" class="grupo-nome flex-1 text-sm border border-gray-300 rounded-lg px-2 py-1.5" value="' + esc(nome || 'Novo menu') + '" placeholder="Nome do dropdown">' +
            '<button type="button" class="btn-remover-item text-xs text-red-600 hover:text-red-800">Remover</button>' +
            '</div><ul class="grupo-filhos space-y-1 ml-4 pl-3 border-l-2 border-indigo-100 menu-builder-drop min-h-[2.5rem]"></ul>';
        return li;
    }

    function onDragStart(e, from) {
        dragging = e.target.closest(from === 'paleta' ? '.paleta-item' : '.arvore-item');
        if (!dragging) return;
        if (from === 'paleta' && dragging.getAttribute('data-modulo-ok') === '0') {
            e.preventDefault();
            dragging = null;
            return;
        }
        dragFrom = from;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', dragging.getAttribute('data-chave') || '');
    }

    paleta.addEventListener('dragstart', function (e) { onDragStart(e, 'paleta'); });
    arvore.addEventListener('dragstart', function (e) { onDragStart(e, 'arvore'); });

    function zonaDrop(el) {
        if (!el) return null;
        var filhos = el.closest('.grupo-filhos');
        if (filhos) return filhos;
        if (el === arvore || el.closest('#arvore-menu') === arvore) return arvore;
        return null;
    }

    arvore.addEventListener('dragover', function (e) {
        e.preventDefault();
        var zone = zonaDrop(e.target);
        arvore.querySelectorAll('.drag-over').forEach(function (z) { if (z !== zone) z.classList.remove('drag-over'); });
        if (zone) zone.classList.add('drag-over');
        if (!dragging || dragFrom !== 'arvore') return;
        if (dragging.classList.contains('arvore-grupo') && zone && zone.classList.contains('grupo-filhos')) return;
        var target = e.target.closest('.arvore-item');
        if (!target || target === dragging || !zone || !zone.contains(target) && zone !== arvore) return;
        if (zone === arvore && target.parentElement !== arvore) return;
        if (zone.classList.contains('grupo-filhos') && !zone.contains(target)) return;
        var rect = target.getBoundingClientRect();
        var before = (e.clientY - rect.top) < rect.height / 2;
        var parent = target.parentElement;
        if (parent) parent.insertBefore(dragging, before ? target : target.nextSibling);
    });

    arvore.addEventListener('drop', function (e) {
        e.preventDefault();
        arvore.querySelectorAll('.drag-over').forEach(function (z) { z.classList.remove('drag-over'); });
        var zone = zonaDrop(e.target) || arvore;
        if (!dragging) return;

        if (dragFrom === 'paleta') {
            var chave = dragging.getAttribute('data-chave');
            if (arvore.querySelector('.arvore-link[data-chave="' + chave + '"]')) {
                dragging = null;
                dragFrom = null;
                return;
            }
            var nome = dragging.getAttribute('data-nome') || chave;
            var shell = criarLinkEl(chave, nome);
            if (zone.classList.contains('grupo-filhos')) {
                shell.className = 'arvore-item arvore-link flex items-center gap-2 p-2 rounded-lg border border-gray-200 bg-gray-50';
                zone.appendChild(shell);
            } else {
                var target = e.target.closest('#arvore-menu > .arvore-item');
                if (target) arvore.insertBefore(shell, target);
                else arvore.appendChild(shell);
            }
        } else if (dragFrom === 'arvore') {
            if (dragging.classList.contains('arvore-grupo')) {
                if (zone.classList.contains('grupo-filhos')) {
                    dragging = null;
                    dragFrom = null;
                    return;
                }
                if (dragging.parentElement !== arvore) arvore.appendChild(dragging);
            } else if (zone.classList.contains('grupo-filhos') && !zone.contains(dragging)) {
                dragging.className = 'arvore-item arvore-link flex items-center gap-2 p-2 rounded-lg border border-gray-200 bg-gray-50';
                zone.appendChild(dragging);
            } else if (zone === arvore && dragging.parentElement !== arvore) {
                dragging.className = 'arvore-item arvore-link flex items-center gap-2 p-2.5 rounded-xl border border-gray-200 bg-white';
                arvore.appendChild(dragging);
            }
        }
        dragging = null;
        dragFrom = null;
        syncPaleta();
        syncPrevia();
    });

    arvore.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-remover-item');
        if (!btn) return;
        var item = btn.closest('.arvore-item');
        if (item) item.remove();
        syncPaleta();
        syncPrevia();
    });

    arvore.addEventListener('input', function () { syncPrevia(); });

    var btnGrupo = document.getElementById('btn-add-grupo');
    if (btnGrupo) {
        btnGrupo.addEventListener('click', function () {
            arvore.appendChild(criarGrupoEl(null, 'Novo menu'));
            syncPrevia();
        });
    }

    form.addEventListener('submit', function () { syncJson(); });

    syncPaleta();
    syncPrevia();
})();
</script>
