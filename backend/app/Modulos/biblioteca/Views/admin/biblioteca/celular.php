<!doctype html>
<html lang="pt-BR"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Biblioteca · EducaTudo</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f5f7fb;color:#102441;font:16px/1.45 system-ui}
main{max-width:560px;margin:auto;padding:20px}h1{font-size:23px;margin:6px 0 16px}
small{color:#536882}section{background:white;padding:16px;border:1px solid #dce5f0;border-radius:16px;margin:14px 0}
button,input{font:inherit;border:1px solid #b8c7d9;border-radius:10px;background:white;color:#0b305c;padding:12px;width:100%;margin:6px 0}
button{font-weight:600}button.enviar{background:#0b305c;color:white;border:0}button:disabled{opacity:.45}
img{max-height:230px;max-width:100%;border-radius:10px}p{margin:8px 0} [role=status]{color:#155b48;font-size:15px}
.tirar,.galeria{display:block;position:relative;overflow:hidden;text-align:center;color:#0b305c;cursor:pointer}
.tirar{border:1px solid #b8c7d9;border-radius:10px;padding:12px;margin:8px 0;font-weight:600}
.galeria{padding:9px;font-size:15px;text-decoration:underline}
section label input[type=file]{position:absolute;inset:0;width:100%;height:100%;margin:0;padding:0;border:0;opacity:0;cursor:pointer;font-size:16px}
section label:focus-within{outline:2px solid #2563eb;outline-offset:2px}
section label[hidden]{display:none}
</style></head><body><main>
<small>EDUCATUDO · BIBLIOTECA</small>
<h1><?= htmlspecialchars($rotulo, ENT_QUOTES, 'UTF-8') ?></h1>
<?php if (!$modo): ?>
<p>Atualize a página no computador e escaneie o novo QR Code.</p>
<?php else: ?>
<p>Confira cada foto e toque em Enviar. Os dados aparecem no computador.</p>
<?php foreach ($modo === 'obra' ? ['codigo' => '1. Código de barras (ISBN)', 'foto' => '2. Capa do livro', 'ficha' => '3. Ficha catalográfica'] : ['codigo' => 'Etiqueta do exemplar'] as $tipo => $titulo): ?>
<section data-tipo="<?= $tipo ?>">
    <strong><?= $titulo ?></strong>
    <label class="tirar">
        <span>Tirar foto</span>
        <input type="file" accept="image/*" capture="environment" aria-label="Tirar foto de <?= htmlspecialchars($titulo) ?>">
    </label>
    <label class="galeria">Escolher foto da galeria
        <input type="file" accept="image/*" aria-label="Escolher foto de <?= htmlspecialchars($titulo) ?>">
    </label>
    <img hidden alt="Prévia da foto">
    <?php if ($tipo === 'codigo'): ?>
        <input type="text" aria-label="Código lido" placeholder="Código lido ou digitado" autocomplete="off" maxlength="128">
    <?php elseif ($tipo === 'ficha'): ?>
        <small>Fotografe a ficha catalográfica, no verso da folha de rosto.</small>
    <?php else: ?>
        <small>Envie apenas a capa. A IA vai identificar o livro.</small>
    <?php endif; ?>
    <button type="button" class="enviar" disabled>Enviar <?= $tipo === 'codigo' ? 'código' : ($tipo === 'ficha' ? 'ficha' : 'capa') ?></button>
    <p role="status"></p>
</section>
<?php endforeach; ?>
<script <?= \App\Core\CspPolitica::attrNonce() ?> defer src="<?= htmlspecialchars(URL) ?>/assets/zxing-browser/zxing-browser.min.js"></script>
<?php if (\App\Modulos\Biblioteca\Services\CapturaBiblioteca::continuo((string) $modo)): ?>
<button type="button" id="encerrar-captura" class="mt-4 text-sm text-red-700">Encerrar</button>
<script <?= \App\Core\CspPolitica::attrNonce() ?>>
document.getElementById('encerrar-captura').onclick = async () => {
    const dados = new FormData();
    dados.set('acao', 'encerrar');
    await fetch(location.pathname, {method:'POST', body:dados, credentials:'omit'});
    document.body.insertAdjacentHTML('beforeend', '<p>Conexão encerrada.</p>');
};
</script>
<?php endif; ?>
<script <?= \App\Core\CspPolitica::attrNonce() ?> defer src="<?= htmlspecialchars(URL) ?>/assets/biblioteca/celular.js?v=4"></script>
<?php endif; ?>
</main></body></html>
