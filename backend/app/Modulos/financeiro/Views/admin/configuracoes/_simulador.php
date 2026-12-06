<?php
/**
 * Simulação de encargos. A conta é a mesma de FinanceContractService::calcularEncargos.
 * Os valores iniciais são calculados aqui; o JS recalcula enquanto a pessoa digita.
 *
 * @var float $simuladorJuros
 * @var float $simuladorMulta
 */
$valorExemplo = 1000.00;
$diasExemplo = 10;
$multaExemplo = round($valorExemplo * ($simuladorMulta / 100), 2);
$jurosExemplo = round($valorExemplo * ($simuladorJuros / 100 / 30) * $diasExemplo, 2);
$dinheiro = static fn (float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
?>
<div class="rounded-lg border border-gray-200 bg-gray-50 p-4"
     data-simulador data-juros="<?= $h($simuladorJuros) ?>" data-multa="<?= $h($simuladorMulta) ?>" data-valor="<?= $h($valorExemplo) ?>">
    <p class="text-sm font-semibold text-gray-900 mb-1">Como fica na prática</p>
    <p class="text-sm text-gray-600 mb-3">
        Parcela de <?= $h($dinheiro($valorExemplo)) ?> paga com
        <input type="number" min="1" max="365" value="<?= $h($diasExemplo) ?>" data-sim-dias
               class="fin-campo" style="width: 4.5rem; display: inline-block; padding: 0.15rem 0.4rem;" aria-label="Dias de atraso">
        dia(s) de atraso:
    </p>
    <dl class="text-sm space-y-1">
        <div class="flex justify-between"><dt class="text-gray-600">Multa</dt><dd class="font-medium text-gray-900" data-sim-multa><?= $h($dinheiro($multaExemplo)) ?></dd></div>
        <div class="flex justify-between"><dt class="text-gray-600">Juros</dt><dd class="font-medium text-gray-900" data-sim-juros><?= $h($dinheiro($jurosExemplo)) ?></dd></div>
        <div class="flex justify-between border-t border-gray-200 pt-2 mt-2"><dt class="font-semibold text-gray-900">Total a pagar</dt><dd class="font-semibold text-gray-900" data-sim-total><?= $h($dinheiro($valorExemplo + $multaExemplo + $jurosExemplo)) ?></dd></div>
    </dl>
</div>
