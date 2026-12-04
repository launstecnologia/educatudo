<div class="mt-2 space-y-2" data-camera-biblioteca="<?= biblioteca_h($campoCamera) ?>">
    <button type="button" class="border rounded-lg px-3 py-2 text-accent text-sm">Ler código com a câmera</button>
    <video playsinline muted hidden style="max-width:100%;width:420px;border-radius:12px"></video>
    <p role="status" class="text-sm text-gray-600"></p>
</div>
<script defer src="<?= biblioteca_h($base) ?>/assets/zxing-browser/zxing-browser.min.js"></script>
<script defer src="<?= biblioteca_h($base) ?>/assets/biblioteca/camera.js?v=3"></script>

<?php
if (empty($celularBiblioteca) && empty($editando)) {
    $modoCaptura = ['codigo'=>'retirada', 'isbn'=>'obra', 'codigo_barras'=>'exemplar', 'emprestimo_busca_exemplar'=>'emprestimo'][$campoCamera];
    require __DIR__ . '/_conexao.php';
}
?>
