<?php
/**
 * Visão da Escola montada no Layout do Sistema (layout v2: linhas e colunas).
 * Incluído por index.php só quando MontagemDashboardService::montagemV2Ativa('admin').
 * Usa as variáveis de index.php: $widgets, $card, $alunosOnline, $alertasNovos, $aulasOnline,
 * $widgetUrl e $filtrosUrl.
 */
use App\Dominio\Escola\Services\MontagemDashboardService;

$tem = static fn (string $k): bool => in_array($k, $widgets, true);
$layoutAdmin = MontagemDashboardService::lerLayoutAdmin();
$linhasMontagem = is_array($layoutAdmin['linhas'] ?? null) ? $layoutAdmin['linhas'] : [];
$widgetsMontados = MontagemDashboardService::widgetsNoLayout($layoutAdmin);
$avisosNaMontagem = in_array('avisos', $widgetsMontados, true);
$aulasNaMontagem = in_array('aulas_online', $widgetsMontados, true);
$atalhoPartial = dirname(__DIR__, 4) . '/Painel/Admin/Views/dev/partials/dashboard-admin/widget-atalho.php';

$podeMostrarMontagem = static function (string $chave) use ($tem): bool {
    if ($chave === '') {
        return false;
    }
    if (MontagemDashboardService::ehAtalhoAdmin($chave)) {
        $item = MontagemDashboardService::itemCatalogo('admin', $chave);
        $mod = $item['modulo'] ?? null;
        if ($mod !== null && $mod !== '' && !\App\Core\LayoutHelper::isModuleEnabled((string) $mod)) {
            return false;
        }
        return true;
    }
    if ($chave === 'avisos' || $chave === 'aulas_online') {
        if ($chave === 'aulas_online' && !\App\Core\LayoutHelper::isModuleEnabled('aulas_online')) {
            return false;
        }
        return true;
    }
    return $tem($chave);
};
?>

<?php if (!$avisosNaMontagem && ($alunosOnline > 0 || (int) $alertasNovos > 0)): ?>
<?php include __DIR__ . '/_bloco_avisos.php'; ?>
<?php endif; ?>

<?php if (!$aulasNaMontagem && $aulasOnline !== []): ?>
<?php include __DIR__ . '/_bloco_aulas.php'; ?>
<?php endif; ?>

<style>
.dash-montagem-linha {
    display: grid;
    grid-template-columns: repeat(12, minmax(0, 1fr));
    gap: 1rem;
}
.dash-montagem-col-1 { grid-column: span 1; } .dash-montagem-col-2 { grid-column: span 2; }
.dash-montagem-col-3 { grid-column: span 3; } .dash-montagem-col-4 { grid-column: span 4; }
.dash-montagem-col-5 { grid-column: span 5; } .dash-montagem-col-6 { grid-column: span 6; }
.dash-montagem-col-7 { grid-column: span 7; } .dash-montagem-col-8 { grid-column: span 8; }
.dash-montagem-col-9 { grid-column: span 9; } .dash-montagem-col-10 { grid-column: span 10; }
.dash-montagem-col-11 { grid-column: span 11; } .dash-montagem-col-12 { grid-column: span 12; }
@media (max-width: 1279px) {
    .dash-montagem-linha > [class*="dash-montagem-col-"] { grid-column: 1 / -1; }
}
</style>

<div id="dash-gestao-root"
     data-widget-url="<?= htmlspecialchars($widgetUrl) ?>"
     data-filtros-url="<?= htmlspecialchars($filtrosUrl) ?>"
     data-base-url="<?= htmlspecialchars(URL) ?>">

<?php foreach ($linhasMontagem as $linha): ?>
    <?php
    $colunas = is_array($linha['colunas'] ?? null) ? $linha['colunas'] : [];
    $colunasComWidget = [];
    foreach ($colunas as $col) {
        $widgetsCol = is_array($col['widgets'] ?? null) ? $col['widgets'] : [];
        $visiveisCol = [];
        foreach ($widgetsCol as $chaveW) {
            $chaveW = (string) $chaveW;
            if ($podeMostrarMontagem($chaveW)) {
                $visiveisCol[] = $chaveW;
            }
        }
        if ($visiveisCol === []) {
            continue;
        }
        $colunasComWidget[] = [
            'span' => max(1, min(12, (int) ($col['span'] ?? 12))),
            'widgets' => $visiveisCol,
        ];
    }
    if ($colunasComWidget === []) {
        continue;
    }
    ?>
    <div class="dash-montagem-linha mb-4">
        <?php foreach ($colunasComWidget as $col): ?>
            <?php $span = (int) $col['span']; ?>
            <div class="dash-montagem-col-<?= $span ?> min-w-0 space-y-4">
                <?php foreach ($col['widgets'] as $chaveW): ?>
                    <?php if (MontagemDashboardService::ehAtalhoAdmin($chaveW)): ?>
                        <?php
                        $widget_chave = $chaveW;
                        $dashboard_preview = false;
                        $atalho_meta = MontagemDashboardService::metaAtalhoAdmin($chaveW);
                        include $atalhoPartial;
                        ?>
                    <?php elseif ($chaveW === 'avisos'): ?>
                        <?php if ($alunosOnline > 0 || (int) $alertasNovos > 0): ?>
                            <?php include __DIR__ . '/_bloco_avisos.php'; ?>
                        <?php endif; ?>
                    <?php elseif ($chaveW === 'aulas_online'): ?>
                        <?php if ($aulasOnline !== []): ?>
                            <?php include __DIR__ . '/_bloco_aulas.php'; ?>
                        <?php endif; ?>
                    <?php elseif ($chaveW === 'kpis'): ?>
                        <div data-widget="kpis"><?php include __DIR__ . '/_skeleton_cards.php'; ?></div>
                    <?php elseif ($chaveW === 'pendencias'): ?>
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900 mb-1">Para fazer</h3>
                            <p class="text-xs text-gray-500 mb-3">Diários e ocorrências: últimos 7 dias. Notas: período selecionado.</p>
                            <div data-widget="pendencias"><?php include __DIR__ . '/_skeleton_cards.php'; ?></div>
                        </div>
                    <?php elseif ($chaveW === 'desempenho'): ?>
                        <div class="space-y-4">
                            <div class="grid grid-cols-1 <?= $span >= 8 ? 'xl:grid-cols-3' : ($span >= 5 ? 'xl:grid-cols-1' : '') ?> gap-4">
                                <div id="dash-slot-disciplinas" class="<?= $card ?> min-h-[280px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
                                <div id="dash-slot-distribuicao" class="<?= $card ?> min-h-[280px]"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
                                <div id="dash-slot-situacao" class="<?= $card ?> self-start"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
                            </div>
                            <div data-widget="desempenho" class="hidden" aria-hidden="true"></div>
                        </div>
                    <?php else: ?>
                        <?php
                        $minH = in_array($chaveW, ['evolucao', 'atencao_pedagogica', 'frequencia_hoje'], true)
                            ? 'min-h-[280px]'
                            : 'min-h-[180px]';
                        ?>
                        <div data-widget="<?= htmlspecialchars($chaveW) ?>" class="<?= $card ?> <?= $minH ?>"><?php include __DIR__ . '/_skeleton_bloco.php'; ?></div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>

</div>
