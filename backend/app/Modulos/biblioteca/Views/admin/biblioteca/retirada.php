<?php
require_once __DIR__ . '/_nav.php';
$page_header_title = 'Liberar retirada';
include __DIR__ . '/_cabecalho.php';
?>
<div class="bg-white rounded-xl shadow-sm p-5 space-y-4">
    <h2 class="font-semibold text-xl">Liberar retirada</h2>
    <?php if ($erro): ?><p role="alert" class="text-red-700"><?= biblioteca_h($erro) ?></p><?php endif; ?>
    <form method="post" class="space-y-4">
        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
        <?php if ($reserva): ?>
            <p class="text-lg font-semibold"><?= biblioteca_h($reserva['titulo']) ?></p>
            <p>Entregar a <strong><?= biblioteca_h($reserva['nome']) ?></strong> <?= biblioteca_h($reserva['ra'] ?? $reserva['codigo_prof'] ?? '') ?></p>
            <p>Tombo <?= biblioteca_h($reserva['tombo']) ?> · Devolução em <?= biblioteca_data($previsto) ?></p>
            <input type="hidden" name="codigo" value="<?= biblioteca_h($codigo) ?>">
            <button class="btn-primary-custom px-4 py-3 rounded-lg" name="confirmar" value="<?= (int) $reserva['id'] ?>">Confirmar empréstimo</button>
            <a class="inline-block p-3" href="<?= biblioteca_h($base . '/admin/biblioteca/retirada?reserva=' . $reservaId) ?>">Ler novamente</a>
        <?php else: ?>
            <p>Leia a etiqueta da biblioteca. O ISBN da edição pode ser igual em vários exemplares.</p>
            <label class="block">Tombo ou código de barras
                <input name="codigo" required autocomplete="off" class="block border rounded-lg w-full px-4 py-3">
            </label>
            <?php $campoCamera = 'codigo'; require __DIR__ . '/_camera.php'; ?>
            <button class="btn-primary-custom px-4 py-3 rounded-lg">Conferir exemplar</button>
        <?php endif; ?>
    </form>
    <div class="flex flex-wrap gap-4 text-accent text-sm">
        <a href="<?= biblioteca_h($base . '/admin/biblioteca/acervo/nova') ?>">Cadastrar por foto ou ISBN</a>
        <a href="<?= biblioteca_h($base . '/admin/biblioteca/exemplares/novo') ?>">Cadastrar exemplar</a>
        <a href="<?= biblioteca_h($base . '/admin/biblioteca/emprestimos?novo=1') ?>">Empréstimo sem reserva</a>
    </div>
</div>
