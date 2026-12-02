<div class="mb-6">
    <a href="<?= URL ?>/pais/educaclub" class="text-sm text-gray-600">← Voltar</a>
    <h2 class="text-2xl font-bold text-gray-900 mt-2">Álbuns</h2>
</div>
<div class="space-y-4 max-w-3xl">
    <?php if (($albuns ?? []) === []): ?>
        <div class="bg-white rounded-xl border p-8 text-center text-gray-500">Nenhum álbum disponível.</div>
    <?php endif; ?>
    <?php foreach ($albuns as $album): ?>
        <article class="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <div class="p-4">
                <h3 class="font-semibold"><?= htmlspecialchars((string) $album['titulo']) ?></h3>
                <?php if (trim((string) ($album['descricao'] ?? '')) !== ''): ?>
                    <p class="text-sm text-gray-600 mt-1"><?= htmlspecialchars((string) $album['descricao']) ?></p>
                <?php endif; ?>
            </div>
            <div class="grid grid-cols-2 gap-px bg-gray-100">
                <?php foreach ($album['midias'] as $midia): ?>
                    <?php $src = htmlspecialchars(($midia_base ?? '') . '/' . (int) $midia['id']); ?>
                    <?php if (($midia['tipo'] ?? 'foto') === 'video'): ?>
                        <video controls class="w-full h-40 bg-black" src="<?= $src ?>"></video>
                    <?php else: ?>
                        <img src="<?= $src ?>" alt="" class="w-full h-40 object-cover" loading="lazy">
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </article>
    <?php endforeach; ?>
</div>
