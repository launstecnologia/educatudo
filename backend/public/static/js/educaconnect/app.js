(() => {
    const cfg = window.EC_CFG || {};
    if (!cfg.urlBase) return;

    const shell = document.getElementById('ec-shell');
    let historico = null;
    let caixa = null;
    let formTexto = null;
    let textarea = null;
    let btnEnviar = null;
    let listaUl = null;
    let controleUi = null;
    function ligarRefs() {
        historico = document.getElementById('ec-historico');
        caixa = document.getElementById('ec-caixa-mensagens');
        formTexto = document.getElementById('ec-form-texto');
        textarea = document.getElementById('ec-resposta');
        btnEnviar = document.getElementById('ec-btn-enviar');
        listaUl = document.getElementById('ec-lista-ul');
    }
    function chaveRascunho() {
        return 'ec-rascunho-' + String(cfg.conversaId || 0);
    }
    ligarRefs();

    let modo = 'mensagem';
    let editandoId = 0;
    let enviandoTexto = false;
    let enviandoAnexo = false;
    let ocupado = false;
    let repetir = false;
    let encerrado = false;
    let socket;
    let timer;
    let comWebsocket = false;
    let gravando = false;
    let recorder = null;
    let chunks = [];
    let stream = null;

    function novaChave() {
        const bytes = new Uint8Array(16);
        crypto.getRandomValues(bytes);
        return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    }

    function escapar(texto) {
        return String(texto ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function ticksHtml(estado, entrada) {
        if (entrada) return '';
        switch (estado) {
            case 'queued':
            case 'sending':
                return '<i class="fa-regular fa-clock ec-ticks ec-ticks-ok" title="Enviando" aria-label="Enviando"></i>';
            case 'accepted':
            case 'sent':
                return '<i class="fa-solid fa-check ec-ticks ec-ticks-ok" title="Enviada" aria-label="Enviada"></i>';
            case 'delivered':
                return '<i class="fa-solid fa-check-double ec-ticks ec-ticks-ok" title="Entregue" aria-label="Entregue"></i>';
            case 'read':
                return '<i class="fa-solid fa-check-double ec-ticks ec-ticks-lidas" title="Lida" aria-label="Lida"></i>';
            case 'failed':
            case 'unknown':
                return '<i class="fa-solid fa-exclamation ec-ticks ec-ticks-erro" title="Falhou" aria-label="Falhou"></i>';
            default:
                return '';
        }
    }

    function pertoDoFundo() {
        if (!caixa) return true;
        return caixa.scrollHeight - caixa.scrollTop - caixa.clientHeight < 96;
    }

    function rolarFundo(forcar = false) {
        if (!caixa) return;
        if (forcar || pertoDoFundo()) caixa.scrollTop = caixa.scrollHeight;
    }

    function ultimoIdMensagem() {
        let max = 0;
        historico?.querySelectorAll('[data-msg-id]').forEach((el) => {
            const id = Number(el.getAttribute('data-msg-id') || 0);
            if (id > max) max = id;
        });
        return max;
    }

    function idsParaEstado() {
        const ids = [];
        historico?.querySelectorAll('.ec-linha-saida[data-msg-id]').forEach((el) => {
            const estado = el.getAttribute('data-estado') || '';
            if (estado === 'read' || estado === 'failed') return;
            ids.push(el.getAttribute('data-msg-id'));
        });
        return ids.slice(-80).join(',');
    }

    function montarLinha(msg) {
        const tipo = msg.tipo || 'text';
        const corpo = String(msg.corpo || '');
        const autor = String(msg.autor_nome || '');
        const hora = String(msg.hora || '');
        const anexo = msg.anexo || null;

        if (tipo === 'sistema') {
            const linha = document.createElement('div');
            linha.className = 'ec-linha ec-linha-sistema';
            linha.setAttribute('data-msg-id', String(msg.id));
            linha.setAttribute('data-estado', String(msg.estado || ''));
            linha.innerHTML = `<div class="ec-sistema">${escapar(corpo)}${hora ? ' · ' + escapar(hora) : ''}</div>`;
            return linha;
        }

        if (tipo === 'nota_interna') {
            const linha = document.createElement('div');
            linha.className = 'ec-linha ec-linha-nota';
            linha.setAttribute('data-msg-id', String(msg.id));
            linha.setAttribute('data-estado', String(msg.estado || ''));
            linha.innerHTML = `<div class="ec-nota"><p class="ec-nota-titulo">Nota interna${autor ? ' — ' + escapar(autor) : ''}</p><p class="ec-texto">${escapar(corpo)}</p>${hora ? `<span class="ec-meta-hora"><span class="ec-hora">${escapar(hora)}</span></span>` : ''}</div>`;
            return linha;
        }

        const entrada = msg.direcao === 'entrada';
        let midia = '';
        if (tipo === 'image' && anexo) {
            midia = `<a href="${escapar(anexo)}" target="_blank" rel="noopener" class="block"><img src="${escapar(anexo)}" alt="Imagem" class="max-h-64 rounded-md object-contain bg-black/5"></a>`;
        } else if (tipo === 'audio' && anexo) {
            midia = `<audio controls preload="metadata" class="w-56 max-w-full" src="${escapar(anexo)}"></audio>`;
        } else if (tipo === 'video' && anexo) {
            midia = `<video controls preload="metadata" class="max-h-64 rounded-md bg-black max-w-full"><source src="${escapar(anexo)}"></video>`;
        } else if (tipo === 'document' && anexo) {
            midia = `<a href="${escapar(anexo)}" class="inline-flex items-center gap-2 rounded-md bg-black/5 px-3 py-2 text-sm"><i class="fa-solid fa-file-lines"></i> Documento</a>`;
        }
        const temTexto = corpo !== '' && corpo !== 'Anexo';
        const textoHtml = temTexto
            ? `<p class="ec-texto${midia ? ' mt-2' : ''}">${escapar(corpo)}</p>`
            : (tipo === 'text' ? `<p class="ec-texto">${escapar(corpo || tipo)}</p>` : '');
        const autorHtml = (!entrada && autor !== '') ? `<p class="ec-autor">${escapar(autor)}</p>` : '';
        const ticks = ticksHtml(msg.estado || '', entrada);
        const editada = msg.editada ? '<span class="ec-editada">editada</span>' : '';
        const editar = (!entrada && tipo === 'text' && msg.editavel && cfg.podeEnviar)
            ? `<button type="button" class="ec-btn-editar" data-ec-editar="${Number(msg.id)}" title="Editar" aria-label="Editar mensagem"><i class="fa-solid fa-pen" aria-hidden="true"></i></button>`
            : '';
        const linha = document.createElement('div');
        linha.className = 'ec-linha ' + (entrada ? 'ec-linha-entrada' : 'ec-linha-saida');
        linha.setAttribute('data-msg-id', String(msg.id));
        linha.setAttribute('data-estado', String(msg.estado || ''));
        linha.innerHTML = `<div class="ec-bolha">${autorHtml}${midia}${textoHtml}<span class="ec-meta-hora">${editada}${hora ? `<span class="ec-hora">${escapar(hora)}</span>` : ''}${editar}<span class="ec-ticks-wrap">${ticks}</span></span></div>`;
        return linha;
    }

    function atualizarEstado(id, estado) {
        const el = historico?.querySelector(`[data-msg-id="${id}"]`);
        if (!el || !estado) return;
        if (el.getAttribute('data-estado') === estado) return;
        el.setAttribute('data-estado', estado);
        const wrap = el.querySelector('.ec-ticks-wrap');
        if (wrap) wrap.innerHTML = ticksHtml(estado, el.classList.contains('ec-linha-entrada'));
    }

    function inserirMensagem(msg, forcarScroll = false) {
        if (!historico || !msg?.id) return;
        if (historico.querySelector(`[data-msg-id="${msg.id}"]`)) {
            atualizarEstado(msg.id, msg.estado || '');
            return;
        }
        historico.querySelector('.ec-vazio')?.remove();
        historico.appendChild(montarLinha(msg));
        rolarFundo(forcarScroll);
    }

    function statusMidia(texto, erro = false) {
        const el = document.getElementById('ec-status-midia');
        if (!el) return;
        if (!texto) {
            el.classList.add('hidden');
            el.textContent = '';
            return;
        }
        el.textContent = texto;
        el.classList.toggle('text-red-600', erro);
        el.classList.toggle('text-gray-600', !erro);
        el.classList.remove('hidden');
    }

    function setEnviando(ativo) {
        enviandoTexto = ativo;
        if (btnEnviar) {
            btnEnviar.disabled = ativo;
            btnEnviar.classList.toggle('opacity-60', ativo);
        }
        if (textarea) {
            if (ativo) textarea.setAttribute('readonly', 'readonly');
            else textarea.removeAttribute('readonly');
        }
    }

    function setModo(novo) {
        if (novo === 'nota' && editandoId > 0) cancelarEdicao(true);
        modo = novo === 'nota' ? 'nota' : 'mensagem';
        document.getElementById('ec-modo-mensagem')?.classList.toggle('ec-modo-ativo', modo === 'mensagem');
        document.getElementById('ec-modo-nota')?.classList.toggle('ec-modo-ativo', modo === 'nota');
        document.getElementById('ec-composer')?.classList.toggle('ec-modo-nota-ativo', modo === 'nota');
        if (textarea) {
            textarea.placeholder = modo === 'nota' ? 'Escreva uma nota interna (não vai ao WhatsApp)…' : 'Digite uma mensagem…';
        }
        document.getElementById('ec-btn-anexo')?.classList.toggle('hidden', modo === 'nota');
        document.getElementById('ec-btn-mic')?.classList.toggle('hidden', modo === 'nota');
    }

    function cancelarEdicao(restaurar) {
        editandoId = 0;
        document.getElementById('ec-editando')?.remove();
        if (!restaurar || !textarea) return;
        textarea.value = cfg.conversaId ? (localStorage.getItem(chaveRascunho()) || '') : '';
        textarea.placeholder = modo === 'nota' ? 'Escreva uma nota interna (não vai ao WhatsApp)…' : 'Digite uma mensagem…';
        textarea.style.height = 'auto';
    }

    function iniciarEdicao(id) {
        ligarRefs();
        const textoEl = historico?.querySelector(`[data-msg-id="${id}"] .ec-texto`);
        if (!textarea || !textoEl || !cfg.podeEnviar || !cfg.urlEditar) return;
        editandoId = id;
        setModo('mensagem');
        textarea.value = textoEl.textContent || '';
        textarea.placeholder = 'Edite a mensagem…';
        textarea.style.height = 'auto';
        textarea.style.height = Math.min(textarea.scrollHeight, 128) + 'px';
        if (!document.getElementById('ec-editando')) {
            const barra = document.createElement('div');
            barra.id = 'ec-editando';
            barra.className = 'mb-2 flex items-center justify-between rounded-lg bg-emerald-50 px-3 py-1.5 text-xs text-emerald-900';
            barra.innerHTML = '<span>Editando mensagem</span><button type="button" class="font-semibold" data-ec-cancelar-edicao>Cancelar</button>';
            document.getElementById('ec-composer')?.prepend(barra);
        }
        textarea.focus();
    }

    function ligarUi() {
    cancelarEdicao(false);
    ligarRefs();
    document.getElementById('ec-modo-mensagem')?.addEventListener('click', () => setModo('mensagem'));
    document.getElementById('ec-modo-nota')?.addEventListener('click', () => setModo('nota'));

    formTexto?.addEventListener('submit', async (evento) => {
        evento.preventDefault();
        if (!cfg.podeEnviar || !cfg.conversaId || enviandoTexto || enviandoAnexo) return;
        const texto = (textarea?.value || '').trim();
        if (!texto) return;
        setEnviando(true);
        const chave = novaChave();
        const chaveEl = document.getElementById('ec-chave-texto');
        if (chaveEl) chaveEl.value = chave;
        try {
            if (editandoId > 0 && modo !== 'nota') {
                const id = editandoId;
                const dados = new FormData();
                dados.append('_token', cfg.csrf);
                dados.append('mensagem', String(id));
                dados.append('texto', texto);
                const resposta = await fetch(cfg.urlEditar, {
                    method: 'POST',
                    body: dados,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const json = await resposta.json().catch(() => ({}));
                if (!resposta.ok || json.erro) throw new Error(json.erro || 'Não foi possível editar.');
                const alvo = historico?.querySelector(`[data-msg-id="${id}"] .ec-texto`);
                if (alvo) alvo.textContent = json.mensagem?.corpo || texto;
                const meta = historico?.querySelector(`[data-msg-id="${id}"] .ec-meta-hora`);
                if (json.mensagem?.editada && meta && !meta.querySelector('.ec-editada')) {
                    const marca = document.createElement('span');
                    marca.className = 'ec-editada';
                    marca.textContent = 'editada';
                    meta.prepend(marca);
                }
                if (json.mensagem && json.mensagem.editavel === false) {
                    historico?.querySelector(`[data-msg-id="${id}"] [data-ec-editar]`)?.remove();
                }
                cancelarEdicao(true);
            } else if (modo === 'nota') {
                const dados = new FormData();
                dados.append('_token', cfg.csrf);
                dados.append('conversa', String(cfg.conversaId));
                dados.append('texto', texto);
                const resposta = await fetch(cfg.urlNota, {
                    method: 'POST',
                    body: dados,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const json = await resposta.json().catch(() => ({}));
                if (!resposta.ok || json.erro) throw new Error(json.erro || 'Falha ao salvar nota.');
                if (textarea) { textarea.value = ''; textarea.style.height = 'auto'; }
                if (cfg.conversaId) localStorage.removeItem(chaveRascunho());
                if (json.mensagem) inserirMensagem(json.mensagem, true);
            } else {
                const dados = new FormData(formTexto);
                dados.set('chave', chave);
                dados.set('texto', texto);
                const resposta = await fetch(cfg.urlEnviar, {
                    method: 'POST',
                    body: dados,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const json = await resposta.json().catch(() => ({}));
                if (!resposta.ok || json.erro) throw new Error(json.erro || 'Não foi possível enviar.');
                if (textarea) { textarea.value = ''; textarea.style.height = 'auto'; }
                if (cfg.conversaId) localStorage.removeItem(chaveRascunho());
                if (json.mensagem) inserirMensagem(json.mensagem, true);
                else await atualizar(true);
                acompanharEnvio();
            }
        } catch (e) {
            statusMidia(e.message || 'Falha no envio.', true);
        } finally {
            setEnviando(false);
            textarea?.focus();
        }
    });

    textarea?.addEventListener('keydown', (evento) => {
        if (evento.key === 'Escape' && editandoId > 0) {
            evento.preventDefault();
            cancelarEdicao(true);
            return;
        }
        if (evento.key === 'Enter' && !evento.shiftKey) {
            if (/^\/[a-z0-9_]{2,32}$/i.test(textarea.value || '')) return;
            evento.preventDefault();
            formTexto?.requestSubmit();
        }
    });
    if (textarea && cfg.conversaId) {
        const salvo = localStorage.getItem(chaveRascunho());
        if (salvo && textarea.value === '') textarea.value = salvo;
    }
    textarea?.addEventListener('input', () => {
        textarea.style.height = 'auto';
        textarea.style.height = Math.min(textarea.scrollHeight, 128) + 'px';
        if (cfg.conversaId && editandoId < 1) localStorage.setItem(chaveRascunho(), textarea.value);
    });
    let respostasCache = null;
    async function carregarRespostas() {
        if (respostasCache || !cfg.urlRespostas) return respostasCache || [];
        const resposta = await fetch(cfg.urlRespostas, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const json = await resposta.json().catch(() => ({}));
        respostasCache = json.respostas || [];
        return respostasCache;
    }
    textarea?.addEventListener('keydown', async (evento) => {
        if (evento.key !== 'Tab' && evento.key !== 'Enter') return;
        const valor = textarea.value || '';
        const match = valor.match(/^\/([a-z0-9_]{2,32})$/i);
        if (!match || modo === 'nota') return;
        const lista = await carregarRespostas();
        const item = lista.find((r) => String(r.atalho).toLowerCase() === match[1].toLowerCase());
        if (!item) return;
        evento.preventDefault();
        textarea.value = item.texto || '';
        if (cfg.conversaId) localStorage.setItem(chaveRascunho(), textarea.value);
    });

    async function enviarAnexo(arquivo, opcoes = {}) {
        if (!cfg.podeEnviar || !cfg.conversaId || !arquivo || enviandoAnexo || enviandoTexto || modo === 'nota') return;
        enviandoAnexo = true;
        const dados = new FormData();
        dados.append('_token', cfg.csrf);
        dados.append('conversa', String(cfg.conversaId));
        dados.append('chave', novaChave());
        dados.append('arquivo', arquivo, arquivo.name || 'anexo');
        if (opcoes.ptt) dados.append('ptt', '1');
        statusMidia(opcoes.ptt ? 'Enviando áudio…' : 'Enviando anexo…');
        try {
            const resposta = await fetch(cfg.urlAnexo, {
                method: 'POST',
                body: dados,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await resposta.json().catch(() => ({}));
            if (!resposta.ok || json.erro) throw new Error(json.erro || 'Não foi possível enviar o anexo.');
            statusMidia('');
            if (json.mensagem) inserirMensagem(json.mensagem, true);
            else await atualizar(true);
            acompanharEnvio();
        } catch (e) {
            statusMidia(e.message || 'Falha no envio.', true);
        } finally {
            enviandoAnexo = false;
        }
    }

    const inputAnexo = document.getElementById('ec-input-anexo');
    document.getElementById('ec-btn-anexo')?.addEventListener('click', () => {
        if (!cfg.podeEnviar || enviandoAnexo || modo === 'nota') return;
        inputAnexo?.click();
    });
    inputAnexo?.addEventListener('change', () => {
        const arquivo = inputAnexo.files?.[0];
        if (arquivo) enviarAnexo(arquivo);
        inputAnexo.value = '';
    });

    const btnMic = document.getElementById('ec-btn-mic');
    async function pararGravacao() {
        if (!recorder) return;
        return new Promise((resolve) => {
            recorder.addEventListener('stop', () => resolve(), { once: true });
            recorder.stop();
            stream?.getTracks().forEach((t) => t.stop());
        });
    }
    btnMic?.addEventListener('click', async () => {
        if (!cfg.podeEnviar || modo === 'nota') return;
        if (gravando) {
            gravando = false;
            btnMic.classList.remove('bg-red-100', 'text-red-700');
            btnMic.innerHTML = '<i class="fa-solid fa-microphone text-lg" aria-hidden="true"></i>';
            await pararGravacao();
            const tipo = recorder?.mimeType || 'audio/mp4';
            const blob = new Blob(chunks, { type: tipo });
            chunks = [];
            recorder = null;
            stream = null;
            if (blob.size < 1) {
                statusMidia('Gravação vazia.', true);
                return;
            }
            const base = tipo.split(';')[0];
            const ext = base.includes('ogg') ? 'ogg' : (base.includes('webm') ? 'webm' : 'm4a');
            await enviarAnexo(new File([blob], 'audio.' + ext, { type: base }), { ptt: true });
            return;
        }
        if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
            statusMidia('Áudio exige HTTPS (ou localhost).', true);
            return;
        }
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const preferidos = ['audio/mp4', 'audio/ogg;codecs=opus', 'audio/webm;codecs=opus', 'audio/webm'];
            const mime = preferidos.find((t) => window.MediaRecorder?.isTypeSupported?.(t)) || '';
            chunks = [];
            recorder = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
            recorder.ondataavailable = (e) => { if (e.data?.size) chunks.push(e.data); };
            recorder.start();
            gravando = true;
            btnMic.classList.add('bg-red-100', 'text-red-700');
            btnMic.innerHTML = '<i class="fa-solid fa-stop text-lg" aria-hidden="true"></i>';
            statusMidia('Gravando… toque novamente para enviar.');
        } catch {
            statusMidia('Permita o microfone no navegador para gravar.', true);
            stream?.getTracks().forEach((t) => t.stop());
            stream = null;
        }
    });

    function estadoClasses(estado) {
        switch (estado) {
            case 'aguardando': return ['Aguardando', 'bg-amber-100 text-amber-800'];
            case 'atribuida': return ['Em atendimento', 'bg-blue-100 text-blue-800'];
            case 'resolvida': return ['Resolvida', 'bg-green-100 text-green-800'];
            default: return [estado, 'bg-slate-100 text-slate-700'];
        }
    }

    function aplicarLista(conversas) {
        if (!listaUl || !Array.isArray(conversas)) return;
        const vazio = listaUl.querySelector('.px-6.py-14');
        if (conversas.length === 0) {
            if (!vazio) {
                listaUl.innerHTML = '<li class="ec-lista-vazia"><i class="fa-solid fa-inbox" aria-hidden="true"></i><p class="ec-lista-vazia-titulo">Nenhuma conversa nesta fila</p><p class="ec-lista-vazia-texto">Quando houver atendimentos, eles aparecem aqui.</p></li>';
            }
            return;
        }
        const porId = new Map();
        listaUl.querySelectorAll('[data-conversa-id]').forEach((el) => {
            porId.set(String(el.getAttribute('data-conversa-id')), el);
        });
        conversas.forEach((c) => {
            const id = String(c.id);
            const card = porId.get(id);
            if (!card) return;
            const resumo = card.querySelector('.ec-card-resumo');
            const hora = card.querySelector('.ec-card-hora');
            const badge = card.querySelector('.ec-card-badge');
            const estado = card.querySelector('.ec-card-estado');
            if (resumo) resumo.textContent = c.resumo || 'Sem mensagens';
            if (hora) hora.textContent = c.hora || '';
            if (badge) {
                const n = Number(c.nao_lidas || 0);
                if (n > 0) {
                    badge.textContent = n > 99 ? '99+' : String(n);
                    badge.classList.remove('hidden');
                } else {
                    badge.classList.add('hidden');
                }
            }
            if (estado && c.estado) {
                const [texto, classe] = estadoClasses(c.estado);
                estado.textContent = texto;
                estado.className = 'inline-flex px-1.5 py-0.5 text-[10px] font-semibold rounded-full ec-card-estado ' + classe;
            }
        });
    }

    function aplicarContadores(contadores) {
        if (!contadores) return;
        Object.keys(contadores).forEach((chave) => {
            const el = document.querySelector(`[data-ec-count="${chave}"]`);
            if (el) el.textContent = String(contadores[chave] ?? 0);
        });
    }

    function acompanharEnvio() {
        [400, 1200, 2500, 5000].forEach((ms) => {
            setTimeout(() => { if (!encerrado) atualizar(false); }, ms);
        });
    }

    async function atualizar(forcarScroll = false) {
        if (encerrado || enviandoTexto || enviandoAnexo || document.hidden) return;
        ligarRefs();
        if (ocupado) { repetir = true; return; }
        ocupado = true;
        try {
            const params = new URLSearchParams();
            params.set('aba', cfg.aba || 'todos');
            if (cfg.conversaId > 0) {
                params.set('conversa', String(cfg.conversaId));
                params.set('depois', String(ultimoIdMensagem()));
                const ids = idsParaEstado();
                if (ids) params.set('ids', ids);
            }
            const cursorEntrada = sessionStorage.getItem('ec-entrada-cursor-v2');
            if (cursorEntrada === null) params.set('iniciar_entrada', '1');
            else params.set('desde_entrada', cursorEntrada);
            const resposta = await fetch(cfg.urlSincronizar + '?' + params.toString(), {
                cache: 'no-store',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (!resposta.ok) return;
            const dados = await resposta.json();
            aplicarContadores(dados.contadores);
            aplicarLista(dados.conversas || []);
            const manterFundo = forcarScroll || pertoDoFundo();
            (dados.mensagens || []).forEach((msg) => inserirMensagem(msg, false));
            (dados.estados || []).forEach((item) => atualizarEstado(item.id, item.estado));
            window.ecAvisarEntradas?.(dados.entradas || [], cfg.conversaId, Number(dados.cursor_entrada ?? 0));
            if (manterFundo) rolarFundo(true);
        } catch { /* próxima rodada */ }
        finally {
            ocupado = false;
            if (repetir && !encerrado) {
                repetir = false;
                atualizar();
            }
        }
    }

    document.getElementById('ec-busca')?.addEventListener('input', (evento) => {
        const q = String(evento.target.value || '').trim().toLowerCase();
        listaUl?.querySelectorAll('[data-busca]').forEach((el) => {
            const li = el.closest('li');
            if (!li) return;
            const ok = !q || String(el.getAttribute('data-busca') || '').includes(q);
            li.classList.toggle('hidden', !ok);
        });
    });

    document.getElementById('ec-btn-nova')?.addEventListener('click', () => {
        document.getElementById('ec-nova-conversa')?.classList.toggle('hidden');
        document.getElementById('ec-novo-tel')?.focus();
    });
    document.getElementById('ec-btn-nova-cancelar')?.addEventListener('click', () => {
        document.getElementById('ec-nova-conversa')?.classList.add('hidden');
    });

    document.getElementById('ec-btn-toggle-contato')?.addEventListener('click', () => {
        shell?.classList.toggle('ec-shell-contato');
        shell?.classList.toggle('ec-contato-recolhido');
    });
    document.getElementById('ec-btn-fechar-contato')?.addEventListener('click', () => {
        shell?.classList.remove('ec-shell-contato');
    });
    document.getElementById('ec-btn-voltar-lista')?.addEventListener('click', () => {
        const params = new URLSearchParams();
        params.set('aba', cfg.aba || 'todos');
        carregarParcial(params);
    });

    document.querySelectorAll('[data-ec-painel="transferir"]').forEach((botao) => {
        botao.addEventListener('click', () => {
            document.getElementById('ec-painel-transferir')?.classList.remove('hidden');
        });
    });
    document.querySelectorAll('[data-ec-fechar="transferir"]').forEach((botao) => {
        botao.addEventListener('click', () => {
            document.getElementById('ec-painel-transferir')?.classList.add('hidden');
        });
    });
    }

    function restaurarRascunho() {
        ligarRefs();
        if (!textarea || !cfg.conversaId) return;
        const salvo = localStorage.getItem(chaveRascunho());
        if (salvo && textarea.value === '') textarea.value = salvo;
    }

    function aplicarPacote(json, manterScroll) {
        const scroll = manterScroll ? (document.getElementById('ec-caixa-mensagens')?.scrollTop ?? null) : null;
        const lista = document.getElementById('ec-lista');
        const chat = document.getElementById('ec-chat');
        const contato = document.getElementById('ec-contato');
        if (lista && json.htmlLista) lista.outerHTML = json.htmlLista;
        if (chat && json.htmlChat) chat.outerHTML = json.htmlChat;
        if (contato && json.htmlContato) contato.outerHTML = json.htmlContato;
        cfg.conversaId = Number(json.conversaId || 0);
        if (cfg.conversaId > 0) window.ecSilenciarConversa?.(cfg.conversaId);
        cfg.aba = json.aba || cfg.aba || 'todos';
        cfg.podeEnviar = !!json.podeEnviar;
        shell?.setAttribute('data-conversa', String(cfg.conversaId));
        shell?.setAttribute('data-aba', cfg.aba);
        ligarUi();
        restaurarRascunho();
        if (scroll !== null && caixa) caixa.scrollTop = scroll;
        else rolarFundo(true);
    }

    async function carregarParcial(params, substituirHistorico = false) {
        const consulta = new URLSearchParams(params);
        consulta.set('parcial', '1');
        const resposta = await fetch(cfg.urlBase + '?' + consulta.toString(), {
            cache: 'no-store',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });
        if (!resposta.ok) return;
        const json = await resposta.json();
        const mesma = Number(json.conversaId || 0) > 0 && Number(json.conversaId) === Number(cfg.conversaId || 0);
        aplicarPacote(json, mesma);
        consulta.delete('parcial');
        const destino = cfg.urlBase + (consulta.toString() ? '?' + consulta.toString() : '');
        if (substituirHistorico) history.replaceState({ ec: 1 }, '', destino);
        else history.pushState({ ec: 1 }, '', destino);
        if (cfg.conversaId > 0 && cfg.urlLer) {
            const dadosLer = new FormData();
            dadosLer.append('_token', cfg.csrf);
            dadosLer.append('conversa', String(cfg.conversaId));
            fetch(cfg.urlLer, {
                method: 'POST',
                body: dadosLer,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            }).catch(() => { /* ignore */ });
        }
    }

    async function enviarFormulario(form) {
        if (!(form instanceof HTMLFormElement) || form.dataset.enviando === '1') return;
        form.dataset.enviando = '1';
        const botoes = form.querySelectorAll('button');
        botoes.forEach((botao) => { botao.disabled = true; });
        try {
            const resposta = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await resposta.json().catch(() => ({}));
            if (!resposta.ok || json.erro) throw new Error(json.erro || 'Não foi possível concluir.');
            const params = new URLSearchParams();
            params.set('aba', cfg.aba || 'todos');
            const conversa = Number(json.conversa || cfg.conversaId || 0);
            if (conversa > 0) params.set('conversa', String(conversa));
            await carregarParcial(params, true);
            document.getElementById('ec-resposta')?.focus();
            if (json.mensagem) statusMidia(String(json.mensagem));
        } catch (e) {
            statusMidia(e.message || 'Não foi possível concluir.', true);
            form.dataset.enviando = '0';
            botoes.forEach((botao) => { botao.disabled = false; });
        }
    }

    function mascaraTelefoneBr(valor) {
        let digitos = String(valor || '').replace(/\D/g, '');
        if (digitos.startsWith('55') && digitos.length > 11) digitos = digitos.slice(2);
        digitos = digitos.slice(0, 11);
        if (digitos.length === 0) return '';
        if (digitos.length <= 2) return '(' + digitos;
        if (digitos.length <= 6) return '(' + digitos.slice(0, 2) + ') ' + digitos.slice(2);
        if (digitos.length <= 10) return '(' + digitos.slice(0, 2) + ') ' + digitos.slice(2, 6) + '-' + digitos.slice(6);
        return '(' + digitos.slice(0, 2) + ') ' + digitos.slice(2, 7) + '-' + digitos.slice(7);
    }

    shell?.addEventListener('input', (evento) => {
        const campo = evento.target;
        if (!(campo instanceof HTMLInputElement) || campo.id !== 'ec-novo-tel') return;
        const mascarado = mascaraTelefoneBr(campo.value);
        if (campo.value === mascarado) return;
        campo.value = mascarado;
    });

    shell?.addEventListener('click', (evento) => {
        const cancelar = evento.target.closest('[data-ec-cancelar-edicao]');
        if (cancelar && shell.contains(cancelar)) {
            evento.preventDefault();
            cancelarEdicao(true);
            return;
        }
        const botaoEditar = evento.target.closest('[data-ec-editar]');
        if (botaoEditar && shell.contains(botaoEditar)) {
            evento.preventDefault();
            iniciarEdicao(Number(botaoEditar.getAttribute('data-ec-editar') || 0));
            return;
        }
        const link = evento.target.closest('a[data-ec-nav]');
        if (!link || evento.metaKey || evento.ctrlKey || evento.shiftKey || evento.altKey || evento.button !== 0) return;
        evento.preventDefault();
        const url = new URL(link.getAttribute('href'), location.origin);
        if (link.hasAttribute('data-ec-aba') && !url.searchParams.get('conversa') && cfg.conversaId) {
            url.searchParams.set('conversa', String(cfg.conversaId));
        }
        carregarParcial(url.searchParams);
    });

    shell?.addEventListener('submit', (evento) => {
        const form = evento.target;
        if (!(form instanceof HTMLFormElement) || !shell.contains(form)) return;
        if (form.id === 'ec-form-texto') return;
        if ((form.getAttribute('method') || 'get').toLowerCase() === 'get') {
            evento.preventDefault();
            const params = new URLSearchParams(new FormData(form));
            if (cfg.conversaId && !params.get('conversa')) params.set('conversa', String(cfg.conversaId));
            carregarParcial(params);
            return;
        }
        evento.preventDefault();
        enviarFormulario(form);
    });

    window.addEventListener('popstate', () => {
        if (!location.pathname.endsWith('/admin/educaconnect')) return;
        carregarParcial(new URLSearchParams(location.search), true);
    });

    ligarUi();
    rolarFundo(true);

    if (cfg.conversaId > 0 && cfg.urlLer) {
        const dadosLer = new FormData();
        dadosLer.append('_token', cfg.csrf);
        dadosLer.append('conversa', String(cfg.conversaId));
        fetch(cfg.urlLer, {
            method: 'POST',
            body: dadosLer,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).then(() => {
            const badge = document.querySelector(`[data-conversa-id="${cfg.conversaId}"] .ec-card-badge`);
            badge?.classList.add('hidden');
        }).catch(() => { /* ignore */ });
    }

    async function conectar() {
        if (encerrado) return;
        try {
            const resposta = await fetch(cfg.urlTempoReal, { cache: 'no-store' });
            const acesso = await resposta.json();
            if (!acesso.ticket || !acesso.url) return;
            socket = new WebSocket(acesso.url);
            socket.onopen = () => {
                comWebsocket = true;
                socket.send(acesso.ticket);
            };
            socket.onmessage = () => atualizar();
            socket.onclose = () => {
                comWebsocket = false;
                if (!encerrado) timer = setTimeout(conectar, 3000);
            };
        } catch {
            comWebsocket = false;
            if (!encerrado) timer = setTimeout(conectar, 5000);
        }
    }
    conectar();
    // Com o tempo real conectado, o ws-server avisa cada mensagem/status; fica só a consulta de reserva (20 s).
    const consulta = setInterval(() => {
        if (document.hidden || comWebsocket) return;
        atualizar();
    }, 2000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) atualizar();
    });
    const consultaReserva = setInterval(() => {
        if (!document.hidden && comWebsocket) atualizar();
    }, 20000);

    window.addEventListener('pagehide', () => {
        encerrado = true;
        clearTimeout(timer);
        clearInterval(consulta);
        clearInterval(consultaReserva);
        socket?.close();
        stream?.getTracks().forEach((t) => t.stop());
    });
})();
