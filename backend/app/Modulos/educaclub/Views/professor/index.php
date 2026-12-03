<?php
$visao = (string) ($visao ?? 'feed');
$base = URL . '/professor/educaclub';
$abas = [
    'feed' => 'Feed',
    'rascunhos' => 'Rascunhos',
    'agendadas' => 'Agendadas',
    'aprovacao' => 'Em aprovação',
    'minhas' => 'Minhas publicações',
];
?>
<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="text-2xl font-bold text-gray-900">EducaClub</h2>
        <p class="text-gray-600">Publique a atividade das suas turmas.</p>
    </div>
    <div class="flex gap-2">
        <a href="<?= $base ?>/albuns" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm bg-white">Álbuns</a>
        <a href="<?= $base ?>/stories" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm bg-white">Stories</a>
        <button type="button" data-ec-abrir data-ec-novo-url="<?= $base ?>?novo=1" class="btn-primary-custom inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold">Nova publicação</button>
    </div>
</div>
<?php
$flash_status = (string) ($flash['type'] ?? '');
$flash_message = (string) ($flash['message'] ?? '');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>
<div class="flex flex-wrap gap-2 mb-4">
    <?php foreach ($abas as $chave => $rotulo): ?>
        <a href="<?= $base ?>?visao=<?= $chave ?>" class="px-3 py-1.5 rounded-full text-sm <?= $visao === $chave ? 'bg-primary text-white' : 'bg-white border border-gray-200 text-gray-700' ?>"><?= $rotulo ?></a>
    <?php endforeach; ?>
</div>
<?php if ($visao === 'feed'): ?>
    <form method="get" class="mb-4">
        <input type="hidden" name="visao" value="feed">
        <select name="categoria_id" class="px-4 py-2 border border-gray-300 rounded-lg bg-white">
            <option value="0">Todas as categorias</option>
            <?php foreach ($categorias as $categoria): ?>
                <option value="<?= (int) $categoria['id'] ?>" <?= (int) ($categoria_id ?? 0) === (int) $categoria['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $categoria['nome']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="ml-2 px-4 py-2 rounded-lg border border-gray-300 bg-white text-sm">Filtrar</button>
    </form>
<?php endif; ?>
<div class="space-y-4 max-w-3xl">
    <?php if (($publicacoes ?? []) === []): ?>
        <div class="bg-white rounded-xl border border-gray-200 p-8 text-center text-gray-500">Nada por aqui ainda.</div>
    <?php endif; ?>
    <?php foreach ($publicacoes as $item): ?>
        <?php include __DIR__ . '/../compartilhado/cartao.php'; ?>
        <?php if (($item['autor_tipo'] ?? '') === 'professor' && (int) ($item['autor_id'] ?? 0) === (int) ($user['id'] ?? 0)): ?>
            <div class="-mt-2 mb-2 flex gap-3 text-sm">
                <a class="text-gray-600 hover:text-gray-900" href="<?= $base ?>/<?= (int) $item['id'] ?>/editar">Editar</a>
                <form method="post" action="<?= $base ?>/<?= (int) $item['id'] ?>/excluir">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                    <button type="submit" class="text-red-600">Excluir</button>
                </form>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
<?php if (!empty($proximo_cursor)): ?>
    <a class="inline-block mt-4 text-sm font-semibold text-gray-700" href="<?= $base ?>?visao=feed&cursor=<?= urlencode((string) $proximo_cursor) ?>&categoria_id=<?= (int) ($categoria_id ?? 0) ?>">Carregar mais</a>
<?php endif; ?>
<?php if ($visao !== 'feed' && ($paginas ?? 1) > 1): ?>
    <div class="flex gap-2 mt-4 text-sm">
        <?php for ($i = 1; $i <= $paginas; $i++): ?>
            <a class="px-3 py-1 rounded-lg bg-white border" href="<?= $base ?>?visao=<?= urlencode($visao) ?>&page=<?= $i ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
<?php endif; ?>
<?php
$alunos = $alunos_formulario ?? [];
$abrir_formulario = !empty($abrir_formulario);
include __DIR__ . '/../compartilhado/formulario.php';
?>
