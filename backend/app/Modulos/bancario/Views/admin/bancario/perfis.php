<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$perfis = $perfis ?? [];
$csrf_token = $csrf_token ?? '';
$ativo = 'perfis';
include __DIR__ . '/_topo.php';
?>
<div class="w-full space-y-6 mt-6">
    <form method="post" action="<?= URL ?>/admin/finance/bancario/perfis/salvar" class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Perfil de cobrança</p>
                    <p class="text-sm text-gray-500 mt-0.5">Desconto, multa e juros ficam guardados. Ainda não são enviados ao banco.</p>
                </div>
            </div>
            <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Gravar perfil</button>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
            <label class="block text-sm md:col-span-3"><span class="font-medium text-gray-700">Nome</span>
                <input name="nome" required maxlength="120" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Desconto</span>
                <select name="desconto_tipo" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    <option value="nenhum">Nenhum</option>
                    <option value="fixo">Fixo</option>
                    <option value="percentual">Percentual</option>
                </select>
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Valor do desconto</span>
                <input name="desconto_valor" value="0.00" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Multa %</span>
                <input name="multa_percentual" value="2.00" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Juros % ao mês</span>
                <input name="juros_percentual_mes" value="1.00" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Emissão</span>
                <select name="estrategia_emissao" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    <option value="sob_demanda">Sob demanda</option>
                    <option value="mensal">Mensal</option>
                    <option value="antecipada">Antecipada</option>
                    <option value="manual">Manual</option>
                    <option value="lote">Lote</option>
                </select>
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Vigência</span>
                <input name="vigencia_inicio" type="date" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
        </div>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 w-full overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nome</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Desconto</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Multa</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Juros</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Emissão</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 text-sm text-gray-700">
            <?php if ($perfis === []): ?>
                <tr><td colspan="5" class="px-6 py-8 text-gray-500">Nenhum perfil gravado.</td></tr>
            <?php endif; ?>
            <?php foreach ($perfis as $perfil): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4"><?= $esc($perfil['nome']) ?></td>
                    <td class="px-6 py-4"><?= $esc($perfil['desconto_tipo']) ?> <?= $esc($perfil['desconto_valor']) ?></td>
                    <td class="px-6 py-4"><?= $esc($perfil['multa_percentual']) ?></td>
                    <td class="px-6 py-4"><?= $esc($perfil['juros_percentual_mes']) ?></td>
                    <td class="px-6 py-4"><?= $esc($perfil['estrategia_emissao']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
