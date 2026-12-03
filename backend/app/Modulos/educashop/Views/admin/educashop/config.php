<?php
$config = $config ?? [];
require __DIR__ . '/_nav.php';
?>
<div class="w-full">
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
        <form method="POST" action="<?= URL ?>/admin/educashop/config" class="space-y-6">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nome da loja</label>
                    <input name="nome_loja" value="<?= htmlspecialchars((string) ($config['nome_loja'] ?? 'EducaShop')) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Pedido mínimo (centavos)</label>
                    <input type="number" min="0" name="pedido_minimo_centavos" value="<?= (int) ($config['pedido_minimo_centavos'] ?? 0) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                    <p class="text-xs text-gray-500 mt-1">Ex.: 5000 = R$ 50,00</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Prazo da reserva (minutos)</label>
                    <input type="number" min="5" max="240" name="prazo_reserva_minutos" value="<?= (int) ($config['prazo_reserva_minutos'] ?? 30) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
                <div class="flex items-center pt-6">
                    <label class="inline-flex items-center gap-2 text-sm font-medium">
                        <input type="checkbox" name="ativa" value="1" <?= !empty($config['ativa']) ? 'checked' : '' ?>>
                        Loja ativa (aceita checkout)
                    </label>
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg font-semibold">Salvar</button>
            </div>
        </form>
    </div>
</div>
