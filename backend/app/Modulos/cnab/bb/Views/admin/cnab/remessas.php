<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
include __DIR__ . '/_topo.php';
$remessas = $remessas ?? [];
?>
<div class="w-full space-y-4">
    <div class="flex justify-end"><a href="<?= URL ?>/admin/finance/cnab/remessas/nova" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Nova remessa</a></div>
    <div class="bg-white rounded-xl border shadow-sm overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50"><tr>
                <th class="px-4 py-3 text-left">Arquivo</th><th class="px-4 py-3 text-left">Seq.</th><th class="px-4 py-3 text-right">Títulos</th><th class="px-4 py-3 text-right">Valor</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Ações</th>
            </tr></thead>
            <tbody class="divide-y">
            <?php if ($remessas === []): ?><tr><td colspan="6" class="px-4 py-8 text-gray-500">Nenhuma remessa</td></tr><?php endif; ?>
            <?php foreach ($remessas as $r): ?>
                <tr>
                    <td class="px-4 py-3"><?= $esc($r['nome_arquivo']) ?><div class="text-xs text-gray-400"><?= $esc(substr($r['hash_sha256'],0,12)) ?>…</div></td>
                    <td class="px-4 py-3"><?= (int)$r['sequencia_arquivo'] ?></td>
                    <td class="px-4 py-3 text-right"><?= (int)$r['qtd_titulos'] ?></td>
                    <td class="px-4 py-3 text-right"><?= number_format((float)$r['valor_total'], 2, ',', '.') ?></td>
                    <td class="px-4 py-3"><?= $esc($r['status']) ?></td>
                    <td class="px-4 py-3 text-right"><a class="text-primary hover:underline" href="<?= URL ?>/admin/finance/cnab/remessas/<?= (int)$r['id'] ?>">Abrir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
