<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
include __DIR__ . '/_topo.php';
?>
<div class="w-full space-y-6">
    <div class="bg-white rounded-xl shadow-lg p-6">
        <h3 class="text-sm font-semibold mb-3">Importar arquivo de retorno</h3>
        <form method="post" action="<?= URL ?>/admin/finance/cnab/retornos/importar" enctype="multipart/form-data" class="flex flex-wrap gap-3 items-end">
            <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
            <input type="file" name="arquivo" required accept=".ret,.txt,text/plain" class="text-sm">
            <button class="btn-primary-custom px-4 py-2 rounded-lg text-sm">Enviar</button>
        </form>
        <p class="text-xs text-gray-500 mt-2">Arquivo estruturalmente inválido não altera finanças. Duplicidade por hash é bloqueada.</p>
    </div>
    <div class="bg-white rounded-xl border overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50"><tr><th class="px-4 py-3 text-left">Arquivo</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3 text-right">Registros</th><th class="px-4 py-3 text-right">Ações</th></tr></thead>
            <tbody class="divide-y">
            <?php if (($retornos ?? []) === []): ?><tr><td colspan="4" class="px-4 py-8 text-gray-500">Nenhum retorno</td></tr><?php endif; ?>
            <?php foreach ($retornos as $r): ?>
                <tr>
                    <td class="px-4 py-3"><?= $esc($r['nome_arquivo']) ?></td>
                    <td class="px-4 py-3"><?= $esc($r['status']) ?> (<?= (int)$r['progresso_pct'] ?>%)</td>
                    <td class="px-4 py-3 text-right"><?= (int)$r['qtd_registros'] ?></td>
                    <td class="px-4 py-3 text-right"><a class="text-primary hover:underline" href="<?= URL ?>/admin/finance/cnab/retornos/<?= (int)$r['id'] ?>">Abrir</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
