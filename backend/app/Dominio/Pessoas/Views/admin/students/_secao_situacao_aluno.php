<?php
$eventosSituacao = is_array($historico_situacao ?? null) ? $historico_situacao : [];
$alunoInativoOuEncerrado = empty($statusAlunoAtivo) || !empty($matriculaEncerrada);
if ($eventosSituacao === [] && !$alunoInativoOuEncerrado) {
    return;
}
$badgeSituacao = [
    'inativo' => 'bg-red-100 text-red-800',
    'transferido' => 'bg-slate-100 text-slate-700',
    'reativado' => 'bg-green-100 text-green-800',
    'outro' => 'bg-amber-100 text-amber-800',
];
?>
<section class="student-card" id="section-situacao-aluno">
    <div class="student-card-header">
        <div class="flex items-center gap-2">
            <span class="aluno-card-icon"><i class="fa-solid fa-clock-rotate-left"></i></span>
            <div>
                <h3 class="text-base font-semibold text-slate-900">Histórico de situação</h3>
                <p class="text-sm text-slate-500 mt-0.5">Quem inativou, transferiu ou reativou este aluno</p>
            </div>
        </div>
    </div>
    <div class="student-card-body">
        <?php if ($eventosSituacao === []): ?>
            <p class="text-sm text-slate-500">Não há registro de quem marcou este aluno como inativo ou transferido. As próximas mudanças aparecem aqui.</p>
        <?php else: ?>
            <ul class="aluno-timeline space-y-4">
                <?php foreach ($eventosSituacao as $evento): ?>
                    <?php
                    $tipoEv = (string) ($evento['tipo'] ?? 'outro');
                    $badgeEv = $badgeSituacao[$tipoEv] ?? $badgeSituacao['outro'];
                    ?>
                    <li class="relative">
                        <span class="aluno-timeline-dot"></span>
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-sm font-semibold text-slate-900"><?= safe_htmlspecialchars((string) ($evento['titulo'] ?? '')) ?></p>
                            <span class="inline-flex px-2 py-0.5 text-xs font-semibold rounded-full <?= $badgeEv ?>">
                                <?= safe_htmlspecialchars((string) ($evento['quando'] ?? '')) ?>
                            </span>
                        </div>
                        <p class="text-sm text-slate-600 mt-1"><?= safe_htmlspecialchars((string) ($evento['detalhe'] ?? '')) ?></p>
                        <p class="text-xs text-slate-500 mt-1"><?= safe_htmlspecialchars((string) ($evento['autor'] ?? '')) ?></p>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>
