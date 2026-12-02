<?php
$pendenciasLiberacao = $pendencias_liberacao ?? [];
if (!is_array($pendenciasLiberacao) || $pendenciasLiberacao === []) {
    return;
}
?>
<div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
    <p class="font-semibold">Esta jornada ainda não está liberada para o aluno.</p>
    <ul class="mt-2 list-disc space-y-1 pl-5">
        <?php foreach ($pendenciasLiberacao as $pendencia): ?>
            <li><?= htmlspecialchars((string) $pendencia) ?></li>
        <?php endforeach; ?>
    </ul>
</div>
