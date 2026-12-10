<?php
/**
 * Leitura do QR na tela do inventário: câmera contínua (zxing) ou número
 * digitado. Envia por fetch e mostra o resultado sem recarregar a página.
 */
?>
<script>
(function () {
    var form = document.getElementById('conferirForm');
    if (!form) { return; }
    var campo = document.getElementById('conf_numero');
    var local = document.getElementById('conf_local');
    var aviso = document.getElementById('conf_aviso');
    var lista = document.getElementById('conf_lidos');
    var botaoCamera = document.getElementById('conf_camera');
    var video = document.getElementById('conf_video');
    var chaveLocal = 'patrimonio_inventario_local_' + form.getAttribute('data-campanha');
    var enviando = false, ultimo = '', ultimoEm = 0, controle = null, sessao = 0;

    try {
        var salvo = localStorage.getItem(chaveLocal);
        if (salvo && !local.value && local.querySelector('option[value="' + salvo + '"]')) { local.value = salvo; }
    } catch (e) {}
    local.addEventListener('change', function () { try { localStorage.setItem(chaveLocal, local.value); } catch (e) {} });

    function mostrar(texto, tom) {
        aviso.textContent = texto;
        aviso.className = 'text-sm ' + (tom === 'erro' ? 'text-red-700' : (tom === 'alerta' ? 'text-amber-700' : 'text-green-700'));
    }

    function registrar(item, tom) {
        var li = document.createElement('li');
        li.className = 'py-2 flex items-start gap-2';
        var icone = document.createElement('i');
        icone.className = 'mt-0.5 fa-solid ' + (tom === 'erro' ? 'fa-circle-xmark text-red-500' : (tom === 'alerta' ? 'fa-triangle-exclamation text-amber-500' : 'fa-circle-check text-green-600'));
        var texto = document.createElement('span');
        texto.textContent = item;
        li.appendChild(icone);
        li.appendChild(texto);
        lista.insertBefore(li, lista.firstChild);
        while (lista.children.length > 15) { lista.removeChild(lista.lastChild); }
    }

    function atualizarResumo(r) {
        if (!r) { return; }
        Object.keys(r).forEach(function (k) {
            document.querySelectorAll('[data-resumo="' + k + '"]').forEach(function (el) { el.textContent = r[k]; });
        });
        var barra = document.querySelector('[data-resumo-barra]');
        if (barra) { barra.style.width = r.percentual + '%'; }
    }

    function enviar(numero) {
        numero = (numero || '').trim();
        if (!numero || enviando) { return; }
        if (!local.value) { mostrar('Escolha primeiro o ambiente onde você está.', 'erro'); local.focus(); return; }
        enviando = true;
        var dados = new FormData(form);
        dados.set('numero', numero);
        fetch(form.action, { method: 'POST', body: dados, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (resp) { return resp.json(); })
            .then(function (r) {
                if (!r.ok) {
                    mostrar(r.erro || 'Não foi possível registrar.', 'erro');
                    registrar(numero + ' — ' + (r.erro || 'erro'), 'erro');
                    if (navigator.vibrate) { navigator.vibrate([60, 40, 60]); }
                    return;
                }
                var tom = r.status === 'ok' ? 'ok' : 'alerta';
                var linha = r.bem.numero + ' · ' + r.bem.descricao + ' — ' + r.mensagem + (r.repetido ? ' (já tinha sido lido)' : '');
                mostrar(linha, tom);
                registrar(linha, tom);
                atualizarResumo(r.resumo);
                if (navigator.vibrate) { navigator.vibrate(80); }
                document.getElementById('conf_status').value = 'auto';
            })
            .catch(function () { mostrar('Sem conexão. Tente de novo.', 'erro'); })
            .then(function () { enviando = false; campo.value = ''; if (!controle) { campo.focus(); } });
    }

    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        enviar(campo.value);
    });

    function pararCamera() {
        sessao++;
        if (controle) { controle.stop(); controle = null; }
        if (video.srcObject) { video.srcObject.getTracks().forEach(function (t) { t.stop(); }); video.srcObject = null; }
        video.hidden = true;
        botaoCamera.querySelector('span').textContent = 'Câmera';
    }

    function iniciarCamera() {
        if (controle) { pararCamera(); mostrar('', 'ok'); return; }
        if (!window.ZXingBrowser) { mostrar('Leitor ainda carregando. Tente em um segundo.', 'alerta'); return; }
        if (!local.value) { mostrar('Escolha primeiro o ambiente onde você está.', 'erro'); local.focus(); return; }
        var atual = ++sessao;
        video.hidden = false;
        mostrar('Aponte para o QR da etiqueta. A leitura continua até você fechar a câmera.', 'ok');
        var leitor = new ZXingBrowser.BrowserMultiFormatReader();
        leitor.decodeFromConstraints({ video: { facingMode: { ideal: 'environment' } }, audio: false }, video, function (resultado) {
            if (!resultado || atual !== sessao) { return; }
            var lido = resultado.getText().trim();
            var agora = Date.now();
            if (!lido || (lido === ultimo && agora - ultimoEm < 4000)) { return; }
            ultimo = lido; ultimoEm = agora;
            enviar(lido);
        }).then(function (c) {
            if (atual !== sessao) { c.stop(); return; }
            controle = c;
            botaoCamera.querySelector('span').textContent = 'Fechar câmera';
        }).catch(function () {
            if (atual !== sessao) { return; }
            pararCamera();
            mostrar('Câmera indisponível. Confira a permissão do navegador ou digite o número.', 'erro');
        });
    }

    botaoCamera.addEventListener('click', iniciarCamera);
    window.addEventListener('pagehide', pararCamera);
    document.addEventListener('visibilitychange', function () { if (document.hidden && controle) { pararCamera(); } });
})();
</script>
