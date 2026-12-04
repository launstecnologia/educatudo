    const modelos = <?= json_encode(array_column($presets, 'ajustes', 'chave'), JSON_HEX_TAG) ?>;
    const barra = form.querySelector('.ferramentas-prova');
    const parte = document.getElementById('parte-prova');
    const formatos = document.getElementById('formatos-prova');
    const zoom = document.getElementById('zoom-prova');
    const papel = folha.parentElement;
    const desfazer = document.getElementById('desfazer');
    const refazer = document.getElementById('refazer');

    const visualizar = document.getElementById('visualizar-prova');
    visualizar.onclick = function () {
        const editar = folha.classList.toggle('modo-editor');
        visualizar.textContent = editar ? 'Visualizar impressão' : 'Voltar à edição';
        visualizar.setAttribute('aria-pressed', String(!editar));
        folha.querySelectorAll('[contenteditable]').forEach(el => {
            el.contentEditable = editar ? 'plaintext-only' : 'false';
        });
        aplicar();
        if (!editar) {
            folha.querySelectorAll('.texto-extra:empty').forEach(el => el.classList.add('oculta'));
            window.paginarFolha();
        }
    };

    function ajustarZoom() {
        const largura = papel.clientWidth - 2 * parseFloat(getComputedStyle(papel).paddingLeft);
        folha.style.width = '210mm';
        folha.style.zoom = zoom.value === 'auto' ? Math.min(1, largura / folha.offsetWidth) : Number(zoom.value) / 100;
    }
    zoom.addEventListener('change', ajustarZoom);
    new ResizeObserver(ajustarZoom).observe(papel);
    ajustarZoom();

    function atualizarBarra(destacar = true) {
        const estilo = formatosProva[parte.value] || {};
        formatos.value = JSON.stringify(formatosProva);
        barra.querySelectorAll('[data-estilo]').forEach(controle => {
            const valor = estilo[controle.dataset.estilo] || '';
            if (controle.tagName === 'SELECT') controle.value = valor;
            else controle.setAttribute('aria-pressed', String(controle.value === valor));
        });
        folha.querySelectorAll('.parte-ativa').forEach(el => el.classList.remove('parte-ativa'));
        if (destacar) {
            folha.querySelectorAll(partesProva[parte.value]).forEach(el => el.classList.add('parte-ativa'));
        }
    }
    function selecionarParte(evento) {
        for (const [nome, seletor] of Object.entries(partesProva)) {
            if (evento.target.closest(seletor)) {
                parte.value = nome;
                atualizarBarra();
                return;
            }
        }
    }
    folha.addEventListener('click', selecionarParte);
    folha.addEventListener('focusin', selecionarParte);
    parte.addEventListener('change', () => {
        atualizarBarra();
        const alvo = [...folha.querySelectorAll(partesProva[parte.value])].find(el => el.offsetHeight);
        if (alvo) alvo.scrollIntoView({block: 'center', inline: 'nearest'});
    });
    atualizarBarra(false);

    // Captura os controles de conteúdo e a ordem separadamente para preservar os eventos do editor.
    const campos = [...form.querySelectorAll('.js-visual')];
    const listas = [...form.querySelectorAll('ul[data-lista]')];
    function estado() {
        return JSON.stringify({
            valores: campos.map(el => el.type === 'checkbox' ? el.checked : el.value),
            manuais: campos.map(el => el.dataset.manual || ''),
            ordem: listas.map(lista => [...lista.children].map(li => li.dataset.qid)),
            formatos: formatosProva
        });
    }
    const inicial = estado();
    const historico = [inicial];
    let posicao = 0;
    let ultimaEdicao = 0;
    let ultimoCampo = null;
    function atualizarHistorico() {
        desfazer.disabled = posicao === 0;
        refazer.disabled = posicao === historico.length - 1;
        barra.querySelector('.salvar').textContent = historico[posicao] === inicial ? 'Salvar' : 'Salvar •';
    }
    function registrar(campoEditado = null) {
        const novo = estado();
        if (novo === historico[posicao]) return;
        const agora = Date.now();
        historico.splice(posicao + 1);
        if (campoEditado && ultimoCampo === campoEditado && agora - ultimaEdicao < 600 && posicao > 0) {
            historico[posicao] = novo;
        } else {
            historico.push(novo);
            if (historico.length > 60) historico.shift();
            posicao = historico.length - 1;
        }
        ultimaEdicao = agora;
        ultimoCampo = campoEditado;
        atualizarHistorico();
    }
    function restaurar(indice) {
        if (!historico[indice]) return;
        posicao = indice;
        ultimoCampo = null;
        const dados = JSON.parse(historico[indice]);
        campos.forEach((el, i) => {
            if (el.type === 'checkbox') el.checked = dados.valores[i];
            else el.value = dados.valores[i];
            el.dataset.manual = dados.manuais[i];
        });
        listas.forEach((lista, i) => {
            dados.ordem[i].forEach(id => lista.appendChild(lista.querySelector('li[data-qid="' + id + '"]')));
        });
        Object.keys(formatosProva).forEach(nome => delete formatosProva[nome]);
        Object.assign(formatosProva, dados.formatos);
        Object.keys(partesProva).forEach(formatarParte);
        aplicar();
        atualizarBarra();
        atualizarHistorico();
    }
    desfazer.onclick = () => restaurar(posicao - 1);
    refazer.onclick = () => restaurar(posicao + 1);
    atualizarHistorico();

    function aplicarEstilo() {
        formatarParte(parte.value);
        atualizarBarra();
        aplicar();
        registrar();
    }
    barra.querySelectorAll('[data-estilo]').forEach(controle => {
        const botao = controle.tagName === 'BUTTON';
        controle.addEventListener(botao ? 'click' : 'change', () => {
            const estilo = formatosProva[parte.value] ||= {};
            const chave = controle.dataset.estilo;
            if (!controle.value || (botao && estilo[chave] === controle.value)) delete estilo[chave];
            else estilo[chave] = controle.value;
            aplicarEstilo();
        });
    });
    document.getElementById('limpar-estilo').onclick = () => {
        delete formatosProva[parte.value];
        aplicarEstilo();
    };
    document.getElementById('modelo-prova').onchange = function () {
        if (!this.value) return;
        const ajustes = modelos[this.value];
        campos.forEach(el => {
            if (!Object.hasOwn(ajustes, el.name)) return;
            if (el.type === 'checkbox') el.checked = ajustes[el.name];
            else el.value = ajustes[el.name];
        });
        this.value = '';
        globalImg.dispatchEvent(new Event('input', {bubbles: true}));
    };
    form.addEventListener('input', e => registrar(e.target));
    form.addEventListener('change', () => registrar());
    form.addEventListener('click', e => {
        if (e.target.closest('.js-mover, .js-todas')) registrar();
    });
    document.addEventListener('keydown', e => {
        if (!e.ctrlKey && !e.metaKey) return;
        const tecla = e.key.toLowerCase();
        if (tecla === 's') {
            e.preventDefault();
            form.requestSubmit(form.querySelector('.salvar'));
        } else if (['b', 'i', 'u'].includes(tecla) && form.contains(e.target)) {
            e.preventDefault();
            barra.querySelector('[value="' + ({b: 'bold', i: 'italic', u: 'underline'})[tecla] + '"]').click();
        } else if ((tecla === 'z' || tecla === 'y') && !e.target.isContentEditable && form.contains(e.target)) {
            e.preventDefault();
            restaurar(posicao + (tecla === 'y' || e.shiftKey ? 1 : -1));
        }
    });
