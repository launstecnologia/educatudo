<?php
/** Menu lateral completo do admin (exceto perfis financeiro e secretaria). */
if (!class_exists('FeatureGate')) {
}
$linkCls = static function (bool $ativo): string {
    return 'flex items-center px-4 py-2 ' . ($ativo
        ? 'text-white bg-white/20'
        : 'text-purple-100 hover:bg-white/20 hover:text-white') . ' rounded-lg transition-all duration-200';
};
$showPedagogicoGroup = $modOn('aulas_online')
    || \App\Core\FeatureGate::isModuleEnabled('ead')
    || $modOn('bncc')
    || $modOn('aluno_minicursos')
    || $modOn('professor_planos_aula')
    || $modOn('redacao_configuravel')
    || \App\Core\FeatureGate::isModuleEnabled('jornadas');
$showRelatoriosMenu = $canViewSidebar(['relatorios_gerais'])
    && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('jornadas'));
$showRelatorioCompleto = $canViewSidebar(['relatorios_gerais']);
$showPedagogicoGroup = $showPedagogicoGroup || $showRelatoriosMenu;
$showSistemaGroup = $canViewSidebar(['avatares_alunos'])
    || $modOn('redacao_configuravel')
    || (($user['perfil_admin'] ?? '') === 'dev');
$showEscolaExpoGroup = \App\Core\FeatureGate::isModuleEnabled('expo_colag') && $canViewSidebar(['expo_colag']);
$nomeMenuEscola = '';
if (class_exists('LayoutHelper')) {
    $nomeMenuEscola = trim((string) \App\Core\LayoutHelper::get('menu_colag_nome', ''));
    if ($nomeMenuEscola === '') {
        $nomeMenuEscola = trim((string) \App\Core\LayoutHelper::getSystemTitle());
    }
}
if ($nomeMenuEscola === '') {
    $nomeMenuEscola = 'Escola';
}
?>
<?php if ($showDashboardMenu): ?>
<a href="<?= URL ?>/admin/dashboard" class="flex items-center px-4 py-3 <?= $cp === 'dashboard' ? 'text-white bg-white/20' : 'text-purple-100 hover:bg-white/20 hover:text-white' ?> rounded-xl transition-all duration-200">
    <i class="fa-solid fa-gauge-high w-5 h-5 mr-3"></i>
    <span class="sidebar-text">Dashboard</span>
</a>
<?php endif; ?>
<?php if ($modOn('assistente') && in_array(($user['perfil_admin'] ?? ''), ['dev', 'diretor', 'coordenador'], true)): ?>
<a href="<?= URL ?>/admin/assistente" class="flex items-center px-4 py-3 <?= $cp === 'assistente' ? 'text-white bg-white/20' : 'text-purple-100 hover:bg-white/20 hover:text-white' ?> rounded-xl transition-all duration-200">
    <i class="fa-solid fa-comments w-5 h-5 mr-3"></i>
    <span class="sidebar-text">Assistente</span>
</a>
<?php endif; ?>
<?php if ($canViewSidebar(['inclusao']) && $modOn('inclusao')): ?>
<a href="<?= URL ?>/admin/inclusao" class="flex items-center px-4 py-3 <?= $cp === 'inclusao' ? 'text-white bg-white/20' : 'text-purple-100 hover:bg-white/20 hover:text-white' ?> rounded-xl transition-all duration-200">
    <i class="fa-solid fa-universal-access w-5 h-5 mr-3"></i>
    <span class="sidebar-text">EducaInclui</span>
</a>
<?php endif; ?>

<!-- Acadêmico -->
<?php if ($showAcademicoGroup): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cp === 'academico' ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/academico" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-solid fa-book-open w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Acadêmico</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="academico" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="academico-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="academico-submenu" class="<?= $academicoOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php $menu_subcab_titulo = 'Estrutura'; $menu_subcab_ordenar = true; $menu_subcab_id = 'estrutura'; $menu_subcab_aberto = !empty($estruturaNestedOpen); require __DIR__ . '/admin_sidebar_subcabecalho.php'; ?>
        <div id="estrutura-nested" class="<?= !empty($estruturaNestedOpen) ? '' : 'hidden' ?>">
        <div class="sidebar-sublista">
        <a href="<?= URL ?>/admin/ano-letivo" class="<?= $linkCls($cp === 'ano_letivo') ?>">
            <i class="fa-regular fa-calendar w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Ano Letivo</span>
        </a>
        <a href="<?= URL ?>/admin/cursos-series" class="<?= $linkCls(in_array($cp, ['curso', 'serie', 'cursos-series'], true)) ?>">
            <i class="fa-solid fa-graduation-cap w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Cursos e Séries</span>
        </a>
        <?php if ($modOn('componentes_curriculares')): ?>
        <a href="<?= URL ?>/admin/componentes-curriculares" class="<?= $linkCls($cp === 'componentes-curriculares') ?>">
            <i class="fa-solid fa-book w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Componentes Curriculares</span>
        </a>
        <?php endif; ?>
        <?php if ($modOn('matriz_curricular') && $canViewSidebar(['matriz_curricular'])): ?>
        <a href="<?= URL ?>/admin/matrizes-curriculares" class="<?= $linkCls($cp === 'matriz-curricular') ?>">
            <i class="fa-solid fa-sitemap w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Matriz Curricular</span>
        </a>
        <?php endif; ?>
        <?php if ($modOn('calendario_letivo')): ?>
        <a href="<?= URL ?>/admin/calendario-letivo" class="<?= $linkCls($cp === 'calendario_letivo') ?>">
            <i class="fa-solid fa-calendar-check w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Calendário Letivo</span>
        </a>
        <?php endif; ?>
        </div>
        </div>
        <?php $menu_subcab_titulo = 'Pessoas e turmas'; $menu_subcab_periodo = ''; $menu_subcab_ordenar = true; $menu_subcab_id = 'pessoas-turmas'; $menu_subcab_aberto = !empty($pessoasNestedOpen); require __DIR__ . '/admin_sidebar_subcabecalho.php'; ?>
        <div id="pessoas-turmas-nested" class="<?= !empty($pessoasNestedOpen) ? '' : 'hidden' ?>">
        <div class="sidebar-sublista">
        <?php if ($canViewSidebar(['professores'])): ?>
        <a href="<?= URL ?>/admin/teachers" class="<?= $linkCls($cp === 'teachers') ?>">
            <i class="fa-solid fa-chalkboard-user w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Professores</span>
        </a>
        <?php endif; ?>
        <?php if ($modOn('salas') && $canViewSidebar(['salas'])): ?>
        <a href="<?= URL ?>/admin/salas" class="<?= $linkCls($cp === 'salas') ?>">
            <i class="fa-solid fa-door-open w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Salas / Ambientes</span>
        </a>
        <?php endif; ?>
        <a href="<?= URL ?>/admin/turmas" class="<?= $linkCls($cp === 'turmas') ?>">
            <i class="fa-solid fa-school w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Turmas</span>
        </a>
        <?php if ($showAlunosMenu): ?>
        <a href="<?= URL ?>/admin/students" class="<?= $linkCls($cp === 'students') ?>">
            <i class="fa-solid fa-user-graduate w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Alunos</span>
        </a>
        <?php endif; ?>
        <?php if ($modOn('grade_horaria')): ?>
        <a href="<?= URL ?>/admin/grade-horaria" class="<?= $linkCls($cp === 'grade_horaria') ?>">
            <i class="fa-regular fa-calendar-days w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Grade Horária</span>
        </a>
        <?php endif; ?>
        <?php if ($modOn('educasync') && $canViewSidebar(['educasync'])): ?>
        <a href="<?= URL ?>/admin/educasync" class="<?= $linkCls($cp === 'educasync') ?>">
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
        $provasMenuOn = !class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('aluno_provas') || \App\Core\LayoutHelper::isModuleEnabled('professor_provas');
        ?>
        <?php if ($modOn('regras_academicas') && $canViewSidebar(['regras_academicas'])): ?>
        <a href="<?= URL ?>/admin/regras-academicas" class="<?= $linkCls($cp === 'regras-academicas') ?>">
            <i class="fa-solid fa-scale-balanced w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Regras de Aprovação</span>
        </a>
        <?php endif; ?>
        <?php if ($modeloEventoAvaliativo && $provasMenuOn): ?>
        <a href="<?= URL ?>/admin/eventos-avaliativos" class="<?= $linkCls($cp === 'eventos-avaliativos') ?>">
            <i class="fa-solid fa-clipboard-list w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Eventos Avaliativos</span>
        </a>
        <?php endif; ?>
        <?php if (\App\Core\FeatureGate::isModuleEnabled('leitor_gabarito')): ?>
        <a href="<?= URL ?>/admin/leitor-gabarito" class="<?= $linkCls($cp === 'leitor_gabarito') ?>">
            <i class="fa-solid fa-qrcode w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Leitor de gabarito</span>
        </a>
        <?php endif; ?>
        <?php if (!$modeloEventoAvaliativo && $provasMenuOn): ?>
        <a href="<?= URL ?>/admin/provas/tipos-avaliacao" class="<?= $linkCls($cp === 'tipos_avaliacao') ?>">
            <i class="fa-solid fa-tags w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Tipos de Nota</span>
        </a>
        <?php endif; ?>
        <?php if (!$modeloEventoAvaliativo && class_exists('LayoutHelper') && \App\Core\LayoutHelper::isModuleEnabled('grupos_regras_notas') && $canViewSidebar(['grupos_regras_notas'])): ?>
        <a href="<?= URL ?>/admin/quadros-notas" class="<?= $linkCls(in_array($cp, ['grupos-regras-notas', 'quadros-notas'], true)) ?>">
            <i class="fa-solid fa-layer-group w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Quadro de Notas</span>
        </a>
        <?php endif; ?>
        <?php if (!$modeloEventoAvaliativo && $provasMenuOn): ?>
        <a href="<?= URL ?>/admin/provas" class="<?= $linkCls($cp === 'provas' || $cp === 'provas_blocos') ?>">
            <i class="fa-regular fa-clipboard w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Lançamento de Notas</span>
        </a>
        <?php endif; ?>
        <?php if ($modOn('boletim') && $canViewSidebar(['configuracao_boletim'])): ?>
        <?php if ($modeloEventoAvaliativo): ?>
        <a href="<?= URL ?>/admin/boletins" class="<?= $linkCls(in_array($cp, ['boletins', 'boletim_config', 'boletim_guia'], true)) ?>">
            <i class="fa-solid fa-table-cells w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Demonstrativo de notas</span>
        </a>
        <a href="<?= URL ?>/admin/eventos-avaliativos/boletim" class="<?= $linkCls($cp === 'boletim-layout') ?>">
            <i class="fa-solid fa-file-circle-check w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Boletim</span>
        </a>
        <a href="<?= URL ?>/admin/reports/boletim-coordenacao?fonte=vida_escolar" class="<?= $linkCls($cp === 'reports_boletim_coordenacao') ?>">
            <i class="fa-solid fa-chart-column w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Relatórios</span>
        </a>
        <?php else: ?>
        <a href="<?= URL ?>/admin/boletins" class="<?= $linkCls(in_array($cp, ['boletins', 'boletim_config', 'boletim_guia', 'reports_boletim_coordenacao'], true)) ?>">
            <i class="fa-solid fa-file-circle-check w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Boletins</span>
        </a>
        <?php endif; ?>
        <?php endif; ?>
        <?php if (defined('TENANT_SLUG') && strtolower((string) TENANT_SLUG) === 'colag'): ?>
        <a href="<?= URL ?>/admin/boletim-26-colag" class="<?= $linkCls($cp === 'boletim-26-colag') ?>">
            <i class="fa-solid fa-table w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Boletim - colag</span>
        </a>
        <?php endif; ?>
        </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?php if (empty($showAcademicoGroup) && defined('TENANT_SLUG') && strtolower((string) TENANT_SLUG) === 'colag'): ?>
<a href="<?= URL ?>/admin/boletim-26-colag" class="flex items-center px-4 py-3 <?= ($cp ?? '') === 'boletim-26-colag' ? 'text-white bg-white/20' : 'text-purple-100 hover:bg-white/20 hover:text-white' ?> rounded-xl transition-all duration-200">
    <i class="fa-solid fa-table w-5 h-5 mr-3"></i>
    <span class="sidebar-text">Boletim - colag</span>
</a>
<?php endif; ?>

<!-- Rotina -->
<?php if (!empty($showRotinaGroup)): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cp === 'rotina' ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/rotina" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-regular fa-clipboard w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Rotina</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="rotina" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="rotina-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="rotina-submenu" class="<?= !empty($rotinaOpen) ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php $menu_subcab_titulo = 'O dia a dia'; $menu_subcab_periodo = ''; $menu_subcab_ordenar = true; require __DIR__ . '/admin_sidebar_subcabecalho.php'; ?>
        <div class="sidebar-sublista">
        <?php if ($canViewSidebar(['diario_classe']) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('diario_classe'))): ?>
        <a href="<?= URL ?>/admin/diario" class="<?= $linkCls($cp === 'diario_classe') ?>">
            <i class="fa-regular fa-address-book w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Diário de Classe</span>
        </a>
        <?php endif; ?>
        <?php if ($modOn('faltas') || ($canViewSidebar(['presenca']) && $modOn('presenca'))): ?>
        <a href="<?= URL ?>/admin/frequencia" class="<?= $linkCls(in_array($cp, ['frequencia', 'faltas', 'presenca'], true)) ?>">
            <i class="fa-solid fa-user-check w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Frequência</span>
        </a>
        <?php endif; ?>
        <?php if ($canViewSidebar(['ocorrencias']) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('ocorrencias'))): ?>
        <a href="<?= URL ?>/admin/ocorrencias" class="<?= $linkCls($cp === 'ocorrencias') ?>">
            <i class="fa-regular fa-clock w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Ocorrências</span>
        </a>
        <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Fechamento -->
<?php if (!empty($showFechamentoGroup)): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= !empty($fechamentoOpen) ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/<?= ($canViewSidebar(['resultados_finais']) && $modOn('resultados_finais')) ? 'fechamento' : 'conselhos' ?>" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-solid fa-clipboard-check w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Fechamento</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="fechamento" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="fechamento-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="fechamento-submenu" class="<?= !empty($fechamentoOpen) ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php $menu_subcab_titulo = 'Fim de período'; $menu_subcab_periodo = ''; $menu_subcab_ordenar = true; require __DIR__ . '/admin_sidebar_subcabecalho.php'; ?>
        <div class="sidebar-sublista">
        <?php if ($canViewSidebar(['resultados_finais']) && $modOn('resultados_finais')): ?>
        <a href="<?= URL ?>/admin/fechamento" class="<?= $linkCls(in_array($cp, ['fechamento', 'homologacoes', 'documentos-periodo', 'resultados-finais'], true)) ?>">
            <i class="fa-solid fa-flag-checkered w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Painel de Fechamento</span>
        </a>
        <?php endif; ?>
        <?php if ($canViewSidebar(['conselho_classe']) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('conselho_classe'))): ?>
        <a href="<?= URL ?>/admin/conselhos" class="<?= $linkCls($cp === 'conselho_classe') ?>">
            <i class="fa-solid fa-chalkboard-user w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Conselho de Classe</span>
        </a>
        <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($showEscolaExpoGroup): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= !empty($escolaOpen) ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/expo-colag" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-solid fa-school w-5 h-5 mr-3"></i>
            <span class="sidebar-text"><?= htmlspecialchars($nomeMenuEscola) ?></span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="escola" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="escola-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="escola-submenu" class="<?= !empty($escolaOpen) ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <a href="<?= URL ?>/admin/expo-colag" class="<?= $linkCls($cp === 'expo-colag') ?>">
            <i class="fa-solid fa-flask-vial w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Expo Colag</span>
        </a>
    </div>
</div>
<?php endif; ?>

<!-- Comunicação -->
<?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('comunicacao') || $modOn('calendario_escolar')): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cp === 'comunicacao' ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/comunicacao" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-regular fa-comments w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Comunicação</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="comunicacao" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="comunicacao-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="comunicacao-submenu" class="<?= $comunicacaoOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <a href="<?= URL ?>/admin/comunicacao-escolar" class="<?= $linkCls($cp === 'school-communication') ?>">
            <i class="fa-solid fa-envelope-open-text w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Comunicação Escolar</span>
        </a>
        <?php if ($modOn('calendario_escolar')): ?>
        <a href="<?= URL ?>/admin/calendario-escolar" class="<?= $linkCls($cp === 'school-calendar') ?>">
            <i class="fa-regular fa-calendar-days w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Avisos à família</span>
        </a>
        <?php endif; ?>
        <?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('forum')): ?>
        <div class="flex items-center rounded-lg <?= $forumAtivo ? 'bg-white/20' : '' ?>">
            <a href="<?= URL ?>/forum" class="flex-1 <?= $linkCls($forumAtivo) ?>">
                <i class="fa-regular fa-comments w-4 h-4 mr-3"></i>
                <span class="sidebar-text text-sm">Fórum</span>
            </a>
            <button type="button" data-csp-click="toggleNestedMenu" data-csp-arg="forum" class="px-2 py-2 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
                <svg id="forum-arrow" class="w-3 h-3 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
            </button>
        </div>
        <div id="forum-nested" class="<?= $forumNestedOpen ? '' : 'hidden' ?> ml-6 mt-1 space-y-1 border-l border-white/20 pl-2">
            <a href="<?= URL ?>/forum/moderation/reports" class="<?= $linkCls($forumDenunciasAtivo) ?>">
                <span class="sidebar-text text-sm">Denúncias Fórum</span>
            </a>
        </div>
        <?php endif; ?>
        <?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('mural_recados')): ?>
        <a href="<?= URL ?>/admin/mural-recados" class="<?= $linkCls($cp === 'mural-recados') ?>">
            <i class="fa-solid fa-bullhorn w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Mural de Recados</span>
        </a>
        <?php endif; ?>
        <?php if (\App\Core\LayoutHelper::isModuleEnabled('educaconnect')): ?>
        <a href="<?= URL ?>/admin/educaconnect" class="<?= $linkCls($cp === 'educaconnect') ?>">
            <i class="fa-solid fa-comments w-4 h-4 mr-3"></i><span class="sidebar-text text-sm">EducaConnect</span>
        </a>
        <?php endif; ?>
        <?php if (\App\Core\LayoutHelper::isModuleEnabled('educamail') && $canViewSidebar(['educamail_campanhas'])): ?>
        <a href="<?= URL ?>/admin/educamail/campanhas" class="<?= $linkCls($cp === 'educamail_campanhas') ?>">
            <i class="fa-solid fa-envelope-open-text w-4 h-4 mr-3"></i><span class="sidebar-text text-sm">Campanhas de e-mail</span>
        </a>
        <?php endif; ?>
        <?php
        $educamailEntrada = null;
        if (\App\Core\LayoutHelper::isModuleEnabled('educamail') && !$canViewSidebar(['educamail_configurar'])) {
            foreach (['educamail_consultar' => '/admin/educamail/historico', 'educamail_modelos' => '/admin/educamail/modelos', 'educamail_supressoes' => '/admin/educamail/supressoes'] as $educamailChave => $educamailCaminho) {
                if ($canViewSidebar([$educamailChave])) {
                    $educamailEntrada = $educamailCaminho;
                    break;
                }
            }
        }
        ?>
        <?php if ($educamailEntrada !== null): ?>
        <a href="<?= URL . $educamailEntrada ?>" class="<?= $linkCls(str_starts_with((string) $cp, 'educamail') && $cp !== 'educamail_campanhas') ?>">
            <i class="fa-solid fa-envelope w-4 h-4 mr-3"></i><span class="sidebar-text text-sm">E-mail da escola</span>
        </a>
        <?php endif; ?>
        <?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('educaclub')): ?>
        <a href="<?= URL ?>/admin/educaclub" class="<?= $linkCls($cp === 'educaclub') ?>">
            <i class="fa-solid fa-images w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">EducaClub</span>
        </a>
        <?php endif; ?>
        <a href="<?= URL ?>/admin/reunioes/geral" class="<?= $linkCls(in_array($cp, ['reunioes_geral', 'reunioes'], true)) ?>">
            <i class="fa-solid fa-people-group w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Reuniões</span>
        </a>
    </div>
</div>
<?php endif; ?>

<!-- Conteúdo -->
<?php
$conteudoArquivosOn = !class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('aluno_arquivos');
$conteudoHitsOn = class_exists('LayoutHelper') && \App\Core\LayoutHelper::isModuleEnabled('educa_hits');
$conteudoMaterialOn = !class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('aluno_apostilas');
?>
<?php if ($conteudoArquivosOn || $conteudoHitsOn || $conteudoMaterialOn): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cp === 'conteudo' ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/conteudo" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-regular fa-folder w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Conteúdo</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="conteudo" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="conteudo-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="conteudo-submenu" class="<?= $conteudoOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php if ($conteudoArquivosOn): ?>
        <a href="<?= URL ?>/admin/arquivos" class="<?= $linkCls($cp === 'arquivos') ?>">
            <i class="fa-regular fa-folder w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Arquivos</span>
        </a>
        <?php endif; ?>
        <?php if (class_exists('LayoutHelper') && \App\Core\LayoutHelper::isModuleEnabled('educa_hits')): ?>
        <?php require_once __DIR__ . '/../../../Core/EducaHitsConfig.php'; ?>
        <a href="<?= htmlspecialchars(\App\Core\EducaHitsConfig::portalLoginUrl()) ?>" target="_blank" rel="noopener noreferrer" class="flex items-center px-4 py-2 text-purple-100 hover:bg-white/20 hover:text-white rounded-lg transition-all duration-200">
            <i class="fa-solid fa-music w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">EducaHits (portal)</span>
        </a>
        <?php endif; ?>
        <?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('aluno_apostilas')): ?>
        <a href="<?= URL ?>/admin/apostilas-ia" class="<?= $linkCls($cp === 'apostilas-ia') ?>">
            <i class="fa-solid fa-wand-magic-sparkles w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Meu Material</span>
        </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if (\App\Core\FeatureGate::isModuleEnabled('educashop') && $canViewSidebar(['educashop'])): ?>
<a href="<?= URL ?>/admin/educashop" class="flex items-center px-4 py-3 <?= str_starts_with((string) $cp, 'educashop') ? 'text-white bg-white/20' : 'text-purple-100 hover:bg-white/20 hover:text-white' ?> rounded-xl transition-all duration-200" data-sidebar-item="educashop">
    <i class="fa-solid fa-store w-5 h-5 mr-3"></i>
    <span class="sidebar-text">EducaShop</span>
</a>
<?php endif; ?>

<!-- Financeiro -->
<?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('financeiro')): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= ($cp === 'financeiro' || in_array($cp, $finPages, true)) ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/financeiro-escolar" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-regular fa-money-bill-1 w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Financeiro</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="financeiro-escolar" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="financeiro-escolar-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="financeiro-escolar-submenu" class="<?= in_array($cp, $finPages, true) ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php $renderFinNav($finItems, $cp); ?>
    </div>
</div>
<?php endif; ?>

<!-- Secretaria -->
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= in_array($cp, ['gestao_escolar', 'secretaria', 'carteirinha', 'relatorio_completo'], true) ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/gestao-escolar" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-regular fa-folder-open w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Secretaria</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="secretaria" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="secretaria-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="secretaria-submenu" class="<?= !empty($secretariaNavOpen) ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php if ($canViewSidebar(['censo_escolar']) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('censo_escolar'))): ?>
        <a href="<?= URL ?>/admin/censo" class="<?= $linkCls($cp === 'censo_escolar') ?>">
            <i class="fa-solid fa-school-flag w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Censo Escolar</span>
        </a>
        <?php endif; ?>
        <?php if (class_exists('LayoutHelper') && \App\Core\LayoutHelper::isModuleEnabled('processo_matricula')): ?>
        <div class="flex items-center rounded-lg <?= in_array($cp, ['enrollment', 'enrollment_config', 'enrollment_rematricula', 'enrollment_virada', 'enrollment_score', 'matricula_esteira'], true) ? 'bg-white/20' : '' ?>">
            <a href="<?= URL ?>/admin/enrollment" class="flex-1 <?= $linkCls($cp === 'enrollment') ?>">
                <i class="fa-solid fa-file-signature w-4 h-4 mr-3 flex-shrink-0"></i>
                <span class="sidebar-text text-sm">Matrícula</span>
            </a>
            <button type="button" data-csp-click="toggleNestedMenu" data-csp-arg="matriculas" class="px-2 py-2 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
                <svg id="matriculas-arrow" class="w-3 h-3 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
            </button>
        </div>
        <div id="matriculas-nested" class="<?= $matriculasNestedOpen ? '' : 'hidden' ?> ml-6 mt-1 space-y-1 border-l border-white/20 pl-2">
            <?php if ($canViewSidebar(['processos_matricula'])): ?>
            <a href="<?= URL ?>/admin/matricula/esteira" class="<?= $linkCls($cp === 'matricula_esteira') ?>">
                <span class="sidebar-text text-sm">Esteira</span>
            </a>
            <a href="<?= URL ?>/admin/enrollment" class="<?= $linkCls($cp === 'enrollment') ?>">
                <span class="sidebar-text text-sm">Matrícula</span>
            </a>
            <a href="<?= URL ?>/admin/enrollment/rematricula-lote" class="<?= $linkCls($cp === 'enrollment_rematricula') ?>">
                <span class="sidebar-text text-sm">Rematrícula</span>
            </a>
            <a href="<?= URL ?>/admin/enrollment/virada" class="<?= $linkCls($cp === 'enrollment_virada') ?>">
                <span class="sidebar-text text-sm">Virada de ano</span>
            </a>
            <a href="<?= URL ?>/admin/enrollment/score" class="<?= $linkCls($cp === 'enrollment_score') ?>">
                <span class="sidebar-text text-sm">Score</span>
            </a>
            <a href="<?= URL ?>/admin/enrollment/config" class="<?= $linkCls($cp === 'enrollment_config') ?>">
                <span class="sidebar-text text-sm">Configurações</span>
            </a>
            <?php endif; ?>
            <?php if ($canViewSidebar(['transferencia'])): ?>
            <a href="<?= URL ?>/admin/students/remanejamento" class="<?= $linkCls($curMovimentacao) ?>">
                <span class="sidebar-text text-sm">Movimentação de alunos</span>
            </a>
            <?php endif; ?>
        </div>
        <?php elseif ($canViewSidebar(['transferencia'])): ?>
        <a href="<?= URL ?>/admin/students/remanejamento" class="<?= $linkCls($curMovimentacao) ?>">
            <i class="fa-solid fa-people-arrows w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Movimentação de alunos</span>
        </a>
        <?php endif; ?>
        <?php if ($modOn('carteirinha') && ($canViewSidebar(['carteirinha']) || $canViewSidebar(['censo_escolar', 'declaracoes_aluno', 'transferencia']))): ?>
        <a href="<?= URL ?>/admin/carteirinha" class="<?= $linkCls($cp === 'carteirinha') ?>">
            <i class="fa-solid fa-id-card w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Carteirinha</span>
        </a>
        <?php endif; ?>
        <?php if ($canViewSidebar(['declaracoes_aluno'])): ?>
        <a href="<?= URL ?>/admin/paineis/documentos" class="<?= $linkCls($cp === 'paineis_documentos') ?>">
            <i class="fa-solid fa-file-lines w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Documentos</span>
        </a>
        <?php endif; ?>
        <?php if ($showRelatorioCompleto): ?>
        <a href="<?= URL ?>/admin/relatorios/completo" class="<?= $linkCls($cp === 'relatorio_completo') ?>">
            <i class="fa-solid fa-file-lines w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Relatório completo</span>
        </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($showInventoryGroup): ?>
<?php
$urlRecursosEscolares = $canViewSidebar(['almoxarifado'])
    ? URL . '/admin/almoxarifado'
    : URL . '/admin/patrimonio';
?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= !empty($recursosEscolaresOpen) ? 'bg-white/20' : '' ?>">
        <a href="<?= $urlRecursosEscolares ?>" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-solid fa-boxes-stacked w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Recursos</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="recursos-escolares" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="recursos-escolares-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="recursos-escolares-submenu" class="<?= !empty($recursosEscolaresOpen) ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php if ($canViewSidebar(['almoxarifado'])): ?>
        <a href="<?= URL ?>/admin/almoxarifado" class="<?= $linkCls($cp === 'almoxarifado') ?>">
            <i class="fa-solid fa-box-open w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Almoxarifado</span>
        </a>
        <?php endif; ?>
        <?php if ($canViewSidebar(['patrimonio'])): ?>
        <a href="<?= URL ?>/admin/patrimonio" class="<?= $linkCls($cp === 'patrimonio') ?>">
            <i class="fa-solid fa-barcode w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Patrimônio</span>
        </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php
$chavesBiblioteca = ['biblioteca', 'biblioteca_acervo', 'biblioteca_exemplares', 'biblioteca_circulacao', 'biblioteca_reservas', 'biblioteca_pendencias', 'biblioteca_inventario', 'biblioteca_relatorios', 'biblioteca_configuracoes'];
$bibliotecaAberta = str_starts_with((string) $cp, 'biblioteca');
if (\App\Core\FeatureGate::isModuleEnabled('biblioteca') && $canViewSidebar($chavesBiblioteca)):
?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $bibliotecaAberta ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/biblioteca" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-solid fa-book w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Biblioteca</span>
        </a>
    </div>
</div>
<?php endif; ?>

<!-- Monitoramento -->
<?php if ($modOn('monitoramento')): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cp === 'monitoramento' ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/monitoramento-escolar" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-regular fa-circle-check w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Monitoramento</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="monitoramento" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="monitoramento-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="monitoramento-submenu" class="<?= $monitoramentoOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php if ($podeVerAlertas): ?>
        <a href="<?= URL ?>/admin/monitoramento/alertas" class="<?= $linkCls($cp === 'monitoramento_alertas') ?>">
            <i class="fa-regular fa-clock w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Alertas Sensíveis</span>
            <?php if ($alertasSensiveisNovos > 0): ?>
            <span class="ml-auto bg-red-500 text-white text-xs font-bold px-2 py-1 rounded-full sidebar-text"><?= (int)$alertasSensiveisNovos ?></span>
            <?php endif; ?>
        </a>
        <?php endif; ?>
        <button type="button" data-csp-click="abrirModalAlunosOnline" class="w-full flex items-center px-4 py-2 text-green-200 hover:bg-green-500/20 hover:text-green-100 rounded-lg transition-all duration-200 text-left">
            <i class="fa-solid fa-circle-check w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Alunos Online</span>
            <span id="badge-online-count" class="ml-auto bg-green-500 text-white text-xs font-bold px-2 py-1 rounded-full sidebar-text">0</span>
        </button>
        <a href="<?= URL ?>/admin/tentativas-login" class="<?= $linkCls($cp === 'tentativas_login') ?>">
            <i class="fa-solid fa-lock w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Tentativas de login</span>
        </a>
    </div>
</div>
<?php endif; ?>

<!-- Pedagógico -->
<?php if ($showPedagogicoGroup): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cp === 'pedagogico' ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/pedagogico" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-regular fa-id-card w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Pedagógico</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="pedagogico" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="pedagogico-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="pedagogico-submenu" class="<?= $pedagogicoOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('aulas_online')): ?>
        <a href="<?= URL ?>/admin/aulas-online" class="<?= $linkCls($cp === 'aulas_online') ?>">
            <i class="fa-solid fa-video w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Aulas Online</span>
        </a>
        <?php endif; ?>
        <?php if (class_exists('FeatureGate') && \App\Core\FeatureGate::isModuleEnabled('ead')): ?>
        <a href="<?= URL ?>/admin/ava" class="<?= $linkCls($cp === 'ava') ?>">
            <i class="fa-solid fa-graduation-cap w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">AVA / EAD</span>
        </a>
        <?php endif; ?>
        <?php if ($modOn('bncc')): ?>
        <a href="<?= URL ?>/admin/bncc" class="<?= $linkCls($cp === 'bncc') ?>">
            <i class="fa-solid fa-list-check w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">BNCC / Plano de Curso</span>
        </a>
        <?php endif; ?>
        <?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('aluno_minicursos')): ?>
        <a href="<?= URL ?>/admin/minicursos" class="<?= $linkCls($cp === 'minicursos') ?>">
            <i class="fa-solid fa-play-circle w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">EducaCursos</span>
        </a>
        <?php endif; ?>
        <?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('professor_planos_aula')): ?>
        <a href="<?= URL ?>/admin/planos-aula" class="<?= $linkCls($cp === 'planos-aula') ?>">
            <i class="fa-regular fa-file-lines w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Plano de Aula</span>
        </a>
        <?php endif; ?>
        <?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('redacao_configuravel')): ?>
        <a href="<?= URL ?>/admin/redacao-professor" class="<?= $linkCls(in_array($cp, ['essays_teacher', 'essays_teacher_report'], true)) ?>">
            <i class="fa-solid fa-pen-to-square w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Jornada da Redação</span>
        </a>
        <?php endif; ?>
        <?php if (\App\Core\FeatureGate::isModuleEnabled('jornadas')): ?>
        <a href="<?= URL ?>/admin/jornadas" class="<?= $linkCls(in_array($cp, ['journeys', 'journeys_relatorio'], true)) ?>">
            <i class="fa-solid fa-route w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Jornada do Aluno</span>
        </a>
        <?php endif; ?>
        <?php if ($showRelatoriosMenu): ?>
        <a href="<?= URL ?>/admin/relatorios" class="<?= $linkCls($cp === 'relatorios') ?>">
            <i class="fa-solid fa-chart-column w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Relatórios</span>
        </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Sistema -->
<?php if ($showSistemaGroup): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cp === 'sistema' ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/sistema" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-solid fa-gear w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Sistema</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="sistema" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="sistema-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="sistema-submenu" class="<?= $sistemaOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php if ($canViewSidebar(['avatares_alunos'])): ?>
        <a href="<?= URL ?>/admin/avatares-alunos" class="<?= $linkCls($cp === 'avatares_alunos') ?>">
            <i class="fa-regular fa-images w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Avatares dos Alunos</span>
        </a>
        <?php endif; ?>
        <?php if ($modOn('redacao_configuravel')): ?>
        <a href="<?= URL ?>/admin/redacao-configuravel" class="<?= $linkCls($cp === 'essays_config') ?>">
            <i class="fa-solid fa-sliders w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Configuração de Prompt</span>
        </a>
        <?php endif; ?>
        <?php if (($user['perfil_admin'] ?? '') === 'dev'): ?>
        <a href="<?= URL ?>/admin/dev/tickets" class="<?= $linkCls($cp === 'dev_tickets') ?>">
            <i class="fa-solid fa-ticket w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Tickets</span>
            <?php if ($openTicketsCount > 0): ?>
            <span class="ml-auto bg-red-500 text-white text-xs font-bold px-2 py-1 rounded-full sidebar-text"><?= (int) $openTicketsCount ?></span>
            <?php endif; ?>
        </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Usuários -->
<?php if ($showUsuariosGroup): ?>
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cp === 'gestao_usuarios' ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/gestao-usuarios" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-regular fa-user w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Usuários</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="usuarios" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="usuarios-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="usuarios-submenu" class="<?= $usuariosOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <a href="<?= URL ?>/admin/usuarios" class="<?= $linkCls($cp === 'usuarios') ?>">
            <i class="fa-solid fa-user-shield w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Administradores</span>
        </a>
        <a href="<?= URL ?>/admin/monitors" class="<?= $linkCls($cp === 'monitors') ?>">
            <i class="fa-regular fa-eye w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Monitores</span>
        </a>
        <a href="<?= URL ?>/admin/permissoes-perfis" class="<?= $linkCls($permissoesAtivo) ?>">
            <i class="fa-regular fa-id-card w-4 h-4 mr-3 flex-shrink-0"></i>
            <span class="sidebar-text text-sm">Perfis de Permissão</span>
        </a>
    </div>
</div>
<?php endif; ?>

<?php if ($canViewSidebar(['dev_settings', 'unidades', 'modo_manutencao', 'slider_dashboard', 'educamail_configurar'])): ?>
<!-- Z-Configuração: só direção e dev -->
<div class="menu-group">
    <div class="flex items-center rounded-xl <?= $cp === 'z_configuracao' ? 'bg-white/20' : '' ?>">
        <a href="<?= URL ?>/admin/z-configuracao" class="flex-1 flex items-center px-4 py-3 text-purple-100 hover:bg-white/20 hover:text-white rounded-xl transition-all duration-200">
            <i class="fa-solid fa-sliders w-5 h-5 mr-3"></i>
            <span class="sidebar-text">Z-Configuração</span>
        </a>
        <button type="button" data-csp-action="toggle-menu-group" data-csp-group="z-configuracao" class="px-3 py-3 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
            <svg id="z-configuracao-arrow" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </button>
    </div>
    <div id="z-configuracao-submenu" class="<?= $zConfigOpen ? '' : 'hidden' ?> ml-4 mt-1 space-y-1 border-l-2 border-white/20 pl-2">
        <?php if ($modOn('educamail') && $canViewSidebar(['educamail_configurar'])): ?>
        <a href="<?= URL ?>/admin/educamail" class="<?= $linkCls(str_starts_with((string) $cp, 'educamail') && $cp !== 'educamail_campanhas') ?>">
            <i class="fa-solid fa-envelope w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Integrações › E-mail</span>
        </a>
        <?php endif; ?>
        <?php if ($modOn('educa_site') && $canViewSidebar(['educa_site'])): ?>
        <a href="<?= URL ?>/admin/educa-site" class="<?= $linkCls($cp === 'educa_site') ?>">
            <i class="fa-solid fa-globe w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Educa Site</span>
        </a>
        <?php endif; ?>
        <?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('documentos_institucionais')): ?>
        <div class="flex items-center rounded-lg <?= $cp === 'documentos_institucionais' ? 'bg-white/20' : '' ?>">
            <a href="<?= URL ?>/admin/documentos-institucionais" class="flex-1 <?= $linkCls($cp === 'documentos_institucionais') ?>">
                <i class="fa-solid fa-file-shield w-4 h-4 mr-3 flex-shrink-0"></i>
                <span class="sidebar-text text-sm">Documentos Institucionais</span>
            </a>
            <?php if ((class_exists('LayoutHelper') && \App\Core\LayoutHelper::isModuleEnabled('processo_matricula') && $canViewSidebar(['processos_matricula'])) || $canViewSidebar(['modelos_documentos'])): ?>
            <button type="button" data-csp-click="toggleNestedMenu" data-csp-arg="documentos-institucionais" class="px-2 py-2 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
                <svg id="documentos-institucionais-arrow" class="w-3 h-3 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
            </button>
            <?php endif; ?>
        </div>
        <?php if ((class_exists('LayoutHelper') && \App\Core\LayoutHelper::isModuleEnabled('processo_matricula') && $canViewSidebar(['processos_matricula'])) || $canViewSidebar(['modelos_documentos'])): ?>
        <div id="documentos-institucionais-nested" class="<?= $documentosNestedOpen ? '' : 'hidden' ?> ml-6 mt-1 space-y-1 border-l border-white/20 pl-2">
            <?php if (class_exists('LayoutHelper') && \App\Core\LayoutHelper::isModuleEnabled('processo_matricula') && $canViewSidebar(['processos_matricula'])): ?>
            <a href="<?= URL ?>/admin/configuracao/assinatura-digital" class="<?= $linkCls($cp === 'assinatura_digital') ?>">
                <span class="sidebar-text text-sm">Assinatura Digital</span>
            </a>
            <?php endif; ?>
            <?php if ($canViewSidebar(['modelos_documentos'])): ?>
            <a href="<?= URL ?>/admin/modelos-documentos" class="<?= $linkCls($cp === 'modelos_documentos') ?>">
                <span class="sidebar-text text-sm">Layout de documentos</span>
            </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
        <div class="flex items-center rounded-lg <?= $cp === 'tudicoins_escola' ? 'bg-white/20' : '' ?>">
            <a href="<?= URL ?>/admin/tudicoins" class="flex-1 <?= $linkCls($cp === 'tudicoins_escola') ?>">
                <i class="fa-solid fa-wallet w-4 h-4 mr-3 flex-shrink-0"></i>
                <span class="sidebar-text text-sm">TudiCoins da Escola</span>
            </a>
            <button type="button" data-csp-click="toggleNestedMenu" data-csp-arg="tudicoins" class="px-2 py-2 text-purple-100 hover:text-white transition-colors" title="Expandir submenu">
                <svg id="tudicoins-arrow" class="w-3 h-3 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                </svg>
            </button>
        </div>
        <div id="tudicoins-nested" class="<?= $tudicoinsNestedOpen ? '' : 'hidden' ?> ml-6 mt-1 space-y-1 border-l border-white/20 pl-2">
            <a href="<?= URL ?>/admin/creditos/pacotes" class="<?= $linkCls($cp === 'creditos_pacotes') ?>">
                <span class="sidebar-text text-sm">Pacotes de TudiCoins</span>
            </a>
        </div>
        <?php if (($user['perfil_admin'] ?? '') === 'dev'): ?>
        <a href="<?= URL ?>/admin/dev" class="<?= $linkCls($cp === 'dev') ?>">
            <i class="fa-solid fa-code w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Dev Settings</span>
        </a>
        <?php endif; ?>
        <?php if ($canViewSidebar(['unidades'])): ?>
        <a href="<?= URL ?>/admin/unidades" class="<?= $linkCls($cp === 'unidades') ?>">
            <i class="fa-solid fa-building w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Instituição</span>
        </a>
        <?php endif; ?>
        <?php if ($canViewSidebar(['app_educa'])): ?>
        <a href="<?= URL ?>/admin/configuracoes/aplicativos/app-educa" class="<?= $linkCls(str_starts_with((string) $cp, 'app_educa') || $cp === 'aplicativos_app_educa') ?>">
            <i class="fa-solid fa-mobile-screen-button w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">App Educa</span>
        </a>
        <?php endif; ?>

        <?php if ($canViewSidebar(['modo_manutencao'])): ?>
        <a href="<?= URL ?>/admin/maintenance/painel" class="<?= $linkCls($cp === 'maintenance_panel') ?>">
            <i class="fa-solid fa-screwdriver-wrench w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Modo Manutenção</span>
        </a>
        <?php endif; ?>
        <?php if ($canViewSidebar(['slider_dashboard'])): ?>
        <a href="<?= URL ?>/admin/settings#slider-dashboard" class="<?= $linkCls($cp === 'settings') ?>">
            <i class="fa-solid fa-images w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Slider Dashboard</span>
        </a>
        <?php endif; ?>
        <?php if (($user['perfil_admin'] ?? '') === 'dev'): ?>
        <a href="<?= URL ?>/admin/dev/aparencia" class="<?= $linkCls($cp === 'layout_sistema') ?>">
            <i class="fa-solid fa-paintbrush w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Layout do Sistema</span>
        </a>
        <?php endif; ?>
        <?php if ($canViewSidebar(['resultados_finais']) && $modOn('resultados_finais')): ?>
        <a href="<?= URL ?>/admin/resultados-finais/layouts" class="<?= $linkCls($cp === 'layouts_documentos') ?>">
            <i class="fa-solid fa-table-columns w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Layouts</span>
        </a>
        <?php endif; ?>
        <?php if (($user['perfil_admin'] ?? '') === 'dev'): ?>
        <a href="<?= URL ?>/admin/configuracao/ui-modelos" class="<?= $linkCls($cp === 'ui_modelos') ?>">
            <i class="fa-solid fa-palette w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">UI Modelos</span>
        </a>
        <?php endif; ?>
        <?php
        $mostraZerarPopularEduca = false;
        try {
            $pdoMenuEduca = \App\Core\Database::getInstance()->getPdo();
            if ($pdoMenuEduca instanceof \PDO) {
                $mostraZerarPopularEduca = \App\Painel\Master\Services\LimparDadosEscolaEducaService::conexaoAtualPermitida($pdoMenuEduca);
            }
        } catch (\Throwable $e) {
            $mostraZerarPopularEduca = false;
        }
        ?>
        <?php if ($mostraZerarPopularEduca): ?>
        <a href="<?= URL ?>/admin/z-configuracao/zerar-popular" class="<?= $linkCls($cp === 'zerar_popular_educa') ?>">
            <i class="fa-solid fa-rotate-left w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Zerar e popular EM 2025</span>
        </a>
        <?php endif; ?>
        <?php if (\App\Modulos\Fechamento\Services\FechamentoService::escolaPermiteReinicioHomologacao()): ?>
        <a href="<?= URL ?>/admin/z-configuracao/reiniciar-homologacoes" class="<?= $linkCls($cp === 'reiniciar_homologacoes_educa') ?>">
            <i class="fa-solid fa-rotate w-4 h-4 mr-3"></i>
            <span class="sidebar-text text-sm">Reiniciar homologações</span>
        </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
