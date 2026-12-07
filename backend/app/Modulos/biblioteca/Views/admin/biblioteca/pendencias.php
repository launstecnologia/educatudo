<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Pendências';
$page_header_subtitle = 'Multa, dano e perda ficam no histórico mesmo depois da regularização. Multa só nasce se estiver ligada nas configurações.';
$page_header_icon = 'fa-solid fa-triangle-exclamation';
include __DIR__ . '/_cabecalho.php';
?>
<form method="get" class="mb-4 flex gap-2">
    <select name="status" class="px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <?php foreach (['aberta','regularizada','isentada'] as $status): ?>
            <option value="<?= $status ?>" <?= ($filtros['status'] ?? '') === $status ? 'selected' : '' ?>><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo($status)) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="px-4 border rounded-lg" type="submit">Filtrar</button>
</form>
<div class="space-y-3">
<?php if (empty($pendencias)): ?>
    <p class="text-sm text-gray-500">Nenhuma pendência neste filtro.</p>
<?php else: foreach ($pendencias as $pendencia): ?>
    <div class="bg-white rounded-xl shadow-sm p-4 flex flex-wrap justify-between gap-3">
        <div class="text-sm">
            <p class="font-medium"><?= biblioteca_h($pendencia['nome']) ?> · <?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo((string) $pendencia['tipo'])) ?></p>
            <p class="text-gray-500"><?= biblioteca_h($pendencia['titulo'] ?: 'Sem obra') ?> <?= biblioteca_h($pendencia['tombo'] ?? '') ?></p>
            <p>Valor R$ <?= biblioteca_h(number_format((float) $pendencia['valor'], 2, ',', '.')) ?> · <?= biblioteca_badge((string) $pendencia['status']) ?></p>
            <?php if (!empty($pendencia['motivo'])): ?><p class="text-gray-600 mt-1"><?= biblioteca_h($pendencia['motivo']) ?></p><?php endif; ?>
        </div>
        <?php if ($pendencia['status'] === 'aberta'): ?>
        <form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/pendencias/' . (int) $pendencia['id'] . '/regularizar') ?>" class="flex flex-col gap-2 min-w-[220px]">
            <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
            <select name="acao" class="px-3 py-2 border border-gray-300 rounded-lg bg-white text-sm">
                <option value="regularizada">Regularizar</option>
                <option value="isentada">Isentar</option>
            </select>
            <select name="forma" class="px-3 py-2 border border-gray-300 rounded-lg bg-white text-sm">
                <option value="dinheiro">Dinheiro</option>
                <option value="pix">Pix</option>
                <option value="outro">Outro</option>
            </select>
            <input name="motivo" required minlength="5" placeholder="Motivo" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <button class="btn-primary-custom rounded-lg px-3 py-2 text-sm" type="submit">Confirmar</button>
        </form>
        <?php else: ?>
            <a class="text-sm text-accent" href="<?= biblioteca_h($base . '/admin/biblioteca/pendencias/' . (int) $pendencia['id'] . '/recibo') ?>">Recibo</a>
        <?php endif; ?>
    </div>
<?php endforeach; endif; ?>
</div>
