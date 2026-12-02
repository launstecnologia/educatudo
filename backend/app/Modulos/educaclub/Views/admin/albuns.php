<?php
$page_header_title = 'Álbuns';
$page_header_subtitle = 'Fotografias e vídeos de um evento, com o mesmo público da publicação.';
$page_header_icon = 'fa-solid fa-images';
$page_header_actions = '<a href="' . URL . '/admin/educaclub" class="text-sm text-gray-600">← Voltar</a>';
include \App\Core\ViewPaths::adminPartial('page_header_list.php');
$titulo_form = 'Novo álbum';
$acao_form = URL . '/admin/educaclub/albuns';
include __DIR__ . '/../compartilhado/form_midia.php';
?>
<div class="mt-6 space-y-3">
    <?php foreach ($albuns as $album): ?>
        <article class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="font-semibold"><?= htmlspecialchars((string) $album['titulo']) ?></p>
            <p class="text-sm text-gray-500"><?= count($album['midias'] ?? []) ?> mídias · <?= htmlspecialchars((string) $album['status']) ?></p>
        </article>
    <?php endforeach; ?>
</div>
