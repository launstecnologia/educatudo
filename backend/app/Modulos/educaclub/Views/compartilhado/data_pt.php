<?php
if (!function_exists('educaclubDataPt')) {
    function educaclubDataPt(?string $valor): string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return '—';
        }
        $quando = strtotime($valor);
        if ($quando === false) {
            return $valor;
        }

        return date('d/m/Y', $quando) . ' às ' . date('H:i', $quando);
    }
}
