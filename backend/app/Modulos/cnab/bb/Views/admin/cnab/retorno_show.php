<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
include __DIR__ . '/_topo.php';
$r = $retorno;
$itens = $itens ?? [];
?>
<div class="w-full space-y-6">
    <div class="bg-white rounded-xl shadow-lg p-6">
        <div class="grid md:grid-cols-3 gap-4 text-sm">
            <div><p class="text-gray-500">Arquivo</p><p class="font-medium"><?= $esc($r['nome_arquivo']) ?></p></div>
            <div><p class="text-gray-500">Status</p><p><?= $esc($r['status']) ?> · <?= (int)$r['progresso_pct'] ?>%</p></div>
            <div><p class="text-gray-500">Convênio</p><p><?= $esc($r['convenio'] ?? '—') ?></p></div>
        </div>
        <?php if (in_array($r['status'], ['previa','processando','processado_parcial'], true)): ?>
        <form method="post" action="<?= URL ?>/admin/finance/cnab/retornos/<?= (int)$r['id'] ?>/processar" class="mt-4">
            <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
            <button class="btn-primary-custom px-4 py-2 rounded-lg text-sm" data-csp-confirm="Aplicar eventos financeiros deste retorno?">Confirmar processamento</button>
        </form>
        <?php endif; ?>
    </div>
    <div class="bg-white rounded-xl border overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50"><tr>
                <th class="px-3 py-2 text-left">Nosso Nº</th><th class="px-3 py-2 text-left">Mov.</th><th class="px-3 py-2 text-right">Pago</th><th class="px-3 py-2 text-left">Título</th><th class="px-3 py-2 text-left">Status</th>
            </tr></thead>
            <tbody class="divide-y">
            <?php foreach ($itens as $i): ?>
                <tr>
                    <td class="px-3 py-2"><?= $esc($i['nosso_numero']) ?></td>
                    <td class="px-3 py-2"><?= $esc($i['codigo_movimento']) ?></td>
                    <td class="px-3 py-2 text-right"><?= $esc($i['valor_pago'] ?? '—') ?></td>
                    <td class="px-3 py-2"><?= $i['titulo_id'] ? '#'.(int)$i['titulo_id'] : 'não identificado' ?></td>
                    <td class="px-3 py-2"><?= $esc($i['status_item']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
