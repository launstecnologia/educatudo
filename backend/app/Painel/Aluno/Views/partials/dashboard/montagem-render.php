<?php
/**
 * Renderiza a montagem do dashboard do aluno.
 * Layout v2: linhas/colunas com span 1–12 (CSS próprio — não depende do purge do Tailwind).
 */
use App\Dominio\Escola\Services\MontagemDashboardService;

$layoutAluno = $montagem_layout ?? null;
if (!is_array($layoutAluno)) {
    $layoutAluno = MontagemDashboardService::lerLayoutAluno();
}

static $montagemCssEmitido = false;
if (!$montagemCssEmitido):
    $montagemCssEmitido = true;
?>
<style>
/* Container query: respeita a largura real (celular, prévia no admin, desktop). */
.montagem-dash-root {
    container-type: inline-size;
    container-name: montagem-dash;
    width: 100%;
}
.montagem-linha-dash {
    display: grid;
    grid-template-columns: repeat(12, minmax(0, 1fr));
    gap: 0.625rem;
    margin-bottom: 0.75rem;
}
.montagem-col {
    min-width: 0;
    display: flex;
    flex-direction: column;
    align-self: stretch;
}
.montagem-col > *:only-child {
    flex: 1 1 auto;
    height: 100%;
    min-height: 100%;
}
/* Mobile / prévia: cards pequenos em 2 por linha; faixas (>=7) em largura total. */
.montagem-col-1,
.montagem-col-2,
.montagem-col-3,
.montagem-col-4,
.montagem-col-5,
.montagem-col-6 { grid-column: span 6; }
.montagem-col-7,
.montagem-col-8,
.montagem-col-9,
.montagem-col-10,
.montagem-col-11,
.montagem-col-12 { grid-column: span 12; }
@container montagem-dash (min-width: 640px) {
    .montagem-linha-dash { gap: 1rem; margin-bottom: 1.25rem; }
}
@container montagem-dash (min-width: 900px) {
    .montagem-linha-dash {
        gap: 1.5rem;
        margin-bottom: 2rem;
    }
    .montagem-col-1 { grid-column: span 1; }
    .montagem-col-2 { grid-column: span 2; }
    .montagem-col-3 { grid-column: span 3; }
    .montagem-col-4 { grid-column: span 4; }
    .montagem-col-5 { grid-column: span 5; }
    .montagem-col-6 { grid-column: span 6; }
    .montagem-col-7 { grid-column: span 7; }
    .montagem-col-8 { grid-column: span 8; }
    .montagem-col-9 { grid-column: span 9; }
    .montagem-col-10 { grid-column: span 10; }
    .montagem-col-11 { grid-column: span 11; }
    .montagem-col-12 { grid-column: span 12; }
}
</style>
<?php
endif;

echo '<div class="montagem-dash-root">';
foreach ($layoutAluno['linhas'] ?? [] as $linha) {
    $colunas = $linha['colunas'] ?? [];
    if (!is_array($colunas) || $colunas === []) {
        continue;
    }

    $temWidget = false;
    foreach ($colunas as $col) {
        foreach ($col['widgets'] ?? [] as $chaveW) {
            $chaveW = (string) $chaveW;
            if ($chaveW !== '' && MontagemDashboardService::moduloDisponivel($chaveW)) {
                $temWidget = true;
                break 2;
            }
        }
    }
    if (!$temWidget) {
        continue;
    }

    echo '<div class="montagem-linha-dash">';
    foreach ($colunas as $col) {
        $span = (int) ($col['span'] ?? 12);
        if ($span < 1) {
            $span = 1;
        }
        if ($span > 12) {
            $span = 12;
        }
        $widgets = $col['widgets'] ?? [];
        if (!is_array($widgets)) {
            $widgets = [];
        }
        $widgetsOk = [];
        foreach ($widgets as $chaveW) {
            $chaveW = (string) $chaveW;
            if ($chaveW !== '' && MontagemDashboardService::moduloDisponivel($chaveW)) {
                $widgetsOk[] = $chaveW;
            }
        }

        echo '<div class="montagem-col montagem-col-' . $span . ' space-y-4">';
        foreach ($widgetsOk as $widget_chave) {
            include __DIR__ . '/incluir-widget.php';
        }
        if ($widgetsOk === [] && !empty($dashboard_preview)) {
            echo '<div class="h-full min-h-[4rem] rounded-xl border-2 border-dashed border-gray-200 bg-white/40"></div>';
        }
        echo '</div>';
    }
    echo '</div>';
}
echo '</div>';
