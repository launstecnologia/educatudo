<?php
$base = URL . '/pais/educaclub';
$alunoId = (int) ($aluno_id ?? 0);
?>
<div class="mb-6">
    <h2 class="text-2xl font-bold text-gray-900">EducaClub</h2>
    <p class="text-gray-600">Atividades das turmas dos seus filhos.</p>
</div>
<?php if (empty($feed_habilitado)): ?>
    <div class="bg-white rounded-xl border p-8 text-center text-gray-500">O feed está desligado nesta escola.</div>
<?php else: ?>
    <form method="get" class="flex flex-wrap gap-3 mb-4">
        <select name="aluno_id" class="px-4 py-2 border border-gray-300 rounded-lg bg-white">
            <option value="0">Todos os filhos</option>
            <?php foreach ($filhos as $filhoItem): ?>
                <option value="<?= (int) $filhoItem['id'] ?>" <?= $alunoId === (int) $filhoItem['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $filhoItem['nome']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="categoria_id" class="px-4 py-2 border border-gray-300 rounded-lg bg-white">
            <option value="0">Todas as categorias</option>
            <?php foreach ($categorias as $categoria): ?>
                <option value="<?= (int) $categoria['id'] ?>" <?= (int) ($categoria_id ?? 0) === (int) $categoria['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $categoria['nome']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="px-4 py-2 rounded-lg border border-gray-300 bg-white text-sm">Filtrar</button>
    </form>
    <?php if (($stories ?? []) !== []): ?>
        <div class="flex gap-3 overflow-x-auto mb-4">
            <?php foreach ($stories as $story): ?>
                <div class="w-28 shrink-0 bg-white border border-gray-200 rounded-xl p-2 text-center">
                    <p class="text-xs font-semibold truncate"><?= htmlspecialchars((string) ($story['autor_nome'] ?? '')) ?></p>
                    <?php if (!empty($story['midia']['id'])): ?>
                        <img src="<?= htmlspecialchars($midia_base ?? '') ?>/<?= (int) $story['midia']['id'] ?>" alt="" class="w-full h-24 object-cover rounded-lg my-2">
                    <?php endif; ?>
                    <form method="post" action="<?= $base ?>/stories/<?= (int) $story['id'] ?>/visto">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                        <button type="submit" class="text-xs text-teal-700">Visto</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <p class="mb-4"><a class="text-sm font-semibold text-teal-700" href="<?= $base ?>/albuns">Ver álbuns</a></p>
    <div class="space-y-4 max-w-3xl">
        <?php if (($publicacoes ?? []) === []): ?>
            <div class="bg-white rounded-xl border border-gray-200 p-8 text-center text-gray-500">Nenhuma atividade publicada.</div>
        <?php endif; ?>
        <?php foreach ($publicacoes as $item): ?>
            <?php include __DIR__ . '/../compartilhado/cartao.php'; ?>
        <?php endforeach; ?>
    </div>
    <?php if (!empty($proximo_cursor)): ?>
        <a class="inline-block mt-4 text-sm font-semibold" href="<?= $base ?>?aluno_id=<?= $alunoId ?>&categoria_id=<?= (int) ($categoria_id ?? 0) ?>&cursor=<?= urlencode((string) $proximo_cursor) ?>">Carregar mais</a>
    <?php endif; ?>
<?php endif; ?>
