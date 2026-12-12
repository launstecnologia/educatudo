<?php
require __DIR__ . '/_helpers.php';
if ($dashPreview) {
    $agenda_eventos = $agenda_eventos ?? [];
    $agenda_ano = $agenda_ano ?? (int) date('Y');
    $agenda_mes = $agenda_mes ?? (int) date('n');
    $primary_color = $dashPrimaryHex;
}
include __DIR__ . '/_agenda-calendario.php';
