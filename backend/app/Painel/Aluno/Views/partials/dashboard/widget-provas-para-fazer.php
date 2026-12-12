<?php
require __DIR__ . '/_helpers.php';
if ($dashPreview) {
    $provas_para_fazer = $provas_para_fazer ?? [
        ['titulo' => 'Prova exemplo', 'detalhe' => 'Matemática', 'url' => '#', 'acao' => 'Fazer'],
    ];
}
if (empty($provas_para_fazer)) {
    return;
}
?>
<div class="mb-0">
<?php include __DIR__ . '/../../../../../Views/layouts/components/student_provas_para_fazer.php'; ?>
</div>
