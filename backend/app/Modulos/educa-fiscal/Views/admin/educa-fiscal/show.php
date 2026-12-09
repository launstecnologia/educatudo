<?php
$ficha = is_array($ficha ?? null) ? $ficha : [];
$rotulos = [
    'autorizado' => 'Autorizada',
    'cancelado' => 'Cancelada',
    'rejeitado' => 'Rejeitada',
    'na_fila' => 'Na fila',
    'processando' => 'Processando',
    'desconhecido' => 'Desconhecida',
    'cancelamento_pendente' => 'Cancelando',
    'transmitindo' => 'Transmitindo',
];
$tipos = ['nfse' => 'NFS-e municipal', 'nfsen' => 'NFS-e nacional', 'nfe' => 'NF-e', 'nfce' => 'NFC-e'];
$origens = ['fin' => 'Financeiro', 'shop' => 'EducaShop', 'pdv' => 'PDV'];
$situacao = (string) ($ficha['situacao'] ?? '');
?>
<div class="mb-8">
    <div class="flex justify-between items-center gap-4">
        <div>
            <h2 class="text-2xl font-bold text-gray-900 mb-2"><?= htmlspecialchars((string) ($ficha['referencia'] ?? '')) ?></h2>
            <p class="text-gray-600"><?= htmlspecialchars($tipos[$ficha['tipo'] ?? ''] ?? '') ?> · <?= htmlspecialchars($origens[$ficha['origem'] ?? ''] ?? 'Origem não informada') ?></p>
        </div>
        <a href="<?= URL ?>/admin/educa-fiscal" class="text-gray-600 hover:text-gray-900">← Voltar</a>
    </div>
</div>

<div class="space-y-6">
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div>
                <p class="text-sm font-semibold text-gray-900">Documento</p>
                <p class="text-sm text-gray-500 mt-0.5"><?= htmlspecialchars((string) ($ficha['razao_social'] ?? '')) ?> · competência <?= htmlspecialchars((string) ($ficha['competencia'] ?? '')) ?></p>
            </div>
            <?php if (!empty($pode_exportar) && !empty($ficha['tem_xml'])): ?>
            <a href="<?= URL ?>/admin/educa-fiscal/exportar/<?= (int) ($ficha['id'] ?? 0) ?>/xml" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-medium">Baixar XML</a>
            <?php endif; ?>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
            <p><span class="text-gray-500">Situação</span><br><span class="font-medium text-gray-900"><?= htmlspecialchars($rotulos[$situacao] ?? $situacao) ?></span></p>
            <p><span class="text-gray-500">Total</span><br><span class="font-medium text-gray-900"><?= htmlspecialchars((string) ($ficha['total'] ?? '')) ?></span></p>
            <p><span class="text-gray-500">Base</span><br><span class="font-medium text-gray-900"><?= htmlspecialchars((string) ($ficha['base_tributavel'] ?? '')) ?></span></p>
            <p><span class="text-gray-500">Protocolo</span><br><span class="font-medium text-gray-900"><?= htmlspecialchars((string) ($ficha['protocolo'] ?? '')) ?></span></p>
            <p class="md:col-span-2"><span class="text-gray-500">Chave</span><br><span class="font-medium text-gray-900 break-all"><?= htmlspecialchars((string) ($ficha['chave_acesso'] ?? '')) ?></span></p>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
            <p class="text-sm font-semibold text-gray-900">Itens</p>
        </div>
        <div class="p-5">
            <?php if (($ficha['itens'] ?? []) === []): ?>
            <p class="text-sm text-gray-500">Sem itens no snapshot.</p>
            <?php else: ?>
            <ul class="divide-y divide-gray-100">
                <?php foreach ($ficha['itens'] as $item): ?>
                <li class="py-2 flex justify-between gap-4 text-sm">
                    <span class="text-gray-900"><?= htmlspecialchars((string) $item['descricao']) ?></span>
                    <span class="text-gray-700"><?= htmlspecialchars((string) $item['valor']) ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <?php if (($ficha['pessoas'] ?? []) !== []): ?>
            <div class="mt-4 text-sm text-gray-700">
                <?php foreach ($ficha['pessoas'] as $pessoa): ?>
                <p><?= htmlspecialchars((string) $pessoa['campo']) ?>: <?= htmlspecialchars((string) $pessoa['valor']) ?></p>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
            <p class="text-sm font-semibold text-gray-900">Linha do tempo</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-white">
                    <tr>
                        <?php foreach (['Quando', 'Evento', 'Situação', 'Protocolo'] as $coluna): ?>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider"><?= htmlspecialchars($coluna) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach ($ficha['timeline'] ?? [] as $evento): ?>
                    <tr>
                        <td class="px-6 py-3 text-sm text-gray-700"><?= htmlspecialchars((string) $evento['ocorrido_em']) ?></td>
                        <td class="px-6 py-3 text-sm text-gray-900"><?= htmlspecialchars((string) $evento['tipo']) ?></td>
                        <td class="px-6 py-3 text-sm text-gray-700"><?= htmlspecialchars($rotulos[$evento['situacao']] ?? (string) $evento['situacao']) ?></td>
                        <td class="px-6 py-3 text-sm text-gray-700"><?= htmlspecialchars((string) $evento['protocolo']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
