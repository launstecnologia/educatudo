<?php
$aba = 'vinculos';
$titulo_pagina = 'Vínculos dos responsáveis';
$subtitulo_pagina = 'Contas do App Educa vinculadas a responsáveis desta escola.';
include __DIR__ . '/_menu.php';
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$vinculos = $vinculos ?? [];
$rotulos = ['ativo' => 'Ativo', 'pendente' => 'Pendente', 'revogado' => 'Revogado', 'bloqueado' => 'Bloqueado'];
$cores = ['ativo' => 'bg-green-100 text-green-800', 'pendente' => 'bg-amber-100 text-amber-800', 'revogado' => 'bg-gray-100 text-gray-700', 'bloqueado' => 'bg-red-100 text-red-800'];
$origens = ['convite' => 'Convite', 'codigo_escola' => 'Código da escola', 'admin' => 'Escola (admin)'];
$data = static fn ($v): string => $v ? date('d/m/Y H:i', strtotime((string) $v)) : '—';
?>
<?php if (!empty($tabelas_prontas)): ?>
<div class="bg-white rounded-xl shadow-lg p-6 w-full">
    <?php if ($vinculos === []): ?>
        <p class="text-sm text-gray-500">Nenhum responsável vinculou a conta do aplicativo ainda.</p>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead><tr class="text-left text-gray-500 border-b">
                <th class="py-2 pr-4">Responsável (portal)</th><th class="py-2 pr-4">Conta do app</th><th class="py-2 pr-4">Origem</th>
                <th class="py-2 pr-4">Status</th><th class="py-2 pr-4">Vinculado em</th><th class="py-2 pr-4">Último acesso</th><th class="py-2 text-right">Ações</th>
            </tr></thead>
            <tbody>
            <?php foreach ($vinculos as $v): $st = (string) $v['status']; $url = $e($base_url) . '/vinculos/' . (int) $v['id']; ?>
                <tr class="border-b last:border-0">
                    <td class="py-2 pr-4 text-gray-900"><?= $e($v['responsavel_nome'] ?? '—') ?></td>
                    <td class="py-2 pr-4 text-gray-600"><?= $e($v['conta_nome'] ?? '') ?><br><span class="text-xs"><?= $e($v['conta_email'] ?? '') ?></span></td>
                    <td class="py-2 pr-4 text-gray-600"><?= $e($origens[(string) $v['origem']] ?? $v['origem']) ?></td>
                    <td class="py-2 pr-4"><span class="px-2 py-1 rounded-full text-xs font-semibold <?= $e($cores[$st] ?? 'bg-gray-100 text-gray-700') ?>"><?= $e($rotulos[$st] ?? $st) ?></span></td>
                    <td class="py-2 pr-4 text-gray-600"><?= $e($data($v['vinculado_em'] ?? null)) ?></td>
                    <td class="py-2 pr-4 text-gray-600"><?= $e($data($v['ultimo_acesso_em'] ?? null)) ?></td>
                    <td class="py-2 text-right whitespace-nowrap">
                        <?php if ($st === 'ativo' || $st === 'pendente'): ?>
                            <form method="POST" action="<?= $url ?>/revogar" class="inline">
                                <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
                                <button type="submit" class="text-gray-700 hover:underline mr-3" onclick="return confirm('Remover o acesso deste responsável ao app? Ele poderá vincular de novo.');">Revogar</button>
                            </form>
                            <form method="POST" action="<?= $url ?>/bloquear" class="inline">
                                <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
                                <button type="submit" class="text-red-700 hover:underline" onclick="return confirm('Bloquear? Ele não conseguirá vincular de novo até você desbloquear.');">Bloquear</button>
                            </form>
                        <?php elseif ($st === 'bloqueado'): ?>
                            <form method="POST" action="<?= $url ?>/desbloquear" class="inline">
                                <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
                                <button type="submit" class="text-gray-700 hover:underline">Desbloquear</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>
