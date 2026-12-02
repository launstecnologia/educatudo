<?php
/** @var array<string, mixed> $item */
$item = $item ?? [];
$publicos = is_array($item['publicos'] ?? null) ? $item['publicos'] : [];
$midias = is_array($item['midias'] ?? null) ? $item['midias'] : [];
$rotulos = [];
foreach ($publicos as $publico) {
    if (($publico['tipo'] ?? '') === 'turma' && !empty($publico['turma_nome'])) {
        $rotulos[] = (string) $publico['turma_nome'];
    } elseif (($publico['tipo'] ?? '') === 'escola') {
        $rotulos[] = 'Toda a escola';
    } elseif (($publico['tipo'] ?? '') === 'aluno') {
        $rotulos[] = 'Aluno específico';
    } elseif (!empty($publico['referencia_texto'])) {
        $rotulos[] = (string) $publico['referencia_texto'];
    }
}
$quando = (string) ($item['publicada_em'] ?? $item['created_at'] ?? '');
$filhosTurma = is_array($item['filhos_turma'] ?? null) ? $item['filhos_turma'] : [];
$inicial = mb_strtoupper(mb_substr((string) ($item['autor_nome'] ?? 'E'), 0, 1));
$status = (string) ($item['status'] ?? '');
$cores = [
    'publicada' => 'bg-emerald-100 text-emerald-800',
    'rascunho' => 'bg-gray-100 text-gray-700',
    'agendada' => 'bg-sky-100 text-sky-800',
    'aguardando_aprovacao' => 'bg-amber-100 text-amber-800',
    'rejeitada' => 'bg-red-100 text-red-800',
];
$nomesStatus = [
    'publicada' => 'Publicada',
    'rascunho' => 'Rascunho',
    'agendada' => 'Agendada',
    'aguardando_aprovacao' => 'Aguardando aprovação',
    'rejeitada' => 'Rejeitada',
    'arquivada' => 'Arquivada',
];
?>
<link rel="stylesheet" href="<?= URL ?>/static/css/educaclub.css?v=3">
<script src="<?= URL ?>/static/js/educaclub-form.js?v=3" defer></script>
<article class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
    <div class="p-5">
        <div class="flex items-start justify-between gap-3">
            <div class="flex min-w-0 gap-3">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full bg-teal-700 text-sm font-bold text-white">
                    <?php if (!empty($item['autor_foto'])): ?>
                        <img src="<?= htmlspecialchars((string) $item['autor_foto']) ?>" alt="" class="h-11 w-11 object-cover" width="44" height="44">
                    <?php else: ?>
                        <?= htmlspecialchars($inicial) ?>
                    <?php endif; ?>
                </span>
                <div class="min-w-0">
                <p class="font-semibold text-gray-900"><?= htmlspecialchars((string) ($item['autor_nome'] ?? 'Escola')) ?></p>
                <p class="text-sm text-gray-500 mt-0.5">
                    <?= htmlspecialchars($rotulos !== [] ? implode(', ', $rotulos) : 'Sem público') ?>
                    <?php if ($quando !== ''): ?>
                        · <?= htmlspecialchars(date('d/m/Y H:i', strtotime($quando))) ?>
                    <?php endif; ?>
                </p>
                <?php if ($filhosTurma !== []): ?>
                    <div class="ec-turmas">
                        <?php foreach ($filhosTurma as $filhoTurma): ?>
                            <span class="ec-turma"><?= htmlspecialchars(trim((string) ($filhoTurma['nome'] ?? ''))) ?> · turma <?= htmlspecialchars((string) ($filhoTurma['turma_nome'] ?? '')) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                </div>
            </div>
            <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold <?= $cores[$status] ?? 'bg-gray-100 text-gray-700' ?>">
                <?= htmlspecialchars($nomesStatus[$status] ?? $status) ?>
            </span>
        </div>
        <?php if (!empty($item['categoria']['nome'])): ?>
            <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-teal-700">
                <?= htmlspecialchars((string) $item['categoria']['nome']) ?>
            </p>
        <?php endif; ?>
        <?php if (!empty($item['titulo'])): ?>
            <h3 class="mt-1 text-lg font-semibold text-gray-900"><?= htmlspecialchars((string) $item['titulo']) ?></h3>
        <?php endif; ?>
        <?php if (trim((string) ($item['texto'] ?? '')) !== ''): ?>
            <p class="mt-2 text-gray-800 whitespace-pre-line"><?= htmlspecialchars((string) $item['texto']) ?></p>
        <?php endif; ?>
        <?php if (($item['status'] ?? '') === 'rejeitada' && !empty($item['motivo_rejeicao'])): ?>
            <p class="mt-3 text-sm text-red-700">Motivo: <?= htmlspecialchars((string) $item['motivo_rejeicao']) ?></p>
        <?php endif; ?>
        <?php if (!empty($mostrar_views)): ?>
            <p class="mt-3 text-xs text-gray-500"><?= (int) ($item['visualizacoes'] ?? 0) ?> visualizações · <?= (int) ($item['comentarios_total'] ?? 0) ?> comentários</p>
        <?php endif; ?>
    </div>
    <?php if ($midias !== []): ?>
        <div class="ec-carrossel" data-carrossel>
            <?php if (count($midias) > 1): ?>
                <span class="ec-contador" data-indice>1 / <?= count($midias) ?></span>
                <button type="button" class="ec-nav ec-nav-prev" data-passo="ant" aria-label="Foto anterior">‹</button>
                <button type="button" class="ec-nav ec-nav-next" data-passo="prox" aria-label="Próxima foto">›</button>
            <?php endif; ?>
            <div class="ec-faixa">
                <?php foreach ($midias as $midia): ?>
                    <?php $src = htmlspecialchars(rtrim((string) ($item['midia_base'] ?? ''), '/') . '/' . (int) $midia['id']); ?>
                    <div class="ec-slide">
                        <?php if (($midia['tipo'] ?? 'foto') === 'video'): ?>
                            <video controls preload="metadata" src="<?= $src ?>"></video>
                        <?php else: ?>
                            <img src="<?= $src ?>" alt="Fotografia da publicação" loading="lazy">
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
    <?php if (!empty($mostrar_interacao)): ?>
        <?php include __DIR__ . '/interacao.php'; ?>
    <?php endif; ?>
</article>
