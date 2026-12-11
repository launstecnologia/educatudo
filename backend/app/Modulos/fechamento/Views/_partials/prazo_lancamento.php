<?php
/**
 * Prazo de lançamento (decisão 24). Espera $prazoAno e $prazoPeriodo (ou $prazoData).
 * O texto vem de PrazoLancamentoService::avisoDoPrazo (fonte única do prazo).
 */
$avisoPrazo = null;
try {
    $avisoPrazo = \App\Modulos\Fechamento\Services\PrazoLancamentoService::avisoDoPrazo(
        (int) ($prazoAno ?? 0),
        (int) ($prazoPeriodo ?? 0),
        isset($prazoData) ? (string) $prazoData : null
    );
} catch (\Throwable $e) {
    $avisoPrazo = null;
}
if ($avisoPrazo !== null):
    $tomPrazo = [
        'info' => 'border-blue-200 bg-blue-50 text-blue-800',
        'alerta' => 'border-amber-200 bg-amber-50 text-amber-800',
        'encerrado' => 'border-red-200 bg-red-50 text-red-800',
        'sem_corte' => 'border-gray-200 bg-gray-50 text-gray-600',
    ][$avisoPrazo['tom']] ?? 'border-gray-200 bg-gray-50 text-gray-600';
?>
<div class="mb-4 rounded-lg border px-4 py-2 text-sm <?= $tomPrazo ?>" data-prazo-lancamento><?= htmlspecialchars($avisoPrazo['texto'], ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
