<?php
$ativo = $ativo ?? 'visao';
$abas = [
    'visao' => ['label' => 'Visão geral', 'url' => '/admin/finance/cnab'],
    'carteiras' => ['label' => 'Carteiras', 'url' => '/admin/finance/cnab/carteiras'],
    'titulos' => ['label' => 'Títulos', 'url' => '/admin/finance/cnab/titulos'],
    'remessas' => ['label' => 'Remessas', 'url' => '/admin/finance/cnab/remessas'],
    'retornos' => ['label' => 'Retornos', 'url' => '/admin/finance/cnab/retornos'],
    'inconsistencias' => ['label' => 'Inconsistências', 'url' => '/admin/finance/cnab/inconsistencias'],
    'homologacao' => ['label' => 'Homologação', 'url' => '/admin/finance/cnab/homologacao'],
];
?>
<div class="mb-6">
    <div class="flex justify-between items-start gap-4">
        <div>
            <h2 class="text-2xl font-bold text-gray-900 mb-1"><?= htmlspecialchars((string) ($page_title ?? 'Remessa e Retorno'), ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="text-gray-600 text-sm">Banco do Brasil · CNAB 240 · exportação manual no canal autorizado</p>
        </div>
        <a href="<?= URL ?>/admin/financeiro-escolar" class="text-gray-600 hover:text-gray-900 text-sm whitespace-nowrap">← Financeiro</a>
    </div>
    <nav class="mt-4 flex flex-wrap gap-2 border-b border-gray-200 pb-px" aria-label="Seções CNAB">
        <?php foreach ($abas as $chave => $aba): ?>
            <?php $on = $ativo === $chave; ?>
            <a href="<?= URL . $aba['url'] ?>"
               class="px-3 py-2 text-sm rounded-t-lg <?= $on ? 'bg-white border border-b-white border-gray-200 text-gray-900 font-semibold -mb-px' : 'text-gray-600 hover:text-gray-900' ?>">
                <?= htmlspecialchars($aba['label'], ENT_QUOTES, 'UTF-8') ?>
            </a>
        <?php endforeach; ?>
    </nav>
</div>
<?php
// Mensagens do controlador (sucesso/erro). Sem isto, erros como "endereço incompleto" sumiam.
if (is_array($flash ?? null) && !empty($flash['message'])) {
    $flash_status = ($flash['type'] ?? '') === 'success' ? 'success' : 'error';
    $flash_message = (string) $flash['message'];
    include \App\Core\ViewPaths::adminPartial('flash_message.php');
}
