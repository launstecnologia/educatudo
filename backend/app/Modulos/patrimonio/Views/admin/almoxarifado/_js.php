<?php
/**
 * Comportamento comum das telas do Almoxarifado.
 *
 * - [data-almox-abrir="formId"]: limpa o form, troca o action (data-acao),
 *   o título (data-titulo) e preenche os campos com data-registro (JSON);
 *   depois abre o offcanvas que contém o form.
 * - form[data-almox-confirmar]: pede confirmação antes de enviar.
 * - [data-almox-tipos="a,b"] dentro de form[data-almox-tipo-campo]: mostra o
 *   bloco só para os tipos listados (e desliga os campos escondidos).
 */
if (!empty($GLOBALS['almox_js_incluido'])) {
    return;
}
$GLOBALS['almox_js_incluido'] = true;
?>
<script>
(function () {
    function abrirDrawerDoForm(form) {
        var aside = form.closest('aside[id$="Drawer"]');
        if (!aside) { return; }
        var base = aside.id.replace(/Drawer$/, '');
        var nome = 'open' + base.replace(/(^|[-_])([a-z])/g, function (_, __, c) { return c.toUpperCase(); }) + 'Drawer';
        if (typeof window[nome] === 'function') { window[nome](); }
        var primeiro = form.querySelector('input:not([type=hidden]):not([disabled]):not([readonly]), select:not([disabled]), textarea:not([disabled])');
        if (primeiro) { setTimeout(function () { primeiro.focus(); }, 320); }
    }

    function aplicarTipos(form) {
        var campo = form.getAttribute('data-almox-tipo-campo');
        if (!campo || !form.elements[campo]) { return; }
        var tipo = form.elements[campo].value;
        form.querySelectorAll('[data-almox-tipos]').forEach(function (bloco) {
            var mostrar = bloco.getAttribute('data-almox-tipos').split(',').indexOf(tipo) !== -1;
            bloco.classList.toggle('hidden', !mostrar);
            bloco.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = !mostrar; });
        });
        form.querySelectorAll('[data-almox-rotulo-tipo]').forEach(function (el) {
            var mapa = JSON.parse(el.getAttribute('data-almox-rotulo-tipo'));
            if (mapa[tipo]) { el.textContent = mapa[tipo]; }
        });
    }

    document.addEventListener('click', function (ev) {
        var botao = ev.target.closest('[data-almox-abrir]');
        if (!botao) { return; }
        ev.preventDefault();
        var form = document.getElementById(botao.getAttribute('data-almox-abrir'));
        if (!form) { return; }
        form.reset();
        if (botao.getAttribute('data-acao')) { form.setAttribute('action', botao.getAttribute('data-acao')); }
        var titulo = botao.getAttribute('data-titulo');
        var aside = form.closest('aside');
        if (titulo && aside) {
            var h = aside.querySelector('h2');
            if (h) { h.textContent = titulo; }
        }
        var dados = {};
        try { dados = JSON.parse(botao.getAttribute('data-registro') || '{}') || {}; } catch (e) { dados = {}; }
        Object.keys(dados).forEach(function (chave) {
            var el = form.elements[chave];
            if (!el) { return; }
            var valor = dados[chave] === null || dados[chave] === undefined ? '' : String(dados[chave]);
            if (el.type === 'checkbox') { el.checked = valor === '1' || valor === 'true'; } else { el.value = valor; }
        });
        aplicarTipos(form);
        abrirDrawerDoForm(form);
    });

    document.addEventListener('change', function (ev) {
        var form = ev.target.form;
        if (form && form.getAttribute('data-almox-tipo-campo') === ev.target.name) { aplicarTipos(form); }
    });

    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        var msg = form.getAttribute && form.getAttribute('data-almox-confirmar');
        if (msg && !window.confirm(msg)) { ev.preventDefault(); return; }
        var enviar = form.querySelector('button[type=submit]');
        // Formulário que abre em outra aba (PDF) continua usável.
        if (enviar && !ev.defaultPrevented && form.getAttribute('target') !== '_blank') {
            setTimeout(function () { enviar.disabled = true; enviar.classList.add('opacity-60'); }, 0);
        }
    });

    document.querySelectorAll('form[data-almox-tipo-campo]').forEach(aplicarTipos);
})();
</script>
