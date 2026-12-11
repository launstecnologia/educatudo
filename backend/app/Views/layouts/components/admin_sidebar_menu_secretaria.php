<?php
/** Menu lateral reduzido: perfil Secretaria (@see AdminSecretariaAccess) */
if (!class_exists('AdminSecretariaAccess')) {
}
$urlBase = defined('URL') ? rtrim((string) URL, '/') : '';
$cur = $current_page ?? '';
$curMovimentacao = in_array($cur, ['students_remanejamento', 'students_transferencia_escolar'], true);
$secCan = static function (array $keys) use ($adminPermissionsSidebar): bool {
    foreach ($keys as $k) {
        if (!empty($adminPermissionsSidebar[$k]['visualizar'])) {
            return true;
        }
    }
    return false;
};
$linkCls = static function (bool $ativo): string {
    return 'flex items-center px-4 py-2 ' . ($ativo
        ? 'text-white bg-white/20'
        : 'text-purple-100 hover:bg-white/20 hover:text-white') . ' rounded-lg transition-all duration-200';
};
$modOn = is_callable($modOn ?? null) ? $modOn : static function (string $key): bool {
    return !class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled($key);
};
$academicoOpen = in_array($cur, [
    'academico', 'students', 'ano_letivo', 'calendario_letivo', 'componentes-curriculares',
    'agrupamentos-componentes', 'curso', 'cursos-series', 'grade_horaria', 'educasync', 'matriz-curricular',
    'teachers', 'salas', 'serie', 'turmas', 'tipos_avaliacao', 'boletins', 'boletim_guia', 'boletim_config', 'boletim-layout', 'reports_boletim_coordenacao',
    'grupos-regras-notas', 'quadros-notas', 'regras-academicas', 'recuperacao', 'implantar-academico',
    'provas', 'provas_blocos', 'eventos-avaliativos', 'boletim-26-colag',
], true);
$rotinaOpen = in_array($cur, [
    'rotina', 'exercises',
    'diario_classe', 'faltas', 'presenca', 'frequencia',
    'ocorrencias',
], true);
$avaliacoesOpen = $rotinaOpen;
$pedagogicoOpen = in_array($cur, [
    'pedagogico',
    'journeys', 'journeys_relatorio', 'essays_teacher', 'essays_teacher_report',
    'relatorios',
], true);
$fechamentoOpen = in_array($cur, [
    'fechamento', 'homologacoes', 'documentos-periodo', 'resultados-finais', 'apoio-digitacao',
    'conselho_classe',
], true);
$secretariaNavOpen = in_array($cur, [
    'gestao_escolar', 'secretaria', 'censo_escolar', 'modelos_documentos',
    'vida_escolar', 'vida_escolar_oficios', 'almoxarifado', 'patrimonio', 'paineis_documentos',
    'carteirinha', 'relatorio_completo',
], true) || $curMovimentacao;
$paineisOpen = in_array($cur, [
    'paineis', 'dashboard', 'saude_academica', 'relatorios', 'paineis_documentos',
], true);
$gestaoOpen = $secretariaNavOpen;
?>
<?php if ($secCan(['dashboard'])): ?>
<a href="<?= $urlBase ?>/admin/dashboard" class="flex items-center px-4 py-3 <?= $cur === 'dashboard' ? 'text-white bg-white/20' : 'text-purple-100 hover:bg-white/20 hover:text-white' ?> rounded-xl transition-all duration-200">
    <i class="fa-solid fa-gauge-high w-5 h-5 mr-3 flex-shrink-0"></i>
    <span class="sidebar-text">Dashboard</span>
</a>
<?php endif; ?>
<?php if ($secCan(['alunos', 'ano_letivo', 'curso', 'series', 'matriz_curricular', 'regras_academicas', 'agrupamentos_componentes', 'turmas', 'salas', 'professores', 'grade_horaria', 'materias', 'grupos_regras_notas', 'configuracao_boletim', 'provas_online'])): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cur === 'academico' ? 'bg-white/20' : '' ?>">
        <a href="<?= $urlBase ?>/admin/academico" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-solid fa-book-open w-5 h-5 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text">Acadêmico</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="sec-academico" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="sec-academico-arrow" class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="sec-academico-submenu" class="<?= $academicoOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php $menu_subcab_titulo = 'Estrutura'; $menu_subcab_ordenar = true; $menu_subcab_id = 'estrutura'; $menu_subcab_aberto = !empty($estruturaNestedOpen); require __DIR__ . '/admin_sidebar_subcabecalho.php'; ?>
        <div id="estrutura-nested" class="<?= !empty($estruturaNestedOpen) ? '' : 'hidden' ?>">
        <div class="sidebar-sublista">
        <?php if ($secCan(['ano_letivo'])): ?>
        <a href="<?= $urlBase ?>/admin/ano-letivo" class="<?= $linkCls($cur === 'ano_letivo') ?>">
            <i class="fa-regular fa-calendar w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Ano Letivo</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['curso']) || $secCan(['series'])): ?>
        <a href="<?= $urlBase ?>/admin/cursos-series" class="<?= $linkCls(in_array($cur, ['curso', 'serie', 'cursos-series'], true)) ?>">
            <i class="fa-solid fa-graduation-cap w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Cursos e Séries</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['materias']) && $modOn('componentes_curriculares')): ?>
        <a href="<?= $urlBase ?>/admin/componentes-curriculares" class="<?= $linkCls($cur === 'componentes-curriculares') ?>">
            <i class="fa-solid fa-book w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Componentes Curriculares</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['matriz_curricular']) && $modOn('matriz_curricular')): ?>
        <a href="<?= $urlBase ?>/admin/matrizes-curriculares" class="<?= $linkCls($cur === 'matriz-curricular') ?>">
            <i class="fa-solid fa-sitemap w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Matriz Curricular</span>
        </a>
        <?php endif; ?>
        </div>
        </div>
        <?php $menu_subcab_titulo = 'Pessoas e turmas'; $menu_subcab_periodo = ''; $menu_subcab_ordenar = true; $menu_subcab_id = 'pessoas-turmas'; $menu_subcab_aberto = !empty($pessoasNestedOpen); require __DIR__ . '/admin_sidebar_subcabecalho.php'; ?>
        <div id="pessoas-turmas-nested" class="<?= !empty($pessoasNestedOpen) ? '' : 'hidden' ?>">
        <div class="sidebar-sublista">
        <?php if ($secCan(['professores'])): ?>
        <a href="<?= $urlBase ?>/admin/teachers" class="<?= $linkCls($cur === 'teachers') ?>">
            <i class="fa-solid fa-chalkboard-user w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Professores</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['salas']) && $modOn('salas') && \App\Core\AdminSecretariaAccess::requestPathIsAllowed('/admin/salas')): ?>
        <a href="<?= $urlBase ?>/admin/salas" class="<?= $linkCls($cur === 'salas') ?>">
            <i class="fa-solid fa-door-open w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Salas / Ambientes</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['turmas'])): ?>
        <a href="<?= $urlBase ?>/admin/turmas" class="<?= $linkCls($cur === 'turmas') ?>">
            <i class="fa-solid fa-school w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Turmas</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['alunos'])): ?>
        <a href="<?= $urlBase ?>/admin/students" class="<?= $linkCls($cur === 'students') ?>">
            <i class="fa-solid fa-user-graduate w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Alunos</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['grade_horaria']) && $modOn('grade_horaria')): ?>
        <a href="<?= $urlBase ?>/admin/grade-horaria" class="<?= $linkCls($cur === 'grade_horaria') ?>">
            <i class="fa-regular fa-calendar-days w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Grade Horária</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['educasync']) && $modOn('educasync')): ?>
        <a href="<?= $urlBase ?>/admin/educasync" class="<?= $linkCls($cur === 'educasync') ?>">
            <i class="fa-solid fa-wand-magic-sparkles w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">EducaSync</span>
        </a>
        <?php endif; ?>
        </div>
        </div>
        <?php $menu_subcab_titulo = 'Como a escola avalia'; $menu_subcab_periodo = ''; $menu_subcab_ordenar = true; $menu_subcab_id = 'como-avalia'; $menu_subcab_aberto = !empty($avaliaNestedOpen); require __DIR__ . '/admin_sidebar_subcabecalho.php'; ?>
        <div id="como-avalia-nested" class="<?= !empty($avaliaNestedOpen) ? '' : 'hidden' ?>">
        <div class="sidebar-sublista">
        <?php
        $modeloEventoAvaliativo = class_exists('LayoutHelper') && \App\Core\LayoutHelper::isModuleEnabled('eventos_avaliativos');
        $provasMenuOn = !class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('professor_provas');
        ?>
        <?php if ($secCan(['regras_academicas']) && $modOn('regras_academicas')): ?>
        <a href="<?= $urlBase ?>/admin/regras-academicas" class="<?= $linkCls($cur === 'regras-academicas') ?>">
            <i class="fa-solid fa-scale-balanced w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Regras de Aprovação</span>
        </a>
        <?php endif; ?>
        <?php if ($modeloEventoAvaliativo && $secCan(['provas_online']) && $provasMenuOn): ?>
        <a href="<?= $urlBase ?>/admin/eventos-avaliativos" class="<?= $linkCls($cur === 'eventos-avaliativos') ?>">
            <i class="fa-solid fa-clipboard-list w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Eventos Avaliativos</span>
        </a>
        <?php endif; ?>
        <?php if (\App\Core\FeatureGate::isModuleEnabled('leitor_gabarito')): ?>
        <a href="<?= $urlBase ?>/admin/leitor-gabarito" class="<?= $linkCls($cur === 'leitor_gabarito') ?>">
            <i class="fa-solid fa-qrcode w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Leitor de gabarito</span>
        </a>
        <?php endif; ?>
        <?php if (!$modeloEventoAvaliativo && $secCan(['provas_online']) && $provasMenuOn): ?>
        <a href="<?= $urlBase ?>/admin/provas/tipos-avaliacao" class="<?= $linkCls($cur === 'tipos_avaliacao') ?>">
            <i class="fa-solid fa-tags w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Tipos de Nota</span>
        </a>
        <?php endif; ?>
        <?php if (!$modeloEventoAvaliativo && $secCan(['grupos_regras_notas']) && $modOn('grupos_regras_notas')): ?>
        <a href="<?= $urlBase ?>/admin/quadros-notas" class="<?= $linkCls(in_array($cur, ['grupos-regras-notas', 'quadros-notas'], true)) ?>">
            <i class="fa-solid fa-layer-group w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Quadro de Notas</span>
        </a>
        <?php endif; ?>
        <?php if (!$modeloEventoAvaliativo && $secCan(['provas_online']) && $provasMenuOn): ?>
        <a href="<?= $urlBase ?>/admin/provas" class="<?= $linkCls($cur === 'provas' || $cur === 'provas_blocos') ?>">
            <i class="fa-regular fa-clipboard w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Lançamento de Notas</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['configuracao_boletim']) && $modOn('boletim')): ?>
        <?php if ($modeloEventoAvaliativo): ?>
        <a href="<?= $urlBase ?>/admin/boletins" class="<?= $linkCls(in_array($cur, ['boletins', 'boletim_config', 'boletim_guia'], true)) ?>">
            <i class="fa-solid fa-table-cells w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Demonstrativo de notas</span>
        </a>
        <a href="<?= $urlBase ?>/admin/eventos-avaliativos/boletim" class="<?= $linkCls($cur === 'boletim-layout') ?>">
            <i class="fa-solid fa-file-circle-check w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Boletim</span>
        </a>
        <a href="<?= $urlBase ?>/admin/reports/boletim-coordenacao?fonte=vida_escolar" class="<?= $linkCls($cur === 'reports_boletim_coordenacao') ?>">
            <i class="fa-solid fa-chart-column w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Relatórios</span>
        </a>
        <?php else: ?>
        <a href="<?= $urlBase ?>/admin/boletins" class="<?= $linkCls(in_array($cur, ['boletins', 'boletim_config', 'boletim_guia', 'reports_boletim_coordenacao'], true)) ?>">
            <i class="fa-solid fa-file-circle-check w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Boletins</span>
        </a>
        <?php if (\App\Modulos\BoletimColag\Services\BoletimColagModelo::ativo()): ?>
        <a href="<?= $urlBase ?>/admin/boletim-colag" class="<?= $linkCls($cur === 'boletim-colag') ?>">
            <i class="fa-solid fa-folder-open w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Boletim Colag</span>
        </a>
        <?php endif; ?>
        <?php endif; ?>
        <?php endif; ?>
        <?php if (defined('TENANT_SLUG') && strtolower((string) TENANT_SLUG) === 'colag'): ?>
        <a href="<?= $urlBase ?>/admin/boletim-26-colag" class="<?= $linkCls($cur === 'boletim-26-colag') ?>">
            <i class="fa-solid fa-table w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Boletim - colag</span>
        </a>
        <?php endif; ?>
        </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php if (!$secCan(['alunos', 'ano_letivo', 'curso', 'series', 'matriz_curricular', 'regras_academicas', 'agrupamentos_componentes', 'turmas', 'salas', 'professores', 'grade_horaria', 'materias', 'grupos_regras_notas', 'configuracao_boletim', 'provas_online']) && defined('TENANT_SLUG') && strtolower((string) TENANT_SLUG) === 'colag'): ?>
<a href="<?= $urlBase ?>/admin/boletim-26-colag" class="flex items-center px-4 py-3 <?= $cur === 'boletim-26-colag' ? 'text-white bg-white/20' : 'text-purple-100 hover:bg-white/20 hover:text-white' ?> rounded-xl transition-all duration-200">
    <i class="fa-solid fa-table w-5 h-5 mr-3 flex-shrink-0"></i>
    <span class="sidebar-text">Boletim - colag</span>
</a>
<?php endif; ?>

<?php if ($secCan(['diario_classe', 'faltas', 'presenca', 'ocorrencias'])): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cur === 'rotina' ? 'bg-white/20' : '' ?>">
        <a href="<?= $urlBase ?>/admin/rotina" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-regular fa-clipboard w-5 h-5 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text">Rotina</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="sec-rotina" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="sec-rotina-arrow" class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="sec-rotina-submenu" class="<?= $rotinaOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php $menu_subcab_titulo = 'O dia a dia'; $menu_subcab_periodo = ''; $menu_subcab_ordenar = true; require __DIR__ . '/admin_sidebar_subcabecalho.php'; ?>
        <div class="sidebar-sublista">
        <?php if ($secCan(['diario_classe']) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('diario_classe'))): ?>
        <a href="<?= $urlBase ?>/admin/diario" class="<?= $linkCls($cur === 'diario_classe') ?>">
            <i class="fa-regular fa-address-book w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Diário de Classe</span>
        </a>
        <?php endif; ?>
        <?php if (($secCan(['faltas']) && $modOn('faltas')) || ($secCan(['presenca']) && $modOn('presenca'))): ?>
        <a href="<?= $urlBase ?>/admin/frequencia" class="<?= $linkCls(in_array($cur, ['frequencia', 'faltas', 'presenca'], true)) ?>">
            <i class="fa-solid fa-user-check w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Frequência</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['ocorrencias']) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('ocorrencias'))): ?>
        <a href="<?= $urlBase ?>/admin/ocorrencias" class="<?= $linkCls($cur === 'ocorrencias') ?>">
            <i class="fa-regular fa-clock w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Ocorrências</span>
        </a>
        <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$secRedacaoVisivel = $secCan(['redacao_professor']) && $modOn('redacao_configuravel');
$secJornadasVisivel = $secCan(['jornadas_aluno']) && \App\Core\FeatureGate::isModuleEnabled('jornadas');
$secRelatoriosVisivel = $secCan(['relatorios_gerais']) && $modOn('jornadas');
$secRelatorioCompleto = $secCan(['relatorios_gerais']);
?>
<?php if ($secRedacaoVisivel || $secJornadasVisivel || $secRelatoriosVisivel): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cur === 'pedagogico' ? 'bg-white/20' : '' ?>">
        <a href="<?= $urlBase ?>/admin/pedagogico" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-regular fa-id-card w-5 h-5 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text">Pedagógico</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="sec-pedagogico" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="sec-pedagogico-arrow" class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="sec-pedagogico-submenu" class="<?= $pedagogicoOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php require_once __DIR__ . '/../../../Core/LayoutHelper.php'; require_once __DIR__ . '/../../../Core/FeatureGate.php'; ?>
        <?php if ($secCan(['redacao_professor']) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('redacao_configuravel'))): ?>
        <a href="<?= $urlBase ?>/admin/redacao-professor" class="<?= $linkCls(in_array($cur, ['essays_teacher', 'essays_teacher_report'], true)) ?>">
            <i class="fa-solid fa-pen-to-square w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Jornada da Redação</span>
        </a>
        <?php endif; ?>
        <?php if (\App\Core\FeatureGate::isModuleEnabled('jornadas') && $secCan(['jornadas_aluno'])): ?>
        <a href="<?= $urlBase ?>/admin/jornadas" class="<?= $linkCls(in_array($cur, ['journeys', 'journeys_relatorio'], true)) ?>">
            <i class="fa-solid fa-route w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Jornada do Aluno</span>
        </a>
        <?php endif; ?>
        <?php if ($secRelatoriosVisivel): ?>
        <a href="<?= $urlBase ?>/admin/relatorios" class="<?= $linkCls($cur === 'relatorios') ?>">
            <i class="fa-solid fa-chart-column w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Relatórios</span>
        </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($secCan(['resultados_finais', 'conselho_classe'])): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= !empty($fechamentoOpen) ? 'bg-white/20' : '' ?>">
        <a href="<?= $urlBase ?>/admin/<?= ($secCan(['resultados_finais']) && $modOn('resultados_finais')) ? 'fechamento' : 'conselhos' ?>" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-solid fa-clipboard-check w-5 h-5 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text">Fechamento</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="sec-fechamento" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="sec-fechamento-arrow" class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="sec-fechamento-submenu" class="<?= !empty($fechamentoOpen) ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php $menu_subcab_titulo = 'Fim de período'; $menu_subcab_periodo = ''; $menu_subcab_ordenar = true; require __DIR__ . '/admin_sidebar_subcabecalho.php'; ?>
        <div class="sidebar-sublista">
        <?php if ($secCan(['resultados_finais']) && $modOn('resultados_finais')): ?>
        <a href="<?= $urlBase ?>/admin/fechamento" class="<?= $linkCls(in_array($cur, ['fechamento', 'homologacoes', 'documentos-periodo', 'resultados-finais'], true)) ?>">
            <i class="fa-solid fa-flag-checkered w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Painel de Fechamento</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['conselho_classe']) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('conselho_classe'))): ?>
        <a href="<?= $urlBase ?>/admin/conselhos" class="<?= $linkCls($cur === 'conselho_classe') ?>">
            <i class="fa-solid fa-chalkboard-user w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Conselho de Classe</span>
        </a>
        <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($secCan(['faltas', 'presenca', 'diario_classe', 'censo_escolar', 'modelos_documentos', 'transferencia', 'almoxarifado', 'patrimonio', 'declaracoes_aluno', 'carteirinha', 'relatorios_gerais'])): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= in_array($cur, ['gestao_escolar', 'secretaria', 'carteirinha', 'relatorio_completo'], true) ? 'bg-white/20' : '' ?>">
        <a href="<?= $urlBase ?>/admin/gestao-escolar" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-regular fa-folder-open w-5 h-5 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text">Secretaria</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="sec-secretaria" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="sec-secretaria-arrow" class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="sec-secretaria-submenu" class="<?= $secretariaNavOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php if ($secCan(['transferencia'])): ?>
        <a href="<?= $urlBase ?>/admin/students/remanejamento" class="<?= $linkCls($curMovimentacao) ?>">
            <i class="fa-solid fa-people-arrows w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Movimentação de alunos</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['modelos_documentos'])): ?>
        <a href="<?= $urlBase ?>/admin/modelos-documentos" class="<?= $linkCls($cur === 'modelos_documentos') ?>">
            <i class="fa-solid fa-file-contract w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Layout de documentos</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['censo_escolar']) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('censo_escolar'))): ?>
        <a href="<?= $urlBase ?>/admin/censo" class="<?= $linkCls($cur === 'censo_escolar') ?>">
            <i class="fa-solid fa-school-flag w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Censo Escolar</span>
        </a>
        <?php endif; ?>
        <?php if (($secCan(['carteirinha']) || $secCan(['censo_escolar', 'declaracoes_aluno', 'transferencia'])) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('carteirinha'))): ?>
        <a href="<?= $urlBase ?>/admin/carteirinha" class="<?= $linkCls($cur === 'carteirinha') ?>">
            <i class="fa-solid fa-id-card w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Carteirinha</span>
        </a>
        <?php endif; ?>
        <?php if ($secCan(['declaracoes_aluno'])): ?>
        <a href="<?= $urlBase ?>/admin/paineis/documentos" class="<?= $linkCls($cur === 'paineis_documentos') ?>">
            <i class="fa-solid fa-file-lines w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Documentos</span>
        </a>
        <?php endif; ?>
        <?php if ($secRelatorioCompleto): ?>
        <a href="<?= $urlBase ?>/admin/relatorios/completo" class="<?= $linkCls($cur === 'relatorio_completo') ?>">
            <i class="fa-solid fa-file-lines w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Relatório completo</span>
        </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php
$secAlmoxarifadoOk = $modOn('recursos_fisicos') && $secCan(['almoxarifado']) && class_exists('AdminSecretariaAccess') && \App\Core\AdminSecretariaAccess::requestPathIsAllowed('/admin/almoxarifado');
$secPatrimonioOk = $modOn('recursos_fisicos') && $secCan(['patrimonio']) && class_exists('AdminSecretariaAccess') && \App\Core\AdminSecretariaAccess::requestPathIsAllowed('/admin/patrimonio');
if ($secAlmoxarifadoOk || $secPatrimonioOk):
    $urlRecursosEscolares = $secAlmoxarifadoOk ? ($urlBase . '/admin/almoxarifado') : ($urlBase . '/admin/patrimonio');
?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= !empty($recursosEscolaresOpen) ? 'bg-white/20' : '' ?>">
        <a href="<?= $urlRecursosEscolares ?>" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-solid fa-boxes-stacked w-5 h-5 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text">Recursos</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="recursos-escolares" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="recursos-escolares-arrow" class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="recursos-escolares-submenu" class="<?= !empty($recursosEscolaresOpen) ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php if ($secAlmoxarifadoOk): ?>
        <a href="<?= $urlBase ?>/admin/almoxarifado" class="<?= $linkCls($cur === 'almoxarifado') ?>">
            <i class="fa-solid fa-box-open w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Almoxarifado</span>
        </a>
        <?php endif; ?>
        <?php if ($secPatrimonioOk): ?>
        <a href="<?= $urlBase ?>/admin/patrimonio" class="<?= $linkCls($cur === 'patrimonio') ?>">
            <i class="fa-solid fa-barcode w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Patrimônio</span>
        </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php
$chavesBiblioteca = ['biblioteca', 'biblioteca_acervo', 'biblioteca_exemplares', 'biblioteca_circulacao', 'biblioteca_reservas', 'biblioteca_pendencias', 'biblioteca_inventario', 'biblioteca_relatorios', 'biblioteca_configuracoes'];
if ($secCan($chavesBiblioteca) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('biblioteca'))):
?>
<a href="<?= $urlBase ?>/admin/biblioteca" class="<?= $linkCls(str_starts_with((string) $cur, 'biblioteca')) ?>">
    <i class="fa-solid fa-book w-5 h-5 mr-3"></i>
    <span class="sidebar-text">Biblioteca</span>
</a>
<?php endif; ?>
