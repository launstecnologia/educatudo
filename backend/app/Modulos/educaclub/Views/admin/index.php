<?php
include __DIR__ . '/../compartilhado/data_pt.php';
$filtros = $filtros ?? [];
$nomesStatus = [
    'publicada' => 'Publicada',
    'rascunho' => 'Rascunho',
    'agendada' => 'Agendada',
    'aguardando_aprovacao' => 'Aguardando aprovação',
    'rejeitada' => 'Rejeitada',
    'arquivada' => 'Arquivada',
];
$coresStatus = [
    'publicada' => 'bg-emerald-100 text-emerald-800',
    'rascunho' => 'bg-gray-100 text-gray-700',
    'agendada' => 'bg-sky-100 text-sky-800',
    'aguardando_aprovacao' => 'bg-amber-100 text-amber-800',
    'rejeitada' => 'bg-red-100 text-red-800',
];
$iconesAcao = [
    'viu' => ['icone' => 'fa-eye', 'rotulo' => 'Viu', 'cor' => 'text-slate-500'],
    'curtir' => ['icone' => 'fa-heart', 'rotulo' => 'Curtiu', 'cor' => 'text-rose-500'],
    'amei' => ['icone' => 'fa-hand-holding-heart', 'rotulo' => 'Amei', 'cor' => 'text-pink-500'],
    'parabens' => ['icone' => 'fa-trophy', 'rotulo' => 'Parabéns', 'cor' => 'text-amber-500'],
    'incrivel' => ['icone' => 'fa-star', 'rotulo' => 'Incrível', 'cor' => 'text-violet-500'],
    'comentou' => ['icone' => 'fa-comment', 'rotulo' => 'Comentou', 'cor' => 'text-sky-600'],
];
$query = http_build_query(array_filter([
    'status' => $filtros['status'] ?? '',
    'turma_id' => (int) ($filtros['turma_id'] ?? 0) > 0 ? (int) $filtros['turma_id'] : '',
    'categoria_id' => (int) ($filtros['categoria_id'] ?? 0) > 0 ? (int) $filtros['categoria_id'] : '',
]));
$filtrosAtivos = 0;
if (($filtros['status'] ?? '') !== '') {
    $filtrosAtivos++;
}
if ((int) ($filtros['turma_id'] ?? 0) > 0) {
    $filtrosAtivos++;
}
if ((int) ($filtros['categoria_id'] ?? 0) > 0) {
    $filtrosAtivos++;
}
ob_start();
?>
<button type="button" data-csp-click="openFilterDrawer" class="relative inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
    <i class="fa-solid fa-filter mr-2 text-gray-500"></i>
    Filtros
    <?php if ($filtrosAtivos > 0): ?>
        <span class="ml-2 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= $filtrosAtivos ?></span>
    <?php endif; ?>
</button>
<a href="<?= URL ?>/admin/educaclub/aprovacoes" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white">Aprovações</a>
<a href="<?= URL ?>/admin/educaclub/moderacao" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white">Moderação</a>
<a href="<?= URL ?>/admin/educaclub/albuns" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white">Álbuns</a>
<a href="<?= URL ?>/admin/educaclub/stories" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white">Stories</a>
<a href="<?= URL ?>/admin/educaclub/configuracoes" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white">Configurações</a>
<button type="button" data-ec-abrir data-ec-novo-url="<?= URL ?>/admin/educaclub?novo=1" class="btn-primary-custom inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold">Nova publicação</button>
<?php $page_header_actions = ob_get_clean(); ?>
<?php $page_header_title = 'EducaClub'; ?>
<?php $page_header_subtitle = 'Atividades das turmas para os responsáveis.'; ?>
<?php $page_header_icon = 'fa-solid fa-images'; ?>
<?php include \App\Core\ViewPaths::adminPartial('page_header_list.php'); ?>
<?php
$flash_status = (string) ($flash['type'] ?? '');
$flash_message = (string) ($flash['message'] ?? '');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<div id="filterDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeFilterDrawer"></div>
<aside id="filterDrawer" class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col" aria-hidden="true" role="dialog" aria-labelledby="filterDrawerTitle">
    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
        <h3 id="filterDrawerTitle" class="text-lg font-semibold text-gray-900">Filtrar publicações</h3>
        <button type="button" data-csp-click="closeFilterDrawer" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar filtros">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <form method="get" action="<?= URL ?>/admin/educaclub" class="flex flex-col flex-1 overflow-hidden">
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
            <div>
                <label for="filtro-status" class="block text-sm font-medium text-gray-700 mb-1.5">Status</label>
                <select id="filtro-status" name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="">Todos os status</option>
                    <?php foreach ($nomesStatus as $valor => $rotulo): ?>
                        <?php if ($valor === 'arquivada') { continue; } ?>
                        <option value="<?= $valor ?>" <?= ($filtros['status'] ?? '') === $valor ? 'selected' : '' ?>><?= $rotulo ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="filtro-turma" class="block text-sm font-medium text-gray-700 mb-1.5">Turma</label>
                <select id="filtro-turma" name="turma_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="0">Todas as turmas</option>
                    <?php foreach ($turmas as $turma): ?>
                        <option value="<?= (int) $turma['id'] ?>" <?= (int) ($filtros['turma_id'] ?? 0) === (int) $turma['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $turma['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="filtro-categoria" class="block text-sm font-medium text-gray-700 mb-1.5">Categoria</label>
                <select id="filtro-categoria" name="categoria_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="0">Todas as categorias</option>
                    <?php foreach ($categorias as $categoria): ?>
                        <option value="<?= (int) $categoria['id'] ?>" <?= (int) ($filtros['categoria_id'] ?? 0) === (int) $categoria['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $categoria['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex gap-3 bg-gray-50">
            <a href="<?= URL ?>/admin/educaclub" class="flex-1 px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 text-center">Limpar</a>
            <button type="submit" class="flex-1 px-4 py-2.5 bg-blue-600 text-white rounded-lg text-sm font-semibold hover:bg-blue-700">Aplicar filtros</button>
        </div>
    </form>
</aside>

<div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500">
            <tr>
                <th class="px-4 py-3 font-medium">Publicação</th>
                <th class="px-4 py-3 font-medium">Status</th>
                <th class="px-4 py-3 font-medium">Quando</th>
                <th class="px-4 py-3 font-medium">Interações</th>
                <th class="px-4 py-3"></th>
            </tr>
        </thead>
        <tbody>
            <?php if (($publicacoes ?? []) === []): ?>
                <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">Nenhuma publicação.</td></tr>
            <?php endif; ?>
            <?php foreach ($publicacoes as $item): ?>
                <?php
                $status = (string) ($item['status'] ?? '');
                $reacoes = is_array($item['reacoes'] ?? null) ? $item['reacoes'] : [];
                $acoes = [
                    'viu' => (int) ($item['visualizacoes'] ?? 0),
                    'curtir' => (int) ($reacoes['curtir'] ?? 0),
                    'amei' => (int) ($reacoes['amei'] ?? 0),
                    'parabens' => (int) ($reacoes['parabens'] ?? 0),
                    'incrivel' => (int) ($reacoes['incrivel'] ?? 0),
                    'comentou' => (int) ($item['comentarios_gestao'] ?? $item['comentarios_total'] ?? 0),
                ];
                ?>
                <tr class="border-t border-gray-100">
                    <td class="px-4 py-3">
                        <?php
                        $turmasPublicacao = [];
                        foreach (($item['publicos'] ?? []) as $publico) {
                            if (($publico['tipo'] ?? '') === 'turma' && !empty($publico['turma_nome'])) {
                                $turmasPublicacao[] = (string) $publico['turma_nome'];
                            } elseif (($publico['tipo'] ?? '') === 'escola') {
                                $turmasPublicacao[] = 'Toda a escola';
                            } elseif (($publico['tipo'] ?? '') === 'aluno') {
                                $turmasPublicacao[] = 'Aluno específico';
                            } elseif (!empty($publico['referencia_texto'])) {
                                $turmasPublicacao[] = (string) $publico['referencia_texto'];
                            }
                        }
                        $fotoAutor = trim((string) ($item['autor_foto'] ?? ''));
                        $inicialAutor = mb_strtoupper(mb_substr((string) ($item['autor_nome'] ?? 'E'), 0, 1));
                        ?>
                        <div class="flex items-center gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-teal-700 text-sm font-bold text-white">
                                <?php if ($fotoAutor !== ''): ?>
                                    <img src="<?= htmlspecialchars($fotoAutor) ?>" alt="" class="h-10 w-10 object-cover" width="40" height="40">
                                <?php else: ?>
                                    <?= htmlspecialchars($inicialAutor) ?>
                                <?php endif; ?>
                            </span>
                            <div class="min-w-0">
                                <p class="font-medium text-gray-900"><?= htmlspecialchars((string) ($item['titulo'] ?: mb_strimwidth((string) $item['texto'], 0, 80, '…'))) ?></p>
                                <p class="text-gray-500"><?= htmlspecialchars((string) ($item['autor_nome'] ?? '')) ?></p>
                                <?php if ($turmasPublicacao !== []): ?>
                                    <p class="text-xs font-semibold text-teal-700"><?= htmlspecialchars(implode(' · ', $turmasPublicacao)) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold <?= $coresStatus[$status] ?? 'bg-gray-100 text-gray-700' ?>">
                            <?= htmlspecialchars($nomesStatus[$status] ?? $status) ?>
                        </span>
                    </td>
                    <td class="px-4 py-3 text-gray-500"><?= htmlspecialchars(educaclubDataPt((string) ($item['publicada_em'] ?: $item['created_at']))) ?></td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <?php foreach ($acoes as $chave => $total): ?>
                                <?php $acao = $iconesAcao[$chave]; ?>
                                <span class="inline-flex items-center gap-1.5 text-sm text-gray-800" title="<?= htmlspecialchars($acao['rotulo']) ?>">
                                    <i class="fa-solid <?= $acao['icone'] ?> w-4 text-center <?= $total > 0 ? $acao['cor'] : 'text-gray-300' ?>" aria-hidden="true"></i>
                                    <span class="tabular-nums"><?= $total ?></span>
                                    <span class="sr-only"><?= htmlspecialchars($acao['rotulo']) ?></span>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <?php ob_start(); ?>
                        <a href="<?= URL ?>/admin/educaclub/<?= (int) $item['id'] ?>/interacoes" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-chart-simple text-gray-400 w-4 text-center"></i> Ver quem interagiu
                        </a>
                        <div class="px-4 py-2 text-sm text-gray-700 border-y border-gray-100 space-y-1">
                            <?php foreach ($acoes as $chave => $total): ?>
                                <?php $acao = $iconesAcao[$chave]; ?>
                                <p class="flex items-center gap-2">
                                    <i class="fa-solid <?= $acao['icone'] ?> w-4 text-center <?= $total > 0 ? $acao['cor'] : 'text-gray-300' ?>" aria-hidden="true"></i>
                                    <?= $total ?> <?= htmlspecialchars($acao['rotulo']) ?>
                                </p>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($status === 'aguardando_aprovacao'): ?>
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
                        <?php $row_actions_dropdown_menu_class = 'w-64'; ?>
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
<script>
function openFilterDrawer() {
    document.getElementById('filterDrawerBackdrop').classList.remove('hidden');
    var drawer = document.getElementById('filterDrawer');
    drawer.classList.remove('translate-x-full');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}
function closeFilterDrawer() {
    document.getElementById('filterDrawerBackdrop').classList.add('hidden');
    var drawer = document.getElementById('filterDrawer');
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
}
document.addEventListener('keydown', function (evento) {
    if (evento.key === 'Escape') {
        closeFilterDrawer();
    }
});
</script>
<?php
$alunos = $alunos_formulario ?? [];
$abrir_formulario = !empty($abrir_formulario);
include __DIR__ . '/../compartilhado/formulario.php';
?>
