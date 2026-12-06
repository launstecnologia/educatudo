<?php
$em_subtitulo = 'Textos dos e-mails automáticos. A escola pode criar versões próprias; o padrão da plataforma fica sempre disponível.';
include dirname(__DIR__) . '/_cabecalho.php';
?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Modelo</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Módulo</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Versão em uso</th>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assunto</th>
                <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
            </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
            <?php foreach ($modelos as $m): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 text-sm font-medium text-gray-900"><?= educamail_e($m['rotulo']) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700"><?= educamail_e($m['modulo']) ?></td>
                    <td class="px-6 py-4 text-sm"><?= educamail_badge($m['origem'] === 'escola' ? 'info' : 'neutro', 'v' . (int) $m['versao'] . ($m['origem'] === 'escola' ? ' (escola)' : ' (padrão)')) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700"><?= educamail_e($m['assunto']) ?></td>
                    <td class="px-6 py-4 text-right">
                        <a href="<?= URL ?>/admin/educamail/modelos/editar?chave=<?= rawurlencode($m['chave']) ?>" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-sm font-medium hover:bg-blue-100">Abrir</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
