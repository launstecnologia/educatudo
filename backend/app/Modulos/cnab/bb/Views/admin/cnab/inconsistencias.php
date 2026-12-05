<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
include __DIR__ . '/_topo.php';
?>
<div class="w-full">
    <div class="bg-white rounded-xl border overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50"><tr>
                <th class="px-4 py-3 text-left">Tipo</th><th class="px-4 py-3 text-left">Mensagem</th><th class="px-4 py-3 text-left">Sev.</th><th class="px-4 py-3 text-right">Ações</th>
            </tr></thead>
            <tbody class="divide-y">
            <?php if (($itens ?? []) === []): ?><tr><td colspan="4" class="px-4 py-8 text-gray-500">Nenhuma inconsistência aberta</td></tr><?php endif; ?>
            <?php foreach ($itens as $i): ?>
                <tr>
                    <td class="px-4 py-3"><?= $esc($i['tipo']) ?></td>
                    <td class="px-4 py-3"><?= $esc($i['mensagem']) ?></td>
                    <td class="px-4 py-3"><?= $esc($i['severidade']) ?></td>
                    <td class="px-4 py-3 text-right">
                        <form method="post" action="<?= URL ?>/admin/finance/cnab/inconsistencias/<?= (int)$i['id'] ?>/resolver" class="inline">
                            <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                            <button name="status" value="resolvida" class="text-primary text-sm mr-2">Resolver</button>
                            <button name="status" value="ignorada" class="text-gray-500 text-sm">Ignorar</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
