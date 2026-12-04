(() => {
    const celular = document.getElementById('captura-celular');
    async function requisicao(url, dados) {
        const r = await fetch(url, {method:'POST', body:dados, cache:'no-store', headers:{Accept:'application/json'}});
        if (!r.headers.get('content-type')?.includes('application/json')) throw Error('Entre novamente no painel e escaneie o QR Code.');
        const json = await r.json();
        if (json.erro) throw Error(json.erro);
        return json;
    }
    if (celular) {
        const aviso = document.getElementById('envio-celular');
        const video = celular.querySelector('video');
        const seletor = celular.querySelector('[type=file]');
        const botao = document.getElementById('fotografar');
        let enviando = false;
        async function enviar(imagem) {
            if (enviando) return;
            enviando = true;
            aviso.textContent = 'Enviando ao computador…';
            try {
                const dados = new FormData(celular);
                if (imagem) {
                    const largura = imagem.videoWidth || imagem.naturalWidth;
                    const altura = imagem.videoHeight || imagem.naturalHeight;
                    const escala = Math.min(1,1600 / Math.max(largura, altura));
                    const tela = document.createElement('canvas');
                    tela.width = Math.round(largura * escala);
                    tela.height = Math.round(altura * escala);
                    tela.getContext('2d').drawImage(imagem, 0, 0, tela.width, tela.height);
                    celular.dispatchEvent(new Event('parar-camera'));
                    const blob = await new Promise(ok => tela.toBlob(ok, 'image/jpeg', 0.85));
                    if (!blob || blob.size > 2097152) throw Error('Tente outra foto com menos de 2 MB.');
                    dados.set('foto', blob, 'capa.jpg');
                }
                await requisicao(celular.action, dados);
                aviso.textContent = 'Enviado. Confira os dados no computador. Para outra leitura, escaneie um novo QR Code.';
                celular.querySelectorAll('button').forEach(b => b.disabled = true);
            } catch (e) { aviso.textContent = e.message; }
            finally { enviando = false; }
        }
        celular.addEventListener('submit', e => e.preventDefault());
        celular.elements.codigo.addEventListener('leitura-biblioteca', () => enviar());
        if (botao) {
            botao.onclick = () => video.srcObject && video.videoWidth ? enviar(video) : seletor.click();
            seletor.onchange = async () => {
                if (!seletor.files[0]) return;
                const imagem = new Image();
                imagem.src = URL.createObjectURL(seletor.files[0]);
                try { await imagem.decode(); await enviar(imagem); }
                catch { aviso.textContent = 'Não foi possível ler a foto. Tente outra imagem.'; }
                finally { URL.revokeObjectURL(imagem.src); seletor.value = ''; }
            };
        }
        celular.querySelector('[data-camera-biblioteca] button').click();
        return;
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
    let anterior = !!origem;
    let encerrado = false;
    let ocupado = false;
    const inicio = Date.now();
    async function verificar() {
        if (ocupado || encerrado || !painel.open || document.hidden) return;
        ocupado = true;
        try {
            if (Date.now() - inicio > 600000) throw Error('Conexão expirada. Atualize a página para gerar outro QR Code.');
            const acao = receptor === 'todos' ? 'consultar' : 'receber';
            const dados = await requisicao(raiz + '/captura', new URLSearchParams({
                _token:token, canal:anterior ? canal : painel.dataset.canal, acao, modo:receptor
            }));
            if (dados.destino) {
                encerrado = true;
                location.assign(raiz + dados.destino + '#captura=' + canal);
                return;
            }
            if (!dados.modo) return;
            if (!anterior) {
                encerrado = true;
                painel.querySelectorAll('img').forEach(img => img.remove());
            }
            anterior = false;
            const bloco = document.querySelector('[data-camera-biblioteca]');
            const nome = bloco.dataset.cameraBiblioteca;
            const campo = document.getElementById(nome) || bloco.closest('form').elements.namedItem(nome);
            if (dados.foto) {
                const bytes = Uint8Array.from(atob(dados.foto), c => c.charCodeAt(0));
                const arquivo = new File([bytes], 'capa.jpg', {type:'image/jpeg'});
                document.getElementById('identificar-livro').dispatchEvent(new CustomEvent('foto-celular',{detail:arquivo}));
            } else {
                campo.value = dados.codigo;
                campo.dispatchEvent(new Event('input',{bubbles:true}));
                campo.dispatchEvent(new Event('leitura-biblioteca'));
                if (nome === 'codigo') campo.form.requestSubmit();
            }
            aviso.textContent = encerrado ? 'Leitura recebida. Atualize a página para gerar outro QR Code.' : 'Leitura recebida do celular.';
            painel.open = false;
            (dados.foto ? document.getElementById('identificar-livro') : campo).scrollIntoView({block:'center'});
        } catch (e) {
            aviso.textContent = e.message;
            encerrado = true;
        } finally { ocupado = false; }
    }
    painel.addEventListener('toggle', verificar);
    setInterval(verificar, 2000);
    verificar();
})();
