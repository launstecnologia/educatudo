(() => {
    async function requisicao(url, dados) {
        const r = await fetch(url, {method:'POST', body:dados, cache:'no-store', headers:{Accept:'application/json'}});
        if (!r.headers.get('content-type')?.includes('application/json')) throw Error('Entre novamente no painel e escaneie o QR Code.');
        const json = await r.json();
        if (json.erro) throw Error(json.erro);
        return json;
    }
    const painel = document.querySelector('[data-receptor]');
    if (!painel) return;
    const {raiz,token,receptor} = painel.dataset;
    const aviso = painel.querySelector('[role=status]');
    const origem = location.hash.match(/^#captura=([a-f0-9]{40})$/);
    if (origem) {
        history.replaceState(null, '', location.pathname + location.search);
        painel.open = true;
    }
    const canal = origem?.[1] || painel.dataset.canal;
    if (!canal) return;
    if (origem) painel.querySelectorAll('img').forEach(img => img.remove());
    let encerrado = false;
    let ocupado = false;
    const inicio = Date.now();
    async function verificar() {
        if (ocupado || encerrado || !painel.open || document.hidden) return;
        ocupado = true;
        try {
            const limite = painel.dataset.continuo === '1' ? 1800000 : 600000;
            if (Date.now() - inicio > limite) throw Error('Conexão expirada. Atualize a página para gerar outro QR Code.');
            const acao = receptor === 'todos' ? 'consultar' : 'receber';
            const dados = await requisicao(raiz + '/captura', new URLSearchParams({
                _token:token, canal, acao, modo:receptor
            }));
            if (dados.destino) {
                encerrado = true;
                location.assign(raiz + dados.destino + '#captura=' + canal);
                return;
            }
            if (!dados.modo) return;
            if (dados.fim) {
                encerrado = true;
                painel.querySelectorAll('img').forEach(img => img.remove());
            }

            const bloco = document.querySelector('[data-camera-biblioteca]');
            const nome = bloco.dataset.cameraBiblioteca;
            const campo = document.getElementById(nome) || bloco.closest('form').elements.namedItem(nome);
            if (dados.foto) {
                const bytes = Uint8Array.from(atob(dados.foto), c => c.charCodeAt(0));
                const arquivo = new File([bytes], dados.tipo === 'ficha' ? 'ficha.jpg' : 'capa.jpg', {type:'image/jpeg'});
                const evento = dados.tipo === 'ficha' ? 'ficha-celular' : 'foto-celular';
                document.getElementById('identificar-livro').dispatchEvent(new CustomEvent(evento,{detail:arquivo}));
            } else {
                campo.value = dados.codigo;
                campo.dispatchEvent(new Event('input',{bubbles:true}));
                campo.dispatchEvent(new Event('leitura-biblioteca'));
                if (nome === 'codigo') campo.form.requestSubmit();
            }
            aviso.textContent = encerrado ? 'Leitura recebida. Atualize a página para gerar outro QR Code.' : 'Leitura recebida do celular.';
            if (encerrado) painel.open = false;
            (document.getElementById('identificar-livro') || campo).scrollIntoView({block:'center'});
        } catch (e) {
            aviso.textContent = e.message;
            encerrado = /expirada|novamente no painel/.test(e.message);
        } finally { ocupado = false; }
    }
    painel.addEventListener('toggle', verificar);
    painel.querySelector('[data-encerrar-captura]')?.addEventListener('click', async () => {
        encerrado = true;
        await requisicao(raiz + '/captura', new URLSearchParams({_token:token, canal, acao:'encerrar', modo:receptor}));
        aviso.textContent = 'Conexão encerrada.';
        painel.open = false;
    });
    setInterval(verificar, 2000);
    verificar();
    document.addEventListener('keydown', (evento) => {
        if (evento.key !== 'Enter' || evento.repeat) return;
        const campo = evento.target;
        if (!(campo instanceof HTMLInputElement) || !campo.matches('[data-leitura]') || !campo.form) return;
        evento.preventDefault();
        const confirmar = campo.value.trim() === '' ? campo.form.querySelector('[data-confirmar]') : null;
        if (confirmar instanceof HTMLElement) confirmar.click();
        else campo.form.requestSubmit();
    });
})();
