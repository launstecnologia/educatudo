<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
include __DIR__ . '/_topo.php';
$r = $remessa;
?>
<div class="w-full space-y-6">
    <div class="bg-white rounded-xl shadow-lg p-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
            <div><p class="text-gray-500">Arquivo</p><p class="font-medium"><?= $esc($r['nome_arquivo']) ?></p></div>
            <div><p class="text-gray-500">Hash SHA-256</p><p class="font-mono text-xs break-all"><?= $esc($r['hash_sha256']) ?></p></div>
            <div><p class="text-gray-500">Status</p><p class="font-medium"><?= $esc($r['status']) ?></p></div>
            <div><p class="text-gray-500">Sequência</p><p><?= (int)$r['sequencia_arquivo'] ?></p></div>
            <div><p class="text-gray-500">Títulos</p><p><?= (int)$r['qtd_titulos'] ?></p></div>
            <div><p class="text-gray-500">Valor</p><p>R$ <?= number_format((float)$r['valor_total'], 2, ',', '.') ?></p></div>
        </div>
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="<?= URL ?>/admin/finance/cnab/remessas/<?= (int)$r['id'] ?>/download" class="btn-primary-custom px-4 py-2 rounded-lg text-sm">Baixar (mesmos bytes)</a>
            <form method="post" action="<?= URL ?>/admin/finance/cnab/remessas/<?= (int)$r['id'] ?>/envio" class="flex gap-2 items-center">
                <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                <input name="protocolo" placeholder="Protocolo (opcional)" class="border rounded-lg px-3 py-2 text-sm">
                <button class="px-4 py-2 border rounded-lg text-sm">Informar envio</button>
            </form>
        </div>
        <p class="text-xs text-gray-500 mt-3">Baixar não confirma transmissão. Informe envio só após enviar no canal BB.</p>
    </div>
    <div class="bg-white rounded-xl border overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50"><tr><th class="px-3 py-2 text-left">Nosso Nº</th><th class="px-3 py-2 text-left">Pagador</th><th class="px-3 py-2 text-right">Valor</th></tr></thead>
            <tbody class="divide-y">
            <?php foreach (($itens ?? []) as $i): ?>
                <tr><td class="px-3 py-2"><?= $esc($i['nosso_numero']) ?></td><td class="px-3 py-2"><?= $esc($i['pagador_nome']) ?></td><td class="px-3 py-2 text-right"><?= number_format((float)$i['valor_nominal'], 2, ',', '.') ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
