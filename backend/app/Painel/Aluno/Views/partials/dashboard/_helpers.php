<?php
/**
 * Helpers compartilhados dos widgets do dashboard do aluno.
 * Define $dashPreview, $dashPrimaryHex, $dashFmtContagem, $dashHref.
 */
$dashPreview = !empty($dashboard_preview);
$dashPrimaryHex = $primary_color ?? '#3b82f6';
$dashboardAsync = !empty($dashboard_async);
$dashCountClass = $dashboardAsync ? ' animate-pulse text-gray-300' : '';

if (!isset($dashFmtContagem) || !is_callable($dashFmtContagem)) {
    $dashFmtContagem = static function ($valor): string {
        return $valor === null ? '—' : (string) (int) $valor;
    };
}

if (!isset($dashHref) || !is_callable($dashHref)) {
    $dashHref = static function (string $path) use ($dashPreview): string {
        if ($dashPreview) {
            return '#';
        }

        return URL . $path;
    };
}
