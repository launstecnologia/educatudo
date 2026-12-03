<?php
$produto = $produto ?? [];
$esgotado = !empty($produto['controla_estoque']) && (int) ($produto['disponivel'] ?? 0) <= 0;
$preview = !empty($preview_somente_leitura);
$perfilPreview = (string) ($preview_perfil_chave ?? 'aluno');
$baseUrl = rtrim((string) (defined('URL') ? URL : ''), '/');
$voltarHref = $preview
    ? $baseUrl . '/admin/educashop/vitrine?perfil=' . rawurlencode($perfilPreview)
    : $baseUrl . '/educashop';
$imagem = (string) ($produto['imagem_src'] ?? $produto['imagem_url'] ?? '');
?>
<div class="w-full max-w-4xl space-y-6">
    <a href="<?= htmlspecialchars($voltarHref) ?>" class="text-sm text-gray-600 hover:text-gray-900">← Voltar à loja</a>
    <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-sm grid grid-cols-1 md:grid-cols-2">
        <div class="aspect-square bg-gray-100">
            <?php if ($imagem !== ''): ?>
            <img src="<?= htmlspecialchars($imagem) ?>" alt="" class="w-full h-full object-cover">
            <?php endif; ?>
        </div>
        <div class="p-6 flex flex-col">
            <h1 class="text-2xl font-bold text-gray-900"><?= htmlspecialchars((string) $produto['nome']) ?></h1>
            <p class="text-sm text-gray-500 mt-1"><?= htmlspecialchars((string) ($produto['tipo'] ?? '')) ?></p>
            <p class="text-2xl font-bold text-accent mt-4"><?= htmlspecialchars((string) $produto['preco_display']) ?></p>
            <?php if (!empty($produto['descricao_curta'])): ?>
            <p class="text-gray-600 mt-3"><?= htmlspecialchars((string) $produto['descricao_curta']) ?></p>
            <?php endif; ?>
            <?php if (!empty($produto['descricao'])): ?>
            <div class="text-sm text-gray-600 mt-3 whitespace-pre-line"><?= htmlspecialchars((string) $produto['descricao']) ?></div>
            <?php endif; ?>

            <?php if ($esgotado): ?>
            <p class="mt-6 text-red-600 font-medium">Produto esgotado</p>
            <?php elseif ($preview): ?>
            <div class="mt-6 space-y-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Quantidade</label>
                    <input type="number" min="1" value="1" disabled class="w-28 px-3 py-2 border border-gray-300 rounded-lg bg-gray-50 text-gray-500">
                </div>
                <button type="button" disabled class="w-full sm:w-auto px-5 py-2.5 rounded-lg bg-gray-300 text-gray-600 font-semibold cursor-not-allowed">
                    Adicionar ao carrinho
                </button>
                <p class="text-xs text-gray-500">Pré-visualização — compra desabilitada.</p>
            </div>
            <?php else: ?>
            <form method="POST" action="<?= $baseUrl ?>/educashop/carrinho/adicionar" class="mt-6 space-y-3">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                <input type="hidden" name="produto_id" value="<?= (int) $produto['id'] ?>">
                <input type="hidden" name="voltar_produto" value="1">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Quantidade</label>
                    <input type="number" name="quantidade" min="1" value="1" class="w-28 px-3 py-2 border border-gray-300 rounded-lg">
                </div>
                <button type="submit" class="w-full sm:w-auto px-5 py-2.5 rounded-lg bg-primary text-white font-semibold">Adicionar ao carrinho</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>
