<?php
/**
 * Cabeçalho comum: título (page_header_list), flash e abas do módulo.
 * Variáveis: $page_title, $em_subtitulo, $em_acoes (HTML), $em_icone, $em_aba, $em_pode, $em_flash
 */
include __DIR__ . '/_ui.php';

$page_header_title = (string) ($page_title ?? 'EducaMail');
$page_header_subtitle = (string) ($em_subtitulo ?? '');
$page_header_actions = (string) ($em_acoes ?? '');
$page_header_icon = (string) ($em_icone ?? 'fa-solid fa-envelope');
include \App\Core\ViewPaths::adminPartial('page_header_list.php');

$flash_status = (string) ($em_flash['status'] ?? '');
$flash_message = (string) ($em_flash['mensagem'] ?? '');
include \App\Core\ViewPaths::adminPartial('flash_message.php');

$emAbas = [
    'configuracao' => ['/admin/educamail', 'Configuração', 'configurar'],
    'modelos' => ['/admin/educamail/modelos', 'Modelos', 'modelos'],
    'historico' => ['/admin/educamail/historico', 'Histórico', 'consultar'],
    'supressoes' => ['/admin/educamail/supressoes', 'Supressões', 'supressoes'],
    'campanhas' => ['/admin/educamail/campanhas', 'Campanhas', 'campanhas'],
    'auditoria' => ['/admin/educamail/auditoria', 'Auditoria', 'consultar'],
];
?>
<nav class="mb-6 flex flex-wrap gap-2" aria-label="EducaMail">
    <?php foreach ($emAbas as $chave => [$caminho, $rotulo, $permissao]): ?>
        <?php if (empty($em_pode[$permissao])) { continue; } ?>
        <a href="<?= URL . $caminho ?>"
           <?= ($em_aba ?? '') === $chave ? 'aria-current="page"' : '' ?>
           class="px-3 py-1.5 rounded-lg text-sm font-medium <?= ($em_aba ?? '') === $chave ? 'bg-primary text-primary' : 'bg-white border border-gray-200 text-gray-700 hover:bg-gray-50' ?>">
            <?= educamail_e($rotulo) ?>
        </a>
    <?php endforeach; ?>
</nav>
