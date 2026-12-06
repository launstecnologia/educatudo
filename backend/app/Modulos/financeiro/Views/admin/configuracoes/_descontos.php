<?php /** @var array $config @var string $csrf_token @var callable $h */ ?>
<form method="POST" action="<?= URL ?>/admin/finance/settings" class="w-full">
    <input type="hidden" name="_token" value="<?= $h($csrf_token) ?>">
    <input type="hidden" name="aba" value="descontos">

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div>
                <p class="text-sm font-semibold text-gray-900">Desconto de pontualidade</p>
                <p class="text-sm text-gray-500 mt-0.5">Desconto para quem paga até o dia limite do mês. Deixe 0% para não conceder.</p>
            </div>
        </div>
        <div class="p-5 grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="space-y-6">
                <div>
                    <label for="desconto_pontualidade_pct" class="fin-rotulo">Desconto (%)</label>
                    <input type="number" id="desconto_pontualidade_pct" name="desconto_pontualidade_pct" step="0.01" min="0" max="100"
                           value="<?= $h(number_format((float) ($config['desconto_pontualidade_pct'] ?? 0), 2, '.', '')) ?>"
                           class="fin-campo" data-desc-pct>
                    <p class="fin-ajuda">Percentual abatido do valor da parcela.</p>
                </div>
                <div>
                    <label for="desconto_pontualidade_dia" class="fin-rotulo">Pagar até o dia</label>
                    <input type="number" id="desconto_pontualidade_dia" name="desconto_pontualidade_dia" min="1" max="31"
                           value="<?= $h((int) ($config['desconto_pontualidade_dia'] ?? 5)) ?>"
                           class="fin-campo" data-desc-dia>
                    <p class="fin-ajuda">Dia do mês (1 a 31) até o qual o desconto vale.</p>
                </div>
            </div>
            <div class="rounded-lg border border-gray-200 bg-gray-50 p-4" data-desc-exemplo>
                <p class="text-sm font-semibold text-gray-900 mb-1">Como fica na prática</p>
                <p class="text-sm text-gray-700" data-desc-texto></p>
            </div>
        </div>
        <div class="px-5 py-4 bg-gray-50/70 border-t border-gray-200 flex justify-end">
            <button type="submit" class="inline-flex items-center justify-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                <i class="fa-solid fa-check mr-2"></i>Salvar descontos
            </button>
        </div>
    </div>
</form>
