<?php
$lista = is_array($lista ?? null) ? $lista : ['itens' => [], 'totais' => [], 'pendencias' => 0, 'paginacao' => ['total' => 0, 'per_page' => 10, 'page' => 1, 'total_pages' => 1], 'filtro' => []];
$filtro = is_array($lista['filtro'] ?? null) ? $lista['filtro'] : [];
$empresas = is_array($empresas ?? null) ? $empresas : [];
$pag = is_array($lista['paginacao'] ?? null) ? $lista['paginacao'] : [];
$rotulos = [
    'rascunho' => 'Rascunho',
    'validado' => 'Validada',
    'na_fila' => 'Na fila',
    'transmitindo' => 'Transmitindo',
    'processando' => 'Processando',
    'desconhecido' => 'Desconhecida',
    'autorizado' => 'Autorizada',
    'rejeitado' => 'Rejeitada',
    'cancelamento_pendente' => 'Cancelando',
    'cancelado' => 'Cancelada',
];
$classes = [
    'autorizado' => 'bg-green-100 text-green-800',
    'cancelado' => 'bg-slate-100 text-slate-700',
    'rejeitado' => 'bg-red-100 text-red-800',
];
$origens = ['fin' => 'Financeiro', 'shop' => 'EducaShop', 'pdv' => 'PDV'];
$tipos = ['nfse' => 'NFS-e municipal', 'nfsen' => 'NFS-e nacional', 'nfe' => 'NF-e', 'nfce' => 'NFC-e'];
$page_header_title = 'Central fiscal';
$page_header_subtitle = 'Notas da escola, por estabelecimento, período e situação.';
$page_header_icon = 'fa-solid fa-file-invoice';
$page_header_actions = !empty($pode_configurar)
    ? '<a href="' . URL . '/admin/educa-fiscal/configurar" class="px-4 py-2 rounded-lg text-sm font-semibold btn-primary-custom"><i class="fa-solid fa-gear mr-1"></i>Configuração e certificado</a>'
        . ' <a href="' . URL . '/admin/educa-fiscal/nota-teste" class="px-4 py-2 rounded-lg text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50"><i class="fa-solid fa-flask mr-1"></i>Nota de teste</a>'
    : '';
include __DIR__ . '/../../../../../Views/admin/_partials/page_header_list.php';
$instituicoes = is_array($instituicoes ?? null) ? $instituicoes : [];
$rotuloTipo = ['matriz' => 'Matriz', 'filial' => 'Filial'];
?>

<div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-6 overflow-x-auto">
    <div class="px-6 py-4 border-b border-gray-200">
        <p class="text-sm font-semibold text-gray-900">Instituições</p>
        <p class="text-sm text-gray-500 mt-0.5">Unidades cadastradas. Confirme a nota fiscal de cada uma.</p>
    </div>
    <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50">
            <tr>
                <?php foreach (['Nome', 'Tipo', 'CNPJ', 'Cidade/UF', 'Nota fiscal'] as $coluna): ?>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider"><?= htmlspecialchars($coluna) ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200">
            <?php if ($instituicoes === []): ?>
            <tr>
                <td colspan="5" class="px-6 py-8 text-center text-gray-500">Nenhuma unidade ativa. Cadastre em Instituição.</td>
            </tr>
            <?php endif; ?>
            <?php foreach ($instituicoes as $unidade): ?>
            <?php
            $tipo = (string) ($unidade['tipo'] ?? '');
            $cidade = trim((string) ($unidade['cidade'] ?? ''));
            $uf = trim((string) ($unidade['uf'] ?? ''));
            $local = $cidade !== '' && $uf !== '' ? $cidade . ' / ' . $uf : ($cidade !== '' ? $cidade : $uf);
            ?>
            <tr class="hover:bg-gray-50">
                <td class="px-6 py-4 font-medium text-gray-900"><?= htmlspecialchars((string) $unidade['nome']) ?></td>
                <td class="px-6 py-4">
                    <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700"><?= htmlspecialchars($rotuloTipo[$tipo] ?? ($tipo !== '' ? $tipo : '—')) ?></span>
                </td>
                <td class="px-6 py-4 text-gray-700"><?= htmlspecialchars((string) ($unidade['cnpj'] !== '' ? $unidade['cnpj'] : '—')) ?></td>
                <td class="px-6 py-4 text-gray-700"><?= htmlspecialchars($local !== '' ? $local : '—') ?></td>
                <td class="px-6 py-4">
                    <?php if (empty($unidade['pode_confirmar'])): ?>
                    <span class="text-gray-400">Cadastre o CNPJ na Instituição</span>
                    <?php elseif ((int) $unidade['empresa_id'] > 0): ?>
                    <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-800 mr-2">Confirmada</span>
                    <?php if (!empty($pode_configurar)): ?>
                    <a href="<?= URL ?>/admin/educa-fiscal/configurar?unidade_id=<?= (int) $unidade['id'] ?>" class="text-sm font-semibold text-gray-700 hover:underline">Atualizar</a>
                    <?php endif; ?>
                    <?php elseif (!empty($pode_configurar)): ?>
                    <a href="<?= URL ?>/admin/educa-fiscal/configurar?unidade_id=<?= (int) $unidade['id'] ?>" class="btn-primary-custom inline-flex px-3 py-1.5 rounded-lg text-sm font-semibold">Confirmar nota fiscal</a>
                    <?php else: ?>
                    <span class="text-gray-400">Aguardando confirmação</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-3">
        <p class="text-xs text-gray-500">Pendências</p>
        <p class="text-2xl font-bold text-gray-900"><?= (int) ($lista['pendencias'] ?? 0) ?></p>
    </div>
    <?php foreach (['autorizado', 'rejeitado', 'cancelado'] as $situacaoCard): ?>
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-3">
        <p class="text-xs text-gray-500"><?= htmlspecialchars($rotulos[$situacaoCard]) ?></p>
        <p class="text-2xl font-bold text-gray-900"><?= (int) ($lista['totais'][$situacaoCard] ?? 0) ?></p>
    </div>
    <?php endforeach; ?>
</div>

<form method="get" action="<?= URL ?>/admin/educa-fiscal" class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-6">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <label class="block text-sm text-gray-700">Estabelecimento
            <select name="empresa_id" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                <option value="">Todos</option>
                <?php foreach ($empresas as $empresa): ?>
                <option value="<?= (int) $empresa['id'] ?>" <?= (int) ($filtro['empresa_id'] ?? 0) === (int) $empresa['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $empresa['razao_social']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="block text-sm text-gray-700">Tipo
            <select name="tipo" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                <option value="">Todos</option>
                <?php foreach ($tipos as $valor => $rotulo): ?>
                <option value="<?= htmlspecialchars($valor) ?>" <?= ($filtro['tipo'] ?? '') === $valor ? 'selected' : '' ?>><?= htmlspecialchars($rotulo) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="block text-sm text-gray-700">Situação
            <select name="situacao" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                <option value="">Todas</option>
                <?php foreach ($rotulos as $valor => $rotulo): ?>
                <option value="<?= htmlspecialchars($valor) ?>" <?= ($filtro['situacao'] ?? '') === $valor ? 'selected' : '' ?>><?= htmlspecialchars($rotulo) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="block text-sm text-gray-700">Origem
            <select name="origem" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                <option value="">Todas</option>
                <?php foreach ($origens as $valor => $rotulo): ?>
                <option value="<?= htmlspecialchars($valor) ?>" <?= ($filtro['origem'] ?? '') === $valor ? 'selected' : '' ?>><?= htmlspecialchars($rotulo) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="block text-sm text-gray-700">Competência de
            <input type="text" name="competencia_de" value="<?= htmlspecialchars((string) ($filtro['competencia_de'] ?? '')) ?>" placeholder="AAAA-MM" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2">
        </label>
        <label class="block text-sm text-gray-700">Competência até
            <input type="text" name="competencia_ate" value="<?= htmlspecialchars((string) ($filtro['competencia_ate'] ?? '')) ?>" placeholder="AAAA-MM" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2">
        </label>
        <label class="block text-sm text-gray-700 md:col-span-2">Referência
            <input type="text" name="referencia" value="<?= htmlspecialchars((string) ($filtro['referencia'] ?? '')) ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2">
        </label>
    </div>
    <div class="mt-4 flex justify-end gap-3">
        <a href="<?= URL ?>/admin/educa-fiscal" class="px-4 py-2 text-sm text-gray-600">Limpar</a>
        <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-medium">Filtrar</button>
    </div>
</form>

<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <?php foreach (['Referência', 'Tipo', 'Origem', 'Competência', 'Total', 'Situação', ''] as $coluna): ?>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider"><?= htmlspecialchars($coluna) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php if (($lista['itens'] ?? []) === []): ?>
                <tr>
                    <td colspan="7" class="px-6 py-12 text-center text-gray-500">
                        <i class="fa-solid fa-file-invoice text-4xl text-gray-300 mb-4"></i>
                        <p>Nenhuma nota encontrada</p>
                    </td>
                </tr>
                <?php endif; ?>
                <?php foreach ($lista['itens'] as $item): ?>
                <?php $situacao = (string) $item['situacao']; ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 text-sm text-gray-900"><?= htmlspecialchars((string) $item['referencia']) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700"><?= htmlspecialchars($tipos[$item['tipo']] ?? (string) $item['tipo']) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700"><?= htmlspecialchars($origens[$item['origem']] ?? '—') ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700"><?= htmlspecialchars((string) $item['competencia']) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-900"><?= htmlspecialchars((string) $item['total']) ?></td>
                    <td class="px-6 py-4">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $classes[$situacao] ?? 'bg-amber-100 text-amber-800' ?>"><?= htmlspecialchars($rotulos[$situacao] ?? $situacao) ?></span>
                    </td>
                    <td class="px-6 py-4 text-right">
                        <?php ob_start(); ?>
                        <a href="<?= URL ?>/admin/educa-fiscal/<?= (int) $item['id'] ?>" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-circle-info text-gray-400 w-4 text-center"></i> Detalhes
                        </a>
                        <?php if (!empty($pode_exportar)): ?>
                        <a href="<?= URL ?>/admin/educa-fiscal/exportar/<?= (int) $item['id'] ?>/xml" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-file-code text-gray-400 w-4 text-center"></i> XML
                        </a>
                        <?php endif; ?>
                        <?php $row_actions_dropdown_items = ob_get_clean(); ?>
                        <?php $row_actions_dropdown_id = 'row-actions-' . (int) $item['id']; ?>
                        <?php include __DIR__ . '/../../../../../Views/admin/_partials/row_actions_dropdown.php'; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$total = (int) ($pag['total'] ?? 0);
$page = (int) ($pag['page'] ?? 1);
$totalPages = (int) ($pag['total_pages'] ?? 1);
$queryParams = $_GET ?? [];
unset($queryParams['page']);
$baseQuery = $queryParams === [] ? '' : ('?' . http_build_query($queryParams));
$sep = $baseQuery === '' ? '?' : '&';
?>
<?php if ($total > 0 && $totalPages > 1): ?>
<div class="mt-4 flex items-center justify-between text-sm text-gray-600">
    <span><?= (int) $total ?> notas</span>
    <div class="flex gap-2">
        <?php if ($page > 1): ?>
        <a class="px-3 py-1 border border-gray-300 rounded-lg" href="<?= URL ?>/admin/educa-fiscal<?= htmlspecialchars($baseQuery . $sep . 'page=' . ($page - 1)) ?>">Anterior</a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
        <a class="px-3 py-1 border border-gray-300 rounded-lg" href="<?= URL ?>/admin/educa-fiscal<?= htmlspecialchars($baseQuery . $sep . 'page=' . ($page + 1)) ?>">Próxima</a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
