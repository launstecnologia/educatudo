<?php
if (!class_exists('AdminPermissionMatrix')) {
}

$hub_title = 'Z-Configuração';
$hub_subtitle = 'Parâmetros da instituição e aparência do sistema.';
$hub_cards = [];

$permsHub = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser(
    \App\Core\Database::getInstance(),
    $user ?? []
);
$podeHub = static function (string $chave) use ($permsHub): bool {
    return !empty($permsHub[$chave]['visualizar']);
};

if ($podeHub('educa_site') && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('educa_site'))) {
    $hub_cards[] = [
        'href' => URL . '/admin/educa-site',
        'title' => 'EducaSites',
        'description' => 'Site institucional da escola, páginas e publicação.',
        'icon' => 'fa-solid fa-globe',
    ];
}

if ($podeHub('documentos_institucionais') && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('documentos_institucionais'))) {
    $hub_cards[] = [
        'href' => URL . '/admin/documentos-institucionais',
        'title' => 'Documentos Institucionais',
        'description' => 'Regimento, PPP e demais documentos oficiais da escola.',
        'icon' => 'fa-solid fa-file-shield',
    ];
}

if ($podeHub('unidades')) {
    $hub_cards[] = [
        'href' => URL . '/admin/unidades',
        'title' => 'Instituição',
        'description' => 'Unidades, dados da escola e estrutura institucional.',
        'icon' => 'fa-solid fa-building',
    ];
}

if ($podeHub('slider_dashboard')) {
    $hub_cards[] = [
        'href' => URL . '/admin/settings#slider-dashboard',
        'title' => 'Slider Dashboard',
        'description' => 'Banners e imagens do slider na área do aluno.',
        'icon' => 'fa-solid fa-images',
    ];
}

if (($user['perfil_admin'] ?? '') === 'dev') {
    $hub_cards[] = [
        'href' => URL . '/admin/dev/aparencia',
        'title' => 'Layout do Sistema',
        'description' => 'Identidade visual, PWA, portais e montagem dos dashboards.',
        'icon' => 'fa-solid fa-paintbrush',
    ];
}

include \App\Core\ViewPaths::adminPartial('hub_modulos.php');
