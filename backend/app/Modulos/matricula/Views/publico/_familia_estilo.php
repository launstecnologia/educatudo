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
    .fam-loading-overlay {
        position: fixed; inset: 0; z-index: 80;
        display: flex; align-items: center; justify-content: center;
        background: rgba(15, 23, 42, .4); padding: 1rem;
    }
    .fam-loading-card {
        width: 100%; max-width: 22rem; border-radius: 1rem;
        background: #fff; border: 1px solid #e5e7eb;
        box-shadow: 0 20px 40px rgba(15, 23, 42, .18);
        padding: 1.5rem; text-align: center;
    }
</style>
<script>
(function () {
    if (window.famLoadingFormulario) return;
    window.famLoadingFormulario = function (form, texto) {
        if (!form || form.getAttribute('data-fam-loading') === '1') return;
        form.setAttribute('data-fam-loading', '1');
        var msg = texto || 'Aguarde…';
        form.querySelectorAll('button[type="submit"], button:not([type])').forEach(function (btn) {
            if (btn.disabled) return;
            btn.disabled = true;
            btn.setAttribute('data-fam-loading-btn', '1');
            if (!btn.getAttribute('data-fam-loading-html')) {
                btn.setAttribute('data-fam-loading-html', btn.innerHTML);
            }
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> ' + msg;
        });
        if (!document.getElementById('fam-loading-overlay')) {
            var overlay = document.createElement('div');
            overlay.id = 'fam-loading-overlay';
            overlay.className = 'fam-loading-overlay';
            overlay.setAttribute('role', 'status');
            overlay.setAttribute('aria-live', 'assertive');
            overlay.setAttribute('aria-busy', 'true');
            overlay.innerHTML = '<div class="fam-loading-card">'
                + '<i class="fa-solid fa-spinner fa-spin text-2xl text-gray-700 mb-3" aria-hidden="true"></i>'
                + '<p class="text-base font-semibold text-gray-900">' + String(msg).replace(/</g, '&lt;') + '</p>'
                + '<p class="text-sm text-gray-500 mt-2">Não feche esta página.</p>'
                + '</div>';
            document.body.appendChild(overlay);
        }
    };
    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (!form || !form.getAttribute) return;
        var texto = form.getAttribute('data-fam-loading-texto');
        if (!texto) return;
        if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;
        window.famLoadingFormulario(form, texto);
    }, true);
})();
</script>
