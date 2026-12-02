<?php $titulo_form = 'Novo álbum'; $acao_form = ($base ?? '') . '/albuns'; include __DIR__ . '/../compartilhado/form_midia.php'; ?>
<div class="mt-6 space-y-3 max-w-3xl">
    <?php foreach ($albuns as $album): ?>
        <article class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="font-semibold"><?= htmlspecialchars((string) $album['titulo']) ?></p>
            <p class="text-sm text-gray-500"><?= count($album['midias'] ?? []) ?> mídias · <?= htmlspecialchars((string) $album['status']) ?></p>
        </article>
    <?php endforeach; ?>
</div>
