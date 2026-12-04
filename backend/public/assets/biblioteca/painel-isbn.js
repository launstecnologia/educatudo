(() => {
    const painel = document.getElementById('painel-identificacao');
    const abrir = document.getElementById('abrir-identificacao');
    const isbn = document.getElementById('isbn');
    const leitura = document.getElementById('isbn-painel');
    function mostrar() {
        leitura.value = isbn.value;
        if (!painel.open) painel.showModal();
    }
    abrir.addEventListener('click', mostrar);
    painel.querySelectorAll('[data-fechar]').forEach(botao => {
        botao.addEventListener('click', () => painel.close());
    });
    painel.addEventListener('click', e => {
        if (e.target === painel && e.clientX < painel.getBoundingClientRect().left) painel.close();
    });
    painel.addEventListener('close', () => {
        isbn.form.dispatchEvent(new Event('parar-camera'));
        abrir.focus({preventScroll:true});
    });
    leitura.addEventListener('input', () => { isbn.value = leitura.value; });
    leitura.addEventListener('keydown', e => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const buscar = document.getElementById('buscar-isbn');
        if (buscar) buscar.click();
        else painel.close();
    });
    isbn.addEventListener('input', () => { leitura.value = isbn.value; });
    isbn.addEventListener('leitura-biblioteca', mostrar);
    painel.addEventListener('mostrar-identificacao', mostrar);
    if (painel.querySelector('[data-receptor][open]')) mostrar();
})();
