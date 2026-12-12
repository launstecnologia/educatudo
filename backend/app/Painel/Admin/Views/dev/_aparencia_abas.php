<?php
$abaAparencia = (string) ($aba_aparencia ?? '');
// Compat: telas antigas ainda passam dash-aluno / menu / dash-professor.
if (in_array($abaAparencia, ['dash-aluno', 'menu'], true)) {
    $abaAparencia = 'aluno';
}
if ($abaAparencia === 'dash-professor') {
    $abaAparencia = 'professor';
}

$abasAparencia = [
    ['id' => 'logos', 'label' => 'Logos', 'href' => URL . '/admin/dev/aparencia/logos', 'icone' => 'fa-image'],
    ['id' => 'cores', 'label' => 'Cores', 'href' => URL . '/admin/dev/aparencia/cores', 'icone' => 'fa-palette'],
    ['id' => 'titulo', 'label' => 'Título', 'href' => URL . '/admin/dev/aparencia/titulo', 'icone' => 'fa-heading'],
    ['id' => 'aluno', 'label' => 'Painel do Aluno', 'href' => URL . '/admin/dev/aparencia/dashboard/aluno', 'icone' => 'fa-graduation-cap'],
    ['id' => 'professor', 'label' => 'Painel do Professor', 'href' => URL . '/admin/dev/aparencia/dashboard/professor', 'icone' => 'fa-chalkboard-user'],
    ['id' => 'admin', 'label' => 'Painel do Admin', 'href' => URL . '/admin/dev/aparencia/dashboard/admin', 'icone' => 'fa-gauge-high'],
    ['id' => 'pwa', 'label' => 'PWA', 'href' => URL . '/admin/dev/aparencia/pwa', 'icone' => 'fa-mobile-screen'],
    ['id' => 'mobile', 'label' => 'Layout mobile', 'href' => URL . '/admin/dev/aparencia/layout-mobile', 'icone' => 'fa-tablet-screen-button'],
    ['id' => 'links', 'label' => 'Links', 'href' => URL . '/admin/dev/aparencia?aba=links', 'icone' => 'fa-link'],
];

$soPortalAluno = !empty($somente_montagem_aluno) || (!empty($somente_montagem_menu) && empty($somente_montagem_professor));
$soPortalProfessor = !empty($somente_montagem_professor);
$soPortalRestrito = $soPortalAluno || $soPortalProfessor;

$page_header_back_url = $soPortalRestrito ? URL . '/admin/z-configuracao' : URL . '/admin/dev';
$page_header_back_label = $soPortalRestrito ? 'Z-Configuração' : 'Configurações avançadas';
if ($soPortalProfessor) {
    $page_header_title = 'Portal do professor';
    $page_header_subtitle = 'Tela Inicial e Navbar do portal do professor.';
    $page_header_icon = 'fa-solid fa-chalkboard-user';
} elseif ($soPortalAluno) {
    $page_header_title = 'Portal do aluno';
    $page_header_subtitle = 'Tela Inicial e Navbar do portal do aluno.';
    $page_header_icon = 'fa-solid fa-graduation-cap';
} else {
    $page_header_title = 'Aparência e Menu';
    $page_header_subtitle = 'Identidade visual, telas iniciais e navbar dos portais.';
    $page_header_icon = 'fa-solid fa-palette';
}
$page_header_actions = '';
include \App\Core\ViewPaths::adminPartial('page_header_form.php');
?>
<?php if (!$soPortalRestrito): ?>
<div class="mb-4 overflow-x-auto">
    <nav class="inline-flex min-w-max p-1 rounded-xl bg-gray-100 gap-0.5" aria-label="Seções de aparência">
        <?php foreach ($abasAparencia as $abaItem): ?>
            <?php $abaAtiva = $abaAparencia === $abaItem['id']; ?>
            <a href="<?= htmlspecialchars($abaItem['href']) ?>"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-colors <?= $abaAtiva ? 'bg-white text-gray-900 shadow-sm ring-1 ring-black/5' : 'text-gray-600 hover:text-gray-900 hover:bg-white/60' ?>"
               <?= $abaAtiva ? 'aria-current="page"' : '' ?>>
                <i class="fa-solid <?= htmlspecialchars($abaItem['icone']) ?> text-xs <?= $abaAtiva ? 'text-accent' : 'text-gray-400' ?>" aria-hidden="true"></i>
                <?= htmlspecialchars($abaItem['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>
</div>
<?php endif; ?>
<?php
if ($soPortalAluno || $soPortalProfessor || in_array($abaAparencia, ['aluno', 'professor'], true)) {
    if ($soPortalAluno) {
        $aba_aparencia = 'aluno';
    } elseif ($soPortalProfessor) {
        $aba_aparencia = 'professor';
    }
    include __DIR__ . '/_aparencia_perfil_subabas.php';
}
?>
