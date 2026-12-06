<?php
$page_header_title = 'EducaConnect';
$page_header_subtitle = 'Contatos';
$page_header_icon = 'fa-solid fa-address-book';
include \App\Core\ViewPaths::adminPartial('page_header_list.php');
$ec_nav = 'contatos';
include __DIR__ . '/_nav.php';
?>
<form method="get" class="mb-4 flex gap-2">
    <input name="q" value="<?= htmlspecialchars((string) ($q ?? '')) ?>" placeholder="Nome ou telefone" class="w-full max-w-sm px-3 py-2 border border-gray-300 rounded-lg text-sm">
    <button class="px-3 py-2 bg-primary text-primary rounded-lg text-sm font-semibold">Buscar</button>
</form>
<div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-2">Nome</th><th class="px-4 py-2">Telefone</th><th class="px-4 py-2">País</th><th class="px-4 py-2">Usuário</th><th class="px-4 py-2"></th></tr></thead>
        <tbody>
        <?php foreach ($contatos ?? [] as $c): ?>
            <tr class="border-t border-gray-100">
                <td class="px-4 py-2"><?= htmlspecialchars((string) ($c['nome'] ?? '')) ?></td>
                <td class="px-4 py-2"><?= htmlspecialchars((string) $c['telefone']) ?></td>
                <td class="px-4 py-2"><?= htmlspecialchars((string) ($c['mercado'] ?? '')) ?></td>
                <td class="px-4 py-2"><?= htmlspecialchars((string) ($c['usuario_vinculado'] ?? '')) ?></td>
                <td class="px-4 py-2 text-right">
                    <?php if (!empty($ec_pode_enviar)): ?>
                        <form method="post" action="<?= URL ?>/admin/educaconnect/iniciar" class="inline">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                            <input type="hidden" name="telefone" value="<?= htmlspecialchars((string) $c['telefone']) ?>">
                            <button type="submit" class="inline-flex items-center px-3 py-1.5 bg-primary text-primary rounded-lg text-xs font-semibold hover:opacity-90">
                                Conversar
                            </button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (empty($contatos)): ?><p class="px-4 py-8 text-sm text-gray-500 text-center">Nenhum contato.</p><?php endif; ?>
</div>
