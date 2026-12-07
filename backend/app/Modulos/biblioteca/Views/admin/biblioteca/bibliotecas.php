<?php
require_once __DIR__ . '/_nav.php';
$base = defined('URL') ? URL : '';
$page_header_title = 'Bibliotecas';
$page_header_subtitle = 'Cada biblioteca tem acervo, tombo e regras próprios. Com uma só, o restante do módulo não muda.';
$page_header_icon = 'fa-solid fa-building-columns';
$page_header_actions = !empty($pode_criar)
    ? '<a href="' . biblioteca_h($base . '/admin/biblioteca/bibliotecas/nova') . '" class="btn-primary-custom px-4 py-2 rounded-lg text-sm">Nova biblioteca</a>'
    : '';
include __DIR__ . '/_cabecalho.php';
$esquemas = ['cdd' => 'CDD', 'cdd_cor' => 'CDD e cor', 'cor' => 'Somente cor', 'cdu' => 'CDU'];
?>
<div class="bg-white rounded-xl shadow-lg overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500">
            <tr>
                <th class="px-4 py-3">Nome</th>
                <th class="px-4 py-3">Unidade</th>
                <th class="px-4 py-3">Segmentos</th>
                <th class="px-4 py-3">Classificação</th>
                <th class="px-4 py-3">Próximo tombo</th>
                <th class="px-4 py-3">Situação</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($bibliotecas)): ?>
            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Nenhuma biblioteca no seu acesso.</td></tr>
        <?php else: foreach ($bibliotecas as $biblioteca):
            $chaves = \App\Modulos\Biblioteca\Services\BibliotecaSegmento::lista($biblioteca['segmentos'] ?? '[]');
            $nomes = [];
            foreach ($chaves as $chave) {
                $nomes[] = $rotulos_segmento[$chave] ?? $chave;
            }
            ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-3">
                    <a class="font-medium text-accent" href="<?= biblioteca_h($base . '/admin/biblioteca/bibliotecas/' . (int) $biblioteca['id'] . '/editar') ?>"><?= biblioteca_h($biblioteca['nome']) ?></a>
                </td>
                <td class="px-4 py-3"><?= biblioteca_h($biblioteca['unidade_nome'] ?? 'Escola') ?></td>
                <td class="px-4 py-3"><?= biblioteca_h(implode(', ', $nomes)) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h($esquemas[$biblioteca['esquema_classificacao']] ?? $biblioteca['esquema_classificacao']) ?></td>
                <td class="px-4 py-3"><?= biblioteca_h((string) ($biblioteca['tombo_prefixo'] ?? '')) ?><?= (int) ($biblioteca['tombo_proximo'] ?? 1) ?></td>
                <td class="px-4 py-3"><?= !empty($biblioteca['ativo']) ? 'Ativa' : 'Inativa' ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
