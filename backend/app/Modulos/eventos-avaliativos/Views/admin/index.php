<?php
$itens = is_array($itens ?? null) ? $itens : [];
$schemaPronto = !empty($schema_pronto);
$csrf_token = (string) ($csrf_token ?? '');
$podeCadastrar = !empty($pode_cadastrar);
$podeAlterar = !empty($pode_alterar);
$podeExcluir = !empty($pode_excluir);
$podeOrdenar = !empty($pode_ordenar);
$ano = (int) ($ano ?? date('Y'));
$periodoNum = (int) ($periodo_num ?? 0);
$periodoRotulo = (string) ($periodo_rotulo ?? '');
$regraId = (int) ($regra_id ?? 0);
$podeDuplicar = !empty($pode_duplicar);
$rotuloAnterior = trim((string) ($rotulo_anterior ?? ''));
$tipoRotulo = trim((string) ($tipo_rotulo ?? 'Avaliação'));
$opcoesPeriodo = is_array($periodos_opcoes ?? null) ? $periodos_opcoes : [];
$userView = is_array($user ?? null) ? $user : [];
$ehDev = ($userView['perfil_admin'] ?? '') === 'dev';
$urlPeriodos = URL . '/admin/eventos-avaliativos?ano=' . $ano . ($regraId > 0 ? '&regra=' . $regraId : '');
$urlCriar = URL . '/admin/eventos-avaliativos/criar?ano=' . $ano . '&periodo=' . $periodoNum . ($regraId > 0 ? '&regra=' . $regraId : '');
$urlLista = URL . '/admin/eventos-avaliativos';

$totalEventos = count($itens);
$totalSubeventos = 0;
$temListaAninhada = false;
$turmasUnicas = [];
foreach ($itens as $rowContagem) {
    $subsContagem = is_array($rowContagem['subeventos'] ?? null) ? $rowContagem['subeventos'] : [];
    $nSubsContagem = $subsContagem !== [] ? count($subsContagem) : (int) ($rowContagem['total_subeventos'] ?? 0);
    $totalSubeventos += $nSubsContagem;
    if ($nSubsContagem !== 1) {
        $temListaAninhada = true;
    }
    $nomesTurma = trim((string) ($rowContagem['turmas_nomes'] ?? ''));
    if ($nomesTurma === '') {
        continue;
    }
    foreach (explode(',', $nomesTurma) as $nomeTurma) {
        $nomeTurma = trim($nomeTurma);
        if ($nomeTurma !== '') {
            $turmasUnicas[$nomeTurma] = true;
        }
    }
}
$totalTurmas = count($turmasUnicas);

$page_header_title = $periodoRotulo !== '' ? 'Eventos avaliativos — ' . $periodoRotulo : 'Eventos avaliativos';
$page_header_subtitle = 'Gerencie os eventos avaliativos do período letivo.';
$page_header_icon = 'fa-solid fa-clipboard-list';
$page_header_actions = '<a href="' . htmlspecialchars($urlPeriodos, ENT_QUOTES, 'UTF-8') . '" class="inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-medium text-gray-700 bg-white border border-gray-300 hover:bg-gray-50"><i class="fa-solid fa-arrow-left mr-2"></i>Chaveamento</a>';
$urlChaveamentoRel = '/admin/eventos-avaliativos?ano=' . $ano . ($regraId > 0 ? '&regra=' . $regraId : '');
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('/admin/eventos-avaliativos', 'Eventos avaliativos', [
    ['rotulo' => 'Acadêmico', 'url' => '/admin/academico'],
    ['rotulo' => 'Regras de nota', 'url' => '/admin/eventos-avaliativos'],
    ['rotulo' => 'Chaveamento', 'url' => $urlChaveamentoRel],
    ['rotulo' => 'Eventos avaliativos'],
]);
include \App\Core\ViewPaths::adminPartial('page_header_list.php');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<?php if (!$schemaPronto): ?>
<div class="mb-6 p-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm">
    Rode a migration <code class="text-sm">2026_10_26_eventos_avaliativos.sql</code> no painel Master antes de cadastrar.
</div>
<?php endif; ?>

<div class="mb-6 flex flex-col gap-3 lg:flex-row lg:items-center">
    <form method="GET" action="<?= $urlLista ?>" class="relative min-w-[16rem]">
        <input type="hidden" name="ano" value="<?= $ano ?>">
        <?php if ($regraId > 0): ?>
        <input type="hidden" name="regra" value="<?= $regraId ?>">
        <?php endif; ?>
        <i class="fa-regular fa-calendar pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" aria-hidden="true"></i>
        <select name="periodo" onchange="this.form.submit()" aria-label="Período"
                class="w-full rounded-lg border border-gray-300 bg-white py-2.5 pl-10 pr-3 text-sm font-medium text-gray-800">
            <?php foreach ($opcoesPeriodo as $opcao): ?>
                <?php $numeroOpcao = (int) ($opcao['numero'] ?? 0); ?>
                <option value="<?= $numeroOpcao ?>" <?= $numeroOpcao === $periodoNum ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string) ($opcao['rotulo'] ?? ''), ENT_QUOTES, 'UTF-8') ?> - <?= $ano ?>
                </option>
            <?php endforeach; ?>
            <?php if ($opcoesPeriodo === []): ?>
                <option value="<?= $periodoNum ?>" selected><?= htmlspecialchars($periodoRotulo, ENT_QUOTES, 'UTF-8') ?> - <?= $ano ?></option>
            <?php endif; ?>
        </select>
    </form>
    <div class="relative min-w-0 flex-1">
        <i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" aria-hidden="true"></i>
        <input type="text" id="eventos-busca" name="busca_evento" autocomplete="off" autocorrect="off" spellcheck="false"
               placeholder="Buscar por nome, referência ou sigla..."
               class="w-full rounded-lg border border-gray-300 bg-white py-2.5 pl-10 pr-3 text-sm text-gray-800 placeholder:text-gray-400">
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?php if ($podeCadastrar && $schemaPronto && $podeDuplicar): ?>
        <form method="POST" action="<?= URL ?>/admin/eventos-avaliativos/duplicar">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="ano" value="<?= $ano ?>">
            <input type="hidden" name="periodo" value="<?= $periodoNum ?>">
            <input type="hidden" name="regra" value="<?= $regraId ?>">
            <button type="submit" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50">
                <i class="fa-solid fa-copy mr-2 text-gray-500" aria-hidden="true"></i>
                Duplicar de <?= htmlspecialchars($rotuloAnterior !== '' ? $rotuloAnterior : 'o período anterior', ENT_QUOTES, 'UTF-8') ?>
            </button>
        </form>
        <?php endif; ?>
        <?php if ($ehDev && $schemaPronto && $podeDuplicar): ?>
        <form method="POST" action="<?= URL ?>/admin/eventos-avaliativos/duplicar-notas"
              data-csp-confirm="DEV: copiar notas dos alunos do período anterior para os eventos de mesmo nome deste período?">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="ano" value="<?= $ano ?>">
            <input type="hidden" name="periodo" value="<?= $periodoNum ?>">
            <input type="hidden" name="regra" value="<?= $regraId ?>">
            <button type="submit" title="Temporário — só perfil DEV"
                    class="inline-flex items-center rounded-lg border border-amber-300 bg-amber-50 px-3 py-2.5 text-sm font-medium text-amber-800 hover:bg-amber-100">
                <i class="fa-solid fa-flask mr-2" aria-hidden="true"></i>
                Notas (dev)
            </button>
        </form>
        <?php endif; ?>
        <?php if ($podeCadastrar && $schemaPronto): ?>
        <a href="<?= $urlCriar ?>"
           class="btn-primary-custom inline-flex items-center rounded-lg px-4 py-2.5 text-sm font-semibold shadow-sm hover:opacity-90">
            <i class="fa-solid fa-plus mr-2"></i>
            Novo evento
        </a>
        <?php endif; ?>
    </div>
</div>

<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
    <?php
    $cartoes = [
        ['icone' => 'fa-clipboard-list', 'valor' => $totalEventos, 'legenda' => 'Eventos cadastrados'],
        ['icone' => 'fa-layer-group', 'valor' => $totalSubeventos, 'legenda' => 'Subeventos'],
        ['icone' => 'fa-user-group', 'valor' => $totalTurmas, 'legenda' => 'Turmas vinculadas'],
    ];
    foreach ($cartoes as $cartao):
    ?>
    <div class="flex items-center gap-4 rounded-xl border border-gray-200 bg-white px-5 py-4 shadow-sm">
        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
            <i class="fa-solid <?= htmlspecialchars($cartao['icone'], ENT_QUOTES, 'UTF-8') ?> text-lg" aria-hidden="true"></i>
        </span>
        <div>
            <p class="text-2xl font-semibold leading-none text-gray-900"><?= (int) $cartao['valor'] ?></p>
            <p class="mt-1 text-sm text-gray-500"><?= htmlspecialchars($cartao['legenda'], ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="mb-3 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h3 class="text-base font-semibold text-gray-900">Lista de Eventos</h3>
        <p id="eventos-contagem" class="text-sm text-gray-500"><?= $totalEventos === 1 ? '1 resultado encontrado.' : $totalEventos . ' resultados encontrados.' ?></p>
    </div>
    <?php if ($itens !== [] && $temListaAninhada): ?>
    <div class="flex items-center gap-2">
        <button type="button" id="eventos-expandir" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
            <i class="fa-solid fa-chevron-down mr-2 text-xs text-gray-400" aria-hidden="true"></i>
            Expandir todos
        </button>
        <button type="button" id="eventos-recolher" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
            <i class="fa-solid fa-chevron-up mr-2 text-xs text-gray-400" aria-hidden="true"></i>
            Recolher todos
        </button>
    </div>
    <?php endif; ?>
</div>

<?php if ($podeAlterar && !$podeOrdenar && $itens !== []): ?>
<div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
    Para arrastar e mudar a ordem, rode a migration <code class="text-xs">2026_11_12_ordem_eventos_avaliativos.sql</code> no painel Master.
</div>
<?php endif; ?>

<?php if ($itens === []): ?>
<div class="rounded-xl border border-gray-200 bg-white px-6 py-12 text-center text-gray-500 shadow-sm">
    <i class="fa-solid fa-clipboard-list mb-4 text-4xl text-gray-300" aria-hidden="true"></i>
    <p class="font-medium text-gray-700">Nenhum evento avaliativo</p>
</div>
<?php else: ?>
<div id="eventos-lista"
     class="space-y-4"
     data-url-reordenar="<?= URL ?>/admin/eventos-avaliativos/reordenar"
     data-ano="<?= $ano ?>"
     data-periodo="<?= $periodoNum ?>"
     data-regra="<?= $regraId ?>"
     data-pode-ordenar="<?= $podeOrdenar ? '1' : '0' ?>">
    <?php foreach ($itens as $indiceEvento => $row): ?>
    <?php
        $eventoId = (int) ($row['id'] ?? 0);
        $subeventos = is_array($row['subeventos'] ?? null) ? $row['subeventos'] : [];
        $totalSub = count($subeventos) > 0 ? count($subeventos) : (int) ($row['total_subeventos'] ?? 0);
        $turmasNomes = trim((string) ($row['turmas_nomes'] ?? ''));
        $urlEditar = URL . '/admin/eventos-avaliativos/' . $eventoId . '/editar' . ($regraId > 0 ? '?regra=' . $regraId : '');
        $rascunho = !empty($row['rascunho']);
        $siglaEvento = strtoupper(trim((string) ($row['sigla'] ?? '')));
        $nomeEvento = (string) ($row['nome'] ?? '');
        $tom = $indiceEvento % 2 === 0
            ? ['caixa' => 'bg-sky-50 text-sky-600', 'selo' => 'bg-sky-50 text-sky-700']
            : ['caixa' => 'bg-violet-50 text-violet-600', 'selo' => 'bg-violet-50 text-violet-700'];
        $busca = mb_strtolower($eventoId . ' ' . $nomeEvento . ' ' . $siglaEvento);
        foreach ($subeventos as $subBusca) {
            $busca .= ' ' . mb_strtolower(trim((string) ($subBusca['titulo'] ?? '')));
        }
        $rotuloSub = $totalSub === 1 ? '1 Subevento' : $totalSub . ' Subeventos';
        $unico = count($subeventos) === 1;
        $urlDetalhes = '';
        if ($unico) {
            $subUnico = $subeventos[0];
            $blocoUnico = (int) ($subUnico['id'] ?? 0);
            if ($blocoUnico > 0) {
                $formatoUnico = (string) ($subUnico['formato_evento'] ?? '');
                $qsEventosCard = 'de=eventos&ano=' . $ano . '&periodo=' . $periodoNum . ($regraId > 0 ? '&regra=' . $regraId : '');
                $caminhoUnico = ($formatoUnico === 'online_questoes' || $formatoUnico === 'prova_impressa')
                    ? 'gerenciar'
                    : 'lancar-notas-coordenacao';
                $urlDetalhes = URL . '/admin/provas/blocos/' . $blocoUnico . '/' . $caminhoUnico . '?' . $qsEventosCard;
            }
        }
    ?>
    <article id="evento-<?= $eventoId ?>"
             data-evento-card
             data-evento-id="<?= $eventoId ?>"
             data-busca="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>"
             class="overflow-hidden rounded-xl border bg-white shadow-sm <?= $rascunho ? 'border-amber-300' : 'border-gray-200' ?>">
        <div class="flex flex-wrap items-center gap-4 px-4 py-4 sm:px-5">
            <?php if ($podeAlterar && $podeOrdenar): ?>
            <button type="button"
                    data-drag-handle="evento"
                    class="inline-flex h-10 w-8 shrink-0 cursor-grab items-center justify-center rounded-lg border border-gray-200 text-gray-400 hover:bg-gray-50 hover:text-gray-600 active:cursor-grabbing"
                    title="Arrastar para reordenar"
                    aria-label="Arrastar evento para reordenar">
                <i class="fa-solid fa-grip-vertical" aria-hidden="true"></i>
            </button>
            <?php endif; ?>
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl <?= $tom['caixa'] ?>">
                <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
            </span>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-medium uppercase tracking-wide text-gray-400">Ref #<?= $eventoId ?></p>
                <div class="mt-0.5 flex flex-wrap items-center gap-2">
                    <span class="text-base font-semibold text-gray-900"><?= htmlspecialchars($nomeEvento) ?></span>
                    <?php if ($siglaEvento !== ''): ?>
                    <span class="inline-flex items-center rounded-md px-1.5 py-0.5 text-xs font-semibold <?= $tom['selo'] ?>"><?= htmlspecialchars($siglaEvento) ?></span>
                    <?php endif; ?>
                    <?php if ($rascunho): ?>
                    <span class="inline-flex items-center rounded-md bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-800">Rascunho</span>
                    <?php endif; ?>
                </div>
                <p class="mt-0.5 text-sm text-gray-500">Tipo: <?= htmlspecialchars($tipoRotulo) ?></p>
            </div>
            <div class="min-w-[10rem] text-sm text-gray-600">
                <p class="text-xs text-gray-400"><i class="fa-solid fa-user-group mr-1" aria-hidden="true"></i>Turmas</p>
                <p class="mt-0.5"><?= $turmasNomes !== '' ? htmlspecialchars($turmasNomes) : '—' ?></p>
            </div>
            <?php if (!$unico): ?>
            <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-sm font-medium text-slate-700"><?= htmlspecialchars($rotuloSub) ?></span>
            <button type="button" data-evento-toggle class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-50" aria-expanded="true" aria-label="Mostrar subeventos">
                <i class="fa-solid fa-chevron-down text-sm" data-evento-seta aria-hidden="true"></i>
            </button>
            <?php endif; ?>
            <?php ob_start(); ?>
            <?php if ($unico && $urlDetalhes !== ''): ?>
            <a href="<?= htmlspecialchars($urlDetalhes, ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                <i class="fa-solid fa-arrow-up-right-from-square w-4 text-center text-gray-400"></i> Detalhes
            </a>
            <?php endif; ?>
            <?php if ($podeAlterar): ?>
            <a href="<?= $urlEditar ?>" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                <i class="fa-solid fa-pen w-4 text-center text-gray-400"></i> Editar
            </a>
            <?php endif; ?>
            <?php if ($podeAlterar && $rascunho): ?>
            <form method="POST" action="<?= URL ?>/admin/eventos-avaliativos/<?= $eventoId ?>/publicar">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="regra" value="<?= $regraId ?>">
                <button type="submit" class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-50">
                    <i class="fa-solid fa-check w-4 text-center text-gray-400"></i> Publicar
                </button>
            </form>
            <?php endif; ?>
            <?php if ($podeExcluir): ?>
            <form method="POST" action="<?= URL ?>/admin/eventos-avaliativos/<?= $eventoId ?>/excluir"
                  data-excluir-evento data-evento-id="<?= $eventoId ?>" data-evento-nome="<?= htmlspecialchars($nomeEvento, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <button type="button" data-excluir-evento-abrir class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-red-600 hover:bg-red-50">
                    <i class="fa-solid fa-trash-can w-4 text-center text-red-400"></i> Excluir
                </button>
            </form>
            <?php endif; ?>
            <?php $row_actions_dropdown_items = ob_get_clean(); ?>
            <?php if (trim($row_actions_dropdown_items) !== ''): ?>
                <?php $row_actions_dropdown_id = 'row-actions-evento-' . $eventoId; ?>
                <?php include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php'); ?>
            <?php endif; ?>
        </div>

        <?php if (!$unico): ?>
        <div data-evento-corpo class="border-t border-gray-100 px-4 py-4 sm:px-5">
            <div class="mb-3">
                <p class="text-sm font-semibold text-gray-800">Subeventos (<?= $totalSub ?>)</p>
            </div>
            <?php if ($subeventos === []): ?>
            <p class="text-sm text-gray-500">Nenhum subevento neste evento.</p>
            <?php else: ?>
            <div class="overflow-x-auto rounded-lg border border-gray-200">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Ordem</th>
                            <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Ref</th>
                            <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Nome do subevento</th>
                            <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Data</th>
                            <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Turmas</th>
                            <th class="px-4 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white"
                           data-subeventos-lista
                           data-url-reordenar="<?= URL ?>/admin/eventos-avaliativos/<?= $eventoId ?>/subeventos/reordenar">
                        <?php foreach ($subeventos as $indiceSub => $sub): ?>
                        <?php
                            $blocoId = (int) ($sub['id'] ?? 0);
                            if ($blocoId <= 0) {
                                continue;
                            }
                            $formatoSub = (string) ($sub['formato_evento'] ?? '');
                            $online = $formatoSub === 'online_questoes';
                            $impressa = $formatoSub === 'prova_impressa';
                            $qsEventos = 'de=eventos&ano=' . $ano . '&periodo=' . $periodoNum . ($regraId > 0 ? '&regra=' . $regraId : '');
                            $urlNota = URL . '/admin/provas/blocos/' . $blocoId . '/' . ($online || $impressa ? 'gerenciar' : 'lancar-notas-coordenacao') . '?' . $qsEventos;
                            $tituloSub = trim((string) ($sub['titulo'] ?? ''));
                            if ($tituloSub === '') {
                                $tituloSub = 'Subevento #' . $blocoId;
                            }
                            $dataSub = (string) ($sub['data_prova'] ?? '');
                            $tsSub = $dataSub !== '' ? strtotime($dataSub) : false;
                            $dataSub = ($tsSub !== false && $tsSub > 0) ? date('d/m/Y', $tsSub) : '';
                            $turmasSub = trim((string) ($sub['turmas_nomes'] ?? ''));
                            if ($turmasSub === '') {
                                $turmasSub = $turmasNomes;
                            }
                        ?>
                        <tr class="hover:bg-gray-50" data-subevento-row data-bloco-id="<?= $blocoId ?>">
                            <td class="whitespace-nowrap px-4 py-3">
                                <?php if ($podeAlterar && $podeOrdenar): ?>
                                <button type="button"
                                        data-drag-handle="subevento"
                                        data-bloco-id="<?= $blocoId ?>"
                                        class="inline-flex h-7 w-7 cursor-grab items-center justify-center rounded-md border border-gray-200 text-gray-400 hover:bg-gray-50 hover:text-gray-600 active:cursor-grabbing"
                                        title="Arrastar para reordenar"
                                        aria-label="Arrastar subevento para reordenar">
                                    <i class="fa-solid fa-grip-vertical text-[11px]" aria-hidden="true"></i>
                                </button>
                                <?php else: ?>
                                <span class="text-sm text-gray-400">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-sm text-gray-500" data-sub-ref><?= $eventoId ?>.<?= $indiceSub + 1 ?></td>
                            <td class="px-4 py-3 text-sm font-medium text-gray-900"><?= htmlspecialchars($tituloSub) ?></td>
                            <td class="whitespace-nowrap px-4 py-3 text-sm text-gray-700">
                                <?php if ($dataSub !== ''): ?>
                                <i class="fa-regular fa-calendar mr-1 text-gray-400" aria-hidden="true"></i><?= htmlspecialchars($dataSub) ?>
                                <?php else: ?>
                                —
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-700"><?= $turmasSub !== '' ? htmlspecialchars($turmasSub) : '—' ?></td>
                            <td class="px-4 py-3 text-right">
                                <?php ob_start(); ?>
                                <a href="<?= $urlNota ?>" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fa-solid fa-arrow-up-right-from-square w-4 text-center text-gray-400"></i> Detalhes
                                </a>
                                <?php if ($impressa): ?>
                                <a href="<?= URL ?>/admin/provas/blocos/<?= $blocoId ?>/imprimir?<?= $qsEventos ?>" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fa-solid fa-print w-4 text-center text-gray-400"></i> Imprimir prova
                                </a>
                                <a href="<?= URL ?>/admin/leitor-gabarito" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fa-solid fa-barcode w-4 text-center text-gray-400"></i> Ler gabarito
                                </a>
                                <?php endif; ?>
                                <?php if ($podeExcluir): ?>
                                <?php
                                    $avisoExcluirSub = $totalSub === 1
                                        ? 'Excluir este subevento? O evento também será excluído, porque é o único.'
                                        : 'Excluir este subevento?';
                                ?>
                                <form method="POST" action="<?= URL ?>/admin/eventos-avaliativos/<?= $eventoId ?>/subeventos/<?= $blocoId ?>/excluir" data-csp-confirm="<?= htmlspecialchars((string) $avisoExcluirSub, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="regra" value="<?= $regraId ?>">
                                    <button type="submit" class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-red-600 hover:bg-red-50">
                                        <i class="fa-solid fa-trash-can w-4 text-center text-red-400"></i> Excluir
                                    </button>
                                </form>
                                <?php endif; ?>
                                <?php $row_actions_dropdown_items = ob_get_clean(); ?>
                                <?php $row_actions_dropdown_id = 'row-actions-sub-' . $blocoId; ?>
                                <?php include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php'); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </article>
    <?php endforeach; ?>
</div>
<p id="eventos-vazio-busca" class="hidden rounded-xl border border-gray-200 bg-white px-6 py-10 text-center text-sm text-gray-500">Nenhum evento com esse nome, referência ou sigla.</p>
<?php endif; ?>

<?php if ($podeExcluir): ?>
<!-- Modal: excluir evento avaliativo -->
<div id="modalExcluirEvento" class="hidden fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="modalExcluirEventoTitulo">
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="fixed inset-0 bg-black/50" data-excluir-fechar></div>
        <div class="relative w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
            <h3 id="modalExcluirEventoTitulo" class="mb-2 text-lg font-semibold text-gray-900">Excluir evento</h3>
            <p id="modalExcluirEventoNome" class="mb-3 hidden text-sm font-medium text-gray-800"></p>

            <!-- Exclusão simples -->
            <div id="excluirEventoSimples" class="hidden">
                <p class="mb-4 text-sm text-gray-600">O evento deixa de aparecer para todos. O cadastro não é apagado: fica desativado.</p>
            </div>

            <!-- Exclusão com vínculos (confirmação forte) -->
            <div id="excluirEventoForte" class="hidden">
                <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                    <p class="flex items-start gap-2 font-semibold">
                        <i class="fa-solid fa-triangle-exclamation mt-0.5" aria-hidden="true"></i>
                        <span>Este evento possui vínculos.</span>
                    </p>
                    <ul id="excluirEventoResumo" class="mt-2 list-inside list-disc space-y-0.5"></ul>
                </div>
                <p class="mb-4 text-sm text-gray-600">O evento some da visão de todos (fica desativado), mas as notas e o histórico não são apagados.</p>
                <label for="excluirEventoTexto" class="mb-1 block text-sm font-medium text-gray-700">Digite <span class="font-bold">EXCLUIR</span> (em maiúsculas)</label>
                <input type="text" id="excluirEventoTexto" autocomplete="off" placeholder="EXCLUIR"
                       class="mb-4 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            </div>

            <label for="excluirEventoSenha" class="mb-1 block text-sm font-medium text-gray-700">Senha de acesso</label>
            <input type="password" id="excluirEventoSenha" autocomplete="current-password" placeholder="Sua senha"
                   class="mb-4 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">

            <p id="excluirEventoErro" class="mb-3 hidden text-sm text-red-600"></p>

            <div class="flex justify-end gap-2">
                <button type="button" data-excluir-fechar class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Cancelar</button>
                <button type="button" id="excluirEventoConfirmar" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"></button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('modalExcluirEvento');
    if (!modal) return;
    var elNome = document.getElementById('modalExcluirEventoNome');
    var elSimples = document.getElementById('excluirEventoSimples');
    var elForte = document.getElementById('excluirEventoForte');
    var elResumo = document.getElementById('excluirEventoResumo');
    var elTexto = document.getElementById('excluirEventoTexto');
    var elSenha = document.getElementById('excluirEventoSenha');
    var elErro = document.getElementById('excluirEventoErro');
    var btnConfirmar = document.getElementById('excluirEventoConfirmar');
    var formAtual = null;
    var modoForte = false;
    var urlBase = <?= json_encode(URL . '/admin/eventos-avaliativos/', JSON_UNESCAPED_SLASHES) ?>;

    function mostrarErro(msg) {
        elErro.textContent = msg || '';
        elErro.classList.toggle('hidden', !msg);
    }

    function fechar() {
        modal.classList.add('hidden');
        formAtual = null;
        elTexto.value = '';
        elSenha.value = '';
        mostrarErro('');
    }

    function abrir(forte, resumo, nome) {
        modoForte = forte;
        elNome.textContent = nome || '';
        elNome.classList.toggle('hidden', !nome);
        elSimples.classList.toggle('hidden', forte);
        elForte.classList.toggle('hidden', !forte);
        elResumo.innerHTML = '';
        (resumo || []).forEach(function (item) {
            var li = document.createElement('li');
            li.textContent = String(item);
            elResumo.appendChild(li);
        });
        elTexto.value = '';
        elSenha.value = '';
        mostrarErro('');
        btnConfirmar.textContent = forte ? 'Excluir mesmo assim' : 'Excluir';
        btnConfirmar.disabled = false;
        modal.classList.remove('hidden');
        if (forte) elTexto.focus(); else elSenha.focus();
    }

    function campoOculto(form, nome, valor) {
        var el = form.querySelector('input[type="hidden"][name="' + nome + '"]');
        if (!el) {
            el = document.createElement('input');
            el.type = 'hidden';
            el.name = nome;
            form.appendChild(el);
        }
        el.value = valor;
    }

    function removerCampo(form, nome) {
        var el = form.querySelector('input[type="hidden"][name="' + nome + '"]');
        if (el) el.remove();
    }

    document.addEventListener('click', function (e) {
        var abrirBtn = e.target.closest('[data-excluir-evento-abrir]');
        if (!abrirBtn) return;
        var form = abrirBtn.closest('form[data-excluir-evento]');
        if (!form) return;
        e.preventDefault();
        if (abrirBtn.getAttribute('data-carregando') === '1') return;
        abrirBtn.setAttribute('data-carregando', '1');
        abrirBtn.disabled = true;

        var id = form.getAttribute('data-evento-id');
        var nome = form.getAttribute('data-evento-nome') || '';
        fetch(urlBase + encodeURIComponent(id) + '/vinculos', {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (r) {
            return r.json().catch(function () { return null; }).then(function (dados) {
                return { http: r.ok, dados: dados };
            });
        }).then(function (res) {
            var d = res.dados;
            if (!res.http || !d || d.ok !== true) {
                EducaDialogo.avisar((d && d.mensagem) || (d && d.erro) || 'Não foi possível verificar os vínculos do evento. Tente novamente.');
                return;
            }
            formAtual = form;
            abrir(!!d.exige_confirmacao_forte, Array.isArray(d.resumo) ? d.resumo : [], nome);
        }).catch(function () {
            EducaDialogo.avisar('Erro de conexão ao verificar os vínculos do evento.');
        }).then(function () {
            abrirBtn.removeAttribute('data-carregando');
            abrirBtn.disabled = false;
        });
    });

    modal.addEventListener('click', function (e) {
        if (e.target.closest('[data-excluir-fechar]')) fechar();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.classList.contains('hidden')) fechar();
    });

    function confirmar() {
        if (!formAtual) return;
        if (elSenha.value === '') {
            mostrarErro('Informe sua senha de acesso.');
            elSenha.focus();
            return;
        }
        if (modoForte) {
            if (elTexto.value !== 'EXCLUIR') {
                mostrarErro('Digite EXCLUIR em maiúsculas para confirmar.');
                elTexto.focus();
                return;
            }
            campoOculto(formAtual, 'forcar_exclusao', '1');
            campoOculto(formAtual, 'confirmacao_texto', elTexto.value);
        } else {
            removerCampo(formAtual, 'forcar_exclusao');
            removerCampo(formAtual, 'confirmacao_texto');
        }
        campoOculto(formAtual, 'senha_confirmacao', elSenha.value);
        btnConfirmar.disabled = true;
        formAtual.submit();
    }

    btnConfirmar.addEventListener('click', confirmar);
    [elTexto, elSenha].forEach(function (el) {
        el.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); confirmar(); }
        });
    });
})();
</script>
<?php endif; ?>

<?php if ($podeAlterar): ?>
<div id="eventos-ordem-toast" class="pointer-events-none fixed bottom-4 right-4 z-50 hidden rounded-lg bg-slate-900 px-3 py-2 text-sm text-white shadow-lg" role="status" aria-live="polite"></div>
<?php endif; ?>

<?php if ($podeAlterar && $podeOrdenar && $itens !== []): ?>
<style>
    .evento-sortable-ghost {
        opacity: 0.45;
        background: #eef2ff !important;
        border-color: #a5b4fc !important;
    }
    .evento-sortable-chosen {
        box-shadow: 0 10px 28px rgba(15, 23, 42, 0.16);
        cursor: grabbing !important;
    }
    .evento-sortable-drag {
        opacity: 1 !important;
        background: #fff !important;
        box-shadow: 0 16px 36px rgba(15, 23, 42, 0.2);
        transform: rotate(0.4deg);
    }
    tr.evento-sortable-ghost td {
        background: #eef2ff !important;
    }
    tr.evento-sortable-chosen td {
        background: #fff !important;
    }
</style>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<?php endif; ?>

<script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
(function () {
    var campo = document.getElementById('eventos-busca');
    var lista = document.getElementById('eventos-lista');
    var contagem = document.getElementById('eventos-contagem');
    var vazio = document.getElementById('eventos-vazio-busca');
    if (!lista) return;

    var csrf = <?= json_encode($csrf_token, JSON_UNESCAPED_UNICODE) ?>;
    var salvando = false;
    var toast = document.getElementById('eventos-ordem-toast');
    var toastTimer = null;
    var podeOrdenar = lista.getAttribute('data-pode-ordenar') === '1';

    function cards() {
        return Array.prototype.slice.call(lista.querySelectorAll('[data-evento-card]'));
    }

    function definirAbertos(aberto) {
        cards().forEach(function (card) {
            var corpo = card.querySelector('[data-evento-corpo]');
            var botao = card.querySelector('[data-evento-toggle]');
            var seta = card.querySelector('[data-evento-seta]');
            if (corpo) corpo.classList.toggle('hidden', !aberto);
            if (botao) botao.setAttribute('aria-expanded', aberto ? 'true' : 'false');
            if (seta) seta.classList.toggle('rotate-180', !aberto);
        });
    }

    function mostrarToast(msg, erro) {
        if (!toast) return;
        toast.textContent = msg;
        toast.classList.toggle('bg-red-700', !!erro);
        toast.classList.toggle('bg-slate-900', !erro);
        toast.classList.remove('hidden');
        if (toastTimer) clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { toast.classList.add('hidden'); }, erro ? 3500 : 1600);
    }

    function atualizarRefsSub(card) {
        var eventoId = String(card.getAttribute('data-evento-id') || card.id || '').replace(/^evento-/, '');
        var linhas = Array.prototype.slice.call(card.querySelectorAll('[data-subevento-row]'));
        linhas.forEach(function (tr, i) {
            var ref = tr.querySelector('[data-sub-ref]');
            if (ref) ref.textContent = eventoId + '.' + (i + 1);
        });
    }

    function idsEventos() {
        return cards().map(function (card) {
            return parseInt(card.getAttribute('data-evento-id') || '0', 10);
        }).filter(function (id) { return id > 0; });
    }

    function idsSubeventos(tbody) {
        return Array.prototype.slice.call(tbody.querySelectorAll('[data-subevento-row]')).map(function (tr) {
            return parseInt(tr.getAttribute('data-bloco-id') || '0', 10);
        }).filter(function (id) { return id > 0; });
    }

    function postOrdem(url, extras) {
        var body = new FormData();
        body.append('_token', csrf);
        Object.keys(extras || {}).forEach(function (chave) {
            var valor = extras[chave];
            if (Array.isArray(valor)) {
                valor.forEach(function (item) { body.append(chave + '[]', String(item)); });
            } else {
                body.append(chave, String(valor));
            }
        });
        return fetch(url, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: body,
            credentials: 'same-origin'
        }).then(function (resp) {
            return resp.json().catch(function () { return {}; }).then(function (data) {
                if (!resp.ok || !data || !data.ok) {
                    throw new Error((data && data.erro) || 'Não foi possível salvar a ordem.');
                }
                return data;
            });
        });
    }

    function restaurarPorIndice(el, pai, indiceAntigo) {
        if (!el || !pai) return;
        var irmaos = Array.prototype.filter.call(pai.children, function (filho) {
            return filho !== el;
        });
        if (indiceAntigo >= irmaos.length) {
            pai.appendChild(el);
        } else {
            pai.insertBefore(el, irmaos[indiceAntigo]);
        }
    }

    function salvarOrdemEventos(el, paiAntes, indiceAntigo) {
        if (salvando) {
            restaurarPorIndice(el, paiAntes, indiceAntigo);
            return;
        }
        salvando = true;
        lista.setAttribute('aria-busy', 'true');
        postOrdem(lista.getAttribute('data-url-reordenar'), {
            ano: lista.getAttribute('data-ano') || '0',
            periodo: lista.getAttribute('data-periodo') || '0',
            regra: lista.getAttribute('data-regra') || '0',
            ids: idsEventos()
        }).then(function () {
            mostrarToast('Ordem salva');
        }).catch(function (err) {
            restaurarPorIndice(el, paiAntes, indiceAntigo);
            mostrarToast(err && err.message ? err.message : 'Não foi possível salvar a ordem.', true);
        }).finally(function () {
            salvando = false;
            lista.removeAttribute('aria-busy');
        });
    }

    function salvarOrdemSubeventos(tbody, el, paiAntes, indiceAntigo) {
        var card = el ? el.closest('[data-evento-card]') : null;
        if (card) atualizarRefsSub(card);
        if (salvando) {
            restaurarPorIndice(el, paiAntes, indiceAntigo);
            if (card) atualizarRefsSub(card);
            return;
        }
        salvando = true;
        lista.setAttribute('aria-busy', 'true');
        postOrdem(tbody.getAttribute('data-url-reordenar') || '', {
            ids: idsSubeventos(tbody)
        }).then(function () {
            mostrarToast('Ordem salva');
        }).catch(function (err) {
            restaurarPorIndice(el, paiAntes, indiceAntigo);
            if (card) atualizarRefsSub(card);
            mostrarToast(err && err.message ? err.message : 'Não foi possível salvar a ordem.', true);
        }).finally(function () {
            salvando = false;
            lista.removeAttribute('aria-busy');
        });
    }

    if (podeOrdenar && typeof Sortable !== 'undefined') {
        Sortable.create(lista, {
            animation: 180,
            handle: '[data-drag-handle="evento"]',
            draggable: '[data-evento-card]',
            filter: 'a, button, input, select, textarea, label, [data-dropdown]',
            preventOnFilter: false,
            ghostClass: 'evento-sortable-ghost',
            chosenClass: 'evento-sortable-chosen',
            dragClass: 'evento-sortable-drag',
            forceFallback: true,
            fallbackOnBody: true,
            fallbackTolerance: 3,
            onEnd: function (evt) {
                if (evt.oldIndex === evt.newIndex) return;
                salvarOrdemEventos(evt.item, evt.from, evt.oldIndex);
            }
        });

        Array.prototype.forEach.call(lista.querySelectorAll('[data-subeventos-lista]'), function (tbody) {
            Sortable.create(tbody, {
                animation: 160,
                handle: '[data-drag-handle="subevento"]',
                draggable: '[data-subevento-row]',
                filter: 'a, button, input, select, textarea, label, [data-dropdown]',
                preventOnFilter: false,
                ghostClass: 'evento-sortable-ghost',
                chosenClass: 'evento-sortable-chosen',
                dragClass: 'evento-sortable-drag',
                forceFallback: true,
                fallbackOnBody: true,
                fallbackTolerance: 3,
                onEnd: function (evt) {
                    if (evt.oldIndex === evt.newIndex) return;
                    salvarOrdemSubeventos(tbody, evt.item, evt.from, evt.oldIndex);
                }
            });
        });
    }

    lista.addEventListener('click', function (evento) {
        var botao = evento.target.closest('[data-evento-toggle]');
        if (!botao || !lista.contains(botao)) return;
        var cardToggle = botao.closest('[data-evento-card]');
        var corpo = cardToggle ? cardToggle.querySelector('[data-evento-corpo]') : null;
        if (!corpo) return;
        var abrir = corpo.classList.contains('hidden');
        corpo.classList.toggle('hidden', !abrir);
        botao.setAttribute('aria-expanded', abrir ? 'true' : 'false');
        var seta = botao.querySelector('[data-evento-seta]');
        if (seta) seta.classList.toggle('rotate-180', !abrir);
    });

    var expandir = document.getElementById('eventos-expandir');
    var recolher = document.getElementById('eventos-recolher');
    if (expandir) expandir.addEventListener('click', function () { definirAbertos(true); });
    if (recolher) recolher.addEventListener('click', function () { definirAbertos(false); });

    if (!campo) return;
    function filtrarEventos() {
        var termo = campo.value.trim().toLowerCase();
        var visiveis = 0;
        cards().forEach(function (card) {
            var texto = (card.getAttribute('data-busca') || '').toLowerCase();
            var ok = termo === '' || texto.indexOf(termo) !== -1;
            card.classList.toggle('hidden', !ok);
            if (ok) visiveis += 1;
        });
        if (contagem) {
            contagem.textContent = visiveis === 1 ? '1 resultado encontrado.' : visiveis + ' resultados encontrados.';
        }
        if (vazio) vazio.classList.toggle('hidden', visiveis > 0);
    }
    campo.addEventListener('input', function () {
        if (document.activeElement !== campo) {
            campo.value = '';
            filtrarEventos();
            return;
        }
        filtrarEventos();
    });
})();
</script>
