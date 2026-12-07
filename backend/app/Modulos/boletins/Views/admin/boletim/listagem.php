<?php
$eventos = $eventos ?? [];
$csrfToken = (string) ($csrf_token ?? '');
$filtroNome = (string) ($filtro_nome ?? '');
$filtroAno = (string) ($filtro_ano ?? '');
$filtroBimestre = (string) ($filtro_bimestre ?? '');
$filtroSerieId = (int) ($filtro_serie_id ?? 0);
$seriesCatalogo = is_array($series_catalogo ?? null) ? $series_catalogo : [];
$ordemLista = (string) ($ordem_lista ?? '');
if (!in_array($ordemLista, ['ref', 'serie', 'bimestre'], true)) {
    $ordemLista = '';
}
$dirLista = ((string) ($dir_lista ?? 'asc')) === 'desc' ? 'desc' : 'asc';
$linkOrdenarLista = static function (string $campo) use ($ordemLista, $dirLista): string {
    $params = $_GET ?? [];
    unset($params['page']);
    $params['ordem'] = $campo;
    $params['dir'] = ($ordemLista === $campo && $dirLista !== 'desc') ? 'desc' : 'asc';

    return URL . '/admin/boletim?' . http_build_query($params);
};
$flashMessage = (string) ($flash_message ?? '');
$flashType = (string) ($flash_type ?? 'success');
$temGeracaoEmAndamento = !empty($tem_geracao_em_andamento);
$geracaoJobIds = array_values(array_filter(array_map('intval', $geracao_job_ids ?? [])));
$geracaoConcluidaMsg = trim((string) ($geracao_concluida_msg ?? ''));
$exibirDesabilitados = !empty($exibir_desabilitados);
$filtrosAtivosCount = 0;
foreach ([$filtroNome, $filtroAno, $filtroBimestre] as $fv) {
    if ($fv !== '') {
        $filtrosAtivosCount++;
    }
}
if ($filtroSerieId > 0) {
    $filtrosAtivosCount++;
}
$filtroBoletimId = (int) ($filtro_boletim_id ?? 0);
$filtroBoletimNome = trim((string) ($filtro_boletim_nome ?? ''));
if ($filtroBoletimId > 0) {
    $filtrosAtivosCount++;
}
if ($exibirDesabilitados) {
    $filtrosAtivosCount++;
}

$bimestreLabel = static function ($bimestre, $ano = 0) {
    $bimestre = (int) $bimestre;
    $ano = (int) $ano;
    if (!class_exists('PeriodoLetivo')) {
    }
    if ($bimestre <= 0) {
        return 'N/A';
    }
    $lab = \App\Core\PeriodoLetivo::rotulo($ano > 0 ? $ano : (int) date('Y'), $bimestre);
    return $lab !== '' ? $lab : 'N/A';
};
?>

<!-- Header Section -->
<?php $boletins_aba = 'periodos'; include \App\Core\ViewPaths::adminPartial('boletins_area_nav.php'); ?>
<div class="mb-6 flex items-start justify-between gap-3 flex-wrap">
    <div>
        <h2 class="text-lg font-semibold text-gray-900">Períodos e fórmulas</h2>
        <p class="text-sm text-gray-600 mt-1">Eventos de cada período e as fórmulas que calculam a média.</p>
    </div>
    <div class="flex items-center gap-3 flex-wrap">
        <button type="button" data-csp-click="openFilterDrawer"
                class="relative inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
            <i class="fa-solid fa-filter mr-2 text-gray-500" aria-hidden="true"></i>
            Filtros
            <?php if ($filtrosAtivosCount > 0): ?>
            <span class="ml-2 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-purple-700 text-white text-xs font-semibold"><?= $filtrosAtivosCount ?></span>
            <?php endif; ?>
        </button>
        <a href="<?= URL ?>/admin/boletim-configuracao?novo=1"
           class="btn-primary-custom inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
            <i class="fa-solid fa-plus mr-2" aria-hidden="true"></i>
            Novo Evento
        </a>
    </div>
</div>
<?php if ($filtroBoletimId > 0): ?>
<?php
$paramsSemModelo = $_GET ?? [];
unset($paramsSemModelo['boletim_id'], $paramsSemModelo['page']);
$urlSemModelo = URL . '/admin/boletim' . ($paramsSemModelo !== [] ? ('?' . http_build_query($paramsSemModelo)) : '');
$rotuloModeloFiltro = $filtroBoletimNome !== '' ? $filtroBoletimNome : ('Modelo #' . $filtroBoletimId);
?>
<div class="mb-4 flex flex-wrap items-center gap-3 rounded-lg border border-purple-100 bg-purple-50 px-3 py-2 text-sm text-purple-950">
    <span>Filtro do modelo: <strong><?= htmlspecialchars($rotuloModeloFiltro, ENT_QUOTES, 'UTF-8') ?></strong></span>
    <a href="<?= htmlspecialchars($urlSemModelo, ENT_QUOTES, 'UTF-8') ?>" class="font-semibold text-purple-800 underline">Limpar</a>
</div>
<?php endif; ?>

<?php if ($flashMessage !== ''): ?>
    <?php
    $flashClasses = 'bg-green-50 border-green-200 text-green-800';
    if ($flashType === 'error') {
        $flashClasses = 'bg-red-50 border-red-200 text-red-800';
    } elseif ($flashType === 'info') {
        $flashClasses = 'bg-amber-50 border-amber-200 text-amber-900';
    }
    ?>
    <div class="mb-6 p-4 rounded-lg border <?= $flashClasses ?>"><?= htmlspecialchars($flashMessage) ?></div>
<?php endif; ?>

<?php if ($flashMessage === '' && $geracaoConcluidaMsg !== ''): ?>
    <div class="mb-6 p-4 rounded-lg border bg-green-50 border-green-200 text-green-800"><?= htmlspecialchars($geracaoConcluidaMsg) ?></div>
<?php endif; ?>

<?php if ($temGeracaoEmAndamento): ?>
    <div class="mb-6 p-4 rounded-lg border border-amber-200 bg-amber-50 text-amber-900 flex items-start justify-between gap-3 flex-wrap">
        <div class="flex items-start gap-3">
            <i class="fa-solid fa-spinner fa-spin mt-0.5"></i>
            <div class="min-w-[16rem] flex-1">
                <p class="font-semibold">Gerando boletins em segundo plano</p>
                <p class="text-sm mt-0.5">O texto abaixo diz o passo atual. 100% só aparece quando a geração termina e a página recarrega.</p>
                <div id="boletim-geracao-progresso" class="mt-3 max-w-md">
                    <div class="flex items-center justify-between text-xs mb-1">
                        <span id="boletim-geracao-rotulo">Preparando o cálculo…</span>
                        <span id="boletim-geracao-pct">0%</span>
                    </div>
                    <div class="h-2 rounded-full overflow-hidden" style="background-color:#fde68a;">
                        <div id="boletim-geracao-barra" class="h-full rounded-full" style="width:0%;background-color:#d97706;"></div>
                    </div>
                </div>
            </div>
        </div>
        <form method="POST" action="<?= URL ?>/admin/boletim/cancelar-geracao" class="shrink-0"
              data-csp-confirm="Parar a geração em andamento? Os boletins já gravados deste lote ficam como estão.">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <button type="submit"
                    class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-white bg-red-600 hover:bg-red-700">
                <i class="fa-solid fa-stop mr-2"></i>
                Parar geração
            </button>
        </form>
    </div>
<?php endif; ?>

<!-- Filtro em drawer lateral -->
<div id="filterDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeFilterDrawer"></div>
<aside id="filterDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
        <h3 class="text-lg font-semibold text-gray-900">Filtrar eventos</h3>
        <button type="button" data-csp-click="closeFilterDrawer" class="text-gray-400 hover:text-gray-600 p-1">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <form method="GET" action="<?= URL ?>/admin/boletim" class="flex flex-col flex-1 overflow-hidden">
        <?php if ($filtroBoletimId > 0): ?>
        <input type="hidden" name="boletim_id" value="<?= $filtroBoletimId ?>">
        <?php endif; ?>
        <?php if ($ordemLista !== ''): ?>
        <input type="hidden" name="ordem" value="<?= htmlspecialchars($ordemLista) ?>">
        <input type="hidden" name="dir" value="<?= htmlspecialchars($dirLista) ?>">
        <?php endif; ?>
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
            <div>
                <label for="filtro_nome" class="block text-sm font-medium text-gray-700 mb-1.5">Nome ou código</label>
                <input type="text" id="filtro_nome" name="nome" value="<?= htmlspecialchars($filtroNome) ?>"
                       placeholder="Buscar por nome ou código..."
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
            <div>
                <label for="filtro_ano" class="block text-sm font-medium text-gray-700 mb-1.5">Ano letivo</label>
                <input type="number" id="filtro_ano" name="ano_letivo" value="<?= htmlspecialchars($filtroAno) ?>"
                       placeholder="Ex.: 2026"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
            <div>
                <label for="filtro_bimestre" class="block text-sm font-medium text-gray-700 mb-1.5"><?= htmlspecialchars(\App\Core\PeriodoLetivo::doAno((int) ($filtroAno !== '' ? $filtroAno : date('Y')))['rotulo_campo']) ?></label>
                <select id="filtro_bimestre" name="bimestre" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <?= \App\Core\PeriodoLetivo::optionsHtml((int) ($filtroAno !== '' ? $filtroAno : date('Y')), (int) $filtroBimestre, ['todos' => true]) ?>
                </select>
            </div>
            <div>
                <label for="filtro_serie" class="block text-sm font-medium text-gray-700 mb-1.5">Série</label>
                <select id="filtro_serie" name="serie_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="">Todas</option>
                    <?php foreach ($seriesCatalogo as $serieFiltro): ?>
                        <?php
                        $sidFiltro = (int) ($serieFiltro['id'] ?? 0);
                        $nomeFiltro = trim((string) ($serieFiltro['nome'] ?? ''));
                        if ($sidFiltro <= 0 || $nomeFiltro === '') {
                            continue;
                        }
                        ?>
                        <option value="<?= $sidFiltro ?>" <?= $filtroSerieId === $sidFiltro ? 'selected' : '' ?>><?= htmlspecialchars($nomeFiltro) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="space-y-3 pt-1">
                <p class="text-sm font-medium text-gray-700">Também exibir</p>
                <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                    <input type="checkbox" name="desabilitados" value="1" class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" <?= $exibirDesabilitados ? 'checked' : '' ?>>
                    Desabilitados
                </label>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex gap-3 bg-gray-50">
            <button type="button" data-csp-click="clearFilters"
                    class="flex-1 px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                Limpar
            </button>
            <button type="submit"
                    class="flex-1 px-4 py-2.5 bg-blue-600 text-white rounded-lg text-sm font-semibold hover:bg-blue-700 transition-colors">
                Aplicar filtros
            </button>
        </div>
    </form>
</aside>

<!-- Excluir evento (form compartilhado) -->
<form id="form-excluir-evento-boletim" method="POST" action="<?= URL ?>/admin/boletim-configuracao/excluir-regra" class="hidden" aria-hidden="true">
    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
    <input type="hidden" name="regra_id" id="excluir-evento-regra-id" value="">
</form>

<!-- Desabilitar na lista de avaliações (form compartilhado) -->
<form id="form-desabilitar-lista-avaliacoes" method="POST" action="<?= URL ?>/admin/boletim-configuracao/desabilitar-lista" class="hidden" aria-hidden="true">
    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
    <input type="hidden" name="regra_id" id="desabilitar-lista-regra-id" value="">
    <input type="hidden" name="oculto" id="desabilitar-lista-oculto" value="1">
</form>

<!-- Duplicar evento (form compartilhado) -->
<form id="form-duplicar-evento-boletim" method="POST" action="<?= URL ?>/admin/boletim-configuracao/duplicar-regra" class="hidden" aria-hidden="true">
    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
    <input type="hidden" name="regra_id" id="duplicar-evento-regra-id" value="">
</form>

<!-- Visibilidade para aluno/pais (form compartilhado) -->
<form id="form-visibilidade-evento-boletim" method="POST" action="<?= URL ?>/admin/boletim-configuracao/visibilidade-regra" class="hidden" aria-hidden="true">
    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
    <input type="hidden" name="regra_id" id="visibilidade-evento-regra-id" value="">
    <input type="hidden" name="visivel" id="visibilidade-evento-valor" value="">
</form>

<!-- Eventos Table -->
<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <?php
                    $thOrdenavel = static function (string $campo, string $rotulo) use ($ordemLista, $dirLista, $linkOrdenarLista): void {
                        $ativo = $ordemLista === $campo;
                        $proximaDir = ($ativo && $dirLista !== 'desc') ? 'desc' : 'asc';
                        $icone = 'fa-sort';
                        if ($ativo) {
                            $icone = $dirLista === 'desc' ? 'fa-sort-down' : 'fa-sort-up';
                        }
                        ?>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            <a href="<?= htmlspecialchars($linkOrdenarLista($campo)) ?>"
                               data-ordem="<?= htmlspecialchars($campo) ?>"
                               data-dir="<?= htmlspecialchars($proximaDir) ?>"
                               class="js-ordem-avaliacoes inline-flex items-center gap-1 hover:text-gray-800"
                               title="Ordenar por <?= htmlspecialchars($rotulo) ?>">
                                <?= htmlspecialchars($rotulo) ?>
                                <i class="fa-solid <?= $icone ?> <?= $ativo ? 'text-gray-700' : 'text-gray-300' ?>"></i>
                            </a>
                        </th>
                        <?php
                    };
                    $thOrdenavel('ref', 'Ref');
                    ?>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Evento</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Modelo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Liberado</th>
                    <?php $thOrdenavel('serie', 'Série'); ?>
                    <?php $thOrdenavel('bimestre', 'Bimestre'); ?>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ano letivo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php if (empty($eventos)): ?>
                <tr>
                    <td colspan="8" class="px-6 py-12 text-center text-gray-500">
                        <i class="fa-solid fa-file-lines text-4xl text-gray-300 mb-4"></i>
                        <p>Nenhum evento de notas cadastrado</p>
                        <p class="text-sm mt-1">Cadastre o modelo em Acadêmico → Modelo de Boletim e depois crie a avaliação do bimestre.</p>
                        <a href="<?= URL ?>/admin/boletim-configuracao?novo=1"
                           class="btn-primary-custom mt-4 inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                            <i class="fa-solid fa-plus mr-2"></i>
                            Criar Primeiro Evento
                        </a>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($eventos as $evento): ?>
                <?php
                $eventoId = (int) ($evento['id'] ?? 0);
                $stGeracao = (string) ($evento['geracao_status'] ?? '');
                $erroGeracao = trim((string) ($evento['geracao_erro'] ?? ''));
                $geracaoEmAndamento = in_array($stGeracao, ['pending', 'processing'], true);
                $nomeBol = trim((string) ($evento['boletim_cadastro_nome'] ?? ''));
                $nomeEventoLista = trim((string) ($evento['nome_identidade'] ?? $evento['nome_exibicao'] ?? $evento['nome'] ?? $evento['regra_nome'] ?? ''));
                $ehExtra = (($evento['finalidade'] ?? 'oficial') === 'complementar');
                $liberadoAlunoPais = ((int) ($evento['vis_aluno'] ?? 1) === 1) && ((int) ($evento['vis_pais'] ?? 1) === 1);
                $exibicaoBloqueada = (int) ($evento['vis_coordenacao'] ?? 1) !== 1;
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $eventoId > 0 ? $eventoId : '—' ?></td>
                    <td class="px-6 py-4">
                        <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($nomeEventoLista) ?></div>
                        <?php if ($nomeBol !== ''): ?>
                        <div class="text-xs text-gray-500 mt-1">Vida do estudante · <?= htmlspecialchars($nomeBol) ?></div>
                        <?php else: ?>
                        <div class="text-xs text-gray-400 mt-1">Sem boletim na vida do estudante</div>
                        <?php endif; ?>
                        <?php if ($geracaoEmAndamento): ?>
                        <span class="js-geracao-chip inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800"
                              data-job-id="<?= (int) ($evento['geracao_job_id'] ?? 0) ?>">
                            <i class="fa-solid fa-spinner fa-spin"></i>
                            <span class="js-geracao-rotulo">Gerando…</span>
                        </span>
                        <?php elseif ($stGeracao === 'failed'): ?>
                        <span class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800"
                              title="<?= htmlspecialchars($erroGeracao !== '' ? $erroGeracao : 'A geração em segundo plano falhou.') ?>">
                            <i class="fa-solid fa-circle-exclamation"></i> Falhou
                        </span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <div class="flex flex-col items-start gap-1">
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $ehExtra ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' ?>">
                                <?= $ehExtra ? 'Modelo Extra' : 'Modelo Oficial' ?>
                            </span>
                            <?php if ($exibicaoBloqueada || !empty($evento['oculto_lista_avaliacoes'])): ?>
                            <span class="inline-flex px-2 py-0.5 text-[11px] font-medium rounded-full bg-amber-100 text-amber-800">Desabilitado</span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $liberadoAlunoPais ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600' ?>"
                              title="<?= $liberadoAlunoPais ? 'Visível para aluno e pais' : 'Oculto para aluno e pais' ?>">
                            <?= $liberadoAlunoPais ? 'Sim' : 'Não' ?>
                        </span>
                    </td>
                    <td class="px-6 py-4">
                        <?php $seriesNomes = $evento['series_nomes'] ?? []; ?>
                        <?php if (empty($seriesNomes)): ?>
                            <span class="text-sm text-gray-500">Todas as séries</span>
                        <?php else: ?>
                            <div class="flex flex-wrap gap-1 max-w-xs">
                                <?php foreach ($seriesNomes as $serieNome): ?>
                                    <span class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full bg-gray-100 text-gray-700"><?= htmlspecialchars((string) $serieNome) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                        <?= $bimestreLabel($evento['bimestre'] ?? null, $evento['ano_letivo'] ?? 0) ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                        <?= !empty($evento['ano_letivo']) ? (int) $evento['ano_letivo'] : 'N/A' ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <?php ob_start(); ?>
                        <?php
                        $queryConfigurar = [
                            'regra_id' => $eventoId,
                            'voltar' => 'periodos',
                        ];
                        $boletimEventoId = (int) ($evento['boletim_id'] ?? 0);
                        $anoEvento = (int) ($evento['ano_letivo'] ?? 0);
                        $bimestreEvento = (int) ($evento['bimestre'] ?? 0);
                        if ($boletimEventoId > 0) {
                            $queryConfigurar['boletim_id'] = $boletimEventoId;
                        }
                        if ($anoEvento > 0) {
                            $queryConfigurar['ano_letivo'] = $anoEvento;
                        }
                        if ($bimestreEvento > 0) {
                            $queryConfigurar['bimestre'] = $bimestreEvento;
                        }
                        $mapaLista = [
                            'nome' => 'lista_nome',
                            'ano_letivo' => 'lista_ano',
                            'bimestre' => 'lista_bimestre',
                            'serie_id' => 'lista_serie',
                            'boletim_id' => 'lista_boletim',
                            'ordem' => 'lista_ordem',
                            'dir' => 'lista_dir',
                            'page' => 'lista_page',
                            'desabilitados' => 'lista_desabilitados',
                        ];
                        foreach ($mapaLista as $chaveOrigem => $chaveLista) {
                            $valorLista = trim((string) (($_GET ?? [])[$chaveOrigem] ?? ''));
                            if ($valorLista === '') {
                                continue;
                            }
                            $queryConfigurar[$chaveLista] = $valorLista;
                        }
                        if ((string) (($_GET ?? [])['bloqueados'] ?? '') === '1') {
                            $queryConfigurar['lista_desabilitados'] = '1';
                        }
                        ?>
                        <a href="<?= htmlspecialchars(URL . '/admin/boletim-configuracao/assistente?' . http_build_query($queryConfigurar), ENT_QUOTES, 'UTF-8') ?>"
                           class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-sliders text-gray-400 w-4 text-center"></i> Configurar notas
                        </a>
                        <button type="button" data-csp-click="duplicarEventoBoletim" data-csp-arg="<?= $eventoId ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-copy text-gray-400 w-4 text-center"></i> Duplicar
                        </button>
                        <?php
                        $liberadoAlunoPaisMenu = ((int) ($evento['vis_aluno'] ?? 1) === 1) && ((int) ($evento['vis_pais'] ?? 1) === 1);
                        $eventoForaDaLista = !empty($evento['oculto_lista_avaliacoes']) || (int) ($evento['vis_coordenacao'] ?? 1) !== 1;
                        ?>
                        <button type="button" data-csp-click="alterarVisibilidadeEventoBoletim" data-csp-arg="<?= $eventoId ?>, <?= $liberadoAlunoPaisMenu ? 0 : 1 ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid <?= $liberadoAlunoPaisMenu ? 'fa-eye-slash' : 'fa-eye' ?> text-gray-400 w-4 text-center"></i>
                            <?= $liberadoAlunoPaisMenu ? 'Ocultar de alunos/pais' : 'Disponibilizar' ?>
                        </button>
                        <button type="button" data-csp-click="desabilitarEventoLista" data-csp-arg="<?= $eventoId ?>, <?= $eventoForaDaLista ? 0 : 1 ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid <?= $eventoForaDaLista ? 'fa-eye' : 'fa-ban' ?> text-gray-400 w-4 text-center"></i>
                            <?= $eventoForaDaLista ? 'Habilitar' : 'Desabilitar' ?>
                        </button>
                        <div class="border-t border-gray-100 my-1"></div>
                        <?php if ($geracaoEmAndamento): ?>
                        <form method="POST" action="<?= URL ?>/admin/boletim/cancelar-geracao" class="block"
                              data-csp-confirm="Parar a geração deste evento?">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="regra_id" value="<?= $eventoId ?>">
                            <button type="submit"
                                    class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                                <i class="fa-solid fa-stop text-red-400 w-4 text-center"></i> Parar geração
                            </button>
                        </form>
                        <?php endif; ?>
                        <button type="button" data-csp-click="excluirEventoBoletim" data-csp-arg="<?= $eventoId ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                            <i class="fa-solid fa-trash-can text-red-400 w-4 text-center"></i> Excluir
                        </button>
                        <?php
                        $row_actions_dropdown_items = ob_get_clean();
                        $row_actions_dropdown_id = 'row-actions-evento-boletim-' . $eventoId;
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
    $pagTotal = (int) ($pag['total'] ?? 0);
    $pagPerPage = (int) ($pag['per_page'] ?? 10);
    $pagPage = (int) ($pag['page'] ?? 1);
    $pagTotalPages = (int) ($pag['total_pages'] ?? 1);
    $pagQueryParams = $_GET ?? [];
    unset($pagQueryParams['page']);
    $pagBaseQuery = empty($pagQueryParams) ? '' : ('?' . http_build_query($pagQueryParams));
    $pagSep = $pagBaseQuery === '' ? '?' : '&';
    ?>
    <?php if ($pagTotal > 0): ?>
    <div class="px-6 py-4 border-t border-gray-200 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-gray-600">
            Exibindo <?= min(($pagPage - 1) * $pagPerPage + 1, $pagTotal) ?>–<?= min($pagPage * $pagPerPage, $pagTotal) ?> de <?= $pagTotal ?> evento(s)
        </p>
        <?php if ($pagTotalPages > 1): ?>
        <div class="flex items-center gap-1">
            <?php if ($pagPage > 1): ?>
                <a href="<?= URL ?>/admin/boletim<?= $pagBaseQuery . $pagSep ?>page=<?= $pagPage - 1 ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Anterior</a>
            <?php endif; ?>
            <?php for ($i = max(1, $pagPage - 2); $i <= min($pagTotalPages, $pagPage + 2); $i++): ?>
                <a href="<?= URL ?>/admin/boletim<?= $pagBaseQuery . $pagSep ?>page=<?= $i ?>" class="px-3 py-1.5 text-sm font-medium rounded-lg <?= $i === $pagPage ? 'bg-primary text-white' : 'text-gray-700 bg-gray-100 hover:bg-gray-200' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($pagPage < $pagTotalPages): ?>
                <a href="<?= URL ?>/admin/boletim<?= $pagBaseQuery . $pagSep ?>page=<?= $pagPage + 1 ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Próxima</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<script>
(function restaurarOrdemAvaliacoes() {
    var params = new URLSearchParams(window.location.search);
    if (params.get('ordem')) {
        return;
    }
    var salvo = null;
    try {
        salvo = JSON.parse(localStorage.getItem('educatudo.avaliacoes.ordem') || '');
    } catch (e) {
        salvo = null;
    }
    if (!salvo || ['ref', 'serie', 'bimestre'].indexOf(salvo.ordem) < 0) {
        return;
    }
    params.set('ordem', salvo.ordem);
    params.set('dir', salvo.dir === 'desc' ? 'desc' : 'asc');
    params.delete('page');
    window.location.replace(window.location.pathname + '?' + params.toString());
})();

document.querySelectorAll('.js-ordem-avaliacoes').forEach(function (link) {
    link.addEventListener('click', function () {
        try {
            localStorage.setItem('educatudo.avaliacoes.ordem', JSON.stringify({
                ordem: link.getAttribute('data-ordem'),
                dir: link.getAttribute('data-dir')
            }));
        } catch (e) {}
    });
});

function openFilterDrawer() {
    document.getElementById('filterDrawerBackdrop').classList.remove('hidden');
    const drawer = document.getElementById('filterDrawer');
    drawer.classList.remove('translate-x-full');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}

function closeFilterDrawer() {
    document.getElementById('filterDrawerBackdrop').classList.add('hidden');
    const drawer = document.getElementById('filterDrawer');
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
}

function clearFilters() {
    window.location.href = <?= json_encode(URL . '/admin/boletim') ?>;
}

function duplicarEventoBoletim(id) {
    if (!confirm('Duplicar este evento? Uma cópia será criada com nome e código próprios.')) {
        return;
    }
    document.getElementById('duplicar-evento-regra-id').value = id;
    document.getElementById('form-duplicar-evento-boletim').submit();
}

function excluirEventoBoletim(id) {
    if (!confirm('Excluir este evento? Ele deixa de aparecer no catálogo, no boletim e em Notas.')) {
        return;
    }
    document.getElementById('excluir-evento-regra-id').value = id;
    document.getElementById('form-excluir-evento-boletim').submit();
}

function desabilitarEventoLista(id, oculto) {
    const acao = Number(oculto) === 1
        ? 'Desabilitar este evento? Ele sai desta lista, de Notas da Coordenação e do detalhe do aluno.'
        : 'Habilitar este evento de novo nesta lista, em Notas da Coordenação e no detalhe do aluno?';
    if (!confirm(acao)) {
        return;
    }
    document.getElementById('desabilitar-lista-regra-id').value = id;
    document.getElementById('desabilitar-lista-oculto').value = Number(oculto) === 1 ? '1' : '0';
    document.getElementById('form-desabilitar-lista-avaliacoes').submit();
}

function alterarVisibilidadeEventoBoletim(id, visivel) {
    const acao = Number(visivel) === 1 ? 'disponibilizar para alunos e pais' : 'ocultar de alunos e pais';
    if (!confirm('Deseja ' + acao + ' este evento?')) {
        return;
    }
    document.getElementById('visibilidade-evento-regra-id').value = id;
    document.getElementById('visibilidade-evento-valor').value = Number(visivel) === 1 ? '1' : '0';
    document.getElementById('form-visibilidade-evento-boletim').submit();
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeFilterDrawer();
    }
});

(function pollGeracaoBoletim() {
    const jobIds = <?= json_encode($geracaoJobIds, JSON_UNESCAPED_UNICODE) ?>;
    if (!Array.isArray(jobIds) || jobIds.length === 0) {
        return;
    }
    const ids = jobIds.map(function (id) { return Number(id); }).filter(function (id) { return id > 0; });
    const url = <?= json_encode(URL . '/admin/boletim/geracao-status', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
        + '?ids=' + encodeURIComponent(ids.join(','));

    function aindaRodando(jobs) {
        if (!jobs || typeof jobs !== 'object') {
            return true;
        }
        return ids.some(function (id) {
            const st = jobs[String(id)] || jobs[id];
            if (!st) {
                return true;
            }
            return st.status === 'pending' || st.status === 'processing';
        });
    }

    function pctDoPasso(passo, feitos, total) {
        if (passo === 'gravando') return 90;
        if (passo === 'fichas') return 95;
        if (passo === 'boletim_oficial') return 98;
        if (total <= 0) return 0;
        return Math.max(0, Math.min(85, Math.round((feitos / total) * 85)));
    }

    function textoPasso(passo, feitos, total) {
        if (passo === 'gravando') return 'Gravando as notas no boletim…';
        if (passo === 'fichas') return 'Atualizando a ficha da vida escolar…';
        if (passo === 'boletim_oficial') return 'Notas prontas. Montando o boletim oficial…';
        if (total > 0) return 'Calculando as notas: ' + feitos + ' de ' + total + ' alunos';
        return 'Preparando o cálculo…';
    }

    function textoChip(passo, feitos, total) {
        if (passo === 'gravando') return 'Gravando notas';
        if (passo === 'fichas') return 'Atualizando fichas';
        if (passo === 'boletim_oficial') return 'Boletim oficial';
        if (total > 0) return feitos + ' de ' + total;
        return 'Preparando…';
    }

    function atualizarBarra(jobs) {
        let feitos = 0;
        let total = 0;
        let pct = 100;
        let passoBanner = 'calculando';
        ids.forEach(function (id) {
            const st = jobs[String(id)] || jobs[id];
            if (!st || (st.status !== 'pending' && st.status !== 'processing')) {
                return;
            }
            const f = Number(st.progresso_feitos || 0);
            const t = Number(st.progresso_total || 0);
            const passo = String(st.progresso_passo || 'calculando');
            const p = pctDoPasso(passo, f, t);
            if (p < pct) {
                pct = p;
                passoBanner = passo;
            }
            if (passo === 'calculando' && t > 0) {
                feitos += f;
                total += t;
            }
            const chip = document.querySelector('.js-geracao-chip[data-job-id="' + id + '"] .js-geracao-rotulo');
            if (chip) {
                chip.textContent = textoChip(passo, f, t);
            }
        });
        const rotulo = document.getElementById('boletim-geracao-rotulo');
        const pctEl = document.getElementById('boletim-geracao-pct');
        const barra = document.getElementById('boletim-geracao-barra');
        if (!rotulo || !pctEl || !barra) {
            return;
        }
        if (pct === 100 && total <= 0 && passoBanner === 'calculando') {
            rotulo.textContent = 'Preparando o cálculo…';
            pctEl.textContent = '0%';
            barra.style.width = '0%';
            return;
        }
        rotulo.textContent = textoPasso(passoBanner, feitos, total);
        pctEl.textContent = pct + '%';
        barra.style.width = pct + '%';
    }

    function tick() {
        fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (!data || !data.ok) {
                    setTimeout(tick, 4000);
                    return;
                }
                atualizarBarra(data.jobs || {});
                if (!aindaRodando(data.jobs)) {
                    window.location.reload();
                    return;
                }
                setTimeout(tick, 2000);
            })
            .catch(function () {
                setTimeout(tick, 4000);
            });
    }
    setTimeout(tick, 1500);
})();
</script>
