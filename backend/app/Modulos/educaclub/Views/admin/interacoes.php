<?php
include __DIR__ . '/../compartilhado/data_pt.php';
$publicacao = $publicacao ?? [];
$painel = $painel ?? ['viram' => [], 'reacoes' => [], 'comentarios' => []];
$titulo = (string) ($publicacao['titulo'] ?: mb_strimwidth((string) ($publicacao['texto'] ?? ''), 0, 80, '…'));
$quando = educaclubDataPt((string) ($publicacao['publicada_em'] ?: ($publicacao['created_at'] ?? '')));
$page_header_title = $titulo !== '' ? $titulo : 'Publicação';
$page_header_subtitle = trim((string) ($publicacao['autor_nome'] ?? 'Escola') . ' · ' . $quando);
$page_header_icon = 'fa-solid fa-chart-simple';
$page_header_actions = '<a href="' . URL . '/admin/educaclub" class="text-sm text-gray-600">← Voltar</a>';
include \App\Core\ViewPaths::adminPartial('page_header_list.php');
$iconesTipo = [
    'Curtiu' => 'fa-heart text-rose-500',
    'Amei' => 'fa-hand-holding-heart text-pink-500',
    'Parabéns' => 'fa-trophy text-amber-500',
    'Incrível' => 'fa-star text-violet-500',
];
$blocos = [
    ['titulo' => 'Quem viu', 'icone' => 'fa-eye text-slate-500', 'vazio' => 'Ninguém viu ainda.', 'itens' => $painel['viram']],
    ['titulo' => 'Quem curtiu', 'icone' => 'fa-heart text-rose-500', 'vazio' => 'Ninguém curtiu ainda.', 'itens' => $painel['reacoes']],
    ['titulo' => 'Comentários', 'icone' => 'fa-comment text-sky-600', 'vazio' => 'Ninguém comentou ainda.', 'itens' => $painel['comentarios']],
];
?>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <?php foreach ($blocos as $bloco): ?>
        <div class="bg-white rounded-xl border border-gray-200 px-5 py-4">
            <p class="text-sm text-gray-500"><i class="fa-solid <?= htmlspecialchars($bloco['icone']) ?> mr-1.5" aria-hidden="true"></i><?= htmlspecialchars($bloco['titulo']) ?></p>
            <p class="text-2xl font-bold text-gray-900"><?= count($bloco['itens']) ?></p>
        </div>
    <?php endforeach; ?>
</div>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <?php foreach ($blocos as $bloco): ?>
        <section class="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <h3 class="px-5 py-4 border-b border-gray-100 font-semibold text-gray-900"><i class="fa-solid <?= htmlspecialchars($bloco['icone']) ?> mr-2" aria-hidden="true"></i><?= htmlspecialchars($bloco['titulo']) ?></h3>
            <?php if ($bloco['itens'] === []): ?>
                <p class="px-5 py-8 text-sm text-gray-500"><?= htmlspecialchars($bloco['vazio']) ?></p>
            <?php endif; ?>
            <ul>
                <?php foreach ($bloco['itens'] as $linha): ?>
                    <li class="px-5 py-3 border-t border-gray-100">
                        <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars((string) $linha['nome']) ?></p>
                        <?php if (!empty($linha['tipo'])): ?>
                            <p class="text-sm text-gray-700">
                                <i class="fa-solid <?= htmlspecialchars($iconesTipo[$linha['tipo']] ?? 'fa-heart text-rose-500') ?> mr-1" aria-hidden="true"></i>
                                <?= htmlspecialchars((string) $linha['tipo']) ?>
                            </p>
                        <?php endif; ?>
                        <?php if (!empty($linha['texto'])): ?>
                            <p class="text-sm text-gray-700 mt-1"><?= htmlspecialchars((string) $linha['texto']) ?></p>
                        <?php endif; ?>
                        <p class="text-xs text-gray-500 mt-1">
                            <?= htmlspecialchars(educaclubDataPt((string) ($linha['quando'] ?? ''))) ?>
                            <?php if (!empty($linha['status']) && $linha['status'] !== 'Publicado'): ?>
                                · <?= htmlspecialchars((string) $linha['status']) ?>
                            <?php endif; ?>
                        </p>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
</div>
