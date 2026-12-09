<?php
$filho = is_array($filho ?? null) ? $filho : ['id' => 0, 'nome' => ''];
$lista = is_array($lista ?? null) ? $lista : ['itens' => [], 'paginacao' => ['total' => 0, 'page' => 1, 'total_pages' => 1]];
$tipos = ['nfse' => 'NFS-e', 'nfsen' => 'NFS-e nacional', 'nfe' => 'NF-e', 'nfce' => 'NFC-e'];
$rotulos = ['autorizado' => 'Autorizada', 'cancelado' => 'Cancelada'];
$pag = is_array($lista['paginacao'] ?? null) ? $lista['paginacao'] : [];
?>
<div class="mb-6">
    <h2 class="text-2xl font-bold text-gray-900">Notas fiscais</h2>
    <p class="text-sm text-gray-500 mt-1"><?= htmlspecialchars((string) $filho['nome']) ?></p>
</div>

<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <?php foreach (['Referência', 'Tipo', 'Competência', 'Total', 'Situação', ''] as $coluna): ?>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider"><?= htmlspecialchars($coluna) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php if (($lista['itens'] ?? []) === []): ?>
                <tr>
                    <td colspan="6" class="px-6 py-12 text-center text-gray-500">Nenhuma nota autorizada deste filho.</td>
                </tr>
                <?php endif; ?>
                <?php foreach ($lista['itens'] as $item): ?>
                <tr>
                    <td class="px-6 py-4 text-sm text-gray-900"><?= htmlspecialchars((string) $item['referencia']) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700"><?= htmlspecialchars($tipos[$item['tipo']] ?? (string) $item['tipo']) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700"><?= htmlspecialchars((string) $item['competencia']) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-900"><?= htmlspecialchars((string) $item['total']) ?></td>
                    <td class="px-6 py-4 text-sm">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= ($item['situacao'] ?? '') === 'autorizado' ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-700' ?>"><?= htmlspecialchars($rotulos[$item['situacao']] ?? (string) $item['situacao']) ?></span>
                    </td>
                    <td class="px-6 py-4 text-right">
                        <a href="<?= URL ?>/pais/filhos/<?= (int) $filho['id'] ?>/educa-fiscal/<?= (int) $item['id'] ?>/xml" class="text-sm font-medium text-gray-700 hover:text-gray-900">Baixar XML</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php
$page = (int) ($pag['page'] ?? 1);
$totalPages = (int) ($pag['total_pages'] ?? 1);
?>
<?php if ($totalPages > 1): ?>
<div class="mt-4 flex justify-end gap-2 text-sm">
    <?php if ($page > 1): ?>
    <a class="px-3 py-1 border border-gray-300 rounded-lg" href="<?= URL ?>/pais/filhos/<?= (int) $filho['id'] ?>/educa-fiscal?page=<?= $page - 1 ?>">Anterior</a>
    <?php endif; ?>
    <?php if ($page < $totalPages): ?>
    <a class="px-3 py-1 border border-gray-300 rounded-lg" href="<?= URL ?>/pais/filhos/<?= (int) $filho['id'] ?>/educa-fiscal?page=<?= $page + 1 ?>">Próxima</a>
    <?php endif; ?>
</div>
<?php endif; ?>
