<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$carteiras = $carteiras ?? [];
include __DIR__ . '/_topo.php';
?>
<div class="w-full space-y-4">
    <div class="flex justify-end">
        <a href="<?= URL ?>/admin/finance/cnab/carteiras/nova" class="btn-primary-custom inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold">
            <i class="fa-solid fa-plus mr-2"></i> Nova carteira
        </a>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nome</th>
                        <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Agência / Conta</th>
                        <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Convênio / Carteira</th>
                        <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Ambiente</th>
                        <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th class="px-5 py-3 text-right text-xs font-medium text-gray-500 uppercase">Ações</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                <?php if ($carteiras === []): ?>
                    <tr><td colspan="6" class="px-5 py-8 text-sm text-gray-500">Nenhuma carteira. Configure antes de gerar remessa.</td></tr>
                <?php endif; ?>
                <?php foreach ($carteiras as $c): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-5 py-3 text-sm font-medium text-gray-900">
                            <?= $esc($c['nome']) ?>
                            <?php if (!empty($c['padrao'])): ?><span class="ml-1 text-xs text-gray-500">(padrão)</span><?php endif; ?>
                        </td>
                        <td class="px-5 py-3 text-sm text-gray-700"><?= $esc($c['agencia']) ?> / <?= $esc($c['numero_conta']) ?>-<?= $esc($c['digito_conta'] ?? '') ?></td>
                        <td class="px-5 py-3 text-sm text-gray-700"><?= $esc($c['convenio']) ?> · <?= $esc($c['carteira_cobranca']) ?></td>
                        <td class="px-5 py-3 text-sm text-gray-700"><?= $esc($c['ambiente_operacional']) ?></td>
                        <td class="px-5 py-3 text-sm"><?= $esc($c['status']) ?></td>
                        <td class="px-5 py-3 text-right text-sm">
                            <a href="<?= URL ?>/admin/finance/cnab/carteiras/<?= (int) $c['id'] ?>/editar" class="text-primary hover:underline">Editar</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
