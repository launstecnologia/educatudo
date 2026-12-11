<?php
/**
 * Gerenciar Provas de um Bloco
 * Acesso: Coordenação
 */
$modoLancamentoNota = !empty($modo_lancamento_nota);
$lancamentoPorCoordenacao = $modoLancamentoNota && (($bloco['configuracao_nota'] ?? '') === 'coordenacao_calcula');
$provaImpressa = (($bloco['formato_evento'] ?? '') === 'prova_impressa');
$moduloProvaImpressaOn = \App\Core\LayoutHelper::isModuleEnabled('prova_impressa');
$moduloLeitorGabaritoOn = \App\Core\LayoutHelper::isModuleEnabled('leitor_gabarito');
$escolaConstroiImpressa = $provaImpressa && (($bloco['configuracao_nota'] ?? '') === 'coordenacao_calcula');
$materiasImpressa = [];
if ($escolaConstroiImpressa) {
    foreach (is_array($bloco['professores'] ?? null) ? $bloco['professores'] : [] as $parImpresso) {
        $midImpresso = (int) ($parImpresso['materia_id'] ?? 0);
        if ($midImpresso <= 0 || isset($materiasImpressa[$midImpresso])) {
            continue;
        }
        $materiasImpressa[$midImpresso] = (string) ($parImpresso['materia_nome'] ?? 'Disciplina');
    }
}
$notaUnicaTodasMaterias = $lancamentoPorCoordenacao && !empty($bloco['nota_unica_todas_materias']);
\App\Modulos\EventosAvaliativos\Services\RetornoListaProva::registrar((int) ($bloco['id'] ?? 0));
$urlVoltarLista = \App\Modulos\EventosAvaliativos\Services\RetornoListaProva::endereco((int) ($bloco['id'] ?? 0));
?>

<!-- Header Section -->
<?php
$descHeader = is_array($evento_descricao ?? null) ? $evento_descricao : [];
$periodoHeader = trim((string) ($descHeader['periodo_texto'] ?? ''));
if ($periodoHeader === '') {
    $bimHeader = (int) ($bloco['bimestre'] ?? 0);
    $anoHeader = (int) ($bloco['ano_letivo'] ?? 0);
    $periodoHeader = $bimHeader > 0
        ? (new \App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig())->rotuloVisivel($anoHeader, $bimHeader)
        : '';
}
$tituloEventoHeader = trim((string) ($bloco['titulo'] ?? 'Evento'));
?>
<?php if ($modoLancamentoNota): ?>
<?php
$modEventosAvaliativos = \App\Core\LayoutHelper::isModuleEnabled('eventos_avaliativos');
$btnCabecalho = 'inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50';
?>
<?php if ($modEventosAvaliativos): ?>
<?php
$page_header_title = $tituloEventoHeader;
$page_header_subtitle = 'Lançamento de notas' . ($periodoHeader !== '' ? ' • ' . $periodoHeader : '');
$page_header_icon = 'fa-solid fa-clipboard-check';
$page_header_actions = '';
$trilhaItens = \App\Helpers\TrilhaAdmin::montar(
    '',
    $tituloEventoHeader,
    \App\Modulos\EventosAvaliativos\Services\RetornoListaProva::trilhaParaBloco(
        (int) ($bloco['id'] ?? 0),
        $tituloEventoHeader
    )
);
?>
<div class="[&>div]:!mb-2">
<?php include \App\Core\ViewPaths::adminPartial('page_header_list.php'); ?>
</div>
<hr class="border-0 border-t border-gray-200 my-0">
<div class="py-2.5 flex flex-wrap items-center justify-between gap-2">
    <a href="<?= htmlspecialchars($urlVoltarLista, ENT_QUOTES, 'UTF-8') ?>" class="<?= $btnCabecalho ?>">
        <i class="fa-solid fa-arrow-left text-gray-500 text-xs" aria-hidden="true"></i>
        Voltar
    </a>
    <div class="flex flex-wrap items-center gap-2 justify-end">
        <button type="button" data-csp-click="openDetalhesEventoDrawer" class="<?= $btnCabecalho ?>">
            <i class="fa-solid fa-circle-info text-xs" aria-hidden="true"></i>
            Detalhes
        </button>
        <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/resultados"
           class="btn-primary-custom inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-sm font-semibold hover:opacity-90">
            <i class="fa-solid fa-chart-column text-xs" aria-hidden="true"></i>
            Relatório de notas
        </a>
    </div>
</div>
<hr class="border-0 border-t border-gray-200 mt-0 mb-6">
<?php else: ?>
<div class="mb-8">
    <div class="flex flex-wrap justify-between items-center gap-4">
        <div>
            <h2 class="text-2xl font-bold text-gray-900 mb-1">
                Lançamento de notas: <?= htmlspecialchars($tituloEventoHeader) ?>
            </h2>
            <?php if ($periodoHeader !== ''): ?>
            <p class="text-gray-600 text-sm"><?= htmlspecialchars($periodoHeader) ?></p>
            <?php endif; ?>
        </div>
        <div class="flex flex-wrap gap-2 justify-end">
            <button type="button" data-csp-click="openDetalhesEventoDrawer"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50">
                <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                Detalhes
            </button>
            <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/resultados"
               class="inline-flex items-center gap-2 bg-indigo-600 text-white px-4 py-2 rounded-lg hover:bg-indigo-700">
                <i class="fa-solid fa-chart-column" aria-hidden="true"></i>
                Relatório de notas
            </a>
            <a href="<?= htmlspecialchars($urlVoltarLista, ENT_QUOTES, 'UTF-8') ?>"
               class="inline-flex items-center gap-2 bg-white text-gray-700 px-4 py-2 rounded-lg border border-gray-300 text-sm font-medium hover:bg-gray-50">
                <i class="fa-solid fa-arrow-left text-gray-500" aria-hidden="true"></i>
                Voltar
            </a>
        </div>
    </div>
</div>
<?php endif; ?>
<?php else: ?>
<?php
$modEventosAvaliativosGerenciar = \App\Core\LayoutHelper::isModuleEnabled('eventos_avaliativos');
$btnCabecalhoGerenciar = 'inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50';
$statusBlocoTxt = ucfirst(str_replace('_', ' ', (string) ($bloco['status'] ?? '')));
$prazoBlocoTxt = !empty($bloco['prazo_entrega_professor'])
    ? date('d/m/Y H:i', strtotime((string) $bloco['prazo_entrega_professor']))
    : '';
$subtituloGerenciarPartes = [];
if ($provaImpressa) {
    $subtituloGerenciarPartes[] = 'Prova impressa';
} else {
    $subtituloGerenciarPartes[] = 'Gerenciar provas';
}
if ($periodoHeader !== '') {
    $subtituloGerenciarPartes[] = $periodoHeader;
}
if ($statusBlocoTxt !== '') {
    $subtituloGerenciarPartes[] = 'Status: ' . $statusBlocoTxt;
}
if ($prazoBlocoTxt !== '') {
    $subtituloGerenciarPartes[] = 'Prazo: ' . $prazoBlocoTxt;
}
$subtituloGerenciar = implode(' • ', $subtituloGerenciarPartes);
?>
<?php if ($modEventosAvaliativosGerenciar): ?>
<?php
$page_header_title = $tituloEventoHeader;
$page_header_subtitle = $subtituloGerenciar;
$page_header_icon = $provaImpressa ? 'fa-solid fa-print' : 'fa-solid fa-file-lines';
$page_header_actions = '';
$trilhaItens = \App\Helpers\TrilhaAdmin::montar(
    '',
    $tituloEventoHeader,
    \App\Modulos\EventosAvaliativos\Services\RetornoListaProva::trilhaParaBloco(
        (int) ($bloco['id'] ?? 0),
        $tituloEventoHeader
    )
);
?>
<div class="[&>div]:!mb-2">
<?php include \App\Core\ViewPaths::adminPartial('page_header_list.php'); ?>
</div>
<hr class="border-0 border-t border-gray-200 my-0">
<div class="py-2.5 flex flex-wrap items-center justify-between gap-2">
    <a href="<?= htmlspecialchars($urlVoltarLista, ENT_QUOTES, 'UTF-8') ?>" class="<?= $btnCabecalhoGerenciar ?>">
        <i class="fa-solid fa-arrow-left text-gray-500 text-xs" aria-hidden="true"></i>
        Voltar
    </a>
    <div class="flex flex-wrap items-center gap-2 justify-end">
        <?php if (\App\Core\LayoutHelper::isModuleEnabled('educainclui')): ?>
            <a class="<?= $btnCabecalhoGerenciar ?>" href="<?= URL ?>/admin/inclusao/versoes?bloco=<?= (int) $bloco['id'] ?>">
                <i class="fa-solid fa-universal-access"></i> Adaptar prova
            </a>
        <?php endif; ?>
        <?php if ($provaImpressa): ?>
        <?php if ($moduloProvaImpressaOn): ?>
        <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/layout"
           class="<?= $btnCabecalhoGerenciar ?>"
           title="Ajustar cabeçalho, logo e páginas">
            <i class="fa-solid fa-table-columns text-xs" aria-hidden="true"></i>
            Layout
        </a>
        <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/imprimir?gabaritos=1"
           class="<?= $btnCabecalhoGerenciar ?>"
           target="_blank" rel="noopener"
           title="Gera as folhas se faltarem e abre o PDF dos gabaritos">
            <i class="fa-solid fa-qrcode text-emerald-600 text-xs" aria-hidden="true"></i>
            Baixar gabaritos
        </a>
        <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/layout/imprimir"
           class="btn-primary-custom inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-sm font-semibold hover:opacity-90"
           target="_blank" rel="noopener"
           title="Baixar ou imprimir o caderno da prova">
            <i class="fa-solid fa-file-arrow-down text-xs" aria-hidden="true"></i>
            Baixar prova
        </a>
        <?php endif; ?>
        <?php if ($moduloLeitorGabaritoOn): ?>
        <a href="<?= URL ?>/admin/leitor-gabarito/blocos/<?= (int) $bloco['id'] ?>"
           class="<?= $btnCabecalhoGerenciar ?>"
           title="Ler e lançar notas pelas folhas">
            <i class="fa-solid fa-barcode text-indigo-600 text-xs" aria-hidden="true"></i>
            Ler gabaritos
        </a>
        <?php endif; ?>
        <?php else: ?>
        <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/canceladas"
           class="<?= $btnCabecalhoGerenciar ?> <?= !empty($total_canceladas) ? 'ring-2 ring-amber-200' : '' ?>">
            <i class="fa-solid fa-ban text-amber-600 text-xs" aria-hidden="true"></i>
            Cancelados<?= !empty($total_canceladas) ? ' (' . (int) $total_canceladas . ')' : '' ?>
        </a>
        <?php if (!empty($bloco['gabarito_liberado'])): ?>
        <span class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-800 text-sm font-medium">
            <i class="fa-solid fa-unlock-keyhole text-xs" aria-hidden="true"></i>
            Gabarito liberado
        </span>
        <?php else: ?>
        <form method="post" action="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/liberar-gabarito" class="inline"
              data-csp-confirm="Liberar o gabarito deste bloco para todos os alunos?">
            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
            <input type="hidden" name="origem" value="gerenciar">
            <button type="submit" class="<?= $btnCabecalhoGerenciar ?>">
                <i class="fa-solid fa-unlock-keyhole text-emerald-600 text-xs" aria-hidden="true"></i>
                Liberar gabarito
            </button>
        </form>
        <?php endif; ?>
        <?php if (!$modoLancamentoNota): ?>
        <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/visualizar-completo"
           class="<?= $btnCabecalhoGerenciar ?>">
            <i class="fa-solid fa-file-lines text-xs" aria-hidden="true"></i>
            Prova completa
        </a>
        <?php endif; ?>
        <?php if (!$modoLancamentoNota && isset($mostrarBotaoAprovacaoFinal) && $mostrarBotaoAprovacaoFinal): ?>
        <button type="button" data-csp-click="aprovarBlocoFinal" data-csp-arg="<?= (int) $bloco['id'] ?>"
                class="<?= $btnCabecalhoGerenciar ?>">
            <i class="fa-solid fa-circle-check text-emerald-600 text-xs" aria-hidden="true"></i>
            Aprovação final
        </button>
        <?php endif; ?>
        <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/resultados-novos"
           class="btn-primary-custom inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-sm font-semibold hover:opacity-90">
            <i class="fa-solid fa-chart-column text-xs" aria-hidden="true"></i>
            Resultados
        </a>
        <?php endif; ?>
    </div>
</div>
<hr class="border-0 border-t border-gray-200 mt-0 mb-6">
<?php else: ?>
<div class="mb-8">
    <div class="flex flex-wrap justify-between items-start gap-4">
        <div>
            <h2 class="text-2xl font-bold text-gray-900 mb-1">
                <?= $provaImpressa ? 'Prova impressa' : 'Gerenciar provas' ?>: <?= htmlspecialchars($tituloEventoHeader) ?>
            </h2>
            <p class="text-gray-600 text-sm"><?= htmlspecialchars($subtituloGerenciar) ?></p>
        </div>
        <div class="flex flex-wrap gap-2 justify-end">
            <?php if (\App\Core\LayoutHelper::isModuleEnabled('educainclui')): ?>
            <a class="<?= $btnCabecalhoGerenciar ?>" href="<?= URL ?>/admin/inclusao/versoes?bloco=<?= (int) $bloco['id'] ?>">
                <i class="fa-solid fa-universal-access"></i> Adaptar prova
            </a>
        <?php endif; ?>
            <?php if ($provaImpressa): ?>
            <?php if ($moduloProvaImpressaOn): ?>
            <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/layout/imprimir"
               class="btn-primary-custom inline-flex items-center gap-2 px-4 py-2.5 rounded-lg text-sm font-semibold"
               target="_blank" rel="noopener">
                <i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i>
                Baixar prova
            </a>
            <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/imprimir?gabaritos=1"
               class="<?= $btnCabecalhoGerenciar ?>" target="_blank" rel="noopener">
                <i class="fa-solid fa-qrcode text-emerald-600" aria-hidden="true"></i>
                Baixar gabaritos
            </a>
            <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/layout" class="<?= $btnCabecalhoGerenciar ?>">
                <i class="fa-solid fa-table-columns" aria-hidden="true"></i>
                Layout
            </a>
            <?php endif; ?>
            <?php if ($moduloLeitorGabaritoOn): ?>
            <a href="<?= URL ?>/admin/leitor-gabarito/blocos/<?= (int) $bloco['id'] ?>" class="<?= $btnCabecalhoGerenciar ?>">
                <i class="fa-solid fa-barcode text-indigo-600" aria-hidden="true"></i>
                Ler gabaritos
            </a>
            <?php endif; ?>
            <?php else: ?>
            <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/resultados-novos"
               class="btn-primary-custom inline-flex items-center gap-2 px-4 py-2.5 rounded-lg text-sm font-semibold">
                <i class="fa-solid fa-chart-column" aria-hidden="true"></i>
                Resultados
            </a>
            <?php endif; ?>
            <a href="<?= htmlspecialchars($urlVoltarLista, ENT_QUOTES, 'UTF-8') ?>" class="<?= $btnCabecalhoGerenciar ?>">
                <i class="fa-solid fa-arrow-left text-gray-500" aria-hidden="true"></i>
                Voltar
            </a>
        </div>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if (!empty($flash_message)): ?>
<?php
$flashTipoGeral = (string) ($flash_type ?? 'info');
$flashClassesGerais = [
    'success' => 'bg-green-50 border-green-200 text-green-800',
    'error' => 'bg-red-50 border-red-200 text-red-800',
    'warning' => 'bg-amber-50 border-amber-200 text-amber-900',
    'info' => 'bg-blue-50 border-blue-200 text-blue-800',
];
?>
<div class="mb-6 rounded-lg border px-4 py-3 text-sm <?= $flashClassesGerais[$flashTipoGeral] ?? $flashClassesGerais['info'] ?>" role="status">
    <?= htmlspecialchars((string) $flash_message) ?>
</div>
<?php endif; ?>

<?php if ($escolaConstroiImpressa && $materiasImpressa !== []): ?>
<div class="mb-6 rounded-xl border border-gray-200 bg-white p-5">
    <p class="text-sm font-semibold text-gray-900">A escola constrói a prova</p>
    <p class="text-sm text-gray-500 mt-1 mb-4">Monte as questões de cada disciplina. Use Baixar prova / Baixar gabaritos no topo e, se precisar, ajuste o Layout.</p>
    <div class="flex flex-wrap gap-2">
        <?php foreach ($materiasImpressa as $midImpresso => $nomeImpresso): ?>
        <form method="post" action="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/elaborar-prova-impressa">
            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
            <input type="hidden" name="materia_id" value="<?= (int) $midImpresso ?>">
            <button type="submit" class="btn-primary-custom inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium">
                Elaborar <?= htmlspecialchars($nomeImpresso) ?>
            </button>
        </form>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($modoLancamentoNota && !empty($flash_importacao_notas['message'])): ?>
<?php
$flashTipo = (string) ($flash_importacao_notas['type'] ?? 'info');
$flashClasses = [
    'success' => 'bg-green-50 border-green-200 text-green-800',
    'error' => 'bg-red-50 border-red-200 text-red-800',
    'warning' => 'bg-amber-50 border-amber-200 text-amber-900',
    'info' => 'bg-blue-50 border-blue-200 text-blue-800',
];
?>
<div class="mb-6 rounded-lg border px-4 py-3 text-sm <?= $flashClasses[$flashTipo] ?? $flashClasses['info'] ?>" role="status">
    <?= htmlspecialchars((string) $flash_importacao_notas['message']) ?>
</div>
<?php endif; ?>

<?php if ($modoLancamentoNota): ?>
<!-- Painel lançamento de notas -->
<?php
$desc = is_array($evento_descricao ?? null) ? $evento_descricao : [];
$destinosQuadro = is_array($desc['destinos_quadro'] ?? null) ? $desc['destinos_quadro'] : [];
$statusMap = [
    'aguardando' => 'Aguardando',
    'aprovado' => 'Aprovado',
    'liberado' => 'Liberado',
    'concluido' => 'Concluído',
];
$statusTexto = $statusMap[(string) ($desc['status'] ?? '')] ?? ucfirst(str_replace('_', ' ', (string) ($desc['status'] ?? $bloco['status'] ?? '')));
$dataTxt = !empty($desc['data_prova']) ? date('d/m/Y', strtotime((string) $desc['data_prova'])) : '';
$horaIni = !empty($desc['hora_inicio']) ? substr((string) $desc['hora_inicio'], 0, 5) : '';
$horaFim = !empty($desc['hora_fim']) ? substr((string) $desc['hora_fim'], 0, 5) : '';
$horarioTxt = ($horaIni !== '' || $horaFim !== '') ? trim($horaIni . ($horaFim !== '' ? ' – ' . $horaFim : '')) : '';
$prazoTxt = !empty($desc['prazo_professor']) ? date('d/m/Y H:i', strtotime((string) $desc['prazo_professor'])) : '';
$turmasTxt = !empty($desc['turmas']) ? implode(', ', $desc['turmas']) : '—';
$materiasTxt = !empty($desc['materias']) ? implode(', ', $desc['materias']) : '—';
$tipoTxt = trim((string) ($desc['tipo_nota'] ?? ''));
$periodoTxt = trim((string) ($desc['periodo_texto'] ?? ''));
$anoTxt = (int) ($desc['ano_letivo'] ?? 0);
?>

<?php if (isset($contagem)): ?>
<?php
$lnFaltam = (int) ($contagem['ln_faltam'] ?? 0);
$lnLancadas = (int) ($contagem['ln_lancadas'] ?? 0);
$lnEsperadas = (int) ($contagem['ln_esperadas'] ?? 0);
$lnDiscOk = (int) ($contagem['ln_disciplinas_concluidas'] ?? 0);
$lnDiscTotal = (int) ($contagem['ln_disciplinas_total'] ?? 0);
$lnAbaixo = (int) ($contagem['ln_abaixo_seis'] ?? 0);
?>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-sky-500 shadow-sm px-4 py-4 flex items-center gap-3">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-sky-50 text-sky-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-clipboard-list"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500">Faltam lançar</p>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1"><?= $lnFaltam ?></p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-amber-400 shadow-sm px-4 py-4 flex items-center gap-3">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-amber-50 text-amber-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-pen-to-square"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500">Já lançadas</p>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1">
                <?= $lnLancadas ?><?php if ($lnEsperadas > 0): ?><span class="text-base font-semibold text-slate-400"> / <?= $lnEsperadas ?></span><?php endif; ?>
            </p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-emerald-500 shadow-sm px-4 py-4 flex items-center gap-3">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-circle-check"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500">Disciplinas concluídas</p>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1">
                <?= $lnDiscOk ?><?php if ($lnDiscTotal > 0): ?><span class="text-base font-semibold text-slate-400"> / <?= $lnDiscTotal ?></span><?php endif; ?>
            </p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-rose-500 shadow-sm px-4 py-4 flex items-center gap-3">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-rose-50 text-rose-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500">Notas abaixo de 6</p>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1"><?= $lnAbaixo ?></p>
        </div>
    </div>
</div>
<?php endif; ?>
<!-- Offcanvas detalhes do evento -->
<div id="detalhesEventoBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeDetalhesEventoDrawer"></div>
<aside id="detalhesEventoDrawer"
       class="fixed inset-y-0 right-0 z-50 w-full max-w-lg bg-white shadow-2xl transform translate-x-full transition-transform duration-200 ease-out flex flex-col"
       aria-hidden="true">
    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
        <div>
            <h3 class="text-lg font-semibold text-gray-900">Detalhes do evento</h3>
            <p class="text-xs text-gray-500 mt-0.5">Período, tipo de nota, destino no quadro e turmas</p>
        </div>
        <button type="button" data-csp-click="closeDetalhesEventoDrawer" class="text-gray-400 hover:text-gray-600" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl" aria-hidden="true"></i>
        </button>
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-5">
        <dl class="space-y-3 text-sm">
            <div class="flex justify-between gap-4 py-2 border-b border-gray-100">
                <dt class="text-gray-500 shrink-0">Ano letivo</dt>
                <dd class="font-medium text-gray-900 text-right"><?= $anoTxt > 0 ? (int) $anoTxt : '—' ?></dd>
            </div>
            <div class="flex justify-between gap-4 py-2 border-b border-gray-100">
                <dt class="text-gray-500 shrink-0">Período</dt>
                <dd class="font-medium text-gray-900 text-right"><?= $periodoTxt !== '' ? htmlspecialchars($periodoTxt) : '—' ?></dd>
            </div>
            <div class="flex justify-between gap-4 py-2 border-b border-gray-100">
                <dt class="text-gray-500 shrink-0">Tipo de nota</dt>
                <dd class="font-medium text-gray-900 text-right">
                    <?= $tipoTxt !== '' ? htmlspecialchars($tipoTxt) : '—' ?>
                    <?php if (!empty($desc['tipo_chave'])): ?>
                        <span class="text-xs font-normal text-gray-500">(<?= htmlspecialchars((string) $desc['tipo_chave']) ?>)</span>
                    <?php endif; ?>
                </dd>
            </div>
            <div class="py-2 border-b border-gray-100">
                <dt class="text-gray-500 mb-1.5">Destino no quadro</dt>
                <dd class="flex flex-wrap gap-1.5">
                    <?php if ($destinosQuadro === []): ?>
                        <span class="text-gray-600">Sem vínculo de quadro</span>
                    <?php else: ?>
                        <?php foreach ($destinosQuadro as $destino): ?>
                            <?php if (trim((string) ($destino['bloco'] ?? '')) !== ''): ?>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-indigo-100 text-indigo-800"><?= htmlspecialchars((string) $destino['bloco']) ?></span>
                            <?php endif; ?>
                            <?php if (trim((string) ($destino['semana'] ?? '')) !== ''):
                                $rotuloSemana = trim((string) $destino['semana']);
                                if (preg_match('/^s(\d+)$/i', $rotuloSemana, $mSemana) === 1) {
                                    $rotuloSemana = $mSemana[1] . 'ª semana';
                                }
                            ?>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-sky-100 text-sky-800"><?= htmlspecialchars($rotuloSemana) ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </dd>
            </div>
            <div class="flex justify-between gap-4 py-2 border-b border-gray-100">
                <dt class="text-gray-500 shrink-0">Formato</dt>
                <dd class="font-medium text-gray-900 text-right"><?= htmlspecialchars((string) ($desc['formato'] ?? 'Lançamento de notas')) ?></dd>
            </div>
            <div class="flex justify-between gap-4 py-2 border-b border-gray-100">
                <dt class="text-gray-500 shrink-0">Quem lança</dt>
                <dd class="font-medium text-gray-900 text-right"><?= htmlspecialchars((string) ($desc['quem_lanca'] ?? 'Professor')) ?> <span class="font-normal text-gray-500">(0 a 10)</span></dd>
            </div>
            <div class="flex justify-between gap-4 py-2 border-b border-gray-100">
                <dt class="text-gray-500 shrink-0">Nota única (todas matérias)</dt>
                <dd class="font-medium text-gray-900 text-right"><?= !empty($desc['nota_unica']) ? 'Sim' : 'Não' ?></dd>
            </div>
            <div class="flex justify-between gap-4 py-2 border-b border-gray-100">
                <dt class="text-gray-500 shrink-0">Status</dt>
                <dd class="font-medium text-gray-900 text-right"><?= htmlspecialchars($statusTexto) ?></dd>
            </div>
            <div class="flex justify-between gap-4 py-2 border-b border-gray-100">
                <dt class="text-gray-500 shrink-0">Data / horário</dt>
                <dd class="font-medium text-gray-900 text-right">
                    <?= $dataTxt !== '' ? htmlspecialchars($dataTxt) : '—' ?>
                    <?php if ($horarioTxt !== ''): ?>
                        <span class="font-normal text-gray-600"> · <?= htmlspecialchars($horarioTxt) ?></span>
                    <?php endif; ?>
                </dd>
            </div>
            <div class="flex justify-between gap-4 py-2 border-b border-gray-100">
                <dt class="text-gray-500 shrink-0">Prazo do professor</dt>
                <dd class="font-medium text-gray-900 text-right"><?= $prazoTxt !== '' ? htmlspecialchars($prazoTxt) : '—' ?></dd>
            </div>
            <div class="py-2 border-b border-gray-100">
                <dt class="text-gray-500 mb-1">Turmas</dt>
                <dd class="font-medium text-gray-900"><?= htmlspecialchars($turmasTxt) ?></dd>
            </div>
            <div class="py-2 border-b border-gray-100">
                <dt class="text-gray-500 mb-1">Matérias</dt>
                <dd class="font-medium text-gray-900"><?= htmlspecialchars($materiasTxt) ?></dd>
            </div>
            <?php if (!empty($desc['criado_por'])): ?>
            <div class="flex justify-between gap-4 py-2">
                <dt class="text-gray-500 shrink-0">Criado por</dt>
                <dd class="font-medium text-gray-900 text-right"><?= htmlspecialchars((string) $desc['criado_por']) ?></dd>
            </div>
            <?php endif; ?>
        </dl>
    </div>
</aside>

<script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
window.openDetalhesEventoDrawer = function () {
    document.getElementById('detalhesEventoBackdrop').classList.remove('hidden');
    var d = document.getElementById('detalhesEventoDrawer');
    d.classList.remove('translate-x-full');
    d.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
};
window.closeDetalhesEventoDrawer = function () {
    document.getElementById('detalhesEventoBackdrop').classList.add('hidden');
    var d = document.getElementById('detalhesEventoDrawer');
    d.classList.add('translate-x-full');
    d.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
};
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeDetalhesEventoDrawer();
    }
});
</script>

<?php if ($notaUnicaTodasMaterias): ?>
<div class="bg-white rounded-xl shadow-lg p-6 mb-6 border-l-4 border-violet-500">
    <h3 class="text-lg font-semibold text-gray-900">Nota única para todas as matérias</h3>
    <p class="text-sm text-gray-600 mt-2">Neste evento, a coordenação lança uma única nota por aluno e o sistema replica automaticamente para todas as matérias.</p>
    <div class="mt-4">
        <a href="<?= URL ?>/admin/provas/blocos/<?= (int)$bloco['id'] ?>/lancar-notas-coordenacao"
           class="btn-primary-custom inline-flex items-center gap-2 px-4 py-2 rounded-lg hover:opacity-90">
            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
            Lançar
        </a>
    </div>
</div>
<?php else: ?>
<?php
$linhasLancamento = [];
foreach ($lancamentoPorMateria ?? [] as $materiaNome => $linhasMat) {
    foreach ($linhasMat as $row) {
        $linhasLancamento[] = $row;
    }
}
usort($linhasLancamento, static function (array $a, array $b): int {
    $cmp = strcasecmp((string) ($a['materia_nome'] ?? ''), (string) ($b['materia_nome'] ?? ''));
    if ($cmp !== 0) {
        return $cmp;
    }
    return strcasecmp((string) ($a['professor_nome'] ?? ''), (string) ($b['professor_nome'] ?? ''));
});
$statusMapLancamento = [
    'nao_iniciado' => ['bg-red-50 text-red-700 ring-1 ring-inset ring-red-200', 'Não iniciou'],
    'em_andamento' => ['bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-200', 'Em andamento'],
    'concluido' => ['bg-emerald-50 text-emerald-800 ring-1 ring-inset ring-emerald-200', 'Concluído'],
    'sem_alunos' => ['bg-gray-50 text-gray-700 ring-1 ring-inset ring-gray-200', 'Sem alunos nas turmas'],
];
?>
<div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden mb-6" id="lancamento-lista">
    <div class="px-6 py-4 border-b border-gray-200">
        <h3 class="text-base font-semibold text-gray-900">Notas por professor e matéria</h3>
        <p class="text-sm text-gray-500 mt-0.5">
            <?= $lancamentoPorCoordenacao ? 'Clique em Lançar notas na linha do professor e da matéria desejados.' : 'Clique em Ver notas na linha do professor e da matéria desejados.' ?>
        </p>
    </div>
    <?php if ($linhasLancamento === []): ?>
    <div class="px-6 py-8 text-amber-900 bg-amber-50 border-t border-amber-100">
        Nenhum professor/matéria vinculado a este evento. Edite o bloco e adicione professores com turmas.
    </div>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-6 py-3 text-left text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Professor</th>
                    <th class="px-6 py-3 text-left text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Matéria</th>
                    <th class="px-6 py-3 text-left text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Progresso</th>
                    <th class="px-6 py-3 text-left text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Situação</th>
                    <th class="px-6 py-3 text-right text-[11px] font-semibold text-slate-500 uppercase tracking-wide">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-100">
                <?php foreach ($linhasLancamento as $row): ?>
                <?php
                $st = (string) ($row['status'] ?? '');
                $pair = $statusMapLancamento[$st] ?? ['bg-gray-50 text-gray-700 ring-1 ring-inset ring-gray-200', $st];
                $comNota = (int) ($row['com_nota'] ?? 0);
                $totalEsp = (int) ($row['total_esperado'] ?? 0);
                $percBarra = $totalEsp > 0 ? max(0, min(100, (int) round(($comNota / $totalEsp) * 100))) : 0;
                if ($lancamentoPorCoordenacao) {
                    $urlLancar = URL . '/admin/provas/blocos/' . (int) $bloco['id']
                        . '/lancar-notas-coordenacao?materia_id=' . (int) ($row['materia_id'] ?? 0)
                        . '&professor_id=' . (int) ($row['professor_id'] ?? 0);
                } else {
                    $urlLancar = URL . '/admin/provas/blocos/' . (int) $bloco['id']
                        . '/notas-lancadas?professor_id=' . (int) ($row['professor_id'] ?? 0)
                        . '&materia_id=' . (int) ($row['materia_id'] ?? 0);
                }
                $nomeProfLinha = trim((string) ($row['professor_nome'] ?? ''));
                if ($nomeProfLinha === '' || strcasecmp($nomeProfLinha, 'Coordenação') === 0) {
                    $nomeProfLinha = '—';
                }
                ?>
                <tr class="hover:bg-slate-50/80">
                    <td class="px-6 py-4 text-sm font-medium text-gray-900">
                        <?= htmlspecialchars($nomeProfLinha) ?>
                    </td>
                    <td class="px-6 py-4 text-sm text-gray-800">
                        <?= htmlspecialchars((string) ($row['materia_nome'] ?? '')) ?>
                    </td>
                    <td class="px-6 py-4 text-sm text-gray-700 min-w-[9rem]">
                        <div class="whitespace-nowrap">
                            <?= $comNota ?> / <?= $totalEsp ?>
                            <?php if ($totalEsp > 0): ?>
                            <span class="text-gray-500">(<?= (int) ($row['perc'] ?? $percBarra) ?>%)</span>
                            <?php endif; ?>
                        </div>
                        <div class="mt-1.5 h-1.5 w-28 max-w-full rounded-full bg-gray-100 overflow-hidden" aria-hidden="true">
                            <div class="h-full rounded-full bg-primary" style="width: <?= $percBarra ?>%"></div>
                        </div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex items-center justify-center px-2.5 py-0.5 text-xs font-semibold leading-5 rounded-full <?= $pair[0] ?>">
                            <?= htmlspecialchars($pair[1]) ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-right whitespace-nowrap">
                        <a href="<?= htmlspecialchars($urlLancar) ?>"
                           class="btn-primary-custom inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-sm font-semibold hover:opacity-90">
                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                            <?= !empty($lancamentoPorCoordenacao) ? 'Lançar notas' : 'Ver notas' ?>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php else: ?>

<!-- Cards de indicador -->
<?php if (isset($contagem)): ?>
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-amber-400 shadow-sm px-4 py-4 flex items-center gap-3">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-amber-50 text-amber-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-paper-plane"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500">Enviadas</p>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1"><?= (int) ($contagem['enviada'] ?? 0) ?></p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-rose-500 shadow-sm px-4 py-4 flex items-center gap-3">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-rose-50 text-rose-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-clock"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500"><?= !empty($bloco['prazo_entrega_professor']) && strtotime((string) $bloco['prazo_entrega_professor']) < time() ? 'Não enviadas (prazo vencido)' : 'Aguardando professor' ?></p>
            <?php /* Tudo o que está com o professor: TeacherExamController::provaEstaComProfessor + quem nem criou. */ ?>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1"><?= (int) ($contagem['com_professor'] ?? 0) ?></p>
        </div>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 border-l-4 border-l-emerald-500 shadow-sm px-4 py-4 flex items-center gap-3">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600 shrink-0" aria-hidden="true">
            <i class="fa-solid fa-circle-check"></i>
        </span>
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500">Aprovadas</p>
            <p class="text-2xl font-bold text-slate-900 leading-none mt-1"><?= (int) ($contagem['aprovada'] ?? 0) ?></p>
        </div>
    </div>
</div>
<?php endif; ?>

<?php $statusFiltro = $status_filtro ?? $_GET['status'] ?? ''; ?>

<!-- Provas: tabela unificada (Professor × Matéria) -->
<?php
$linhasProvasOnline = [];
foreach ($provasPorMateria ?? [] as $materiaNome => $provasMateria) {
    foreach ($provasMateria as $prova) {
        if (empty($prova['materia_nome'])) {
            $prova['materia_nome'] = $materiaNome;
        }
        $linhasProvasOnline[] = $prova;
    }
}
usort($linhasProvasOnline, static function (array $a, array $b): int {
    $cmp = strcasecmp((string) ($a['materia_nome'] ?? ''), (string) ($b['materia_nome'] ?? ''));
    if ($cmp !== 0) {
        return $cmp;
    }
    return strcasecmp((string) ($a['professor_nome'] ?? ''), (string) ($b['professor_nome'] ?? ''));
});
$prazoProfessorTs = !empty($bloco['prazo_entrega_professor']) ? strtotime((string) $bloco['prazo_entrega_professor']) : false;
$prazoProfessorVencido = $prazoProfessorTs !== false && $prazoProfessorTs < time();
$statusClassesOnline = [
    'nao_avaliada' => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-200',
    'aprovado' => 'bg-emerald-50 text-emerald-800 ring-1 ring-inset ring-emerald-200',
    'em_andamento' => 'bg-sky-50 text-sky-800 ring-1 ring-inset ring-sky-200',
    'concluido' => 'bg-violet-50 text-violet-800 ring-1 ring-inset ring-violet-200',
    'reprovada' => 'bg-orange-50 text-orange-800 ring-1 ring-inset ring-orange-200',
    'nao_enviada' => $prazoProfessorVencido ? 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-200' : 'bg-slate-50 text-slate-700 ring-1 ring-inset ring-slate-200',
    'retornada' => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-200',
    'pendente' => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-200',
    'elaboracao' => 'bg-sky-50 text-sky-800 ring-1 ring-inset ring-sky-200',
];
$statusLabelsOnline = [
    'nao_avaliada' => 'Enviada',
    'aprovado' => 'Aprovada',
    'em_andamento' => 'Em Andamento',
    'concluido' => 'Concluída',
    'reprovada' => 'Reprovada (com o professor)',
    'nao_enviada' => $prazoProfessorVencido ? 'Não enviada (prazo vencido)' : 'Aguardando professor',
    'retornada' => 'Retornada ao professor',
    'pendente' => 'Aguardando envio',
    'elaboracao' => 'Em elaboração',
];
?>
<div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden mb-6">
    <div class="px-6 py-4 border-b border-gray-200">
        <h3 class="text-base font-semibold text-gray-900">Provas por professor e matéria</h3>
        <p class="text-sm text-gray-500 mt-0.5">Acompanhe o status de cada prova e gerencie vínculos, trocas e aprovações.</p>
    </div>
    <?php if ($linhasProvasOnline === []): ?>
    <div class="px-6 py-8 text-center text-gray-500">Nenhuma prova encontrada para este filtro.</div>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Professor</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Matéria</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Situação</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Data envio</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Questões</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($linhasProvasOnline as $prova): ?>
                <?php
                $statusExibicao = $prova['status'] ?? 'nao_enviada';
                $statusClass = $statusClassesOnline[$statusExibicao] ?? 'bg-gray-100 text-gray-800';
                $statusLabel = $statusLabelsOnline[$statusExibicao] ?? $statusExibicao;
                $statusOriginalAcoes = $prova['status_original'] ?? '';
                $podeAprovarReprovar = in_array($statusOriginalAcoes, ['enviada', 'aguardando_aprovacao', 'pendente', 'agendada'], true)
                    && !empty($prova['prova_id']);
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-3 text-sm font-medium text-gray-900">
                        <?= htmlspecialchars((string) ($prova['professor_nome'] ?? '')) ?>
                    </td>
                    <td class="px-6 py-3 text-sm text-gray-800">
                        <?= htmlspecialchars((string) ($prova['materia_nome'] ?? '')) ?>
                    </td>
                    <td class="px-6 py-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center justify-center px-2.5 py-0.5 text-xs font-semibold leading-5 rounded-full <?= $statusClass ?>">
                                <?= htmlspecialchars($statusLabel) ?>
                            </span>
                        </div>
                        <?php if (($prova['status'] ?? '') === 'retornada' && !empty($prova['observacao_coordenacao'])): ?>
                        <div class="text-xs text-amber-700 mt-1 max-w-md" title="<?= htmlspecialchars((string) $prova['observacao_coordenacao']) ?>">
                            <?= htmlspecialchars(mb_substr((string) $prova['observacao_coordenacao'], 0, 60)) ?><?= mb_strlen((string) $prova['observacao_coordenacao']) > 60 ? '...' : '' ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-3 whitespace-nowrap text-sm text-gray-600">
                        <?= !empty($prova['data_envio']) ? date('d/m/Y H:i', strtotime((string) $prova['data_envio'])) : '—' ?>
                    </td>
                    <td class="px-6 py-3 whitespace-nowrap text-sm text-gray-600">
                        <?= (int) ($prova['numero_questoes'] ?? 0) ?>
                    </td>
                    <td class="px-6 py-3 text-right">
                        <?php ob_start(); ?>
                        <?php if ($provaImpressa): ?>
                        <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/resultados-novos"
                           class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-chart-column text-gray-400 w-4 text-center" aria-hidden="true"></i>
                            Resultado
                        </a>
                        <?php if (!empty($prova['prova_id']) && $escolaConstroiImpressa): ?>
                        <a href="<?= URL ?>/admin/provas/editar/<?= (int) $prova['prova_id'] ?>"
                           class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-pen text-gray-400 w-4 text-center" aria-hidden="true"></i>
                            Editar questões
                        </a>
                        <?php endif; ?>
                        <?php endif; ?>
                        <?php if (!empty($prova['prova_id'])): ?>
                        <a href="<?= URL ?>/admin/provas/visualizar/<?= (int) $prova['prova_id'] ?>"
                           class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-eye text-gray-400 w-4 text-center" aria-hidden="true"></i>
                            Ver prova
                        </a>
                        <?php if (!empty($prova['professor_id']) && !empty($prova['materia_id'])): ?>
                        <button type="button"
                                data-csp-click="abrirModalTrocar" data-csp-arg="<?= (int) $bloco['id'] ?>, <?= (int) $prova['professor_id'] ?>, <?= (int) $prova['materia_id'] ?>, '<?= htmlspecialchars(addslashes((string) ($prova['professor_nome'] ?? '')), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes((string) ($prova['materia_nome'] ?? '')), ENT_QUOTES) ?>', <?= (int) $prova['prova_id'] ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-right-left text-gray-400 w-4 text-center" aria-hidden="true"></i>
                            Trocar
                        </button>
                        <?php endif; ?>
                        <a href="<?= URL ?>/admin/provas/blocos/<?= (int) $bloco['id'] ?>/provas/<?= (int) $prova['prova_id'] ?>/modificar-notas"
                           class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-pen-to-square text-gray-400 w-4 text-center" aria-hidden="true"></i>
                            Modificar nota
                        </a>
                        <?php endif; ?>
                        <?php if ($podeAprovarReprovar): ?>
                        <button type="button" data-csp-click="aprovarProva" data-csp-arg="<?= (int) $prova['prova_id'] ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-check text-green-600 w-4 text-center" aria-hidden="true"></i>
                            Aprovar
                        </button>
                        <button type="button" data-csp-click="reprovarProva" data-csp-arg="<?= (int) $prova['prova_id'] ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                            <i class="fa-solid fa-xmark text-red-400 w-4 text-center" aria-hidden="true"></i>
                            Reprovar
                        </button>
                        <?php elseif (($prova['status'] ?? '') === 'nao_enviada' && !empty($prova['professor_id']) && !empty($prova['materia_id'])): ?>
                        <button type="button"
                                onclick="abrirModalVincular(<?= (int) $bloco['id'] ?>, <?= (int) $prova['professor_id'] ?>, <?= (int) $prova['materia_id'] ?>, '<?= htmlspecialchars(addslashes((string) ($prova['professor_nome'] ?? '')), ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes((string) ($prova['materia_nome'] ?? '')), ENT_QUOTES) ?>')"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-link text-gray-400 w-4 text-center" aria-hidden="true"></i>
                            Vincular
                        </button>
                        <?php endif; ?>
                        <?php $row_actions_dropdown_items = trim(ob_get_clean()); ?>
                        <?php if ($row_actions_dropdown_items === ''): ?>
                        <span class="text-sm text-gray-400 italic">Aguardando criação</span>
                        <?php else: ?>
                        <?php
                        $sufixoAcao = !empty($prova['prova_id'])
                            ? (string) (int) $prova['prova_id']
                            : ((int) ($prova['professor_id'] ?? 0) . '-' . (int) ($prova['materia_id'] ?? 0));
                        $row_actions_dropdown_id = 'row-actions-online-' . $sufixoAcao;
                        $row_actions_dropdown_menu_class = 'w-52';
                        include __DIR__ . '/../../../../../Views/admin/_partials/row_actions_dropdown.php';
                        ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php endif; ?>

<?php if (!$modoLancamentoNota): ?>
<!-- Modal Vincular Prova -->
<div id="modalVincularProva" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
        <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true" data-csp-click="fecharModalVincular"></div>
        <div class="relative inline-block w-full max-w-lg p-6 my-8 overflow-hidden text-left align-middle bg-white rounded-xl shadow-xl">
            <h3 class="text-lg font-semibold text-gray-900" id="modalVincularTitulo">Vincular prova</h3>
            <p class="mt-1 text-sm text-gray-500" id="modalVincularSubtitulo"></p>
            <div id="modalVincularLista" class="mt-4 max-h-64 overflow-y-auto">
                <p class="text-gray-500">Carregando...</p>
            </div>
            <div id="modalVincularVazio" class="mt-4 hidden">
                <p class="text-amber-700">Nenhuma prova disponível para vincular (provas do professor nesta matéria que ainda não estão em outro bloco).</p>
            </div>
            <div class="flex justify-end gap-2 mt-4">
                <button type="button" data-csp-click="fecharModalVincular" class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">
                    Fechar
                </button>
            </div>
        </div>
    </div>
</div>

<script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
document.querySelectorAll('[data-dropdown-menu] button, [data-dropdown-menu] a').forEach(function (el) {
    el.addEventListener('click', function () {
        document.querySelectorAll('[data-dropdown-menu]').forEach(function (menu) {
            menu.classList.add('hidden');
        });
    });
});
var modalVincularBlocoId = null;
var modalVincularProvaAtualId = null;

function abrirModalVincular(blocoId, professorId, materiaId, professorNome, materiaNome) {
    modalVincularProvaAtualId = null;
    abrirModalVincularOuTrocar(blocoId, professorId, materiaId, professorNome, materiaNome, null);
}

function abrirModalTrocar(blocoId, professorId, materiaId, professorNome, materiaNome, provaAtualId) {
    modalVincularProvaAtualId = provaAtualId || null;
    abrirModalVincularOuTrocar(blocoId, professorId, materiaId, professorNome, materiaNome, provaAtualId);
}

function abrirModalVincularOuTrocar(blocoId, professorId, materiaId, professorNome, materiaNome, provaAtualId) {
    var isTrocar = !!provaAtualId;
    modalVincularBlocoId = blocoId;
    document.getElementById('modalVincularTitulo').textContent = isTrocar ? 'Trocar prova' : 'Vincular prova';
    document.getElementById('modalVincularSubtitulo').textContent = professorNome + ' – ' + materiaNome;
    document.getElementById('modalVincularLista').innerHTML = '<p class="text-gray-500">Carregando...</p>';
    document.getElementById('modalVincularLista').classList.remove('hidden');
    document.getElementById('modalVincularVazio').classList.add('hidden');
    document.getElementById('modalVincularProva').classList.remove('hidden');
    document.getElementById('modalVincularVazio').querySelector('p').textContent = isTrocar
        ? 'Nenhuma outra prova disponível para colocar no lugar (provas do professor nesta matéria que ainda não estão em outro bloco).'
        : 'Nenhuma prova disponível para vincular (provas do professor nesta matéria que ainda não estão em outro bloco).';
    fetch('<?= URL ?>/admin/provas/blocos/' + blocoId + '/provas-disponiveis?professor_id=' + encodeURIComponent(professorId) + '&materia_id=' + encodeURIComponent(materiaId))
        .then(function(r) { return r.json(); })
        .then(function(data) {
            var lista = document.getElementById('modalVincularLista');
            var vazio = document.getElementById('modalVincularVazio');
            if (!data.provas || data.provas.length === 0) {
                lista.classList.add('hidden');
                vazio.classList.remove('hidden');
                return;
            }
            var html = '<ul class="space-y-2">';
            data.provas.forEach(function(p) {
                var dataEnvio = p.data_envio ? new Date(p.data_envio).toLocaleDateString('pt-BR') : '-';
                var turmaTexto = (p.turma_nome && p.turma_nome.trim()) ? ' · ' + p.turma_nome.trim() : '';
                var btnLabel = isTrocar ? 'Trocar' : 'Vincular';
                // Sem onclick montado em string (a CSP bloqueia): delegação com os ids em data-*.
                var btnAcao = 'data-csp-click="' + (isTrocar ? 'trocarProvaDoBotao' : 'vincularProvaDoBotao') + '" data-csp-pass="el"'
                    + ' data-bloco="' + parseInt(blocoId, 10) + '" data-prova="' + parseInt(p.id, 10) + '"'
                    + (isTrocar ? ' data-prova-atual="' + parseInt(provaAtualId, 10) + '"' : '');
                var escTexto = function (t) { var d = document.createElement('div'); d.textContent = String(t == null ? '' : t); return d.innerHTML; };
                var urlVer = '<?= URL ?>/admin/provas/visualizar/' + p.id;
                html += '<li class="flex items-center justify-between p-3 border rounded-lg hover:bg-gray-50">';
                html += '<div class="flex items-center gap-3">';
                html += '<span class="shrink-0 px-2 py-0.5 text-xs font-mono font-semibold rounded bg-gray-200 text-gray-700" title="ID da prova">#' + (p.id || '') + '</span>';
                html += '<div><span class="font-medium">' + escTexto(p.titulo || 'Prova #' + p.id) + '</span><span class="text-sm text-gray-500 ml-2">' + (parseInt(p.numero_questoes, 10) || 0) + ' questões · ' + dataEnvio + escTexto(turmaTexto) + '</span></div>';
                html += '</div>';
                html += '<div class="flex items-center gap-2 shrink-0">';
                html += '<a href="' + urlVer + '" target="_blank" rel="noopener" class="px-3 py-1 text-sm text-gray-700 bg-gray-100 rounded hover:bg-gray-200">Visualizar</a>';
                html += '<button type="button" ' + btnAcao + ' class=""px-3 py-1 text-sm bg-indigo-600 text-white rounded hover:bg-indigo-700">' + btnLabel + '</button>';
                html += '</div></li>';
            });
            html += '</ul>';
            lista.innerHTML = html;
        })
        .catch(function() {
            document.getElementById('modalVincularLista').innerHTML = '<p class="text-red-600">Erro ao carregar provas.</p>';
        });
}

function vincularProvaDoBotao(el) {
    vincularProvaSubmit(parseInt(el.getAttribute('data-bloco'), 10), parseInt(el.getAttribute('data-prova'), 10));
}

function trocarProvaDoBotao(el) {
    trocarProvaSubmit(parseInt(el.getAttribute('data-bloco'), 10), parseInt(el.getAttribute('data-prova-atual'), 10), parseInt(el.getAttribute('data-prova'), 10));
}

function fecharModalVincular() {
    document.getElementById('modalVincularProva').classList.add('hidden');
}

async function vincularProvaSubmit(blocoId, provaId) {
    if (!(await EducaDialogo.confirmar('Vincular esta prova ao bloco? Ela voltará a aparecer como enviada/aprovada neste evento.'))) return;
    fetch('<?= URL ?>/admin/provas/blocos/' + blocoId + '/vincular', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
        },
        body: JSON.stringify({ prova_id: provaId, _token: <?= json_encode($_SESSION['csrf_token'] ?? '') ?> })
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            EducaDialogo.avisar(data.message || 'Prova vinculada.');
            fecharModalVincular();
            location.reload();
        } else {
            EducaDialogo.avisar('Erro: ' + (data.error || 'Não foi possível vincular'));
        }
    })
    .catch(function(e) {
        EducaDialogo.avisar('Erro de conexão: ' + e.message);
    });
}

async function trocarProvaSubmit(blocoId, provaAtualId, novaProvaId) {
    if (!(await EducaDialogo.confirmar('Trocar a prova vinculada por esta? A prova atual será desvinculada do bloco.'))) return;
    fetch('<?= URL ?>/admin/provas/blocos/' + blocoId + '/trocar-prova', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
        },
        body: JSON.stringify({
            prova_atual_id: provaAtualId,
            nova_prova_id: novaProvaId,
            _token: <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
        })
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success) {
            EducaDialogo.avisar(data.message || 'Prova trocada.');
            fecharModalVincular();
            location.reload();
        } else {
            EducaDialogo.avisar('Erro: ' + (data.error || 'Não foi possível trocar'));
        }
    })
    .catch(function(e) {
        EducaDialogo.avisar('Erro de conexão: ' + e.message);
    });
}

async function aprovarProva(provaId) {
    if (!(await EducaDialogo.confirmar('Deseja aprovar esta avaliação? O professor não poderá mais editar. A prova só será liberada para os alunos na aprovação final do bloco.'))) {
        return;
    }
    
    fetch(`<?= URL ?>/admin/provas/liberar/${provaId}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
        },
        body: JSON.stringify({
            _token: <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
        })
    })
    .then(async response => {
        const contentType = response.headers.get('content-type');
        if (!contentType || !contentType.includes('application/json')) {
            const text = await response.text();
            throw new Error('Resposta do servidor não é JSON válido: ' + text.substring(0, 200));
        }
        return response.json();
    })
    .then(data => {
        if (data.success) {
            EducaDialogo.avisar('Prova aprovada com sucesso! O professor não poderá mais editar. Libere para os alunos na aprovação final do bloco.');
            location.reload();
        } else {
            EducaDialogo.avisar('Erro: ' + (data.error || 'Erro ao aprovar prova'));
        }
    })
    .catch(error => {
        EducaDialogo.avisar('Erro de conexão: ' + error.message);
        console.error(error);
    });
}

async function reprovarProva(provaId) {
    const motivo = await EducaDialogo.pedirTexto('A prova volta para o professor corrigir. Ele verá este motivo.', {
        titulo: 'Reprovar prova',
        rotulo: 'Motivo da reprovação',
        placeholder: 'Ex.: a questão 4 está sem a imagem dos heredogramas.',
        ok: 'Reprovar',
        perigo: true,
        obrigatorio: true
    });
    if (motivo === null) {
        return;
    }

    fetch(`<?= URL ?>/admin/provas/${provaId}/reprovar`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
        },
        body: JSON.stringify({
            motivo_reprovacao: motivo,
            _token: <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            EducaDialogo.avisar('Prova reprovada. O professor verá o motivo e poderá corrigir.');
            location.reload();
        } else {
            EducaDialogo.avisar('Erro: ' + (data.error || 'Erro ao reprovar prova'));
        }
    })
    .catch(error => {
        EducaDialogo.avisar('Erro de conexão: ' + error.message);
        console.error(error);
    });
}

async function aprovarBlocoFinal(blocoId) {
    if (!(await EducaDialogo.confirmar('Deseja fazer a aprovação final do bloco? Isso irá liberar todas as provas aprovadas para os alunos quando estiver na data e horário corretos.'))) {
        return;
    }
    
    fetch(`<?= URL ?>/admin/provas/blocos/${blocoId}/aprovar-final`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
        },
        body: JSON.stringify({
            _token: <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            EducaDialogo.avisar('Bloco aprovado e liberado com sucesso! As provas estarão disponíveis para os alunos na data e horário programados.');
            location.reload();
        } else {
            EducaDialogo.avisar('Erro: ' + (data.error || 'Erro ao aprovar bloco'));
        }
    })
    .catch(error => {
        EducaDialogo.avisar('Erro de conexão: ' + error.message);
        console.error(error);
    });
}

async function editarObsCoordenacao(provaId, obsAtual) {
    var novoTexto = (await EducaDialogo.pedirTexto('Observação da coordenação para esta prova/matéria:', {valor: obsAtual || '', obrigatorio: false}));
    if (novoTexto === null) return;
    fetch(`<?= URL ?>/admin/provas/${provaId}/observacao-coordenacao`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
        },
        body: JSON.stringify({
            observacao_coordenacao: novoTexto,
            _token: <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            EducaDialogo.avisar('Observação salva com sucesso.');
            location.reload();
        } else {
            EducaDialogo.avisar('Erro: ' + (data.error || 'Não foi possível salvar a observação.'));
        }
    })
    .catch(error => {
        EducaDialogo.avisar('Erro de conexão: ' + error.message);
    });
}
</script>
<?php endif; ?>
