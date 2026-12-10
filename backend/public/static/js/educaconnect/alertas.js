(() => {
    const cfg = window.EC_ALERTA || {};
    if (!cfg.url) return;

    const CHAVE = 'ec-entrada-cursor-v2';
    const AVISOS = 'ec-avisos';
    let audio = null;
    let consultando = false;

    const estilo = document.createElement('style');
    estilo.textContent = '@keyframes ec-sino{0%{transform:rotate(0)}20%{transform:rotate(16deg)}40%{transform:rotate(-14deg)}60%{transform:rotate(10deg)}80%{transform:rotate(-6deg)}100%{transform:rotate(0)}}.ec-sino-tocando{animation:ec-sino .7s ease;transform-origin:top center}';
    document.head.appendChild(estilo);

    function escapar(texto) {
        return String(texto ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function lerAvisos() {
        try {
            const lista = JSON.parse(sessionStorage.getItem(AVISOS) || '[]');
            return Array.isArray(lista) ? lista : [];
        } catch {
            return [];
        }
    }

    function pintar() {
        const lista = lerAvisos();
        const caixa = document.getElementById('notification-live-list');
        const vazio = document.getElementById('notification-empty');
        if (caixa) {
            caixa.innerHTML = lista.map((item) => (
                `<a href="${escapar(cfg.inbox)}?conversa=${Number(item.conversa)}" data-conversa="${Number(item.conversa)}" class="block p-4 border-b hover:bg-gray-50">` +
                '<p class="text-sm font-medium text-gray-900">Nova mensagem</p>' +
                `<p class="text-sm text-gray-700 mt-0.5">${escapar(item.nome)}</p>` +
                `<p class="text-sm text-gray-500 mt-0.5 truncate">${escapar(item.texto)}</p>` +
                `<p class="text-xs text-gray-400 mt-1">${escapar(item.hora)}</p>` +
                '</a>'
            )).join('');
        }
        if (vazio) vazio.classList.toggle('hidden', lista.length > 0);
        const badge = document.getElementById('notification-unread-badge');
        if (badge) {
            const total = Number(badge.getAttribute('data-base') || 0) + lista.length;
            badge.textContent = total > 99 ? '99+' : String(total);
            badge.classList.toggle('hidden', total < 1);
        }
    }

    function nomeNaLista(conversaId, fallback) {
        const card = document.querySelector(`[data-conversa-id="${Number(conversaId)}"] .ec-card-nome`);
        const nome = card?.textContent?.trim() || '';
        return nome !== '' ? nome : fallback;
    }

    function gravarAvisos(lista) {
        const ja = new Set(lerAvisos().map((item) => Number(item.id)));
        const vistos = new Set();
        const unicos = [];
        let entrou = false;
        lista.forEach((item) => {
            const id = Number(item.id);
            if (!id || vistos.has(id)) return;
            vistos.add(id);
            if (!ja.has(id)) entrou = true;
            item.nome = nomeNaLista(item.conversa, item.nome);
            unicos.push(item);
        });
        sessionStorage.setItem(AVISOS, JSON.stringify(unicos.slice(0, 8)));
        pintar();
        return entrou;
    }

    function guardarCursor(cursor) {
        const n = Number(cursor);
        if (!Number.isFinite(n) || n < 0) return;
        const salvo = sessionStorage.getItem(CHAVE);
        if (salvo === null || n >= Number(salvo)) sessionStorage.setItem(CHAVE, String(n));
    }

    function contextoAudio() {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return null;
        if (!audio) audio = new Ctx();
        return audio;
    }

    function tocarSino() {
        const ctx = contextoAudio();
        if (!ctx) return;
        if (ctx.state === 'suspended') ctx.resume();
        const agora = ctx.currentTime;
        [880, 1175].forEach((freq, i) => {
            const osc = ctx.createOscillator();
            const ganho = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = freq;
            ganho.gain.setValueAtTime(0.0001, agora);
            ganho.gain.exponentialRampToValueAtTime(0.07, agora + 0.02 + i * 0.13);
            ganho.gain.exponentialRampToValueAtTime(0.0001, agora + 0.42 + i * 0.13);
            osc.connect(ganho);
            ganho.connect(ctx.destination);
            osc.start(agora + i * 0.13);
            osc.stop(agora + 0.48 + i * 0.13);
        });
        const icone = document.getElementById('notification-bell-icon');
        if (!icone) return;
        icone.classList.remove('ec-sino-tocando');
        void icone.offsetWidth;
        icone.classList.add('ec-sino-tocando');
    }

    window.ecSilenciarConversa = function (conversaId) {
        const id = Number(conversaId || 0);
        if (id < 1) return;
        gravarAvisos(lerAvisos().filter((item) => Number(item.conversa) !== id));
    };

    function conversaAbertaAgora() {
        const shell = document.getElementById('ec-shell');
        if (!shell) return 0;
        return Number(shell.getAttribute('data-conversa') || 0);
    }

    window.ecAvisarEntradas = function (entradas, conversaAberta, cursor) {
        guardarCursor(cursor);
        const aberta = conversaAberta === undefined || conversaAberta === null
            ? conversaAbertaAgora()
            : Number(conversaAberta);
        const novas = (Array.isArray(entradas) ? entradas : []).filter((item) => Number(item.conversa) !== aberta);
        if (novas.length === 0) {
            pintar();
            return;
        }
        const atuais = lerAvisos();
        novas.forEach((item) => atuais.unshift(item));
        if (gravarAvisos(atuais)) tocarSino();
    };

    document.getElementById('notification-live-list')?.addEventListener('click', (evento) => {
        const link = evento.target.closest('[data-conversa]');
        if (!link) return;
        window.ecSilenciarConversa(link.getAttribute('data-conversa'));
    });

    document.addEventListener('pointerdown', () => {
        const ctx = contextoAudio();
        if (ctx && ctx.state === 'suspended') ctx.resume();
    }, true);

    // Na caixa de entrada (app.js) a própria tela já traz as entradas: o sino não consulta.
    const naCaixa = !!(window.EC_CFG || document.getElementById('ec-shell'));
    const GARANTIA_COM_TEMPO_REAL = 60000;
    let ultimaConsulta = 0;
    let comTempoReal = false;
    let socket = null;
    let religar = null;

    async function consultar() {
        if (naCaixa || document.hidden || consultando) return;
        consultando = true;
        ultimaConsulta = Date.now();
        try {
            const params = new URLSearchParams();
            params.set('aba', 'todos');
            const salvo = sessionStorage.getItem(CHAVE);
            if (salvo === null) params.set('iniciar_entrada', '1');
            else params.set('desde_entrada', salvo);
            const resposta = await fetch(cfg.url + '?' + params.toString(), {
                cache: 'no-store',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (!resposta.ok) return;
            const dados = await resposta.json();
            window.ecAvisarEntradas(dados.entradas || [], conversaAbertaAgora(), dados.cursor_entrada);
        } catch { /* próxima rodada */ }
        finally { consultando = false; }
    }

    // Tempo real: o ws-server avisa quando chega mensagem; sem ele, segue a consulta a cada 4 s.
    async function conectarTempoReal() {
        if (naCaixa || !cfg.tempoReal || !window.WebSocket) return;
        try {
            const resposta = await fetch(cfg.tempoReal, { cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json' } });
            if (!resposta.ok) return;
            const acesso = await resposta.json();
            if (!acesso || !acesso.ticket || !acesso.url) return; // tempo real não configurado
            socket = new WebSocket(acesso.url);
            socket.onopen = () => socket.send(acesso.ticket);
            socket.onmessage = (evento) => {
                if (evento.data === 'pronto') {
                    comTempoReal = true;
                    // Ao religar (bilhete novo a cada 90 s), cobre o que possa ter chegado no intervalo.
                    if (Date.now() - ultimaConsulta > 5000) consultar();
                    return;
                }
                if (evento.data === 'atualizar') consultar();
            };
            socket.onclose = () => {
                // Caiu depois de aceito (o bilhete expira em 90 s): religa logo. Recusado ou sem conexão: espera 1 min.
                const espera = comTempoReal ? 3000 : 60000;
                comTempoReal = false;
                socket = null;
                clearTimeout(religar);
                religar = setTimeout(conectarTempoReal, espera);
            };
        } catch {
            clearTimeout(religar);
            religar = setTimeout(conectarTempoReal, 30000);
        }
    }

    window.ecSilenciarConversa(window.EC_CFG?.conversaId || 0);
    pintar();
    if (!naCaixa) {
        consultar();
        conectarTempoReal();
        setInterval(() => {
            if (comTempoReal && Date.now() - ultimaConsulta < GARANTIA_COM_TEMPO_REAL) return;
            consultar();
        }, 4000);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) consultar();
        });
    }
})();
