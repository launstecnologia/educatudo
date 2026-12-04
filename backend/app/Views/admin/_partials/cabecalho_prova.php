<?php
$page_header_actions = '';
$btnProva = 'inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50';
$rotaProva = '/admin/provas/blocos/' . (int) $blocoId . '/gerenciar';
$rotaAdaptacoes = '/admin/inclusao/versoes' . ($blocoId ? '?bloco=' . (int) $blocoId : '');
$etapasProva = [];
if ($blocoId) {
    $etapasProva = \App\Modulos\EventosAvaliativos\Services\RetornoListaProva::trilhaParaBloco((int) $blocoId, $nomeProva);
    $etapasProva[array_key_last($etapasProva)]['url'] = $rotaProva;
}
if ($voltarAdaptacoes) {
    $etapasProva[] = ['rotulo' => $blocoId ? 'Adaptar prova' : 'Versões adaptadas', 'url' => $rotaAdaptacoes];
}
$etapasProva[] = ['rotulo' => $page_header_title];
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('', $page_header_title, $etapasProva);
?>
<div class="[&>div]:!mb-2">
    <?php include \App\Core\ViewPaths::adminPartial('page_header_list.php'); ?>
</div>
<hr class="border-0 border-t border-gray-200 my-0">
<div class="py-2.5 flex flex-wrap items-center justify-between gap-2">
    <a href="<?= htmlspecialchars(URL . ($voltarAdaptacoes ? $rotaAdaptacoes : $rotaProva)) ?>" class="<?= $btnProva ?>">
        <i class="fa-solid fa-arrow-left text-gray-500 text-xs" aria-hidden="true"></i> Voltar
    </a>
    <div class="flex flex-wrap items-center gap-2 justify-end">
        <?= $acoesProva ?>
    </div>
</div>
<hr class="border-0 border-t border-gray-200 mt-0 mb-6">
