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

    function montarFotos(form) {
        var fotos = form.querySelector('#fotos');
        var previa = form.querySelector('#ec-fotos-previa');
        var faixa = form.querySelector('#ec-faixa');
        var removidas = form.querySelector('#ec-remover');
        var resumo = form.querySelector('[data-fotos-resumo]');
        var zona = form.querySelector('[data-soltar]');
        var origem = document.getElementById('ec-fotos-salvas');
        if (!fotos || !previa || !faixa || !removidas) {
            return;
        }
        var fila = [];
        if (origem) {
            try {
                JSON.parse(origem.textContent || '[]').forEach(function (item) {
                    if (item && item.id && item.src) {
                        fila.push({ tipo: 'salva', id: item.id, src: item.src });
                    }
                });
            } catch (e) {
                fila = [];
            }
        }

        function desenhar() {
            previa.replaceChildren();
            fila.forEach(function (item, indice) {
                var cartao = document.createElement('div');
                cartao.className = 'ec-foto' + (indice === 0 ? ' is-capa' : '');
                cartao.draggable = true;
                cartao.setAttribute('data-i', String(indice));
                var img = document.createElement('img');
                img.alt = '';
                img.src = item.tipo === 'nova' ? item.url : item.src;
                var selo = document.createElement('span');
                selo.className = 'ec-foto-selo';
                selo.textContent = String(indice + 1);
                var tirar = document.createElement('button');
                tirar.type = 'button';
                tirar.className = 'ec-foto-tirar';
                tirar.setAttribute('aria-label', 'Remover foto');
                tirar.textContent = '×';
                tirar.addEventListener('pointerdown', function (evento) {
                    evento.stopPropagation();
                });
                tirar.addEventListener('click', function (evento) {
                    evento.preventDefault();
                    evento.stopPropagation();
                    if (item.tipo === 'salva') {
                        var oculto = document.createElement('input');
                        oculto.type = 'hidden';
                        oculto.name = 'remover_midia[]';
                        oculto.value = String(item.id);
                        removidas.appendChild(oculto);
                    } else if (item.url) {
                        URL.revokeObjectURL(item.url);
                    }
                    fila.splice(indice, 1);
                    desenhar();
                });
                cartao.addEventListener('dragstart', function (evento) {
                    cartao.classList.add('is-dragging');
                    evento.dataTransfer.effectAllowed = 'move';
                    evento.dataTransfer.setData('text/plain', String(indice));
                });
                cartao.addEventListener('dragend', function () {
                    var ordem = [];
                    previa.querySelectorAll('.ec-foto').forEach(function (el) {
                        var atual = fila[Number(el.getAttribute('data-i'))];
                        if (atual) {
                            ordem.push(atual);
                        }
                    });
                    if (ordem.length === fila.length) {
                        fila = ordem;
                    }
                    desenhar();
                });
                cartao.addEventListener('dragover', function (evento) {
                    evento.preventDefault();
                    var arrastado = previa.querySelector('.ec-foto.is-dragging');
                    if (!arrastado || arrastado === cartao) {
                        return;
                    }
                    var rect = cartao.getBoundingClientRect();
                    var antes = evento.clientX < rect.left + rect.width / 2;
                    previa.insertBefore(arrastado, antes ? cartao : cartao.nextSibling);
                });
                cartao.appendChild(img);
                cartao.appendChild(selo);
                cartao.appendChild(tirar);
                previa.appendChild(cartao);
            });
            if (resumo) {
                resumo.hidden = fila.length === 0;
                resumo.textContent = fila.length === 1
                    ? '1 foto na publicação'
                    : fila.length + ' fotos na publicação';
            }
        }

        function acrescentar(lista) {
            Array.prototype.forEach.call(lista || [], function (arquivo) {
                if (!arquivo.type || arquivo.type.indexOf('image/') !== 0) {
                    return;
                }
                fila.push({ tipo: 'nova', file: arquivo, url: URL.createObjectURL(arquivo) });
            });
            fotos.value = '';
            desenhar();
        }

        fotos.addEventListener('change', function () {
            acrescentar(fotos.files);
        });
        if (zona) {
            fotos.addEventListener('dragover', function (evento) {
                evento.preventDefault();
                zona.classList.add('is-over');
            });
            fotos.addEventListener('dragleave', function () {
                zona.classList.remove('is-over');
            });
            fotos.addEventListener('drop', function () {
                zona.classList.remove('is-over');
            });
        }
        form.addEventListener('submit', function () {
            var dados = new DataTransfer();
            var indiceNova = 0;
            faixa.replaceChildren();
            fila.forEach(function (item) {
                var campo = document.createElement('input');
                campo.type = 'hidden';
                campo.name = 'faixa[]';
                if (item.tipo === 'nova') {
                    dados.items.add(item.file);
                    campo.value = 'nova:' + indiceNova;
                    indiceNova += 1;
                } else {
                    campo.value = 'salva:' + item.id;
                }
                faixa.appendChild(campo);
            });
            fotos.files = dados.files;
        });
        desenhar();
    }

    function montarAlunos(form) {
        var caixa = form.querySelector('[data-alunos]');
        if (!caixa) {
            return;
        }
        var campo = caixa.querySelector('[data-busca-aluno]');
        var contagem = caixa.querySelector('[data-contagem]');
        var linhas = caixa.querySelectorAll('.ec-aluno');
        var grupos = caixa.querySelectorAll('[data-grupo]');

        function atualizar() {
            var termo = campo ? campo.value.trim().toLocaleLowerCase('pt-BR') : '';
            var marcados = 0;
            linhas.forEach(function (linha) {
                var nome = linha.getAttribute('data-nome') || '';
                var visivel = termo === '' || nome.indexOf(termo) !== -1;
                linha.classList.toggle('is-off', !visivel);
                if (linha.querySelector('input').checked) {
                    marcados += 1;
                }
            });
            grupos.forEach(function (grupo) {
                var visiveis = grupo.querySelectorAll('.ec-aluno:not(.is-off)');
                grupo.classList.toggle('is-off', visiveis.length === 0);
                var grupoBox = grupo.querySelector('[data-marcar-grupo]');
                if (!grupoBox) {
                    return;
                }
                var checados = 0;
                visiveis.forEach(function (linha) {
                    if (linha.querySelector('input').checked) {
                        checados += 1;
                    }
                });
                grupoBox.checked = visiveis.length > 0 && checados === visiveis.length;
                grupoBox.indeterminate = checados > 0 && checados < visiveis.length;
            });
            if (contagem) {
                contagem.textContent = marcados === 1 ? '1 marcado' : marcados + ' marcados';
            }
        }

        if (campo) {
            campo.addEventListener('input', atualizar);
        }
        caixa.addEventListener('change', function (evento) {
            var alvo = evento.target;
            if (alvo && alvo.hasAttribute('data-marcar-grupo')) {
                var grupo = alvo.closest('[data-grupo]');
                grupo.querySelectorAll('.ec-aluno:not(.is-off) input').forEach(function (input) {
                    input.checked = alvo.checked;
                });
            }
            atualizar();
        });
        var marcar = caixa.querySelector('[data-marcar]');
        var limpar = caixa.querySelector('[data-limpar]');
        if (marcar) {
            marcar.addEventListener('click', function () {
                linhas.forEach(function (linha) {
                    if (!linha.classList.contains('is-off')) {
                        linha.querySelector('input').checked = true;
                    }
                });
                atualizar();
            });
        }
        if (limpar) {
            limpar.addEventListener('click', function () {
                linhas.forEach(function (linha) {
                    linha.querySelector('input').checked = false;
                });
                atualizar();
            });
        }
        atualizar();
    }

    function abrirGaveta() {
        var raiz = document.querySelector('[data-ec-drawer]');
        if (!raiz) {
            return;
        }
        raiz.hidden = false;
        raiz.classList.add('is-open');
        document.body.style.overflow = 'hidden';
    }

    function fecharGaveta() {
        var raiz = document.querySelector('[data-ec-drawer]');
        if (!raiz) {
            return;
        }
        raiz.hidden = true;
        raiz.classList.remove('is-open');
        document.body.style.overflow = '';
        if (window.history && window.history.replaceState) {
            try {
                var url = new URL(window.location.href);
                if (url.searchParams.has('novo') || url.searchParams.has('editar')) {
                    url.searchParams.delete('novo');
                    url.searchParams.delete('editar');
                    window.history.replaceState({}, '', url.pathname + (url.search ? url.search : '') + url.hash);
                }
            } catch (e) {
                /* ignore */
            }
        }
    }

    document.querySelectorAll('[data-ec-abrir]').forEach(function (botao) {
        botao.addEventListener('click', function (evento) {
            evento.preventDefault();
            var form = document.querySelector('[data-educaclub-form]');
            var editando = form && String(form.getAttribute('action') || '').indexOf('/atualizar') !== -1;
            var novoUrl = botao.getAttribute('data-ec-novo-url');
            if (editando && novoUrl) {
                window.location.href = novoUrl;
                return;
            }
            abrirGaveta();
        });
    });
    document.querySelectorAll('[data-ec-fechar]').forEach(function (el) {
        el.addEventListener('click', function (evento) {
            evento.preventDefault();
            fecharGaveta();
        });
    });
    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape') {
            var raiz = document.querySelector('[data-ec-drawer]');
            if (raiz && !raiz.hidden) {
                fecharGaveta();
            }
        }
    });
    var gavetaAberta = document.querySelector('[data-ec-drawer]:not([hidden])');
    if (gavetaAberta) {
        document.body.style.overflow = 'hidden';
    }

    function avisoPublico(form) {
        var marcado = form.querySelector('input[name="alcance"]:checked');
        var alcance = marcado ? marcado.value : 'turma';
        if (alcance === 'escola') {
            return '';
        }
        var painel = form.querySelector('[data-painel="' + alcance + '"]');
        if (!painel || painel.querySelector('input[type="checkbox"]:checked')) {
            return '';
        }
        var textos = {
            turma: 'Marque pelo menos uma turma.',
            serie: 'Marque a série.',
            curso: 'Marque o curso.',
            etapa: 'Marque a etapa.',
            aluno: 'Marque o aluno.'
        };
        return textos[alcance] || 'Selecione o público da publicação.';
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
        montarFotos(form);
        montarAlunos(form);
        form.addEventListener('submit', function (evento) {
            var texto = avisoPublico(form);
            var caixa = form.querySelector('[data-ec-aviso]');
            if (!texto) {
                if (caixa) {
                    caixa.hidden = true;
                }
                return;
            }
            evento.preventDefault();
            if (!caixa) {
                return;
            }
            caixa.hidden = false;
            caixa.textContent = texto;
            caixa.scrollIntoView({ block: 'nearest' });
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
