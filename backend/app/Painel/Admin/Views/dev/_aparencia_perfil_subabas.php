<?php
$perfilAparencia = (string) ($aba_aparencia ?? 'aluno');
if (in_array($perfilAparencia, ['dash-aluno', 'menu'], true)) {
    $perfilAparencia = 'aluno';
}
if ($perfilAparencia === 'dash-professor') {
    $perfilAparencia = 'professor';
}
$subaba = (string) ($subaba_perfil ?? 'tela-inicial');
$soPortalProfessor = !empty($somente_montagem_professor);

$subabas = $perfilAparencia === 'professor'
    ? (
        $soPortalProfessor
            ? [
                ['id' => 'navbar', 'label' => 'Navbar', 'href' => URL . '/admin/dev/aparencia/professor/navbar', 'icone' => 'fa-bars'],
            ]
            : [
                ['id' => 'tela-inicial', 'label' => 'Tela Inicial', 'href' => URL . '/admin/dev/aparencia/dashboard/professor', 'icone' => 'fa-house'],
                ['id' => 'navbar', 'label' => 'Navbar', 'href' => URL . '/admin/dev/aparencia/professor/navbar', 'icone' => 'fa-bars'],
            ]
    )
    : [
        ['id' => 'tela-inicial', 'label' => 'Tela Inicial', 'href' => URL . '/admin/dev/aparencia/dashboard/aluno', 'icone' => 'fa-house'],
        ['id' => 'navbar', 'label' => 'Navbar', 'href' => URL . '/admin/dev/aparencia/menu', 'icone' => 'fa-bars'],
    ];
?>
<div class="mb-6" role="tablist" aria-label="Seções do portal <?= htmlspecialchars($perfilAparencia) ?>">
    <div class="inline-flex flex-wrap p-1 rounded-xl bg-gray-100 gap-1">
        <?php foreach ($subabas as $sub): ?>
            <?php $ativa = $subaba === $sub['id']; ?>
            <a href="<?= htmlspecialchars($sub['href']) ?>"
               role="tab"
               aria-selected="<?= $ativa ? 'true' : 'false' ?>"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-colors <?= $ativa ? 'bg-primary text-primary shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-white/70' ?>">
                <i class="fa-solid <?= htmlspecialchars($sub['icone']) ?> text-xs <?= $ativa ? '' : 'text-gray-400' ?>" aria-hidden="true"></i>
                <?= htmlspecialchars($sub['label']) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>
