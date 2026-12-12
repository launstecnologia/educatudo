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

if ($podeHub('resultados_finais') && (!class_exists('LayoutHelper', false) || \App\Core\LayoutHelper::isModuleEnabled('resultados_finais'))) {
    $hub_cards[] = [
        'href' => URL . '/admin/resultados-finais/layouts',
        'title' => 'Layouts',
        'description' => 'Modelos dos documentos do fechamento.',
        'icon' => 'fa-solid fa-table-columns',
    ];
}

$mostraZerarPopularEduca = false;
try {
    $pdoHubEduca = \App\Core\Database::getInstance()->getPdo();
    if ($pdoHubEduca instanceof \PDO) {
        $mostraZerarPopularEduca = \App\Painel\Master\Services\LimparDadosEscolaEducaService::conexaoAtualPermitida($pdoHubEduca);
    }
} catch (\Throwable $e) {
    $mostraZerarPopularEduca = false;
}
if ($mostraZerarPopularEduca) {
    $hub_cards[] = [
        'href' => URL . '/admin/z-configuracao/zerar-popular',
        'title' => 'Zerar e popular EM 2025',
        'description' => 'Esvazia os cadastros desta escola e carrega a base de teste do Ensino Médio 2025.',
        'icon' => 'fa-solid fa-rotate-left',
    ];
}

if (\App\Modulos\Fechamento\Services\FechamentoService::escolaPermiteReinicioHomologacao()) {
    $hub_cards[] = [
        'href' => URL . '/admin/z-configuracao/reiniciar-homologacoes',
        'title' => 'Reiniciar homologações',
        'description' => 'Reabre os períodos homologados para homologar de novo nesta escola de teste.',
        'icon' => 'fa-solid fa-rotate',
    ];
}

include \App\Core\ViewPaths::adminPartial('hub_modulos.php');
