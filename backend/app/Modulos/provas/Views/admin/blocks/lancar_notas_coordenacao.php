<?php
$bloco = $bloco ?? [];
$linhas = $linhas ?? [];
$materiasFiltro = $materias_filtro ?? [];
$combosFiltro = is_array($combos_filtro ?? null) ? $combos_filtro : [];
$professoresFiltro = is_array($professores_filtro ?? null) ? $professores_filtro : [];
$turmasFiltro = $turmas_filtro ?? [];
$seriesFiltro = $series_filtro ?? [];
$materiaIdFiltro = (int) ($materia_id_filtro ?? 0);
$materiaNomeFiltro = trim((string) ($materia_nome_filtro ?? ''));
if ($materiaNomeFiltro === '' && $materiaIdFiltro > 0) {
    $materiaNomeFiltro = trim((string) ($materiasFiltro[$materiaIdFiltro] ?? ''));
}
$professorIdFiltro = (int) ($professor_id_filtro ?? 0);
$professorNomeFiltro = trim((string) ($professor_nome_filtro ?? ''));
if ($professorNomeFiltro === '' && $professorIdFiltro > 0) {
    $professorNomeFiltro = trim((string) ($professoresFiltro[$professorIdFiltro] ?? ''));
}
if ($professorNomeFiltro === '' && $combosFiltro !== []) {
    foreach ($combosFiltro as $comboNomeUi) {
        if ((int) ($comboNomeUi['materia_id'] ?? 0) === $materiaIdFiltro
            && (int) ($comboNomeUi['professor_id'] ?? 0) === $professorIdFiltro) {
            $professorNomeFiltro = trim((string) ($comboNomeUi['professor_nome'] ?? ''));
            if ($materiaNomeFiltro === '') {
                $materiaNomeFiltro = trim((string) ($comboNomeUi['materia_nome'] ?? ''));
            }
            break;
        }
    }
}
$turmaIdFiltro = (int) ($turma_id_filtro ?? 0);
$serieIdFiltro = (int) ($serie_id_filtro ?? 0);
$alunoFiltro = trim((string) ($aluno_filtro ?? ''));
$ordenarFiltro = (string) ($ordenar_filtro ?? 'nome');
$ordensOk = ['nome', 'nome_desc', 'chamada', 'chamada_desc', 'sexo'];
if (!in_array($ordenarFiltro, $ordensOk, true)) {
    $ordenarFiltro = 'nome';
}
$pagina = max(1, (int) ($pagina ?? 1));
$porPagina = (int) ($por_pagina ?? 40);
if (!in_array($porPagina, [20, 40, 60, 100], true)) {
    $porPagina = 40;
}
$totalLinhas = (int) ($total_linhas ?? count($linhas));
$totalPaginas = max(1, (int) ($total_paginas ?? 1));
// Quem abre esta tela é a coordenação: pode corrigir nota que o professor já lançou.
$edicaoDesbloqueada = true;
$bloqueiosTurma = $bloqueios_turma ?? [];
$paginaTravada = $bloqueiosTurma && !array_diff(array_column($linhas, 'turma_id'), array_keys($bloqueiosTurma));
$csrfToken = $csrf_token ?? '';
$flash = $flash ?? [];
$notaUnicaTodasMaterias = !empty($bloco['nota_unica_todas_materias']);
$mostrarProfessor = !empty($mostrar_professor);
$enacColagHabilitado = !empty($enac_colag_habilitado);
$mostrarMateria = !$notaUnicaTodasMaterias && $materiaIdFiltro <= 0;
$colunasTabela = 6 + ($mostrarMateria ? 1 : 0) + ($mostrarProfessor ? 1 : 0);
$blocoId = (int) ($bloco['id'] ?? 0);
$escalaMax = (float) ($escala_max ?? 10);
if ($escalaMax <= 0) {
    $escalaMax = 10.0;
}
if ($escalaMax > 100) {
    $escalaMax = 100.0;
}
$escalaMaxRotulo = (string) (int) $escalaMax;
\App\Modulos\EventosAvaliativos\Services\RetornoListaProva::registrar($blocoId);
$modEventosAvaliativos = \App\Core\LayoutHelper::isModuleEnabled('eventos_avaliativos');
$urlVoltarGerenciar = URL . '/admin/provas/blocos/' . $blocoId . '/gerenciar';
$urlVoltarLista = $urlVoltarGerenciar;
$actionFiltro = URL . '/admin/provas/blocos/' . $blocoId . '/lancar-notas-coordenacao';
$urlDesbloquear = URL . '/admin/provas/blocos/' . $blocoId . '/lancar-notas-coordenacao/desbloquear';
$nomeEventoHeader = trim((string) ($bloco['titulo'] ?? 'Evento'));
$eventoAvaliativoId = (int) ($bloco['evento_avaliativo_id'] ?? 0);
if ($modEventosAvaliativos && $eventoAvaliativoId > 0) {
    try {
        $eventoPai = (new \App\Modulos\EventosAvaliativos\Models\EventoAvaliativo())->findById($eventoAvaliativoId);
        $nomePai = trim((string) ($eventoPai['nome'] ?? ''));
        if ($nomePai !== '') {
            $nomeEventoHeader = $nomePai;
        }
    } catch (\Throwable $e) {
        // Mantém o título do bloco.
    }
}
$nomeProfCabecalho = $professorNomeFiltro;
if ($nomeProfCabecalho !== '' && strcasecmp($nomeProfCabecalho, 'Coordenação') === 0) {
    $nomeProfCabecalho = '';
}
$subtituloPartes = ['Lançamento de notas'];
if (!$notaUnicaTodasMaterias && $materiaNomeFiltro !== '') {
    $subtituloPartes[] = $materiaNomeFiltro;
}
if ($nomeProfCabecalho !== '') {
    $subtituloPartes[] = $nomeProfCabecalho;
}
$subtituloHeader = implode(' • ', $subtituloPartes);

$filtrosAtivos = [];
if ($alunoFiltro !== '') {
    $filtrosAtivos[] = 'Aluno: ' . $alunoFiltro;
}
if (!$notaUnicaTodasMaterias && $professorIdFiltro > 0 && $nomeProfCabecalho !== '') {
    $filtrosAtivos[] = 'Professor: ' . $nomeProfCabecalho;
}
if (!$notaUnicaTodasMaterias && $materiaNomeFiltro !== '') {
    $filtrosAtivos[] = 'Matéria: ' . $materiaNomeFiltro;
}
if ($serieIdFiltro > 0) {
    $filtrosAtivos[] = 'Série: ' . ($seriesFiltro[$serieIdFiltro] ?? ('#' . $serieIdFiltro));
}
if ($turmaIdFiltro > 0) {
    $filtrosAtivos[] = 'Turma: ' . ($turmasFiltro[$turmaIdFiltro] ?? ('#' . $turmaIdFiltro));
}
$rotulosOrdenar = [
    'nome' => 'Nome (A–Z)',
    'nome_desc' => 'Nome (Z–A)',
    'chamada' => 'Nº da chamada',
    'chamada_desc' => 'Nº da chamada (decrescente)',
    'sexo' => 'Sexo',
];
$filtrosAtivos[] = 'Ordem: ' . ($rotulosOrdenar[$ordenarFiltro] ?? $ordenarFiltro);

$qsBase = array_filter([
    'materia_id' => $materiaIdFiltro > 0 ? $materiaIdFiltro : null,
    'professor_id' => (!$notaUnicaTodasMaterias && $combosFiltro !== [])
        ? $professorIdFiltro
        : ($professorIdFiltro > 0 ? $professorIdFiltro : null),
    'turma_id' => $turmaIdFiltro > 0 ? $turmaIdFiltro : null,
    'serie_id' => $serieIdFiltro > 0 ? $serieIdFiltro : null,
    'aluno' => $alunoFiltro !== '' ? $alunoFiltro : null,
    'ordenar' => $ordenarFiltro !== 'nome' ? $ordenarFiltro : null,
    'por_pagina' => $porPagina !== 40 ? $porPagina : null,
], static fn($v) => $v !== null && $v !== '');
$urlPagina = static function (int $p) use ($actionFiltro, $qsBase): string {
    $q = $qsBase;
    if ($p > 1) {
        $q['pagina'] = $p;
    }
    $qs = http_build_query($q);
    return $qs !== '' ? $actionFiltro . '?' . $qs : $actionFiltro;
};
?>

<?php if ($modEventosAvaliativos): ?>
<?php
$page_header_title = $nomeEventoHeader;
$page_header_subtitle = $subtituloHeader;
$page_header_icon = 'fa-solid fa-clipboard-check';
$page_header_actions = '';
$trilhaItens = \App\Helpers\TrilhaAdmin::montar(
    '',
    $nomeEventoHeader,
    \App\Modulos\EventosAvaliativos\Services\RetornoListaProva::trilhaParaBloco($blocoId, $nomeEventoHeader)
);
$btnCabecalho = 'inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50';
?>
<div class="[&>div]:!mb-2">
<?php include \App\Core\ViewPaths::adminPartial('page_header_list.php'); ?>
<?php $prazoAno = (int) ($bloco['ano_letivo'] ?? 0); $prazoPeriodo = (int) ($bloco['bimestre'] ?? 0); include __DIR__ . '/../../../../fechamento/Views/_partials/prazo_lancamento.php'; ?>
</div>
<hr class="border-0 border-t border-gray-200 my-0">
<div class="py-2.5 flex flex-wrap items-center justify-between gap-2">
    <a href="<?= htmlspecialchars($urlVoltarGerenciar, ENT_QUOTES, 'UTF-8') ?>" class="<?= $btnCabecalho ?>">
        <i class="fa-solid fa-arrow-left text-gray-500 text-xs" aria-hidden="true"></i>
        Voltar
    </a>
    <div class="flex flex-wrap items-center gap-2 justify-end">
        <button type="button" data-csp-click="openFilterDrawer" class="<?= $btnCabecalho ?>">
            <i class="fa-solid fa-filter text-xs" aria-hidden="true"></i>
            Filtros
        </button>
        <button type="button" data-csp-click="openLogDrawer"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-800 text-sm font-medium hover:bg-indigo-100">
            <i class="fa-solid fa-clock-rotate-left text-xs" aria-hidden="true"></i>
            Log
        </button>
        <button type="button" id="importacao-notas-internas" data-csp-click="openImportarDrawer"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-emerald-300 bg-white text-gray-700 text-sm font-medium hover:bg-emerald-50">
            <i class="fa-solid fa-file-import text-emerald-600 text-xs" aria-hidden="true"></i>
            Importar planilha
        </button>
        <?php if ($enacColagHabilitado): ?>
        <button type="button" data-csp-click="openImportarEnacDrawer"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-sky-300 bg-white text-sky-900 text-sm font-medium hover:bg-sky-50">
            <i class="fa-solid fa-calculator text-sky-600 text-xs" aria-hidden="true"></i>
            Importar ENAC
        </button>
        <?php endif; ?>
        <?php if ($bloqueiosTurma): ?>
        <span class="text-sm font-semibold text-amber-900"><?= $paginaTravada ? 'Período homologado. Retifique para editar.' : 'Turmas homologadas em modo de leitura.' ?></span>
        <?php elseif (!$edicaoDesbloqueada): ?>
        <button type="button" id="btnDesbloquearEdicao" data-csp-click="abrirModalSenha"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-amber-300 bg-amber-50 text-amber-900 text-sm font-semibold hover:bg-amber-100">
            <i class="fa-solid fa-lock text-xs" aria-hidden="true"></i>
            Desbloquear edição
        </button>
        <?php else: ?>
        <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-800 text-sm font-medium">
            <i class="fa-solid fa-lock-open text-xs" aria-hidden="true"></i>
            Edição liberada
        </span>
        <?php endif; ?>
    </div>
</div>
<hr class="border-0 border-t border-gray-200 mt-0 mb-6">
<?php else: ?>
<div class="mb-6 flex flex-wrap justify-between items-start gap-4">
    <div>
        <h2 class="text-2xl font-bold text-gray-900">Lançamento de notas</h2>
        <p class="text-gray-600 mt-1"><?= htmlspecialchars((string) ($bloco['titulo'] ?? '')) ?></p>
        <?php if (!$notaUnicaTodasMaterias && $materiaNomeFiltro !== ''): ?>
        <p class="text-sm text-gray-700 mt-2">
            <span class="font-semibold"><?= htmlspecialchars($materiaNomeFiltro, ENT_QUOTES, 'UTF-8') ?></span>
            <?php if ($nomeProfCabecalho !== ''): ?>
            <span class="text-gray-500">·</span> <?= htmlspecialchars($nomeProfCabecalho, ENT_QUOTES, 'UTF-8') ?>
            <?php endif; ?>
        </p>
        <?php endif; ?>
    </div>
    <div class="flex flex-wrap gap-2">
        <button type="button" data-csp-click="openFilterDrawer"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50">
            <i class="fa-solid fa-filter" aria-hidden="true"></i>
            Filtros
        </button>
        <button type="button" data-csp-click="openLogDrawer"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-800 text-sm font-medium hover:bg-indigo-100">
            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
            Log
        </button>
        <button type="button" data-csp-click="openImportarDrawer"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-800 text-sm font-medium hover:bg-emerald-100">
            <i class="fa-solid fa-file-import" aria-hidden="true"></i>
            Importar planilha
        </button>
        <?php if ($enacColagHabilitado): ?>
        <button type="button" data-csp-click="openImportarEnacDrawer"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-sky-200 bg-sky-50 text-sky-900 text-sm font-medium hover:bg-sky-100">
            <i class="fa-solid fa-calculator" aria-hidden="true"></i>
            Importar ENAC
        </button>
        <?php endif; ?>
        <?php if ($bloqueiosTurma): ?>
        <span class="text-sm font-semibold text-amber-900"><?= $paginaTravada ? 'Período homologado. Retifique para editar.' : 'Turmas homologadas em modo de leitura.' ?></span>
        <?php elseif (!$edicaoDesbloqueada): ?>
        <button type="button" id="btnDesbloquearEdicao" data-csp-click="abrirModalSenha"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-amber-300 bg-amber-50 text-amber-900 text-sm font-semibold hover:bg-amber-100">
            <i class="fa-solid fa-lock" aria-hidden="true"></i>
            Desbloquear edição
        </button>
        <?php else: ?>
        <span class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-800 text-sm font-medium">
            <i class="fa-solid fa-lock-open" aria-hidden="true"></i>
            Edição liberada
        </span>
        <?php endif; ?>
        <a href="<?= htmlspecialchars($urlVoltarGerenciar, ENT_QUOTES, 'UTF-8') ?>"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm font-medium hover:bg-gray-50">
            ← Voltar
        </a>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($flash['message'])): ?>
<?php
$tipoFlash = (string) ($flash['type'] ?? '');
$classeFlash = 'bg-green-100 border border-green-200 text-green-800';
if ($tipoFlash === 'error') {
    $classeFlash = 'bg-red-100 border border-red-200 text-red-800';
} elseif ($tipoFlash === 'warning') {
    $classeFlash = 'bg-amber-50 border border-amber-200 text-amber-900';
}
?>
<div class="mb-6 px-4 py-3 rounded-lg <?= $classeFlash ?>">
    <?= htmlspecialchars((string) $flash['message']) ?>
</div>
<?php endif; ?>

<div class="mb-4 flex flex-wrap items-center gap-2 text-sm text-gray-600">
    <?php foreach ($filtrosAtivos as $chip): ?>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-medium"><?= htmlspecialchars($chip) ?></span>
    <?php endforeach; ?>
    <span class="text-xs text-gray-500"><?= (int) $totalLinhas ?> aluno(s) · página <?= (int) $pagina ?>/<?= (int) $totalPaginas ?></span>
</div>

<?php if ($notaUnicaTodasMaterias): ?>
<p class="text-xs text-violet-800 mb-4">
    Neste evento a nota é única e replica para todas as matérias. Na planilha, a disciplina pode ficar em branco.
</p>
<?php endif; ?>

<form method="post" action="<?= URL ?>/admin/provas/blocos/<?= $blocoId ?>/lancar-notas-coordenacao" class="space-y-4" id="formLancamentoNotas">
    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) $csrfToken) ?>">
    <input type="hidden" name="materia_id_filtro" value="<?= $materiaIdFiltro ?>">
    <input type="hidden" name="professor_id_filtro" value="<?= $professorIdFiltro ?>">
    <input type="hidden" name="turma_id_filtro" value="<?= $turmaIdFiltro ?>">
    <input type="hidden" name="serie_id_filtro" value="<?= $serieIdFiltro ?>">
    <input type="hidden" name="aluno_filtro" value="<?= htmlspecialchars($alunoFiltro, ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="ordenar_filtro" value="<?= htmlspecialchars($ordenarFiltro) ?>">
    <input type="hidden" name="pagina" value="<?= (int) $pagina ?>">
    <input type="hidden" name="por_pagina" value="<?= (int) $porPagina ?>">
    <input type="hidden" name="senha_confirmacao" id="senhaConfirmacaoHidden" value="">

    <div id="status-autosave-notas" class="hidden px-4 py-2 rounded-lg text-sm border" role="status" aria-live="polite"></div>

    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <?php if ($mostrarMateria): ?>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Matéria</th>
                        <?php endif; ?>
                        <?php if ($mostrarProfessor): ?>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Professor</th>
                        <?php endif; ?>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Turma</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase w-16">Nº</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Código</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Aluno</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase w-40">Nota</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Observação</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if (empty($linhas)): ?>
                    <tr>
                        <td colspan="<?= (int) $colunasTabela ?>" class="px-4 py-8 text-center text-gray-500">Nenhum aluno encontrado para o filtro selecionado.</td>
                    </tr>
                    <?php else: ?>
                        <?php
                        if (!class_exists('AlunoLancamentoNotaHelper', false)) {
                        }
                        foreach ($linhas as $ln):
                            $pid = (int) ($ln['professor_id'] ?? 0);
                            $mid = (int) ($ln['materia_id'] ?? 0);
                            $tid = (int) ($ln['turma_id'] ?? 0);
                            $aid = (int) ($ln['aluno_id'] ?? 0);
                            $temNota = ($ln['nota'] !== null && $ln['nota'] !== '');
                            $notaStr = $temNota ? number_format((float) $ln['nota'], 2, '.', '') : '';
                            $nChamada = (int) ($ln['numero_chamada'] ?? 0);
                            $bloqueada = $temNota && !$edicaoDesbloqueada;
                            $transferido = !empty($ln['transferido']);
                            $nomeAluno = \App\Helpers\AlunoLancamentoNotaHelper::rotuloNomeComTransferencia(
                                (string) ($ln['aluno_nome'] ?? ''),
                                $transferido,
                                $aid,
                                $tid
                            );
                            if (!empty($ln['rotulo_saida'])) {
                                // Item 7: sigla do motivo e data da saída; editável até a saída.
                                $nomeAluno = \App\Dominio\Pessoas\Services\SituacaoNaTurma::nomeComSigla((string) ($ln['aluno_nome'] ?? ''), (string) $ln['rotulo_saida']);
                            }
                            $codigoAluno = trim((string) ($ln['codigo_aluno'] ?? ''));
                            if ($codigoAluno === '') {
                                $codigoAluno = trim((string) ($ln['ra'] ?? ''));
                            }
                            $somenteLeitura = $bloqueada || $transferido;
                        ?>
                            <tr class="<?= $transferido ? 'bg-gray-100 text-gray-500' : 'hover:bg-gray-50' ?>" data-tem-nota="<?= $temNota ? '1' : '0' ?>">
                                <?php if ($mostrarMateria): ?>
                                <td class="px-4 py-3 <?= $transferido ? 'text-gray-500' : 'text-gray-700' ?>"><?= htmlspecialchars((string) ($ln['materia_nome'] ?? '')) ?></td>
                                <?php endif; ?>
                                <?php if ($mostrarProfessor): ?>
                                <td class="px-4 py-3 <?= $transferido ? 'text-gray-500' : 'text-gray-700' ?>"><?= htmlspecialchars((string) ($ln['professor_nome'] ?? '')) ?></td>
                                <?php endif; ?>
                                <td class="px-4 py-3 <?= $transferido ? 'text-gray-500' : 'text-gray-700' ?>"><?= htmlspecialchars((string) ($ln['turma_nome'] ?? '')) ?></td>
                                <td class="px-4 py-3 text-center <?= $transferido ? 'text-gray-500' : 'text-gray-700' ?> font-semibold"><?= $nChamada > 0 ? $nChamada : '—' ?></td>
                                <td class="px-4 py-3 <?= $transferido ? 'text-gray-500' : 'text-gray-700' ?> font-mono text-xs"><?= $codigoAluno !== '' ? htmlspecialchars($codigoAluno) : '—' ?></td>
                                <td class="px-4 py-3 font-medium <?= $transferido ? 'text-gray-500' : 'text-gray-900' ?>">
                                    <?= htmlspecialchars($nomeAluno) ?>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-1.5">
                                        <?php if ($transferido || isset($bloqueiosTurma[$tid])): ?>
                                        <input type="text"
                                               inputmode="decimal"
                                               value="<?= htmlspecialchars($notaStr) ?>"
                                               class="w-full px-2 py-1.5 border border-gray-300 rounded-lg bg-gray-100 text-gray-500"
                                               placeholder="—"
                                               autocomplete="off"
                                               disabled
                                               readonly>
                                        <?php else: ?>
                                        <input type="text"
                                               inputmode="decimal"
                                               name="notas[<?= $pid ?>][<?= $mid ?>][<?= $tid ?>][<?= $aid ?>]"
                                               value="<?= htmlspecialchars($notaStr) ?>"
                                               class="js-nota-input w-full px-2 py-1.5 border border-gray-300 rounded-lg <?= $somenteLeitura ? 'bg-gray-100 text-gray-600' : '' ?>"
                                               placeholder="—"
                                               autocomplete="off"
                                               data-nota-autosave="1"
                                               data-professor-id="<?= $pid ?>"
                                               data-materia-id="<?= $mid ?>"
                                               data-turma-id="<?= $tid ?>"
                                               data-aluno-id="<?= $aid ?>"
                                               data-original="<?= htmlspecialchars($notaStr) ?>"
                                               data-valor-salvo="<?= htmlspecialchars($notaStr) ?>"
                                               <?= $somenteLeitura ? 'readonly' : '' ?>>
                                        <?php if ($bloqueada): ?>
                                        <button type="button" class="shrink-0 text-amber-600" title="Bloqueada — use Desbloquear edição" data-csp-click="abrirModalSenha" aria-label="Desbloquear">
                                            <i class="fa-solid fa-lock text-xs" aria-hidden="true"></i>
                                        </button>
                                        <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                    <p class="nota-autosave-msg mt-1 text-xs hidden"></p>
                                </td>
                                <td class="px-4 py-3">
                                    <?php if ($transferido || isset($bloqueiosTurma[$tid])): ?>
                                    <input type="text"
                                           value="<?= htmlspecialchars((string) ($ln['observacao'] ?? '')) ?>"
                                           class="w-full px-2 py-1.5 border border-gray-300 rounded-lg bg-gray-100 text-gray-500"
                                           maxlength="500"
                                           placeholder="Opcional"
                                           disabled
                                           readonly>
                                    <?php else: ?>
                                    <input type="text"
                                           name="observacoes[<?= $pid ?>][<?= $mid ?>][<?= $tid ?>][<?= $aid ?>]"
                                           value="<?= htmlspecialchars((string) ($ln['observacao'] ?? '')) ?>"
                                           class="js-obs-input w-full px-2 py-1.5 border border-gray-300 rounded-lg <?= $somenteLeitura ? 'bg-gray-100 text-gray-600' : '' ?>"
                                           maxlength="500"
                                           placeholder="Opcional"
                                           data-obs-autosave="1"
                                           data-professor-id="<?= $pid ?>"
                                           data-materia-id="<?= $mid ?>"
                                           data-turma-id="<?= $tid ?>"
                                           data-aluno-id="<?= $aid ?>"
                                           data-original="<?= htmlspecialchars((string) ($ln['observacao'] ?? '')) ?>"
                                           data-valor-salvo="<?= htmlspecialchars((string) ($ln['observacao'] ?? '')) ?>"
                                           <?= $somenteLeitura ? 'readonly' : '' ?>>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($totalPaginas > 1): ?>
    <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
        <p class="text-gray-600">
            Mostrando <?= count($linhas) ?> de <?= (int) $totalLinhas ?>
        </p>
        <div class="flex flex-wrap gap-1">
            <?php if ($pagina > 1): ?>
                <a href="<?= htmlspecialchars($urlPagina($pagina - 1)) ?>" class="px-3 py-1.5 rounded-lg border border-gray-300 bg-white hover:bg-gray-50">Anterior</a>
            <?php endif; ?>
            <?php
            $ini = max(1, $pagina - 2);
            $fim = min($totalPaginas, $pagina + 2);
            for ($p = $ini; $p <= $fim; $p++):
            ?>
                <a href="<?= htmlspecialchars($urlPagina($p)) ?>"
                   class="px-3 py-1.5 rounded-lg border <?= $p === $pagina ? 'border-indigo-500 bg-indigo-50 text-indigo-800 font-semibold' : 'border-gray-300 bg-white hover:bg-gray-50' ?>">
                    <?= $p ?>
                </a>
            <?php endfor; ?>
            <?php if ($pagina < $totalPaginas): ?>
                <a href="<?= htmlspecialchars($urlPagina($pagina + 1)) ?>" class="px-3 py-1.5 rounded-lg border border-gray-300 bg-white hover:bg-gray-50">Próxima</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

</form>

<!-- Offcanvas importar planilha -->
<div id="importarDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeImportarDrawer"></div>
<aside id="importarDrawer"
       class="fixed inset-y-0 right-0 z-50 w-full max-w-md bg-white shadow-2xl transform translate-x-full transition-transform duration-200 ease-out flex flex-col"
       aria-hidden="true">
    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
        <h3 class="text-lg font-semibold text-gray-900">Importar notas</h3>
        <button type="button" data-csp-click="closeImportarDrawer" class="text-gray-400 hover:text-gray-600" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl" aria-hidden="true"></i>
        </button>
    </div>
    <form method="post" enctype="multipart/form-data"
          action="<?= URL ?>/admin/provas/blocos/<?= $blocoId ?>/importar-notas-planilha"
          class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
        <input type="hidden" name="_token" value="<?= htmlspecialchars((string) $csrfToken) ?>">
        <input type="hidden" name="materia_id" value="<?= $materiaIdFiltro ?>">
        <input type="hidden" name="turma_id" value="<?= $turmaIdFiltro ?>">
        <input type="hidden" name="serie_id" value="<?= $serieIdFiltro ?>">
        <input type="hidden" name="ordenar" value="<?= htmlspecialchars($ordenarFiltro) ?>">
        <input type="hidden" name="por_pagina" value="<?= (int) $porPagina ?>">
        <?php
        $nomeDiscImport = $materiaIdFiltro > 0
            ? (string) ($materiasFiltro[$materiaIdFiltro] ?? ('#' . $materiaIdFiltro))
            : '';
        $precisaDiscImport = !$notaUnicaTodasMaterias;
        $precisaProfImport = !$notaUnicaTodasMaterias && count($professoresFiltro) > 1;
        $discOkImport = !$precisaDiscImport || $materiaIdFiltro > 0;
        $importOk = $discOkImport && !$paginaTravada;
        $profUnicoId = 0;
        if (!$precisaProfImport && count($professoresFiltro) === 1) {
            $profUnicoId = (int) array_key_first($professoresFiltro);
        }
        ?>
        <div class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-3 text-sm space-y-2">
            <p class="font-medium text-gray-900">Destino desta importação</p>
            <p class="text-gray-700">
                <span class="text-gray-500">Disciplina:</span>
                <?php if ($materiaIdFiltro > 0): ?>
                    <strong><?= htmlspecialchars($nomeDiscImport, ENT_QUOTES, 'UTF-8') ?></strong>
                <?php elseif ($precisaDiscImport): ?>
                    <strong class="text-amber-700">nenhuma selecionada</strong>
                <?php else: ?>
                    <strong>nota única (todas)</strong>
                <?php endif; ?>
            </p>
            <?php if (!$discOkImport): ?>
            <p class="text-amber-800 bg-amber-50 border border-amber-200 rounded-md px-2 py-1.5 text-xs">
                Feche este painel, selecione a <strong>disciplina</strong> na tela e abra Importar de novo.
            </p>
            <?php endif; ?>
        </div>
        <?php if ($precisaProfImport): ?>
        <div>
            <label for="import_professor_id" class="block text-sm font-medium text-gray-700 mb-1">Professor deste Word <span class="text-red-600">*</span></label>
            <select id="import_professor_id" name="professor_id" required
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white"
                    <?= $importOk ? '' : 'disabled' ?>>
                <option value="">Selecione o professor dono deste arquivo</option>
                <?php foreach ($professoresFiltro as $pidOpt => $pnome): ?>
                    <option value="<?= (int) $pidOpt ?>" <?= $professorIdFiltro === (int) $pidOpt ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string) $pnome) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="mt-1 text-xs text-amber-800">Obrigatório. A nota entra só para o professor escolhido — nunca para todos.</p>
        </div>
        <?php elseif ($profUnicoId > 0): ?>
        <input type="hidden" name="professor_id" value="<?= $profUnicoId ?>">
        <?php elseif ($professorIdFiltro > 0): ?>
        <input type="hidden" name="professor_id" value="<?= $professorIdFiltro ?>">
        <?php else: ?>
        <input type="hidden" name="professor_id" value="0">
        <?php endif; ?>
        <div class="rounded-lg border border-blue-100 bg-blue-50 px-3 py-3 text-sm text-blue-900 space-y-2">
            <p class="font-medium">Passo a passo</p>
            <ol class="list-decimal pl-4 space-y-1 text-blue-900/90">
                <li>Confirme a disciplina na tela.</li>
                <li>Aqui no painel, escolha o <strong>professor</strong> e envie só o Word dele.</li>
                <li>Marque <strong>Substituir</strong> (com edição desbloqueada), importe; depois repita para o próximo professor.</li>
            </ol>
        </div>
        <p class="text-sm text-gray-600">
            Aceita CSV, Excel (.xlsx) e Word (.docx). A nota do Word entra pelo <strong>nome</strong>, só na turma escrita no arquivo (ex.: 1ª SÉRIE A). A coluna <strong>nº</strong> é o número de chamada, não o código do aluno.
        </p>
        <a href="<?= URL ?>/admin/provas/blocos/<?= $blocoId ?>/modelo-notas-planilha"
           class="inline-flex items-center gap-2 text-sm font-medium text-indigo-700 hover:text-indigo-900">
            <i class="fa-solid fa-download" aria-hidden="true"></i>
            Baixar modelo preenchido com os alunos
        </a>
        <div>
            <label for="planilha" class="block text-sm font-medium text-gray-700 mb-1">Arquivos</label>
            <input type="file" id="planilha" name="planilha[]" multiple accept=".csv,.xlsx,.docx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required
                   class="block w-full text-sm text-gray-700 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-gray-100 file:text-gray-700"
                   <?= $importOk ? '' : 'disabled' ?>>
            <p class="mt-1 text-xs text-gray-500">Vários arquivos só se forem do mesmo professor (ex.: várias turmas).</p>
        </div>
        <label class="flex items-start gap-2 text-sm text-gray-700">
            <input type="checkbox" name="substituir" value="1" class="mt-1" <?= $importOk ? '' : 'disabled' ?>>
            <span>Substituir notas já lançadas. Isso só vale depois de desbloquear a edição com a senha.</span>
        </label>
        <div class="pt-2">
            <button type="submit" class="btn-primary-custom w-full px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90 disabled:opacity-50 disabled:cursor-not-allowed"
                    <?= $importOk ? '' : 'disabled' ?>>
                Importar
            </button>
        </div>
    </form>
</aside>

<?php if ($enacColagHabilitado): ?>
<!-- Offcanvas importar ENAC (Colag) -->
<div id="importarEnacDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeImportarEnacDrawer"></div>
<aside id="importarEnacDrawer"
       class="fixed inset-y-0 right-0 z-50 w-full max-w-md bg-white shadow-2xl transform translate-x-full transition-transform duration-200 ease-out flex flex-col"
       aria-hidden="true">
    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
        <h3 class="text-lg font-semibold text-gray-900">Importar ENAC</h3>
        <button type="button" data-csp-click="closeImportarEnacDrawer" class="text-gray-400 hover:text-gray-600" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl" aria-hidden="true"></i>
        </button>
    </div>
    <form method="post" enctype="multipart/form-data"
          action="<?= URL ?>/admin/provas/blocos/<?= $blocoId ?>/importar-enac-colag"
          class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
        <input type="hidden" name="_token" value="<?= htmlspecialchars((string) $csrfToken) ?>">
        <input type="hidden" name="materia_id" value="<?= $materiaIdFiltro ?>">
        <input type="hidden" name="professor_id" value="<?= $professorIdFiltro ?>">
        <input type="hidden" name="turma_id" value="<?= $turmaIdFiltro ?>">
        <input type="hidden" name="serie_id" value="<?= $serieIdFiltro ?>">
        <input type="hidden" name="ordenar" value="<?= htmlspecialchars($ordenarFiltro) ?>">
        <input type="hidden" name="por_pagina" value="<?= (int) $porPagina ?>">
        <p class="text-sm text-gray-600">
            Envie o Excel do ENAC com as colunas <strong>NOME</strong> e <strong>TOTAL</strong>.
            O sistema converte a pontuação em nota pela tabela de descarte 30%
            (54+ → 10,0 … 20–23 → 4,5; abaixo de 20 → 4,0) e lança no evento.
            Linhas com FALTOU ou TR são ignoradas.
            Dá para selecionar <strong>vários Excels</strong> de uma vez (uma turma/série por arquivo).
            Depois do envio a tela mostra todas as séries — tire o filtro de série/turma para conferir.
            Só entram alunos que já estão neste evento.
            <?php if (!$notaUnicaTodasMaterias): ?>
            Se o evento tiver várias disciplinas, mantenha a disciplina filtrada na tela antes de importar.
            <?php endif; ?>
        </p>
        <div>
            <label for="planilha_enac" class="block text-sm font-medium text-gray-700 mb-1">Arquivos ENAC</label>
            <input type="file" id="planilha_enac" name="planilha[]" multiple accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required
                   class="block w-full text-sm text-gray-700 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-gray-100 file:text-gray-700">
            <p class="mt-1 text-xs text-gray-500">Segure Ctrl (Windows) ou Cmd (Mac) para escolher mais de um.</p>
        </div>
        <label class="flex items-start gap-2 text-sm text-gray-700">
            <input type="checkbox" name="substituir" value="1" class="mt-1">
            <span>Substituir notas já lançadas. Isso só vale depois de desbloquear a edição com a senha.</span>
        </label>
        <div class="pt-2">
            <button type="submit" class="btn-primary-custom w-full px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90">
                Converter e importar
            </button>
        </div>
    </form>
</aside>
<?php endif; ?>

<!-- Offcanvas filtros -->
<div id="filterDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeFilterDrawer"></div>
<aside id="filterDrawer"
       class="fixed inset-y-0 right-0 z-50 w-full max-w-md bg-white shadow-2xl transform translate-x-full transition-transform duration-200 ease-out flex flex-col"
       aria-hidden="true">
    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
        <h3 class="text-lg font-semibold text-gray-900">Filtros e ordenação</h3>
        <button type="button" data-csp-click="closeFilterDrawer" class="text-gray-400 hover:text-gray-600" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl" aria-hidden="true"></i>
        </button>
    </div>
    <form method="get" action="<?= htmlspecialchars($actionFiltro) ?>" class="flex flex-col flex-1 overflow-hidden">
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
            <?php if ($materiaIdFiltro > 0): ?>
            <input type="hidden" name="materia_id" value="<?= $materiaIdFiltro ?>">
            <?php endif; ?>
            <div>
                <label for="filtro_aluno" class="block text-sm font-medium text-gray-700 mb-1.5">Aluno</label>
                <input id="filtro_aluno" type="search" name="aluno" value="<?= htmlspecialchars($alunoFiltro, ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="Nome, código ou RA"
                       autocomplete="off"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg">
            </div>
            <?php if (!$notaUnicaTodasMaterias && count($professoresFiltro) > 0): ?>
            <div>
                <label for="professor_id" class="block text-sm font-medium text-gray-700 mb-1.5">Professor</label>
                <select id="professor_id" name="professor_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="0" <?= $professorIdFiltro === 0 ? 'selected' : '' ?>>Todos os professores</option>
                    <?php foreach ($professoresFiltro as $pidOpt => $pnome): ?>
                        <option value="<?= (int) $pidOpt ?>" <?= $professorIdFiltro === (int) $pidOpt ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $pnome) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="mt-1 text-xs text-gray-500">Na importação do Word, a nota vai só para o professor escolhido (ou para todos, se deixar esta opção).</p>
            </div>
            <?php endif; ?>
            <div>
                <label for="serie_id" class="block text-sm font-medium text-gray-700 mb-1.5">Série</label>
                <select id="serie_id" name="serie_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="0" <?= $serieIdFiltro === 0 ? 'selected' : '' ?>>Todas as séries</option>
                    <?php foreach ($seriesFiltro as $sid => $snome): ?>
                        <option value="<?= (int) $sid ?>" <?= $serieIdFiltro === (int) $sid ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $snome) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="turma_id" class="block text-sm font-medium text-gray-700 mb-1.5">Turma</label>
                <select id="turma_id" name="turma_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                    <option value="0" <?= $turmaIdFiltro === 0 ? 'selected' : '' ?>>Todas as turmas</option>
                    <?php foreach ($turmasFiltro as $tid => $tnome): ?>
                        <option value="<?= (int) $tid ?>" <?= $turmaIdFiltro === (int) $tid ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $tnome) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="ordenar" class="block text-sm font-medium text-gray-700 mb-1.5">Ordenar por</label>
                <select id="ordenar" name="ordenar" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                    <?php foreach ($rotulosOrdenar as $val => $lab): ?>
                        <option value="<?= htmlspecialchars($val) ?>" <?= $ordenarFiltro === $val ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="por_pagina" class="block text-sm font-medium text-gray-700 mb-1.5">Por página</label>
                <select id="por_pagina" name="por_pagina" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                    <?php foreach ([20, 40, 60, 100] as $n): ?>
                        <option value="<?= $n ?>" <?= $porPagina === $n ? 'selected' : '' ?>><?= $n ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 bg-gray-50 flex gap-3">
            <a href="<?= htmlspecialchars($actionFiltro) ?>"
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

<!-- Offcanvas Log -->
<div id="logDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeLogDrawer"></div>
<aside id="logDrawer"
       class="fixed inset-y-0 right-0 z-50 w-full max-w-3xl bg-white shadow-2xl transform translate-x-full transition-transform duration-200 ease-out flex flex-col"
       aria-hidden="true"
       data-url-log="<?= htmlspecialchars(URL . '/admin/provas/blocos/' . $blocoId . '/lancar-notas-coordenacao/log', ENT_QUOTES, 'UTF-8') ?>">
    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between gap-3">
        <h3 class="text-lg font-semibold text-gray-900">Log</h3>
        <a href="<?= htmlspecialchars($actionFiltro . '?exportar=historico_excel') ?>"
           class="ml-auto inline-flex items-center gap-2 text-sm font-medium text-emerald-700 hover:underline">
            <i class="fa-solid fa-file-excel" aria-hidden="true"></i> Baixar Excel
        </a>
        <button type="button" data-csp-click="closeLogDrawer" class="text-gray-400 hover:text-gray-600" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl" aria-hidden="true"></i>
        </button>
    </div>
    <div id="logDrawerScroll" class="flex-1 overflow-y-auto px-4 py-4">
        <div class="overflow-x-auto rounded-lg border border-gray-200">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 sticky top-0 z-10">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">ID</th>
                        <th class="px-3 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Quando</th>
                        <th class="px-3 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Aluno</th>
                        <th class="px-3 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Matéria</th>
                        <th class="px-3 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Turma</th>
                        <th class="px-3 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Nota</th>
                        <th class="px-3 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Por</th>
                    </tr>
                </thead>
                <tbody id="logDrawerBody" class="divide-y divide-gray-200 bg-white"></tbody>
            </table>
        </div>
        <p id="logDrawerVazio" class="hidden text-sm text-gray-500 mt-4">Nenhuma alteração registrada ainda.</p>
        <p id="logDrawerErro" class="hidden text-sm text-red-600 mt-4"></p>
        <div id="logDrawerSentinela" class="h-8 flex items-center justify-center">
            <span id="logDrawerCarregando" class="hidden text-xs text-gray-500">
                <i class="fa-solid fa-spinner fa-spin mr-1" aria-hidden="true"></i> Carregando…
            </span>
            <span id="logDrawerFim" class="hidden text-xs text-gray-400">Fim do log</span>
        </div>
    </div>
</aside>

<!-- Modal senha -->
<div id="modalSenha" class="fixed inset-0 z-[60] hidden" aria-modal="true" role="dialog">
    <div class="absolute inset-0 bg-black/50" data-csp-click="fecharModalSenha"></div>
    <div class="relative mx-auto mt-24 w-full max-w-md bg-white rounded-xl shadow-xl p-6">
        <h3 class="text-lg font-semibold text-gray-900">Confirmar senha</h3>
        <p class="text-sm text-gray-600 mt-1">Digite a senha da sua conta para liberar a alteração de notas já lançadas.</p>
        <div class="mt-4">
            <label for="senhaDesbloqueio" class="block text-sm font-medium text-gray-700 mb-1">Senha de acesso</label>
            <input type="password" id="senhaDesbloqueio" autocomplete="current-password"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg"
                   onkeydown="if(event.key==='Enter'){event.preventDefault();confirmarSenhaDesbloqueio();}">
            <p id="senhaDesbloqueioErro" class="hidden text-xs text-red-600 mt-2"></p>
        </div>
        <div class="mt-5 flex justify-end gap-2">
            <button type="button" data-csp-click="fecharModalSenha" class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm">Cancelar</button>
            <button type="button" id="btnConfirmarSenha" data-csp-click="confirmarSenhaDesbloqueio"
                    class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold hover:opacity-90">
                Desbloquear
            </button>
        </div>
    </div>
</div>

<script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
(function () {
    var edicaoLiberada = <?= $edicaoDesbloqueada ? 'true' : 'false' ?>;
    var urlDesbloquear = <?= json_encode($urlDesbloquear, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    var csrfToken = <?= json_encode((string) $csrfToken, JSON_UNESCAPED_UNICODE) ?>;
    var ajaxUrl = <?= json_encode(URL . '/admin/provas/blocos/' . $blocoId . '/lancar-notas-coordenacao/ajax', JSON_UNESCAPED_SLASHES) ?>;
    var escalaMax = <?= json_encode($escalaMax) ?>;
    var escalaMaxRotulo = <?= json_encode($escalaMaxRotulo, JSON_UNESCAPED_UNICODE) ?>;
    var statusEl = document.getElementById('status-autosave-notas');
    var statusTimer = null;
    var fila = [];
    var filaMap = Object.create(null);
    var emAndamento = 0;
    var maxParalelo = 2;
    var debounceMs = 550;
    var pendenteAposDesbloqueio = null;

    function normalizarValor(v) {
        return String(v || '').trim().replace(',', '.');
    }

    function setStatus(tipo, texto) {
        if (!statusEl) return;
        clearTimeout(statusTimer);
        statusEl.classList.remove('hidden', 'bg-slate-50', 'border-slate-200', 'text-slate-700', 'bg-emerald-50', 'border-emerald-200', 'text-emerald-800', 'bg-red-50', 'border-red-200', 'text-red-800');
        if (tipo === 'saving') {
            statusEl.classList.add('bg-slate-50', 'border-slate-200', 'text-slate-700');
        } else if (tipo === 'ok') {
            statusEl.classList.add('bg-emerald-50', 'border-emerald-200', 'text-emerald-800');
            statusTimer = setTimeout(function () {
                if (emAndamento === 0 && fila.length === 0) statusEl.classList.add('hidden');
            }, 1600);
        } else {
            statusEl.classList.add('bg-red-50', 'border-red-200', 'text-red-800');
        }
        statusEl.textContent = texto;
    }

    function setCampoEstado(input, tipo, mensagem) {
        if (!input) return;
        var cell = input.closest('td');
        var msg = cell ? cell.querySelector('.nota-autosave-msg') : null;
        input.classList.remove('border-red-400', 'border-emerald-400', 'border-gray-300');
        if (tipo === 'error') input.classList.add('border-red-400');
        else if (tipo === 'ok') input.classList.add('border-emerald-400');
        else input.classList.add('border-gray-300');
        if (!msg) return;
        if (!mensagem) {
            msg.classList.add('hidden');
            msg.textContent = '';
            return;
        }
        msg.textContent = mensagem;
        msg.classList.remove('hidden', 'text-red-600', 'text-emerald-600', 'text-slate-500');
        msg.classList.add(tipo === 'error' ? 'text-red-600' : (tipo === 'ok' ? 'text-emerald-600' : 'text-slate-500'));
    }

    function chaveLinha(el) {
        return [
            el.getAttribute('data-professor-id') || '0',
            el.getAttribute('data-materia-id') || '0',
            el.getAttribute('data-turma-id') || '0',
            el.getAttribute('data-aluno-id') || '0'
        ].join(':');
    }

    function validarNota(valor) {
        var v = normalizarValor(valor);
        if (v === '') return { ok: true, valor: '' };
        if (!/^-?\d+(\.\d+)?$/.test(v)) return { ok: false, message: 'Nota inválida.' };
        var n = parseFloat(v);
        if (isNaN(n) || n < 0 || n > escalaMax) {
            return { ok: false, message: 'Notas devem estar entre 0 e ' + escalaMaxRotulo + '.' };
        }
        return { ok: true, valor: v };
    }

    function valoresEquivalentes(a, b) {
        var na = normalizarValor(a);
        var nb = normalizarValor(b);
        if (na === nb) return true;
        if (na === '' || nb === '') return false;
        var fa = parseFloat(na);
        var fb = parseFloat(nb);
        return !isNaN(fa) && !isNaN(fb) && Math.abs(fa - fb) < 0.0001;
    }

    function paresDaLinha(el) {
        var tr = el.closest('tr');
        if (!tr) return { nota: null, obs: null };
        return {
            nota: tr.querySelector('.js-nota-input'),
            obs: tr.querySelector('.js-obs-input')
        };
    }

    function enfileirar(el, imediato) {
        if (!el || el.readOnly || el.disabled) return;
        var key = chaveLinha(el);
        var pares = paresDaLinha(el);
        var notaInput = pares.nota;
        var obsInput = pares.obs;
        if (!notaInput) return;

        var local = validarNota(notaInput.value);
        if (!local.ok) {
            setCampoEstado(notaInput, 'error', local.message);
            setStatus('error', local.message);
            return;
        }

        var notaAtual = normalizarValor(notaInput.value);
        var obsAtual = obsInput ? String(obsInput.value || '').trim() : '';
        var notaSalva = normalizarValor(notaInput.getAttribute('data-valor-salvo') || '');
        var obsSalva = obsInput ? String(obsInput.getAttribute('data-valor-salvo') || '').trim() : '';
        if (valoresEquivalentes(notaAtual, notaSalva) && obsAtual === obsSalva) {
            setCampoEstado(notaInput, 'idle', '');
            return;
        }

        if (filaMap[key] && filaMap[key].timer) {
            clearTimeout(filaMap[key].timer);
        }

        var item = {
            key: key,
            notaInput: notaInput,
            obsInput: obsInput,
            timer: null
        };
        filaMap[key] = item;

        var agendar = function () {
            if (fila.indexOf(item) === -1) fila.push(item);
            setCampoEstado(notaInput, 'saving', 'Na fila…');
            setStatus('saving', fila.length + emAndamento > 1
                ? ('Salvando fila (' + (fila.length + emAndamento) + ')…')
                : 'Salvando…');
            processarFila();
        };

        if (imediato) {
            agendar();
            return;
        }
        setCampoEstado(notaInput, 'saving', 'Na fila…');
        item.timer = setTimeout(agendar, debounceMs);
    }

    function processarFila() {
        while (emAndamento < maxParalelo && fila.length > 0) {
            var item = fila.shift();
            if (!item || !item.notaInput) continue;
            if (item.timer) {
                clearTimeout(item.timer);
                item.timer = null;
            }
            salvarItem(item);
        }
    }

    function salvarItem(item) {
        var notaInput = item.notaInput;
        var obsInput = item.obsInput;
        var key = item.key;
        var local = validarNota(notaInput.value);
        if (!local.ok) {
            setCampoEstado(notaInput, 'error', local.message);
            setStatus('error', local.message);
            delete filaMap[key];
            processarFila();
            return;
        }

        var notaAtual = normalizarValor(notaInput.value);
        var obsAtual = obsInput ? String(obsInput.value || '').trim() : '';
        var notaSalva = normalizarValor(notaInput.getAttribute('data-valor-salvo') || '');
        var obsSalva = obsInput ? String(obsInput.getAttribute('data-valor-salvo') || '').trim() : '';
        if (valoresEquivalentes(notaAtual, notaSalva) && obsAtual === obsSalva) {
            setCampoEstado(notaInput, 'idle', '');
            delete filaMap[key];
            processarFila();
            return;
        }

        var versao = (parseInt(notaInput.getAttribute('data-save-version') || '0', 10) || 0) + 1;
        notaInput.setAttribute('data-save-version', String(versao));
        emAndamento += 1;
        setCampoEstado(notaInput, 'saving', 'Salvando…');
        setStatus('saving', (fila.length + emAndamento) > 1
            ? ('Salvando fila (' + (fila.length + emAndamento) + ')…')
            : 'Salvando…');

        var fd = new FormData();
        fd.append('_token', csrfToken);
        fd.append('professor_id', notaInput.getAttribute('data-professor-id') || '');
        fd.append('materia_id', notaInput.getAttribute('data-materia-id') || '');
        fd.append('turma_id', notaInput.getAttribute('data-turma-id') || '');
        fd.append('aluno_id', notaInput.getAttribute('data-aluno-id') || '');
        fd.append('nota_original', notaInput.getAttribute('data-original') || '');
        fd.append('observacao_original', obsInput ? obsInput.getAttribute('data-original') || '' : '');
        fd.append('nota', String(notaInput.value || '').trim());
        fd.append('observacao', obsInput ? String(obsInput.value || '').trim() : '');

        fetch(ajaxUrl, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: fd,
            credentials: 'same-origin'
        })
        .then(function (r) {
            return r.json().then(function (data) {
                return { http: r.status, data: data || {} };
            }).catch(function () {
                return { http: r.status, data: { success: false, message: 'Resposta inválida do servidor.' } };
            });
        })
        .then(function (res) {
            if (String(notaInput.getAttribute('data-save-version') || '') !== String(versao)) {
                return;
            }
            if (!res.data.success) {
                if (res.data.precisa_desbloquear) {
                    setCampoEstado(notaInput, 'error', 'Desbloqueie a edição');
                    setStatus('error', res.data.message || 'Desbloqueie a edição com sua senha.');
                    pendenteAposDesbloqueio = notaInput;
                    abrirModalSenha();
                    return;
                }
                var msg = res.data.message || 'Erro ao salvar.';
                setCampoEstado(notaInput, 'error', msg);
                setStatus('error', msg);
                return;
            }
            var notaPersistida = (res.data.nota === null || typeof res.data.nota === 'undefined')
                ? ''
                : String(Number(res.data.nota).toFixed(2));
            var obsPersistida = typeof res.data.observacao === 'string' ? res.data.observacao : obsAtual;
            notaInput.setAttribute('data-valor-salvo', notaPersistida);
            notaInput.setAttribute('data-original', notaPersistida);
            if (notaPersistida !== '') notaInput.value = notaPersistida;
            if (obsInput) {
                obsInput.setAttribute('data-valor-salvo', obsPersistida);
                obsInput.setAttribute('data-original', obsPersistida);
            }
            var tr = notaInput.closest('tr');
            if (tr) tr.setAttribute('data-tem-nota', notaPersistida !== '' ? '1' : '0');
            setCampoEstado(notaInput, 'ok', 'Salvo');
            setStatus('ok', res.data.message || 'Nota salva.');
            setTimeout(function () {
                if (String(notaInput.getAttribute('data-save-version') || '') === String(versao)) {
                    setCampoEstado(notaInput, 'idle', '');
                }
            }, 1000);
        })
        .catch(function () {
            if (String(notaInput.getAttribute('data-save-version') || '') !== String(versao)) return;
            setCampoEstado(notaInput, 'error', 'Erro de conexão ao salvar.');
            setStatus('error', 'Erro de conexão ao salvar.');
        })
        .finally(function () {
            emAndamento = Math.max(0, emAndamento - 1);
            if (!filaMap[key] || filaMap[key] === item) {
                delete filaMap[key];
            }
            if (emAndamento > 0 || fila.length > 0) {
                setStatus('saving', 'Salvando fila (' + (fila.length + emAndamento) + ')…');
            }
            processarFila();
        });
    }

    document.querySelectorAll('[data-nota-autosave="1"], [data-obs-autosave="1"]').forEach(function (input) {
        input.addEventListener('input', function () {
            enfileirar(input, false);
        });
        input.addEventListener('blur', function () {
            enfileirar(input, true);
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                enfileirar(input, true);
                input.blur();
            }
        });
    });

    window.openFilterDrawer = function () {
        document.getElementById('filterDrawerBackdrop').classList.remove('hidden');
        var d = document.getElementById('filterDrawer');
        d.classList.remove('translate-x-full');
        d.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    };
    window.closeFilterDrawer = function () {
        document.getElementById('filterDrawerBackdrop').classList.add('hidden');
        var d = document.getElementById('filterDrawer');
        d.classList.add('translate-x-full');
        d.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };
    var logDrawer = document.getElementById('logDrawer');
    var logScroll = document.getElementById('logDrawerScroll');
    var logBody = document.getElementById('logDrawerBody');
    var logVazio = document.getElementById('logDrawerVazio');
    var logErro = document.getElementById('logDrawerErro');
    var logCarregando = document.getElementById('logDrawerCarregando');
    var logFim = document.getElementById('logDrawerFim');
    var logSentinela = document.getElementById('logDrawerSentinela');
    var logPagina = 0;
    var logTemMais = true;
    var logCarregandoFlag = false;
    var logObserver = null;

    function escaparHtml(texto) {
        return String(texto == null ? '' : texto)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function resetarLogDrawer() {
        logPagina = 0;
        logTemMais = true;
        logCarregandoFlag = false;
        if (logBody) logBody.innerHTML = '';
        if (logVazio) logVazio.classList.add('hidden');
        if (logErro) {
            logErro.classList.add('hidden');
            logErro.textContent = '';
        }
        if (logFim) logFim.classList.add('hidden');
        if (logCarregando) logCarregando.classList.add('hidden');
    }

    function appendLogItens(itens) {
        if (!logBody || !Array.isArray(itens)) return;
        itens.forEach(function (item) {
            var tr = document.createElement('tr');
            tr.className = 'hover:bg-gray-50';
            tr.innerHTML =
                '<td class="whitespace-nowrap px-3 py-2 text-gray-500">#' + escaparHtml(item.id) + '</td>' +
                '<td class="whitespace-nowrap px-3 py-2 text-gray-600">' + escaparHtml(item.quando) + '</td>' +
                '<td class="px-3 py-2 font-medium text-gray-900">' + escaparHtml(item.aluno) + '</td>' +
                '<td class="px-3 py-2 text-gray-700">' + escaparHtml(item.materia) + '</td>' +
                '<td class="whitespace-nowrap px-3 py-2 text-gray-700">' + escaparHtml(item.turma) + '</td>' +
                '<td class="whitespace-nowrap px-3 py-2 text-gray-800">' +
                    '<span class="font-medium">' + escaparHtml(item.nota_anterior) + '</span>' +
                    ' → <span class="font-semibold text-indigo-700">' + escaparHtml(item.nota_nova) + '</span>' +
                '</td>' +
                '<td class="whitespace-nowrap px-3 py-2 text-gray-500">' + escaparHtml(item.por) + '</td>';
            logBody.appendChild(tr);
        });
    }

    function carregarLogPagina() {
        if (!logDrawer || logCarregandoFlag || !logTemMais) return;
        var base = logDrawer.getAttribute('data-url-log') || '';
        if (!base) return;
        logCarregandoFlag = true;
        if (logCarregando) logCarregando.classList.remove('hidden');
        if (logFim) logFim.classList.add('hidden');
        if (logErro) logErro.classList.add('hidden');

        var proxima = logPagina + 1;
        fetch(base + (base.indexOf('?') >= 0 ? '&' : '?') + 'pagina=' + proxima, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (resp) {
            return resp.json().catch(function () { return {}; }).then(function (data) {
                if (!resp.ok || !data || !data.ok) {
                    throw new Error((data && data.erro) || 'Não foi possível carregar o log.');
                }
                return data;
            });
        }).then(function (data) {
            var itens = Array.isArray(data.itens) ? data.itens : [];
            logPagina = proxima;
            logTemMais = !!data.tem_mais;
            appendLogItens(itens);
            if (logPagina === 1 && itens.length === 0 && logVazio) {
                logVazio.classList.remove('hidden');
            }
            if (!logTemMais && logFim && logBody && logBody.children.length > 0) {
                logFim.classList.remove('hidden');
            }
        }).catch(function (err) {
            if (logErro) {
                logErro.textContent = err && err.message ? err.message : 'Erro ao carregar o log.';
                logErro.classList.remove('hidden');
            }
            logTemMais = false;
        }).finally(function () {
            logCarregandoFlag = false;
            if (logCarregando) logCarregando.classList.add('hidden');
        });
    }

    function garantirObserverLog() {
        if (!logSentinela || !('IntersectionObserver' in window)) return;
        if (logObserver) return;
        logObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) carregarLogPagina();
            });
        }, { root: logScroll, rootMargin: '80px', threshold: 0 });
        logObserver.observe(logSentinela);
    }

    window.openLogDrawer = function () {
        document.getElementById('logDrawerBackdrop').classList.remove('hidden');
        var d = document.getElementById('logDrawer');
        d.classList.remove('translate-x-full');
        d.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        resetarLogDrawer();
        garantirObserverLog();
        carregarLogPagina();
    };
    window.closeLogDrawer = function () {
        document.getElementById('logDrawerBackdrop').classList.add('hidden');
        var d = document.getElementById('logDrawer');
        d.classList.add('translate-x-full');
        d.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };
    window.openImportarDrawer = function () {
        document.getElementById('importarDrawerBackdrop').classList.remove('hidden');
        var d = document.getElementById('importarDrawer');
        d.classList.remove('translate-x-full');
        d.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    };
    if (window.location.hash === '#importacao-notas-internas') {
        window.openImportarDrawer();
    }
    window.closeImportarDrawer = function () {
        document.getElementById('importarDrawerBackdrop').classList.add('hidden');
        var d = document.getElementById('importarDrawer');
        d.classList.add('translate-x-full');
        d.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };
    window.openImportarEnacDrawer = function () {
        var backdrop = document.getElementById('importarEnacDrawerBackdrop');
        var d = document.getElementById('importarEnacDrawer');
        if (!backdrop || !d) return;
        backdrop.classList.remove('hidden');
        d.classList.remove('translate-x-full');
        d.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    };
    window.closeImportarEnacDrawer = function () {
        var backdrop = document.getElementById('importarEnacDrawerBackdrop');
        var d = document.getElementById('importarEnacDrawer');
        if (!backdrop || !d) return;
        backdrop.classList.add('hidden');
        d.classList.add('translate-x-full');
        d.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };
    window.abrirModalSenha = function () {
        var m = document.getElementById('modalSenha');
        var err = document.getElementById('senhaDesbloqueioErro');
        var inp = document.getElementById('senhaDesbloqueio');
        if (err) { err.classList.add('hidden'); err.textContent = ''; }
        if (inp) { inp.value = ''; }
        m.classList.remove('hidden');
        setTimeout(function () { if (inp) inp.focus(); }, 50);
    };
    window.fecharModalSenha = function () {
        document.getElementById('modalSenha').classList.add('hidden');
    };

    function liberarCamposBloqueados() {
        edicaoLiberada = true;
        document.querySelectorAll('.js-nota-input[readonly], .js-obs-input[readonly]').forEach(function (el) {
            el.removeAttribute('readonly');
            el.classList.remove('bg-gray-100', 'text-gray-600');
        });
        document.querySelectorAll('button[title="Bloqueada — use Desbloquear edição"]').forEach(function (b) {
            b.remove();
        });
        var btn = document.getElementById('btnDesbloquearEdicao');
        if (btn) {
            var span = document.createElement('span');
            span.className = 'inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-800 text-sm font-medium';
            span.innerHTML = '<i class="fa-solid fa-lock-open" aria-hidden="true"></i> Edição liberada';
            btn.replaceWith(span);
        }
    }

    window.confirmarSenhaDesbloqueio = function () {
        var inp = document.getElementById('senhaDesbloqueio');
        var err = document.getElementById('senhaDesbloqueioErro');
        var btn = document.getElementById('btnConfirmarSenha');
        var senha = (inp && inp.value) ? inp.value : '';
        if (!senha) {
            if (err) { err.textContent = 'Informe sua senha.'; err.classList.remove('hidden'); }
            return;
        }
        if (btn) { btn.disabled = true; btn.textContent = 'Verificando...'; }
        fetch(urlDesbloquear, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ _token: csrfToken, senha: senha })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (btn) { btn.disabled = false; btn.textContent = 'Desbloquear'; }
            if (!data || !data.success) {
                if (err) { err.textContent = (data && data.error) ? data.error : 'Não foi possível desbloquear.'; err.classList.remove('hidden'); }
                return;
            }
            document.getElementById('senhaConfirmacaoHidden').value = '';
            liberarCamposBloqueados();
            fecharModalSenha();
            if (pendenteAposDesbloqueio) {
                var retentar = pendenteAposDesbloqueio;
                pendenteAposDesbloqueio = null;
                enfileirar(retentar, true);
            }
        })
        .catch(function () {
            if (btn) { btn.disabled = false; btn.textContent = 'Desbloquear'; }
            if (err) { err.textContent = 'Erro de conexão.'; err.classList.remove('hidden'); }
        });
    };

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeFilterDrawer();
            closeLogDrawer();
            closeImportarDrawer();
            if (typeof closeImportarEnacDrawer === 'function') closeImportarEnacDrawer();
            fecharModalSenha();
        }
    });

    var form = document.getElementById('formLancamentoNotas');
    if (form) {
        form.addEventListener('submit', function (e) {
            if (emAndamento > 0 || fila.length > 0) {
                e.preventDefault();
                setStatus('saving', 'Aguarde a fila de salvamento terminar…');
                document.querySelectorAll('[data-nota-autosave="1"], [data-obs-autosave="1"]').forEach(function (el) {
                    enfileirar(el, true);
                });
                return;
            }
            if (edicaoLiberada) return;
            var mudouBloqueada = false;
            document.querySelectorAll('tr[data-tem-nota="1"]').forEach(function (tr) {
                var nota = tr.querySelector('.js-nota-input');
                var obs = tr.querySelector('.js-obs-input');
                if (nota && nota.value !== (nota.getAttribute('data-original') || '')) mudouBloqueada = true;
                if (obs && obs.value !== (obs.getAttribute('data-original') || '')) mudouBloqueada = true;
            });
            if (mudouBloqueada) {
                e.preventDefault();
                abrirModalSenha();
            }
        });
    }
})();
</script>
