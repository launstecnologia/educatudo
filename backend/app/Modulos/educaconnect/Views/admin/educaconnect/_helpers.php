<?php
/** Helpers compartilhados das partials EducaConnect (Fase 1). */

$ecRotuloEstado = static function (string $estado): array {
    return match ($estado) {
        'aguardando' => ['Aguardando', 'bg-amber-100 text-amber-800'],
        'atribuida' => ['Em atendimento', 'bg-blue-100 text-blue-800'],
        'resolvida' => ['Resolvida', 'bg-green-100 text-green-800'],
        default => [ucfirst($estado), 'bg-slate-100 text-slate-700'],
    };
};

$ecFormatarHora = static function (?string $valor): string {
    if ($valor === null || $valor === '') {
        return '';
    }
    $ts = strtotime($valor . ' UTC');
    if ($ts === false) {
        return '';
    }
    return date('H:i', $ts);
};

$ecFormatarHoraLista = static function (?string $valor): string {
    if ($valor === null || $valor === '') {
        return '';
    }
    $ts = strtotime($valor . ' UTC');
    if ($ts === false) {
        return '';
    }
    if (gmdate('Y-m-d', $ts) === gmdate('Y-m-d')) {
        return date('H:i', $ts);
    }
    return date('d/m', $ts);
};

$ecIniciais = static function (string $texto): string {
    $texto = trim($texto);
    if ($texto === '') {
        return '?';
    }
    $partes = preg_split('/\s+/u', $texto) ?: [];
    $letras = '';
    foreach (array_slice($partes, 0, 2) as $parte) {
        $letras .= mb_strtoupper(mb_substr($parte, 0, 1));
    }
    return $letras !== '' ? $letras : '?';
};

$ecTicks = static function (string $estado, bool $entrada): string {
    if ($entrada) {
        return '';
    }
    return match ($estado) {
        'queued', 'sending' => '<i class="fa-regular fa-clock ec-ticks ec-ticks-ok" title="Enviando" aria-label="Enviando"></i>',
        'accepted', 'sent' => '<i class="fa-solid fa-check ec-ticks ec-ticks-ok" title="Enviada" aria-label="Enviada"></i>',
        'delivered' => '<i class="fa-solid fa-check-double ec-ticks ec-ticks-ok" title="Entregue" aria-label="Entregue"></i>',
        'read' => '<i class="fa-solid fa-check-double ec-ticks ec-ticks-lidas" title="Lida" aria-label="Lida"></i>',
        'failed', 'unknown' => '<i class="fa-solid fa-exclamation ec-ticks ec-ticks-erro" title="Falhou" aria-label="Falhou"></i>',
        default => '',
    };
};

$ecAvatar = static function (string $titulo, string $foto, string $tamanho = 'h-10 w-10') use ($ecIniciais): string {
    $foto = trim($foto);
    $classe = "flex {$tamanho} shrink-0 items-center justify-center rounded-full bg-slate-200 text-sm font-semibold text-slate-700 overflow-hidden";
    if ($foto !== '' && preg_match('#^https://#i', $foto)) {
        return '<span class="' . $classe . '"><img src="' . htmlspecialchars($foto, ENT_QUOTES) . '" alt="" class="h-full w-full object-cover" loading="lazy" referrerpolicy="no-referrer"></span>';
    }
    return '<span class="' . $classe . '">' . htmlspecialchars($ecIniciais($titulo)) . '</span>';
};
