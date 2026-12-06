<?php
$em_subtitulo = 'Comunicados em massa com aprovação, agendamento e descadastro. Respeitam supressões e consentimento.';
$em_icone = 'fa-solid fa-envelope-open-text';
$em_acoes = $pode_cadastrar
    ? '<a href="' . URL . '/admin/educamail/campanhas/nova" class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm"><i class="fa-solid fa-plus mr-2"></i>Nova campanha</a>'
    : '';
include dirname(__DIR__) . '/_cabecalho.php';
$em_rota = '/admin/educamail/campanhas';
?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Campanha</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Situação</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Agendada para</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Público</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Enfileirados</th>
                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
            </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
            <?php if (!$campanhas): ?>
                <tr><td colspan="6" class="px-6 py-12 text-center text-gray-500">
                    <i class="fa-solid fa-envelope-open-text text-4xl text-gray-300 mb-4" aria-hidden="true"></i>
                    <p>Nenhuma campanha criada</p>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($campanhas as $c): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 text-sm font-medium text-gray-900"><?= educamail_e($c['nome']) ?><p class="text-xs text-gray-500 font-normal">Criada em <?= educamail_data($c['criado_em']) ?></p></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm"><?= educamail_badge_campanha($c['estado']) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_data($c['agendada_para']) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= (int) $c['total_destinatarios'] ?: '—' ?><?= (int) $c['total_ignorados'] ? ' <span class="text-xs text-gray-500">(' . (int) $c['total_ignorados'] . ' excluídos)</span>' : '' ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= (int) $c['total_enfileirados'] ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-right">
                        <a href="<?= URL ?>/admin/educamail/campanhas/<?= (int) $c['id'] ?>" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-sm font-medium hover:bg-blue-100">Detalhes</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php include dirname(__DIR__) . '/_paginacao.php'; ?>
</div>
