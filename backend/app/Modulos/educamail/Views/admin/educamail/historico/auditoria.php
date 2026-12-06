<?php
$em_subtitulo = 'Quem alterou configuração, remetentes, modelos, supressões e campanhas.';
include dirname(__DIR__) . '/_cabecalho.php';
$em_rota = '/admin/educamail/auditoria';
?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quando</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Usuário</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ação</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Detalhe</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">IP</th>
            </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
            <?php if (!$registros): ?>
                <tr><td colspan="5" class="px-6 py-12 text-center text-gray-500">Nenhum registro de auditoria.</td></tr>
            <?php endif; ?>
            <?php foreach ($registros as $r): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_data($r['criado_em']) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= educamail_e($r['usuario'] ?? ($r['acao'] === 'descadastro' ? 'Destinatário (link)' : 'Sistema')) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_e(str_replace('_', ' ', $r['acao'])) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700 break-words max-w-md"><?= educamail_e($r['detalhe']) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?= educamail_e($r['ip'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php include dirname(__DIR__) . '/_paginacao.php'; ?>
</div>
