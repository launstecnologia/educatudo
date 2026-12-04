<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Reservas';
$page_header_subtitle = 'A fila segue a ordem de criação. A retirada expira e passa para o próximo.';
$page_header_icon = 'fa-solid fa-clock';
include __DIR__ . '/_cabecalho.php';
?>
<form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/reservas/salvar') ?>" class="bg-white rounded-xl shadow-lg p-6 mb-6 grid grid-cols-1 md:grid-cols-3 gap-4">
    <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
    <input name="obra_id" required type="number" min="1" placeholder="Id da obra" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    <input name="leitor_id" required type="number" min="1" placeholder="Id do leitor" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    <button class="btn-primary-custom rounded-lg" type="submit">Reservar</button>
</form>
<form method="get" class="mb-4 flex gap-3">
    <input name="q" value="<?= biblioteca_h($filtros['q'] ?? '') ?>" placeholder="Obra ou tombo" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg">
    <select name="status" class="px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="">Ativas e histórico recente</option>
        <?php foreach (['aguardando','disponibilizada','atendida','cancelada','expirada'] as $status): ?>
            <option value="<?= $status ?>" <?= ($filtros['status'] ?? '') === $status ? 'selected' : '' ?>><?= biblioteca_h(\App\Modulos\Biblioteca\Services\BibliotecaRegras::rotulo($status)) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="px-4 border rounded-lg" type="submit">Filtrar</button>
</form>
<div class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-3">Obra</th><th class="px-4 py-3">Leitor</th><th class="px-4 py-3">Tombo</th><th class="px-4 py-3">Situação</th><th class="px-4 py-3">Expira</th><th></th></tr></thead>
        <tbody>
        <?php if (empty($reservas)): ?>
            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Nenhuma reserva.</td></tr>
        <?php else: foreach ($reservas as $reserva): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3"><?= biblioteca_h($reserva['titulo']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($reserva['nome']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($reserva['tombo']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_badge((string) $reserva['status']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_data($reserva['expira_em']) ?></td>
                <td class="px-4 py-3">
                    <?php if ($reserva['status'] === 'disponibilizada'): ?>
                        <a class="inline-block btn-primary-custom rounded-lg px-3 py-2 text-sm" href="<?= biblioteca_h($base . '/admin/biblioteca/retirada?reserva=' . (int) $reserva['id']) ?>">Liberar retirada</a>
                    <?php endif; ?>
                    <?php if (in_array($reserva['status'], ['aguardando', 'disponibilizada'], true)): ?>
                    <form method="post" action="<?= biblioteca_h($base . '/admin/biblioteca/reservas/' . (int) $reserva['id'] . '/cancelar') ?>">
                        <input type="hidden" name="_token" value="<?= biblioteca_h($csrf_token) ?>">
                        <button class="text-xs text-red-700" type="submit">Cancelar</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
