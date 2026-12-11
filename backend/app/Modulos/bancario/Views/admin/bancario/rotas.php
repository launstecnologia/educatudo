<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$rotas = $rotas ?? [];
$integracoes = $integracoes ?? [];
$unidades = $unidades ?? [];
$csrf_token = $csrf_token ?? '';
$nomesUnidade = [];
foreach ($unidades as $u) {
    $nomesUnidade[(int) $u['unidade_id']] = (string) $u['nome_fantasia'];
}
$ativo = 'rotas';
include __DIR__ . '/_topo.php';
?>
<div class="w-full space-y-6 mt-6">
    <form method="post" action="<?= URL ?>/admin/finance/bancario/rotas/salvar" class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Nova rota</p>
                    <p class="text-sm text-gray-500 mt-0.5">Cada finalidade de cada unidade aponta para uma conta da mesma pessoa jurídica.</p>
                </div>
            </div>
            <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Gravar rota</button>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
            <label class="block text-sm"><span class="font-medium text-gray-700">Unidade responsável</span>
                <select name="unidade_id" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    <option value="">Escolha a unidade</option>
                    <option value="todas">Todas as unidades (rota padrão)</option>
                    <?php foreach ($unidades as $u): ?>
                    <option value="<?= (int) $u['unidade_id'] ?>"><?= $esc($u['nome_fantasia']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Finalidade</span>
                <select name="finalidade" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    <option value="mensalidade">Mensalidade</option>
                    <option value="educashop">EducaShop</option>
                    <option value="avulsa">Avulsa</option>
                </select>
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Modalidade</span>
                <select name="modalidade" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    <option value="boleto">Boleto</option>
                    <option value="bolepix">BolePix</option>
                    <option value="pix">Pix</option>
                </select>
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Ambiente</span>
                <select name="ambiente" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    <option value="sandbox">Sandbox</option>
                    <option value="homologacao">Homologação</option>
                    <option value="producao">Produção</option>
                </select>
            </label>
            <label class="block text-sm md:col-span-2"><span class="font-medium text-gray-700">Conta bancária</span>
                <select name="integracao_id" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
                    <?php foreach ($integracoes as $linha): ?>
                    <?php if (empty($linha['unidade_id'])) { continue; } ?>
                    <option value="<?= (int) $linha['id'] ?>"><?= $esc($nomesUnidade[(int) $linha['unidade_id']] ?? 'Unidade ' . (int) $linha['unidade_id']) ?> — <?= $esc($linha['nome']) ?> — <?= $esc($linha['provedor_nome']) ?> (<?= $esc($linha['ambiente']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <span class="mt-1 block text-xs text-gray-500">Só aparecem contas já vinculadas a uma unidade.</span>
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Prioridade</span>
                <input name="prioridade" type="number" min="1" max="9999" value="100" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Vigência</span>
                <input name="vigencia_inicio" type="date" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
            <label class="block text-sm"><span class="font-medium text-gray-700">Categoria</span>
                <input name="categoria" maxlength="40" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 bg-white">
            </label>
        </div>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 w-full overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Unidade</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Finalidade</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Modalidade</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Ambiente</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Integração</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Prioridade</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Situação</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
            <?php if ($rotas === []): ?>
                <tr><td colspan="7" class="px-6 py-8 text-sm text-gray-500">Nenhuma rota. Sem rota, o núcleo não escolhe banco sozinho.</td></tr>
            <?php endif; ?>
            <?php foreach ($rotas as $rota): ?>
                <tr class="hover:bg-gray-50 text-sm text-gray-700">
                    <td class="px-6 py-4"><?= empty($rota['unidade_id']) ? '<span class="text-gray-600">Todas as unidades</span>' : $esc($nomesUnidade[(int) $rota['unidade_id']] ?? 'Unidade ' . (int) $rota['unidade_id']) ?></td>
                    <td class="px-6 py-4"><?= $esc($rota['finalidade']) ?></td>
                    <td class="px-6 py-4"><?= $esc($rota['modalidade']) ?></td>
                    <td class="px-6 py-4"><?= $esc($rota['ambiente']) ?></td>
                    <td class="px-6 py-4"><?= $esc($rota['integracao_nome'] ?? $rota['integracao_id']) ?></td>
                    <td class="px-6 py-4"><?= (int) $rota['prioridade'] ?></td>
                    <td class="px-6 py-4">
                        <?php $ativa = (int) ($rota['ativo'] ?? 1) === 1; ?>
                        <form method="post" action="<?= URL ?>/admin/finance/bancario/rotas/<?= (int) $rota['id'] ?>/ativo" class="inline-flex items-center gap-2">
                            <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                            <input type="hidden" name="ativo" value="<?= $ativa ? '0' : '1' ?>">
                            <span class="<?= $ativa ? 'text-green-700' : 'text-gray-500' ?>"><?= $ativa ? 'Ativa' : 'Inativa' ?></span>
                            <button type="submit" class="text-xs underline <?= $ativa ? 'text-red-700' : 'text-sky-700' ?>"><?= $ativa ? 'Desativar' : 'Reativar' ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
