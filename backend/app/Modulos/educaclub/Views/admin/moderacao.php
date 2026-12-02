<?php
$page_header_title = 'Moderação';
$page_header_subtitle = 'Comentários aguardando aprovação e denúncias abertas.';
$page_header_icon = 'fa-solid fa-shield';
$page_header_actions = '<a href="' . URL . '/admin/educaclub" class="text-sm text-gray-600">← Voltar</a>';
include \App\Core\ViewPaths::adminPartial('page_header_list.php');
?>
<section class="bg-white rounded-xl border border-gray-200 p-5 mb-6">
    <h3 class="font-semibold mb-3">Comentários</h3>
    <?php if (($comentarios ?? []) === []): ?>
        <p class="text-sm text-gray-500">Nenhum comentário pendente.</p>
    <?php endif; ?>
    <?php foreach ($comentarios as $comentario): ?>
        <div class="border-t border-gray-100 py-3">
            <p class="text-sm"><?= htmlspecialchars((string) $comentario['texto']) ?></p>
            <div class="flex gap-2 mt-2">
                <?php foreach (['publicado' => 'Publicar', 'rejeitado' => 'Rejeitar', 'excluido' => 'Excluir'] as $status => $rotulo): ?>
                    <form method="post" action="<?= URL ?>/admin/educaclub/comentarios/<?= (int) $comentario['id'] ?>/moderar">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                        <input type="hidden" name="status" value="<?= $status ?>">
                        <button type="submit" class="text-sm px-3 py-1 border border-gray-300 rounded-lg"><?= $rotulo ?></button>
                    </form>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</section>
<section class="bg-white rounded-xl border border-gray-200 p-5">
    <h3 class="font-semibold mb-3">Denúncias</h3>
    <?php if (($denuncias ?? []) === []): ?>
        <p class="text-sm text-gray-500">Nenhuma denúncia aberta.</p>
    <?php endif; ?>
    <?php foreach ($denuncias as $denuncia): ?>
        <div class="border-t border-gray-100 py-3">
            <p class="text-sm"><?= htmlspecialchars((string) $denuncia['motivo']) ?></p>
            <p class="text-xs text-gray-500"><?= htmlspecialchars((string) $denuncia['alvo_tipo']) ?> #<?= (int) $denuncia['alvo_id'] ?></p>
            <div class="flex gap-2 mt-2">
                <?php foreach (['procedente' => 'Procedente', 'improcedente' => 'Improcedente'] as $status => $rotulo): ?>
                    <form method="post" action="<?= URL ?>/admin/educaclub/denuncias/<?= (int) $denuncia['id'] ?>/resolver">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                        <input type="hidden" name="status" value="<?= $status ?>">
                        <button type="submit" class="text-sm px-3 py-1 border border-gray-300 rounded-lg"><?= $rotulo ?></button>
                    </form>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</section>
