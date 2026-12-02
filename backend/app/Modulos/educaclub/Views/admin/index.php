<?php
$filtros = $filtros ?? [];
$query = http_build_query(array_filter([
    'status' => $filtros['status'] ?? '',
    'turma_id' => $filtros['turma_id'] ?? 0,
    'categoria_id' => $filtros['categoria_id'] ?? 0,
]));
ob_start();
?>
<a href="<?= URL ?>/admin/educaclub/aprovacoes" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white">Aprovações</a>
<a href="<?= URL ?>/admin/educaclub/moderacao" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white">Moderação</a>
<a href="<?= URL ?>/admin/educaclub/albuns" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white">Álbuns</a>
<a href="<?= URL ?>/admin/educaclub/stories" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white">Stories</a>
<a href="<?= URL ?>/admin/educaclub/configuracoes" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white">Configurações</a>
<a href="<?= URL ?>/admin/educaclub/criar" class="btn-primary-custom inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold">Nova publicação</a>
<?php $page_header_actions = ob_get_clean(); ?>
<?php $page_header_title = 'EducaClub'; ?>
<?php $page_header_subtitle = 'Atividades das turmas para os responsáveis.'; ?>
<?php $page_header_icon = 'fa-solid fa-images'; ?>
<?php include \App\Core\ViewPaths::adminPartial('page_header_list.php'); ?>

<form method="get" class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-6 grid grid-cols-1 md:grid-cols-4 gap-4">
    <select name="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="">Todos os status</option>
        <?php foreach (['publicada' => 'Publicada', 'rascunho' => 'Rascunho', 'agendada' => 'Agendada', 'aguardando_aprovacao' => 'Aguardando aprovação', 'rejeitada' => 'Rejeitada'] as $valor => $rotulo): ?>
            <option value="<?= $valor ?>" <?= ($filtros['status'] ?? '') === $valor ? 'selected' : '' ?>><?= $rotulo ?></option>
        <?php endforeach; ?>
    </select>
    <select name="turma_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="0">Todas as turmas</option>
        <?php foreach ($turmas as $turma): ?>
            <option value="<?= (int) $turma['id'] ?>" <?= (int) ($filtros['turma_id'] ?? 0) === (int) $turma['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $turma['nome']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="categoria_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
        <option value="0">Todas as categorias</option>
        <?php foreach ($categorias as $categoria): ?>
            <option value="<?= (int) $categoria['id'] ?>" <?= (int) ($filtros['categoria_id'] ?? 0) === (int) $categoria['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $categoria['nome']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn-primary-custom rounded-lg text-sm font-semibold">Filtrar</button>
</form>

<div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500">
            <tr>
                <th class="px-4 py-3 font-medium">Publicação</th>
                <th class="px-4 py-3 font-medium">Status</th>
                <th class="px-4 py-3 font-medium">Quando</th>
                <th class="px-4 py-3"></th>
            </tr>
        </thead>
        <tbody>
            <?php if (($publicacoes ?? []) === []): ?>
                <tr><td colspan="4" class="px-4 py-10 text-center text-gray-500">Nenhuma publicação.</td></tr>
            <?php endif; ?>
            <?php foreach ($publicacoes as $item): ?>
                <tr class="border-t border-gray-100">
                    <td class="px-4 py-3">
                        <p class="font-medium text-gray-900"><?= htmlspecialchars((string) ($item['titulo'] ?: mb_strimwidth((string) $item['texto'], 0, 80, '…'))) ?></p>
                        <p class="text-gray-500"><?= htmlspecialchars((string) ($item['autor_nome'] ?? '')) ?></p>
                    </td>
                    <td class="px-4 py-3"><?= htmlspecialchars((string) $item['status']) ?></td>
                    <td class="px-4 py-3 text-gray-500"><?= htmlspecialchars((string) ($item['publicada_em'] ?: $item['created_at'])) ?></td>
                    <td class="px-4 py-3 text-right">
                        <?php ob_start(); ?>
                        <?php if (($item['status'] ?? '') === 'aguardando_aprovacao'): ?>
                        <form method="post" action="<?= URL ?>/admin/educaclub/<?= (int) $item['id'] ?>/aprovar">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                            <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-emerald-700 hover:bg-emerald-50">Aprovar</button>
                        </form>
                        <form method="post" action="<?= URL ?>/admin/educaclub/<?= (int) $item['id'] ?>/rejeitar" class="px-4 py-2">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                            <input name="motivo" required maxlength="500" placeholder="Motivo" class="w-full mb-1 px-2 py-1 border border-gray-300 rounded">
                            <button type="submit" class="text-sm text-red-600">Rejeitar</button>
                        </form>
                        <?php endif; ?>
                        <form method="post" action="<?= URL ?>/admin/educaclub/<?= (int) $item['id'] ?>/bloquear">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                            <input type="hidden" name="bloquear" value="<?= empty($item['interacoes_bloqueadas']) ? '1' : '0' ?>">
                            <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <?= empty($item['interacoes_bloqueadas']) ? 'Bloquear interações' : 'Liberar interações' ?>
                            </button>
                        </form>
                        <a href="<?= URL ?>/admin/educaclub/<?= (int) $item['id'] ?>/editar" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-pen text-gray-400 w-4 text-center"></i> Editar
                        </a>
                        <form method="post" action="<?= URL ?>/admin/educaclub/<?= (int) $item['id'] ?>/excluir">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                            <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                                <i class="fa-solid fa-trash-can text-red-400 w-4 text-center"></i> Excluir
                            </button>
                        </form>
                        <?php $row_actions_dropdown_items = ob_get_clean(); ?>
                        <?php $row_actions_dropdown_id = 'educaclub-' . (int) $item['id']; ?>
                        <?php include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php'); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php if (($paginas ?? 1) > 1): ?>
    <div class="flex gap-2 mt-4 text-sm">
        <?php for ($i = 1; $i <= $paginas; $i++): ?>
            <a class="px-3 py-1 rounded-lg <?= $i === (int) $pagina ? 'bg-primary text-white' : 'bg-white border' ?>" href="<?= URL ?>/admin/educaclub?page=<?= $i ?>&<?= htmlspecialchars($query) ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
<?php endif; ?>
