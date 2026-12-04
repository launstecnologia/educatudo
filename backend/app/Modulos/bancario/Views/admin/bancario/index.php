<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$integracoes = $integracoes ?? [];
$csrf_token = $csrf_token ?? '';
$ativo = 'integracoes';
$badges = [
    'rascunho' => 'bg-gray-100 text-gray-700',
    'validando' => 'bg-amber-100 text-amber-800',
    'ativo' => 'bg-green-100 text-green-800',
    'erro' => 'bg-red-100 text-red-800',
    'suspenso' => 'bg-gray-100 text-gray-600',
];
include __DIR__ . '/_topo.php';
?>
<div class="w-full space-y-6 mt-6">
    <?php if (empty($cofre_pronto)): ?>
    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Defina <span class="font-mono">BANCARIO_ENCRYPTION_KEY</span> no ambiente antes de gravar credenciais. A chave não fica no código.
    </div>
    <?php endif; ?>

    <div class="flex justify-end">
        <a href="<?= URL ?>/admin/finance/bancario/nova" class="btn-primary-custom inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold">
            <i class="fa-solid fa-plus mr-2"></i> Nova integração
        </a>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 w-full">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Integração</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ambiente</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Conta</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                <?php if ($integracoes === []): ?>
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-sm text-gray-500">Nenhuma instituição configurada. A escola ainda não escolheu o banco de recebimento.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($integracoes as $linha): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 text-sm text-gray-900">
                            <div class="font-medium"><?= $esc($linha['nome']) ?></div>
                            <div class="text-gray-500"><?= $esc($linha['provedor_nome']) ?></div>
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
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <p class="text-xs text-gray-500">O teste não emite boleto, Pix nem cobrança. No Banco do Brasil, o sandbox só pede o token. Homologação, produção e Asaas ainda não abrem HTTP.</p>
</div>
