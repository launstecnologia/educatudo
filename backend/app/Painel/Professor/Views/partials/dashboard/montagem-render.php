<?php
/**
 * Renderiza a montagem do dashboard do professor (linhas/colunas).
 */
use App\Dominio\Escola\Services\MontagemDashboardService;

$layoutProfessor = null;
if (isset($montagem_layout_professor) && is_array($montagem_layout_professor)) {
    $layoutProfessor = $montagem_layout_professor;
} elseif (isset($montagem_layout) && is_array($montagem_layout) && isset($montagem_layout['linhas'])) {
    // Só reutiliza $montagem_layout se for da própria tela do professor (evita misturar com aluno).
    $layoutProfessor = $montagem_layout;
}
if (!is_array($layoutProfessor)) {
    $layoutProfessor = MontagemDashboardService::lerLayoutProfessor();
}

static $montagemCssProfEmitido = false;
if (!$montagemCssProfEmitido):
    $montagemCssProfEmitido = true;
?>
<style>
.montagem-dash-root-prof {
    container-type: inline-size;
    container-name: montagem-dash-prof;
    width: 100%;
}
.montagem-linha-dash-prof {
    display: grid;
    grid-template-columns: repeat(12, minmax(0, 1fr));
    gap: 0.625rem;
    margin-bottom: 0.75rem;
}
.montagem-col-prof {
    min-width: 0;
    display: flex;
    flex-direction: column;
    align-self: stretch;
    gap: 1rem;
}
.montagem-col-prof > *:only-child {
    flex: 1 1 auto;
    height: 100%;
    min-height: 100%;
}
.montagem-col-prof-1,
.montagem-col-prof-2,
.montagem-col-prof-3,
.montagem-col-prof-4,
.montagem-col-prof-5,
.montagem-col-prof-6 { grid-column: span 6; }
.montagem-col-prof-7,
.montagem-col-prof-8,
.montagem-col-prof-9,
.montagem-col-prof-10,
.montagem-col-prof-11,
.montagem-col-prof-12 { grid-column: span 12; }
@container montagem-dash-prof (min-width: 900px) {
    .montagem-linha-dash-prof {
        gap: 1.5rem;
        margin-bottom: 2rem;
    }
    .montagem-col-prof-1 { grid-column: span 1; }
    .montagem-col-prof-2 { grid-column: span 2; }
    .montagem-col-prof-3 { grid-column: span 3; }
    .montagem-col-prof-4 { grid-column: span 4; }
    .montagem-col-prof-5 { grid-column: span 5; }
    .montagem-col-prof-6 { grid-column: span 6; }
    .montagem-col-prof-7 { grid-column: span 7; }
    .montagem-col-prof-8 { grid-column: span 8; }
    .montagem-col-prof-9 { grid-column: span 9; }
    .montagem-col-prof-10 { grid-column: span 10; }
    .montagem-col-prof-11 { grid-column: span 11; }
    .montagem-col-prof-12 { grid-column: span 12; }
}
</style>
<?php
endif;

echo '<div class="montagem-dash-root-prof">';
foreach ($layoutProfessor['linhas'] ?? [] as $linha) {
    $colunas = $linha['colunas'] ?? [];
    if (!is_array($colunas) || $colunas === []) {
        continue;
    }

    $temWidget = false;
    foreach ($colunas as $col) {
        foreach ($col['widgets'] ?? [] as $chaveW) {
            if ((string) $chaveW !== '') {
                $temWidget = true;
                break 2;
            }
        }
    }
    if (!$temWidget) {
        continue;
    }

    echo '<div class="montagem-linha-dash-prof">';
    foreach ($colunas as $col) {
        $span = max(1, min(12, (int) ($col['span'] ?? 12)));
        $widgets = is_array($col['widgets'] ?? null) ? $col['widgets'] : [];
        echo '<div class="montagem-col-prof montagem-col-prof-' . $span . '">';
        foreach ($widgets as $widget_chave) {
            $widget_chave = (string) $widget_chave;
            if ($widget_chave === '') {
                continue;
            }
            include __DIR__ . '/incluir-widget.php';
        }
        if ($widgets === [] && !empty($dashboard_preview)) {
            echo '<div class="h-full min-h-[4rem] rounded-xl border-2 border-dashed border-gray-200 bg-white/40"></div>';
        }
        echo '</div>';
    }
    echo '</div>';
}
echo '</div>';
