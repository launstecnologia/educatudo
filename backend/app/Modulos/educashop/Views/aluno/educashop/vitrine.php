<?php
$produtos = $produtos ?? [];
$carrinho = $carrinho ?? ['quantidade_itens' => 0];
$config = $config ?? [];
$lojaAtiva = !empty($config['ativa']);
$preview = !empty($preview_somente_leitura);
$perfilPreview = (string) ($preview_perfil_chave ?? 'aluno');
$baseUrl = rtrim((string) (defined('URL') ? URL : ''), '/');
$produtoHref = static function (int $id) use ($preview, $perfilPreview, $baseUrl): string {
    if ($preview) {
        return $baseUrl . '/admin/educashop/vitrine/produto/' . $id . '?perfil=' . rawurlencode($perfilPreview);
    }
    return $baseUrl . '/educashop/produto/' . $id;
};
?>
<div class="w-full space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-900"><?= htmlspecialchars((string) ($config['nome_loja'] ?? 'EducaShop')) ?></h1>
            <p class="text-gray-600 mt-1">Produtos e serviços da sua escola.</p>
        </div>
        <div class="flex gap-3">
            <?php if ($preview): ?>
            <span class="text-sm font-medium text-gray-400 cursor-not-allowed" title="Desabilitado na pré-visualização">Meus pedidos</span>
            <span class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-gray-300 text-gray-600 text-sm font-semibold cursor-not-allowed" title="Desabilitado na pré-visualização">
                Carrinho (0)
            </span>
            <?php else: ?>
            <a href="<?= $baseUrl ?>/educashop/pedidos" class="text-sm font-medium text-gray-600 hover:text-gray-900">Meus pedidos</a>
            <a href="<?= $baseUrl ?>/educashop/carrinho" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-primary text-white text-sm font-semibold">
                Carrinho (<?= (int) ($carrinho['quantidade_itens'] ?? 0) ?>)
            </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$lojaAtiva): ?>
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-amber-900 text-sm">A loja está temporariamente fechada para novas compras.</div>
    <?php endif; ?>

    <?php if (empty($produtos)): ?>
    <div class="bg-white rounded-xl border border-gray-200 p-10 text-center text-gray-500">Nenhum produto publicado.</div>
    <?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-5">
        <?php foreach ($produtos as $p): ?>
        <article class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-sm flex flex-col">
            <div class="aspect-[16/10] bg-gray-100">
                <?php if (!empty($p['imagem_src']) || !empty($p['imagem_url'])): ?>
                <img src="<?= htmlspecialchars((string) ($p['imagem_src'] ?: $p['imagem_url'])) ?>" alt="" class="w-full h-full object-cover">
                <?php else: ?>
                <div class="w-full h-full flex items-center justify-center text-gray-400 text-sm"><?= htmlspecialchars((string) $p['tipo']) ?></div>
                <?php endif; ?>
            </div>
            <div class="p-4 flex-1 flex flex-col">
                <h2 class="font-semibold text-gray-900"><?= htmlspecialchars((string) $p['nome']) ?></h2>
                <p class="text-sm text-gray-500 mt-1 line-clamp-2"><?= htmlspecialchars((string) ($p['descricao_curta'] ?? '')) ?></p>
                <p class="text-lg font-bold text-accent mt-3"><?= htmlspecialchars((string) $p['preco_display']) ?></p>
                <?php if (!empty($p['esgotado'])): ?>
                <p class="text-xs text-red-600 mt-1">Esgotado</p>
                <?php elseif (!empty($p['controla_estoque'])): ?>
                <p class="text-xs text-gray-500 mt-1"><?= (int) $p['disponivel'] ?> disponíveis</p>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($produtoHref((int) $p['id'])) ?>" class="mt-auto pt-4 inline-flex text-sm font-semibold text-accent hover:underline">Ver detalhes</a>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
