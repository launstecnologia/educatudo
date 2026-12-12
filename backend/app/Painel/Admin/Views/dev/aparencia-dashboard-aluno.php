<?php
use App\Dominio\Escola\Services\MontagemDashboardService;

$blocos = is_array($blocos ?? null) ? $blocos : MontagemDashboardService::lerAluno();
$layoutAluno = is_array($layout_aluno ?? null) ? $layout_aluno : MontagemDashboardService::lerLayoutAluno();
$presetsColunas = is_array($presets_colunas ?? null) ? $presets_colunas : MontagemDashboardService::presetsColunas();
$csrf = htmlspecialchars((string) ($csrf_token ?? ''));
$primary_color = $primary_color ?? ($config_layout['primary_color'] ?? '#3b82f6');
$soMontagem = !empty($somente_montagem_aluno);

$dashboard_preview = true;
$stats = [
    'total_exercicios_realizados' => 12,
    'total_redacoes' => 3,
    'total_interacoes_chat' => 8,
    'media_acertos' => 74,
];
$limites_diarios = [
    'exercicios' => ['usado' => 2, 'limite' => 10],
    'tema' => ['usado' => 1, 'limite' => 3],
    'correcao' => ['usado' => 0, 'limite' => 5],
    'chat' => ['usado' => 3, 'limite' => 10],
];
$jornadas_abertas_count = 2;
$mural_recados_nao_lidos_count = 1;
$mural_recados_nao_vistos = [['id' => 1], ['id' => 2]];
$jornada_redacao_pendentes_count = 4;
$dashboard_async = false;
$jornadas_habilitadas = true;
$jornadas_ativas = [];
$aulas_online = [];
$dashboard_sliders = [];
$provas_para_fazer = [];
$minicursos_andamento = [];
$agenda_eventos = [];
$agenda_ano = (int) date('Y');
$agenda_mes = (int) date('n');
$aluno = ['turma_id' => 0, 'turma_nome' => '1A'];

$widgetsDir = __DIR__ . '/../../../Aluno/Views/partials/dashboard';
$blocosPorChave = [];
foreach ($blocos as $b) {
    $blocosPorChave[(string) ($b['chave'] ?? '')] = $b;
}

$presetLabels = [
    '1' => '1 card (largura total)',
    '2' => '2 cards (50 / 50)',
    '2_8_4' => '2 cards (66 / 33)',
    '2_4_8' => '2 cards (33 / 66)',
    '2_9_3' => '2 cards (75 / 25)',
    '2_3_9' => '2 cards (25 / 75)',
    '3' => '3 cards',
    '3_3_6_3' => '3 cards (25 / 50 / 25)',
    '4' => '4 cards',
];
?>
<?php
$aba_aparencia = 'aluno';
$subaba_perfil = 'tela-inicial';
$somente_montagem_aluno = $soMontagem;
include __DIR__ . '/_aparencia_abas.php';
?>
<div class="mb-4">
    <h3 class="text-lg font-semibold text-gray-900">Tela Inicial</h3>
    <p class="text-sm text-gray-600 mt-1">Cada linha decide quantos cards aparecem lado a lado. Quer um card sozinho (ex.: Agenda)? Use <strong>1 card</strong>. Quer dois (ex.: Exercícios + Redações)? Use <strong>2 cards (50 / 50)</strong> e solte um widget em cada coluna.</p>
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
.montagem-linha {
    display: grid;
    grid-template-columns: repeat(12, minmax(0, 1fr));
    gap: 0.75rem;
}
.montagem-coluna {
    min-height: 7rem;
}
.montagem-coluna.drag-over {
    outline: 2px dashed #6366f1;
    outline-offset: 2px;
    background: rgba(99, 102, 241, 0.06);
}
.canvas-item .widget-shell > .mb-6,
.canvas-item .widget-shell > .mb-6.md\:mb-8,
.canvas-item .widget-shell > [class*="mb-6"] {
    margin-bottom: 0 !important;
}
.span-1 { grid-column: span 1; } .span-2 { grid-column: span 2; } .span-3 { grid-column: span 3; }
.span-4 { grid-column: span 4; } .span-5 { grid-column: span 5; } .span-6 { grid-column: span 6; }
.span-7 { grid-column: span 7; } .span-8 { grid-column: span 8; } .span-9 { grid-column: span 9; }
.span-10 { grid-column: span 10; } .span-11 { grid-column: span 11; } .span-12 { grid-column: span 12; }
@media (max-width: 767px) {
    .montagem-linha > .montagem-coluna { grid-column: 1 / -1 !important; }
}
</style>

<form id="form-montagem-aluno" method="post" action="<?= URL ?>/admin/dev/aparencia/dashboard/salvar">
    <input type="hidden" name="_token" value="<?= $csrf ?>">
    <input type="hidden" name="perfil" value="aluno">
    <input type="hidden" name="layout_json" id="layout_json" value="">

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
        <aside class="xl:col-span-3">
            <div class="bg-white rounded-xl shadow-lg p-4 sticky top-4 max-h-[80vh] overflow-y-auto">
                <h2 class="text-sm font-semibold text-gray-900 mb-1">Paleta</h2>
                <p class="text-xs text-gray-500 mb-3">Arraste para uma coluna. <?= count($blocos) ?> widgets no catálogo.</p>
                <ul id="paleta-widgets" class="space-y-2 min-h-[4rem]">
                    <?php foreach ($blocos as $bloco): ?>
                        <?php
                        $chave = (string) ($bloco['chave'] ?? '');
                        $modOk = !isset($bloco['modulo_ok']) || !empty($bloco['modulo_ok']);
                        $tam = (string) ($bloco['tamanho'] ?? 'faixa');
                        ?>
                        <li class="paleta-item"
                            draggable="<?= $modOk ? 'true' : 'false' ?>"
                            data-chave="<?= htmlspecialchars($chave) ?>"
                            data-nome="<?= htmlspecialchars((string) ($bloco['nome'] ?? '')) ?>"
                            data-tamanho="<?= htmlspecialchars($tam) ?>"
                            data-modulo-ok="<?= $modOk ? '1' : '0' ?>">
                            <div class="flex items-start gap-2 p-2.5 rounded-lg border border-dashed border-gray-300 bg-gray-50 <?= $modOk ? 'cursor-move hover:border-indigo-400' : 'cursor-not-allowed opacity-50' ?>">
                                <span class="text-gray-400 select-none mt-0.5" aria-hidden="true">⠿</span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars((string) ($bloco['nome'] ?? '')) ?></p>
                                    <p class="text-xs text-gray-500"><?= htmlspecialchars((string) ($bloco['descricao'] ?? '')) ?></p>
                                    <p class="text-[10px] uppercase tracking-wide text-gray-400 mt-1"><?= htmlspecialchars($tam) ?><?= !empty($bloco['modulo']) ? ' · ' . htmlspecialchars((string) $bloco['modulo']) : '' ?></p>
                                    <?php if (!$modOk): ?>
                                        <p class="text-xs text-amber-600 mt-1">Módulo desligado nesta escola</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </aside>

        <div class="xl:col-span-9">
            <div class="bg-white rounded-xl shadow-lg p-4 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">Prévia da Inicial</h2>
                        <p class="text-xs text-gray-500">Adicione uma linha, escolha as proporções e solte widgets nas colunas.</p>
                    </div>
                    <div class="flex gap-2 shrink-0">
                        <button type="submit" name="restaurar" value="1" class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm hover:bg-gray-50" data-csp-confirm="Restaurar a montagem padrão da Inicial?">Restaurar padrão</button>
                        <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg font-medium text-sm hover:opacity-90">Salvar montagem</button>
                    </div>
                </div>

                <div class="mb-4 p-3 rounded-xl border border-indigo-100 bg-indigo-50/50">
                    <p class="text-xs font-semibold text-indigo-900 mb-2">Adicionar linha</p>
                    <div class="flex flex-wrap gap-2" id="presets-linha">
                        <?php foreach ($presetsColunas as $presetKey => $spans): ?>
                            <button type="button"
                                    class="btn-add-linha px-3 py-1.5 rounded-lg border border-indigo-200 bg-white text-xs font-medium text-indigo-700 hover:bg-indigo-50"
                                    data-spans="<?= htmlspecialchars(implode(',', $spans)) ?>"
                                    title="<?= htmlspecialchars(implode(' + ', $spans)) ?>">
                                <?= htmlspecialchars($presetLabels[$presetKey] ?? $presetKey) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div id="canvas-linhas" class="space-y-4 min-h-[28rem]">
                    <?php foreach ($layoutAluno['linhas'] ?? [] as $idxLinha => $linha): ?>
                        <?php $colunas = is_array($linha['colunas'] ?? null) ? $linha['colunas'] : []; ?>
                        <section class="montagem-row rounded-xl border border-gray-200 bg-gray-50/80 p-3" data-linha="<?= (int) $idxLinha ?>">
                            <div class="flex items-center justify-between gap-2 mb-3">
                                <p class="text-xs font-semibold text-gray-600">Linha <?= (int) $idxLinha + 1 ?></p>
                                <button type="button" class="btn-remover-linha text-xs text-red-600 hover:text-red-800">Remover linha</button>
                            </div>
                            <div class="montagem-linha">
                                <?php foreach ($colunas as $idxCol => $col): ?>
                                    <?php
                                    $span = max(1, min(12, (int) ($col['span'] ?? 12)));
                                    $widgetsCol = is_array($col['widgets'] ?? null) ? $col['widgets'] : [];
                                    ?>
                                    <div class="montagem-coluna span-<?= $span ?> rounded-xl border border-dashed border-gray-300 bg-white/70 p-2 space-y-2"
                                         data-span="<?= $span ?>"
                                         data-col="<?= (int) $idxCol ?>">
                                        <p class="text-[10px] uppercase tracking-wide text-gray-400 px-1">Coluna · <?= $span ?>/12</p>
                                        <div class="coluna-widgets space-y-2 min-h-[4rem]">
                                            <?php foreach ($widgetsCol as $chaveW): ?>
                                                <?php
                                                $chaveW = (string) $chaveW;
                                                if ($chaveW === '' || !isset($blocosPorChave[$chaveW])) {
                                                    continue;
                                                }
                                                $bloco = $blocosPorChave[$chaveW];
                                                $modOk = !isset($bloco['modulo_ok']) || !empty($bloco['modulo_ok']);
                                                $tam = (string) ($bloco['tamanho'] ?? MontagemDashboardService::tamanhoWidget($chaveW));
                                                $widget_chave = $chaveW;
                                                ?>
                                                <div class="canvas-item relative group rounded-xl ring-1 ring-transparent hover:ring-indigo-300 transition"
                                                     draggable="true"
                                                     data-chave="<?= htmlspecialchars($chaveW) ?>"
                                                     data-tamanho="<?= htmlspecialchars($tam) ?>"
                                                     data-modulo-ok="<?= $modOk ? '1' : '0' ?>">
                                                    <div class="absolute -top-2 -right-2 z-20 flex gap-1 opacity-0 group-hover:opacity-100 transition">
                                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-600 text-white shadow cursor-move">⠿</span>
                                                        <button type="button" class="btn-remover-widget inline-flex items-center justify-center w-6 h-6 rounded-full bg-white border border-gray-300 text-gray-600 text-xs shadow hover:bg-red-50 hover:text-red-600" title="Remover" aria-label="Remover">×</button>
                                                    </div>
                                                    <div class="widget-shell pointer-events-none select-none <?= $modOk ? '' : 'opacity-40' ?>">
                                                        <?php include $widgetsDir . '/incluir-widget.php'; ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>

                <div id="canvas-vazio" class="hidden text-center py-16 text-sm text-gray-400 border-2 border-dashed border-gray-200 rounded-xl mt-4">
                    Adicione uma linha (ex.: 66/33) e arraste calendário e grade para as colunas.
                </div>
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    var canvas = document.getElementById('canvas-linhas');
    var paleta = document.getElementById('paleta-widgets');
    var form = document.getElementById('form-montagem-aluno');
    var layoutInput = document.getElementById('layout_json');
    var vazio = document.getElementById('canvas-vazio');
    var presets = document.getElementById('presets-linha');
    if (!canvas || !paleta || !form || !layoutInput) return;

    var dragging = null;
    var dragFrom = null;

    function renumerarLinhas() {
        canvas.querySelectorAll('.montagem-row').forEach(function (row, i) {
            row.setAttribute('data-linha', String(i));
            var label = row.querySelector('p.text-xs.font-semibold');
            if (label) label.textContent = 'Linha ' + (i + 1);
        });
    }

    function syncVazio() {
        var rows = canvas.querySelectorAll('.montagem-row');
        if (vazio) vazio.classList.toggle('hidden', rows.length > 0);
    }

    function syncPaleta() {
        var noCanvas = {};
        canvas.querySelectorAll('.canvas-item').forEach(function (el) {
            noCanvas[el.getAttribute('data-chave')] = true;
        });
        paleta.querySelectorAll('.paleta-item').forEach(function (el) {
            var chave = el.getAttribute('data-chave');
            el.classList.toggle('hidden', !!noCanvas[chave]);
        });
    }

    function syncLayoutJson() {
        var linhas = [];
        canvas.querySelectorAll('.montagem-row').forEach(function (row) {
            var colunas = [];
            row.querySelectorAll('.montagem-coluna').forEach(function (col) {
                var widgets = [];
                col.querySelectorAll('.canvas-item').forEach(function (item) {
                    var c = item.getAttribute('data-chave');
                    if (c) widgets.push(c);
                });
                colunas.push({
                    span: parseInt(col.getAttribute('data-span') || '12', 10) || 12,
                    widgets: widgets
                });
            });
            if (colunas.length) linhas.push({ colunas: colunas });
        });
        layoutInput.value = JSON.stringify({ versao: 2, linhas: linhas });
    }

    function cloneCanvasShell(paletaItem) {
        var chave = paletaItem.getAttribute('data-chave');
        var tamanho = paletaItem.getAttribute('data-tamanho') || 'faixa';
        var modOk = paletaItem.getAttribute('data-modulo-ok') === '1';
        var nome = paletaItem.getAttribute('data-nome') || chave;
        var wrap = document.createElement('div');
        wrap.className = 'canvas-item relative group rounded-xl ring-1 ring-transparent hover:ring-indigo-300 transition';
        wrap.draggable = true;
        wrap.setAttribute('data-chave', chave);
        wrap.setAttribute('data-tamanho', tamanho);
        wrap.setAttribute('data-modulo-ok', modOk ? '1' : '0');
        wrap.innerHTML =
            '<div class="absolute -top-2 -right-2 z-20 flex gap-1 opacity-0 group-hover:opacity-100 transition">' +
            '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-600 text-white shadow cursor-move">⠿</span>' +
            '<button type="button" class="btn-remover-widget inline-flex items-center justify-center w-6 h-6 rounded-full bg-white border border-gray-300 text-gray-600 text-xs shadow hover:bg-red-50 hover:text-red-600" title="Remover" aria-label="Remover">×</button>' +
            '</div>' +
            '<div class="widget-shell pointer-events-none select-none ' + (modOk ? '' : 'opacity-40') + '">' +
            '<div class="bg-white rounded-xl border border-indigo-100 p-4 shadow-sm">' +
            '<p class="text-sm font-semibold text-gray-900">' + String(nome).replace(/</g, '&lt;') + '</p>' +
            '<p class="text-xs text-gray-500 mt-1">Salve e recarregue para ver a prévia completa.</p>' +
            '</div></div>';
        return wrap;
    }

    function criarLinha(spans) {
        var row = document.createElement('section');
        row.className = 'montagem-row rounded-xl border border-gray-200 bg-gray-50/80 p-3';
        var head = document.createElement('div');
        head.className = 'flex items-center justify-between gap-2 mb-3';
        head.innerHTML = '<p class="text-xs font-semibold text-gray-600">Linha</p>' +
            '<button type="button" class="btn-remover-linha text-xs text-red-600 hover:text-red-800">Remover linha</button>';
        row.appendChild(head);
        var grid = document.createElement('div');
        grid.className = 'montagem-linha';
        spans.forEach(function (span, idx) {
            var col = document.createElement('div');
            col.className = 'montagem-coluna span-' + span + ' rounded-xl border border-dashed border-gray-300 bg-white/70 p-2 space-y-2';
            col.setAttribute('data-span', String(span));
            col.setAttribute('data-col', String(idx));
            col.innerHTML = '<p class="text-[10px] uppercase tracking-wide text-gray-400 px-1">Coluna · ' + span + '/12</p>' +
                '<div class="coluna-widgets space-y-2 min-h-[4rem]"></div>';
            grid.appendChild(col);
        });
        row.appendChild(grid);
        canvas.appendChild(row);
        renumerarLinhas();
        syncVazio();
        syncLayoutJson();
    }

    function onDragStart(e, from) {
        dragging = e.target.closest(from === 'canvas' ? '.canvas-item' : '.paleta-item');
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
    canvas.addEventListener('dragstart', function (e) { onDragStart(e, 'canvas'); });

    canvas.addEventListener('dragover', function (e) {
        e.preventDefault();
        var col = e.target.closest('.montagem-coluna');
        canvas.querySelectorAll('.montagem-coluna.drag-over').forEach(function (c) {
            if (c !== col) c.classList.remove('drag-over');
        });
        if (col) col.classList.add('drag-over');
        if (!dragging || dragFrom !== 'canvas') return;
        var zone = e.target.closest('.coluna-widgets');
        var target = e.target.closest('.canvas-item');
        if (!zone || !target || target === dragging) return;
        var rect = target.getBoundingClientRect();
        var before = (e.clientY - rect.top) < rect.height / 2;
        zone.insertBefore(dragging, before ? target : target.nextSibling);
    });

    canvas.addEventListener('dragleave', function (e) {
        var col = e.target.closest('.montagem-coluna');
        if (col && !col.contains(e.relatedTarget)) col.classList.remove('drag-over');
    });

    canvas.addEventListener('drop', function (e) {
        e.preventDefault();
        var col = e.target.closest('.montagem-coluna');
        canvas.querySelectorAll('.montagem-coluna.drag-over').forEach(function (c) {
            c.classList.remove('drag-over');
        });
        if (!dragging || !col) {
            dragging = null;
            dragFrom = null;
            return;
        }
        var zone = col.querySelector('.coluna-widgets');
        if (!zone) {
            dragging = null;
            dragFrom = null;
            return;
        }
        if (dragFrom === 'paleta') {
            var chave = dragging.getAttribute('data-chave');
            if (canvas.querySelector('.canvas-item[data-chave="' + chave + '"]')) {
                dragging = null;
                dragFrom = null;
                return;
            }
            var shell = cloneCanvasShell(dragging);
            var target = e.target.closest('.canvas-item');
            if (target && zone.contains(target)) {
                zone.insertBefore(shell, target);
            } else {
                zone.appendChild(shell);
            }
        } else if (dragFrom === 'canvas') {
            var target2 = e.target.closest('.canvas-item');
            if (target2 && zone.contains(target2) && target2 !== dragging) {
                var rect = target2.getBoundingClientRect();
                var before = (e.clientY - rect.top) < rect.height / 2;
                zone.insertBefore(dragging, before ? target2 : target2.nextSibling);
            } else if (!zone.contains(dragging)) {
                zone.appendChild(dragging);
            }
        }
        dragging = null;
        dragFrom = null;
        syncPaleta();
        syncLayoutJson();
    });

    canvas.addEventListener('click', function (e) {
        var btnLinha = e.target.closest('.btn-remover-linha');
        if (btnLinha) {
            var row = btnLinha.closest('.montagem-row');
            if (row) row.remove();
            renumerarLinhas();
            syncPaleta();
            syncVazio();
            syncLayoutJson();
            return;
        }
        var btn = e.target.closest('.btn-remover-widget');
        if (!btn) return;
        var item = btn.closest('.canvas-item');
        if (item) item.remove();
        syncPaleta();
        syncLayoutJson();
    });

    if (presets) {
        presets.addEventListener('click', function (e) {
            var btn = e.target.closest('.btn-add-linha');
            if (!btn) return;
            var spans = String(btn.getAttribute('data-spans') || '12')
                .split(',')
                .map(function (s) { return parseInt(s, 10) || 12; })
                .filter(function (n) { return n > 0; });
            if (!spans.length) spans = [12];
            criarLinha(spans);
        });
    }

    form.addEventListener('submit', function () {
        syncLayoutJson();
    });

    syncPaleta();
    syncVazio();
    syncLayoutJson();
    renumerarLinhas();
})();
</script>
