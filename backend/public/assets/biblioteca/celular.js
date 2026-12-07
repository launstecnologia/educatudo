document.querySelectorAll('section[data-tipo]').forEach(secao => {
    const seletores = secao.querySelectorAll('input[type=file]');
    const codigo = secao.querySelector('[type=text]');
    const imagem = secao.querySelector('img');
    const tirar = secao.querySelector('.tirar');
    const enviar = secao.querySelector('.enviar');
    const aviso = secao.querySelector('[role=status]');
    let foto;
    function bloquear(valor) {
        enviar.disabled = valor;
        seletores.forEach(campo => { campo.disabled = valor; });
        if (codigo) codigo.disabled = valor;
    }
    if (codigo) codigo.oninput = () => { enviar.disabled = !codigo.value.trim(); };
    async function lerFoto(evento) {
        const seletor = evento.target;
        if (!seletor.files.length) return;
        bloquear(true);
        foto = null;
        if (codigo) codigo.value = '';
        aviso.textContent = codigo ? 'Lendo o código…' : 'Preparando a foto…';
        if (imagem.src) URL.revokeObjectURL(imagem.src);
        imagem.src = URL.createObjectURL(seletor.files[0]);
        seletor.value = '';
        try {
            await imagem.decode();
            imagem.hidden = false;
            const tela = document.createElement('canvas');
            const escala = Math.min(1, 1800 / Math.max(imagem.naturalWidth, imagem.naturalHeight));
            tela.width = Math.round(imagem.naturalWidth * escala);
            tela.height = Math.round(imagem.naturalHeight * escala);
            tela.getContext('2d').drawImage(imagem, 0, 0, tela.width, tela.height);
            if (codigo) {
                const leitor = new ZXingBrowser.BrowserMultiFormatOneDReader();
                codigo.value = leitor.decodeFromCanvas(tela).getText().trim();
            } else {
                foto = await new Promise(ok => tela.toBlob(ok, 'image/jpeg', 0.82));
                if (!foto || foto.size > 2097152) throw Error();
            }
            enviar.disabled = false;
            aviso.textContent = 'Confira antes de enviar.';
        } catch {
            aviso.textContent = codigo ? 'Não consegui ler. Fotografe o código na horizontal ou digite os números.' : (secao.dataset.tipo === 'ficha' ? 'Tente outra foto da ficha.' : 'Tente outra foto da capa.');
        } finally {
            seletores.forEach(campo => { campo.disabled = false; });
            tirar.querySelector('span').textContent = 'Tirar outra foto';
            if (codigo) codigo.disabled = false;
        }
    }
    seletores.forEach(campo => campo.addEventListener('change', lerFoto));
    enviar.onclick = async () => {
        const dados = new FormData();
        if (codigo) dados.set('codigo', codigo.value.trim());
        else {
            dados.set('foto', foto, 'capa.jpg');
            if (secao.dataset.tipo === 'ficha') dados.set('tipo', 'ficha');
        }
        bloquear(true);
        aviso.textContent = 'Enviando…';
        try {
            const r = await fetch(location.pathname, {method:'POST', body:dados, credentials:'omit'});
            const json = await r.json();
            if (!json.ok) throw Error(json.erro);
            if (json.continuo && codigo) {
                aviso.textContent = 'Recebido. Pode ler o próximo.';
                codigo.value = '';
                bloquear(false);
                enviar.textContent = 'Enviar';
                return;
            }
            aviso.textContent = 'Enviado. Acompanhe o processamento no computador.';
            enviar.textContent = 'Enviado ✓';
            seletores.forEach(campo => { campo.closest('label').hidden = true; });
        } catch (e) {
            aviso.textContent = e.message || 'Falha no envio. Tente novamente.';
            bloquear(false);
        }
    };
});
