(() => {
    const painel = document.getElementById('identificar-livro');
    if (!painel) return;
    const form = painel.closest('form');
    const campos = form.elements;
    const foto = painel.querySelector('input');
    const previa = painel.querySelector('img');
    const aviso = painel.querySelector('[role=status]');
    const buscar = document.getElementById('buscar-isbn');
    const preenchidos = new Map();
    const versoes = {foto:0, isbn:0, ficha:0};
    let modoFoto = 'capa';
    const pendentes = new Set();
    const progresso = document.createElement('progress');
    progresso.hidden = true;
    progresso.setAttribute('aria-label', 'Buscando informações do livro');
    painel.insertBefore(progresso, aviso);
    const fontes = {};
    const prioridade = new Set();
    function atualizar() {
        progresso.hidden = !pendentes.size;
        painel.setAttribute('aria-busy', String(!!pendentes.size));
        aviso.textContent = pendentes.size
            ? 'Buscando informações… ' + [...pendentes].map(k => k === 'foto' ? 'Analisando a capa com IA' : k === 'ficha' ? 'Lendo a ficha catalográfica' : 'Consultando ISBN').join(' · ')
            : mensagens();
    }
    // Junta o resultado do ISBN e o das fotos sem repetir a mesma frase.
    function mensagens() {
        const lista = Object.values(fontes);
        const frases = [...new Set(lista.flatMap(f => f.textos.flatMap(t => t.split(/(?<=\.)\s+/))).filter(Boolean))];
        if (lista.some(f => f.conferir)) frases.push('Confira os dados antes de salvar.');
        return frases.join(' ');
    }
    form.addEventListener('submit', e => {
        if (!pendentes.size) return;
        e.preventDefault();
        mostrarPainel();
        painel.scrollIntoView({block: 'center'});
        aviso.textContent = 'Aguarde a consulta terminar antes de salvar.';
    });
    async function preparar(arquivo) {
        const imagem = new Image();
        imagem.src = URL.createObjectURL(arquivo);
        try {
            await imagem.decode();
            const escala = Math.min(1, 1600 / Math.max(imagem.width, imagem.height));
            const tela = document.createElement('canvas');
            tela.width = Math.round(imagem.width * escala);
            tela.height = Math.round(imagem.height * escala);
            tela.getContext('2d').drawImage(imagem, 0, 0, tela.width, tela.height);
            const blob = await new Promise(ok => tela.toBlob(ok, 'image/jpeg', 0.84));
            if (!blob || blob.size > 2097152) throw Error('Escolha uma foto menor.');
            return new File([blob], 'capa.jpg', {type:'image/jpeg'});
        } finally { URL.revokeObjectURL(imagem.src); }
    }
    function aplicar(valores, origem = 'isbn') {
        for (const [nome, valor] of Object.entries(valores)) {
            if (origem === 'foto' && (prioridade.has(nome) || (nome === 'isbn' && campos.isbn.value))) continue;
            const campo = campos.namedItem(nome);
            if (!campo || (campo.value && campo.value !== preenchidos.get(nome))) continue;
            if (nome === 'categoria_nome' || nome === 'editora_nome') {
                const seletor = campos.namedItem(nome.replace('_nome','_id'));
                if (Number(seletor.value)) continue;
                const opcao = [...seletor.options].find(o => o.text.trim().toLowerCase() === String(valor).toLowerCase());
                if (opcao) { seletor.value = opcao.value; continue; }
            }
            if (origem === 'isbn') prioridade.add(nome);
            campo.value = valor;
            if (nome === 'isbn') campo.dispatchEvent(new Event('input'));
            preenchidos.set(nome, campo.value);
        }
    }
    function mostrarPainel() {
        painel.closest('dialog')?.dispatchEvent(new Event('mostrar-identificacao'));
    }
    async function consultar(arquivo, modo = 'capa') {
        mostrarPainel();
        painel.querySelector("[data-edicao]")?.remove();
        const tipo = arquivo ? (modo === 'ficha' ? 'ficha' : 'foto') : 'isbn';
        const atual = ++versoes[tipo];
        pendentes.add(tipo);
        atualizar();
        const dados = new FormData();
        dados.set('_token', campos._token.value);
        try {
            if (arquivo) {
                const capa = await preparar(arquivo);
                if (atual !== versoes[tipo]) return;
                if (modo !== 'ficha') {
                    const lista = new DataTransfer();
                    lista.items.add(capa);
                    campos.capa.files = lista.files;
                    campos.capa.dispatchEvent(new Event('change'));
                    if (previa.src) URL.revokeObjectURL(previa.src);
                    previa.src = URL.createObjectURL(capa);
                    previa.hidden = false;
                }
                dados.set('foto', capa);
                if (modo === 'ficha') dados.set('modo', 'ficha');
            }
            // O ISBN digitado vai junto com a foto e vale mais que o lido nela.
            dados.set('isbn', campos.isbn.value);
            const resposta = await fetch(painel.dataset.url, {method:'POST', body:dados, headers:{Accept:'application/json'}});
            const json = await resposta.json();
            if (atual !== versoes[tipo]) return;
            if (json.erro) { fontes[tipo] = {textos: [json.erro], conferir: false}; return; }
            aplicar(json.dados, tipo);
            if (campos.isbn.value.trim()) document.dispatchEvent(new CustomEvent('biblioteca:isbn-identificado'));
            fontes[tipo] = {textos: [json.aviso, json.fonte + '.'].filter(Boolean), conferir: true};
            if (json.sugestao && !campos.isbn.value) {
                const ficha = json.sugestao;
                const caixa = document.createElement('div');
                caixa.className = 'mt-3 rounded-lg border bg-white p-3 space-y-2';
                caixa.dataset.edicao = '1';
                const resumo = document.createElement('p');
                resumo.textContent = [ficha.titulo, ficha.editora_nome, ficha.ano_publicacao, ficha.edicao,
                    ficha.paginas && ficha.paginas + ' páginas', ficha.isbn && 'ISBN ' + ficha.isbn].filter(Boolean).join(' · ');
                const botao = document.createElement('button');
                botao.type = 'button';
                botao.className = 'btn-primary-custom rounded-lg px-4 py-2';
                botao.textContent = 'Usar esta edição';
                botao.onclick = () => {
                    const digitado = campos.isbn.value.replace(/[^0-9X]/gi, '');
                    if (digitado && digitado !== ficha.isbn) {
                        aviso.textContent = 'O ISBN informado é diferente. Clique em Pesquisar ISBN para conferir.';
                        return;
                    }
                    aplicar(ficha);
                    caixa.remove();
                    aviso.textContent = 'Dados da edição aplicados. Confira os campos antes de salvar.';
                };
                caixa.append(resumo, botao);
                painel.append(caixa);
            }
        } catch {
            if (atual === versoes[tipo]) fontes[tipo] = {textos: ['Não foi possível analisar. Tente outra foto ou pesquise pelo ISBN.'], conferir: false};
        } finally {
            if (atual === versoes[tipo]) {
                pendentes.delete(tipo);
                atualizar();
            }
        }
    }
    painel.querySelector('[data-foto]').onclick = () => { modoFoto = 'capa'; foto.setAttribute('capture','environment'); foto.click(); };
    painel.querySelector('[data-arquivo]').onclick = () => { modoFoto = 'capa'; foto.removeAttribute('capture'); foto.click(); };
    painel.querySelector('[data-ficha]')?.addEventListener('click', () => { modoFoto = 'ficha'; foto.setAttribute('capture','environment'); foto.click(); });
    foto.onchange = () => { if (foto.files[0]) consultar(foto.files[0], modoFoto); foto.value = ''; };
    painel.addEventListener('foto-celular', e => consultar(e.detail, 'capa'));
    painel.addEventListener('ficha-celular', e => consultar(e.detail, 'ficha'));
    buscar.onclick = () => consultar();
    campos.isbn.addEventListener('leitura-biblioteca', () => consultar());
    campos.isbn.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); consultar(); }
    });
})();
