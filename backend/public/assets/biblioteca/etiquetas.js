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
        if (contagem) {
            const etiquetas = caixas().filter(c => c.checked).reduce((soma, c) => soma + qtd(c), 0);
            contagem.textContent = marcados ? marcados + ' selecionado(s) · ' + etiquetas + ' etiqueta(s)' : '';
        }
    }
    function campoQtd(caixa) { return caixa.closest('tr')?.querySelector('[data-qtd]'); }
    function qtd(caixa) {
        const campo = campoQtd(caixa);
        if (!campo) return 1;
        const max = parseInt(campo.max, 10) || 10;
        return Math.max(1, Math.min(max, parseInt(campo.value, 10) || 1));
    }
    function marcar(valor) {
        caixas().forEach(c => { c.checked = valor; });
        atualizar();
    }
    geral?.addEventListener('change', () => marcar(geral.checked));
    form.querySelector('[data-marcar="todos"]')?.addEventListener('click', () => marcar(true));
    form.querySelector('[data-marcar="nenhum"]')?.addEventListener('click', () => marcar(false));
    form.addEventListener('change', e => { if (e.target.matches('[data-ex]')) atualizar(); });
    // Mexer na quantidade marca o exemplar e mantém o valor entre 1 e o máximo.
    form.addEventListener('input', e => {
        if (!e.target.matches('[data-qtd]')) return;
        const caixa = e.target.closest('tr')?.querySelector('[data-ex]');
        if (caixa) caixa.checked = true;
        atualizar();
    });
    form.addEventListener('change', e => {
        if (!e.target.matches('[data-qtd]')) return;
        const caixa = e.target.closest('tr')?.querySelector('[data-ex]');
        if (caixa) e.target.value = String(qtd(caixa));
    });
    atualizar();
})();
