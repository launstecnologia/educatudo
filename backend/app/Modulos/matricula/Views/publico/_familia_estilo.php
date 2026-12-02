<?php
/**
 * Cor da escola nas telas públicas da esteira (layout public_enrollment não define --primary-color).
 * Variável opcional: $cor_primaria (hex), $cor_primaria_texto (hex).
 */
$corFamilia = (string) ($cor_primaria ?? '');
$corFamiliaTexto = (string) ($cor_primaria_texto ?? '');
$corFamilia = preg_match('/^#[0-9a-fA-F]{3,8}$/', $corFamilia) ? $corFamilia : '';
$corFamiliaTexto = preg_match('/^#[0-9a-fA-F]{3,8}$/', $corFamiliaTexto) ? $corFamiliaTexto : '';
?>
<style>
    .fam-raiz {
        --fam-primaria: <?= $corFamilia !== '' ? $corFamilia : 'var(--primary-color, #4f46e5)' ?>;
        --fam-primaria-texto: <?= $corFamiliaTexto !== '' ? $corFamiliaTexto : 'var(--primary-text-color, #ffffff)' ?>;
    }
    .fam-cta { background-color: var(--fam-primaria); color: var(--fam-primaria-texto); }
    .fam-cta:hover { opacity: .92; }
    .fam-cta:disabled { opacity: .5; cursor: not-allowed; }
    .fam-texto-primaria { color: var(--fam-primaria); }
    .fam-fundo-suave { background-color: color-mix(in srgb, var(--fam-primaria) 10%, white); }
    .fam-borda-primaria { border-color: var(--fam-primaria); }
    .fam-input:focus { outline: none; border-color: var(--fam-primaria); box-shadow: 0 0 0 3px color-mix(in srgb, var(--fam-primaria) 20%, transparent); }
    .fam-otp { letter-spacing: .5em; font-variant-numeric: tabular-nums; }
</style>
