<?php

$defaultStudent = [
    'enabled' => false,
    'breakpoint' => 768,
    'layout' => 'bottom-navigation',
    'order' => ['header', 'content', 'bottom_nav', 'fab'],
    'components' => [
        'header' => true,
        'breadcrumb' => false,
        'sidebar' => false,
    ],
    'bottom_nav' => [
        'enabled' => true,
        'behavior' => 'fixed',
        'highlight_index' => 2,
        'items' => [
            ['label' => 'Inicial', 'route' => '/dashboard', 'icon' => 'home'],
            ['label' => 'Exercícios', 'route' => '/exercicios', 'icon' => 'books'],
            ['label' => 'Redações', 'route' => '/redacoes', 'icon' => 'pencil'],
        ],
    ],
    'fab' => [
        'enabled' => false,
        'action' => '',
    ],
    'appearance' => [
        'spacing' => 'compact',
        'font_size' => 'base',
        'density' => 'comfortable',
    ],
];

$defaultAdmin = [
    'enabled' => false,
    'breakpoint' => 768,
    'layout' => 'bottom-navigation',
    'order' => ['header', 'content', 'bottom_nav'],
    'components' => [
        'header' => true,
        'breadcrumb' => true,
        'sidebar' => false,
    ],
    'bottom_nav' => [
        'enabled' => true,
        'behavior' => 'fixed',
        'items' => [
            ['label' => 'Dashboard', 'route' => '/admin/dashboard', 'icon' => 'home'],
            ['label' => 'Alunos', 'route' => '/admin/students', 'icon' => 'users'],
            ['label' => 'Ocorrências', 'route' => '/admin/ocorrencias', 'icon' => 'alert'],
        ],
    ],
    'fab' => [
        'enabled' => false,
        'action' => '',
    ],
    'appearance' => [
        'spacing' => 'compact',
        'font_size' => 'base',
        'density' => 'comfortable',
    ],
];

$defaultProfessor = [
    'enabled' => false,
    'breakpoint' => 768,
    'layout' => 'bottom-navigation',
    'order' => ['header', 'content', 'bottom_nav', 'fab'],
    'components' => [
        'header' => true,
        'breadcrumb' => false,
        'sidebar' => false,
    ],
    'bottom_nav' => [
        'enabled' => true,
        'behavior' => 'fixed',
        'highlight_index' => 0,
        'items' => [
            ['label' => 'Inicial', 'route' => '/professor/dashboard', 'icon' => 'fas fa-home'],
            ['label' => 'Turmas', 'route' => '/professor/turmas', 'icon' => 'fas fa-users'],
            ['label' => 'Agenda', 'route' => '/professor/agenda', 'icon' => 'fas fa-calendar-alt'],
        ],
    ],
    'fab' => [
        'enabled' => false,
        'action' => '',
    ],
    'appearance' => [
        'spacing' => 'compact',
        'font_size' => 'base',
        'density' => 'comfortable',
    ],
];

$studentConfig = json_decode(\App\Core\LayoutHelper::get('mobile_layout_aluno', ''), true);
$professorConfig = json_decode(\App\Core\LayoutHelper::get('mobile_layout_professor', ''), true);
$adminConfig = json_decode(\App\Core\LayoutHelper::get('mobile_layout_admin', ''), true);
$studentConfig = is_array($studentConfig) ? array_replace_recursive($defaultStudent, $studentConfig) : $defaultStudent;
$professorConfig = is_array($professorConfig) ? array_replace_recursive($defaultProfessor, $professorConfig) : $defaultProfessor;
$adminConfig = is_array($adminConfig) ? array_replace_recursive($defaultAdmin, $adminConfig) : $defaultAdmin;

// Grade ilustrativa do admin (dashboard-gestao ainda não tem montagem Elementor).
$adminGradePadrao = [
    ['id' => 'kpi', 'label' => 'Alunos online · Alertas', 'modo' => '2'],
    ['id' => 'aulas', 'label' => 'Aulas ao vivo', 'modo' => '1'],
    ['id' => 'widgets', 'label' => 'Desempenho · Frequência', 'modo' => '2'],
];
$adminGradeSalva = $adminConfig['dashboard_grade'] ?? null;
if (is_array($adminGradeSalva)) {
    foreach ($adminGradePadrao as $i => $linhaPadrao) {
        foreach ($adminGradeSalva as $linhaSalva) {
            if (!is_array($linhaSalva)) {
                continue;
            }
            if (($linhaSalva['id'] ?? '') === $linhaPadrao['id'] && in_array((string) ($linhaSalva['modo'] ?? ''), ['1', '2'], true)) {
                $adminGradePadrao[$i]['modo'] = (string) $linhaSalva['modo'];
            }
        }
    }
}
$adminGrade = $adminGradePadrao;

$subabasMobile = [
    ['id' => 'aluno', 'label' => 'Painel do Aluno', 'icone' => 'fa-graduation-cap'],
    ['id' => 'professor', 'label' => 'Painel do Professor', 'icone' => 'fa-chalkboard-user'],
    ['id' => 'admin', 'label' => 'Painel do Admin', 'icone' => 'fa-gauge-high'],
];
$idsSubabaMobile = array_column($subabasMobile, 'id');
$perfilMobile = strtolower(trim((string) ($_GET['perfil'] ?? 'aluno')));
if (!in_array($perfilMobile, $idsSubabaMobile, true)) {
    $perfilMobile = 'aluno';
}

// Chaves curtas (legado) + Font Awesome — o footer do aluno/admin aceita os dois.
$iconeOpcoes = [
    'home' => 'Inicial',
    'books' => 'Estudo',
    'chat' => 'Chat',
    'pencil' => 'Redação',
    'game' => 'Jogos',
    'user' => 'Perfil',
    'users' => 'Alunos',
    'alert' => 'Alerta',
    'fas fa-home' => 'Casa',
    'fas fa-book' => 'Livro',
    'fas fa-book-open' => 'Livro aberto',
    'fas fa-graduation-cap' => 'Formação',
    'fas fa-chalkboard-user' => 'Professor',
    'fas fa-user-graduate' => 'Aluno',
    'fas fa-users' => 'Turma',
    'fas fa-user' => 'Usuário',
    'fas fa-user-friends' => 'Amigos',
    'fas fa-comment-dots' => 'Mensagens',
    'fas fa-comments' => 'Conversas',
    'fas fa-pen' => 'Caneta',
    'fas fa-pen-fancy' => 'Escrita',
    'fas fa-pencil-alt' => 'Lápis',
    'fas fa-file-alt' => 'Documento',
    'fas fa-file-lines' => 'Texto',
    'fas fa-clipboard-list' => 'Lista',
    'fas fa-list-check' => 'Tarefas',
    'fas fa-tasks' => 'Atividades',
    'fas fa-calendar-alt' => 'Calendário',
    'fas fa-calendar-day' => 'Agenda',
    'fas fa-clock' => 'Horário',
    'fas fa-bell' => 'Notificações',
    'fas fa-bullhorn' => 'Recados',
    'fas fa-envelope' => 'E-mail',
    'fas fa-star' => 'Estrela',
    'fas fa-heart' => 'Favorito',
    'fas fa-trophy' => 'Troféu',
    'fas fa-medal' => 'Medalha',
    'fas fa-gamepad' => 'Jogos',
    'fas fa-puzzle-piece' => 'Desafio',
    'fas fa-chart-line' => 'Desempenho',
    'fas fa-chart-bar' => 'Relatório',
    'fas fa-video' => 'Vídeo',
    'fas fa-play' => 'Assistir',
    'fas fa-headphones' => 'Áudio',
    'fas fa-music' => 'Música',
    'fas fa-image' => 'Imagem',
    'fas fa-camera' => 'Câmera',
    'fas fa-map-marker-alt' => 'Local',
    'fas fa-compass' => 'Explorar',
    'fas fa-search' => 'Buscar',
    'fas fa-lightbulb' => 'Ideia',
    'fas fa-robot' => 'IA',
    'fas fa-brain' => 'Estudar',
    'fas fa-flask' => 'Ciência',
    'fas fa-calculator' => 'Cálculo',
    'fas fa-globe' => 'Mundo',
    'fas fa-language' => 'Idiomas',
    'fas fa-newspaper' => 'Notícias',
    'fas fa-shop' => 'Loja',
    'fas fa-coins' => 'Moedas',
    'fas fa-wallet' => 'Carteira',
    'fas fa-cog' => 'Configurações',
    'fas fa-sliders' => 'Ajustes',
    'fas fa-gauge-high' => 'Painel',
    'fas fa-table' => 'Tabela',
    'fas fa-folder-open' => 'Pastas',
    'fas fa-cloud' => 'Nuvem',
    'fas fa-link' => 'Link',
    'fas fa-qrcode' => 'QR Code',
    'fas fa-mobile-screen' => 'Celular',
    'fas fa-plus' => 'Adicionar',
    'fas fa-circle-info' => 'Informação',
    'fas fa-circle-question' => 'Ajuda',
    'fas fa-triangle-exclamation' => 'Alerta',
    'fas fa-circle-check' => 'Concluído',
    'fas fa-sign-out-alt' => 'Sair',
];

$previewPrimary = \App\Core\LayoutHelper::getButtonPrimaryColor();
if (!is_string($previewPrimary) || !preg_match('/^#[0-9A-Fa-f]{3,8}$/', $previewPrimary)) {
    $previewPrimary = '#4f46e5';
}

// Prévia real da tela inicial do aluno (mesmos partials do portal, com dados fictícios).
$dashboard_preview = true;
$primary_color = $previewPrimary;
$stats = [
    'total_exercicios_realizados' => 12,
    'total_redacoes' => 3,
    'total_interacoes_chat' => 8,
    'media_acertos' => 74,
];
$limites_diarios = [
    'exercicios' => ['usado' => 2, 'limite' => 10],
    'tema' => ['usado' => 1, 'limite' => 3],
    'correcao' => ['usado' => 0, 'limite' => 5],
    'chat' => ['usado' => 3, 'limite' => 10],
];
$jornadas_abertas_count = 2;
$mural_recados_nao_lidos_count = 1;
$mural_recados_nao_vistos = [['id' => 1], ['id' => 2]];
$jornada_redacao_pendentes_count = 4;
$dashboard_async = false;
$jornadas_habilitadas = true;
$jornadas_ativas = [];
$aulas_online = [];
$dashboard_sliders = [];
$provas_para_fazer = [];
$minicursos_andamento = [];
$agenda_eventos = [];
$agenda_ano = (int) date('Y');
$agenda_mes = (int) date('n');
$aluno = ['turma_id' => 0, 'turma_nome' => '1A'];
$montagem_layout = \App\Dominio\Escola\Services\MontagemDashboardService::lerLayoutAluno();
$montagem_layout_professor = \App\Dominio\Escola\Services\MontagemDashboardService::lerLayoutProfessor();
// Salvar o mobile não pode ligar a tela montada: o campo da montagem só vai junto
// quando a escola já tem montagem v2 ou mexe na grade nesta tela.
$montagem_v2_aluno = \App\Dominio\Escola\Services\MontagemDashboardService::montagemV2Ativa('aluno');
$montagem_v2_professor = \App\Dominio\Escola\Services\MontagemDashboardService::montagemV2Ativa('professor');

$nomesWidgetsAluno = [];
foreach (\App\Dominio\Escola\Services\MontagemDashboardService::catalogo('aluno') as $itemCat) {
    $nomesWidgetsAluno[(string) ($itemCat['chave'] ?? '')] = (string) ($itemCat['nome'] ?? $itemCat['chave']);
}
$nomesWidgetsProfessor = [];
foreach (\App\Dominio\Escola\Services\MontagemDashboardService::catalogo('professor') as $itemCat) {
    $nomesWidgetsProfessor[(string) ($itemCat['chave'] ?? '')] = (string) ($itemCat['nome'] ?? $itemCat['chave']);
}

$lmModoLinha = static function (array $linha): string {
    $cols = $linha['colunas'] ?? [];
    if (!is_array($cols) || count($cols) <= 1) {
        return '1';
    }
    return '2';
};
?>

<?php $aba_aparencia = 'mobile'; include __DIR__ . '/_aparencia_abas.php'; ?>

<div class="mb-6" role="tablist" aria-label="Perfis layout mobile">
    <div class="inline-flex flex-wrap p-1 rounded-xl bg-gray-100 gap-1">
        <?php foreach ($subabasMobile as $sub): ?>
            <?php
            $ativa = $perfilMobile === $sub['id'];
            $href = URL . '/admin/dev/aparencia/layout-mobile' . ($sub['id'] === 'aluno' ? '' : '?perfil=' . rawurlencode($sub['id']));
            ?>
            <a href="<?= htmlspecialchars($href) ?>"
               role="tab"
               aria-selected="<?= $ativa ? 'true' : 'false' ?>"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-colors <?= $ativa ? 'bg-primary text-primary shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-white/70' ?>">
                <i class="fa-solid <?= htmlspecialchars($sub['icone']) ?> text-xs <?= $ativa ? '' : 'text-gray-400' ?>" aria-hidden="true"></i>
                <?= htmlspecialchars($sub['label']) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<style>
.lm-layout { display: flex; flex-direction: column; gap: 1.5rem; }
@media (min-width: 1100px) {
    .lm-layout { flex-direction: row; align-items: flex-start; }
    .lm-form { flex: 1 1 auto; min-width: 0; }
    .lm-preview { flex: 0 0 340px; width: 340px; }
}
.lm-fields { display: grid; grid-template-columns: 1fr; gap: 1rem; }
@media (min-width: 640px) {
    .lm-fields { grid-template-columns: 1fr 1fr; }
}
.lm-field label { display: block; font-size: 0.875rem; font-weight: 500; color: #374151; margin-bottom: 0.25rem; }
.lm-field input[type="number"],
.lm-field input[type="text"],
.lm-field select {
    width: 100%;
    border: 1px solid #d1d5db;
    border-radius: 0.5rem;
    padding: 0.5rem 0.75rem;
    font-size: 0.875rem;
    background: #fff;
}
.lm-phone {
    width: 320px;
    margin: 0 auto;
    border-radius: 2rem;
    border: 10px solid #1e293b;
    background: #1e293b;
    box-shadow: 0 20px 40px rgba(15, 23, 42, 0.25);
    overflow: hidden;
}
.lm-phone-screen {
    background: #f1f5f9;
    height: 580px;
    display: flex;
    flex-direction: column;
    position: relative;
    overflow: hidden;
}
.lm-phone-notch, .lm-phone-home {
    display: flex;
    justify-content: center;
    padding: 0.5rem 0 0.25rem;
    background: #1e293b;
}
.lm-phone-notch span, .lm-phone-home span {
    display: block;
    height: 6px;
    border-radius: 999px;
    background: #475569;
}
.lm-phone-notch span { width: 5rem; }
.lm-phone-home span { width: 2.5rem; }
.lm-checks { display: flex; flex-wrap: wrap; gap: 0.75rem 1rem; font-size: 0.875rem; color: #374151; }
.lm-checks label { display: inline-flex; align-items: center; gap: 0.5rem; }
.lm-footer-row {
    border: 1px solid #e5e7eb;
    background: #f9fafb;
    border-radius: 0.75rem;
    padding: 0.75rem;
}
.lm-footer-row.is-hi { border-color: #a5b4fc; background: #eef2ff; }
.lm-footer-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 0.5rem;
}
@media (min-width: 768px) {
    .lm-footer-grid { grid-template-columns: 1.1fr 1.4fr 1fr auto; align-items: end; }
}
.lm-footer-actions { display: flex; flex-wrap: wrap; gap: 0.25rem; align-items: center; }
.lm-footer-actions button {
    border: 1px solid #d1d5db;
    background: #fff;
    border-radius: 0.5rem;
    padding: 0.35rem 0.5rem;
    font-size: 0.75rem;
    color: #4b5563;
    line-height: 1;
}
.lm-footer-actions button.danger { border-color: #fecaca; color: #dc2626; }
.lm-footer-actions button.hi { border-color: #a5b4fc; background: #e0e7ff; color: #3730a3; }
.lm-icon-pick {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    width: 100%;
    border: 1px solid #d1d5db;
    border-radius: 0.5rem;
    padding: 0.35rem 0.5rem;
    font-size: 0.875rem;
    background: #fff;
    color: #374151;
    cursor: pointer;
    text-align: left;
}
.lm-icon-pick:hover { border-color: #a5b4fc; background: #f8fafc; }
.lm-icon-pick i { width: 1.25rem; text-align: center; color: #4f46e5; }
.lm-icon-modal {
    position: fixed;
    inset: 0;
    z-index: 80;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 1rem;
}
.lm-icon-modal.is-open { display: flex; }
.lm-icon-modal-backdrop {
    position: absolute;
    inset: 0;
    background: rgba(15, 23, 42, 0.45);
}
.lm-icon-modal-panel {
    position: relative;
    width: min(40rem, 100%);
    max-height: 80vh;
    background: #fff;
    border-radius: 0.875rem;
    box-shadow: 0 20px 40px rgba(15, 23, 42, 0.25);
    display: flex;
    flex-direction: column;
    overflow: hidden;
}
.lm-icon-modal-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.875rem 1rem;
    border-bottom: 1px solid #e5e7eb;
}
.lm-icon-modal-head h4 { margin: 0; font-size: 1rem; font-weight: 600; color: #111827; }
.lm-icon-modal-search {
    width: 100%;
    border: 1px solid #d1d5db;
    border-radius: 0.5rem;
    padding: 0.5rem 0.75rem;
    font-size: 0.875rem;
}
.lm-icon-modal-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.5rem;
    padding: 1rem;
    overflow-y: auto;
}
@media (min-width: 640px) {
    .lm-icon-modal-grid { grid-template-columns: repeat(5, minmax(0, 1fr)); }
}
.lm-icon-option {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    padding: 0.75rem 0.5rem;
    border: 1px solid #e5e7eb;
    border-radius: 0.75rem;
    background: #fff;
    color: #4b5563;
    font-size: 0.7rem;
    line-height: 1.2;
    text-align: center;
    cursor: pointer;
}
.lm-icon-option:hover, .lm-icon-option.is-selected {
    border-color: #a5b4fc;
    background: #eef2ff;
    color: #3730a3;
}
.lm-icon-option i { font-size: 1.15rem; }
.lm-icon-option span { display: block; width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.lm-aluno-dash {
    flex: 1 1 auto;
    min-height: 0;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 0.5rem;
    background: #f1f5f9;
    -webkit-overflow-scrolling: touch;
    touch-action: pan-y;
    /* Força aparência de telefone: Tailwind sm:/md: usa a janela do admin, não o frame. */
    font-size: 13px;
    cursor: grab;
}
.lm-aluno-dash:active { cursor: grabbing; }
.lm-aluno-dash .montagem-dash-root {
    container-type: inline-size;
    container-name: montagem-dash;
    width: 100%;
}
.lm-aluno-dash .montagem-linha-dash {
    gap: 0.5rem !important;
    margin-bottom: 0.5rem !important;
}
.lm-aluno-dash .montagem-col {
    min-width: 0 !important;
    gap: 0.5rem;
}
/* Prévia interativa: rolar ok; links/botões não navegam. */
.lm-aluno-dash a,
.lm-aluno-dash button,
.lm-aluno-dash [onclick] { pointer-events: none; }
.lm-aluno-dash .text-xl,
.lm-aluno-dash .sm\:text-3xl,
.lm-aluno-dash .text-3xl { font-size: 1.1rem !important; line-height: 1.15 !important; }
.lm-aluno-dash .sm\:text-sm,
.lm-aluno-dash .text-sm { font-size: 0.65rem !important; }
.lm-aluno-dash .text-xs { font-size: 0.6rem !important; }
.lm-aluno-dash .p-4,
.lm-aluno-dash .sm\:p-6 { padding: 0.65rem !important; }
.lm-aluno-dash .rounded-2xl,
.lm-aluno-dash .sm\:rounded-2xl { border-radius: 0.75rem !important; }
.lm-aluno-dash .sm\:w-12,
.lm-aluno-dash .w-12 { width: 1.75rem !important; height: 1.75rem !important; }
.lm-aluno-dash .sm\:h-12,
.lm-aluno-dash .h-12 { width: 1.75rem !important; height: 1.75rem !important; }
.lm-aluno-dash .sm\:w-6,
.lm-aluno-dash .w-6 { width: 0.9rem !important; height: 0.9rem !important; }
.lm-aluno-dash .sm\:h-6,
.lm-aluno-dash .h-6 { width: 0.9rem !important; height: 0.9rem !important; }
.lm-aluno-dash .sm\:pt-4 { padding-top: 0.5rem !important; }
.lm-aluno-dash .sm\:mt-1 { margin-top: 0.1rem !important; }
.lm-aluno-dash .sm\:h-2 { height: 0.3rem !important; }
.lm-aluno-dash .space-y-4 > :not([hidden]) ~ :not([hidden]) { margin-top: 0.5rem !important; }
.lm-preview { flex: 0 0 340px; width: 340px; }
.lm-grade {
    border: 1px solid #e5e7eb;
    border-radius: 0.75rem;
    background: #f8fafc;
    padding: 0.875rem;
}
.lm-grade-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.625rem 0;
    border-bottom: 1px solid #e5e7eb;
}
.lm-grade-row:last-child { border-bottom: 0; padding-bottom: 0; }
.lm-grade-row:first-child { padding-top: 0; }
.lm-grade-widgets { font-size: 0.8125rem; color: #374151; min-width: 0; flex: 1 1 12rem; }
.lm-grade-widgets strong { display: block; font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.04em; color: #6b7280; margin-bottom: 0.15rem; }
.lm-grade-actions { display: inline-flex; gap: 0.35rem; flex-shrink: 0; }
.lm-grade-actions button {
    border: 1px solid #d1d5db;
    background: #fff;
    border-radius: 0.5rem;
    padding: 0.3rem 0.55rem;
    font-size: 0.7rem;
    font-weight: 600;
    color: #4b5563;
    cursor: pointer;
}
.lm-grade-actions button.is-on {
    border-color: #a5b4fc;
    background: #eef2ff;
    color: #3730a3;
}
/* Prévia: força 1 ou 2 por linha conforme o editor da grade. */
.lm-aluno-dash .montagem-linha-dash[data-lm-cols="1"] .montagem-col,
.lm-aluno-dash .montagem-linha-dash[data-lm-cols="1"] [class*="montagem-col-"],
.lm-aluno-dash .montagem-linha-dash-prof[data-lm-cols="1"] .montagem-col-prof,
.lm-aluno-dash .montagem-linha-dash-prof[data-lm-cols="1"] [class*="montagem-col-prof-"] {
    grid-column: span 12 !important;
}
.lm-aluno-dash .montagem-linha-dash[data-lm-cols="2"] .montagem-col,
.lm-aluno-dash .montagem-linha-dash[data-lm-cols="2"] [class*="montagem-col-"],
.lm-aluno-dash .montagem-linha-dash-prof[data-lm-cols="2"] .montagem-col-prof,
.lm-aluno-dash .montagem-linha-dash-prof[data-lm-cols="2"] [class*="montagem-col-prof-"] {
    grid-column: span 6 !important;
}
/* Professor: força grid 12 colunas e resumo empilhado na prévia do telefone. */
.lm-aluno-dash .montagem-dash-root-prof {
    container-type: inline-size;
    container-name: montagem-dash-prof;
    width: 100%;
}
.lm-aluno-dash .montagem-linha-dash-prof {
    display: grid !important;
    grid-template-columns: repeat(12, minmax(0, 1fr)) !important;
    gap: 0.5rem !important;
    margin-bottom: 0.5rem !important;
}
.lm-aluno-dash .prof-resumo-grid {
    grid-template-columns: minmax(0, 1fr) !important;
    gap: 0.5rem !important;
}
.lm-aluno-dash .prof-resumo-card { padding: 0.65rem 0.75rem !important; }
.lm-aluno-dash .prof-resumo-card .prof-resumo-value { font-size: 1.2rem !important; }
.lm-aluno-dash .prof-resumo-card .prof-resumo-icon { width: 1.75rem !important; height: 1.75rem !important; }
.lm-aluno-dash .prof-resumo-card .prof-resumo-icon svg { width: 0.9rem !important; height: 0.9rem !important; }
</style>

<div class="bg-white rounded-xl shadow-lg p-6 w-full mb-6">
    <h2 class="text-lg font-semibold text-gray-900">Layout Mobile</h2>
    <p class="text-sm text-gray-600 mt-1">Configure o layout mobile e monte o footer (bottom bar) com prévia visual — sem editar JSON.</p>
</div>

<form id="layout-mobile-form" method="post" action="<?= URL ?>/admin/dev/layout/save" class="space-y-6">
    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
    <input type="hidden" name="layout_mobile_retorno" value="<?= htmlspecialchars($perfilMobile) ?>">
    <input type="hidden" name="config[mobile_layout_aluno]" id="mobile_layout_aluno_json" value="">
    <input type="hidden" name="config[mobile_layout_professor]" id="mobile_layout_professor_json" value="">
    <input type="hidden" name="config[mobile_layout_admin]" id="mobile_layout_admin_json" value="">
    <input type="hidden" name="config[dashboard_montagem_aluno]" id="dashboard_montagem_aluno_json" <?= $montagem_v2_aluno ? '' : 'disabled' ?> value="<?= htmlspecialchars(json_encode($montagem_layout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="config[dashboard_montagem_professor]" id="dashboard_montagem_professor_json" <?= $montagem_v2_professor ? '' : 'disabled' ?> value="<?= htmlspecialchars(json_encode($montagem_layout_professor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" id="aluno_bottom_nav_items" value="<?= htmlspecialchars(json_encode($studentConfig['bottom_nav']['items'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
    <input type="hidden" id="professor_bottom_nav_items" value="<?= htmlspecialchars(json_encode($professorConfig['bottom_nav']['items'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
    <input type="hidden" id="admin_bottom_nav_items" value="<?= htmlspecialchars(json_encode($adminConfig['bottom_nav']['items'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">

    <!-- ALUNO -->
    <div class="bg-white rounded-xl shadow-lg p-6 w-full <?= $perfilMobile === 'aluno' ? '' : 'hidden' ?>" data-lm-panel="aluno">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
            <div>
                <h3 class="text-base font-semibold text-gray-900">Painel do Aluno</h3>
                <p class="text-sm text-gray-500 mt-0.5">Prévia do celular + itens do footer.</p>
            </div>
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" id="aluno_enabled" class="h-4 w-4 text-indigo-600 rounded" <?= !empty($studentConfig['enabled']) ? 'checked' : '' ?>>
                Ativar layout mobile
            </label>
        </div>

        <div class="lm-layout">
            <div class="lm-form space-y-4">
                <div class="lm-fields">
                    <div class="lm-field">
                        <label for="aluno_breakpoint">Breakpoint (px)</label>
                        <input type="number" id="aluno_breakpoint" value="<?= (int) $studentConfig['breakpoint'] ?>">
                    </div>
                    <div class="lm-field">
                        <label for="aluno_layout">Layout padrão</label>
                        <select id="aluno_layout">
                            <option value="sidebar" <?= $studentConfig['layout'] === 'sidebar' ? 'selected' : '' ?>>Sidebar</option>
                            <option value="bottom-navigation" <?= $studentConfig['layout'] === 'bottom-navigation' ? 'selected' : '' ?>>Bottom Navigation</option>
                            <option value="drawer" <?= $studentConfig['layout'] === 'drawer' ? 'selected' : '' ?>>Drawer</option>
                        </select>
                    </div>
                    <div class="lm-field">
                        <label for="aluno_spacing">Espaçamento</label>
                        <select id="aluno_spacing">
                            <option value="compact" <?= ($studentConfig['appearance']['spacing'] ?? '') === 'compact' ? 'selected' : '' ?>>Compacto</option>
                            <option value="comfortable" <?= ($studentConfig['appearance']['spacing'] ?? '') === 'comfortable' ? 'selected' : '' ?>>Confortável</option>
                        </select>
                    </div>
                    <div class="lm-field">
                        <label for="aluno_font_size">Tamanho da fonte</label>
                        <select id="aluno_font_size">
                            <option value="sm" <?= ($studentConfig['appearance']['font_size'] ?? '') === 'sm' ? 'selected' : '' ?>>Pequena</option>
                            <option value="base" <?= ($studentConfig['appearance']['font_size'] ?? '') === 'base' ? 'selected' : '' ?>>Normal</option>
                            <option value="lg" <?= ($studentConfig['appearance']['font_size'] ?? '') === 'lg' ? 'selected' : '' ?>>Grande</option>
                        </select>
                    </div>
                </div>

                <div class="lm-checks">
                    <label><input type="checkbox" id="aluno_show_header" class="h-4 w-4 rounded text-indigo-600" <?= !empty($studentConfig['components']['header']) ? 'checked' : '' ?>> Mostrar header</label>
                    <label><input type="checkbox" id="aluno_show_breadcrumb" class="h-4 w-4 rounded text-indigo-600" <?= !empty($studentConfig['components']['breadcrumb']) ? 'checked' : '' ?>> Mostrar breadcrumb</label>
                    <label><input type="checkbox" id="aluno_show_sidebar" class="h-4 w-4 rounded text-indigo-600" <?= !empty($studentConfig['components']['sidebar']) ? 'checked' : '' ?>> Mostrar sidebar</label>
                    <label><input type="checkbox" id="aluno_bottom_nav_enabled" class="h-4 w-4 rounded text-indigo-600" <?= !empty($studentConfig['bottom_nav']['enabled']) ? 'checked' : '' ?>> Ativar Bottom Bar</label>
                    <label><input type="checkbox" id="aluno_fab_enabled" class="h-4 w-4 rounded text-indigo-600" <?= !empty($studentConfig['fab']['enabled']) ? 'checked' : '' ?>> Ativar FAB</label>
                </div>

                <div class="lm-grade" id="aluno-grade-editor" data-perfil="aluno" data-preview="#aluno-pv-content">
                    <div class="flex flex-wrap items-start justify-between gap-2 mb-2">
                        <div>
                            <h4 class="text-sm font-semibold text-gray-900">Grade dos cards</h4>
                            <p class="text-xs text-gray-500">Por linha: 1 card (largura total) ou 2 cards lado a lado. Vale no app e na prévia.</p>
                        </div>
                        <a href="<?= URL ?>/admin/dev/aparencia/dashboard/aluno" class="text-xs text-indigo-600 hover:underline">Montagem completa →</a>
                    </div>
                    <?php foreach (($montagem_layout['linhas'] ?? []) as $idxLinhaGrade => $linhaGrade): ?>
                        <?php
                        $widgetsLinha = [];
                        foreach (($linhaGrade['colunas'] ?? []) as $colGrade) {
                            foreach (($colGrade['widgets'] ?? []) as $wGrade) {
                                $wGrade = (string) $wGrade;
                                if ($wGrade !== '') {
                                    $widgetsLinha[] = $nomesWidgetsAluno[$wGrade] ?? $wGrade;
                                }
                            }
                        }
                        if ($widgetsLinha === []) {
                            continue;
                        }
                        $modoLinha = $lmModoLinha($linhaGrade);
                        ?>
                        <div class="lm-grade-row" data-linha="<?= (int) $idxLinhaGrade ?>" data-modo="<?= htmlspecialchars($modoLinha) ?>">
                            <div class="lm-grade-widgets">
                                <strong>Linha <?= (int) $idxLinhaGrade + 1 ?></strong>
                                <?= htmlspecialchars(implode(' · ', $widgetsLinha)) ?>
                            </div>
                            <div class="lm-grade-actions">
                                <button type="button" data-modo-btn="1" class="<?= $modoLinha === '1' ? 'is-on' : '' ?>">1 card</button>
                                <button type="button" data-modo-btn="2" class="<?= $modoLinha === '2' ? 'is-on' : '' ?>">2 cards</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="lm-fields">
                    <div class="lm-field">
                        <label for="aluno_bottom_nav_highlight_index">Botão em destaque (índice)</label>
                        <input type="number" id="aluno_bottom_nav_highlight_index" min="0" max="9" value="<?= (int) ($studentConfig['bottom_nav']['highlight_index'] ?? 2) ?>" style="width:6rem">
                        <p class="text-xs text-gray-500 mt-1">0 = primeiro. O item ganha círculo com a cor da escola.</p>
                    </div>
                    <div class="lm-field">
                        <label for="aluno_fab_action">Ação do FAB (rota)</label>
                        <input type="text" id="aluno_fab_action" value="<?= htmlspecialchars((string) ($studentConfig['fab']['action'] ?? '')) ?>" placeholder="/chat">
                    </div>
                </div>

                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <div>
                            <h4 class="text-sm font-semibold text-gray-900">Itens do footer</h4>
                            <p class="text-xs text-gray-500">Recomendado: 5 itens. Use ↑ ↓ para reordenar.</p>
                        </div>
                        <button type="button" id="aluno-add-footer-item" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i> Adicionar
                        </button>
                    </div>
                    <div id="aluno-footer-editor" class="space-y-2" data-prefix="aluno"></div>
                </div>
            </div>

            <div class="lm-preview">
                <div class="lg:sticky lg:top-4">
                    <p class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-2">Prévia mobile</p>
                    <div class="lm-phone">
                        <div class="lm-phone-notch"><span></span></div>
                        <div id="aluno-mobile-preview" class="lm-phone-screen" style="--pv-primary: <?= htmlspecialchars($previewPrimary, ENT_QUOTES, 'UTF-8') ?>">
                            <div id="aluno-pv-header" class="bg-white border-b border-gray-200 px-3 py-2.5 flex items-center gap-2 shrink-0">
                                <span class="w-7 h-7 rounded-full bg-indigo-100 text-indigo-700 text-[10px] font-bold flex items-center justify-center">AL</span>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-gray-900 truncate">Portal do aluno</p>
                                    <p class="text-[10px] text-gray-400">Prévia</p>
                                </div>
                            </div>
                            <div id="aluno-pv-breadcrumb" class="hidden px-3 py-1.5 text-[10px] text-gray-400 bg-white border-b border-gray-100">Início / Dashboard</div>
                            <div id="aluno-pv-content" class="lm-aluno-dash">
                                <?php
                                $widgetsDir = dirname(__DIR__, 3) . '/Aluno/Views/partials/dashboard';
                                if (is_file($widgetsDir . '/montagem-render.php')) {
                                    include $widgetsDir . '/montagem-render.php';
                                }
                                ?>
                            </div>
                            <div id="aluno-pv-fab" class="hidden absolute bottom-20 right-3 w-10 h-10 rounded-full bg-indigo-600 text-white flex items-center justify-center shadow-lg text-lg leading-none">+</div>
                            <div id="aluno-pv-footer" class="bg-white border-t border-gray-200 px-1 py-1.5 flex items-stretch justify-center gap-0 shrink-0"></div>
                        </div>
                        <div class="lm-phone-home"><span></span></div>
                    </div>
                    <p class="text-[11px] text-gray-400 text-center mt-2">Role a prévia para ver o restante · cards em 2 por linha no celular.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- PROFESSOR -->
    <div class="bg-white rounded-xl shadow-lg p-6 w-full <?= $perfilMobile === 'professor' ? '' : 'hidden' ?>" data-lm-panel="professor">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
            <div>
                <h3 class="text-base font-semibold text-gray-900">Painel do Professor</h3>
                <p class="text-sm text-gray-500 mt-0.5">Prévia do celular + itens do footer.</p>
            </div>
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" id="professor_enabled" class="h-4 w-4 text-indigo-600 rounded" <?= !empty($professorConfig['enabled']) ? 'checked' : '' ?>>
                Ativar layout mobile
            </label>
        </div>

        <div class="lm-layout">
            <div class="lm-form space-y-4">
                <div class="lm-fields">
                    <div class="lm-field">
                        <label for="professor_breakpoint">Breakpoint (px)</label>
                        <input type="number" id="professor_breakpoint" value="<?= (int) $professorConfig['breakpoint'] ?>">
                    </div>
                    <div class="lm-field">
                        <label for="professor_layout">Layout padrão</label>
                        <select id="professor_layout">
                            <option value="sidebar" <?= $professorConfig['layout'] === 'sidebar' ? 'selected' : '' ?>>Sidebar</option>
                            <option value="bottom-navigation" <?= $professorConfig['layout'] === 'bottom-navigation' ? 'selected' : '' ?>>Bottom Navigation</option>
                            <option value="drawer" <?= $professorConfig['layout'] === 'drawer' ? 'selected' : '' ?>>Drawer</option>
                        </select>
                    </div>
                    <div class="lm-field">
                        <label for="professor_spacing">Espaçamento</label>
                        <select id="professor_spacing">
                            <option value="compact" <?= ($professorConfig['appearance']['spacing'] ?? '') === 'compact' ? 'selected' : '' ?>>Compacto</option>
                            <option value="comfortable" <?= ($professorConfig['appearance']['spacing'] ?? '') === 'comfortable' ? 'selected' : '' ?>>Confortável</option>
                        </select>
                    </div>
                    <div class="lm-field">
                        <label for="professor_font_size">Tamanho da fonte</label>
                        <select id="professor_font_size">
                            <option value="sm" <?= ($professorConfig['appearance']['font_size'] ?? '') === 'sm' ? 'selected' : '' ?>>Pequena</option>
                            <option value="base" <?= ($professorConfig['appearance']['font_size'] ?? '') === 'base' ? 'selected' : '' ?>>Normal</option>
                            <option value="lg" <?= ($professorConfig['appearance']['font_size'] ?? '') === 'lg' ? 'selected' : '' ?>>Grande</option>
                        </select>
                    </div>
                </div>

                <div class="lm-checks">
                    <label><input type="checkbox" id="professor_show_header" class="h-4 w-4 rounded text-indigo-600" <?= !empty($professorConfig['components']['header']) ? 'checked' : '' ?>> Mostrar header</label>
                    <label><input type="checkbox" id="professor_show_breadcrumb" class="h-4 w-4 rounded text-indigo-600" <?= !empty($professorConfig['components']['breadcrumb']) ? 'checked' : '' ?>> Mostrar breadcrumb</label>
                    <label><input type="checkbox" id="professor_show_sidebar" class="h-4 w-4 rounded text-indigo-600" <?= !empty($professorConfig['components']['sidebar']) ? 'checked' : '' ?>> Mostrar sidebar</label>
                    <label><input type="checkbox" id="professor_bottom_nav_enabled" class="h-4 w-4 rounded text-indigo-600" <?= !empty($professorConfig['bottom_nav']['enabled']) ? 'checked' : '' ?>> Ativar Bottom Bar</label>
                    <label><input type="checkbox" id="professor_fab_enabled" class="h-4 w-4 rounded text-indigo-600" <?= !empty($professorConfig['fab']['enabled']) ? 'checked' : '' ?>> Ativar FAB</label>
                </div>

                <div class="lm-grade" id="professor-grade-editor" data-perfil="professor" data-preview="#professor-pv-content">
                    <div class="flex flex-wrap items-start justify-between gap-2 mb-2">
                        <div>
                            <h4 class="text-sm font-semibold text-gray-900">Grade dos cards</h4>
                            <p class="text-xs text-gray-500">Por linha: 1 card (largura total) ou 2 cards lado a lado. Vale no app e na prévia.</p>
                        </div>
                        <a href="<?= URL ?>/admin/dev/aparencia/dashboard/professor" class="text-xs text-indigo-600 hover:underline">Montagem completa →</a>
                    </div>
                    <?php foreach (($montagem_layout_professor['linhas'] ?? []) as $idxLinhaGrade => $linhaGrade): ?>
                        <?php
                        $widgetsLinha = [];
                        foreach (($linhaGrade['colunas'] ?? []) as $colGrade) {
                            foreach (($colGrade['widgets'] ?? []) as $wGrade) {
                                $wGrade = (string) $wGrade;
                                if ($wGrade !== '') {
                                    $widgetsLinha[] = $nomesWidgetsProfessor[$wGrade] ?? $wGrade;
                                }
                            }
                        }
                        if ($widgetsLinha === []) {
                            continue;
                        }
                        $modoLinha = $lmModoLinha($linhaGrade);
                        ?>
                        <div class="lm-grade-row" data-linha="<?= (int) $idxLinhaGrade ?>" data-modo="<?= htmlspecialchars($modoLinha) ?>">
                            <div class="lm-grade-widgets">
                                <strong>Linha <?= (int) $idxLinhaGrade + 1 ?></strong>
                                <?= htmlspecialchars(implode(' · ', $widgetsLinha)) ?>
                            </div>
                            <div class="lm-grade-actions">
                                <button type="button" data-modo-btn="1" class="<?= $modoLinha === '1' ? 'is-on' : '' ?>">1 card</button>
                                <button type="button" data-modo-btn="2" class="<?= $modoLinha === '2' ? 'is-on' : '' ?>">2 cards</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="lm-fields">
                    <div class="lm-field">
                        <label for="professor_bottom_nav_highlight_index">Botão em destaque (índice)</label>
                        <input type="number" id="professor_bottom_nav_highlight_index" min="0" max="9" value="<?= (int) ($professorConfig['bottom_nav']['highlight_index'] ?? 0) ?>" style="width:6rem">
                        <p class="text-xs text-gray-500 mt-1">0 = primeiro. O item ganha círculo com a cor da escola.</p>
                    </div>
                    <div class="lm-field">
                        <label for="professor_fab_action">Ação do FAB (rota)</label>
                        <input type="text" id="professor_fab_action" value="<?= htmlspecialchars((string) ($professorConfig['fab']['action'] ?? '')) ?>" placeholder="/professor/turmas">
                    </div>
                </div>

                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <div>
                            <h4 class="text-sm font-semibold text-gray-900">Itens do footer</h4>
                            <p class="text-xs text-gray-500">Recomendado: 5 itens. Use ↑ ↓ para reordenar.</p>
                        </div>
                        <button type="button" id="professor-add-footer-item" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i> Adicionar
                        </button>
                    </div>
                    <div id="professor-footer-editor" class="space-y-2" data-prefix="professor"></div>
                </div>
            </div>

            <div class="lm-preview">
                <div class="lg:sticky lg:top-4">
                    <p class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-2">Prévia mobile</p>
                    <div class="lm-phone">
                        <div class="lm-phone-notch"><span></span></div>
                        <div id="professor-mobile-preview" class="lm-phone-screen" style="--pv-primary: <?= htmlspecialchars($previewPrimary, ENT_QUOTES, 'UTF-8') ?>">
                            <div id="professor-pv-header" class="bg-white border-b border-gray-200 px-3 py-2.5 flex items-center gap-2 shrink-0">
                                <span class="w-7 h-7 rounded-full bg-emerald-100 text-emerald-700 text-[10px] font-bold flex items-center justify-center">PR</span>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-gray-900 truncate">Portal do professor</p>
                                    <p class="text-[10px] text-gray-400">Prévia</p>
                                </div>
                            </div>
                            <div id="professor-pv-breadcrumb" class="hidden px-3 py-1.5 text-[10px] text-gray-400 bg-white border-b border-gray-100">Início / Dashboard</div>
                            <div id="professor-pv-content" class="lm-aluno-dash">
                                <?php
                                $dashboard_preview = true;
                                $stats = [
                                    'total_jornadas' => 12,
                                    'jornadas_aguardando' => 3,
                                    'jornadas_em_andamento' => 5,
                                    'jornadas_concluidas' => 4,
                                    'total_realizou_jornada' => 80,
                                    'total_nao_realizou_jornada' => 20,
                                    'total_turmas' => 4,
                                    'pontos_atencao' => [],
                                ];
                                $total_mensagens_nao_lidas = 2;
                                $jornadas_recentes = [
                                    ['titulo' => 'Jornada de revisão', 'status' => 'em_andamento', 'status_jornada' => 'em_andamento'],
                                    ['titulo' => 'Projeto interdisciplinar', 'status' => 'aguardando', 'status_jornada' => 'aguardando'],
                                ];
                                $eventos_prova_recentes = [
                                    [
                                        'id' => 1,
                                        'titulo' => 'Prova bimestral',
                                        'materia_nome' => 'Matemática',
                                        'materia_id' => 1,
                                        'data_prova' => date('Y-m-d'),
                                        'hora_inicio' => '08:00:00',
                                        'hora_fim' => '10:00:00',
                                        'formato_evento' => 'online_questoes',
                                        'prova_existente_id' => 0,
                                    ],
                                ];
                                $montagem_layout = null; // evita herdar layout do aluno
                                $widgetsDirProf = dirname(__DIR__, 3) . '/Professor/Views/partials/dashboard';
                                if (is_file($widgetsDirProf . '/montagem-render.php')) {
                                    include $widgetsDirProf . '/montagem-render.php';
                                } else {
                                    echo '<div class="space-y-2"><div class="h-14 rounded-xl bg-white border border-gray-200"></div><div class="h-20 rounded-xl bg-white border border-gray-200"></div></div>';
                                }
                                ?>
                            </div>
                            <div id="professor-pv-fab" class="hidden absolute bottom-20 right-3 w-10 h-10 rounded-full bg-indigo-600 text-white flex items-center justify-center shadow-lg text-lg leading-none">+</div>
                            <div id="professor-pv-footer" class="bg-white border-t border-gray-200 px-1 py-1.5 flex items-stretch justify-center gap-0 shrink-0"></div>
                        </div>
                        <div class="lm-phone-home"><span></span></div>
                    </div>
                    <p class="text-[11px] text-gray-400 text-center mt-2">Role a prévia · montagem da Tela Inicial do professor.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- ADMIN -->
    <div class="bg-white rounded-xl shadow-lg p-6 w-full <?= $perfilMobile === 'admin' ? '' : 'hidden' ?>" data-lm-panel="admin">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
            <div>
                <h3 class="text-base font-semibold text-gray-900">Painel do Admin</h3>
                <p class="text-sm text-gray-500 mt-0.5">Mesmo padrão visual para o painel administrativo.</p>
            </div>
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" id="admin_enabled" class="h-4 w-4 text-indigo-600 rounded" <?= !empty($adminConfig['enabled']) ? 'checked' : '' ?>>
                Ativar layout mobile
            </label>
        </div>

        <div class="lm-layout">
            <div class="lm-form space-y-4">
                <div class="lm-fields">
                    <div class="lm-field">
                        <label for="admin_breakpoint">Breakpoint (px)</label>
                        <input type="number" id="admin_breakpoint" value="<?= (int) $adminConfig['breakpoint'] ?>">
                    </div>
                    <div class="lm-field">
                        <label for="admin_layout">Layout padrão</label>
                        <select id="admin_layout">
                            <option value="sidebar" <?= $adminConfig['layout'] === 'sidebar' ? 'selected' : '' ?>>Sidebar</option>
                            <option value="bottom-navigation" <?= $adminConfig['layout'] === 'bottom-navigation' ? 'selected' : '' ?>>Bottom Navigation</option>
                            <option value="drawer" <?= $adminConfig['layout'] === 'drawer' ? 'selected' : '' ?>>Drawer</option>
                        </select>
                    </div>
                    <div class="lm-field">
                        <label for="admin_spacing">Espaçamento</label>
                        <select id="admin_spacing">
                            <option value="compact" <?= ($adminConfig['appearance']['spacing'] ?? '') === 'compact' ? 'selected' : '' ?>>Compacto</option>
                            <option value="comfortable" <?= ($adminConfig['appearance']['spacing'] ?? '') === 'comfortable' ? 'selected' : '' ?>>Confortável</option>
                        </select>
                    </div>
                    <div class="lm-field">
                        <label for="admin_font_size">Tamanho da fonte</label>
                        <select id="admin_font_size">
                            <option value="sm" <?= ($adminConfig['appearance']['font_size'] ?? '') === 'sm' ? 'selected' : '' ?>>Pequena</option>
                            <option value="base" <?= ($adminConfig['appearance']['font_size'] ?? '') === 'base' ? 'selected' : '' ?>>Normal</option>
                            <option value="lg" <?= ($adminConfig['appearance']['font_size'] ?? '') === 'lg' ? 'selected' : '' ?>>Grande</option>
                        </select>
                    </div>
                </div>
                <div class="lm-checks">
                    <label><input type="checkbox" id="admin_show_header" class="h-4 w-4 rounded text-indigo-600" <?= !empty($adminConfig['components']['header']) ? 'checked' : '' ?>> Mostrar header</label>
                    <label><input type="checkbox" id="admin_show_breadcrumb" class="h-4 w-4 rounded text-indigo-600" <?= !empty($adminConfig['components']['breadcrumb']) ? 'checked' : '' ?>> Mostrar breadcrumb</label>
                    <label><input type="checkbox" id="admin_show_sidebar" class="h-4 w-4 rounded text-indigo-600" <?= !empty($adminConfig['components']['sidebar']) ? 'checked' : '' ?>> Mostrar sidebar</label>
                    <label><input type="checkbox" id="admin_bottom_nav_enabled" class="h-4 w-4 rounded text-indigo-600" <?= !empty($adminConfig['bottom_nav']['enabled']) ? 'checked' : '' ?>> Ativar Bottom Bar</label>
                    <label><input type="checkbox" id="admin_fab_enabled" class="h-4 w-4 rounded text-indigo-600" <?= !empty($adminConfig['fab']['enabled']) ? 'checked' : '' ?>> Ativar FAB</label>
                </div>

                <div class="lm-grade" id="admin-grade-editor" data-perfil="admin" data-preview="#admin-pv-content" data-admin-grade="1">
                    <div class="flex flex-wrap items-start justify-between gap-2 mb-2">
                        <div>
                            <h4 class="text-sm font-semibold text-gray-900">Grade dos cards</h4>
                            <p class="text-xs text-gray-500">1 ou 2 por linha na prévia. Footer/header valem no app.</p>
                        </div>
                        <a href="<?= URL ?>/admin/dev/aparencia/dashboard/admin" class="text-xs text-indigo-600 hover:underline">Montagem completa →</a>
                    </div>
                    <?php foreach ($adminGrade as $idxLinhaGrade => $linhaGrade): ?>
                        <div class="lm-grade-row" data-linha="<?= (int) $idxLinhaGrade ?>" data-modo="<?= htmlspecialchars((string) $linhaGrade['modo']) ?>" data-id="<?= htmlspecialchars((string) $linhaGrade['id']) ?>">
                            <div class="lm-grade-widgets">
                                <strong>Linha <?= (int) $idxLinhaGrade + 1 ?></strong>
                                <?= htmlspecialchars((string) $linhaGrade['label']) ?>
                            </div>
                            <div class="lm-grade-actions">
                                <button type="button" data-modo-btn="1" class="<?= $linhaGrade['modo'] === '1' ? 'is-on' : '' ?>">1 card</button>
                                <button type="button" data-modo-btn="2" class="<?= $linhaGrade['modo'] === '2' ? 'is-on' : '' ?>">2 cards</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="lm-fields">
                    <div class="lm-field">
                        <label for="admin_bottom_nav_highlight_index">Botão em destaque (índice)</label>
                        <input type="number" id="admin_bottom_nav_highlight_index" min="0" max="9" value="<?= (int) ($adminConfig['bottom_nav']['highlight_index'] ?? 0) ?>" style="width:6rem">
                        <p class="text-xs text-gray-500 mt-1">0 = primeiro. O item ganha círculo com a cor da escola.</p>
                    </div>
                    <div class="lm-field">
                        <label for="admin_fab_action">Ação do FAB (rota)</label>
                        <input type="text" id="admin_fab_action" value="<?= htmlspecialchars((string) ($adminConfig['fab']['action'] ?? '')) ?>" placeholder="/admin/students">
                    </div>
                </div>
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <h4 class="text-sm font-semibold text-gray-900">Itens do footer</h4>
                        <button type="button" id="admin-add-footer-item" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i> Adicionar
                        </button>
                    </div>
                    <div id="admin-footer-editor" class="space-y-2" data-prefix="admin"></div>
                </div>
            </div>
            <div class="lm-preview">
                <div class="lg:sticky lg:top-4">
                    <p class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-2">Prévia mobile</p>
                    <div class="lm-phone">
                        <div class="lm-phone-notch"><span></span></div>
                        <div id="admin-mobile-preview" class="lm-phone-screen" style="--pv-primary: <?= htmlspecialchars($previewPrimary, ENT_QUOTES, 'UTF-8') ?>">
                            <div id="admin-pv-header" class="bg-white border-b border-gray-200 px-3 py-2.5 flex items-center gap-2 shrink-0">
                                <span class="w-7 h-7 rounded-full bg-slate-100 text-slate-700 text-[10px] font-bold flex items-center justify-center">AD</span>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-gray-900 truncate">Painel admin</p>
                                    <p class="text-[10px] text-gray-400">Prévia</p>
                                </div>
                            </div>
                            <div id="admin-pv-breadcrumb" class="hidden px-3 py-1.5 text-[10px] text-gray-400 bg-white border-b">Dashboard</div>
                            <div id="admin-pv-content" class="lm-aluno-dash space-y-2">
                                <?php foreach ($adminGrade as $idxLinhaGrade => $linhaGrade): ?>
                                    <div class="montagem-linha-dash" data-lm-cols="<?= htmlspecialchars((string) $linhaGrade['modo']) ?>" style="display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:0.5rem;">
                                        <?php
                                        $partes = array_map('trim', explode('·', (string) $linhaGrade['label']));
                                        if ($linhaGrade['modo'] === '1') {
                                            $partes = [implode(' · ', $partes)];
                                        } elseif (count($partes) < 2) {
                                            $partes[] = 'Card';
                                        }
                                        foreach ($partes as $pi => $tituloCard):
                                            if ($pi > 1) {
                                                break;
                                            }
                                            $span = $linhaGrade['modo'] === '1' ? 12 : 6;
                                        ?>
                                            <div class="montagem-col montagem-col-<?= $span ?>" style="grid-column:span <?= $span ?>;">
                                                <div class="rounded-xl bg-white border border-gray-200 p-2.5 shadow-sm">
                                                    <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide truncate"><?= htmlspecialchars($tituloCard) ?></p>
                                                    <p class="text-lg font-bold text-gray-900 mt-1"><?= $pi === 0 ? '24' : '7' ?></p>
                                                    <div class="mt-2 h-1.5 rounded-full bg-gray-100 overflow-hidden"><div class="h-full rounded-full" style="width:<?= $pi === 0 ? '70' : '40' ?>%;background:var(--pv-primary)"></div></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div id="admin-pv-fab" class="hidden absolute bottom-20 right-3 w-10 h-10 rounded-full bg-indigo-600 text-white flex items-center justify-center shadow-lg">+</div>
                            <div id="admin-pv-footer" class="bg-white border-t border-gray-200 px-1 py-1.5 flex items-stretch justify-center"></div>
                        </div>
                        <div class="lm-phone-home"><span></span></div>
                    </div>
                    <p class="text-[11px] text-gray-400 text-center mt-2">Role a prévia · ajuste 1/2 cards e o footer.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="flex justify-end">
        <button type="submit" class="btn-primary-custom px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90">
            Salvar Layout Mobile
        </button>
    </div>
</form>

<script type="application/json" id="mobile-icon-options"><?= json_encode($iconeOpcoes, JSON_UNESCAPED_UNICODE) ?></script>
<div id="lm-icon-modal" class="lm-icon-modal" aria-modal="true" role="dialog" hidden>
    <div class="lm-icon-modal-backdrop" data-lm-icon-close></div>
    <div class="lm-icon-modal-panel">
        <div class="lm-icon-modal-head">
            <h4>Escolher ícone</h4>
            <button type="button" class="px-2 py-1 rounded-lg text-gray-500 hover:bg-gray-100" data-lm-icon-close aria-label="Fechar">&times;</button>
        </div>
        <div class="px-4 pt-3">
            <input type="search" id="lm-icon-search" class="lm-icon-modal-search" placeholder="Buscar ícone…" autocomplete="off">
        </div>
        <div id="lm-icon-grid" class="lm-icon-modal-grid"></div>
    </div>
</div>
<script>
(function () {
    var iconOptions = {};
    try { iconOptions = JSON.parse(document.getElementById('mobile-icon-options').textContent || '{}'); } catch (e) { iconOptions = {}; }

    var legacyToFa = {
        home: 'fas fa-home',
        books: 'fas fa-book',
        chat: 'fas fa-comment-dots',
        pencil: 'fas fa-pen',
        game: 'fas fa-gamepad',
        user: 'fas fa-user',
        users: 'fas fa-users',
        alert: 'fas fa-triangle-exclamation'
    };

    var svgPaths = {
        home: 'M3 10.5L12 3l9 7.5v9a1.5 1.5 0 01-1.5 1.5H4.5A1.5 1.5 0 013 19.5v-9z',
        chat: 'M7.5 17.25L3 21v-4.5A9 9 0 1112 21c-1.6 0-3.1-.4-4.5-1.1',
        game: 'M6 14h12l2 5H4l2-5zm3-6h6l-1 6H10l-1-6z',
        books: 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13',
        user: 'M15 14a4 4 0 10-6 0m6 0a6 6 0 01-6 0m6 0v4H9v-4',
        users: 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
        pencil: 'M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z',
        alert: 'M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z'
    };

    var iconPickerTarget = null;
    var iconModal = document.getElementById('lm-icon-modal');
    var iconGrid = document.getElementById('lm-icon-grid');
    var iconSearch = document.getElementById('lm-icon-search');

    function esc(s) {
        return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function normalizeIcon(key) {
        var raw = String(key || '').trim();
        if (!raw) return 'fas fa-home';
        if (raw.indexOf('fa-') !== -1) return raw;
        return legacyToFa[raw] || raw;
    }

    function iconLabel(key) {
        var raw = String(key || '');
        if (iconOptions[raw]) return iconOptions[raw];
        var mapped = normalizeIcon(raw);
        return iconOptions[mapped] || iconOptions[raw] || mapped;
    }

    function iconSvg(key, cls) {
        var raw = String(key || '');
        if (raw.indexOf('fa-') !== -1) {
            return '<i class="' + esc(raw) + ' ' + (cls || '') + '" style="font-size:1rem"></i>';
        }
        if (legacyToFa[raw]) {
            return '<i class="' + esc(legacyToFa[raw]) + ' ' + (cls || '') + '" style="font-size:1rem"></i>';
        }
        var d = svgPaths[raw] || svgPaths.home;
        return '<svg class="' + (cls || 'w-5 h-5') + '" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="' + d + '"></path></svg>';
    }

    function readItems(prefix) {
        try {
            var raw = document.getElementById(prefix + '_bottom_nav_items').value || '[]';
            var arr = JSON.parse(raw);
            return Array.isArray(arr) ? arr : [];
        } catch (e) { return []; }
    }

    function writeItems(prefix, items) {
        document.getElementById(prefix + '_bottom_nav_items').value = JSON.stringify(items);
        renderEditor(prefix);
        renderPreview(prefix);
    }

    function iconPickHtml(selected) {
        var value = String(selected || 'fas fa-home');
        var label = iconLabel(value);
        var html = '<input type="hidden" class="footer-icon" value="' + esc(value) + '">';
        html += '<button type="button" class="lm-icon-pick footer-icon-pick" title="Escolher ícone">';
        html += iconSvg(value) + '<span class="footer-icon-label truncate">' + esc(label) + '</span>';
        html += '</button>';
        return html;
    }

    function fillIconGrid(selected, query) {
        if (!iconGrid) return;
        var q = String(query || '').trim().toLowerCase();
        var html = '';
        Object.keys(iconOptions).forEach(function (k) {
            var label = iconOptions[k];
            if (q && (String(label).toLowerCase().indexOf(q) === -1 && String(k).toLowerCase().indexOf(q) === -1)) {
                return;
            }
            html += '<button type="button" class="lm-icon-option' + (k === selected ? ' is-selected' : '') + '" data-icon="' + esc(k) + '" title="' + esc(label) + '">';
            html += iconSvg(k) + '<span>' + esc(label) + '</span></button>';
        });
        if (!html) {
            html = '<p class="col-span-full text-sm text-gray-500 text-center py-6">Nenhum ícone encontrado.</p>';
        }
        iconGrid.innerHTML = html;
    }

    function openIconPicker(btn) {
        if (!iconModal || !btn) return;
        var row = btn.closest('.footer-row');
        var input = row ? row.querySelector('.footer-icon') : null;
        if (!input) return;
        iconPickerTarget = input;
        iconModal.hidden = false;
        iconModal.classList.add('is-open');
        if (iconSearch) {
            iconSearch.value = '';
            iconSearch.focus();
        }
        fillIconGrid(input.value || 'fas fa-home', '');
    }

    function closeIconPicker() {
        if (!iconModal) return;
        iconModal.classList.remove('is-open');
        iconModal.hidden = true;
        iconPickerTarget = null;
    }

    function applyIconPick(icon) {
        if (!iconPickerTarget) return;
        var row = iconPickerTarget.closest('.footer-row');
        iconPickerTarget.value = icon;
        if (row) {
            var pick = row.querySelector('.footer-icon-pick');
            if (pick) {
                pick.innerHTML = iconSvg(icon) + '<span class="footer-icon-label truncate">' + esc(iconLabel(icon)) + '</span>';
            }
            var editor = row.closest('[id$="-footer-editor"]');
            if (editor && editor.id) {
                var p = String(editor.id).replace(/-footer-editor$/, '');
                syncEditorToHidden(p);
                renderPreview(p);
            }
        }
        closeIconPicker();
    }

    if (iconModal) {
        iconModal.addEventListener('click', function (e) {
            if (e.target.closest('[data-lm-icon-close]')) {
                closeIconPicker();
                return;
            }
            var opt = e.target.closest('.lm-icon-option');
            if (opt && opt.getAttribute('data-icon')) {
                applyIconPick(opt.getAttribute('data-icon'));
            }
        });
    }
    if (iconSearch) {
        iconSearch.addEventListener('input', function () {
            var selected = iconPickerTarget ? iconPickerTarget.value : 'fas fa-home';
            fillIconGrid(selected, iconSearch.value);
        });
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && iconModal && iconModal.classList.contains('is-open')) {
            closeIconPicker();
        }
    });

    function renderEditor(prefix) {
        var box = document.getElementById(prefix + '-footer-editor');
        if (!box) return;
        var items = readItems(prefix);
        var highlightEl = document.getElementById(prefix + '_bottom_nav_highlight_index');
        var highlight = highlightEl ? parseInt(highlightEl.value, 10) || 0 : -1;
        if (!items.length) {
            box.innerHTML = '<p class="text-sm text-gray-500 rounded-lg border border-dashed border-gray-300 px-3 py-4 text-center">Nenhum item. Clique em Adicionar.</p>';
            return;
        }
        var html = '';
        items.forEach(function (item, idx) {
            var hasHighlight = (prefix === 'aluno' || prefix === 'professor' || prefix === 'admin');
            var isHi = hasHighlight && idx === highlight;
            html += '<div class="footer-row lm-footer-row' + (isHi ? ' is-hi' : '') + '" data-idx="' + idx + '">';
            html += '<div class="lm-footer-grid">';
            html += '<div><label style="display:block;font-size:10px;font-weight:500;color:#6b7280;margin-bottom:2px">Nome</label>';
            html += '<input type="text" class="footer-label" style="width:100%;border:1px solid #d1d5db;border-radius:0.5rem;padding:0.35rem 0.5rem;font-size:0.875rem" value="' + esc(item.label || '') + '" placeholder="Nome"></div>';
            html += '<div><label style="display:block;font-size:10px;font-weight:500;color:#6b7280;margin-bottom:2px">Rota</label>';
            html += '<input type="text" class="footer-route" style="width:100%;border:1px solid #d1d5db;border-radius:0.5rem;padding:0.35rem 0.5rem;font-size:0.875rem" value="' + esc(item.route || '') + '" placeholder="/rota"></div>';
            html += '<div><label style="display:block;font-size:10px;font-weight:500;color:#6b7280;margin-bottom:2px">Ícone</label>' + iconPickHtml(item.icon || 'fas fa-home') + '</div>';
            html += '<div class="lm-footer-actions">';
            html += '<button type="button" class="footer-up" title="Subir">↑</button>';
            html += '<button type="button" class="footer-down" title="Descer">↓</button>';
            if (hasHighlight) {
                html += '<button type="button" class="footer-destaque' + (isHi ? ' hi' : '') + '" title="Destacar">' + (isHi ? '★' : '☆') + '</button>';
            }
            html += '<button type="button" class="footer-remove danger" title="Remover">×</button>';
            html += '</div></div></div>';
        });
        box.innerHTML = html;
    }

    function collectFromEditor(prefix) {
        var box = document.getElementById(prefix + '-footer-editor');
        if (!box) return readItems(prefix);
        var items = [];
        box.querySelectorAll('.footer-row').forEach(function (row) {
            var label = (row.querySelector('.footer-label') || {}).value || '';
            var route = (row.querySelector('.footer-route') || {}).value || '';
            var icon = (row.querySelector('.footer-icon') || {}).value || 'fas fa-home';
            label = String(label).trim();
            route = String(route).trim();
            if (!label && !route) return;
            items.push({ label: label || 'Item', route: route || '/', icon: icon });
        });
        return items;
    }

    function syncEditorToHidden(prefix) {
        var items = collectFromEditor(prefix);
        document.getElementById(prefix + '_bottom_nav_items').value = JSON.stringify(items);
        renderPreview(prefix);
    }

    function renderPreview(prefix) {
        var footer = document.getElementById(prefix + '-pv-footer');
        var header = document.getElementById(prefix + '-pv-header');
        var breadcrumb = document.getElementById(prefix + '-pv-breadcrumb');
        var fab = document.getElementById(prefix + '-pv-fab');
        if (!footer) return;

        var showHeader = !!(document.getElementById(prefix + '_show_header') || {}).checked;
        var showBreadcrumb = !!(document.getElementById(prefix + '_show_breadcrumb') || {}).checked;
        var bottomOn = !!(document.getElementById(prefix + '_bottom_nav_enabled') || {}).checked;
        var fabOn = !!(document.getElementById(prefix + '_fab_enabled') || {}).checked;

        if (header) header.classList.toggle('hidden', !showHeader);
        if (breadcrumb) breadcrumb.classList.toggle('hidden', !showBreadcrumb);
        if (fab) fab.classList.toggle('hidden', !fabOn);
        footer.classList.toggle('hidden', !bottomOn);

        var items = collectFromEditor(prefix);
        var highlightEl = document.getElementById(prefix + '_bottom_nav_highlight_index');
        var highlight = highlightEl ? parseInt(highlightEl.value, 10) || 0 : -1;
        if (!bottomOn || !items.length) {
            footer.innerHTML = bottomOn ? '<p class="w-full text-center text-[10px] text-gray-400 py-2">Sem itens</p>' : '';
            return;
        }
        var html = '';
        items.forEach(function (item, idx) {
            var hasHighlight = (prefix === 'aluno' || prefix === 'professor' || prefix === 'admin');
            var isHi = hasHighlight && idx === highlight;
            html += '<div class="flex-1 min-w-0 flex flex-col items-center justify-center text-[9px] py-0.5 ' + (isHi ? '' : 'text-gray-500') + '">';
            if (isHi) {
                html += '<span class="flex items-center justify-center w-10 h-8 rounded-full mb-0.5 text-white" style="background:var(--pv-primary)">' + iconSvg(item.icon, 'w-4 h-4') + '</span>';
            } else {
                html += '<span class="flex items-center justify-center h-8">' + iconSvg(item.icon, 'w-4 h-4') + '</span>';
            }
            html += '<span class="truncate w-full text-center px-0.5">' + esc(item.label || 'Item') + '</span></div>';
        });
        footer.innerHTML = html;
    }

    function bindEditor(prefix) {
        var box = document.getElementById(prefix + '-footer-editor');
        if (!box) return;
        box.addEventListener('input', function () { syncEditorToHidden(prefix); });
        box.addEventListener('change', function () { syncEditorToHidden(prefix); });
        box.addEventListener('click', function (e) {
            if (e.target.closest('.footer-icon-pick')) {
                e.preventDefault();
                openIconPicker(e.target.closest('.footer-icon-pick'));
                return;
            }
            var row = e.target.closest('.footer-row');
            if (!row) return;
            var idx = parseInt(row.getAttribute('data-idx'), 10);
            var items = collectFromEditor(prefix);
            if (e.target.closest('.footer-remove')) {
                items.splice(idx, 1);
                writeItems(prefix, items);
                return;
            }
            if (e.target.closest('.footer-up') && idx > 0) {
                var t = items[idx - 1]; items[idx - 1] = items[idx]; items[idx] = t;
                writeItems(prefix, items);
                return;
            }
            if (e.target.closest('.footer-down') && idx < items.length - 1) {
                var t2 = items[idx + 1]; items[idx + 1] = items[idx]; items[idx] = t2;
                writeItems(prefix, items);
                return;
            }
            if (e.target.closest('.footer-destaque')) {
                var hi = document.getElementById(prefix + '_bottom_nav_highlight_index');
                if (hi) hi.value = String(idx);
                writeItems(prefix, items);
            }
        });
    }

    function bindPreviewToggles(prefix) {
        ['enabled', 'show_header', 'show_breadcrumb', 'show_sidebar', 'bottom_nav_enabled', 'fab_enabled', 'bottom_nav_highlight_index', 'fab_action'].forEach(function (suf) {
            var el = document.getElementById(prefix + '_' + suf);
            if (!el) return;
            el.addEventListener('change', function () {
                if (suf === 'bottom_nav_highlight_index') {
                    renderEditor(prefix);
                }
                renderPreview(prefix);
            });
            el.addEventListener('input', function () {
                if (suf === 'bottom_nav_highlight_index') {
                    renderEditor(prefix);
                }
                renderPreview(prefix);
            });
        });
        var addBtn = document.getElementById(prefix + '-add-footer-item');
        if (addBtn) {
            addBtn.addEventListener('click', function () {
                var items = collectFromEditor(prefix);
                items.push({ label: 'Novo', route: '/', icon: 'fas fa-home' });
                writeItems(prefix, items);
            });
        }
    }

    function buildMobileConfig(prefix) {
        syncEditorToHidden(prefix);
        var enabled = !!(document.getElementById(prefix + '_enabled') || {}).checked;
        var breakpoint = parseInt((document.getElementById(prefix + '_breakpoint') || {}).value || '768', 10);
        var layout = (document.getElementById(prefix + '_layout') || {}).value || 'bottom-navigation';
        var spacing = (document.getElementById(prefix + '_spacing') || {}).value || 'compact';
        var fontSize = (document.getElementById(prefix + '_font_size') || {}).value || 'base';
        var showHeader = !!(document.getElementById(prefix + '_show_header') || {}).checked;
        var showBreadcrumb = !!(document.getElementById(prefix + '_show_breadcrumb') || {}).checked;
        var showSidebar = !!(document.getElementById(prefix + '_show_sidebar') || {}).checked;
        var bottomNavEnabled = !!(document.getElementById(prefix + '_bottom_nav_enabled') || {}).checked;
        var bottomNavItems = collectFromEditor(prefix);
        var bottomNavHighlightEl = document.getElementById(prefix + '_bottom_nav_highlight_index');
        var bottomNavHighlightIndex = bottomNavHighlightEl ? Math.max(0, Math.min(9, parseInt(bottomNavHighlightEl.value, 10) || 0)) : 2;
        var fabEnabled = !!(document.getElementById(prefix + '_fab_enabled') || {}).checked;
        var fabAction = (document.getElementById(prefix + '_fab_action') || {}).value || '';

        return {
            enabled: enabled,
            breakpoint: Number.isFinite(breakpoint) ? breakpoint : 768,
            layout: layout,
            order: ['header', 'content', 'bottom_nav', 'fab'],
            components: { header: showHeader, breadcrumb: showBreadcrumb, sidebar: showSidebar },
            bottom_nav: {
                enabled: bottomNavEnabled,
                behavior: 'fixed',
                highlight_index: bottomNavHighlightIndex,
                items: bottomNavItems
            },
            fab: { enabled: fabEnabled, action: fabAction },
            appearance: { spacing: spacing, font_size: fontSize, density: 'comfortable' },
            dashboard_grade: prefix === 'admin' ? collectAdminGrade() : undefined
        };
    }

    function collectAdminGrade() {
        var rows = [];
        document.querySelectorAll('#admin-grade-editor .lm-grade-row').forEach(function (row) {
            rows.push({
                id: row.getAttribute('data-id') || '',
                modo: row.getAttribute('data-modo') || '1'
            });
        });
        return rows;
    }

    ['aluno', 'professor', 'admin'].forEach(function (prefix) {
        renderEditor(prefix);
        bindEditor(prefix);
        bindPreviewToggles(prefix);
        renderPreview(prefix);
    });

    function readMontagem(perfil) {
        var el = document.getElementById('dashboard_montagem_' + perfil + '_json');
        if (!el) return { versao: 2, linhas: [] };
        try {
            var data = JSON.parse(el.value || '{}');
            return (data && typeof data === 'object') ? data : { versao: 2, linhas: [] };
        } catch (e) {
            return { versao: 2, linhas: [] };
        }
    }

    function writeMontagem(perfil, layout) {
        var el = document.getElementById('dashboard_montagem_' + perfil + '_json');
        if (el) {
            el.value = JSON.stringify(layout);
            el.disabled = false;
        }
    }

    // Base imutável: modos 1/2 sempre reaplicam em cima do layout carregado na página.
    var montagemBase = {
        aluno: JSON.parse(JSON.stringify(readMontagem('aluno'))),
        professor: JSON.parse(JSON.stringify(readMontagem('professor')))
    };

    function flattenLinhaWidgets(linha) {
        var out = [];
        (linha.colunas || []).forEach(function (col) {
            (col.widgets || []).forEach(function (w) {
                w = String(w || '');
                if (w) out.push(w);
            });
        });
        return out;
    }

    function rebuildLayoutFromModes(layout, modesByIndex) {
        var novas = [];
        (layout.linhas || []).forEach(function (linha, idx) {
            var widgets = flattenLinhaWidgets(linha);
            if (!widgets.length) return;
            var modo = String(modesByIndex[idx] || '1');
            var colunasOriginais = Array.isArray(linha.colunas) ? linha.colunas : [];
            if (modo === '1') {
                widgets.forEach(function (w) {
                    novas.push({ colunas: [{ span: 12, widgets: [w] }] });
                });
                return;
            }
            // 2 cards: mantém linha multi-coluna; se era 1 coluna, empacota em pares 50/50.
            if (colunasOriginais.length >= 2) {
                novas.push(linha);
                return;
            }
            for (var i = 0; i < widgets.length; i += 2) {
                if (i + 1 < widgets.length) {
                    novas.push({
                        colunas: [
                            { span: 6, widgets: [widgets[i]] },
                            { span: 6, widgets: [widgets[i + 1]] }
                        ]
                    });
                } else {
                    novas.push({ colunas: [{ span: 12, widgets: [widgets[i]] }] });
                }
            }
        });
        return { versao: 2, linhas: novas };
    }

    function syncGradePreview(editor) {
        if (!editor) return;
        var previewSel = editor.getAttribute('data-preview') || '';
        var root = previewSel ? document.querySelector(previewSel) : null;
        if (!root) return;
        var linhas = root.querySelectorAll('.montagem-linha-dash, .montagem-linha-dash-prof');
        editor.querySelectorAll('.lm-grade-row').forEach(function (row) {
            var idx = parseInt(row.getAttribute('data-linha'), 10);
            var modo = row.getAttribute('data-modo') || '1';
            if (!Number.isFinite(idx) || !linhas[idx]) return;
            linhas[idx].setAttribute('data-lm-cols', modo);
        });
    }

    function syncGradeHidden(editor) {
        if (!editor) return;
        // Admin: só prévia + salva em mobile_layout_admin.dashboard_grade (sem montagem Elementor).
        if (editor.getAttribute('data-admin-grade') === '1') {
            syncGradePreview(editor);
            return;
        }
        var perfil = editor.getAttribute('data-perfil') || 'aluno';
        var modes = {};
        editor.querySelectorAll('.lm-grade-row').forEach(function (row) {
            var idx = parseInt(row.getAttribute('data-linha'), 10);
            if (!Number.isFinite(idx)) return;
            modes[idx] = row.getAttribute('data-modo') || '1';
        });
        var base = montagemBase[perfil] || { versao: 2, linhas: [] };
        writeMontagem(perfil, rebuildLayoutFromModes(base, modes));
        syncGradePreview(editor);
    }

    document.querySelectorAll('.lm-grade').forEach(function (editor) {
        syncGradePreview(editor);
        editor.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-modo-btn]');
            if (!btn) return;
            var row = btn.closest('.lm-grade-row');
            if (!row) return;
            var modo = btn.getAttribute('data-modo-btn') || '1';
            row.setAttribute('data-modo', modo);
            row.querySelectorAll('[data-modo-btn]').forEach(function (b) {
                b.classList.toggle('is-on', b.getAttribute('data-modo-btn') === modo);
            });
            syncGradeHidden(editor);
        });
    });

    document.getElementById('layout-mobile-form')?.addEventListener('submit', function (event) {
        event.preventDefault();
        var form = event.target;
        var btn = form.querySelector('button[type="submit"]');
        try {
            document.getElementById('mobile_layout_aluno_json').value = JSON.stringify(buildMobileConfig('aluno'));
            document.getElementById('mobile_layout_professor_json').value = JSON.stringify(buildMobileConfig('professor'));
            document.getElementById('mobile_layout_admin_json').value = JSON.stringify(buildMobileConfig('admin'));
            document.querySelectorAll('.lm-grade').forEach(syncGradeHidden);
        } catch (err) {
            if (typeof showNotification === 'function') {
                showNotification('Não foi possível montar a configuração do layout mobile.', 'error');
            } else {
                alert('Não foi possível montar a configuração do layout mobile.');
            }
            return;
        }
        if (btn) {
            btn.disabled = true;
            btn.classList.add('opacity-70');
        }
        fetch(form.action, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: new FormData(form)
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.success) {
                    if (typeof showNotification === 'function') {
                        showNotification(data.message || 'Layout mobile salvo.', 'success');
                    } else {
                        alert(data.message || 'Layout mobile salvo.');
                    }
                } else {
                    var msg = (data && (data.error || data.message)) || 'Erro ao salvar.';
                    if (typeof showNotification === 'function') showNotification(msg, 'error');
                    else alert(msg);
                }
            })
            .catch(function () {
                if (typeof showNotification === 'function') showNotification('Erro de conexão.', 'error');
                else alert('Erro de conexão.');
            })
            .finally(function () {
                if (btn) {
                    btn.disabled = false;
                    btn.classList.remove('opacity-70');
                }
            });
    });
})();
</script>
