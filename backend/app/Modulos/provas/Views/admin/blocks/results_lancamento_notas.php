<?php
$tituloBloco = (string) ($bloco['titulo'] ?? 'Evento');
$blocoId = (int) ($bloco['id'] ?? 0);
\App\Modulos\EventosAvaliativos\Services\RetornoListaProva::registrar($blocoId);
$urlVoltarLista = \App\Modulos\EventosAvaliativos\Services\RetornoListaProva::endereco($blocoId);
$urlVoltarGerenciar = URL . '/admin/provas/blocos/' . $blocoId . '/gerenciar';
$modEventosAvaliativos = \App\Core\LayoutHelper::isModuleEnabled('eventos_avaliativos');
$filtros = is_array($filtros ?? null) ? $filtros : [];
$opcoes = is_array($opcoes_filtro ?? null) ? $opcoes_filtro : [];
$totais = is_array($totais ?? null) ? $totais : [
    'total' => 0,
    'com_nota' => 0,
    'sem_nota' => 0,
    'transferidos' => 0,
];
$professores = is_array($opcoes['professores'] ?? null) ? $opcoes['professores'] : [];
$materias = is_array($opcoes['materias'] ?? null) ? $opcoes['materias'] : [];
$turmas = is_array($opcoes['turmas'] ?? null) ? $opcoes['turmas'] : [];

$fProfessor = (int) ($filtros['professor_id'] ?? 0);
$fProfessorRaw = (string) ($filtros['professor_filtro'] ?? '');
$fMateria = (int) ($filtros['materia_id'] ?? 0);
$fTurma = (int) ($filtros['turma_id'] ?? 0);
$fAluno = (string) ($filtros['aluno'] ?? '');
$fSituacao = (string) ($filtros['situacao_nota'] ?? '');
$fTransferido = (string) ($filtros['transferido'] ?? '');
$temCoordenacao = !empty($opcoes['tem_coordenacao']);
$mediaMinima = (float) ($media_minima ?? 6.0);
if ($mediaMinima <= 0) {
    $mediaMinima = 6.0;
}

$matriz = is_array($matriz ?? null) ? $matriz : ['colunas' => [], 'linhas' => []];
$matrizExport = is_array($matriz_exportacao ?? null) ? $matriz_exportacao : $matriz;
$colunas = is_array($matriz['colunas'] ?? null) ? $matriz['colunas'] : [];
$linhasMatriz = is_array($matriz['linhas'] ?? null) ? $matriz['linhas'] : [];
$colunasExport = is_array($matrizExport['colunas'] ?? null) ? $matrizExport['colunas'] : $colunas;
$linhasExportMatriz = is_array($matrizExport['linhas'] ?? null) ? $matrizExport['linhas'] : $linhasMatriz;

$urlRelatorio = URL . '/admin/provas/blocos/' . $blocoId . '/resultados';
$urlDesempenho = URL . '/admin/provas/blocos/' . $blocoId . '/desempenho';
$urlPdfOficial = URL . '/admin/provas/blocos/' . $blocoId . '/resultados-pdf';
$urlLimpar = $urlRelatorio;

$filtrosAtivosChips = [];
$filtrosAtivosCount = 0;
if ($fMateria > 0) {
    $filtrosAtivosCount++;
    $filtrosAtivosChips[] = 'Matéria: ' . ($materias[$fMateria] ?? ('#' . $fMateria));
}
if ($fProfessorRaw === 'coordenacao') {
    $filtrosAtivosCount++;
    $filtrosAtivosChips[] = 'Professor: Coordenação';
} elseif ($fProfessor > 0) {
    $filtrosAtivosCount++;
    $filtrosAtivosChips[] = 'Professor: ' . ($professores[$fProfessor] ?? ('#' . $fProfessor));
}
if ($fTurma > 0) {
    $filtrosAtivosCount++;
    $filtrosAtivosChips[] = 'Turma: ' . ($turmas[$fTurma] ?? ('#' . $fTurma));
}
if ($fAluno !== '') {
    $filtrosAtivosCount++;
    $filtrosAtivosChips[] = 'Aluno: ' . $fAluno;
}
if ($fSituacao === 'com_nota') {
    $filtrosAtivosCount++;
    $filtrosAtivosChips[] = 'Com nota';
} elseif ($fSituacao === 'sem_nota') {
    $filtrosAtivosCount++;
    $filtrosAtivosChips[] = 'Sem nota';
}
if ($fTransferido === '1') {
    $filtrosAtivosCount++;
    $filtrosAtivosChips[] = 'Somente transferidos';
} elseif ($fTransferido === '0') {
    $filtrosAtivosCount++;
    $filtrosAtivosChips[] = 'Somente ativos';
}

$fmtNota = static function ($nota): string {
    if ($nota === null || $nota === '') {
        return '';
    }
    return number_format((float) $nota, 1, ',', '.');
};

$exportLinhas = [];
foreach ($linhasExportMatriz as $lnExp) {
    $row = [
        'aluno' => \App\Helpers\AlunoLancamentoNotaHelper::rotuloNomeComTransferencia(
            (string) ($lnExp['aluno_nome'] ?? ''),
            !empty($lnExp['transferido']),
            (int) ($lnExp['aluno_id'] ?? 0),
            (int) ($lnExp['turma_id'] ?? 0)
        ),
        'turma' => (string) ($lnExp['turma_nome'] ?? ''),
        'notas' => [],
    ];
    $notasExp = is_array($lnExp['notas'] ?? null) ? $lnExp['notas'] : [];
    foreach ($colunasExport as $colExp) {
        $midExp = (int) ($colExp['materia_id'] ?? 0);
        $cel = $notasExp[$midExp] ?? null;
        $notaRaw = is_array($cel) ? ($cel['nota'] ?? null) : null;
        $row['notas'][] = ($notaRaw === null || $notaRaw === '') ? '' : $fmtNota($notaRaw);
    }
    $exportLinhas[] = $row;
}

$totalAlunos = count($linhasMatriz);
$abasTurma = [];
foreach ($linhasMatriz as $lnAba) {
    $tidAba = (int) ($lnAba['turma_id'] ?? 0);
    $nomeAba = trim((string) ($lnAba['turma_nome'] ?? ''));
    if ($nomeAba === '') {
        $nomeAba = $tidAba > 0 ? ('Turma #' . $tidAba) : 'Sem turma';
    }
    $chaveAba = $tidAba > 0 ? ('t' . $tidAba) : ('n' . md5($nomeAba));
    if (!isset($abasTurma[$chaveAba])) {
        $abasTurma[$chaveAba] = [
            'turma_id' => $tidAba,
            'turma_nome' => $nomeAba,
            'linhas' => [],
        ];
    }
    $abasTurma[$chaveAba]['linhas'][] = $lnAba;
}
uasort($abasTurma, static function (array $a, array $b): int {
    return strcasecmp((string) ($a['turma_nome'] ?? ''), (string) ($b['turma_nome'] ?? ''));
});
$abasTurma = array_values($abasTurma);
$abaAtivaIdx = 0;
if ($fTurma > 0) {
    foreach ($abasTurma as $idxAba => $abaItem) {
        if ((int) ($abaItem['turma_id'] ?? 0) === $fTurma) {
            $abaAtivaIdx = $idxAba;
            break;
        }
    }
}

$btnIconeAcao = 'inline-flex items-center justify-center w-10 h-10 rounded-lg';
$btnCabecalho = 'inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50';
$slugArquivo = preg_replace('/[^a-zA-Z0-9_-]+/', '-', 'relatorio-notas-' . $tituloBloco);
$slugArquivo = trim((string) $slugArquivo, '-');
if ($slugArquivo === '') {
    $slugArquivo = 'relatorio-notas';
}

$nomeEventoHeader = trim((string) ($nome_evento_header ?? $tituloBloco));
if ($nomeEventoHeader === '') {
    $nomeEventoHeader = $tituloBloco;
}
$colspanVazio = 1 + count($colunas);
?>

<style>
    .relatorio-notas-grade { border-collapse: collapse; }
    .relatorio-notas-grade th,
    .relatorio-notas-grade td { border: 1px solid #e2e8f0; }
    .relatorio-notas-grade thead th {
        background: #f8fafc;
        color: #64748b;
        border-color: #e2e8f0;
        font-size: 11px;
        font-weight: 600;
        letter-spacing: .04em;
        line-height: 1.25;
        text-transform: uppercase;
    }
    .relatorio-notas-grade tbody tr:nth-child(even) td { background: #f8fafc; }
    .relatorio-notas-grade tbody tr:nth-child(odd) td { background: #fff; }
    .relatorio-notas-grade td.nota { color: #047857; font-weight: 600; }
    .relatorio-notas-grade td.abaixo { color: #b91c1c; font-weight: 700; background: #fef2f2 !important; }
    .relatorio-notas-grade td.sem-nota { color: #b45309; font-weight: 500; }
    .relatorio-notas-grade td.sticky-aluno,
    .relatorio-notas-grade th.sticky-aluno {
        position: sticky;
        left: 0;
        z-index: 2;
    }
    .relatorio-notas-grade thead th.sticky-aluno {
        z-index: 3;
        background: #f8fafc;
    }
    .relatorio-turma-tabs {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.25rem;
        padding: 0.25rem;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        border-radius: 0.75rem;
    }
    .relatorio-turma-tab {
        display: inline-flex;
        align-items: center;
        gap: 0.375rem;
        padding: 0.375rem 0.75rem;
        border-radius: 0.5rem;
        border: 0;
        background: transparent;
        color: #64748b;
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1.25;
        cursor: pointer;
        transition: background-color .15s ease, color .15s ease, box-shadow .15s ease;
    }
    .relatorio-turma-tab:hover {
        background: #fff;
        color: #334155;
    }
    .relatorio-turma-tab.is-active {
        background: var(--primary-color, #0f766e);
        color: var(--primary-text-color, #fff);
        box-shadow: 0 1px 2px rgba(15, 23, 42, .12);
    }
    .relatorio-turma-tab .relatorio-turma-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 1.25rem;
        height: 1.25rem;
        padding: 0 0.35rem;
        border-radius: 999px;
        font-size: 0.7rem;
        font-weight: 700;
        background: rgba(148, 163, 184, .25);
        color: inherit;
    }
    .relatorio-turma-tab.is-active .relatorio-turma-count {
        background: rgba(255, 255, 255, .22);
    }
</style>

<div id="relatorio-notas-page">
<?php if ($modEventosAvaliativos): ?>
<?php
$page_header_title = $nomeEventoHeader;
$page_header_subtitle = 'Relatório de notas lançadas';
$page_header_icon = 'fa-solid fa-chart-column';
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
<div class="py-2.5 flex flex-wrap items-center justify-between gap-2 relatorio-notas-actions">
    <a href="<?= htmlspecialchars($urlVoltarGerenciar, ENT_QUOTES, 'UTF-8') ?>" class="<?= $btnCabecalho ?>">
        <i class="fa-solid fa-arrow-left text-gray-500 text-xs" aria-hidden="true"></i>
        Voltar
    </a>
    <div class="flex flex-wrap items-center gap-2 justify-end">
        <button type="button" data-csp-click="openFilterDrawer" class="<?= $btnCabecalho ?>">
            <i class="fa-solid fa-filter text-xs" aria-hidden="true"></i>
            Filtros
            <?php if ($filtrosAtivosCount > 0): ?>
            <span class="inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= (int) $filtrosAtivosCount ?></span>
            <?php endif; ?>
        </button>
        <a href="<?= htmlspecialchars($urlDesempenho, ENT_QUOTES, 'UTF-8') ?>"
           class="<?= $btnCabecalho ?>"
           title="Desempenho">
            <i class="fa-solid fa-gauge-high text-indigo-600 text-xs" aria-hidden="true"></i>
            Desempenho
        </a>
        <button type="button" data-csp-click="exportarRelatorioExcel"
                class="<?= $btnIconeAcao ?> bg-emerald-600 text-white hover:bg-emerald-700"
                title="Exportar Excel"
                aria-label="Exportar Excel">
            <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
        </button>
        <a href="<?= htmlspecialchars($urlPdfOficial, ENT_QUOTES, 'UTF-8') ?>"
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
            <h2 class="text-2xl font-bold text-gray-900">Relatório de notas lançadas</h2>
            <p class="text-gray-600 mt-1"><?= htmlspecialchars($tituloBloco) ?></p>
        </div>
        <div class="flex flex-wrap gap-2 relatorio-notas-actions">
            <button type="button" data-csp-click="openFilterDrawer"
                    class="relative inline-flex items-center gap-2 px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50">
                <i class="fa-solid fa-filter" aria-hidden="true"></i>
                Filtros
                <?php if ($filtrosAtivosCount > 0): ?>
                <span class="inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= (int) $filtrosAtivosCount ?></span>
                <?php endif; ?>
            </button>
            <a href="<?= htmlspecialchars($urlDesempenho, ENT_QUOTES, 'UTF-8') ?>"
               class="<?= $btnCabecalho ?>"
               title="Desempenho">
                <i class="fa-solid fa-gauge-high text-indigo-600 text-xs" aria-hidden="true"></i>
                Desempenho
            </a>
            <button type="button" data-csp-click="exportarRelatorioExcel"
                    class="<?= $btnIconeAcao ?> bg-emerald-600 text-white hover:bg-emerald-700"
                    title="Exportar Excel"
                    aria-label="Exportar Excel">
                <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
            </button>
            <a href="<?= htmlspecialchars($urlPdfOficial, ENT_QUOTES, 'UTF-8') ?>"
               target="_blank" rel="noopener"
               class="<?= $btnIconeAcao ?> bg-red-600 text-white hover:bg-red-700"
               title="Exportar PDF"
               aria-label="Exportar PDF">
                <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
            </a>
            <a href="<?= htmlspecialchars($urlVoltarLista, ENT_QUOTES, 'UTF-8') ?>"
               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50"
               title="Voltar">
                <i class="fa-solid fa-arrow-left text-gray-500" aria-hidden="true"></i>
                Voltar
            </a>
        </div>
    </div>
<?php endif; ?>

    <?php if ($filtrosAtivosChips !== []): ?>
    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm text-gray-600 relatorio-notas-chips">
        <?php foreach ($filtrosAtivosChips as $chip): ?>
            <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-medium"><?= htmlspecialchars($chip) ?></span>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div id="relatorio-notas-export-root" class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden mb-6">
        <div id="tabelaRelatorioNotasScreen">
            <?php if ($abasTurma === []): ?>
            <div class="px-4 py-8 text-center text-gray-500 text-sm">
                Nenhum registro encontrado<?= $filtrosAtivosCount > 0 ? ' com os filtros atuais' : '' ?>.
            </div>
            <?php else: ?>
            <div class="px-4 py-3 bg-slate-50 border-b border-gray-200">
                <div class="relatorio-turma-tabs" role="tablist" aria-label="Turmas">
                    <?php foreach ($abasTurma as $idxAba => $aba): ?>
                    <button type="button"
                            role="tab"
                            id="relatorio-tab-<?= (int) $idxAba ?>"
                            aria-selected="<?= $idxAba === $abaAtivaIdx ? 'true' : 'false' ?>"
                            aria-controls="relatorio-panel-<?= (int) $idxAba ?>"
                            data-csp-click="abrirAbaRelatorioTurma"
                            data-csp-arg="<?= (int) $idxAba ?>"
                            class="relatorio-turma-tab<?= $idxAba === $abaAtivaIdx ? ' is-active' : '' ?>">
                        <?= htmlspecialchars((string) ($aba['turma_nome'] ?? 'Turma')) ?>
                        <span class="relatorio-turma-count"><?= count($aba['linhas'] ?? []) ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php foreach ($abasTurma as $idxAba => $aba): ?>
            <div id="relatorio-panel-<?= (int) $idxAba ?>"
                 role="tabpanel"
                 aria-labelledby="relatorio-tab-<?= (int) $idxAba ?>"
                 class="relatorio-turma-panel overflow-x-auto <?= $idxAba === $abaAtivaIdx ? '' : 'hidden' ?>">
                <table class="relatorio-notas-grade min-w-full text-sm">
                    <thead>
                        <tr>
                            <th class="sticky-aluno px-3 py-2 text-left font-semibold whitespace-nowrap">Aluno</th>
                            <?php foreach ($colunas as $col): ?>
                            <th class="px-2 py-2 text-center font-semibold whitespace-nowrap min-w-[3.5rem]"
                                title="<?= htmlspecialchars((string) ($col['nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars((string) ($col['sigla'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($aba['linhas'])): ?>
                        <tr>
                            <td colspan="<?= max(1, $colspanVazio) ?>" class="px-4 py-8 text-center text-gray-500">
                                Nenhum aluno nesta turma.
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($aba['linhas'] as $ln): ?>
                            <?php
                            $transferido = !empty($ln['transferido']);
                            $nomeAluno = \App\Helpers\AlunoLancamentoNotaHelper::rotuloNomeComTransferencia(
                                (string) ($ln['aluno_nome'] ?? ''),
                                $transferido,
                                (int) ($ln['aluno_id'] ?? 0),
                                (int) ($ln['turma_id'] ?? 0)
                            );
                            $notasLinha = is_array($ln['notas'] ?? null) ? $ln['notas'] : [];
                            $bgSticky = $transferido ? 'bg-gray-100' : '';
                            ?>
                            <tr class="<?= $transferido ? 'text-gray-500' : '' ?>">
                                <td class="sticky-aluno px-3 py-1.5 text-left font-medium whitespace-nowrap <?= $bgSticky !== '' ? $bgSticky : '' ?> <?= $transferido ? 'text-gray-500' : 'text-gray-900' ?>">
                                    <?= htmlspecialchars($nomeAluno) ?>
                                </td>
                                <?php foreach ($colunas as $col): ?>
                                <?php
                                $mid = (int) ($col['materia_id'] ?? 0);
                                $cel = $notasLinha[$mid] ?? null;
                                $notaRaw = is_array($cel) ? ($cel['nota'] ?? null) : null;
                                $temNota = ($notaRaw !== null && $notaRaw !== '');
                                $abaixo = $temNota && (float) $notaRaw < $mediaMinima;
                                $classeCel = !$temNota ? 'sem-nota' : ($abaixo ? 'abaixo' : 'nota');
                                ?>
                                <td class="px-2 py-1.5 text-center <?= $classeCel ?>">
                                    <?= $temNota ? htmlspecialchars($fmtNota($notaRaw)) : '—' ?>
                                </td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Offcanvas filtros -->
<div id="filterDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeFilterDrawer"></div>
<aside id="filterDrawer"
       class="fixed inset-y-0 right-0 z-50 w-full max-w-md bg-white shadow-2xl transform translate-x-full transition-transform duration-200 ease-out flex flex-col"
       aria-hidden="true">
    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
        <h3 class="text-lg font-semibold text-gray-900">Filtros</h3>
        <button type="button" data-csp-click="closeFilterDrawer" class="text-gray-400 hover:text-gray-600" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl" aria-hidden="true"></i>
        </button>
    </div>
    <form method="get" action="<?= htmlspecialchars($urlRelatorio) ?>" class="flex flex-col flex-1 overflow-hidden">
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
            <div>
                <label for="filtro_materia" class="block text-sm font-medium text-gray-700 mb-1">Matéria</label>
                <select id="filtro_materia" name="materia_id"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="">Todas</option>
                    <?php foreach ($materias as $id => $nome): ?>
                        <option value="<?= (int) $id ?>" <?= $fMateria === (int) $id ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $nome) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="filtro_professor" class="block text-sm font-medium text-gray-700 mb-1">Professor</label>
                <select id="filtro_professor" name="professor_id"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="">Todos</option>
                    <?php if ($temCoordenacao): ?>
                        <option value="coordenacao" <?= $fProfessorRaw === 'coordenacao' ? 'selected' : '' ?>>
                            Coordenação (sem professor)
                        </option>
                    <?php endif; ?>
                    <?php foreach ($professores as $id => $nome): ?>
                        <?php if ((int) $id <= 0) { continue; } ?>
                        <option value="<?= (int) $id ?>" <?= $fProfessorRaw !== 'coordenacao' && $fProfessor === (int) $id ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $nome) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="filtro_turma" class="block text-sm font-medium text-gray-700 mb-1">Turma</label>
                <select id="filtro_turma" name="turma_id"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="">Todas</option>
                    <?php foreach ($turmas as $id => $nome): ?>
                        <option value="<?= (int) $id ?>" <?= $fTurma === (int) $id ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $nome) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="filtro_aluno" class="block text-sm font-medium text-gray-700 mb-1">Aluno</label>
                <input id="filtro_aluno" type="text" name="aluno" value="<?= htmlspecialchars($fAluno) ?>"
                       placeholder="Buscar por nome"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg">
            </div>
            <div>
                <label for="filtro_situacao" class="block text-sm font-medium text-gray-700 mb-1">Situação da nota</label>
                <select id="filtro_situacao" name="situacao_nota"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="" <?= $fSituacao === '' ? 'selected' : '' ?>>Todas</option>
                    <option value="com_nota" <?= $fSituacao === 'com_nota' ? 'selected' : '' ?>>Com nota</option>
                    <option value="sem_nota" <?= $fSituacao === 'sem_nota' ? 'selected' : '' ?>>Sem nota</option>
                </select>
            </div>
            <div>
                <label for="filtro_transferido" class="block text-sm font-medium text-gray-700 mb-1">Transferido</label>
                <select id="filtro_transferido" name="transferido"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="" <?= $fTransferido === '' ? 'selected' : '' ?>>Todos</option>
                    <option value="1" <?= $fTransferido === '1' ? 'selected' : '' ?>>Somente transferidos</option>
                    <option value="0" <?= $fTransferido === '0' ? 'selected' : '' ?>>Somente ativos</option>
                </select>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex gap-3">
            <a href="<?= htmlspecialchars($urlLimpar) ?>"
               class="flex-1 px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-center text-gray-700 bg-white hover:bg-gray-50">
                Limpar
            </a>
            <button type="submit"
                    class="flex-1 px-4 py-2.5 btn-primary-custom rounded-lg text-sm font-semibold hover:opacity-90">
                Aplicar
            </button>
        </div>
    </form>
</aside>

<script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
(function () {
    var EXPORT_COLUNAS = <?= json_encode(array_map(static function ($c) {
        return (string) ($c['sigla'] ?? '');
    }, $colunasExport), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var EXPORT_LINHAS = <?= json_encode($exportLinhas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var ARQUIVO_BASE = <?= json_encode($slugArquivo, JSON_UNESCAPED_UNICODE) ?>;

    window.openFilterDrawer = function () {
        document.getElementById('filterDrawerBackdrop').classList.remove('hidden');
        var drawer = document.getElementById('filterDrawer');
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    };

    window.closeFilterDrawer = function () {
        document.getElementById('filterDrawerBackdrop').classList.add('hidden');
        var drawer = document.getElementById('filterDrawer');
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };

    window.abrirAbaRelatorioTurma = function (indice) {
        var idx = parseInt(indice, 10);
        if (isNaN(idx) || idx < 0) {
            return;
        }
        var tabs = document.querySelectorAll('.relatorio-turma-tab');
        var panels = document.querySelectorAll('.relatorio-turma-panel');
        tabs.forEach(function (tab, i) {
            var ativa = i === idx;
            tab.setAttribute('aria-selected', ativa ? 'true' : 'false');
            tab.classList.toggle('is-active', ativa);
        });
        panels.forEach(function (panel, i) {
            panel.classList.toggle('hidden', i !== idx);
        });
    };

    function csvCell(value) {
        var text = String(value == null ? '' : value).replace(/"/g, '""');
        return '"' + text + '"';
    }

    window.exportarRelatorioExcel = function () {
        var cabeca = ['Aluno', 'Turma'].concat(EXPORT_COLUNAS);
        var linhas = [cabeca];
        EXPORT_LINHAS.forEach(function (row) {
            linhas.push([row.aluno, row.turma].concat(row.notas || []));
        });
        var csv = '\uFEFF' + linhas.map(function (row) {
            return row.map(csvCell).join(';');
        }).join('\n');
        var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = ARQUIVO_BASE + '.csv';
        link.click();
        URL.revokeObjectURL(link.href);
    };
})();
</script>
