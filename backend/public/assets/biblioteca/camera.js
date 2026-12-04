(() => {
    const bloco = document.querySelector('[data-camera-biblioteca]');
    if (!bloco) return;
    const nome = bloco.dataset.cameraBiblioteca;
    const campo = document.getElementById(nome) || bloco.closest('form').elements.namedItem(nome);
    const video = bloco.querySelector('video');
    const botao = bloco.querySelector('button');
    const aviso = bloco.querySelector('[role=status]');
    let ativo = false, sessao = 0, controle;
    function parar() {
        ativo = false;
        sessao++;
        controle?.stop();
        controle = null;
        video.srcObject?.getTracks().forEach(trilha => trilha.stop());
        video.srcObject = null;
        video.hidden = true;
        botao.textContent = 'Ler código com a câmera';
    }
    async function iniciar() {
        if (ativo) { parar(); aviso.textContent = ''; return; }
        ativo = true;
        const atual = ++sessao;
        botao.textContent = 'Fechar câmera';
        aviso.textContent = 'Aponte para o código de barras e mantenha a etiqueta inteira no quadro.';
        video.hidden = false;
        try {
            const leitor = new ZXingBrowser.BrowserMultiFormatOneDReader();
            const c = await leitor.decodeFromConstraints({video:{facingMode:{ideal:'environment'}}, audio:false}, video, resultado => {
                if (!resultado || atual !== sessao) return;
                const codigo = resultado.getText().trim();
                if (!codigo) return;
                if (nome === 'isbn' && !/^97[89]\d{10}$/.test(codigo)) {
                    aviso.textContent = 'Leia o ISBN de 13 dígitos da contracapa.';
                    return;
                }
                parar();
                campo.value = codigo;
                campo.dispatchEvent(new Event('input', {bubbles:true}));
                campo.dispatchEvent(new Event('leitura-biblioteca'));
                aviso.textContent = 'Código lido: ' + codigo;
                if (nome === 'codigo') campo.form.requestSubmit();
            });
            if (atual !== sessao) c.stop();
            else controle = c;
        } catch {
            if (atual !== sessao) return;
            parar();
            aviso.textContent = 'Câmera indisponível. Confira a permissão ou digite o código.';
        }
    }
    campo.form.addEventListener('parar-camera', parar);
    botao.addEventListener('click', iniciar);
    window.addEventListener('pagehide', parar);
    document.addEventListener('visibilitychange', () => { if (document.hidden) parar(); });
    const gaveta = bloco.closest('#emprestimoDrawer');
    if (gaveta) {
        new MutationObserver(() => {
            if (gaveta.classList.contains('translate-x-full') || gaveta.getAttribute('aria-hidden') === 'true') parar();
        }).observe(gaveta, {attributes:true, attributeFilter:['class','aria-hidden']});
    }
    if (nome === 'codigo' && navigator.maxTouchPoints > 0 && !document.querySelector('[role=alert]')) iniciar();
})();
