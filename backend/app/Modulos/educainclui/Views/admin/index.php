<?php
$busca = trim((string) ($busca ?? ''));
$mascaras = $mascaras ?? [];
$alunosEncontrados = $alunos_encontrados ?? [];
$baseUrl = URL . '/admin/inclusao';
$filtroAtivo = $busca !== '';

$btnSecundario = 'inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors';
$classeCampo = 'w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500';
$btnGerenciar = 'inline-flex items-center gap-2 px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 text-blue-700 text-sm font-medium hover:bg-blue-100 hover:border-blue-300 transition-colors';

$statusBadge = static function (string $status): string {
    $map = [
        'rascunho' => ['Rascunho', 'bg-gray-100 text-gray-600'],
        'ativa' => ['Ativa', 'bg-green-100 text-green-800'],
        'suspensa' => ['Suspensa', 'bg-amber-100 text-amber-800'],
        'encerrada' => ['Encerrada', 'bg-slate-100 text-slate-700'],
    ];
    [$label, $cls] = $map[$status] ?? ['—', 'bg-slate-100 text-slate-700'];
    return '<span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full ' . $cls . '">' . $label . '</span>';
};

ob_start();
?>
<button type="button" data-csp-click="openFilterDrawer" class="relative <?= $btnSecundario ?>">
    <i class="fa-solid fa-magnifying-glass mr-2 text-gray-500"></i>
    Buscar aluno
    <?php if ($filtroAtivo): ?>
        <span class="ml-2 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold">1</span>
    <?php endif; ?>
</button>
<a href="<?= URL ?>/admin/inclusao/versoes" class="<?= $btnSecundario ?>">
    <i class="fa-solid fa-file-lines mr-2 text-gray-500"></i>
    Versões adaptadas
</a>
<?php $page_header_actions = ob_get_clean(); ?>
<?php $page_header_title = 'EducaInclui — Acessibilidade'; ?>
<?php $page_header_subtitle = 'Máscara de acessibilidade por aluno. As regras valem nas provas online assim que a máscara estiver ativa.'; ?>
<?php $page_header_icon = 'fa-solid fa-universal-access'; ?>
<?php include \App\Core\ViewPaths::adminPartial('page_header_list.php'); ?>
<?php
$flash_status = (string) ($flash['type'] ?? '');
$flash_message = (string) ($flash['message'] ?? '');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<div id="filterDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeFilterDrawer"></div>
<aside id="filterDrawer" class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col" aria-hidden="true" role="dialog" aria-labelledby="filterDrawerTitle">
    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
        <h3 id="filterDrawerTitle" class="text-lg font-semibold text-gray-900">Buscar aluno</h3>
        <button type="button" data-csp-click="closeFilterDrawer" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar busca">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <form method="get" action="<?= htmlspecialchars($baseUrl) ?>" class="flex flex-col flex-1 overflow-hidden">
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
            <div>
                <label for="filtro-busca-aluno" class="block text-sm font-medium text-gray-700 mb-1.5">Nome do aluno</label>
                <input type="text" id="filtro-busca-aluno" name="busca" value="<?= htmlspecialchars($busca) ?>" placeholder="Digite o nome" class="<?= $classeCampo ?>">
                <p class="text-xs text-gray-500 mt-1.5">A busca lista o aluno para criar ou editar a máscara e filtra as máscaras já cadastradas.</p>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex gap-3 bg-gray-50">
            <a href="<?= htmlspecialchars($baseUrl) ?>" class="flex-1 px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 text-center">Limpar</a>
            <button type="submit" class="flex-1 px-4 py-2.5 bg-blue-600 text-white rounded-lg text-sm font-semibold hover:bg-blue-700">Buscar</button>
        </div>
    </form>
</aside>

<?php if ($filtroAtivo): ?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-6">
    <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
        <p class="text-sm font-semibold text-gray-900">Alunos encontrados</p>
        <p class="text-sm text-gray-500 mt-0.5">Escolha o aluno para criar ou editar a máscara.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aluno</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Turma</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php if ($alunosEncontrados === []): ?>
                    <tr>
                        <td colspan="3" class="px-6 py-12 text-center text-gray-500">
                            <i class="fa-solid fa-user-graduate block text-4xl text-gray-300 mb-4"></i>
                            <p>Nenhum aluno encontrado com esse nome.</p>
                            <a href="<?= htmlspecialchars($baseUrl) ?>" class="inline-block mt-3 text-sm text-blue-600 hover:text-blue-800">Limpar busca</a>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($alunosEncontrados as $aluno): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 text-sm font-medium text-gray-900"><?= htmlspecialchars((string) ($aluno['nome'] ?? '')) ?></td>
                            <td class="px-6 py-4 text-sm text-gray-600"><?= htmlspecialchars((string) ($aluno['turma_nome'] ?? '—')) ?></td>
                            <td class="px-6 py-4 text-right whitespace-nowrap">
                                <a href="<?= URL ?>/admin/inclusao/aluno/<?= (int) $aluno['id'] ?>" class="<?= $btnGerenciar ?>">
                                    <i class="fa-solid fa-sliders text-blue-600"></i>
                                    Gerenciar
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="px-6 py-4 border-b border-gray-200 bg-gray-50">
        <p class="text-sm font-semibold text-gray-900">Máscaras cadastradas</p>
        <p class="text-sm text-gray-500 mt-0.5">Adaptações de acesso já vinculadas aos alunos.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aluno</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tipo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Vigência</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Regras</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php if ($mascaras === []): ?>
                    <tr>
                        <td colspan="6" class="px-6 py-12 text-center text-gray-500">
                            <i class="fa-solid fa-universal-access block text-4xl text-gray-300 mb-4"></i>
                            <p><?= $filtroAtivo ? 'Nenhuma máscara encontrada com esse nome.' : 'Nenhuma máscara cadastrada ainda. Busque um aluno para começar.' ?></p>
                            <?php if ($filtroAtivo): ?>
                                <a href="<?= htmlspecialchars($baseUrl) ?>" class="inline-block mt-3 text-sm text-blue-600 hover:text-blue-800">Limpar busca</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($mascaras as $mascara): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 text-sm font-medium text-gray-900"><?= htmlspecialchars((string) ($mascara['aluno_nome'] ?? ('Aluno #' . (int) $mascara['aluno_id']))) ?></td>
                            <td class="px-6 py-4"><?= $statusBadge((string) ($mascara['status'] ?? '')) ?></td>
                            <td class="px-6 py-4 text-sm text-gray-600"><?= ($mascara['tipo_adaptacao'] ?? '') === 'significativa' ? 'Significativa' : 'Acesso' ?></td>
                            <td class="px-6 py-4 text-sm text-gray-600 whitespace-nowrap">
                                <?= !empty($mascara['data_inicio']) ? date('d/m/Y', strtotime((string) $mascara['data_inicio'])) : '—' ?>
                                –
                                <?= !empty($mascara['data_fim']) ? date('d/m/Y', strtotime((string) $mascara['data_fim'])) : '∞' ?>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-600"><?= (int) ($mascara['total_regras'] ?? 0) ?></td>
                            <td class="px-6 py-4 text-right whitespace-nowrap">
                                <a href="<?= URL ?>/admin/inclusao/aluno/<?= (int) $mascara['aluno_id'] ?>" class="<?= $btnGerenciar ?>">
                                    <i class="fa-solid fa-sliders text-blue-600"></i>
                                    Gerenciar
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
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
    var campo = document.getElementById('filtro-busca-aluno');
    if (campo) setTimeout(function () { campo.focus(); }, 50);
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
document.addEventListener('keydown', function (evento) {
    if (evento.key === 'Escape') window.closeFilterDrawer();
});
</script>
