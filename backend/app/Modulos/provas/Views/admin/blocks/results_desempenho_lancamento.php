<?php
$blocoId = (int) ($bloco['id'] ?? 0);
\App\Modulos\EventosAvaliativos\Services\RetornoListaProva::registrar($blocoId);
$nomeEventoHeader = trim((string) ($nome_evento_header ?? ($bloco['titulo'] ?? 'Evento')));
$urlVoltarRelatorio = URL . '/admin/provas/blocos/' . $blocoId . '/resultados';
$modEventosAvaliativos = \App\Core\LayoutHelper::isModuleEnabled('eventos_avaliativos');
$desempenho = is_array($desempenho ?? null) ? $desempenho : [];
$geral = is_array($desempenho['geral'] ?? null) ? $desempenho['geral'] : [];
$turmas = is_array($desempenho['turmas'] ?? null) ? $desempenho['turmas'] : [];
$materias = is_array($desempenho['materias'] ?? null) ? $desempenho['materias'] : [];
$professores = is_array($desempenho['professores'] ?? null) ? $desempenho['professores'] : [];
$alunosRisco = is_array($desempenho['alunos_risco'] ?? null) ? $desempenho['alunos_risco'] : [];
$alunosDestaque = is_array($desempenho['alunos_destaque'] ?? null) ? $desempenho['alunos_destaque'] : [];
$alunosPendencia = is_array($desempenho['alunos_pendencia'] ?? null) ? $desempenho['alunos_pendencia'] : [];
$faixas = is_array($desempenho['faixas'] ?? null) ? $desempenho['faixas'] : [];
$mediaMinima = (float) ($media_minima ?? 6.0);
if ($mediaMinima <= 0) {
    $mediaMinima = 6.0;
}

$btnCabecalho = 'inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50';
$fmtMedia = static function ($v): string {
    if ($v === null || $v === '') {
        return '—';
    }
    return number_format((float) $v, 1, ',', '.');
};
$melhorTurmaNome = (string) (($geral['melhor_turma']['turma_nome'] ?? '') ?: '—');
$melhorTurmaMedia = $fmtMedia($geral['melhor_turma']['media'] ?? null);

$chartTurmasLabels = array_map(static fn ($t) => (string) ($t['turma_nome'] ?? ''), $turmas);
$chartTurmasValores = array_map(static function ($t) {
    return isset($t['media']) && $t['media'] !== null ? round((float) $t['media'], 2) : null;
}, $turmas);
$chartMateriasLabels = array_map(static fn ($m) => (string) ($m['materia_nome'] ?? ''), $materias);
$chartMateriasValores = array_map(static function ($m) {
    return isset($m['media']) && $m['media'] !== null ? round((float) $m['media'], 2) : null;
}, $materias);
$chartFaixasLabels = array_map(static fn ($f) => (string) ($f['rotulo'] ?? ''), $faixas);
$chartFaixasValores = array_map(static fn ($f) => (int) ($f['qtd'] ?? 0), $faixas);

$filtrosDesempenho = is_array($filtros_desempenho ?? null) ? $filtros_desempenho : [];
$opcoesFiltro = is_array($opcoes_filtro ?? null) ? $opcoes_filtro : [];
$opTurmas = is_array($opcoesFiltro['turmas'] ?? null) ? $opcoesFiltro['turmas'] : [];
$opProfessores = is_array($opcoesFiltro['professores'] ?? null) ? $opcoesFiltro['professores'] : [];
$temCoordenacao = !empty($opcoesFiltro['tem_coordenacao']);
$fTurmaId = (int) ($filtrosDesempenho['turma_id'] ?? 0);
$fProfessorRaw = (string) ($filtrosDesempenho['professor_id'] ?? '');
$urlDesempenho = URL . '/admin/provas/blocos/' . $blocoId . '/desempenho';
$serieLinha = is_array($serie_linha ?? null) ? $serie_linha : ['labels' => [], 'valores' => []];
$serieLinhaLabels = is_array($serieLinha['labels'] ?? null) ? $serieLinha['labels'] : [];
$serieLinhaValores = is_array($serieLinha['valores'] ?? null) ? $serieLinha['valores'] : [];
$serieLinhaTitulo = trim((string) ($serie_linha_titulo ?? 'Desempenho'));
$serieLinhaLegenda = trim((string) ($serie_linha_legenda ?? ''));
$filtrosAtivosCount = ($fTurmaId > 0 ? 1 : 0) + ($fProfessorRaw !== '' ? 1 : 0);
$qsPdf = [];
if ($fTurmaId > 0) {
    $qsPdf['turma_id'] = $fTurmaId;
}
if ($fProfessorRaw !== '') {
    $qsPdf['professor_id'] = $fProfessorRaw;
}
$urlPdfDesempenho = URL . '/admin/provas/blocos/' . $blocoId . '/desempenho-pdf'
    . ($qsPdf !== [] ? ('?' . http_build_query($qsPdf)) : '');
$btnIconeAcao = 'inline-flex items-center justify-center w-10 h-10 rounded-lg';
?>

<?php if ($modEventosAvaliativos): ?>
<?php
$page_header_title = $nomeEventoHeader;
$page_header_subtitle = 'Desempenho';
$page_header_icon = 'fa-solid fa-gauge-high';
$page_header_actions = '';
$trilhaItens = \App\Helpers\TrilhaAdmin::montar(
    '',
    $nomeEventoHeader,
    \App\Modulos\EventosAvaliativos\Services\RetornoListaProva::trilhaParaBloco($blocoId, $nomeEventoHeader)
);
?>
<div class="[&>div]:!mb-2">
<?php include \App\Core\ViewPaths::adminPartial('page_header_list.php'); ?>
</div>
<hr class="border-0 border-t border-gray-200 my-0">
<div class="py-2.5 flex flex-wrap items-center justify-between gap-2">
    <a href="<?= htmlspecialchars($urlVoltarRelatorio, ENT_QUOTES, 'UTF-8') ?>" class="<?= $btnCabecalho ?>">
        <i class="fa-solid fa-arrow-left text-gray-500 text-xs" aria-hidden="true"></i>
        Voltar ao relatório
    </a>
    <div class="flex flex-wrap items-center gap-2">
        <button type="button" data-csp-click="openFilterDrawerDesempenho" class="<?= $btnCabecalho ?>">
            <i class="fa-solid fa-filter text-xs" aria-hidden="true"></i>
            Filtros
            <?php if ($filtrosAtivosCount > 0): ?>
            <span class="inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= (int) $filtrosAtivosCount ?></span>
            <?php endif; ?>
        </button>
        <a href="<?= htmlspecialchars($urlPdfDesempenho, ENT_QUOTES, 'UTF-8') ?>"
           target="_blank" rel="noopener"
           class="<?= $btnIconeAcao ?> bg-red-600 text-white hover:bg-red-700"
           title="Exportar PDF"
           aria-label="Exportar PDF">
            <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
        </a>
    </div>
</div>
<hr class="border-0 border-t border-gray-200 mt-0 mb-6">
<?php else: ?>
<div class="mb-6 flex flex-wrap justify-between items-start gap-4">
    <div>
        <h2 class="text-2xl font-bold text-gray-900">Desempenho</h2>
        <p class="text-gray-600 mt-1"><?= htmlspecialchars($nomeEventoHeader) ?></p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <button type="button" data-csp-click="openFilterDrawerDesempenho" class="<?= $btnCabecalho ?>">
            <i class="fa-solid fa-filter text-xs" aria-hidden="true"></i>
            Filtros
            <?php if ($filtrosAtivosCount > 0): ?>
            <span class="inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= (int) $filtrosAtivosCount ?></span>
            <?php endif; ?>
        </button>
        <a href="<?= htmlspecialchars($urlPdfDesempenho, ENT_QUOTES, 'UTF-8') ?>"
           target="_blank" rel="noopener"
           class="<?= $btnIconeAcao ?> bg-red-600 text-white hover:bg-red-700"
           title="Exportar PDF"
           aria-label="Exportar PDF">
            <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
        </a>
        <a href="<?= htmlspecialchars($urlVoltarRelatorio, ENT_QUOTES, 'UTF-8') ?>" class="<?= $btnCabecalho ?>">
            <i class="fa-solid fa-arrow-left text-gray-500 text-xs" aria-hidden="true"></i>
            Voltar ao relatório
        </a>
    </div>
</div>
<?php endif; ?>

<div class="min-w-0 w-full max-w-full">
<!-- Resumo geral -->
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-sky-500 shadow-sm px-4 py-4 flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-sky-50 text-sky-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-users"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500">Alunos no evento</p>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1"><?= (int) ($geral['alunos'] ?? 0) ?></p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-emerald-500 shadow-sm px-4 py-4 flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-circle-check"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500">Notas completas</p>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1"><?= htmlspecialchars(number_format((float) ($geral['pct_completos'] ?? 0), 1, ',', '.')) ?>%</p>
            <p class="text-[11px] text-slate-400 mt-1"><?= (int) ($geral['completos'] ?? 0) ?> alunos</p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-indigo-500 shadow-sm px-4 py-4 flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-star-half-stroke"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500">Média geral</p>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1"><?= htmlspecialchars($fmtMedia($geral['media_geral'] ?? null)) ?></p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-rose-500 shadow-sm px-4 py-4 flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-rose-50 text-rose-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-arrow-trend-down"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500 truncate">Abaixo de <?= htmlspecialchars($fmtMedia($mediaMinima)) ?></p>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1"><?= (int) ($geral['abaixo_media'] ?? 0) ?></p>
            <p class="text-[11px] text-slate-400 mt-1"><?= htmlspecialchars(number_format((float) ($geral['pct_abaixo'] ?? 0), 1, ',', '.')) ?>%</p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-amber-400 shadow-sm px-4 py-4 flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-amber-50 text-amber-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-book"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500 truncate">Disciplinas &lt; <?= htmlspecialchars($fmtMedia($mediaMinima)) ?></p>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1"><?= (int) ($geral['disciplinas_abaixo'] ?? 0) ?></p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-violet-500 shadow-sm px-4 py-4 flex items-center gap-3 min-w-0">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-violet-50 text-violet-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-trophy"></i>
        </span>
        <div class="min-w-0 overflow-hidden">
            <p class="text-xs font-medium text-slate-500">Melhor turma</p>
            <p class="text-lg font-bold text-slate-900 leading-snug mt-1 truncate" title="<?= htmlspecialchars($melhorTurmaNome) ?>"><?= htmlspecialchars($melhorTurmaNome) ?></p>
            <p class="text-[11px] text-slate-400 mt-1">Média <?= htmlspecialchars($melhorTurmaMedia) ?></p>
        </div>
    </div>
</div>

<!-- Gráfico de linha (abaixo dos cards) -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 mb-6 min-w-0 overflow-hidden">
    <div class="flex flex-wrap items-start justify-between gap-2 mb-3">
        <h3 class="text-sm font-semibold text-slate-800"><?= htmlspecialchars($serieLinhaTitulo) ?></h3>
        <span class="inline-flex items-center gap-1.5 text-xs text-slate-500">
            <span class="inline-block h-2.5 w-2.5 rounded-full bg-violet-500" aria-hidden="true"></span>
            Média
        </span>
    </div>
    <?php if ($serieLinhaLabels === []): ?>
        <p class="text-sm text-slate-400 py-10 text-center">Sem notas no recorte selecionado.</p>
    <?php else: ?>
        <div class="relative w-full h-[260px]">
            <canvas id="chartSerieLinha"></canvas>
        </div>
        <?php if ($serieLinhaLegenda !== ''): ?>
        <p class="text-xs text-slate-400 mt-3"><?= htmlspecialchars($serieLinhaLegenda) ?></p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Gráficos -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 min-w-0 overflow-hidden">
        <h3 class="text-sm font-semibold text-slate-800 mb-3">Média por turma</h3>
        <div class="relative w-full h-[220px]">
            <canvas id="chartMediaTurmas"></canvas>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 min-w-0 overflow-hidden">
        <h3 class="text-sm font-semibold text-slate-800 mb-3">Média por disciplina</h3>
        <div class="relative w-full h-[220px]">
            <canvas id="chartMediaMaterias"></canvas>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 min-w-0 overflow-hidden">
        <h3 class="text-sm font-semibold text-slate-800 mb-3">Distribuição de médias</h3>
        <div class="relative w-full h-[220px]">
            <canvas id="chartFaixas"></canvas>
        </div>
    </div>
</div>

<!-- Tabelas turma / matéria / professor -->
<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100">
            <h3 class="text-sm font-semibold text-slate-800">Por turma</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="text-left px-3 py-2 font-semibold">Turma</th>
                        <th class="text-right px-3 py-2 font-semibold">Alunos</th>
                        <th class="text-right px-3 py-2 font-semibold">Média</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($turmas === []): ?>
                    <tr><td colspan="3" class="px-3 py-4 text-slate-400 text-center">Sem dados</td></tr>
                <?php else: ?>
                    <?php foreach ($turmas as $t): ?>
                    <tr class="border-t border-slate-100 hover:bg-slate-50/80">
                        <td class="px-3 py-2 text-slate-800"><?= htmlspecialchars((string) ($t['turma_nome'] ?? '')) ?></td>
                        <td class="px-3 py-2 text-right text-slate-600"><?= (int) ($t['alunos'] ?? 0) ?></td>
                        <td class="px-3 py-2 text-right font-medium <?= isset($t['media']) && $t['media'] !== null && (float) $t['media'] < $mediaMinima ? 'text-rose-600' : 'text-slate-900' ?>">
                            <?= htmlspecialchars($fmtMedia($t['media'] ?? null)) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100">
            <h3 class="text-sm font-semibold text-slate-800">Por disciplina</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="text-left px-3 py-2 font-semibold">Disciplina</th>
                        <th class="text-right px-3 py-2 font-semibold">Lançadas</th>
                        <th class="text-right px-3 py-2 font-semibold">Média</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($materias === []): ?>
                    <tr><td colspan="3" class="px-3 py-4 text-slate-400 text-center">Sem dados</td></tr>
                <?php else: ?>
                    <?php foreach ($materias as $m): ?>
                    <tr class="border-t border-slate-100 hover:bg-slate-50/80">
                        <td class="px-3 py-2 text-slate-800"><?= htmlspecialchars((string) ($m['materia_nome'] ?? '')) ?></td>
                        <td class="px-3 py-2 text-right text-slate-600"><?= (int) ($m['lancadas'] ?? 0) ?>/<?= (int) ($m['esperadas'] ?? 0) ?></td>
                        <td class="px-3 py-2 text-right font-medium <?= isset($m['media']) && $m['media'] !== null && (float) $m['media'] < $mediaMinima ? 'text-rose-600' : 'text-slate-900' ?>">
                            <?= htmlspecialchars($fmtMedia($m['media'] ?? null)) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100">
            <h3 class="text-sm font-semibold text-slate-800">Por professor</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="text-left px-3 py-2 font-semibold">Professor</th>
                        <th class="text-right px-3 py-2 font-semibold">% lançado</th>
                        <th class="text-right px-3 py-2 font-semibold">Média</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($professores === []): ?>
                    <tr><td colspan="3" class="px-3 py-4 text-slate-400 text-center">Sem dados</td></tr>
                <?php else: ?>
                    <?php foreach ($professores as $p): ?>
                    <tr class="border-t border-slate-100 hover:bg-slate-50/80">
                        <td class="px-3 py-2 text-slate-800"><?= htmlspecialchars((string) ($p['professor_nome'] ?? '')) ?></td>
                        <td class="px-3 py-2 text-right text-slate-600"><?= htmlspecialchars(number_format((float) ($p['pct_lancado'] ?? 0), 1, ',', '.')) ?>%</td>
                        <td class="px-3 py-2 text-right font-medium <?= isset($p['media']) && $p['media'] !== null && (float) $p['media'] < $mediaMinima ? 'text-rose-600' : 'text-slate-900' ?>">
                            <?= htmlspecialchars($fmtMedia($p['media'] ?? null)) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Alunos -->
<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 flex items-center gap-2">
            <i class="fa-solid fa-triangle-exclamation text-rose-500 text-xs" aria-hidden="true"></i>
            <h3 class="text-sm font-semibold text-slate-800">Em risco <span class="text-slate-400 font-normal">(top 15)</span></h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="text-left px-3 py-2 font-semibold">Aluno</th>
                        <th class="text-left px-3 py-2 font-semibold">Turma</th>
                        <th class="text-right px-3 py-2 font-semibold">Média</th>
                        <th class="text-right px-3 py-2 font-semibold">&lt;corte</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($alunosRisco === []): ?>
                    <tr><td colspan="4" class="px-3 py-4 text-slate-400 text-center">Nenhum aluno em risco</td></tr>
                <?php else: ?>
                    <?php foreach ($alunosRisco as $a): ?>
                    <tr class="border-t border-slate-100 hover:bg-slate-50/80">
                        <td class="px-3 py-2 text-slate-800"><?= htmlspecialchars((string) ($a['aluno_nome'] ?? '')) ?></td>
                        <td class="px-3 py-2 text-slate-600"><?= htmlspecialchars((string) ($a['turma_nome'] ?? '')) ?></td>
                        <td class="px-3 py-2 text-right font-medium text-rose-600"><?= htmlspecialchars($fmtMedia($a['media'] ?? null)) ?></td>
                        <td class="px-3 py-2 text-right text-slate-600"><?= (int) ($a['disciplinas_abaixo'] ?? 0) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 flex items-center gap-2">
            <i class="fa-solid fa-medal text-amber-500 text-xs" aria-hidden="true"></i>
            <h3 class="text-sm font-semibold text-slate-800">Destaques <span class="text-slate-400 font-normal">(top 10)</span></h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="text-left px-3 py-2 font-semibold">Aluno</th>
                        <th class="text-left px-3 py-2 font-semibold">Turma</th>
                        <th class="text-right px-3 py-2 font-semibold">Média</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($alunosDestaque === []): ?>
                    <tr><td colspan="3" class="px-3 py-4 text-slate-400 text-center">Sem destaques ainda</td></tr>
                <?php else: ?>
                    <?php foreach ($alunosDestaque as $a): ?>
                    <tr class="border-t border-slate-100 hover:bg-slate-50/80">
                        <td class="px-3 py-2 text-slate-800"><?= htmlspecialchars((string) ($a['aluno_nome'] ?? '')) ?></td>
                        <td class="px-3 py-2 text-slate-600"><?= htmlspecialchars((string) ($a['turma_nome'] ?? '')) ?></td>
                        <td class="px-3 py-2 text-right font-medium text-emerald-700"><?= htmlspecialchars($fmtMedia($a['media'] ?? null)) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 flex items-center gap-2">
            <i class="fa-solid fa-hourglass-half text-slate-500 text-xs" aria-hidden="true"></i>
            <h3 class="text-sm font-semibold text-slate-800">Pendências</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="text-left px-3 py-2 font-semibold">Aluno</th>
                        <th class="text-left px-3 py-2 font-semibold">Turma</th>
                        <th class="text-right px-3 py-2 font-semibold">Sem nota</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($alunosPendencia === []): ?>
                    <tr><td colspan="3" class="px-3 py-4 text-slate-400 text-center">Todas as notas lançadas</td></tr>
                <?php else: ?>
                    <?php foreach ($alunosPendencia as $a): ?>
                    <tr class="border-t border-slate-100 hover:bg-slate-50/80">
                        <td class="px-3 py-2 text-slate-800"><?= htmlspecialchars((string) ($a['aluno_nome'] ?? '')) ?></td>
                        <td class="px-3 py-2 text-slate-600"><?= htmlspecialchars((string) ($a['turma_nome'] ?? '')) ?></td>
                        <td class="px-3 py-2 text-right text-amber-700 font-medium"><?= (int) ($a['faltando'] ?? 0) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>

<!-- Offcanvas filtros -->
<div id="filterDrawerDesempenhoBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeFilterDrawerDesempenho"></div>
<aside id="filterDrawerDesempenho"
       class="fixed inset-y-0 right-0 z-50 w-full max-w-md bg-white shadow-2xl transform translate-x-full transition-transform duration-200 ease-out flex flex-col"
       aria-hidden="true">
    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
        <h3 class="text-lg font-semibold text-gray-900">Filtros</h3>
        <button type="button" data-csp-click="closeFilterDrawerDesempenho" class="text-gray-400 hover:text-gray-600" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl" aria-hidden="true"></i>
        </button>
    </div>
    <form method="get" action="<?= htmlspecialchars($urlDesempenho, ENT_QUOTES, 'UTF-8') ?>" class="flex flex-col flex-1 overflow-hidden">
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
            <div>
                <label for="filtro_desemp_turma" class="block text-sm font-medium text-gray-700 mb-1">Turma</label>
                <select id="filtro_desemp_turma" name="turma_id"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white text-sm">
                    <option value="">Todas as turmas</option>
                    <?php foreach ($opTurmas as $tid => $tnome): ?>
                    <option value="<?= (int) $tid ?>" <?= $fTurmaId === (int) $tid ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string) $tnome) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="filtro_desemp_professor" class="block text-sm font-medium text-gray-700 mb-1">Professor</label>
                <select id="filtro_desemp_professor" name="professor_id"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white text-sm">
                    <option value="">Todos os professores</option>
                    <?php if ($temCoordenacao): ?>
                    <option value="coordenacao" <?= $fProfessorRaw === 'coordenacao' ? 'selected' : '' ?>>Coordenação / grade</option>
                    <?php endif; ?>
                    <?php foreach ($opProfessores as $pid => $pnome): ?>
                        <?php if ((int) $pid <= 0) { continue; } ?>
                    <option value="<?= (int) $pid ?>" <?= $fProfessorRaw === (string) (int) $pid ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string) $pnome) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <p class="text-xs text-slate-500">
                Professor: gráfico de linha por turma. Turma: gráfico de linha por disciplina.
            </p>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex flex-wrap gap-2 justify-end">
            <a href="<?= htmlspecialchars($urlDesempenho, ENT_QUOTES, 'UTF-8') ?>"
               class="inline-flex items-center px-4 py-2 rounded-lg border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">
                Limpar
            </a>
            <button type="submit" class="btn-primary-custom inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold">
                Aplicar
            </button>
        </div>
    </form>
</aside>

<?php
$jsonFlagsDash = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
$cspNonceAttr = $csp_nonce_attr ?? (\App\Core\CspPolitica::attrNonce() ?? '');
?>
<script <?= $cspNonceAttr ?> src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>
<script <?= $cspNonceAttr ?>>
(function () {
    window.openFilterDrawerDesempenho = function () {
        var backdrop = document.getElementById('filterDrawerDesempenhoBackdrop');
        var drawer = document.getElementById('filterDrawerDesempenho');
        if (!backdrop || !drawer) return;
        backdrop.classList.remove('hidden');
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    };
    window.closeFilterDrawerDesempenho = function () {
        var backdrop = document.getElementById('filterDrawerDesempenhoBackdrop');
        var drawer = document.getElementById('filterDrawerDesempenho');
        if (!backdrop || !drawer) return;
        backdrop.classList.add('hidden');
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };

    var labelsTurmas = <?= json_encode(array_values($chartTurmasLabels), $jsonFlagsDash) ?>;
    var valoresTurmas = <?= json_encode(array_values($chartTurmasValores), $jsonFlagsDash) ?>;
    var labelsMaterias = <?= json_encode(array_values($chartMateriasLabels), $jsonFlagsDash) ?>;
    var valoresMaterias = <?= json_encode(array_values($chartMateriasValores), $jsonFlagsDash) ?>;
    var labelsFaixas = <?= json_encode(array_values($chartFaixasLabels), $jsonFlagsDash) ?>;
    var valoresFaixas = <?= json_encode(array_values($chartFaixasValores), $jsonFlagsDash) ?>;
    var labelsLinha = <?= json_encode(array_values($serieLinhaLabels), $jsonFlagsDash) ?>;
    var valoresLinha = <?= json_encode(array_values($serieLinhaValores), $jsonFlagsDash) ?>;
    var corte = <?= json_encode($mediaMinima, $jsonFlagsDash) ?>;

    function corBarra(v) {
        if (v == null) return '#94a3b8';
        return v < corte ? '#f43f5e' : '#6366f1';
    }

    if (window.Chart) {
        var ctxLinha = document.getElementById('chartSerieLinha');
        if (ctxLinha && labelsLinha.length) {
            new Chart(ctxLinha, {
                type: 'line',
                data: {
                    labels: labelsLinha,
                    datasets: [{
                        label: 'Média',
                        data: valoresLinha,
                        borderColor: '#8b5cf6',
                        backgroundColor: 'rgba(139, 92, 246, 0.18)',
                        borderWidth: 2.5,
                        pointBackgroundColor: '#8b5cf6',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 5,
                        fill: true,
                        tension: 0.35
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function (ctx) {
                                    var v = ctx.parsed.y;
                                    return v == null ? 'Sem nota' : ('Média: ' + Number(v).toFixed(1).replace('.', ','));
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 10,
                            ticks: { stepSize: 2, color: '#94a3b8' },
                            grid: { color: '#e2e8f0' }
                        },
                        x: {
                            ticks: { color: '#64748b', maxRotation: 0, autoSkip: true },
                            grid: { display: false }
                        }
                    }
                }
            });
        }

        var ctxT = document.getElementById('chartMediaTurmas');
        if (ctxT) {
            new Chart(ctxT, {
                type: 'bar',
                data: {
                    labels: labelsTurmas,
                    datasets: [{
                        label: 'Média',
                        data: valoresTurmas,
                        backgroundColor: valoresTurmas.map(corBarra),
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, max: 10, ticks: { stepSize: 2 } }
                    }
                }
            });
        }

        var ctxM = document.getElementById('chartMediaMaterias');
        if (ctxM) {
            new Chart(ctxM, {
                type: 'bar',
                data: {
                    labels: labelsMaterias,
                    datasets: [{
                        label: 'Média',
                        data: valoresMaterias,
                        backgroundColor: valoresMaterias.map(corBarra),
                        borderRadius: 6
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { beginAtZero: true, max: 10, ticks: { stepSize: 2 } }
                    }
                }
            });
        }

        var ctxF = document.getElementById('chartFaixas');
        if (ctxF) {
            new Chart(ctxF, {
                type: 'doughnut',
                data: {
                    labels: labelsFaixas,
                    datasets: [{
                        data: valoresFaixas,
                        backgroundColor: ['#fecaca', '#fdba74', '#fde68a', '#a5b4fc', '#6ee7b7']
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } }
                    }
                }
            });
        }
    }
})();
</script>
