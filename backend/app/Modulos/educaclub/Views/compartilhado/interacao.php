<?php
$rotulos = ['curtir' => 'Curtir', 'amei' => 'Amei', 'parabens' => 'Parabéns', 'incrivel' => 'Incrível'];
$reacoes = is_array($item['reacoes'] ?? null) ? $item['reacoes'] : [];
$baseInteracao = (string) ($base ?? '');
?>
<div class="px-5 py-4 border-t border-gray-100 space-y-3">
    <?php $podeReagir = !empty($item['permite_reacoes']) && !empty($configuracao['reacoes_habilitadas']); ?>
    <?php $podeComentar = !empty($item['permite_comentarios']) && (($configuracao['comentarios_modo'] ?? 'desligado') !== 'desligado'); ?>
    <?php if ($podeReagir): ?>
    <div class="flex flex-wrap gap-2 text-sm">
        <?php foreach ($rotulos as $tipo => $rotulo): ?>
            <form method="post" action="<?= htmlspecialchars($baseInteracao) ?>/<?= (int) $item['id'] ?>/reacao">
                <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                <input type="hidden" name="tipo" value="<?= $tipo ?>">
                <button type="submit" class="px-3 py-1 rounded-full border <?= ($item['reacao_minha'] ?? '') === $tipo ? 'border-teal-600 text-teal-700' : 'border-gray-200 text-gray-600' ?>">
                    <?= $rotulo ?> <?= (int) ($reacoes[$tipo] ?? 0) ?>
                </button>
            </form>
        <?php endforeach; ?>
        <?php if (!empty($item['reacao_minha'])): ?>
            <form method="post" action="<?= htmlspecialchars($baseInteracao) ?>/<?= (int) $item['id'] ?>/reacao/remover">
                <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                <button type="submit" class="px-3 py-1 text-gray-500">Remover</button>
            </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <p class="text-xs text-gray-500"><?= (int) ($item['comentarios_total'] ?? 0) ?> comentários</p>
    <?php foreach (($item['comentarios'] ?? []) as $comentario): ?>
        <div class="text-sm <?= !empty($comentario['comentario_pai_id']) ? 'pl-4' : '' ?>">
            <p class="font-medium text-gray-700"><?= htmlspecialchars((string) ($comentario['autor_nome'] ?? '')) ?></p>
            <p><?= htmlspecialchars((string) $comentario['texto']) ?></p>
            <?php if (($comentario['status'] ?? '') === 'aguardando'): ?>
                <p class="text-xs text-amber-700">Aguardando aprovação</p>
            <?php endif; ?>
            <?php if (!empty($comentario['meu'])): ?>
                <form method="post" action="<?= htmlspecialchars($baseInteracao) ?>/comentarios/<?= (int) $comentario['id'] ?>/excluir">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                    <button type="submit" class="text-xs text-red-600">Excluir</button>
                </form>
            <?php elseif ($podeComentar && empty($comentario['comentario_pai_id'])): ?>
                <form method="post" action="<?= htmlspecialchars($baseInteracao) ?>/<?= (int) $item['id'] ?>/comentarios" class="flex gap-2 mt-1">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                    <input type="hidden" name="comentario_pai_id" value="<?= (int) $comentario['id'] ?>">
                    <input name="texto" maxlength="1000" placeholder="Responder" class="flex-1 px-3 py-1 border border-gray-300 rounded-lg text-sm">
                    <button type="submit" class="text-sm">Responder</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <?php if ($podeComentar): ?>
        <form method="post" action="<?= htmlspecialchars($baseInteracao) ?>/<?= (int) $item['id'] ?>/comentarios" class="flex gap-2">
            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
            <input name="texto" maxlength="1000" placeholder="Comentar" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg">
            <button type="submit" class="px-3 py-2 rounded-lg border border-gray-300 text-sm">Enviar</button>
        </form>
    <?php endif; ?>
    <form method="post" action="<?= htmlspecialchars($baseInteracao) ?>/denuncias" class="flex gap-2">
        <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
        <input type="hidden" name="alvo_tipo" value="publicacao">
        <input type="hidden" name="alvo_id" value="<?= (int) $item['id'] ?>">
        <input name="motivo" maxlength="500" placeholder="Denunciar esta publicação" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
        <button type="submit" class="px-3 py-2 text-sm text-red-600">Denunciar</button>
    </form>
</div>
