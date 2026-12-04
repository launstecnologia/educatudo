<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<div class="w-full">
    <div class="rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
        <p class="font-semibold">A estrutura bancária ainda não está neste banco.</p>
        <p class="mt-1">Aplique as migrations do módulo pelo painel Master. Esta tela não executa migration.</p>
    </div>
</div>
