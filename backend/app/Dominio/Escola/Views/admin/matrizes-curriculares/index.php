<?php
$itens = $itens ?? [];
$cursos = $cursos ?? [];
$series = $series ?? [];
$filtros = $filtros ?? ['curso_id' => '', 'serie_id' => ''];
$status = (string) ($status ?? '');
$message = (string) ($message ?? '');
$csrf_token = $csrf_token ?? '';
$series_por_curso = $series_por_curso ?? [];
$componentes_disponiveis = $componentes_disponiveis ?? [];
$mostrar_ref_curricular = (bool) ($mostrar_ref_curricular ?? false);

$page_header_title = 'Matriz Curricular';
$page_header_subtitle = 'Defina o componente oficial de cada série. Desdobramentos somam a carga da área.';
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('/admin/matrizes-curriculares', 'Matriz Curricular');
$filtrosAtivos = 0;
if ((string) ($filtros['curso_id'] ?? '') !== '') {
    $filtrosAtivos++;
}
if ((string) ($filtros['serie_id'] ?? '') !== '') {
    $filtrosAtivos++;
}
?>
<div class="mb-6">
    <?php include __DIR__ . '/../../../../../Views/layouts/components/trilha.php'; ?>
    <div class="mt-4 flex justify-between items-center gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary text-white">
                <i class="fa-solid fa-sitemap text-lg" aria-hidden="true"></i>
            </span>
            <div class="min-w-0">
                <h2 class="text-xl font-bold text-gray-900"><?= htmlspecialchars($page_header_title) ?></h2>
                <p class="text-sm text-gray-500 mt-0.5"><?= htmlspecialchars($page_header_subtitle) ?></p>
            </div>
        </div>
        <div class="flex items-center justify-end gap-3 flex-wrap flex-shrink-0 ml-auto">
            <button type="button" data-csp-click="openFilterDrawer"
                    class="relative inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                <i class="fa-solid fa-filter mr-2 text-gray-500"></i>
                Filtros
                <?php if ($filtrosAtivos > 0): ?>
                    <span class="ml-2 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= $filtrosAtivos ?></span>
                <?php endif; ?>
            </button>
            <?php if (($user['perfil_admin'] ?? '') === 'dev'): ?>
            <?php
            $ui_btn_variant = 'complementar';
            $ui_btn_label = 'Log';
            $ui_btn_icon = 'fa-solid fa-clock-rotate-left';
            $ui_btn_onclick = 'abrirTrilhaMatrizes()';
            include \App\Core\ViewPaths::adminPartial('ui/btn.php');
            ?>
            <?php endif; ?>
            <button type="button" data-csp-click="openMatrizDrawer"
               class="btn-primary-custom inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
                <i class="fa-solid fa-plus mr-2"></i>
                Nova Matriz
            </button>
        </div>
    </div>
</div>
<?php

$flash_status = $status;
$flash_message = $message;
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<div id="matriz-confirmacao" class="hidden mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p id="matriz-confirmacao-texto" class="font-medium">Confirme a ação.</p>
        <div class="flex items-center gap-2">
            <button type="button" id="matriz-confirmacao-cancelar"
                    class="inline-flex items-center rounded-lg border border-amber-200 bg-white px-3 py-2 text-sm font-medium text-amber-900 hover:bg-amber-100">
                Cancelar
            </button>
            <button type="button" id="matriz-confirmacao-ok"
                    class="inline-flex items-center rounded-lg bg-amber-600 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-700">
                Confirmar
            </button>
        </div>
    </div>
</div>

<?php if (empty($itens)): ?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200 px-6 py-12 text-center text-gray-500">
    <i class="fa-solid fa-sitemap text-4xl text-gray-300 mb-4"></i>
    <?php if ($filtrosAtivos > 0): ?>
        <p>Nenhuma matriz curricular encontrada com esses filtros</p>
        <a href="<?= URL ?>/admin/matrizes-curriculares" class="inline-block mt-4 text-sm font-medium text-blue-600 hover:text-blue-800">Limpar filtros</a>
    <?php else: ?>
        <p>Nenhuma matriz curricular cadastrada</p>
        <button type="button" data-csp-click="openMatrizDrawer"
           class="btn-primary-custom mt-4 inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
            <i class="fa-solid fa-plus mr-2"></i>
            Cadastrar a primeira matriz
        </button>
    <?php endif; ?>
</div>
<?php else: ?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nome</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Código</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Curso</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Série / Turno</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($itens as $row): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= htmlspecialchars($row['nome']) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600"><?= htmlspecialchars($row['codigo']) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= htmlspecialchars($row['curso_nome']) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <?php
                        $turnoBruto = trim((string) ($row['turno'] ?? ''));
                        $turnoRotulos = [
                            'manha' => 'Manhã',
                            'tarde' => 'Tarde',
                            'noite' => 'Noite',
                            'integral' => 'Integral',
                            'todos' => 'Todos',
                        ];
                        $turnoTexto = $turnoRotulos[mb_strtolower($turnoBruto)] ?? $turnoBruto;
                        ?>
                        <div class="text-sm text-gray-900"><?= htmlspecialchars((string) $row['serie_nome']) ?></div>
                        <?php if ($turnoTexto !== ''): ?>
                        <div class="text-xs text-gray-500 mt-0.5"><?= htmlspecialchars($turnoTexto) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $row['ativo'] ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                            <?= $row['ativo'] ? 'Ativa' : 'Inativa' ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <?php ob_start(); ?>
                        <button type="button" data-csp-click="duplicarMatriz" data-csp-arg="<?= (int) $row['id'] ?>"
                           class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-copy text-gray-400 w-4 text-center"></i> Duplicar
                        </button>
                        <button type="button" data-csp-click="openMatrizDrawer" data-csp-arg="<?= (int) $row['id'] ?>"
                           class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-pen text-gray-400 w-4 text-center"></i> Editar
                        </button>
                        <div class="border-t border-gray-100 my-1"></div>
                        <button type="button" data-csp-click="excluirMatriz" data-csp-arg="<?= (int) $row['id'] ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                            <i class="fa-solid fa-trash-can text-red-400 w-4 text-center"></i> Excluir
                        </button>
                        <?php
                        $row_actions_dropdown_items = ob_get_clean();
                        $row_actions_dropdown_id = 'row-actions-matriz-' . (int) $row['id'];
                        include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php');
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div id="filterDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeFilterDrawer"></div>
<aside id="filterDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
        <div>
            <h3 class="text-lg font-semibold text-gray-900">Filtrar matrizes</h3>
            <p class="mt-0.5 text-xs text-gray-500">Curso e série.</p>
        </div>
        <button type="button" data-csp-click="closeFilterDrawer" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar filtros">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <form method="GET" action="<?= URL ?>/admin/matrizes-curriculares" class="flex flex-col flex-1 overflow-hidden">
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
            <div>
                <label for="filtro-curso" class="block text-sm font-medium text-gray-700 mb-1.5">Curso</label>
                <select id="filtro-curso" name="curso_id"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="">Todos</option>
                    <?php foreach ($cursos as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (string) $filtros['curso_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="filtro-serie" class="block text-sm font-medium text-gray-700 mb-1.5">Série</label>
                <select id="filtro-serie" name="serie_id"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="">Todas</option>
                    <?php foreach ($series as $s): ?>
                    <option value="<?= (int) $s['id'] ?>" <?= (string) $filtros['serie_id'] === (string) $s['id'] ? 'selected' : '' ?>><?= htmlspecialchars($s['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex gap-3 bg-gray-50">
            <a href="<?= URL ?>/admin/matrizes-curriculares" class="flex-1 inline-flex items-center justify-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">Limpar</a>
            <button type="submit" class="flex-1 px-4 py-2.5 bg-blue-600 text-white rounded-lg text-sm font-semibold hover:bg-blue-700 transition-colors">Aplicar filtros</button>
        </div>
    </form>
</aside>

<!-- Offcanvas: Cadastrar/Editar Matriz Curricular -->
<div id="matrizDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeMatrizDrawer"></div>
<aside id="matrizDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-3xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <h2 id="matrizDrawerTitle" class="text-xl font-bold text-gray-900">Nova Matriz</h2>
        <button type="button" data-csp-click="closeMatrizDrawer" class="text-gray-400 hover:text-gray-600 p-1">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>

    <form id="matriz-form" class="flex flex-col flex-1 overflow-hidden" data-mode="create">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <input type="hidden" id="mz_id" value="">

        <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-8">
            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Dados gerais</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <label for="mz_nome" class="block text-sm font-medium text-gray-700 mb-1">Nome da matriz <span class="text-red-500">*</span></label>
                        <input type="text" id="mz_nome" name="nome" required placeholder="Ex.: Ensino Fundamental - 6º Ano - 2026"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="mz_codigo" class="block text-sm font-medium text-gray-700 mb-1">Código <span class="text-red-500">*</span></label>
                        <input type="text" id="mz_codigo" name="codigo" required placeholder="Ex.: EF-6-2026"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="mz_curso_id" class="block text-sm font-medium text-gray-700 mb-1">Curso <span class="text-red-500">*</span></label>
                        <select id="mz_curso_id" name="curso_id" required data-csp-change="matrizAtualizarSeries"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione o curso</option>
                            <?php foreach ($cursos as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="mz_serie_id" class="block text-sm font-medium text-gray-700 mb-1">Série <span class="text-red-500">*</span></label>
                        <select id="mz_serie_id" name="serie_id" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione o curso primeiro</option>
                        </select>
                    </div>
                    <div>
                        <label for="mz_modalidade" class="block text-sm font-medium text-gray-700 mb-1">Modalidade</label>
                        <input type="text" id="mz_modalidade" name="modalidade" placeholder="Ex.: Regular"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="mz_turno" class="block text-sm font-medium text-gray-700 mb-1">Turno</label>
                        <input type="text" id="mz_turno" name="turno" placeholder="Ex.: Manhã, Todos"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="mz_ano_letivo" class="block text-sm font-medium text-gray-700 mb-1">Ano letivo</label>
                        <input type="number" id="mz_ano_letivo" name="ano_letivo" min="2000" max="2100"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="mz_duracao_padrao_aula_minutos" class="block text-sm font-medium text-gray-700 mb-1">Duração padrão da aula (min) <span class="text-red-500">*</span></label>
                        <input type="number" id="mz_duracao_padrao_aula_minutos" name="duracao_padrao_aula_minutos" min="1" required value="50"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="mz_dias_letivos_previstos" class="block text-sm font-medium text-gray-700 mb-1">Dias letivos previstos</label>
                        <input type="number" id="mz_dias_letivos_previstos" name="dias_letivos_previstos" min="0"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="mz_carga_horaria_anual_prevista" class="block text-sm font-medium text-gray-700 mb-1">Carga horária anual prevista (h)</label>
                        <input type="number" id="mz_carga_horaria_anual_prevista" name="carga_horaria_anual_prevista" min="0" step="0.5"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="mz_base_legal" class="block text-sm font-medium text-gray-700 mb-1">Base legal / referência</label>
                        <input type="text" id="mz_base_legal" name="base_legal" placeholder="Ex.: Resolução CNE/CEB nº..."
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div class="flex items-end pb-1">
                        <label class="flex items-center">
                            <input type="checkbox" id="mz_ativo" name="ativo" value="1" checked
                                   class="rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                            <span class="ml-2 text-sm text-gray-700">Matriz ativa</span>
                        </label>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="mz_observacoes" class="block text-sm font-medium text-gray-700 mb-1">Observações</label>
                        <textarea id="mz_observacoes" name="observacoes" rows="3"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500"></textarea>
                    </div>
                </div>
            </section>

            <section>
                <div class="flex items-center justify-between border-b border-gray-200 pb-2 mb-4">
                    <h3 class="text-lg font-semibold text-gray-900">Componentes Curriculares</h3>
                    <button type="button" data-csp-click="matrizAdicionarComponente"
                            class="inline-flex items-center px-3 py-1.5 rounded-lg border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">
                        <i class="fa-solid fa-plus mr-1.5"></i> Adicionar componente
                    </button>
                </div>
                <p class="text-sm text-gray-500 mb-4">Áreas oficiais (ex.: Língua Portuguesa) abrem desdobramentos abaixo — as aulas se editam nos filhos; a linha da área só mostra a soma. Componentes sem desdobramento ficam em uma linha só, com select.</p>
                <p id="matriz-aviso" class="hidden mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800"></p>

                <div class="overflow-x-auto mb-2">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Componente</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-24">Aulas/sem.</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-24">CH sem.</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-20">Obrig.</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider w-20">Ordem</th>
                                <th class="px-3 py-2 w-10"></th>
                            </tr>
                        </thead>
                        <tbody id="matriz-componentes-body"></tbody>
                        <tfoot>
                            <tr>
                                <td class="px-3 py-2 text-sm font-semibold text-gray-700 text-right" colspan="2">Total semanal:</td>
                                <td class="px-3 py-2 text-sm font-semibold text-gray-900" id="matriz-total-semanal">0h00</td>
                                <td colspan="3"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p id="matriz-componentes-vazio" class="text-sm text-gray-400 italic">Nenhum componente adicionado ainda.</p>

                <?php if ($mostrar_ref_curricular): ?>
                <div class="mt-6 border border-gray-200 rounded-xl p-4 bg-gray-50/60" id="matriz-ref-curricular-box">
                    <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
                        <div>
                            <h4 class="text-sm font-semibold text-gray-900">Referência curricular</h4>
                            <p class="text-xs text-gray-500 mt-0.5">Opcional. Vincular não torna a seleção de habilidades obrigatória.</p>
                        </div>
                        <button type="button" id="matriz-sugerir-vinculos"
                                class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50">
                            <i class="fa-solid fa-wand-magic-sparkles mr-1.5"></i> Sugerir vínculos
                        </button>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Base curricular padrão</label>
                            <select id="matriz-ref-base" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                                <option value="bncc">BNCC</option>
                                <option value="bncc-2018">BNCC 2018</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Ano/série ou faixa (escopo)</label>
                            <input type="text" id="matriz-ref-escopo" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm" placeholder="Ex.: 6º ano">
                        </div>
                    </div>
                    <div id="matriz-ref-sugestoes" class="mt-3 hidden rounded-lg border px-3 py-2 text-sm" role="status" aria-live="polite"></div>
                    <div id="matriz-ref-hidden-fields"></div>
                </div>
                <?php endif; ?>
            </section>
        </div>

        <div class="px-6 sm:px-8 py-5 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
            <button type="button" data-csp-click="closeMatrizDrawer"
                    class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                Cancelar
            </button>
            <button type="submit"
                    class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                <span id="mz-form-submit-label">Salvar</span>
            </button>
        </div>
    </form>
</aside>

<template id="matriz-componente-row-template">
    <tr class="matriz-componente-row">
        <td class="px-3 py-2 align-top">
            <select class="matriz-materia-select w-full px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-white" required>
                <option value="">Selecione…</option>
                <?php foreach ($componentes_disponiveis as $comp): ?>
                <option value="<?= (int) $comp['id'] ?>" data-rotulo="<?= !empty($comp['eh_rotulo']) ? '1' : '0' ?>">
                    <?= htmlspecialchars($comp['nome']) ?><?= !empty($comp['codigo']) ? ' (' . htmlspecialchars($comp['codigo']) . ')' : '' ?>
                </option>
                <?php endforeach; ?>
            </select>
        </td>
        <td class="px-3 py-2 align-top">
            <input type="number" class="matriz-aulas-semana w-full px-2 py-1.5 border border-gray-300 rounded-lg text-sm" min="1" value="1" required>
        </td>
        <td class="px-3 py-2 align-top text-sm text-gray-600 matriz-ch-semanal">—</td>
        <td class="px-3 py-2 align-top">
            <input type="checkbox" class="matriz-obrigatorio rounded border-gray-300 text-green-600" checked>
        </td>
        <td class="px-3 py-2 align-top">
            <input type="number" class="matriz-ordem w-full px-2 py-1.5 border border-gray-300 rounded-lg text-sm" min="1" value="1">
        </td>
        <td class="px-3 py-2 align-top">
            <button type="button" data-csp-click="matrizRemoverComponente" data-csp-pass="el" class="text-red-500 hover:text-red-700" aria-label="Remover">
                <i class="fa-solid fa-trash-can"></i>
            </button>
        </td>
    </tr>
</template>

<template id="matriz-grupo-header-template">
    <?php // Área oficial: mesmo select das demais linhas; aulas = soma (somente leitura). ?>
    <tr class="matriz-grupo-header bg-slate-50/80">
        <td class="px-3 py-2 align-middle">
            <div class="flex items-center gap-2 min-w-0">
                <select class="matriz-materia-select flex-1 min-w-0 px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-white" required>
                    <option value="">Selecione…</option>
                    <?php foreach ($componentes_disponiveis as $comp): ?>
                    <option value="<?= (int) $comp['id'] ?>" data-rotulo="<?= !empty($comp['eh_rotulo']) ? '1' : '0' ?>">
                        <?= htmlspecialchars($comp['nome']) ?><?= !empty($comp['codigo']) ? ' (' . htmlspecialchars($comp['codigo']) . ')' : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <span class="shrink-0 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold uppercase tracking-wide bg-slate-200 text-slate-700" title="Área oficial: a carga é a soma dos desdobramentos abaixo">Área</span>
            </div>
        </td>
        <td class="px-3 py-2 align-middle">
            <input type="number" class="matriz-grupo-aulas w-full px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-gray-50 text-gray-700" min="0" value="0" readonly tabindex="-1" title="Soma das aulas dos desdobramentos">
        </td>
        <td class="px-3 py-2 align-middle text-sm text-gray-600 matriz-grupo-ch">—</td>
        <td class="px-3 py-2 align-middle">
            <input type="checkbox" class="matriz-grupo-obrigatorio rounded border-gray-300 text-green-600" checked>
        </td>
        <td class="px-3 py-2 align-middle">
            <input type="number" class="matriz-grupo-ordem w-full px-2 py-1.5 border border-gray-300 rounded-lg text-sm" min="1" value="1">
        </td>
        <td class="px-3 py-2 align-middle">
            <button type="button" data-csp-click="matrizRemoverGrupo" data-csp-pass="el" class="text-red-500 hover:text-red-700" aria-label="Remover área">
                <i class="fa-solid fa-trash-can"></i>
            </button>
        </td>
    </tr>
</template>

<template id="matriz-filho-row-template">
    <tr class="matriz-componente-row matriz-filho-row bg-white">
        <td class="px-3 py-2 align-middle pl-6 border-l-4 border-slate-200">
            <input type="hidden" class="matriz-materia-select" value="">
            <span class="inline-flex items-center gap-1.5 text-sm text-gray-700">
                <span class="text-slate-400" aria-hidden="true">↳</span>
                <span class="matriz-filho-nome font-medium"></span>
            </span>
        </td>
        <td class="px-3 py-2 align-middle">
            <input type="number" class="matriz-aulas-semana w-full px-2 py-1.5 border border-gray-300 rounded-lg text-sm" min="0" value="1" required>
        </td>
        <td class="px-3 py-2 align-middle text-sm text-gray-600 matriz-ch-semanal">—</td>
        <td class="px-3 py-2 align-middle text-center text-xs text-gray-400">
            <input type="hidden" class="matriz-obrigatorio" value="1">
            <span title="Herdado da área">—</span>
        </td>
        <td class="px-3 py-2 align-middle text-center text-xs text-gray-400">
            <input type="hidden" class="matriz-ordem" value="1">
            <span title="Herdado da área">—</span>
        </td>
        <td class="px-3 py-2 align-middle"></td>
    </tr>
</template>

<script>
var MATRIZ_SERIES_POR_CURSO = <?= json_encode($series_por_curso, JSON_UNESCAPED_UNICODE) ?>;
var MATRIZ_FILHOS_POR_PAI = <?= json_encode($filhos_por_pai ?? [], JSON_UNESCAPED_UNICODE) ?>;
var MATRIZ_NOMES_OFICIAIS = <?= json_encode(
    array_column($componentes_disponiveis ?? [], 'nome', 'id'),
    JSON_UNESCAPED_UNICODE
) ?>;
var URL_BASE = <?= json_encode(URL, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
var matrizSerieAlvo = 0;

function matrizAtualizarSeries() {
    var cursoSelect = document.getElementById('mz_curso_id');
    var serieSelect = document.getElementById('mz_serie_id');
    if (!cursoSelect || !serieSelect) return;
    var selecionadaAtual = String(serieSelect.value || matrizSerieAlvo || '');
    var cursoId = cursoSelect.value;
    var seriesDoCurso = MATRIZ_SERIES_POR_CURSO[cursoId] || [];

    serieSelect.innerHTML = '<option value="">Selecione a série</option>';
    seriesDoCurso.forEach(function (s) {
        var opt = document.createElement('option');
        opt.value = s.id;
        opt.textContent = s.nome;
        if (selecionadaAtual !== '' && String(s.id) === selecionadaAtual) {
            opt.selected = true;
        }
        serieSelect.appendChild(opt);
    });
    matrizSerieAlvo = parseInt(serieSelect.value, 10) || 0;
}

function matrizFilhosDoPai(paiId) {
    return MATRIZ_FILHOS_POR_PAI[paiId] || MATRIZ_FILHOS_POR_PAI[String(paiId)] || [];
}

function matrizDistribuirAulasNosFilhos(filhos, totalAulas) {
    var n = filhos.length;
    if (!n) return [];
    var total = Math.max(0, parseInt(totalAulas, 10) || 0);
    if (total <= 0) {
        return filhos.map(function (filho) {
            return {
                materia_id: parseInt(filho.materia_id || filho.id, 10) || 0,
                aulas_semana: parseInt(filho.aulas_semana, 10) || 1,
                nome: filho.nome || filho.materia_nome || ''
            };
        });
    }
    var base = Math.floor(total / n);
    var resto = total - (base * n);
    return filhos.map(function (filho, i) {
        return {
            materia_id: parseInt(filho.materia_id || filho.id, 10) || 0,
            aulas_semana: base + (i < resto ? 1 : 0),
            nome: filho.nome || filho.materia_nome || ''
        };
    });
}

function matrizAdicionarComponente(dados) {
    if (dados && (dados.eh_rotulo || (dados.filhos && dados.filhos.length))) {
        matrizAdicionarGrupo(dados);
        return;
    }

    var template = document.getElementById('matriz-componente-row-template');
    var clone = template.content.cloneNode(true);
    var row = clone.querySelector('.matriz-componente-row');

    if (dados) {
        var select = row.querySelector('.matriz-materia-select');
        var materiaId = String(dados.materia_id || '');
        select.value = materiaId;
        // Se o id não está no catálogo (duplicata/legado), injeta opção temporária.
        if (materiaId && select.value !== materiaId) {
            var opt = document.createElement('option');
            opt.value = materiaId;
            opt.textContent = (dados.nome || ('Componente #' + materiaId)) + ' (na matriz)';
            select.appendChild(opt);
            select.value = materiaId;
        }
        row.querySelector('.matriz-aulas-semana').value = dados.aulas_semana;
        row.querySelector('.matriz-obrigatorio').checked = !!dados.obrigatorio;
        row.querySelector('.matriz-ordem').value = (parseInt(dados.ordem_boletim, 10) > 0) ? dados.ordem_boletim : 1;
        document.getElementById('matriz-componentes-body').appendChild(row);
        if (matrizFilhosDoPai(dados.materia_id).length) {
            matrizAoTrocarComponente(select, dados);
            return;
        }
        matrizRecalcularCargaHoraria();
        return;
    }

    document.getElementById('matriz-componentes-body').appendChild(row);
    matrizRecalcularCargaHoraria();
}

function matrizAvisar(texto) {
    var avisoMatriz = document.getElementById('matriz-aviso');
    if (!avisoMatriz) return;
    avisoMatriz.textContent = texto || '';
    avisoMatriz.classList.toggle('hidden', !texto);
}

var matrizConfirmacaoAcao = null;
function matrizPedirConfirmacao(texto, acao) {
    var box = document.getElementById('matriz-confirmacao');
    var textoEl = document.getElementById('matriz-confirmacao-texto');
    if (!box || !textoEl || typeof acao !== 'function') {
        if (typeof acao === 'function') acao();
        return;
    }
    matrizConfirmacaoAcao = acao;
    textoEl.textContent = texto || 'Confirme a ação.';
    box.classList.remove('hidden');
}
function matrizCancelarConfirmacao() {
    matrizConfirmacaoAcao = null;
    var box = document.getElementById('matriz-confirmacao');
    if (box) box.classList.add('hidden');
}
function matrizExecutarConfirmacao() {
    var acao = matrizConfirmacaoAcao;
    matrizCancelarConfirmacao();
    if (typeof acao === 'function') acao();
}

function matrizAdicionarGrupo(dados, inserirAntes) {
    var paiId = parseInt(dados.materia_id, 10) || 0;
    var catalogo = matrizFilhosDoPai(paiId);
    var filhosSalvos = Array.isArray(dados.filhos) ? dados.filhos : [];
    var filhos = catalogo.length ? catalogo : filhosSalvos;
    if (!paiId || !filhos.length) {
        var avisoMatriz = document.getElementById('matriz-aviso');
        if (avisoMatriz) {
            avisoMatriz.textContent = 'Essa área ainda não tem desdobramentos cadastrados. Cadastre os filhos em Componentes Curriculares.';
            avisoMatriz.classList.remove('hidden');
        }
        return;
    }

    var headerTpl = document.getElementById('matriz-grupo-header-template');
    var header = headerTpl.content.cloneNode(true).querySelector('.matriz-grupo-header');
    header.setAttribute('data-pai-id', String(paiId));
    var selGrupo = header.querySelector('.matriz-materia-select');
    if (selGrupo) {
        selGrupo.value = String(paiId);
        if (selGrupo.value !== String(paiId)) {
            var opt = document.createElement('option');
            opt.value = String(paiId);
            opt.textContent = (MATRIZ_NOMES_OFICIAIS[paiId] || MATRIZ_NOMES_OFICIAIS[String(paiId)] || dados.nome || ('Área #' + paiId)) + ' (na matriz)';
            selGrupo.appendChild(opt);
            selGrupo.value = String(paiId);
        }
    }
    header.querySelector('.matriz-grupo-obrigatorio').checked = dados.obrigatorio === undefined ? true : !!dados.obrigatorio && dados.obrigatorio !== '0';
    header.querySelector('.matriz-grupo-ordem').value = (parseInt(dados.ordem_boletim, 10) > 0) ? dados.ordem_boletim : 1;

    var body = document.getElementById('matriz-componentes-body');
    if (inserirAntes && inserirAntes.parentNode === body) {
        body.insertBefore(header, inserirAntes);
    } else {
        body.appendChild(header);
    }

    var aulasPorFilho = {};
    var temAulasSalvas = false;
    filhosSalvos.forEach(function (f) {
        var fid = String(f.materia_id || f.id || '');
        if (!fid) return;
        var aulas = parseInt(f.aulas_semana, 10);
        if (!isNaN(aulas) && aulas > 0) {
            aulasPorFilho[fid] = aulas;
            temAulasSalvas = true;
        }
    });

    // Pai gravado sem filhos (ex.: seed com LP agregada): reparte a carga oficial.
    if (!temAulasSalvas && parseInt(dados.aulas_semana, 10) > 0) {
        matrizDistribuirAulasNosFilhos(filhos, dados.aulas_semana).forEach(function (f) {
            aulasPorFilho[String(f.materia_id)] = f.aulas_semana;
        });
    }

    filhos.forEach(function (filho) {
        var fid = parseInt(filho.materia_id || filho.id, 10) || 0;
        if (!fid) return;
        var filhoTpl = document.getElementById('matriz-filho-row-template');
        var row = filhoTpl.content.cloneNode(true).querySelector('.matriz-filho-row');
        row.setAttribute('data-pai-id', String(paiId));
        row.querySelector('.matriz-materia-select').value = String(fid);
        row.querySelector('.matriz-filho-nome').textContent = filho.nome || filho.materia_nome || ('#' + fid);
        var aulas = aulasPorFilho[String(fid)];
        row.querySelector('.matriz-aulas-semana').value = (aulas !== undefined && aulas !== null) ? aulas : (filho.aulas_semana || 0);
        if (inserirAntes && inserirAntes.parentNode === body) {
            body.insertBefore(row, inserirAntes);
        } else {
            body.appendChild(row);
        }
    });

    matrizRecalcularCargaHoraria();
}

function matrizAoTrocarComponente(select, dadosOriginais) {
    var id = parseInt(select.value, 10) || 0;
    var row = select.closest('tr');
    if (!row) return;

    var isHeader = row.classList.contains('matriz-grupo-header');
    var oldPaiId = isHeader ? (row.getAttribute('data-pai-id') || '') : '';
    var filhos = matrizFilhosDoPai(id);

    // Mesmo componente já em modo área — só sincroniza data-pai-id.
    if (isHeader && oldPaiId && String(id) === String(oldPaiId) && filhos.length) {
        matrizRecalcularCargaHoraria();
        return;
    }

    var obrigatorio = true;
    var ordem = 1;
    var aulasNaLinha = 0;
    if (isHeader) {
        obrigatorio = row.querySelector('.matriz-grupo-obrigatorio')
            ? row.querySelector('.matriz-grupo-obrigatorio').checked
            : true;
        ordem = row.querySelector('.matriz-grupo-ordem')
            ? row.querySelector('.matriz-grupo-ordem').value
            : 0;
        var aulasEl = row.querySelector('.matriz-grupo-aulas');
        aulasNaLinha = aulasEl
            ? (parseInt(aulasEl.value != null ? aulasEl.value : aulasEl.textContent, 10) || 0)
            : 0;
    } else {
        obrigatorio = row.querySelector('.matriz-obrigatorio')
            ? row.querySelector('.matriz-obrigatorio').checked
            : true;
        ordem = row.querySelector('.matriz-ordem')
            ? row.querySelector('.matriz-ordem').value
            : 0;
        aulasNaLinha = row.querySelector('.matriz-aulas-semana')
            ? parseInt(row.querySelector('.matriz-aulas-semana').value, 10) || 0
            : 0;
    }

    if (!filhos.length) {
        if (!isHeader) {
            matrizRecalcularCargaHoraria();
            return;
        }
        // Área → componente simples: remove desdobramentos e recria a linha com select.
        var marker = document.createComment('matriz-pos');
        row.parentNode.insertBefore(marker, row);
        if (oldPaiId) {
            document.querySelectorAll('.matriz-filho-row[data-pai-id="' + oldPaiId + '"]').forEach(function (r) {
                r.remove();
            });
        }
        row.remove();
        var tpl = document.getElementById('matriz-componente-row-template');
        var nova = tpl.content.cloneNode(true).querySelector('.matriz-componente-row');
        var sel = nova.querySelector('.matriz-materia-select');
        sel.value = String(id);
        if (id && sel.value !== String(id)) {
            var opt = document.createElement('option');
            opt.value = String(id);
            opt.textContent = (MATRIZ_NOMES_OFICIAIS[id] || ('Componente #' + id)) + ' (na matriz)';
            sel.appendChild(opt);
            sel.value = String(id);
        }
        nova.querySelector('.matriz-aulas-semana').value = Math.max(1, aulasNaLinha || 1);
        nova.querySelector('.matriz-obrigatorio').checked = !!obrigatorio;
        nova.querySelector('.matriz-ordem').value = Math.max(1, parseInt(ordem, 10) || 1);
        marker.parentNode.insertBefore(nova, marker);
        marker.remove();
        matrizRecalcularCargaHoraria();
        return;
    }

    var dados = dadosOriginais || {
        materia_id: id,
        obrigatorio: obrigatorio,
        ordem_boletim: ordem,
        aulas_semana: aulasNaLinha,
        filhos: []
    };
    dados.materia_id = id;
    dados.eh_rotulo = true;
    if (dados.aulas_semana === undefined || dados.aulas_semana === null) {
        dados.aulas_semana = aulasNaLinha;
    }
    if (!dados.filhos || !dados.filhos.length) {
        dados.filhos = matrizDistribuirAulasNosFilhos(filhos, dados.aulas_semana);
    }

    var markerGrupo = document.createComment('matriz-pos');
    row.parentNode.insertBefore(markerGrupo, row);
    if (oldPaiId) {
        document.querySelectorAll('.matriz-filho-row[data-pai-id="' + oldPaiId + '"]').forEach(function (r) {
            r.remove();
        });
    }
    row.remove();
    matrizAdicionarGrupo(dados, markerGrupo);
    markerGrupo.remove();
}

function matrizRemoverComponente(botao) {
    botao.closest('.matriz-componente-row').remove();
    matrizRecalcularCargaHoraria();
}

function matrizRemoverGrupo(botao) {
    var header = botao.closest('.matriz-grupo-header');
    var paiId = header.getAttribute('data-pai-id');
    header.remove();
    document.querySelectorAll('.matriz-filho-row[data-pai-id="' + paiId + '"]').forEach(function (row) {
        row.remove();
    });
    matrizRecalcularCargaHoraria();
}

function matrizFormatarHoras(minutos) {
    var horas = Math.floor(minutos / 60);
    var mins = minutos % 60;
    return horas + 'h' + String(mins).padStart(2, '0');
}

function matrizRecalcularCargaHoraria() {
    var duracaoAula = parseInt(document.getElementById('mz_duracao_padrao_aula_minutos').value, 10) || 0;
    var totalMinutos = 0;
    var totalAulas = 0;

    // Linhas avulsas (não são desdobramento de área)
    document.querySelectorAll('.matriz-componente-row:not(.matriz-filho-row)').forEach(function (row) {
        var aulas = parseInt(row.querySelector('.matriz-aulas-semana').value, 10) || 0;
        var minutos = aulas * duracaoAula;
        totalMinutos += minutos;
        totalAulas += aulas;
        var cel = row.querySelector('.matriz-ch-semanal');
        if (cel) cel.textContent = matrizFormatarHoras(minutos);
    });

    // Áreas: soma das partes → CH da área; partes entram no total
    document.querySelectorAll('.matriz-grupo-header').forEach(function (header) {
        var paiId = header.getAttribute('data-pai-id');
        var aulas = 0;
        document.querySelectorAll('.matriz-filho-row[data-pai-id="' + paiId + '"]').forEach(function (row) {
            var aulasFilho = parseInt(row.querySelector('.matriz-aulas-semana').value, 10) || 0;
            aulas += aulasFilho;
            var minutosFilho = aulasFilho * duracaoAula;
            totalMinutos += minutosFilho;
            totalAulas += aulasFilho;
            var celFilho = row.querySelector('.matriz-ch-semanal');
            if (celFilho) celFilho.textContent = matrizFormatarHoras(minutosFilho);
        });
        var aulasCampo = header.querySelector('.matriz-grupo-aulas');
        if (aulasCampo) {
            if (aulasCampo.tagName === 'INPUT') aulasCampo.value = String(aulas);
            else aulasCampo.textContent = String(aulas);
        }
        var chGrupo = header.querySelector('.matriz-grupo-ch');
        if (chGrupo) chGrupo.textContent = matrizFormatarHoras(aulas * duracaoAula);
    });

    var totalEl = document.getElementById('matriz-total-semanal');
    if (totalEl) {
        totalEl.textContent = matrizFormatarHoras(totalMinutos);
        totalEl.setAttribute('data-aulas-total', String(totalAulas));
    }

    var vazio = document.getElementById('matriz-componentes-vazio');
    var qtd = document.querySelectorAll('.matriz-componente-row, .matriz-grupo-header').length;
    if (vazio) vazio.style.display = qtd === 0 ? '' : 'none';
}

(function matrizLigarRecalculoCarga() {
    function aoMudarAulas(ev) {
        var t = ev.target;
        if (!t) return;
        if (t.id === 'mz_duracao_padrao_aula_minutos' || (t.classList && t.classList.contains('matriz-aulas-semana'))) {
            matrizRecalcularCargaHoraria();
        }
    }
    document.addEventListener('input', aoMudarAulas, true);
    document.addEventListener('change', aoMudarAulas, true);
})();

function matrizLimparComponentes() {
    document.getElementById('matriz-componentes-body').innerHTML = '';
    matrizRecalcularCargaHoraria();
}

function openMatrizDrawer(id) {
    var form = document.getElementById('matriz-form');
    form.reset();
    matrizAvisar('');
    document.getElementById('mz_id').value = '';
    document.getElementById('mz_ativo').checked = true;
    document.getElementById('mz_duracao_padrao_aula_minutos').value = 50;
    matrizSerieAlvo = 0;
    matrizLimparComponentes();
    matrizAtualizarSeries();

    if (!id) {
        form.dataset.mode = 'create';
        document.getElementById('matrizDrawerTitle').textContent = 'Nova Matriz';
        document.getElementById('mz-form-submit-label').textContent = 'Salvar';
        showMatrizDrawer();
        return;
    }

    form.dataset.mode = 'edit';
    document.getElementById('matrizDrawerTitle').textContent = 'Editar Matriz';
    document.getElementById('mz-form-submit-label').textContent = 'Salvar Alterações';
    showMatrizDrawer();

    fetch('<?= URL ?>/admin/matrizes-curriculares/' + id + '/dados')
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.success) { matrizAvisar('Erro: ' + (data.error || '')); closeMatrizDrawer(); return; }
            var item = data.item;
            document.getElementById('mz_id').value = item.id;
            document.getElementById('mz_nome').value = item.nome;
            document.getElementById('mz_codigo').value = item.codigo;
            document.getElementById('mz_curso_id').value = item.curso_id;
            document.getElementById('mz_modalidade').value = item.modalidade || '';
            document.getElementById('mz_turno').value = item.turno || '';
            document.getElementById('mz_ano_letivo').value = item.ano_letivo || '';
            document.getElementById('mz_duracao_padrao_aula_minutos').value = item.duracao_padrao_aula_minutos || 50;
            document.getElementById('mz_dias_letivos_previstos').value = item.dias_letivos_previstos ?? '';
            document.getElementById('mz_carga_horaria_anual_prevista').value = item.carga_horaria_anual_prevista ?? '';
            document.getElementById('mz_base_legal').value = item.base_legal || '';
            document.getElementById('mz_observacoes').value = item.observacoes || '';
            document.getElementById('mz_ativo').checked = !!parseInt(item.ativo, 10);

            matrizSerieAlvo = parseInt(item.serie_id, 10) || 0;
            matrizAtualizarSeries();

            matrizLimparComponentes();
            (data.componentes || []).forEach(function (c) { matrizAdicionarComponente(c); });
        })
        .catch(function () { matrizAvisar('Erro de conexão.'); closeMatrizDrawer(); });
}

(function () {
    var cursoSelect = document.getElementById('mz_curso_id');
    if (!cursoSelect) return;
    cursoSelect.addEventListener('change', function () {
        matrizSerieAlvo = parseInt(document.getElementById('mz_serie_id').value, 10) || 0;
        matrizAtualizarSeries();
    });
})();

(function () {
    var body = document.getElementById('matriz-componentes-body');
    if (!body) return;
    body.addEventListener('change', function (ev) {
        var alvo = ev.target;
        if (!alvo || !alvo.classList || !alvo.classList.contains('matriz-materia-select')) return;
        if (alvo.tagName !== 'SELECT') return;
        matrizAoTrocarComponente(alvo);
    });
})();

function showMatrizDrawer() {
    document.getElementById('matrizDrawerBackdrop').classList.remove('hidden');
    var drawer = document.getElementById('matrizDrawer');
    drawer.setAttribute('aria-hidden', 'false');
    requestAnimationFrame(function () { drawer.classList.remove('translate-x-full'); });
}

function closeMatrizDrawer() {
    var drawer = document.getElementById('matrizDrawer');
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    setTimeout(function () { document.getElementById('matrizDrawerBackdrop').classList.add('hidden'); }, 300);
}

document.getElementById('matriz-form').addEventListener('submit', function (e) {
    e.preventDefault();

    document.querySelectorAll('.matriz-grupo-header').forEach(function (header) {
        var paiId = header.getAttribute('data-pai-id');
        var obrig = header.querySelector('.matriz-grupo-obrigatorio').checked ? '1' : '';
        var ordem = header.querySelector('.matriz-grupo-ordem').value || '0';
        document.querySelectorAll('.matriz-filho-row[data-pai-id="' + paiId + '"]').forEach(function (row) {
            var obr = row.querySelector('.matriz-obrigatorio');
            var ord = row.querySelector('.matriz-ordem');
            if (obr) obr.value = obrig;
            if (ord) ord.value = ordem;
        });
    });

    // Atribui os names dinâmicos das linhas de componente só na hora de enviar.
    document.querySelectorAll('.matriz-componente-row').forEach(function (row, index) {
        row.querySelectorAll('select, input').forEach(function (field) {
            field.removeAttribute('name');
            if (field.classList.contains('matriz-materia-select')) field.name = 'componentes[' + index + '][materia_id]';
            else if (field.classList.contains('matriz-aulas-semana')) field.name = 'componentes[' + index + '][aulas_semana]';
            else if (field.classList.contains('matriz-obrigatorio')) field.name = 'componentes[' + index + '][obrigatorio]';
            else if (field.classList.contains('matriz-ordem')) field.name = 'componentes[' + index + '][ordem_boletim]';
        });
        var hiddenAnteriores = row.querySelectorAll('input[type="hidden"][data-ordem-historico]');
        hiddenAnteriores.forEach(function (h) { h.remove(); });
        var ordemInput = row.querySelector('.matriz-ordem');
        if (ordemInput) {
            // Espelha a mesma ordem no histórico — MVP não expõe os dois campos separadamente.
            var hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.setAttribute('data-ordem-historico', '1');
            hidden.name = 'componentes[' + index + '][ordem_historico]';
            hidden.value = ordemInput.value;
            row.appendChild(hidden);
        }
    });

    // Referências curriculares (gate matriz_curricular): aplica base padrão a cada componente.
    var refBox = document.getElementById('matriz-ref-hidden-fields');
    if (refBox) {
        refBox.innerHTML = '';
        var base = (document.getElementById('matriz-ref-base') || {}).value || '';
        var escopo = (document.getElementById('matriz-ref-escopo') || {}).value || '';
        if (base) {
            document.querySelectorAll('.matriz-componente-row .matriz-materia-select').forEach(function (sel) {
                var mid = sel.value;
                if (!mid) return;
                var h1 = document.createElement('input');
                h1.type = 'hidden';
                h1.name = 'refs[' + mid + '][0][referencia_chave]';
                h1.value = base;
                refBox.appendChild(h1);
                if (escopo) {
                    var h2 = document.createElement('input');
                    h2.type = 'hidden';
                    h2.name = 'refs[' + mid + '][0][escopo_ano]';
                    h2.value = escopo;
                    refBox.appendChild(h2);
                }
            });
        }
    }

    var mode = this.dataset.mode;
    var id = document.getElementById('mz_id').value;
    var url = mode === 'create' ? '<?= URL ?>/admin/matrizes-curriculares' : '<?= URL ?>/admin/matrizes-curriculares/' + id + '/update';
    fetch(url, { method: 'POST', body: new FormData(this) })
        .then(function (r) { return r.json(); })
        .then(function (result) {
            if (result.success) { window.location.reload(); }
            else { matrizAvisar('Erro: ' + result.error); }
        })
        .catch(function () { matrizAvisar('Erro de conexão. Tente novamente.'); });
});

(function () {
    var btn = document.getElementById('matriz-sugerir-vinculos');
    if (!btn) return;

    function mostrarSugestao(tipo, texto) {
        var out = document.getElementById('matriz-ref-sugestoes');
        if (!out) {
            matrizAvisar(texto);
            return;
        }
        out.classList.remove('hidden', 'border-red-200', 'bg-red-50', 'text-red-800', 'border-amber-200', 'bg-amber-50', 'text-amber-800', 'border-green-200', 'bg-green-50', 'text-green-800', 'border-gray-200', 'bg-gray-50', 'text-gray-700');
        if (tipo === 'erro') {
            out.classList.add('border-red-200', 'bg-red-50', 'text-red-800');
        } else if (tipo === 'aviso') {
            out.classList.add('border-amber-200', 'bg-amber-50', 'text-amber-800');
        } else if (tipo === 'ok') {
            out.classList.add('border-green-200', 'bg-green-50', 'text-green-800');
        } else {
            out.classList.add('border-gray-200', 'bg-gray-50', 'text-gray-700');
        }
        out.textContent = texto;
        try { out.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } catch (e) {}
    }

    function limparNomeOpcao(txt) {
        return String(txt || '')
            .replace(/\s*—\s*área oficial.*/i, '')
            .replace(/\s*\([^)]*\)\s*$/, '')
            .trim();
    }

    function pegarComponenteAlvo() {
        var selects = Array.prototype.slice.call(document.querySelectorAll(
            '.matriz-componente-row .matriz-materia-select, .matriz-filho-row .matriz-materia-select'
        ));
        for (var i = 0; i < selects.length; i++) {
            var sel = selects[i];
            if (!sel.value) continue;
            var opt = sel.options[sel.selectedIndex];
            return {
                id: sel.value,
                nome: limparNomeOpcao(opt ? opt.text : '')
            };
        }
        return null;
    }

    btn.addEventListener('click', function (ev) {
        ev.preventDefault();
        ev.stopPropagation();

        var escopoEl = document.getElementById('matriz-ref-escopo');
        if (escopoEl && !String(escopoEl.value || '').trim()) {
            var serieSel = document.getElementById('mz_serie_id');
            if (serieSel && serieSel.selectedIndex > 0) {
                escopoEl.value = limparNomeOpcao(serieSel.options[serieSel.selectedIndex].text);
            }
        }

        var alvo = pegarComponenteAlvo();
        if (!alvo) {
            mostrarSugestao('aviso', 'Selecione ao menos um componente na tabela acima antes de sugerir vínculos.');
            return;
        }

        var csrfInput = document.querySelector('#matriz-form input[name="_token"], #matriz-form input[name="csrf_token"]');
        var csrf = csrfInput ? csrfInput.value : <?= json_encode((string) ($csrf_token ?? '')) ?>;

        var labelOriginal = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-1.5"></i> Sugerindo…';
        mostrarSugestao('info', 'Consultando sugestões para “' + alvo.nome + '”…');

        var fd = new FormData();
        fd.append('csrf_token', csrf || '');
        if (csrfInput && csrfInput.name === '_token') {
            fd.append('_token', csrf || '');
        }
        fd.append('materia_id', alvo.id || '0');
        fd.append('materia_nome', alvo.nome || '');
        fd.append('ano', (escopoEl && escopoEl.value) ? escopoEl.value : '');

        fetch('<?= URL ?>/admin/bncc/sugerir-vinculos', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(function (r) {
                return r.json().then(function (data) {
                    return { ok: r.ok, status: r.status, data: data };
                });
            })
            .then(function (res) {
                var data = res.data || {};
                if (!res.ok || data.error) {
                    mostrarSugestao('erro', data.error || data.aviso || ('Falha ao sugerir (HTTP ' + res.status + ').'));
                    return;
                }
                if (data.aviso) {
                    mostrarSugestao('aviso', data.aviso);
                    return;
                }
                var sug = data.sugestoes || [];
                if (!sug.length) {
                    mostrarSugestao('aviso', 'Nenhuma sugestão para “' + alvo.nome + '”. Confirme a base BNCC e salve mesmo assim, se quiser.');
                    return;
                }
                var s0 = sug[0] || {};
                var base = document.getElementById('matriz-ref-base');
                if (base && s0.referencia_chave) {
                    var ref = String(s0.referencia_chave);
                    if ([].some.call(base.options, function (o) { return o.value === ref; })) {
                        base.value = ref;
                    } else if (ref.indexOf('bncc') === 0) {
                        base.value = 'bncc';
                    }
                }
                var msg = 'Sugestão: ' + (s0.componente || alvo.nome)
                    + ' → ' + (s0.referencia_chave || 'bncc')
                    + (s0.qtd_habilidades ? (' (' + s0.qtd_habilidades + ' habilidades no catálogo)') : '')
                    + '. Revise o escopo e clique em Salvar para confirmar.';
                mostrarSugestao('ok', msg);
            })
            .catch(function () {
                mostrarSugestao('erro', 'Falha de conexão ao sugerir vínculos. Recarregue a página e tente de novo.');
            })
            .finally(function () {
                btn.disabled = false;
                btn.innerHTML = labelOriginal;
            });
    });
})();

function openFilterDrawer() {
    document.getElementById('filterDrawerBackdrop').classList.remove('hidden');
    var drawer = document.getElementById('filterDrawer');
    drawer.classList.remove('translate-x-full');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}
function closeFilterDrawer() {
    document.getElementById('filterDrawerBackdrop').classList.add('hidden');
    var drawer = document.getElementById('filterDrawer');
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
}

document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') {
        return;
    }
    var filtro = document.getElementById('filterDrawer');
    if (filtro && !filtro.classList.contains('translate-x-full')) {
        closeFilterDrawer();
        return;
    }
    closeMatrizDrawer();
});
</script>

<script>
function excluirMatriz(id) {
    matrizPedirConfirmacao('Excluir esta matriz curricular? Esta ação não pode ser desfeita.', function () {
        const formData = new FormData();
        formData.append('_token', <?= json_encode($csrf_token) ?>);
        fetch(URL_BASE + '/admin/matrizes-curriculares/' + id + '/delete', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((r) => r.json())
            .then((data) => {
                if (data.success) {
                    location.reload();
                } else {
                    matrizAvisar('Erro ao excluir: ' + (data.error || 'tente novamente'));
                }
            })
            .catch(() => matrizAvisar('Erro de conexão'));
    });
}

function duplicarMatriz(id) {
    matrizPedirConfirmacao('Duplicar esta matriz curricular? Uma nova cópia será criada com os mesmos componentes.', function () {
        const formData = new FormData();
        formData.append('_token', <?= json_encode($csrf_token) ?>);
        fetch('<?= URL ?>/admin/matrizes-curriculares/' + id + '/duplicar', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        })
            .then(async (response) => {
                if (response.status === 404) {
                    matrizAvisar('A interface de duplicação está pronta, mas a rota ainda não está disponível nesta instalação.');
                    return null;
                }
                const data = await response.json();
                if (data && data.success) {
                    location.reload();
                    return null;
                }
                matrizAvisar('Erro ao duplicar: ' + ((data && data.error) || 'tente novamente'));
                return null;
            })
            .catch(() => matrizAvisar('Erro de conexão ao duplicar a matriz.'));
    });
}

document.getElementById('matriz-confirmacao-cancelar').addEventListener('click', matrizCancelarConfirmacao);
document.getElementById('matriz-confirmacao-ok').addEventListener('click', matrizExecutarConfirmacao);
</script>
<?php if (($user['perfil_admin'] ?? '') === 'dev'): ?>
<?php
$trilha_log_id = 'trilhaMatrizes';
$trilha_log_titulo = 'Log da matriz curricular';
$trilha_log_url = URL . '/admin/matrizes-curriculares/logs';
$trilha_log_vazio = 'Nenhum cadastro, alteração ou exclusão de matriz curricular registrado.';
include \App\Core\ViewPaths::adminPartial('ui/trilha_log.php');
?>
<?php endif; ?>
