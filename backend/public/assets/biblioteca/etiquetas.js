(() => {
    // Seleção dos exemplares na tela de etiquetas (sem onclick inline: a CSP do painel bloqueia).
    const form = document.getElementById('etiquetas-selecao');
    if (!form) return;
    const caixas = () => [...form.querySelectorAll('[data-ex]')];
    const geral = form.querySelector('[data-marcar-todos]');
    const contagem = form.querySelector('[data-contagem]');
    function atualizar() {
        const total = caixas().length;
        const marcados = caixas().filter(c => c.checked).length;
        if (geral) {
            geral.checked = total > 0 && marcados === total;
            geral.indeterminate = marcados > 0 && marcados < total;
        }
        if (contagem) contagem.textContent = marcados ? marcados + ' selecionado(s)' : '';
    }
    function marcar(valor) {
        caixas().forEach(c => { c.checked = valor; });
        atualizar();
    }
    geral?.addEventListener('change', () => marcar(geral.checked));
    form.querySelector('[data-marcar="todos"]')?.addEventListener('click', () => marcar(true));
    form.querySelector('[data-marcar="nenhum"]')?.addEventListener('click', () => marcar(false));
    form.addEventListener('change', e => { if (e.target.matches('[data-ex]')) atualizar(); });
    atualizar();
})();
