<?php
$turmas = $turmas ?? [];
$csrf_token = $csrf_token ?? '';

$statsTurmas = $stats_turmas ?? [];
$totalTurmas = (int)($statsTurmas['total_turmas'] ?? count($turmas));
$turmasAtivas = (int)($statsTurmas['turmas_ativas'] ?? 0);
$totalAlunos = (int)($statsTurmas['total_alunos'] ?? 0);
$mediaAlunos = $statsTurmas['media_alunos'] ?? 0;

$series = $series ?? [];
$cursos = $cursos ?? [];
$cursosNovo = $cursosNovo ?? [];
$seriesPorCurso = $seriesPorCurso ?? [];
$seriesNovo = $seriesNovo ?? [];
$matrizesPorSerie = $matrizesPorSerie ?? [];
$anosLetivo = $anosLetivo ?? [];
$anosFiltro = $anosFiltro ?? $anosLetivo;
$salas = $salas ?? [];
$ano_letivo_id = $ano_letivo_id ?? null;
$usaEstruturaNova = !empty($cursosNovo);
$filtros = is_array($filtros ?? null) ? $filtros : [];
$filtroAnoId = (int) ($filtros['ano_letivo_id'] ?? 0);
$filtroSerieId = (int) ($filtros['serie_id'] ?? 0);
$filtroCursoId = (int) ($filtros['curso_novo_id'] ?? 0);
$podeCriarAnoLetivo = !empty($pode_criar_ano_letivo);
$anoLetivoSugerido = (int) ($ano_letivo_sugerido ?? 0);
$anoTodos = !empty($ano_todos);
$filtrosAtivosCount = 0;
foreach ([$filtroSerieId, $filtroCursoId] as $fv) {
    if ($fv > 0) {
        $filtrosAtivosCount++;
    }
}
$anoContextoRotulo = 0;
foreach ($anosFiltro as $al) {
    if ((int) ($al['id'] ?? 0) === $filtroAnoId) {
        $anoContextoRotulo = (int) ($al['ano'] ?? 0);
        break;
    }
}
$anosBarra = $anosFiltro;
usort($anosBarra, static function ($a, $b): int {
    return ((int) ($a['ano'] ?? 0)) <=> ((int) ($b['ano'] ?? 0));
});
$montarLinkAno = static function (int $id) use ($filtroSerieId, $filtroCursoId): string {
    $q = ['ano_letivo_id' => $id];
    if ($filtroSerieId > 0) {
        $q['serie_id'] = $filtroSerieId;
    }
    if ($filtroCursoId > 0) {
        $q['curso_id'] = $filtroCursoId;
    }
    return URL . '/admin/turmas?' . http_build_query($q);
};
$limparFiltrosHref = URL . '/admin/turmas';
if ($filtroAnoId > 0) {
    $limparFiltrosHref .= '?ano_letivo_id=' . $filtroAnoId;
} elseif ($anoTodos) {
    $limparFiltrosHref .= '?ano_letivo_id=0';
}
$periodoTipoPorAnoLetivoId = [];
foreach (array_merge($anosFiltro, $anosLetivo) as $alMapa) {
    $idMapa = (int) ($alMapa['id'] ?? 0);
    if ($idMapa > 0 && !empty($alMapa['periodo_tipo'])) {
        $periodoTipoPorAnoLetivoId[$idMapa] = (string) $alMapa['periodo_tipo'];
    }
}

$turnos = [
    'manha' => 'Manhã',
    'tarde' => 'Tarde',
    'noite' => 'Noite',
    'integral' => 'Integral',
];

$page_header_title = 'Turmas';
$page_header_subtitle = $anoContextoRotulo > 0
    ? 'Turmas de ' . $anoContextoRotulo
    : 'Gerencie as turmas da escola';
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('/admin/turmas', 'Turmas');
ob_start();
?>
<button type="button" data-csp-click="openFilterDrawer"
        class="relative inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-filter mr-2 text-gray-500"></i>
    Filtros
    <?php if ($filtrosAtivosCount > 0): ?>
    <span class="ml-2 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= $filtrosAtivosCount ?></span>
    <?php endif; ?>
</button>
<?php if (($user['perfil_admin'] ?? '') === 'dev'): ?>
<?php
$ui_btn_variant = 'complementar';
$ui_btn_label = 'Log';
$ui_btn_icon = 'fa-solid fa-clock-rotate-left';
$ui_btn_onclick = 'abrirTrilhaTurmas()';
include \App\Core\ViewPaths::adminPartial('ui/btn.php');
?>
<?php endif; ?>
<button type="button" data-csp-click="openTurmaDrawer"
   class="btn-primary-custom inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
    <i class="fa-solid fa-plus mr-2"></i>
    Nova Turma
</button>
<?php
$page_header_actions = ob_get_clean();
?>
<div class="mb-6">
    <?php include __DIR__ . '/../../../../../Views/layouts/components/trilha.php'; ?>
    <div class="mt-4 flex justify-between items-center gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary text-white">
                <i class="fa-solid fa-school text-lg" aria-hidden="true"></i>
            </span>
            <div class="min-w-0">
                <h2 class="text-xl font-bold text-gray-900"><?= htmlspecialchars($page_header_title) ?></h2>
                <p class="text-sm text-gray-500 mt-0.5"><?= htmlspecialchars($page_header_subtitle) ?></p>
            </div>
        </div>
        <?php if ($page_header_actions !== ''): ?>
        <div class="flex items-center justify-end gap-3 flex-shrink-0 ml-auto">
            <?= $page_header_actions ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="bg-white rounded-xl shadow-sm border border-gray-200 px-5 py-4 mb-6">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div class="min-w-0">
            <p class="text-sm font-medium text-gray-900">Ano letivo</p>
            <p class="text-xs text-gray-500 mt-0.5">Crie o ano antes das turmas. Um ano pode continuar em aula enquanto você monta o seguinte.</p>
            <?php if ($anosBarra !== []): ?>
            <div class="mt-3 flex flex-wrap gap-2">
                <?php foreach ($anosBarra as $al): ?>
                <?php $anoIdBarra = (int) $al['id']; ?>
                <a href="<?= htmlspecialchars($montarLinkAno($anoIdBarra)) ?>"
                   <?php if ($filtroAnoId === $anoIdBarra): ?>aria-current="page"<?php endif; ?>
                   class="inline-flex items-center px-3 py-1.5 rounded-lg text-sm font-medium transition-colors <?= $filtroAnoId === $anoIdBarra ? 'bg-primary text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' ?>">
                    <?= (int) $al['ano'] ?>
                </a>
                <?php endforeach; ?>
                <?php if (count($anosBarra) > 1): ?>
                <a href="<?= htmlspecialchars($montarLinkAno(0)) ?>"
                   <?php if ($filtroAnoId === 0): ?>aria-current="page"<?php endif; ?>
                   class="inline-flex items-center px-3 py-1.5 rounded-lg text-sm font-medium transition-colors <?= $filtroAnoId === 0 ? 'bg-primary text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' ?>">
                    Todos
                </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php if ($podeCriarAnoLetivo): ?>
        <button type="button" data-csp-click="abrirCriacaoAnoLetivo"
                class="shrink-0 inline-flex items-center justify-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
            <i class="fa-solid fa-plus mr-2 text-gray-500"></i>
            Novo ano
        </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($totalTurmas > 0): ?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5">
        <p class="text-sm text-gray-600">Total de turmas</p>
        <p class="text-2xl font-bold text-gray-900 mt-1"><?= $totalTurmas ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5">
        <p class="text-sm text-gray-600">Turmas ativas</p>
        <p class="text-2xl font-bold text-gray-900 mt-1"><?= $turmasAtivas ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5">
        <p class="text-sm text-gray-600">Total de alunos</p>
        <p class="text-2xl font-bold text-gray-900 mt-1"><?= $totalAlunos ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5">
        <p class="text-sm text-gray-600">Média por turma</p>
        <p class="text-2xl font-bold text-gray-900 mt-1"><?= $mediaAlunos ?></p>
    </div>
</div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <?php if (!empty($turmas)): ?>
    <?php
    $bulk_delete_csrf_token = $csrf_token;
    $bulk_delete_bulk_url = URL . '/admin/turmas/bulk-delete';
    $bulk_delete_ids_param = 'turma_ids';
    $bulk_delete_entity_singular = 'turma';
    $bulk_delete_entity_plural = 'turmas';
    $bulk_delete_single_url_template = URL . '/admin/turmas/{id}';
    $bulk_delete_single_method = 'DELETE';
    include \App\Core\ViewPaths::adminPartial('bulk_delete_modal.php');
    ?>
    <?php endif; ?>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <?php if (!empty($turmas)): ?>
                    <th class="px-4 py-3 text-left w-10">
                        <input type="checkbox" id="bulk-select-all" class="rounded border-gray-300 text-red-600" title="Selecionar todos">
                    </th>
                    <?php endif; ?>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Turma</th>
                    <?php if (!empty($mostrar_unidade)): ?>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Unidade</th>
                    <?php endif; ?>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Série</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider" title="Vínculos da turma, inclusive quem ainda não tem matrícula ativa">Alunos</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider" title="Só matrícula ativa, sem data de saída, sobre a capacidade">Vagas</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php if (empty($turmas)): ?>
                <tr>
                    <td colspan="<?= !empty($mostrar_unidade) ? 7 : 6 ?>" class="px-6 py-12 text-center text-gray-500">
                        <i class="fa-solid fa-users-rectangle text-4xl text-gray-300 mb-4"></i>
                        <?php if ($filtrosAtivosCount > 0): ?>
                        <p>Nenhuma turma encontrada com esses filtros</p>
                        <a href="<?= htmlspecialchars($limparFiltrosHref) ?>"
                           class="mt-4 inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                            Limpar filtros
                        </a>
                        <?php elseif ($anoContextoRotulo > 0): ?>
                        <p>Nenhuma turma em <?= (int) $anoContextoRotulo ?></p>
                        <p class="mt-1 text-sm text-gray-500">As turmas dos outros anos continuam em andamento.</p>
                        <button type="button" data-csp-click="openTurmaDrawer"
                           class="btn-primary-custom mt-4 inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
                            <i class="fa-solid fa-plus mr-2"></i>
                            Nova Turma
                        </button>
                        <?php elseif ($podeCriarAnoLetivo && $anosBarra === []): ?>
                        <p>Crie o ano letivo antes de cadastrar as turmas</p>
                        <button type="button" data-csp-click="abrirCriacaoAnoLetivo"
                           class="btn-primary-custom mt-4 inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
                            <i class="fa-solid fa-plus mr-2"></i>
                            Novo ano
                        </button>
                        <?php else: ?>
                        <p>Nenhuma turma cadastrada</p>
                        <button type="button" data-csp-click="openTurmaDrawer"
                           class="btn-primary-custom mt-4 inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
                            <i class="fa-solid fa-plus mr-2"></i>
                            Nova Turma
                        </button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($turmas as $turma): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-4 whitespace-nowrap">
                        <input type="checkbox" class="bulk-row-checkbox rounded border-gray-300 text-red-600" value="<?= (int) $turma['id'] ?>">
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <div class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($turma['nome']) ?></div>
                    </td>
                    <?php if (!empty($mostrar_unidade)): ?>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                        <?= htmlspecialchars((string) ($turma['unidade_nome'] ?? '')) ?>
                    </td>
                    <?php endif; ?>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                        <?= htmlspecialchars($turma['serie']) ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                            <?= (int) $turma['total_alunos'] ?> alunos
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                        <?php
                        $vr = $turma['vagas_resumo'] ?? null;
                        if (!is_array($vr) || !empty($vr['ilimitado'])) {
                            echo 'Ilimitado';
                        } else {
                            $ocup = (int) ($vr['ocupadas'] ?? 0);
                            $res = (int) ($vr['reservadas'] ?? 0);
                            $tot = (int) ($vr['vagas'] ?? 0);
                            $fila = (int) ($vr['fila'] ?? 0);
                            $cls = !empty($vr['lotada']) ? 'text-red-700 font-semibold' : 'text-gray-700';
                            echo '<span class="' . $cls . '" title="Alunos na turma / capacidade.">' . $ocup . '/' . $tot . '</span>';
                            if ($res > 0) {
                                echo ' <span class="text-xs text-amber-700">+' . $res . ' reserva</span>';
                            }
                            if ($fila > 0) {
                                echo ' <span class="text-xs text-purple-700">+' . $fila . ' fila</span>';
                            }
                        }
                        ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $turma['ativo'] ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                            <?= $turma['ativo'] ? 'Ativa' : 'Inativa' ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <?php ob_start(); ?>
                        <a href="<?= URL ?>/admin/turmas/<?= (int) $turma['id'] ?>"
                           class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-circle-info text-gray-400 w-4 text-center"></i> Detalhes
                        </a>
                        <button type="button" data-csp-click="openTurmaDrawer" data-csp-arg="<?= (int) $turma['id'] ?>"
                           class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-pen text-gray-400 w-4 text-center"></i> Editar
                        </button>
                        <button type="button"
                                data-csp-click="toggleStatus" data-csp-arg="<?= (int) $turma['id'] ?>, <?= $turma['ativo'] ? 'false' : 'true' ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-power-off text-gray-400 w-4 text-center"></i> <?= $turma['ativo'] ? 'Desativar' : 'Ativar' ?>
                        </button>
                        <div class="border-t border-gray-100 my-1"></div>
                        <button type="button" data-csp-click="openBulkDeleteSingle" data-csp-arg="<?= (int) $turma['id'] ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                            <i class="fa-solid fa-trash-can text-red-400 w-4 text-center"></i> Excluir
                        </button>
                        <?php
                        $row_actions_dropdown_items = ob_get_clean();
                        $row_actions_dropdown_id = 'row-actions-turma-' . (int) $turma['id'];
                        include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php');
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $pag = $pagination ?? [];
    $pagTotal = (int)($pag['total'] ?? 0);
    $pagPerPage = (int)($pag['per_page'] ?? 10);
    $pagPage = (int)($pag['page'] ?? 1);
    $pagTotalPages = (int)($pag['total_pages'] ?? 1);
    $pagQueryParams = $_GET ?? [];
    unset($pagQueryParams['page']);
    $pagBaseQuery = empty($pagQueryParams) ? '' : ('?' . http_build_query($pagQueryParams));
    $pagSep = $pagBaseQuery === '' ? '?' : '&';
    ?>
    <?php if ($pagTotal > 0): ?>
    <div class="px-6 py-4 border-t border-gray-200 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-gray-600">
            Exibindo <?= min(($pagPage - 1) * $pagPerPage + 1, $pagTotal) ?>–<?= min($pagPage * $pagPerPage, $pagTotal) ?> de <?= $pagTotal ?> turma(s)
        </p>
        <?php if ($pagTotalPages > 1): ?>
        <div class="flex items-center gap-1">
            <?php if ($pagPage > 1): ?>
                <a href="<?= URL ?>/admin/turmas<?= $pagBaseQuery . $pagSep ?>page=<?= $pagPage - 1 ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Anterior</a>
            <?php endif; ?>
            <?php for ($i = max(1, $pagPage - 2); $i <= min($pagTotalPages, $pagPage + 2); $i++): ?>
                <a href="<?= URL ?>/admin/turmas<?= $pagBaseQuery . $pagSep ?>page=<?= $i ?>" class="px-3 py-1.5 text-sm font-medium rounded-lg <?= $i === $pagPage ? 'bg-primary text-white' : 'text-gray-700 bg-gray-100 hover:bg-gray-200' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($pagPage < $pagTotalPages): ?>
                <a href="<?= URL ?>/admin/turmas<?= $pagBaseQuery . $pagSep ?>page=<?= $pagPage + 1 ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Próxima</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Filtro em drawer lateral -->
<div id="filterDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeFilterDrawer"></div>
<aside id="filterDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
        <h3 class="text-lg font-semibold text-gray-900">Filtrar turmas</h3>
        <button type="button" data-csp-click="closeFilterDrawer" class="text-gray-400 hover:text-gray-600 p-1">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <form method="GET" action="<?= URL ?>/admin/turmas" class="flex flex-col flex-1 overflow-hidden" id="turmaFilterForm">
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
            <div>
                <label for="filtro_ano_letivo_id" class="block text-sm font-medium text-gray-700 mb-1.5">Ano letivo</label>
                <div class="relative">
                    <select id="filtro_ano_letivo_id" name="ano_letivo_id"
                            class="select-reset w-full px-3 py-2 pr-10 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <option value="0" <?= $filtroAnoId === 0 ? 'selected' : '' ?>>Todos</option>
                        <?php foreach ($anosFiltro as $al): ?>
                        <option value="<?= (int) $al['id'] ?>" <?= $filtroAnoId === (int) $al['id'] ? 'selected' : '' ?>>
                            <?= (int) $al['ano'] ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </div>
            </div>
            <?php if ($usaEstruturaNova): ?>
            <div>
                <label for="filtro_curso_id" class="block text-sm font-medium text-gray-700 mb-1.5">Curso</label>
                <div class="relative">
                    <select id="filtro_curso_id" name="curso_id"
                            class="select-reset w-full px-3 py-2 pr-10 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            data-csp-change="atualizarSerieFiltro">
                        <option value="">Todos</option>
                        <?php foreach ($cursosNovo as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= $filtroCursoId === (int) $c['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $c['nome']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </div>
            </div>
            <div>
                <label for="filtro_serie_id" class="block text-sm font-medium text-gray-700 mb-1.5">Série</label>
                <div class="relative">
                    <select id="filtro_serie_id" name="serie_id"
                            class="select-reset w-full px-3 py-2 pr-10 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <option value="">Todas</option>
                        <?php foreach ($seriesNovo as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"
                                data-curso="<?= (int) ($s['curso_id'] ?? 0) ?>"
                                <?= $filtroSerieId === (int) $s['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $s['nome']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </div>
            </div>
            <?php else: ?>
            <div>
                <label for="filtro_curso_legado" class="block text-sm font-medium text-gray-700 mb-1.5">Curso</label>
                <div class="relative">
                    <select id="filtro_curso_legado" name="curso_id" disabled
                            class="select-reset w-full px-3 py-2 pr-10 border border-gray-300 rounded-lg bg-gray-50 text-gray-500">
                        <option value="">Cadastre a estrutura de cursos para filtrar</option>
                    </select>
                    <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </div>
            </div>
            <div>
                <label for="filtro_serie_legado" class="block text-sm font-medium text-gray-700 mb-1.5">Série</label>
                <div class="relative">
                    <select id="filtro_serie_legado" name="serie_id" disabled
                            class="select-reset w-full px-3 py-2 pr-10 border border-gray-300 rounded-lg bg-gray-50 text-gray-500">
                        <option value="">Cadastre a estrutura de séries para filtrar</option>
                    </select>
                    <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex gap-3 bg-gray-50">
            <a href="<?= htmlspecialchars($limparFiltrosHref) ?>"
               class="flex-1 inline-flex items-center justify-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                Limpar
            </a>
            <button type="submit"
                    class="flex-1 px-4 py-2.5 bg-blue-600 text-white rounded-lg text-sm font-semibold hover:bg-blue-700 transition-colors">
                Aplicar filtros
            </button>
        </div>
    </form>
</aside>

<!-- Offcanvas: Cadastrar/Editar Turma -->
<div id="turmaDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeTurmaDrawer"></div>
<aside id="turmaDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-3xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <h2 id="turmaDrawerTitle" class="text-xl font-bold text-gray-900">Nova Turma</h2>
        <button type="button" data-csp-click="closeTurmaDrawer" class="text-gray-400 hover:text-gray-600 p-1">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>

    <form id="turma-form" class="flex flex-col flex-1 overflow-hidden" data-mode="create">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <input type="hidden" id="tu_id" value="">
        <div id="tu-legacy-hidden-fields"></div>

        <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-8">
            <div id="turma-aviso" class="hidden rounded-lg border px-4 py-3 text-sm"></div>
            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Dados Acadêmicos</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5">
                    <?php if ($usaEstruturaNova): ?>
                    <div>
                        <label for="tu_ano_letivo_id" class="block text-sm font-medium text-gray-700 mb-1">Ano Letivo <span class="text-red-500">*</span></label>
                        <select id="tu_ano_letivo_id" name="ano_letivo_id" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <?php if (empty($anosLetivo)): ?>
                            <option value="<?= (int) $ano_letivo_id ?>"><?= (int) date('Y') ?></option>
                            <?php endif; ?>
                            <?php foreach ($anosLetivo as $al): ?>
                            <?php $periodoTipoAno = $periodoTipoPorAnoLetivoId[(int) $al['id']] ?? ($al['periodo_tipo'] ?? 'bimestre'); ?>
                            <option value="<?= (int) $al['id'] ?>"
                                    data-periodo-tipo="<?= htmlspecialchars((string) $periodoTipoAno, ENT_QUOTES, 'UTF-8') ?>"
                                    <?= (int) $ano_letivo_id === (int) $al['id'] ? 'selected' : '' ?>>
                                <?= (int) $al['ano'] ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <p id="tu_organizacao_ano" class="text-xs text-gray-600 mt-1 hidden" aria-live="polite"></p>
                        <?php if ($podeCriarAnoLetivo): ?>
                        <button type="button" data-csp-click="abrirCriacaoAnoLetivo" class="mt-1 text-xs font-medium text-blue-700 hover:text-blue-800">
                            Criar ano letivo
                        </button>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label for="tu_curso_novo_id" class="block text-sm font-medium text-gray-700 mb-1">Curso <span class="text-red-500">*</span></label>
                        <select id="tu_curso_novo_id" name="curso_novo_id" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione o curso</option>
                            <?php foreach ($cursosNovo as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" data-possui-serie="<?= (int) ($c['possui_serie'] ?? 1) ?>">
                                <?= htmlspecialchars($c['nome']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Inclui cursos regulares e extras (ex.: Música, Robótica).</p>
                    </div>
                    <div id="tu-wrap-serie-novo" class="hidden">
                        <label for="tu_serie_id" class="block text-sm font-medium text-gray-700 mb-1">Série</label>
                        <select id="tu_serie_id" name="serie_id"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione a série</option>
                        </select>
                    </div>
                    <div id="tu-wrap-matriz" class="hidden md:col-span-2">
                        <label for="tu_matriz_curricular_id" class="block text-sm font-medium text-gray-700 mb-1">Matriz Curricular</label>
                        <select id="tu_matriz_curricular_id" name="matriz_curricular_id"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Nenhuma / definir depois</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Define os Componentes Curriculares e a carga horária desta turma. Só lista matrizes cadastradas para a série selecionada.</p>
                    </div>

                    <?php elseif (!empty($cursos)): ?>
                    <div class="md:col-span-2">
                        <label for="tu_curso_id" class="block text-sm font-medium text-gray-700 mb-1">Curso / Série <span class="text-red-500">*</span></label>
                        <select id="tu_curso_id" name="curso_id" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione o curso/série</option>
                            <?php foreach ($cursos as $curso): ?>
                            <?php
                            $tipoNome = trim((string) ($curso['tipo_nome'] ?? ''));
                            $cursoNome = (string) ($curso['nome'] ?? '');
                            $optionLabel = $tipoNome !== '' ? ($tipoNome . ' - ' . $cursoNome) : $cursoNome;
                            ?>
                            <option value="<?= (int) $curso['id'] ?>" data-serie="<?= htmlspecialchars($cursoNome) ?>">
                                <?= htmlspecialchars($optionLabel) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php else: ?>
                    <div class="md:col-span-2">
                        <label for="tu_serie" class="block text-sm font-medium text-gray-700 mb-1">Série <span class="text-red-500">*</span></label>
                        <select id="tu_serie" name="serie" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione a série</option>
                            <?php foreach ($series as $s): ?>
                            <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                </div>
            </section>

            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Identificação</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5">
                    <div class="md:col-span-2">
                        <label for="tu_nome" class="block text-sm font-medium text-gray-700 mb-1">Nome da turma <span class="text-red-500">*</span></label>
                        <input type="text" id="tu_nome" name="nome" required
                               placeholder="Ex.: 1ºA, 2ºB, 3ºA…"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                        <p class="mt-1 text-xs text-gray-500">Identificador exibido nas listagens e na ficha da turma.</p>
                    </div>
                    <?php if (!empty($unidades_turma) && count($unidades_turma) > 1 && empty($unidade_fixa)): ?>
                    <div>
                        <label for="tu_unidade_id" class="block text-sm font-medium text-gray-700 mb-1">Unidade <span class="text-red-500">*</span></label>
                        <select id="tu_unidade_id" name="unidade_id" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione</option>
                            <?php foreach ($unidades_turma as $unidadeTurma): ?>
                            <option value="<?= (int) $unidadeTurma['id'] ?>"><?= htmlspecialchars((string) $unidadeTurma['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php elseif (!empty($unidade_fixa)): ?>
                    <input type="hidden" id="tu_unidade_id" name="unidade_id" value="<?= (int) $unidade_fixa ?>">
                    <?php endif; ?>
                    <div>
                        <label for="tu_turno" class="block text-sm font-medium text-gray-700 mb-1">Turno</label>
                        <select id="tu_turno" name="turno"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Não informado</option>
                            <?php foreach ($turnos as $valor => $rotulo): ?>
                            <option value="<?= htmlspecialchars($valor) ?>"><?= htmlspecialchars($rotulo) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="tu_sala_padrao_id" class="block text-sm font-medium text-gray-700 mb-1">Sala Padrão</label>
                        <select id="tu_sala_padrao_id" name="sala_padrao_id"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Nenhuma</option>
                            <?php foreach ($salas as $sala): ?>
                            <option value="<?= (int) $sala['id'] ?>"><?= htmlspecialchars((string) ($sala['nome'] ?? '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">
                            <a href="<?= URL ?>/admin/salas" class="text-green-700 hover:underline">Cadastrar nova sala/ambiente</a>
                        </p>
                    </div>
                </div>
            </section>

            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Capacidade</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <label for="tu_vagas" class="block text-sm font-medium text-gray-700 mb-1">Capacidade (vagas)</label>
                        <input type="number" id="tu_vagas" name="vagas" min="0"
                               placeholder="Vazio = sem limite"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                        <p class="mt-1 text-xs text-gray-500">Deixe em branco ou 0 para turma sem limite de vagas.</p>
                    </div>
                </div>
            </section>

            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Controle</h3>
                <div class="grid grid-cols-1 gap-y-5">
                    <label class="flex items-center">
                        <input type="checkbox" id="tu_ativo" name="ativo" value="1" checked
                               class="rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                        <span class="ml-2 text-sm text-gray-700">Turma ativa</span>
                    </label>
                    <div>
                        <label for="tu_inicio_diario" class="block text-sm font-medium text-gray-700 mb-1">Início do diário</label>
                        <input type="date" id="tu_inicio_diario" name="inicio_diario"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                        <p class="mt-1 text-xs text-gray-500">Aulas anteriores a esta data não entram como pendência de chamada. Vazio usa o ano letivo inteiro.</p>
                    </div>
                    <div>
                        <label for="tu_observacoes" class="block text-sm font-medium text-gray-700 mb-1">Observações</label>
                        <textarea id="tu_observacoes" name="observacoes" rows="3"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500"></textarea>
                    </div>
                </div>
            </section>
        </div>

        <div class="px-6 sm:px-8 py-5 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
            <button type="button" data-csp-click="closeTurmaDrawer"
                    class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                Cancelar
            </button>
            <button type="submit"
                    class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                <span id="tu-form-submit-label">Salvar</span>
            </button>
        </div>
    </form>
</aside>

<script>
var TURMA_USA_ESTRUTURA_NOVA = <?= $usaEstruturaNova ? 'true' : 'false' ?>;
var turmaSeriesPorCurso = <?= json_encode($seriesPorCurso, JSON_UNESCAPED_UNICODE) ?>;
var turmaMatrizesPorSerie = <?= json_encode($matrizesPorSerie, JSON_UNESCAPED_UNICODE) ?>;
var turmaAnoLetivoIdPadrao = <?= (int) $ano_letivo_id ?>;
var turmaSerieIdAlvo = 0;
var turmaMatrizIdAlvo = 0;
var TURMA_ORGANIZACAO_ANO = <?= json_encode([
    'bimestre' => 'Bimestral',
    'trimestre' => 'Trimestral',
    'semestre' => 'Semestral',
    'etapa_unica' => 'Anual',
], JSON_UNESCAPED_UNICODE) ?>;

function turmaAtualizarOrganizacaoAno() {
    var sel = document.getElementById('tu_ano_letivo_id');
    var info = document.getElementById('tu_organizacao_ano');
    if (!sel || !info) return;
    var opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) {
        info.textContent = '';
        info.classList.add('hidden');
        return;
    }
    var tipo = opt.getAttribute('data-periodo-tipo') || 'bimestre';
    var rotulo = TURMA_ORGANIZACAO_ANO[tipo] || tipo;
    info.textContent = 'Organização deste ano letivo: ' + rotulo + ' (períodos letivos, boletim e provas).';
    info.classList.remove('hidden');
}

function turmaAvisar(texto, tipo) {
    var aviso = document.getElementById('turma-aviso');
    if (!aviso) return;
    aviso.textContent = texto || '';
    aviso.className = 'rounded-lg border px-4 py-3 text-sm';
    aviso.classList.add(
        tipo === 'success' ? 'bg-green-50' : 'bg-red-50',
        tipo === 'success' ? 'border-green-200' : 'border-red-200',
        tipo === 'success' ? 'text-green-800' : 'text-red-800'
    );
    aviso.classList.toggle('hidden', !texto);
}

function turmaLimparAviso() {
    turmaAvisar('', 'error');
}

function turmaAtualizarMatriz() {
    var wrapMatriz = document.getElementById('tu-wrap-matriz');
    var selMatriz = document.getElementById('tu_matriz_curricular_id');
    var selSerie = document.getElementById('tu_serie_id');
    if (!wrapMatriz || !selMatriz || !selSerie) return;
    var serieId = parseInt(selSerie.value, 10);
    selMatriz.innerHTML = '<option value="">Nenhuma / definir depois</option>';
    var opcoes = serieId ? (turmaMatrizesPorSerie[serieId] || []) : [];
    if (opcoes.length === 0) {
        wrapMatriz.classList.add('hidden');
        return;
    }
    wrapMatriz.classList.remove('hidden');
    opcoes.forEach(function (m) {
        var o = document.createElement('option');
        o.value = m.id;
        o.textContent = m.nome + ' (' + m.codigo + ')' + (m.inativa ? ' — inativa' : '');
        if (turmaMatrizIdAlvo && parseInt(m.id, 10) === turmaMatrizIdAlvo) o.selected = true;
        selMatriz.appendChild(o);
    });
}

function turmaAtualizarSerie() {
    var selCurso = document.getElementById('tu_curso_novo_id');
    var wrapSerie = document.getElementById('tu-wrap-serie-novo');
    var selSerie = document.getElementById('tu_serie_id');
    if (!selCurso || !wrapSerie || !selSerie) return;
    var id = parseInt(selCurso.value, 10);
    var opt = selCurso.options[selCurso.selectedIndex];
    var possuiSerie = opt ? parseInt(opt.getAttribute('data-possui-serie') || '1', 10) : 0;
    selSerie.innerHTML = '<option value="">Selecione a série</option>';
    selSerie.removeAttribute('required');
    if (id && possuiSerie === 1 && turmaSeriesPorCurso[id]) {
        wrapSerie.classList.remove('hidden');
        turmaSeriesPorCurso[id].forEach(function (s) {
            var o = document.createElement('option');
            o.value = s.id;
            o.textContent = s.nome;
            if (turmaSerieIdAlvo && parseInt(s.id, 10) === turmaSerieIdAlvo) o.selected = true;
            selSerie.appendChild(o);
        });
    } else {
        wrapSerie.classList.add('hidden');
    }
    turmaAtualizarMatriz();
}

(function () {
    var selCurso = document.getElementById('tu_curso_novo_id');
    var selSerie = document.getElementById('tu_serie_id');
    if (!selCurso || !selSerie) return;
    selCurso.addEventListener('change', function () { turmaSerieIdAlvo = 0; turmaMatrizIdAlvo = 0; turmaAtualizarSerie(); });
    selSerie.addEventListener('change', function () { turmaMatrizIdAlvo = 0; turmaAtualizarMatriz(); });
})();

(function () {
    var selAno = document.getElementById('tu_ano_letivo_id');
    if (!selAno) return;
    selAno.addEventListener('change', turmaAtualizarOrganizacaoAno);
})();

function turmaSetLegacyHiddenFields(cursoId, serie) {
    var wrap = document.getElementById('tu-legacy-hidden-fields');
    wrap.innerHTML = '';
    if (!cursoId) return;
    var inputCurso = document.createElement('input');
    inputCurso.type = 'hidden';
    inputCurso.name = 'curso_id';
    inputCurso.value = cursoId;
    var inputSerie = document.createElement('input');
    inputSerie.type = 'hidden';
    inputSerie.name = 'serie';
    inputSerie.value = serie || '';
    wrap.appendChild(inputCurso);
    wrap.appendChild(inputSerie);
}

function openTurmaDrawer(id) {
    var form = document.getElementById('turma-form');
    form.reset();
    turmaLimparAviso();
    document.getElementById('tu_id').value = '';
    document.getElementById('tu_ativo').checked = true;
    turmaSerieIdAlvo = 0;
    turmaMatrizIdAlvo = 0;
    turmaSetLegacyHiddenFields(null, null);

    var cursoNovoSel = document.getElementById('tu_curso_novo_id');
    if (cursoNovoSel) {
        var anoLetivoInput = document.getElementById('tu_ano_letivo_id');
        if (anoLetivoInput) anoLetivoInput.value = turmaAnoLetivoIdPadrao;
        turmaAtualizarSerie();
        turmaAtualizarOrganizacaoAno();
    }

    if (!id) {
        form.dataset.mode = 'create';
        document.getElementById('turmaDrawerTitle').textContent = 'Nova Turma';
        document.getElementById('tu-form-submit-label').textContent = 'Salvar';
        turmaAtualizarOrganizacaoAno();
        showTurmaDrawer();
        return;
    }

    form.dataset.mode = 'edit';
    document.getElementById('turmaDrawerTitle').textContent = 'Editar Turma';
    document.getElementById('tu-form-submit-label').textContent = 'Salvar Alterações';
    showTurmaDrawer();

    fetch('<?= URL ?>/admin/turmas/' + id + '/dados')
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.success) {
                turmaAvisar('Erro: ' + (data.error || 'Não foi possível carregar a turma.'), 'error');
                return;
            }
            var item = data.item;
            document.getElementById('tu_id').value = item.id;
            document.getElementById('tu_nome').value = item.nome;
            var unidadeTurma = document.getElementById('tu_unidade_id');
            if (unidadeTurma && unidadeTurma.tagName === 'SELECT') {
                unidadeTurma.value = item.unidade_id || '';
            }
            document.getElementById('tu_vagas').value = (item.vagas !== null && item.vagas !== undefined) ? item.vagas : '';
            document.getElementById('tu_ativo').checked = !!parseInt(item.ativo, 10);
            document.getElementById('tu_turno').value = item.turno || '';
            document.getElementById('tu_sala_padrao_id').value = item.sala_padrao_id || '';
            document.getElementById('tu_observacoes').value = item.observacoes || '';
            var inicioDiario = document.getElementById('tu_inicio_diario');
            if (inicioDiario) inicioDiario.value = (item.inicio_diario || '').toString().slice(0, 10);

            if (cursoNovoSel) {
                var anoLetivoInput = document.getElementById('tu_ano_letivo_id');
                if (anoLetivoInput) anoLetivoInput.value = item.ano_letivo_id || turmaAnoLetivoIdPadrao;
                turmaAtualizarOrganizacaoAno();
                turmaSerieIdAlvo = parseInt(item.serie_id, 10) || 0;
                turmaMatrizIdAlvo = parseInt(item.matriz_curricular_id, 10) || 0;
                if (item.curso_novo_id) {
                    cursoNovoSel.value = item.curso_novo_id;
                } else if (item.curso_id) {
                    // Turma antiga (fluxo legado) editada dentro da estrutura nova:
                    // preserva curso_id/serie originais em campos ocultos.
                    turmaSetLegacyHiddenFields(item.curso_id, item.serie);
                }
                turmaAtualizarSerie();
            } else {
                var cursoIdSel = document.getElementById('tu_curso_id');
                if (cursoIdSel && item.curso_id) { cursoIdSel.value = item.curso_id; }
                var serieSel = document.getElementById('tu_serie');
                if (serieSel && item.serie) { serieSel.value = item.serie; }
            }
        })
        .catch(function () { turmaAvisar('Erro de conexão. Tente novamente.', 'error'); });
}

function showTurmaDrawer() {
    document.getElementById('turmaDrawerBackdrop').classList.remove('hidden');
    var drawer = document.getElementById('turmaDrawer');
    drawer.setAttribute('aria-hidden', 'false');
    requestAnimationFrame(function () { drawer.classList.remove('translate-x-full'); });
}

function closeTurmaDrawer() {
    var drawer = document.getElementById('turmaDrawer');
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    setTimeout(function () { document.getElementById('turmaDrawerBackdrop').classList.add('hidden'); }, 300);
}

document.getElementById('turma-form').addEventListener('submit', function (e) {
    e.preventDefault();
    turmaLimparAviso();
    var mode = this.dataset.mode;
    var id = document.getElementById('tu_id').value;
    var url = mode === 'create' ? '<?= URL ?>/admin/turmas' : '<?= URL ?>/admin/turmas/' + id;
    fetch(url, { method: 'POST', body: new FormData(this) })
        .then(function (r) { return r.json(); })
        .then(function (result) {
            if (result.success) { window.location.reload(); }
            else { turmaAvisar('Erro: ' + (result.error || 'Não foi possível salvar a turma.'), 'error'); }
        })
        .catch(function () { turmaAvisar('Erro de conexão. Tente novamente.', 'error'); });
});

document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    closeTurmaDrawer();
    closeFilterDrawer();
});

function openFilterDrawer() {
    document.getElementById('filterDrawerBackdrop').classList.remove('hidden');
    var drawer = document.getElementById('filterDrawer');
    drawer.setAttribute('aria-hidden', 'false');
    requestAnimationFrame(function () { drawer.classList.remove('translate-x-full'); });
}

function closeFilterDrawer() {
    var drawer = document.getElementById('filterDrawer');
    if (!drawer) return;
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    setTimeout(function () {
        var backdrop = document.getElementById('filterDrawerBackdrop');
        if (backdrop) backdrop.classList.add('hidden');
    }, 300);
}

function atualizarSerieFiltro() {
    var cursoSel = document.getElementById('filtro_curso_id');
    var serieSel = document.getElementById('filtro_serie_id');
    if (!cursoSel || !serieSel) return;
    var cursoId = parseInt(cursoSel.value, 10) || 0;
    var selecionada = serieSel.value;
    Array.prototype.forEach.call(serieSel.options, function (opt) {
        if (!opt.value) {
            opt.hidden = false;
            return;
        }
        var optCurso = parseInt(opt.getAttribute('data-curso') || '0', 10) || 0;
        var visivel = cursoId === 0 || optCurso === cursoId;
        opt.hidden = !visivel;
        if (!visivel && opt.value === selecionada) {
            serieSel.value = '';
        }
    });
}

atualizarSerieFiltro();

function abrirCriacaoAnoLetivo() {
    if (typeof openAnoLetivoDrawer !== 'function') {
        return;
    }
    closeTurmaDrawer();
    closeFilterDrawer();
    openAnoLetivoDrawer();
}

// Vindo da página de detalhe da turma (?edit=ID) — abre o offcanvas já em modo edição.
(function () {
    var params = new URLSearchParams(window.location.search);
    var editId = parseInt(params.get('edit'), 10);
    if (editId) { openTurmaDrawer(editId); }
})();
</script>

<script>
function toggleStatus(id, newStatus) {
    if (!confirm('Tem certeza que deseja ' + (newStatus ? 'ativar' : 'desativar') + ' esta turma?')) {
        return;
    }
    fetch('<?= URL ?>/admin/turmas/' + id + '/toggle-status', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: '_token=' + encodeURIComponent(<?= json_encode($csrf_token) ?>)
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        if (data.success) {
            location.reload();
        } else {
            alert('Erro: ' + (data.error || 'Falha ao alterar status'));
        }
    })
    .catch(function () { alert('Erro de conexão. Tente novamente.'); });
}
</script>
<?php if ($podeCriarAnoLetivo): ?>
<?php
$anoLetivoDestinoAposSalvar = URL . '/admin/turmas';
include __DIR__ . '/../ano-letivo/_drawer.php';
?>
<?php endif; ?>
<?php if (($user['perfil_admin'] ?? '') === 'dev'): ?>
<?php
$trilha_log_id = 'trilhaTurmas';
$trilha_log_titulo = 'Log de turmas';
$trilha_log_url = URL . '/admin/turmas/logs';
$trilha_log_vazio = 'Nenhum cadastro, alteração ou exclusão de turma registrado.';
include \App\Core\ViewPaths::adminPartial('ui/trilha_log.php');
?>
<?php endif; ?>
