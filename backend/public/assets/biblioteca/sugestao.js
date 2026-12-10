(() => {
    const bloco = document.getElementById('ficha-catalogo');
    const botao = document.getElementById('sugerir-classificacao');
    if (!bloco || !botao) return;
    const form = bloco.closest('form');
    const campos = form.elements;
    const aviso = document.getElementById('origem-classificacao');
    const origem = campos.origem_classificacao;
    const nomes = ['autor_entrada', 'cdd', 'cdu', 'cutter'];
    function manual() {
        if (origem) origem.value = 'manual';
        if (aviso) aviso.textContent = 'preenchido manualmente';
    }
    nomes.forEach((nome) => {
        campos.namedItem(nome)?.addEventListener('input', manual);
    });
    campos.classificacao_id?.addEventListener('change', manual);
    botao.addEventListener('click', async () => {
        botao.disabled = true;
        if (aviso) aviso.textContent = 'Buscando sugestão…';
        const dados = new FormData();
        dados.set('_token', campos._token.value);
        ['titulo', 'subtitulo', 'isbn', 'autores', 'editora_nome', 'categoria_nome', 'descricao', 'autor_entrada', 'cdd', 'cutter', 'classificacao_id'].forEach((nome) => {
            const campo = campos.namedItem(nome);
            if (campo) dados.set(nome, campo.value);
        });
        try {
            const resposta = await fetch(bloco.dataset.url, {method: 'POST', body: dados, headers: {Accept: 'application/json'}});
            const json = await resposta.json();
            if (json.erro) {
                if (aviso) aviso.textContent = json.erro;
                return;
            }
            nomes.forEach((nome) => {
                const campo = campos.namedItem(nome);
                if (campo && !campo.value && json[nome]) campo.value = json[nome];
            });
            const seletor = campos.classificacao_id;
            if (seletor && !seletor.value && json.classificacao_id) seletor.value = String(json.classificacao_id);
            if (json.origem_classificacao && origem && !origem.value) origem.value = json.origem_classificacao;
            if (aviso) aviso.textContent = json.aviso || json.origem_rotulo || 'Confira antes de salvar.';
        } catch {
            if (aviso) aviso.textContent = 'Não foi possível sugerir agora.';
        } finally {
            botao.disabled = false;
        }
    });
})();
