<?php
$filtros = is_array($filtros ?? null) ? $filtros : [];
$filtro = $filtros['filtro'] ?? [];
$anos = $filtros['anos'] ?? [];
$cursos = $filtros['cursos'] ?? [];
$series = $filtros['series'] ?? [];
$turmas = $filtros['turmas'] ?? [];
$turnos = $filtros['turnos'] ?? [];
$widgets = $filtros['widgets'] ?? [];
$widgetUrl = (string) ($widget_url ?? (URL . '/admin/dashboard/widget'));
$filtrosUrl = (string) ($filtros_url ?? (URL . '/admin/dashboard/filtros'));
$alunosOnline = (int) ($alunos_online ?? 0);
$alertasNovos = $alertas_novos ?? null;
$aulasOnline = is_array($aulas_online ?? null) ? $aulas_online : [];

$visivelAdmin = static fn (string $k): bool => \App\Dominio\Escola\Services\MontagemDashboardService::visivel('admin', $k);
$ordemCustom = \App\Dominio\Escola\Services\MontagemDashboardService::ordemPersonalizada('admin');
$tem = static fn (string $k): bool => in_array($k, $widgets, true) && $visivelAdmin($k);
$card = 'bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 min-w-0';
$selectPill = 'border-0 bg-transparent py-1 pl-0 pr-7 text-sm font-semibold text-slate-900 focus:outline-none focus:ring-0 cursor-pointer';

$filtrosExtrasAtivos = ((int) ($filtro['curso_id'] ?? 0) > 0)
    || ((int) ($filtro['serie_id'] ?? 0) > 0)
    || (($filtro['turno'] ?? '') !== '');

$anoDash = (int) date('Y');
foreach ($anos as $anoRow) {
    if ((int) ($filtro['ano_letivo_id'] ?? 0) === (int) ($anoRow['id'] ?? 0)) {
        $anoDash = (int) ($anoRow['ano'] ?? $anoDash);
        break;
    }
}
?>

<div class="mb-4">
    <h1 id="admin-page-title" class="text-2xl font-bold tracking-tight text-slate-900"><?= htmlspecialchars((string) ($page_heading ?? 'Visão da Escola')) ?></h1>
    <p class="mt-0.5 text-xs text-slate-500"><?= htmlspecialchars((string) ($page_subtitle ?? 'Acompanhe o desempenho acadêmico e a rotina da escola.')) ?></p>
</div>

<div id="dash-filtros-anchor" class="mb-4">
<form id="dash-filtros" class="relative rounded-2xl border border-slate-200 bg-white px-4 py-3" method="get">
    <div class="flex flex-wrap items-end gap-x-4 gap-y-3">
    <div class="grid min-w-0 flex-1 basis-[28rem] grid-cols-1 gap-3 sm:grid-cols-3">
    <label class="min-w-0">
        <span class="mb-1 block text-xs text-slate-500">Ano letivo</span>
        <select name="ano_letivo_id" class="<?= $selectPill ?> w-full">
            <?php foreach ($anos as $ano): ?>
                <option value="<?= (int) $ano['id'] ?>" <?= ((int) ($filtro['ano_letivo_id'] ?? 0) === (int) $ano['id']) ? 'selected' : '' ?>>
                    <?= (int) $ano['ano'] ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="min-w-0">
        <span class="mb-1 block text-xs text-slate-500" data-periodo-label>Período</span>
        <select name="bimestre" class="<?= $selectPill ?> w-full">
            <?php echo \App\Core\PeriodoLetivo::optionsHtml($anoDash, (int) ($filtro['bimestre'] ?? 0)); ?>
        </select>
    </label>
    <label class="min-w-0">
        <span class="mb-1 block text-xs text-slate-500">Turma</span>
        <select name="turma_id" class="<?= $selectPill ?> w-full">
            <option value="">Todas as turmas</option>
            <?php foreach ($turmas as $t): ?>
                <option value="<?= (int) $t['id'] ?>" <?= ((int) ($filtro['turma_id'] ?? 0) === (int) $t['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string) $t['nome']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    </div>
    <div class="flex shrink-0 items-center justify-end gap-3">
    <button type="submit" class="btn-primary-custom inline-flex items-center rounded-xl px-4 py-2.5 text-sm font-semibold">Aplicar filtros</button>
    <button type="button" id="dash-atualizar" title="Recalcula os blocos agora, sem usar os números guardados" class="inline-flex items-center px-1 py-2.5 text-sm font-medium text-slate-600 hover:text-slate-900">Atualizar dados</button>
    <button type="button" id="dash-mais-filtros" class="inline-flex items-center gap-1.5 px-1 py-2.5 text-sm font-medium text-slate-600 hover:text-slate-900">
        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6h18M6 12h12M10 18h4"></path>
        </svg>
        <span id="dash-mais-filtros-rotulo"><?= $filtrosExtrasAtivos ? 'Menos filtros' : 'Mais filtros' ?></span>
    </button>
    </div>
    </div>
    <div id="dash-filtros-extra" class="<?= $filtrosExtrasAtivos ? '' : 'hidden' ?> absolute right-0 top-full z-40 mt-2 w-[32rem] max-w-[calc(100vw-2rem)] rounded-2xl border border-slate-200 bg-white p-4 shadow-lg">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1">Curso</label>
                <select name="curso_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white text-sm">
                    <option value="">Toda a escola</option>
                    <?php foreach ($cursos as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= ((int) ($filtro['curso_id'] ?? 0) === (int) $c['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $c['nome']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1">Série</label>
                <select name="serie_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white text-sm">
                    <option value="">Todas</option>
                    <?php foreach ($series as $s): ?>
                        <option value="<?= (int) $s['id'] ?>" <?= ((int) ($filtro['serie_id'] ?? 0) === (int) $s['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $s['nome']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1">Turno</label>
                <select name="turno" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white text-sm">
                    <option value="">Todos</option>
                    <?php foreach ($turnos as $valor => $label): ?>
                        <option value="<?= htmlspecialchars((string) $valor) ?>" <?= (($filtro['turno'] ?? '') === $valor) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>
</form>
</div>

<?php if (\App\Dominio\Escola\Services\MontagemDashboardService::montagemV2Ativa('admin')): ?>
<?php include __DIR__ . '/_montagem_v2.php'; ?>
<?php else: ?>
<?php if (!$ordemCustom && $visivelAdmin('avisos') && ($alunosOnline > 0 || (int) $alertasNovos > 0)): ?>
<?php include __DIR__ . '/_bloco_avisos.php'; ?>
<?php endif; ?>

<?php if (!$ordemCustom && $visivelAdmin('aulas_online') && $aulasOnline !== []): ?>
<?php include __DIR__ . '/_bloco_aulas.php'; ?>
<?php endif; ?>

<div id="dash-gestao-root"
     class="<?= $ordemCustom ? 'flex flex-col gap-4' : '' ?>"
     data-widget-url="<?= htmlspecialchars($widgetUrl) ?>"
     data-filtros-url="<?= htmlspecialchars($filtrosUrl) ?>"
     data-base-url="<?= htmlspecialchars(URL) ?>">
<?php if ($ordemCustom): ?>
<?php include __DIR__ . '/_montagem_linear.php'; ?>
<?php else: ?>

    <?php if ($tem('kpis')): ?>
    <div data-widget="kpis" class="mb-4"><?php include __DIR__ . '/_skeleton_cards.php'; ?></div>
    <?php endif; ?>

    <div class="grid grid-cols-1 2xl:grid-cols-5 gap-4 mb-4">
        <?php if ($tem('evolucao')): ?>
        <div data-widget="evolucao" class="<?= $card ?> <?= $tem('desempenho') ? '2xl:col-span-3' : '2xl:col-span-5' ?> min-h-[320px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <?php endif; ?>
        <?php if ($tem('desempenho')): ?>
        <div id="dash-slot-disciplinas" class="<?= $card ?> 2xl:col-span-2 min-h-[320px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <?php endif; ?>
    </div>

    <?php if ($tem('desempenho') || $tem('frequencia_hoje')): ?>
    <div class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-4 mb-4">
        <?php if ($tem('desempenho')): ?>
        <div id="dash-slot-distribuicao" class="<?= $card ?> min-h-[280px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <div id="dash-slot-situacao" class="<?= $card ?> self-start"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <?php endif; ?>
        <?php if ($tem('frequencia_hoje')): ?>
        <div data-widget="frequencia_hoje" class="<?= $card ?> min-h-[280px] <?= $tem('desempenho') ? 'md:col-span-2 2xl:col-span-1' : 'md:col-span-2 2xl:col-span-3' ?>"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php
    $blocoInferior = ($tem('atencao_pedagogica') ? 1 : 0) + ($tem('calendario') ? 1 : 0) + ($tem('ocorrencias') ? 1 : 0);
    $atencaoLarga = $tem('atencao_pedagogica') && $blocoInferior > 1;
    $empilharLado = $atencaoLarga && $tem('calendario') && $tem('ocorrencias');
    ?>
    <?php if ($blocoInferior > 0): ?>
    <div class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-4 mb-4">
        <?php if ($tem('atencao_pedagogica')): ?>
        <div data-widget="atencao_pedagogica" class="<?= $card ?> min-h-[280px] <?= $blocoInferior === 1 ? 'md:col-span-2 2xl:col-span-3' : 'md:col-span-2 2xl:col-span-2' ?>"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <?php endif; ?>
        <?php if ($empilharLado): ?>
        <div class="flex min-w-0 flex-col gap-4">
            <div data-widget="calendario" class="<?= $card ?> self-start"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
            <div data-widget="ocorrencias" class="<?= $card ?> min-h-[140px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        </div>
        <?php else: ?>
        <?php if ($tem('calendario')): ?>
        <div data-widget="calendario" class="<?= $card ?> min-h-[280px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <?php endif; ?>
        <?php if ($tem('ocorrencias')): ?>
        <div data-widget="ocorrencias" class="<?= $card ?> min-h-[280px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($tem('desempenho')): ?>
    <div data-widget="desempenho" class="hidden" aria-hidden="true"></div>
    <?php endif; ?>

    <?php if ($tem('pendencias')): ?>
    <div class="mb-4">
        <h3 class="text-sm font-semibold text-gray-900 mb-1">Para fazer</h3>
        <p class="text-xs text-gray-500 mb-3">Diários e ocorrências: últimos 7 dias. Notas: período selecionado.</p>
        <div data-widget="pendencias"><?php include __DIR__ . '/_skeleton_cards.php'; ?></div>
    </div>
    <?php endif; ?>

    <?php if ($tem('avaliacoes') || $tem('conselho') || $tem('matriculas') || $tem('alunos_em_risco')): ?>
    <div class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-4 mb-4">
        <?php if ($tem('avaliacoes')): ?>
        <div data-widget="avaliacoes" class="<?= $card ?> min-h-[180px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <?php endif; ?>
        <?php if ($tem('conselho')): ?>
        <div data-widget="conselho" class="<?= $card ?> min-h-[180px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <?php endif; ?>
        <?php if ($tem('matriculas')): ?>
        <div data-widget="matriculas" class="<?= $card ?> min-h-[180px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <?php endif; ?>
        <?php if ($tem('alunos_em_risco')): ?>
        <div data-widget="alunos_em_risco" class="<?= $card ?> min-h-[180px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>
</div>
<?php endif; /* fim: Visão da Escola de hoje (sem montagem v2) */ ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>
<script src="<?= URL ?>/public/static/js/dashboard-gestao.js?v=15"></script>
<script>
(() => {
    const countEl = document.getElementById('alunos-online-count');
    if (!countEl) return;
    const applyWsCount = (data) => {
        const escola = window.EDUCATUDO_WS?.escola;
        if (!escola || !data || !data[escola]) return false;
        const alunos = Number(data[escola]?.alunos ?? 0);
        countEl.textContent = Number.isFinite(alunos) ? String(alunos) : '0';
        return true;
    };
    const bindWebsocketPresence = () => {
        if (!window.EDUCATUDO_WS) {
            setTimeout(bindWebsocketPresence, 500);
            return;
        }
        const prevHandler = window.EDUCATUDO_WS.onMasterUpdate;
        window.EDUCATUDO_WS.onMasterUpdate = (data) => {
            if (typeof prevHandler === 'function') prevHandler(data);
            applyWsCount(data);
        };
        if (window.EDUCATUDO_WS.lastUpdate) applyWsCount(window.EDUCATUDO_WS.lastUpdate);
    };
    bindWebsocketPresence();
    // Ao vivo pelo WebSocket de presença (acima). O servidor só é consultado uma vez, para o número inicial;
    // sem WebSocket na escola, a consulta se repete a cada minuto. Nada de conexão aberta prendendo o PHP.
    const fallbackUrl = '<?= URL ?>/admin/api/alunos-online';
    const updateCount = (payload) => {
        const total = Number(payload?.total ?? 0);
        countEl.textContent = Number.isFinite(total) ? String(total) : '0';
    };
    const buscarUmaVez = () => fetch(fallbackUrl, { credentials: 'same-origin' })
        .then((r) => r.json())
        .then((payload) => {
            if (!(window.EDUCATUDO_WS?.lastUpdate && applyWsCount(window.EDUCATUDO_WS.lastUpdate))) updateCount(payload);
        })
        .catch(() => {});
    buscarUmaVez();
    // O componente do WebSocket entra no fim do layout: decide o repique só depois da página inteira.
    const decidirRepique = () => { if (!window.EDUCATUDO_WS?.enabled) setInterval(buscarUmaVez, 60000); };
    if (document.readyState === 'complete') decidirRepique(); else window.addEventListener('load', decidirRepique);
})();
</script>
