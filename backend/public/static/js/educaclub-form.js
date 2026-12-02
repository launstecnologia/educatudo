(function () {
    function sincronizar(form) {
        var marcado = form.querySelector('input[name="alcance"]:checked');
        var alcance = marcado ? marcado.value : 'turma';
        form.querySelectorAll('[data-painel]').forEach(function (painel) {
            var ativo = painel.getAttribute('data-painel') === alcance;
            painel.classList.toggle('is-on', ativo);
            painel.querySelectorAll('input, select, textarea').forEach(function (campo) {
                campo.disabled = !ativo;
            });
        });
    }

    document.querySelectorAll('[data-educaclub-form]').forEach(function (form) {
        if (form.getAttribute('data-pronto') === '1') {
            return;
        }
        form.setAttribute('data-pronto', '1');
        sincronizar(form);
        form.addEventListener('change', function (evento) {
            if (evento.target && evento.target.name === 'alcance') {
                sincronizar(form);
            }
        });
        var fotos = form.querySelector('#fotos');
        var previa = form.querySelector('#ec-fotos-previa');
        if (!fotos || !previa) {
            return;
        }
        fotos.addEventListener('change', function () {
            previa.replaceChildren();
            Array.prototype.forEach.call(fotos.files || [], function (arquivo) {
                if (!arquivo.type || arquivo.type.indexOf('image/') !== 0) {
                    return;
                }
                var img = document.createElement('img');
                img.alt = '';
                img.src = URL.createObjectURL(arquivo);
                previa.appendChild(img);
            });
        });
    });

    document.querySelectorAll('[data-carrossel]').forEach(function (caixa) {
        if (caixa.getAttribute('data-pronto') === '1') {
            return;
        }
        caixa.setAttribute('data-pronto', '1');
        var faixa = caixa.querySelector('.ec-faixa');
        var indice = caixa.querySelector('[data-indice]');
        if (!faixa) {
            return;
        }
        var atualizar = function () {
            if (!indice) {
                return;
            }
            var largura = faixa.clientWidth || 1;
            var pagina = Math.round(faixa.scrollLeft / largura) + 1;
            var total = faixa.children.length;
            indice.textContent = pagina + ' / ' + total;
        };
        caixa.querySelectorAll('[data-passo]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                var direcao = botao.getAttribute('data-passo') === 'prox' ? 1 : -1;
                faixa.scrollBy({ left: direcao * faixa.clientWidth, behavior: 'smooth' });
            });
        });
        faixa.addEventListener('scroll', atualizar);
        atualizar();
    });
})();
