/**
 * Financeiro > Configurações (abas Juros, Multa, Descontos, Mensagens e Régua de cobrança).
 * Sem dependências, exceto o CKEditor 5 na aba Mensagens quando o canal é e-mail.
 * Os dados vêm do <script type="application/json" id="fin-cfg-dados"> da view.
 */
(function () {
    'use strict';

    var dadosEl = document.getElementById('fin-cfg-dados');
    var dados = {};
    try {
        dados = dadosEl ? JSON.parse(dadosEl.textContent || '{}') : {};
    } catch (e) {
        dados = {};
    }

    function escapar(texto) {
        return String(texto)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function dinheiro(valor) {
        return 'R$ ' + valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    /** Troca {variavel} pelo exemplo. Variável desconhecida fica como está. */
    function aplicarExemplos(texto, escaparValores) {
        var exemplos = dados.exemplos || {};
        return String(texto).replace(/\{([a-z_]+)\}/g, function (inteiro, chave) {
            if (!Object.prototype.hasOwnProperty.call(exemplos, chave)) {
                return inteiro;
            }
            return escaparValores ? escapar(exemplos[chave]) : exemplos[chave];
        });
    }

    // ── Toggles (.lx-flag) ───────────────────────────────────────────────────
    document.querySelectorAll('.lx-flag').forEach(function (rotulo) {
        var campo = rotulo.querySelector('input[type="checkbox"]');
        if (!campo) {
            return;
        }
        campo.addEventListener('change', function () {
            rotulo.classList.toggle('is-on', campo.checked);
        });
    });

    // ── Confirmação antes de ações destrutivas ───────────────────────────────
    document.querySelectorAll('[data-confirmar]').forEach(function (botao) {
        botao.addEventListener('click', function (evento) {
            if (!window.confirm(botao.getAttribute('data-confirmar'))) {
                evento.preventDefault();
            }
        });
    });

    // ── Simulador de juros e multa ───────────────────────────────────────────
    (function simulador() {
        var raiz = document.querySelector('[data-simulador]');
        if (!raiz) {
            return;
        }
        var campoDias = raiz.querySelector('[data-sim-dias]');
        var valorBase = parseFloat(raiz.getAttribute('data-valor')) || 1000;
        var juros = parseFloat(raiz.getAttribute('data-juros')) || 0;
        var multa = parseFloat(raiz.getAttribute('data-multa')) || 0;

        function numero(texto) {
            var n = parseFloat(String(texto).replace(',', '.'));
            return isFinite(n) && n >= 0 ? n : 0;
        }

        function atualizar() {
            var dias = Math.max(0, Math.floor(numero(campoDias.value)));
            var valorMulta = Math.round(valorBase * (multa / 100) * 100) / 100;
            var valorJuros = Math.round(valorBase * (juros / 100 / 30) * dias * 100) / 100;
            raiz.querySelector('[data-sim-multa]').textContent = dinheiro(valorMulta);
            raiz.querySelector('[data-sim-juros]').textContent = dinheiro(valorJuros);
            raiz.querySelector('[data-sim-total]').textContent = dinheiro(valorBase + valorMulta + valorJuros);
        }

        document.querySelectorAll('[data-sim-origem]').forEach(function (campo) {
            campo.addEventListener('input', function () {
                if (campo.getAttribute('data-sim-origem') === 'juros') {
                    juros = numero(campo.value);
                } else {
                    multa = numero(campo.value);
                }
                atualizar();
            });
        });
        campoDias.addEventListener('input', atualizar);
        atualizar();
    })();

    // ── Exemplo do desconto de pontualidade ──────────────────────────────────
    (function descontos() {
        var pct = document.querySelector('[data-desc-pct]');
        var dia = document.querySelector('[data-desc-dia]');
        var texto = document.querySelector('[data-desc-texto]');
        if (!pct || !dia || !texto) {
            return;
        }
        function atualizar() {
            var p = parseFloat(String(pct.value).replace(',', '.')) || 0;
            var d = parseInt(dia.value, 10) || 0;
            if (p <= 0) {
                texto.textContent = 'Sem desconto de pontualidade.';
                return;
            }
            var desconto = Math.round(1000 * (p / 100) * 100) / 100;
            texto.textContent = 'Uma parcela de ' + dinheiro(1000) + ' paga até o dia ' + d +
                ' do mês custa ' + dinheiro(1000 - desconto) + ' (desconto de ' + dinheiro(desconto) + ').';
        }
        pct.addEventListener('input', atualizar);
        dia.addEventListener('input', atualizar);
        atualizar();
    })();

    // ── Mensagens (WhatsApp, SMS, e-mail) ────────────────────────────────────
    (function mensagens() {
        var formulario = document.querySelector('[data-mensagem-form]');
        if (!formulario) {
            return;
        }
        var canal = dados.canal;
        var corpo = formulario.querySelector('[data-mensagem-corpo]');
        var assunto = formulario.querySelector('[data-mensagem-assunto]');
        var previa = formulario.querySelector('[data-previa]');
        var previaAssunto = formulario.querySelector('[data-previa-assunto]');
        var contadorSms = formulario.querySelector('[data-contador-sms]');
        var editor = null;

        function textoDoCorpo() {
            return editor ? editor.getData() : corpo.value;
        }

        /** WhatsApp: *negrito*, _itálico_, ~tachado~ e ```mono```, sobre texto já escapado. */
        function formatarWhatsapp(texto) {
            var html = escapar(aplicarExemplos(texto, false));
            html = html
                .replace(/```([\s\S]+?)```/g, '<code>$1</code>')
                .replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>')
                .replace(/(^|[^\w])_([^_\n]+)_(?!\w)/g, '$1<em>$2</em>')
                .replace(/~([^~\n]+)~/g, '<s>$1</s>');
            return html.replace(/\n/g, '<br>');
        }

        function atualizarPrevia() {
            if (!previa) {
                return;
            }
            var texto = textoDoCorpo();
            if (canal === 'email') {
                // getData() vem do modelo do CKEditor (só tags permitidas); sem editor, mostra como texto.
                previa.innerHTML = editor ? aplicarExemplos(texto, true) : escapar(texto).replace(/\n/g, '<br>');
                if (previaAssunto && assunto) {
                    previaAssunto.textContent = aplicarExemplos(assunto.value, false);
                }
            } else if (canal === 'sms') {
                var renderizado = aplicarExemplos(texto, false);
                previa.textContent = renderizado;
                if (contadorSms) {
                    var limite = parseInt(contadorSms.getAttribute('data-limite'), 10) || 160;
                    var total = renderizado.length;
                    contadorSms.textContent = total + ' / ' + limite + ' caracteres (com dados de exemplo)';
                    contadorSms.style.color = total > limite ? '#dc2626' : '#059669';
                }
            } else {
                previa.innerHTML = formatarWhatsapp(texto);
            }
        }

        // Inserção de variável na posição do cursor
        function inserirNoTextarea(campo, texto) {
            var inicio = campo.selectionStart;
            var fim = campo.selectionEnd;
            if (typeof inicio !== 'number') {
                campo.value += texto;
            } else {
                campo.value = campo.value.slice(0, inicio) + texto + campo.value.slice(fim);
                campo.selectionStart = campo.selectionEnd = inicio + texto.length;
            }
            campo.focus();
            campo.dispatchEvent(new Event('input', { bubbles: true }));
        }

        function inserirVariavel(chave) {
            var marcador = '{' + chave + '}';
            if (assunto && document.activeElement === assunto) {
                inserirNoTextarea(assunto, marcador);
                return;
            }
            if (editor) {
                var ehLink = dados.variaveis && dados.variaveis[chave] && dados.variaveis[chave].link;
                editor.editing.view.focus();
                if (ehLink) {
                    // Sem seleção, o comando insere o próprio texto já como link; com seleção, vira o link dela.
                    editor.execute('link', marcador);
                } else {
                    editor.model.change(function (escritor) {
                        editor.model.insertContent(escritor.createText(marcador));
                    });
                }
                return;
            }
            inserirNoTextarea(corpo, marcador);
        }

        formulario.querySelectorAll('[data-variavel]').forEach(function (botao) {
            // mousedown sem foco: o cursor continua onde estava no texto
            botao.addEventListener('mousedown', function (evento) { evento.preventDefault(); });
            botao.addEventListener('click', function () {
                inserirVariavel(botao.getAttribute('data-variavel'));
            });
        });

        // Formatação do WhatsApp (envolve a seleção com o marcador)
        formulario.querySelectorAll('[data-formato]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                var marcador = botao.getAttribute('data-formato');
                var inicio = corpo.selectionStart;
                var fim = corpo.selectionEnd;
                var selecionado = corpo.value.slice(inicio, fim);
                corpo.value = corpo.value.slice(0, inicio) + marcador + selecionado + marcador + corpo.value.slice(fim);
                var cursor = selecionado === '' ? inicio + marcador.length : fim + marcador.length * 2;
                corpo.focus();
                corpo.selectionStart = corpo.selectionEnd = cursor;
                corpo.dispatchEvent(new Event('input', { bubbles: true }));
            });
        });

        corpo.addEventListener('input', atualizarPrevia);
        if (assunto) {
            assunto.addEventListener('input', atualizarPrevia);
        }

        if (canal === 'email' && typeof window.ClassicEditor !== 'undefined') {
            window.ClassicEditor.create(corpo, {
                toolbar: ['heading', '|', 'bold', 'italic', 'underline', '|', 'link', 'bulletedList', 'numberedList', '|', 'blockQuote', '|', 'undo', 'redo'],
                heading: {
                    options: [
                        { model: 'paragraph', title: 'Parágrafo', class: 'ck-heading_paragraph' },
                        { model: 'heading2', view: 'h2', title: 'Título', class: 'ck-heading_heading2' },
                        { model: 'heading3', view: 'h3', title: 'Subtítulo', class: 'ck-heading_heading3' }
                    ]
                },
                link: { addTargetToExternalLinks: false },
                language: 'pt-br'
            }).then(function (instancia) {
                editor = instancia;
                editor.model.document.on('change:data', atualizarPrevia);
                atualizarPrevia();
            }).catch(function (erro) {
                console.error(erro);
                atualizarPrevia();
            });
        }
        atualizarPrevia();
    })();

    // ── Régua de cobrança ────────────────────────────────────────────────────
    (function regua() {
        var formulario = document.querySelector('[data-regua]');
        if (!formulario) {
            return;
        }
        var modelo = document.getElementById('fin-template-etapa');
        var proximo = formulario.querySelector('[data-proximo-indice]');
        var linhaDoTempo = formulario.querySelector('[data-linha-do-tempo]');
        var nomesCanais = { whatsapp: 'WhatsApp', sms: 'SMS', email: 'E-mail' };

        function legenda(linha) {
            var campo = linha.querySelector('[data-etapa-dias]');
            var alvo = linha.querySelector('[data-etapa-legenda]');
            var antes = alvo.getAttribute('data-sentido') === 'antes';
            var dias = parseInt(campo.value, 10);
            if (isNaN(dias)) {
                alvo.textContent = antes ? 'dia(s) antes do vencimento' : 'dia(s) depois do vencimento';
            } else if (antes && dias === 0) {
                alvo.textContent = 'no dia do vencimento';
            } else if (dias === 1) {
                alvo.textContent = antes ? 'dia antes do vencimento' : 'dia depois do vencimento';
            } else {
                alvo.textContent = antes ? 'dias antes do vencimento' : 'dias depois do vencimento';
            }
        }

        function atualizarVazio(cartao) {
            var vazio = cartao.querySelector('[data-etapas-vazio]');
            var total = cartao.querySelectorAll('[data-etapa]').length;
            if (vazio) {
                vazio.hidden = total > 0;
            }
        }

        function criarElemento(tag, classe, texto) {
            var el = document.createElement(tag);
            if (classe) {
                el.className = classe;
            }
            if (texto !== undefined) {
                el.textContent = texto;
            }
            return el;
        }

        function atualizarLinhaDoTempo() {
            if (!linhaDoTempo) {
                return;
            }
            var eventos = [];
            formulario.querySelectorAll('[data-regua-tipo]').forEach(function (cartao) {
                var tipo = cartao.getAttribute('data-regua-tipo');
                var info = (dados.tipos || {})[tipo] || { rotulo: tipo, sentido: 'antes' };
                cartao.querySelectorAll('[data-etapa]').forEach(function (linha) {
                    if (!linha.querySelector('[data-etapa-ativa]').checked) {
                        return;
                    }
                    var dias = parseInt(linha.querySelector('[data-etapa-dias]').value, 10);
                    if (isNaN(dias) || dias < 0) {
                        return;
                    }
                    var canais = [];
                    linha.querySelectorAll('[data-etapa-canal]').forEach(function (c) {
                        if (c.checked) {
                            canais.push(nomesCanais[c.getAttribute('data-etapa-canal')]);
                        }
                    });
                    eventos.push({
                        deslocamento: info.sentido === 'antes' ? -dias : dias,
                        tipo: info.rotulo,
                        sentido: info.sentido,
                        canais: canais.length ? canais.join(', ') : 'nenhum canal'
                    });
                });
            });
            eventos.push({ deslocamento: 0, vencimento: true });
            eventos.sort(function (a, b) {
                if (a.deslocamento !== b.deslocamento) {
                    return a.deslocamento - b.deslocamento;
                }
                return (a.vencimento ? 1 : 0) - (b.vencimento ? 1 : 0);
            });

            linhaDoTempo.textContent = '';
            eventos.forEach(function (evento) {
                var item = criarElemento('li', 'flex flex-wrap items-center gap-3 text-sm');
                if (evento.vencimento) {
                    item.appendChild(criarElemento('span', 'inline-block w-28 font-semibold text-gray-900', 'Vencimento'));
                    item.appendChild(criarElemento('span', 'rounded-full bg-gray-900 px-3 py-0.5 text-white text-xs font-semibold', 'Dia do vencimento'));
                } else {
                    var d = Math.abs(evento.deslocamento);
                    var quando = d === 0 ? 'No dia' : d + (d === 1 ? ' dia ' : ' dias ') + (evento.sentido === 'antes' ? 'antes' : 'depois');
                    item.appendChild(criarElemento('span', 'inline-block w-28 text-gray-600', quando));
                    item.appendChild(criarElemento('span',
                        'rounded-full px-3 py-0.5 text-xs font-semibold ' + (evento.sentido === 'antes' ? 'bg-blue-100 text-blue-700' : 'bg-red-100 text-red-700'),
                        evento.tipo));
                    item.appendChild(criarElemento('span', 'text-gray-500', evento.canais));
                }
                linhaDoTempo.appendChild(item);
            });
            if (eventos.length === 1) {
                linhaDoTempo.appendChild(criarElemento('li', 'text-sm text-gray-500', 'Nenhuma etapa ativa: nada será enviado.'));
            }
        }

        function ligarLinha(linha) {
            var flag = linha.querySelector('.lx-flag');
            var ativa = linha.querySelector('[data-etapa-ativa]');
            if (flag && ativa) {
                ativa.addEventListener('change', function () { flag.classList.toggle('is-on', ativa.checked); });
            }
            legenda(linha);
        }

        formulario.querySelectorAll('[data-etapa]').forEach(ligarLinha);
        formulario.querySelectorAll('[data-regua-tipo]').forEach(atualizarVazio);

        formulario.addEventListener('input', function (evento) {
            if (evento.target.matches('[data-etapa-dias]')) {
                legenda(evento.target.closest('[data-etapa]'));
            }
            atualizarLinhaDoTempo();
        });
        formulario.addEventListener('change', atualizarLinhaDoTempo);

        formulario.addEventListener('click', function (evento) {
            var remover = evento.target.closest('[data-remover-etapa]');
            if (remover) {
                var cartao = remover.closest('[data-regua-tipo]');
                remover.closest('[data-etapa]').remove();
                atualizarVazio(cartao);
                atualizarLinhaDoTempo();
                return;
            }
            var adicionar = evento.target.closest('[data-adicionar-etapa]');
            if (adicionar && modelo) {
                var tipo = adicionar.getAttribute('data-adicionar-etapa');
                var origem = modelo.content.querySelector('[data-template-tipo="' + tipo + '"]');
                var cartaoTipo = formulario.querySelector('[data-regua-tipo="' + tipo + '"]');
                if (!origem || !cartaoTipo) {
                    return;
                }
                var indice = parseInt(proximo.value, 10) || 0;
                proximo.value = String(indice + 1);
                var wrapper = document.createElement('div');
                wrapper.innerHTML = origem.innerHTML.replace(/__I__/g, String(indice));
                var linha = wrapper.firstElementChild;
                cartaoTipo.querySelector('[data-etapas-lista]').insertBefore(linha, cartaoTipo.querySelector('[data-etapas-vazio]'));
                ligarLinha(linha);
                atualizarVazio(cartaoTipo);
                atualizarLinhaDoTempo();
                var campoDias = linha.querySelector('[data-etapa-dias]');
                campoDias.focus();
                campoDias.select();
            }
        });

        atualizarLinhaDoTempo();
    })();
})();
