<?php /** @var array $config @var string $csrf_token @var callable $h */ ?>
<form method="POST" action="<?= URL ?>/admin/finance/settings" class="w-full">
    <input type="hidden" name="_token" value="<?= $h($csrf_token) ?>">
    <input type="hidden" name="aba" value="juros">

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div>
                <p class="text-sm font-semibold text-gray-900">Juros por atraso</p>
                <p class="text-sm text-gray-500 mt-0.5">Cobrados por dia de atraso, a partir do dia seguinte ao vencimento.</p>
            </div>
        </div>
        <div class="p-5 grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div>
                <label for="juros_mensal" class="fin-rotulo">Juros mensal (%)</label>
                <input type="number" id="juros_mensal" name="juros_mensal" step="0.01" min="0" max="100"
                       value="<?= $h(number_format((float) ($config['juros_mensal'] ?? 1), 2, '.', '')) ?>"
                       class="fin-campo" data-sim-origem="juros">
                <p class="fin-ajuda">Juros simples: cada dia de atraso cobra o percentual mensal dividido por 30, sobre o valor da parcela.</p>
            </div>
            <?php
            $simuladorJuros = (float) ($config['juros_mensal'] ?? 1);
            $simuladorMulta = (float) ($config['multa_atraso'] ?? 2);
            require __DIR__ . '/_simulador.php';
            ?>
        </div>
        <div class="px-5 py-4 bg-gray-50/70 border-t border-gray-200 flex justify-end">
            <button type="submit" class="inline-flex items-center justify-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                <i class="fa-solid fa-check mr-2"></i>Salvar juros
            </button>
        </div>
    </div>
</form>
