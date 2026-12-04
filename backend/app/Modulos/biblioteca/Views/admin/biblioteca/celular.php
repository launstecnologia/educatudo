<?php
require_once dirname(__DIR__, 2) . '/compartilhado/_ui.php';
$base = defined('URL') ? URL : '';
$celularBiblioteca = true;
$campoCamera = $modo === 'obra' ? 'isbn' : 'etiqueta';
?>
<form class="bg-white rounded-xl p-4 space-y-4" id="captura-celular" method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/captura') ?>">
    <h1 class="font-semibold text-xl"><?= biblioteca_h($rotulo) ?></h1>
    <p>As leituras serão enviadas ao computador conectado.</p>
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <input type="hidden" name="canal" value="<?= biblioteca_h($canal) ?>">
    <input type="hidden" name="modo" value="<?= biblioteca_h($modo) ?>">
    <input type="hidden" name="acao" value="enviar">
    <input type="hidden" id="<?= $campoCamera ?>" name="codigo">
    <?php require __DIR__ . '/_camera.php'; ?>
    <?php if ($modo === 'obra'): ?>
        <p>Para identificar a obra com IA, fotografe apenas a capa. Para pesquisar o ISBN, aponte para a contracapa.</p>
        <button type="button" id="fotografar" class="btn-primary-custom p-3 rounded-lg">Fotografar capa e enviar</button>
        <input type="file" capture="environment" accept="image/*" hidden>
    <?php endif; ?>
    <p role="status" id="envio-celular" class="font-medium"></p>
</form>
<script defer src="<?= biblioteca_h($base) ?>/assets/biblioteca/conexao.js"></script>
