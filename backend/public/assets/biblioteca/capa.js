(() => {
    const caixa = document.getElementById('capa-obra');
    if (!caixa) return;
    const form = caixa.closest('form');
    const campos = form.elements;
    const previa = caixa.querySelector('[data-capa-previa]');
    const vazia = caixa.querySelector('[data-capa-vazia]');
    const aviso = caixa.querySelector('[data-capa-aviso]');
    const remover = caixa.querySelector('[data-capa-remover]');
    const buscar = caixa.querySelector('[data-capa-buscar]');
    const arquivo = campos.capa;
    const nomes = {openlibrary: 'na Open Library'};
    let objeto = null;
    let pedido = 0;

    function mostrar(url) {
        if (objeto && objeto !== url) URL.revokeObjectURL(objeto);
        previa.src = url || '';
        previa.hidden = !url;
        vazia.hidden = !!url;
        remover.hidden = !url;
    }
    function limparEscolhas() {
        campos.capa_online.value = '';
        campos.remover_capa.value = '';
    }

    // Foto escolhida (aqui ou no painel de identificação): vale mais que a capa da internet.
    arquivo.addEventListener('change', () => {
        const foto = arquivo.files[0];
        if (!foto) return;
        limparEscolhas();
        pedido++;
        objeto = URL.createObjectURL(foto);
        mostrar(objeto);
        aviso.textContent = 'Foto escolhida. Ela será salva como capa.';
    });

    async function reduzir(foto) {
        const imagem = new Image();
        const url = URL.createObjectURL(foto);
        try {
            imagem.src = url;
            await imagem.decode();
            const escala = Math.min(1, 1200 / Math.max(imagem.naturalWidth, imagem.naturalHeight));
            const tela = document.createElement('canvas');
            tela.width = Math.round(imagem.naturalWidth * escala);
            tela.height = Math.round(imagem.naturalHeight * escala);
            tela.getContext('2d').drawImage(imagem, 0, 0, tela.width, tela.height);
            const blob = await new Promise(ok => tela.toBlob(ok, 'image/jpeg', 0.85));
            return new File([blob], 'capa.jpg', {type: 'image/jpeg'});
        } finally {
            URL.revokeObjectURL(url);
        }
    }
    const seletor = document.createElement('input');
    seletor.type = 'file';
    seletor.accept = 'image/*';
    seletor.hidden = true;
    caixa.append(seletor);
    seletor.addEventListener('change', async () => {
        const foto = seletor.files[0];
        seletor.value = '';
        if (!foto) return;
        aviso.textContent = 'Preparando a foto…';
        try {
            const lista = new DataTransfer();
            lista.items.add(await reduzir(foto));
            arquivo.files = lista.files;
            arquivo.dispatchEvent(new Event('change'));
        } catch {
            aviso.textContent = 'Não foi possível usar essa foto. Tente outra.';
        }
    });
    caixa.querySelector('[data-capa-foto]').onclick = () => { seletor.setAttribute('capture', 'environment'); seletor.click(); };
    caixa.querySelector('[data-capa-arquivo]').onclick = () => { seletor.removeAttribute('capture'); seletor.click(); };

    remover.onclick = () => {
        pedido++;
        arquivo.value = '';
        limparEscolhas();
        campos.remover_capa.value = '1';
        mostrar('');
        aviso.textContent = 'A capa será removida ao salvar.';
    };

    async function procurar(automatica) {
        const isbn = campos.isbn.value.trim();
        if (!isbn) {
            if (!automatica) aviso.textContent = 'Informe o ISBN para buscar a capa.';
            return;
        }
        const atual = ++pedido;
        buscar.disabled = true;
        aviso.textContent = 'Buscando a capa na internet…';
        const dados = new FormData();
        dados.set('_token', campos._token.value);
        dados.set('isbn', isbn);
        try {
            const resposta = await fetch(caixa.dataset.url, {method: 'POST', body: dados, headers: {Accept: 'application/json'}});
            const json = await resposta.json();
            if (atual !== pedido) return;
            if (!json.url) {
                aviso.textContent = json.erro || 'Não encontrei a capa na internet. Tire uma foto da capa.';
                return;
            }
            await new Promise((ok, falha) => {
                const teste = new Image();
                teste.onload = ok;
                teste.onerror = falha;
                teste.src = json.url;
            });
            if (atual !== pedido) return;
            arquivo.value = '';
            limparEscolhas();
            campos.capa_online.value = json.fonte;
            mostrar(json.url);
            aviso.textContent = 'Capa encontrada ' + (nomes[json.fonte] || 'no Google Livros') + '. Ela será salva junto com a obra. Se não for esta edição, tire uma foto.';
        } catch {
            if (atual === pedido) aviso.textContent = 'Não foi possível buscar a capa agora. Tire uma foto da capa.';
        } finally {
            buscar.disabled = false;
        }
    }
    buscar.onclick = () => procurar(false);

    // Depois de identificar o livro pelo ISBN, busca a capa sozinho se a obra ainda não tem uma.
    document.addEventListener('biblioteca:isbn-identificado', () => {
        if (previa.hidden && !arquivo.files.length) procurar(true);
    });
})();
