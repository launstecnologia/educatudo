<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$cards = $cards ?? [];
$grupos = $grupos ?? [];
$unidades = $unidades ?? [];
$instituicao = $instituicao ?? null;
$unidade_filtro = $unidade_filtro ?? null;
$csrf_token = $csrf_token ?? '';
$ativo = 'integracoes';
$badges = [
    'rascunho' => 'bg-gray-100 text-gray-700',
    'validando' => 'bg-amber-100 text-amber-800',
    'ativo' => 'bg-green-100 text-green-800',
    'erro' => 'bg-red-100 text-red-800',
    'suspenso' => 'bg-gray-100 text-gray-600',
];
// [texto, classes do fundo/letra, classes do ponto]
$rotuloApi = [
    'conectada' => ['API · Conectada', 'bg-green-100 text-green-800', 'bg-green-500'],
    'configurada' => ['API · Configurada', 'bg-amber-100 text-amber-800', 'bg-amber-500'],
    'nao_configurada' => ['API · Não configurada', 'bg-gray-100 text-gray-600', 'bg-gray-400'],
    'indisponivel' => ['API · Em breve', 'bg-gray-50 text-gray-400 border border-dashed border-gray-300', 'bg-gray-300'],
];
$rotuloCnab = [
    'habilitado' => ['CNAB · Habilitado', 'bg-green-100 text-green-800', 'bg-green-500'],
    'disponivel' => ['CNAB · Disponível', 'bg-sky-100 text-sky-800', 'bg-blue-500'],
    'nao_disponivel' => ['CNAB · Não disponível', 'bg-gray-100 text-gray-600', 'bg-gray-400'],
    'indisponivel' => ['CNAB · Em breve', 'bg-gray-50 text-gray-400 border border-dashed border-gray-300', 'bg-gray-300'],
];
$nomesUnidade = [];
foreach ($unidades as $u) {
    $nomesUnidade[(int) $u['unidade_id']] = (string) $u['nome_fantasia'];
}
$filtroQuery = $unidade_filtro !== null ? '&unidade_id=' . (int) $unidade_filtro : '';
$novaUrl = URL . '/admin/finance/bancario/nova?'
    . ($instituicao !== null ? 'instituicao=' . rawurlencode($instituicao['codigo']) : '')
    . $filtroQuery;
include __DIR__ . '/_topo.php';
?>
<div class="w-full space-y-6 mt-6">
    <?php if (empty($cofre_pronto)): ?>
    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Defina <span class="font-mono">BANCARIO_ENCRYPTION_KEY</span> no ambiente antes de gravar credenciais. A chave não fica no código.
    </div>
    <?php endif; ?>
    <?php if (!empty($migracao_pendente)): ?>
    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        A migration <span class="font-mono">2026_12_06_bancario_contas_unidade</span> ainda não rodou nesta escola. As contas aparecem sem unidade até ela rodar.
    </div>
    <?php endif; ?>

    <form method="get" action="<?= URL ?>/admin/finance/bancario" class="flex flex-wrap items-end justify-between gap-3">
        <?php if ($instituicao !== null): ?>
        <input type="hidden" name="instituicao" value="<?= $esc($instituicao['codigo']) ?>">
        <?php endif; ?>
        <label class="block text-sm w-full md:w-80">
            <span class="font-medium text-gray-700">Unidade</span>
            <select name="unidade_id" onchange="this.form.submit()" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                <option value="">Todas as unidades</option>
                <?php foreach ($unidades as $u): ?>
                <option value="<?= (int) $u['unidade_id'] ?>" <?= (int) $u['unidade_id'] === (int) $unidade_filtro ? 'selected' : '' ?>><?= $esc($u['nome_fantasia']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="flex gap-2">
            <?php if ($instituicao !== null): ?>
            <a href="<?= URL ?>/admin/finance/bancario<?= $unidade_filtro !== null ? '?unidade_id=' . (int) $unidade_filtro : '' ?>" class="px-4 py-2 rounded-lg border border-gray-300 text-sm text-gray-700 bg-white hover:bg-gray-50">← Todas as instituições</a>
            <?php endif; ?>
            <a href="<?= $esc($novaUrl) ?>" class="btn-primary-custom inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold">
                <i class="fa-solid fa-plus mr-2"></i> Nova conta bancária
            </a>
        </div>
    </form>

    <?php if ($instituicao === null): ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php foreach ($cards as $card): ?>
        <?php
        [$apiTexto, $apiCor, $apiPonto] = $rotuloApi[$card['api']];
        [$cnabTexto, $cnabCor, $cnabPonto] = $rotuloCnab[$card['cnab']];
        $suportada = !empty($card['suportada']);
        ?>
        <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-5 flex flex-col">
            <div class="flex items-center justify-between gap-3">
                <div class="flex h-12 items-center">
                    <img src="<?= $esc(URL . $card['logo']) ?>" alt="Logo <?= $esc($card['nome']) ?>" class="h-12 w-auto max-w-full object-contain">
                </div>
                <span class="inline-flex shrink-0 rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">
                    <?= (int) $card['contas'] ?> <?= (int) $card['contas'] === 1 ? 'conta' : 'contas' ?>
                </span>
            </div>
            <div class="mt-3">
                <p class="text-base font-semibold text-gray-900"><?= $esc($card['nome']) ?></p>
                <?php if ($card['codigo_compe'] !== ''): ?>
                <p class="text-sm text-gray-500">Código <?= $esc($card['codigo_compe']) ?></p>
                <?php endif; ?>
            </div>
            <div class="mt-4 pt-4 border-t border-gray-100 flex flex-wrap justify-center gap-2 text-xs">
                <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-semibold <?= $esc($apiCor) ?>">
                    <span class="h-1.5 w-1.5 rounded-full <?= $esc($apiPonto) ?>"></span><?= $esc($apiTexto) ?>
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 font-semibold <?= $esc($cnabCor) ?>">
                    <span class="h-1.5 w-1.5 rounded-full <?= $esc($cnabPonto) ?>"></span><?= $esc($cnabTexto) ?>
                </span>
            </div>
            <?php if ((int) $card['contas'] > 0): ?>
            <p class="mt-3 text-center text-xs text-gray-500"><?= (int) $card['unidades'] ?> <?= (int) $card['unidades'] === 1 ? 'unidade' : 'unidades' ?></p>
            <?php endif; ?>
            <div class="mt-auto pt-4">
                <?php if (!$suportada): ?>
                <button type="button" disabled class="block w-full text-center px-4 py-2 rounded-lg text-sm font-semibold bg-gray-100 text-gray-400 cursor-not-allowed">Em breve</button>
                <?php elseif (!$card['habilitado']): ?>
                <p class="text-center text-sm text-gray-500 py-2">Desligado no catálogo do master</p>
                <?php else: ?>
                <a href="<?= URL ?>/admin/finance/bancario?instituicao=<?= $esc(rawurlencode($card['codigo'])) . $esc($filtroQuery) ?>"
                   class="block text-center px-4 py-2 rounded-lg text-sm font-semibold <?= $card['api'] === 'conectada' ? 'btn-primary-custom' : 'border border-gray-300 text-gray-700 hover:bg-gray-50' ?>">Configurar</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($grupos === []): ?>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 w-full px-6 py-8 text-sm text-gray-500">
        Nenhuma conta bancária<?= $instituicao !== null ? ' no ' . $esc($instituicao['nome']) : '' ?><?= $unidade_filtro !== null ? ' para esta unidade' : '' ?>.
    </div>
    <?php endif; ?>

    <?php foreach ($grupos as $grupo): ?>
    <?php $semUnidade = $grupo['unidade_id'] === null; ?>
    <section class="rounded-xl border <?= $semUnidade ? 'border-amber-200' : 'border-gray-200' ?> bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 <?= $semUnidade ? 'bg-amber-50' : 'bg-gray-50' ?> px-5 py-4">
            <div>
                <p class="text-sm font-semibold text-gray-900"><?= $esc($grupo['nome']) ?></p>
                <p class="text-sm text-gray-500 mt-0.5">
                    <?php if ($semUnidade): ?>
                    Contas cadastradas antes do vínculo com unidade. Continuam funcionando; vincule para ativar de novo ou usar em rotas.
                    <?php else: ?>
                    <?= count($grupo['contas']) ?> <?= count($grupo['contas']) === 1 ? 'conta' : 'contas' ?>
                    <?php endif; ?>
                </p>
            </div>
            <?php if (!$semUnidade): ?>
            <a href="<?= URL ?>/admin/finance/bancario/nova?unidade_id=<?= (int) $grupo['unidade_id'] ?><?= $instituicao !== null ? '&instituicao=' . $esc(rawurlencode($instituicao['codigo'])) : '' ?>"
               class="text-sm text-teal-700 hover:underline"><i class="fa-solid fa-plus mr-1"></i>Conta nesta unidade</a>
            <?php endif; ?>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-white">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Conta</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ambiente</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Agência / conta</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($grupo['contas'] as $linha): ?>
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-6 py-4 text-sm text-gray-900">
                            <div class="font-medium"><?= $esc($linha['nome']) ?></div>
                            <div class="text-gray-500"><?= $esc($linha['provedor_nome']) ?><?= $linha['finalidade'] !== '' ? ' · ' . $esc($linha['finalidade']) : '' ?></div>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-700"><?= $esc($linha['ambiente']) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-700"><?= $esc($linha['agencia']) ?> / <?= $esc($linha['numero_conta']) ?></td>
                        <td class="px-6 py-4">
                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium <?= $esc($badges[$linha['status']] ?? 'bg-gray-100 text-gray-700') ?>"><?= $esc($linha['status']) ?></span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <?php if ($linha['provedor_codigo'] === 'simulado'): ?>
                            <span class="text-xs text-gray-500">Fora da escolha da escola</span>
                            <?php else: ?>
                            <?php ob_start(); ?>
                            <a href="<?= URL ?>/admin/finance/bancario/nova?id=<?= (int) $linha['id'] ?>" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i class="fa-solid fa-pen text-gray-400 w-4 text-center"></i> Editar
                            </a>
                            <?php if ($linha['provedor_codigo'] === 'banco_do_brasil' && $linha['ambiente'] === 'sandbox' && $linha['status'] !== 'suspenso'): ?>
                            <a href="<?= URL ?>/admin/finance/bancario/sandbox" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i class="fa-solid fa-file-invoice text-gray-400 w-4 text-center"></i> Emitir no sandbox
                            </a>
                            <?php endif; ?>
                            <form method="post" action="<?= URL ?>/admin/finance/bancario/testar">
                                <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
                                <input type="hidden" name="id" value="<?= (int) $linha['id'] ?>">
                                <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fa-solid fa-plug text-gray-400 w-4 text-center"></i> Testar conexão
                                </button>
                            </form>
                            <?php if ($linha['status'] !== 'ativo'): ?>
                            <form method="post" action="<?= URL ?>/admin/finance/bancario/ativar" class="px-4 py-2">
                                <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
                                <input type="hidden" name="id" value="<?= (int) $linha['id'] ?>">
                                <?php if ($linha['ambiente'] === 'producao'): ?>
                                <label class="flex items-start gap-2 text-xs text-gray-600 mb-2">
                                    <input type="checkbox" name="confirmar_producao" value="1" class="mt-0.5">
                                    Confirmo a ativação em produção
                                </label>
                                <?php endif; ?>
                                <button type="submit" class="flex items-center gap-2 w-full text-left text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fa-solid fa-check text-gray-400 w-4 text-center"></i> Ativar
                                </button>
                            </form>
                            <?php else: ?>
                            <form method="post" action="<?= URL ?>/admin/finance/bancario/suspender">
                                <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
                                <input type="hidden" name="id" value="<?= (int) $linha['id'] ?>">
                                <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                                    <i class="fa-solid fa-pause text-red-400 w-4 text-center"></i> Suspender
                                </button>
                            </form>
                            <?php endif; ?>
                            <?php
                            $row_actions_dropdown_items = ob_get_clean();
                            $row_actions_dropdown_id = 'row-actions-bancario-' . (int) $linha['id'];
                            $row_actions_dropdown_menu_class = 'w-64';
                            include __DIR__ . '/../../../../../Views/admin/_partials/row_actions_dropdown.php';
                            ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if ($semUnidade && $linha['provedor_codigo'] !== 'simulado' && empty($migracao_pendente)): ?>
                    <?php
                    $sugestoes = $linha['sugestoes_unidade'] ?? [];
                    $sugerida = count($sugestoes) === 1 ? (int) $sugestoes[0] : 0;
                    ?>
                    <tr class="bg-amber-50/40">
                        <td colspan="5" class="px-6 py-3">
                            <form method="post" action="<?= URL ?>/admin/finance/bancario/vincular-unidade" class="flex flex-wrap items-end gap-3 text-sm">
                                <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
                                <input type="hidden" name="id" value="<?= (int) $linha['id'] ?>">
                                <label class="block">
                                    <span class="text-gray-700">Vincular à unidade</span>
                                    <select name="unidade_id" required class="mt-1 border border-gray-300 rounded-lg px-3 py-2 bg-white">
                                        <option value="">Escolha</option>
                                        <?php foreach ($unidades as $u): ?>
                                        <option value="<?= (int) $u['unidade_id'] ?>" <?= (int) $u['unidade_id'] === $sugerida ? 'selected' : '' ?>>
                                            <?= $esc($u['nome_fantasia']) ?><?= in_array((int) $u['unidade_id'], $sugestoes, true) ? ' — mesmo CNPJ' : '' ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <p class="text-gray-600 max-w-md pb-2">
                                    <?php if ($sugestoes === []): ?>
                                    Nenhuma unidade com o CNPJ desta conta<?= $linha['documento'] !== '' ? ' (' . $esc($linha['documento']) . ')' : '' ?>.
                                    <?php elseif (count($sugestoes) > 1): ?>
                                    Mais de uma unidade usa este CNPJ. Confirme qual delas é a dona da conta.
                                    <?php else: ?>
                                    Sugestão pelo CNPJ da conta. Confira antes de vincular.
                                    <?php endif; ?>
                                </p>
                                <label class="inline-flex items-center gap-2 text-xs text-gray-600 pb-2">
                                    <input type="checkbox" name="confirmar_divergencia" value="1">
                                    Vincular mesmo se o CNPJ for diferente
                                </label>
                                <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Vincular</button>
                            </form>
                        </td>
                    </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endforeach; ?>

    <p class="text-xs text-gray-500">O teste não emite boleto, Pix nem cobrança. No Banco do Brasil, o sandbox só pede o token. Homologação, produção e Asaas ainda não abrem HTTP.</p>
</div>
