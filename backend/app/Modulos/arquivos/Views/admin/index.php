<?php
$filtros       = $filtros ?? [];
$pag           = $pagination ?? ['page' => 1, 'per_page' => 10, 'total' => 0, 'total_pages' => 1];
$baseUrl       = URL . '/admin/arquivos';
$pastas        = $pastas ?? [];
$todasPastas   = $todas_pastas ?? [];
$pastaAtual    = $pasta_atual ?? null;
$pastaAtualId  = $pasta_atual_id ?? null;
$breadcrumb    = $breadcrumb ?? [];
$items         = $items ?? [];

$temFiltroAtivo = !empty($filtros['materia_id']) || !empty($filtros['professor_id'])
    || !empty($filtros['turma_id']) || ($filtros['assunto'] ?? '') !== ''
    || ($filtros['data_de'] ?? '') !== '' || ($filtros['data_ate'] ?? '') !== '';

$filtrosAtivos = 0;
foreach (['materia_id', 'professor_id', 'turma_id', 'assunto', 'data_de', 'data_ate'] as $chaveFiltro) {
    if (!empty($filtros[$chaveFiltro])) {
        $filtrosAtivos++;
    }
}

$urlLimpar = $baseUrl . ($pastaAtualId ? '?pasta_id=' . (int) $pastaAtualId : '');
$urlNovoArquivo = URL . '/admin/arquivos/criar' . ($pastaAtualId ? '?pasta_id=' . (int) $pastaAtualId : '');

$btnSecundario = 'inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors';
$btnPrimario = 'inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm';
$classeCampo = 'w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500';

function adminArquivoDescricaoVazia(?string $html): bool
{
    return trim(strip_tags(html_entity_decode((string) $html, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) === '';
}

function adminArquivoCorPasta(mixed $cor): string
{
    $cor = (string) $cor;
    return preg_match('/^#[0-9A-Fa-f]{6}$/', $cor) === 1 ? $cor : '#64748b';
}

ob_start();
?>
<button type="button" data-csp-click="openFilterDrawer" class="relative <?= $btnSecundario ?>">
    <i class="fa-solid fa-filter mr-2 text-gray-500"></i>
    Filtros
    <?php if ($filtrosAtivos > 0): ?>
        <span class="ml-2 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= $filtrosAtivos ?></span>
    <?php endif; ?>
</button>
<button type="button" id="btn-nova-pasta-admin" class="<?= $btnSecundario ?>">
    <i class="fa-solid fa-folder-plus mr-2 text-gray-500"></i>
    Nova pasta
</button>
<a href="<?= htmlspecialchars($urlNovoArquivo) ?>" class="<?= $btnPrimario ?>">
    <i class="fa-solid fa-plus mr-2"></i>
    Novo arquivo
</a>
<?php $page_header_actions = ob_get_clean(); ?>
<?php $page_header_title = 'Arquivos da Escola'; ?>
<?php $page_header_subtitle = 'Gerencie os arquivos publicados para as turmas.'; ?>
<?php $page_header_icon = 'fa-solid fa-folder-open'; ?>
<?php include \App\Core\ViewPaths::adminPartial('page_header_list.php'); ?>
<?php
$flash_status = (string) ($flash['type'] ?? '');
$flash_message = (string) ($flash['message'] ?? '');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<?php if ($pastaAtual || !empty($breadcrumb)): ?>
<nav class="mb-4 flex items-center gap-2 text-sm flex-wrap text-gray-500" aria-label="Pastas">
    <a href="<?= htmlspecialchars($baseUrl) ?>" class="inline-flex items-center gap-1.5 text-gray-600 hover:text-gray-900">
        <i class="fa-solid fa-folder text-gray-400"></i>
        Arquivos
    </a>
    <?php foreach ($breadcrumb as $anc): ?>
        <i class="fa-solid fa-chevron-right text-xs text-gray-300"></i>
        <a href="<?= htmlspecialchars($baseUrl) ?>?pasta_id=<?= (int) $anc['id'] ?>" class="text-gray-600 hover:text-gray-900"><?= htmlspecialchars((string) ($anc['nome'] ?? '')) ?></a>
    <?php endforeach; ?>
    <?php if ($pastaAtual): ?>
        <i class="fa-solid fa-chevron-right text-xs text-gray-300"></i>
        <span class="font-medium text-gray-900"><?= htmlspecialchars((string) ($pastaAtual['nome'] ?? '')) ?></span>
    <?php endif; ?>
</nav>
<?php endif; ?>

<div id="filterDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeFilterDrawer"></div>
<aside id="filterDrawer" class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col" aria-hidden="true" role="dialog" aria-labelledby="filterDrawerTitle">
    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
        <h3 id="filterDrawerTitle" class="text-lg font-semibold text-gray-900">Filtrar arquivos</h3>
        <button type="button" data-csp-click="closeFilterDrawer" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar filtros">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <form method="get" action="<?= htmlspecialchars($baseUrl) ?>" class="flex flex-col flex-1 overflow-hidden">
        <?php if ($pastaAtualId): ?>
            <input type="hidden" name="pasta_id" value="<?= (int) $pastaAtualId ?>">
        <?php endif; ?>
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
            <div>
                <label for="filtro-materia" class="block text-sm font-medium text-gray-700 mb-1.5">Matéria</label>
                <select id="filtro-materia" name="materia_id" class="<?= $classeCampo ?>">
                    <option value="">Todas</option>
                    <?php foreach (($materias ?? []) as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= ((int) ($filtros['materia_id'] ?? 0) === (int) $m['id']) ? 'selected' : '' ?>><?= htmlspecialchars((string) $m['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="filtro-professor" class="block text-sm font-medium text-gray-700 mb-1.5">Professor</label>
                <select id="filtro-professor" name="professor_id" class="<?= $classeCampo ?>">
                    <option value="">Todos</option>
                    <?php foreach (($professores ?? []) as $prof): ?>
                        <option value="<?= (int) $prof['id'] ?>" <?= ((int) ($filtros['professor_id'] ?? 0) === (int) $prof['id']) ? 'selected' : '' ?>><?= htmlspecialchars((string) $prof['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="filtro-turma" class="block text-sm font-medium text-gray-700 mb-1.5">Turma</label>
                <select id="filtro-turma" name="turma_id" class="<?= $classeCampo ?>">
                    <option value="">Todas</option>
                    <?php foreach (($turmas ?? []) as $t): ?>
                        <option value="<?= (int) $t['id'] ?>" <?= ((int) ($filtros['turma_id'] ?? 0) === (int) $t['id']) ? 'selected' : '' ?>><?= htmlspecialchars((string) $t['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="filtro-assunto" class="block text-sm font-medium text-gray-700 mb-1.5">Assunto</label>
                <input type="text" id="filtro-assunto" name="assunto" value="<?= htmlspecialchars((string) ($filtros['assunto'] ?? '')) ?>" placeholder="Título ou descrição..." class="<?= $classeCampo ?>">
            </div>
            <div>
                <label for="filtro-data-de" class="block text-sm font-medium text-gray-700 mb-1.5">Data de</label>
                <input type="date" id="filtro-data-de" name="data_de" value="<?= htmlspecialchars((string) ($filtros['data_de'] ?? '')) ?>" class="<?= $classeCampo ?>">
            </div>
            <div>
                <label for="filtro-data-ate" class="block text-sm font-medium text-gray-700 mb-1.5">Data até</label>
                <input type="date" id="filtro-data-ate" name="data_ate" value="<?= htmlspecialchars((string) ($filtros['data_ate'] ?? '')) ?>" class="<?= $classeCampo ?>">
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex gap-3 bg-gray-50">
            <a href="<?= htmlspecialchars($urlLimpar) ?>" class="flex-1 px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 text-center">Limpar</a>
            <button type="submit" class="flex-1 px-4 py-2.5 bg-blue-600 text-white rounded-lg text-sm font-semibold hover:bg-blue-700">Aplicar filtros</button>
        </div>
    </form>
</aside>

<?php $hasContent = (!$temFiltroAtivo && !empty($pastas)) || !empty($items); ?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nome</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php if (!$hasContent): ?>
                    <tr>
                        <td colspan="2" class="px-6 py-12 text-center text-gray-500">
                            <i class="fa-solid fa-folder-open block text-4xl text-gray-300 mb-4"></i>
                            <p>Nenhum item encontrado<?= $temFiltroAtivo ? ' com os filtros aplicados.' : ' ainda.' ?></p>
                            <?php if ($temFiltroAtivo): ?>
                                <a href="<?= htmlspecialchars($urlLimpar) ?>" class="inline-block mt-3 text-sm text-blue-600 hover:text-blue-800">Limpar filtros</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endif; ?>

                <?php if (!$temFiltroAtivo): ?>
                    <?php foreach ($pastas as $pasta): ?>
                        <?php $corPasta = adminArquivoCorPasta($pasta['cor'] ?? ''); ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4">
                                <a href="<?= htmlspecialchars($baseUrl) ?>?pasta_id=<?= (int) $pasta['id'] ?>" class="flex items-center min-w-0">
                                    <span class="w-10 h-10 rounded-lg bg-slate-100 flex items-center justify-center flex-shrink-0">
                                        <i class="fa-solid fa-folder text-lg" style="color: <?= htmlspecialchars($corPasta) ?>"></i>
                                    </span>
                                    <span class="ml-4 min-w-0">
                                        <span class="block text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars((string) ($pasta['nome'] ?? '')) ?></span>
                                        <span class="block text-xs text-gray-500 mt-0.5">
                                            <?= (int) ($pasta['total_arquivos'] ?? 0) ?> arquivo(s)
                                            <?php if ((int) ($pasta['total_subpastas'] ?? 0) > 0): ?>
                                                · <?= (int) $pasta['total_subpastas'] ?> subpasta(s)
                                            <?php endif; ?>
                                        </span>
                                    </span>
                                </a>
                            </td>
                            <td class="px-6 py-4 text-right whitespace-nowrap">
                                <?php ob_start(); ?>
                                <a href="<?= htmlspecialchars($baseUrl) ?>?pasta_id=<?= (int) $pasta['id'] ?>" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fa-solid fa-folder-open text-gray-400 w-4 text-center"></i> Abrir
                                </a>
                                <button type="button"
                                        class="btn-renomear-pasta-admin flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50"
                                        data-id="<?= (int) $pasta['id'] ?>"
                                        data-nome="<?= htmlspecialchars((string) ($pasta['nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <i class="fa-solid fa-pen text-gray-400 w-4 text-center"></i> Renomear
                                </button>
                                <div class="border-t border-gray-100 my-1"></div>
                                <button type="button"
                                        class="btn-excluir-pasta-admin flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50"
                                        data-id="<?= (int) $pasta['id'] ?>"
                                        data-nome="<?= htmlspecialchars((string) ($pasta['nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <i class="fa-solid fa-trash-can text-red-400 w-4 text-center"></i> Excluir
                                </button>
                                <?php $row_actions_dropdown_items = ob_get_clean(); ?>
                                <?php $row_actions_dropdown_id = 'row-actions-pasta-' . (int) $pasta['id']; ?>
                                <?php include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php'); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php foreach ($items as $item): ?>
                    <?php
                    $destinosMover = [];
                    foreach ($todasPastas as $pastaDestino) {
                        if ((int) $pastaDestino['id'] !== (int) ($item['pasta_id'] ?? 0)) {
                            $destinosMover[] = $pastaDestino;
                        }
                    }
                    $podeSemPasta = (int) ($item['pasta_id'] ?? 0) !== 0;
                    $mostrarMover = $podeSemPasta || $destinosMover !== [];
                    ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4">
                            <div class="flex items-start min-w-0">
                                <span class="w-10 h-10 rounded-lg bg-slate-100 flex items-center justify-center flex-shrink-0">
                                    <i class="fa-regular fa-file-lines text-gray-500"></i>
                                </span>
                                <div class="ml-4 min-w-0">
                                    <p class="text-sm font-medium text-gray-900">
                                        <?= htmlspecialchars((string) ($item['titulo'] ?? '')) ?>
                                        <?php if (!empty($item['recuperacao'])): ?>
                                            <span class="ml-2 inline-flex px-2 py-0.5 text-xs font-semibold rounded-full bg-amber-100 text-amber-800">Recuperação</span>
                                        <?php endif; ?>
                                    </p>
                                    <?php if (!empty($item['descricao']) && !adminArquivoDescricaoVazia($item['descricao'])): ?>
                                        <p class="text-xs text-gray-500 mt-0.5 line-clamp-1"><?= htmlspecialchars(trim(strip_tags((string) $item['descricao']))) ?></p>
                                    <?php endif; ?>
                                    <p class="flex flex-wrap gap-x-2 text-xs text-gray-500 mt-0.5">
                                        <?php if (!empty($item['created_at'])): ?><span><?= date('d/m/Y H:i', strtotime((string) $item['created_at'])) ?></span><?php endif; ?>
                                        <?php if (!empty($item['tamanho'])): ?><span>· <?= number_format((int) $item['tamanho'] / 1024, 1, ',', '.') ?> KB</span><?php endif; ?>
                                        <?php if (!empty($item['nome_original'])): ?><span class="truncate max-w-[180px]" title="<?= htmlspecialchars((string) $item['nome_original']) ?>">· <?= htmlspecialchars((string) $item['nome_original']) ?></span><?php endif; ?>
                                        <?php if (!empty($item['materia_nome'])): ?><span>· <?= htmlspecialchars((string) $item['materia_nome']) ?></span><?php endif; ?>
                                        <?php if (!empty($item['professor_nome'])): ?><span>· <?= htmlspecialchars((string) $item['professor_nome']) ?></span><?php endif; ?>
                                        <?php if (!empty($item['turmas_nomes'])): ?><span>· <?= htmlspecialchars((string) $item['turmas_nomes']) ?></span><?php endif; ?>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 text-right whitespace-nowrap">
                            <?php ob_start(); ?>
                            <?php if (!empty($item['anexo_id'])): ?>
                                <a href="<?= URL ?>/admin/arquivos/baixar/<?= (int) $item['anexo_id'] ?>" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fa-solid fa-download text-gray-400 w-4 text-center"></i> Baixar
                                </a>
                            <?php endif; ?>
                            <a href="<?= URL ?>/admin/arquivos/editar?id=<?= (int) $item['id'] ?>" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i class="fa-solid fa-pen text-gray-400 w-4 text-center"></i> Editar
                            </a>
                            <?php if ($mostrarMover): ?>
                                <div class="border-t border-gray-100 my-1"></div>
                                <p class="px-4 pt-1 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-400">Mover para</p>
                                <div class="max-h-40 overflow-y-auto">
                                    <?php if ($podeSemPasta): ?>
                                        <button type="button"
                                                class="btn-mover-arquivo-admin flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50"
                                                data-arquivo-id="<?= (int) $item['id'] ?>"
                                                data-pasta-id="0">
                                            <i class="fa-regular fa-folder text-gray-400 w-4 text-center"></i> Sem pasta
                                        </button>
                                    <?php endif; ?>
                                    <?php foreach ($destinosMover as $pastaDestino): ?>
                                        <button type="button"
                                                class="btn-mover-arquivo-admin flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50"
                                                data-arquivo-id="<?= (int) $item['id'] ?>"
                                                data-pasta-id="<?= (int) $pastaDestino['id'] ?>">
                                            <i class="fa-solid fa-folder text-gray-400 w-4 text-center"></i> <?= htmlspecialchars((string) ($pastaDestino['nome'] ?? '')) ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <div class="border-t border-gray-100 my-1"></div>
                            <button type="button"
                                    class="btn-excluir-arquivo-admin flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50"
                                    data-id="<?= (int) $item['id'] ?>"
                                    data-titulo="<?= htmlspecialchars((string) ($item['titulo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <i class="fa-solid fa-trash-can text-red-400 w-4 text-center"></i> Excluir
                            </button>
                            <?php $row_actions_dropdown_items = ob_get_clean(); ?>
                            <?php $row_actions_dropdown_id = 'row-actions-arquivo-' . (int) $item['id']; ?>
                            <?php $row_actions_dropdown_menu_class = 'w-56'; ?>
                            <?php include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php'); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php
    $total = (int) ($pag['total'] ?? 0);
    $perPage = (int) ($pag['per_page'] ?? 10);
    $page = (int) ($pag['page'] ?? 1);
    $totalPages = (int) ($pag['total_pages'] ?? 1);
    $queryParams = $_GET ?? [];
    unset($queryParams['page']);
    $baseQuery = $queryParams === [] ? '' : ('?' . http_build_query($queryParams));
    $sep = $baseQuery === '' ? '?' : '&';
    ?>
    <?php if ($total > 0): ?>
    <div class="px-6 py-4 border-t border-gray-200 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-gray-600">
            Exibindo <?= min(($page - 1) * $perPage + 1, $total) ?>–<?= min($page * $perPage, $total) ?> de <?= $total ?> arquivo(s)
        </p>
        <?php if ($totalPages > 1): ?>
        <div class="flex items-center gap-1">
            <?php if ($page > 1): ?>
                <a href="<?= htmlspecialchars($baseUrl . $baseQuery . $sep) ?>page=<?= $page - 1 ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Anterior</a>
            <?php endif; ?>
            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                <a href="<?= htmlspecialchars($baseUrl . $baseQuery . $sep) ?>page=<?= $i ?>" class="px-3 py-1.5 text-sm font-medium rounded-lg <?= $i === $page ? 'bg-primary text-white' : 'text-gray-700 bg-gray-100 hover:bg-gray-200' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($page < $totalPages): ?>
                <a href="<?= htmlspecialchars($baseUrl . $baseQuery . $sep) ?>page=<?= $page + 1 ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Próxima</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div id="modal-pasta-admin" class="fixed inset-0 z-50 hidden" aria-modal="true">
    <div class="fixed inset-0 bg-black/50" id="modal-pasta-admin-backdrop"></div>
    <div class="fixed inset-0 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-sm border border-gray-200">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <h3 id="modal-pasta-admin-titulo" class="text-lg font-semibold text-gray-900">Nova pasta</h3>
                <button type="button" id="modal-pasta-admin-fechar" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar">
                    <i class="fa-solid fa-xmark text-xl"></i>
                </button>
            </div>
            <div class="px-6 py-5 space-y-4">
                <div>
                    <label for="input-pasta-admin-nome" class="block text-sm font-medium text-gray-700 mb-1.5">Nome da pasta</label>
                    <input type="text" id="input-pasta-admin-nome" class="<?= $classeCampo ?>" placeholder="Ex: Documentos Oficiais" maxlength="255">
                </div>
                <div id="bloco-cor-pasta-admin">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Cor</label>
                    <div class="flex items-center gap-2 flex-wrap">
                        <?php foreach (['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#64748b'] as $cor): ?>
                        <button type="button" class="btn-cor-pasta-admin w-7 h-7 rounded-full" data-cor="<?= $cor ?>" style="background:<?= $cor ?>" aria-label="Cor <?= $cor ?>"></button>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" id="input-pasta-admin-cor" value="#6366f1">
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-200 bg-gray-50 flex justify-end gap-3">
                <button type="button" id="modal-pasta-admin-cancelar" class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">Cancelar</button>
                <button type="button" id="modal-pasta-admin-salvar" class="<?= $btnPrimario ?>">Salvar</button>
            </div>
        </div>
    </div>
</div>

<div id="modal-excluir-arquivo-admin" class="fixed inset-0 z-[70] hidden items-center justify-center bg-black/60 p-4" style="display: none;">
    <div class="bg-white rounded-xl shadow-2xl max-w-md w-full overflow-hidden flex flex-col border border-gray-200" role="dialog" aria-labelledby="modal-excluir-arquivo-titulo">
        <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
            <h2 id="modal-excluir-arquivo-titulo" class="text-lg font-semibold text-gray-900">Remover arquivo</h2>
            <button type="button" class="modal-excluir-arquivo-fechar text-gray-400 hover:text-gray-600 p-1" title="Fechar" aria-label="Fechar">
                <i class="fa-solid fa-xmark text-xl"></i>
            </button>
        </div>
        <div class="px-6 py-5 space-y-4">
            <p class="text-sm text-gray-600">Para remover <strong id="modal-excluir-arquivo-nome" class="text-gray-900"></strong> da listagem, digite a senha da sua conta de administrador.</p>
            <p class="text-xs text-gray-500">O arquivo deixa de aparecer para alunos, pais e na lista administrativa. O registro não é apagado do banco.</p>
            <div id="modal-excluir-arquivo-erro" class="hidden text-sm text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2"></div>
            <div>
                <label for="input-senha-excluir-arquivo" class="block text-sm font-medium text-gray-700 mb-1.5">Senha</label>
                <input type="password" id="input-senha-excluir-arquivo" autocomplete="current-password" class="<?= $classeCampo ?>" placeholder="Sua senha de login">
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 bg-gray-50 flex justify-end gap-3">
            <button type="button" class="modal-excluir-arquivo-fechar px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">Cancelar</button>
            <button type="button" id="btn-confirmar-excluir-arquivo" class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-red-600 rounded-lg hover:bg-red-700 disabled:opacity-50">
                Remover da listagem
            </button>
        </div>
    </div>
</div>

<script>
window.openFilterDrawer = function () {
    var backdrop = document.getElementById('filterDrawerBackdrop');
    var drawer = document.getElementById('filterDrawer');
    if (!backdrop || !drawer) return;
    backdrop.classList.remove('hidden');
    drawer.classList.remove('translate-x-full');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
};
window.closeFilterDrawer = function () {
    var backdrop = document.getElementById('filterDrawerBackdrop');
    var drawer = document.getElementById('filterDrawer');
    if (!backdrop || !drawer) return;
    backdrop.classList.add('hidden');
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
};

(function () {
    var CSRF = '<?= htmlspecialchars($csrf_token ?? '') ?>';
    var BASE = '<?= rtrim(URL ?? '', '/') ?>';
    var PARENT = <?= json_encode($pastaAtualId) ?>;
    var modoEdicao = null;

    var modalPasta = document.getElementById('modal-pasta-admin');
    var inputNome = document.getElementById('input-pasta-admin-nome');
    var inputCor = document.getElementById('input-pasta-admin-cor');
    var tituloModal = document.getElementById('modal-pasta-admin-titulo');
    var blocoCor = document.getElementById('bloco-cor-pasta-admin');

    function marcarCor(btn) {
        document.querySelectorAll('.btn-cor-pasta-admin').forEach(function (b) {
            b.classList.remove('ring-2', 'ring-offset-2', 'ring-gray-900');
        });
        if (btn) {
            btn.classList.add('ring-2', 'ring-offset-2', 'ring-gray-900');
            if (inputCor) inputCor.value = btn.getAttribute('data-cor');
        }
    }

    function abrirModal(modo, id, nomeAtual) {
        modoEdicao = modo === 'criar' ? null : id;
        if (tituloModal) tituloModal.textContent = modo === 'criar' ? (PARENT ? 'Nova subpasta' : 'Nova pasta') : 'Renomear pasta';
        if (inputNome) inputNome.value = nomeAtual || '';
        if (blocoCor) blocoCor.classList.toggle('hidden', modo !== 'criar');
        if (modalPasta) modalPasta.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setTimeout(function () { if (inputNome) inputNome.focus(); }, 50);
    }
    function fecharModal() {
        if (modalPasta) modalPasta.classList.add('hidden');
        document.body.style.overflow = '';
        modoEdicao = null;
    }

    var btnNova = document.getElementById('btn-nova-pasta-admin');
    if (btnNova) btnNova.addEventListener('click', function () { abrirModal('criar'); });

    document.querySelectorAll('.btn-renomear-pasta-admin').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            e.preventDefault();
            abrirModal('renomear', this.getAttribute('data-id'), this.getAttribute('data-nome'));
        });
    });

    ['modal-pasta-admin-backdrop', 'modal-pasta-admin-cancelar', 'modal-pasta-admin-fechar'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('click', fecharModal);
    });

    document.querySelectorAll('.btn-cor-pasta-admin').forEach(function (btn) {
        btn.addEventListener('click', function () { marcarCor(this); });
    });
    marcarCor(document.querySelector('.btn-cor-pasta-admin'));

    var btnSalvar = document.getElementById('modal-pasta-admin-salvar');
    if (btnSalvar) btnSalvar.addEventListener('click', function () {
        var nome = inputNome ? inputNome.value.trim() : '';
        if (!nome) { if (inputNome) inputNome.focus(); return; }
        var url = modoEdicao ? BASE + '/admin/arquivos/pasta/renomear' : BASE + '/admin/arquivos/pasta/criar';
        var body = new FormData();
        body.append('_token', CSRF);
        body.append('nome', nome);
        if (!modoEdicao) {
            body.append('cor', inputCor ? inputCor.value : '#6366f1');
            if (PARENT) body.append('parent_id', PARENT);
        }
        if (modoEdicao) body.append('id', modoEdicao);
        btnSalvar.disabled = true;
        fetch(url, { method: 'POST', body: body })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success) { location.reload(); }
                else { alert(data.error || 'Erro ao salvar pasta.'); btnSalvar.disabled = false; }
            })
            .catch(function () { alert('Erro ao salvar pasta.'); btnSalvar.disabled = false; });
    });

    if (inputNome) {
        inputNome.addEventListener('keydown', function (e) { if (e.key === 'Enter') btnSalvar && btnSalvar.click(); });
    }

    document.querySelectorAll('.btn-excluir-pasta-admin').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            e.preventDefault();
            var nome = this.getAttribute('data-nome');
            if (!confirm('Excluir a pasta "' + nome + '"?\nOs arquivos dentro dela não serão excluídos.')) return;
            var id = this.getAttribute('data-id');
            var body = new FormData();
            body.append('_token', CSRF);
            body.append('id', id);
            fetch(BASE + '/admin/arquivos/pasta/excluir', { method: 'POST', body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) location.reload();
                    else alert(data.error || 'Erro ao excluir pasta.');
                });
        });
    });

    document.querySelectorAll('.btn-mover-arquivo-admin').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var arquivoId = this.getAttribute('data-arquivo-id');
            var pastaId = this.getAttribute('data-pasta-id');
            if (arquivoId === null || pastaId === null || pastaId === '') return;
            var body = new FormData();
            body.append('_token', CSRF);
            body.append('arquivo_id', arquivoId);
            body.append('pasta_id', pastaId);
            btn.disabled = true;
            fetch(BASE + '/admin/arquivos/pasta/mover', { method: 'POST', body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) location.reload();
                    else { alert(data.error || 'Erro ao mover arquivo.'); btn.disabled = false; }
                })
                .catch(function () { alert('Erro de conexão.'); btn.disabled = false; });
        });
    });

    var modalExcluir = document.getElementById('modal-excluir-arquivo-admin');
    var inputSenhaExcluir = document.getElementById('input-senha-excluir-arquivo');
    var erroExcluir = document.getElementById('modal-excluir-arquivo-erro');
    var nomeExcluir = document.getElementById('modal-excluir-arquivo-nome');
    var btnConfirmarExcluir = document.getElementById('btn-confirmar-excluir-arquivo');
    var excluirArquivoId = null;

    function fecharModalExcluirArquivo() {
        if (!modalExcluir) return;
        modalExcluir.style.display = 'none';
        modalExcluir.classList.add('hidden');
        excluirArquivoId = null;
        if (inputSenhaExcluir) inputSenhaExcluir.value = '';
        if (erroExcluir) { erroExcluir.textContent = ''; erroExcluir.classList.add('hidden'); }
        if (btnConfirmarExcluir) btnConfirmarExcluir.disabled = false;
        document.body.style.overflow = '';
    }

    function abrirModalExcluirArquivo(id, titulo) {
        excluirArquivoId = id;
        if (nomeExcluir) nomeExcluir.textContent = titulo || 'este arquivo';
        if (inputSenhaExcluir) inputSenhaExcluir.value = '';
        if (erroExcluir) { erroExcluir.textContent = ''; erroExcluir.classList.add('hidden'); }
        if (modalExcluir) { modalExcluir.style.display = 'flex'; modalExcluir.classList.remove('hidden'); }
        document.body.style.overflow = 'hidden';
        if (inputSenhaExcluir) setTimeout(function () { inputSenhaExcluir.focus(); }, 80);
    }

    document.querySelectorAll('.btn-excluir-arquivo-admin').forEach(function (btn) {
        btn.addEventListener('click', function () {
            abrirModalExcluirArquivo(parseInt(this.getAttribute('data-id'), 10), this.getAttribute('data-titulo') || '');
        });
    });
    document.querySelectorAll('.modal-excluir-arquivo-fechar').forEach(function (b) {
        b.addEventListener('click', fecharModalExcluirArquivo);
    });
    if (modalExcluir) {
        modalExcluir.addEventListener('click', function (e) { if (e.target === modalExcluir) fecharModalExcluirArquivo(); });
    }
    function confirmarExcluirArquivo() {
        if (!excluirArquivoId) return;
        var senha = inputSenhaExcluir ? inputSenhaExcluir.value : '';
        if (!senha) {
            if (erroExcluir) { erroExcluir.textContent = 'Digite sua senha.'; erroExcluir.classList.remove('hidden'); }
            return;
        }
        if (btnConfirmarExcluir) btnConfirmarExcluir.disabled = true;
        if (erroExcluir) { erroExcluir.textContent = ''; erroExcluir.classList.add('hidden'); }
        var body = new URLSearchParams();
        body.set('_token', CSRF);
        body.set('id', String(excluirArquivoId));
        body.set('senha', senha);
        if (PARENT) body.set('pasta_id', String(PARENT));
        fetch(BASE + '/admin/arquivos/excluir', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: body.toString(),
            credentials: 'same-origin'
        }).then(function (r) {
            return r.text().then(function (text) {
                var j = null;
                try { j = JSON.parse(text); } catch (e) { j = null; }
                return { ok: r.ok, json: j };
            });
        }).then(function (res) {
            if (res.json && res.json.success) {
                fecharModalExcluirArquivo();
                location.reload();
                return;
            }
            var msg = (res.json && res.json.error) ? res.json.error : 'Não foi possível remover o arquivo.';
            if (erroExcluir) { erroExcluir.textContent = msg; erroExcluir.classList.remove('hidden'); }
            if (btnConfirmarExcluir) btnConfirmarExcluir.disabled = false;
        }).catch(function () {
            if (erroExcluir) { erroExcluir.textContent = 'Erro de rede. Tente novamente.'; erroExcluir.classList.remove('hidden'); }
            if (btnConfirmarExcluir) btnConfirmarExcluir.disabled = false;
        });
    }
    if (btnConfirmarExcluir) btnConfirmarExcluir.addEventListener('click', confirmarExcluirArquivo);
    if (inputSenhaExcluir) {
        inputSenhaExcluir.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); confirmarExcluirArquivo(); }
        });
    }

    document.addEventListener('keydown', function (evento) {
        if (evento.key !== 'Escape') return;
        if (modalExcluir && modalExcluir.style.display === 'flex') {
            fecharModalExcluirArquivo();
            return;
        }
        if (modalPasta && !modalPasta.classList.contains('hidden')) {
            fecharModal();
            return;
        }
        window.closeFilterDrawer();
    });
})();
</script>
