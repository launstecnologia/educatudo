<?php
include __DIR__ . '/_topo.php';
$mensagem = $mensagem ?? 'Em construção.';
?>
<div class="w-full">
    <div class="bg-white rounded-xl shadow-lg p-6 border border-gray-200">
        <p class="text-sm text-gray-700"><?= htmlspecialchars((string) $mensagem, ENT_QUOTES, 'UTF-8') ?></p>
        <p class="text-xs text-gray-500 mt-2">Nenhuma cobrança real é gerada nesta tela.</p>
    </div>
</div>
