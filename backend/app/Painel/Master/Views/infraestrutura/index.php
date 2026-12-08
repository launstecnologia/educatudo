<?php
/**
 * Master → Infraestrutura em tempo real.
 * O HTML é só o esqueleto; tudo é preenchido pelo fluxo SSE /master/infraestrutura/fluxo.
 * CSS próprio (prefixo .infra-) para não depender de classes Tailwind fora do build.
 */
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$urlPresenca = $url_presenca ?? 'wss://ws.educatudo.com';
$nomeVm = $nome_vm ?? 'VM principal';
$nonce = \App\Core\CspPolitica::attrNonce();
?>
<style>
.infra{--fundo:#0b1220;--grupo:#0f1a2e;--borda:#1e2b45;--no:#111c31;--texto:#e2e8f0;--fraco:#8193b2;--ok:#22c55e;--alerta:#f59e0b;--critico:#ef4444;--sem:#64748b;--fluxo:#7c6cf6;
  background:var(--fundo);color:var(--texto);border-radius:18px;padding:18px;font-family:Inter,system-ui,sans-serif;position:relative;container-type:inline-size;container-name:infra}
.infra:fullscreen{border-radius:0;overflow:auto;padding:24px}
.infra *{box-sizing:border-box}
.infra-barra{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;flex-wrap:wrap}
.infra-ao-vivo{display:flex;align-items:center;gap:8px;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:var(--fraco)}
.infra-ao-vivo i{width:9px;height:9px;border-radius:50%;background:var(--sem);display:inline-block}
.infra-ao-vivo.ligado i{background:var(--ok);box-shadow:0 0 0 0 rgba(34,197,94,.6);animation:infra-pulso 1.6s infinite}
@keyframes infra-pulso{0%{box-shadow:0 0 0 0 rgba(34,197,94,.55)}100%{box-shadow:0 0 0 10px rgba(34,197,94,0)}}
.infra-botao{background:#16233d;border:1px solid var(--borda);color:var(--texto);border-radius:10px;padding:6px 12px;font-size:12px;cursor:pointer}
.infra-botao:hover{border-color:#334a74}
.infra-cards{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px;margin-bottom:16px}
.infra-card{background:var(--grupo);border:1px solid var(--borda);border-radius:14px;padding:12px 14px;min-width:0;position:relative;overflow:hidden}
.infra-card[data-status=alerta]{border-color:rgba(245,158,11,.7)}
.infra-card[data-status=critico]{border-color:rgba(239,68,68,.8)}
.infra-card small{display:block;font-size:10.5px;letter-spacing:.12em;text-transform:uppercase;color:var(--fraco)}
.infra-card b{display:block;font-size:24px;font-weight:700;margin-top:4px;white-space:nowrap}
.infra-card span{display:block;font-size:11.5px;color:var(--fraco);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.infra-card svg.spark{position:absolute;right:12px;top:30px;width:38%;height:26px;opacity:.75}
.infra-mapa{position:relative;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2.1fr) minmax(0,1.15fr);gap:40px;align-items:start}
.infra-mapa>div,.infra-vm-grade>*,.infra-pilha>*{min-width:0}
.infra-col-dir .infra-grupo+.infra-grupo{margin-top:18px}
.infra-arestas{position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:1;overflow:visible}
.infra-grupo{background:var(--grupo);border:1px solid var(--borda);border-radius:16px;padding:14px}
.infra-grupo+.infra-grupo{margin-top:18px}
.infra-grupo h3{margin:0 0 12px;font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#cbd5e1;display:flex;align-items:center;gap:8px}
.infra-grupo h3 em{font-style:normal;font-weight:500;color:var(--fraco);letter-spacing:0;text-transform:none;font-size:12px}
.infra-pilha{display:flex;flex-direction:column;gap:14px}
.infra-vm-grade{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:22px 40px}
.infra-no{position:relative;z-index:2;background:var(--no);border:1px solid var(--borda);border-radius:12px;padding:10px 12px;cursor:pointer;transition:border-color .2s,transform .2s}
.infra-no:hover{border-color:#3b5486}
.infra-no.selecionado{border-color:#7c6cf6;box-shadow:0 0 0 1px #7c6cf6}
.infra-no[data-status=alerta]{border-color:rgba(245,158,11,.65)}
.infra-no[data-status=critico]{border-color:rgba(239,68,68,.8);animation:infra-critico 1.4s infinite}
@keyframes infra-critico{50%{box-shadow:0 0 14px rgba(239,68,68,.35)}}
.infra-no-cab{display:flex;align-items:center;gap:10px}
.infra-ico{flex:none;width:32px;height:32px;border-radius:9px;background:#18294a;display:flex;align-items:center;justify-content:center;color:#7aa2ff}
.infra-ico svg{width:17px;height:17px}
.infra-no-txt{min-width:0;flex:1}
.infra-no-txt b{display:block;font-size:13.5px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.infra-no-txt small{display:block;font-family:ui-monospace,Menlo,monospace;font-size:11px;color:var(--fraco);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.infra-ponto{flex:none;width:9px;height:9px;border-radius:50%;background:var(--sem)}
[data-status=ok]>.infra-no-cab .infra-ponto{background:var(--ok)}
[data-status=alerta]>.infra-no-cab .infra-ponto{background:var(--alerta)}
[data-status=critico]>.infra-no-cab .infra-ponto{background:var(--critico)}
.infra-barras{margin-top:8px;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:4px 12px}
.infra-barra-item{font-family:ui-monospace,Menlo,monospace;font-size:10.5px;color:var(--fraco)}
.infra-barra-item div{display:flex;justify-content:space-between}
.infra-barra-item div b{color:#7dd3a0;font-weight:600}
.infra-barra-item u{display:block;height:3px;border-radius:2px;background:#1c2a44;margin-top:2px;text-decoration:none;overflow:hidden}
.infra-barra-item u i{display:block;height:100%;background:var(--ok);border-radius:2px;transition:width .6s}
.infra-vm-cab{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-bottom:16px}
.infra-bloqueios{background:#1a1420;border:1px solid #4b2130;border-radius:12px;padding:10px 12px;font-size:12px;position:relative;z-index:2}
.infra-bloqueios h4{margin:0 0 8px;font-size:12.5px;display:flex;justify-content:space-between;gap:8px}
.infra-bloqueios h4 span{color:var(--fraco);font-weight:400}
.infra-bloqueios table{width:100%;border-collapse:collapse}
.infra-bloqueios td{padding:3px 0}
.infra-bloqueios td+td{text-align:right;font-family:ui-monospace,Menlo,monospace}
.infra-bloqueios td:last-child{color:var(--fraco)}
.infra-bloqueios i{display:inline-block;width:7px;height:7px;border-radius:50%;margin-right:6px}
.infra-baixo{display:grid;grid-template-columns:1fr 1.4fr;gap:16px;margin-top:18px}
.infra-painel{background:var(--grupo);border:1px solid var(--borda);border-radius:14px;padding:14px;min-height:120px}
.infra-painel h4{margin:0 0 10px;font-size:13px}
.infra-alerta{display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-top:1px solid var(--borda);font-size:12.5px;cursor:pointer}
.infra-alerta:first-of-type{border-top:0}
.infra-alerta i{flex:none;width:8px;height:8px;border-radius:50%;margin-top:5px}
.infra-detalhe table{width:100%;border-collapse:collapse;font-size:12.5px}
.infra-detalhe td{padding:5px 0;border-top:1px solid var(--borda);vertical-align:top}
.infra-detalhe td:first-child{color:var(--fraco);padding-right:14px;width:42%}
.infra-detalhe td:last-child{font-family:ui-monospace,Menlo,monospace;word-break:break-word}
.infra-msg{background:#1d2436;border-left:3px solid var(--alerta);padding:8px 10px;border-radius:6px;font-size:12.5px;margin-bottom:10px;color:#e5e7eb}
.infra-vazio{color:var(--fraco);font-size:12.5px}
.infra-aresta-base{fill:none;stroke:#22304d;stroke-width:1.5}
.infra-aresta{fill:none;stroke-linecap:round;stroke-dasharray:4 10;animation:infra-fluxo linear infinite}
.infra-aresta.parada{animation:none;stroke-dasharray:2 6;opacity:.55}
@keyframes infra-fluxo{to{stroke-dashoffset:-28}}
.infra-rotulo{font:600 10px Inter,system-ui,sans-serif;fill:#c7d2fe}
.infra-rotulo-fundo{fill:#111a30;stroke:#2e3f66}
/* Larguras pelo tamanho do próprio painel (o menu lateral do Master come parte da tela). */
/* Largura média: Internet vira faixa no topo; VM e Banco/Arquivos lado a lado, fluxo de cima para baixo e da esquerda para a direita. */
@container infra (max-width:1380px){
  .infra-mapa{grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:44px 40px}
  .infra-col-esq{grid-column:1/-1}
  .infra-col-esq .infra-pilha{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) minmax(0,1.2fr);gap:14px 40px;align-items:start}
}
@container infra (max-width:1100px){.infra-cards{grid-template-columns:repeat(3,minmax(0,1fr))}}
@container infra (max-width:880px){
  .infra-mapa{grid-template-columns:minmax(0,1fr);gap:18px}
  .infra-col-esq .infra-pilha{grid-template-columns:minmax(0,1fr)}
  .infra-arestas{display:none}
  .infra-baixo{grid-template-columns:1fr}
  .infra-vm-cab{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@container infra (max-width:560px){.infra-vm-grade{grid-template-columns:minmax(0,1fr)}.infra-cards{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (prefers-reduced-motion:reduce){.infra-aresta,.infra-ao-vivo.ligado i,.infra-no[data-status=critico]{animation:none}}
</style>

<div class="infra" id="infra">
    <div class="infra-barra">
        <div class="infra-ao-vivo" id="infra-ao-vivo"><i></i><span>conectando…</span></div>
        <div style="display:flex;gap:8px">
            <button type="button" class="infra-botao" id="infra-pausar">Pausar</button>
            <button type="button" class="infra-botao" id="infra-tela-cheia">Tela cheia</button>
        </div>
    </div>

    <div class="infra-cards">
        <div class="infra-card" id="card-cloudflare"><small>Cloudflare</small><b>—</b><span>pedidos/min na borda</span><svg class="spark" viewBox="0 0 100 26" preserveAspectRatio="none"></svg></div>
        <div class="infra-card" id="card-origem"><small>VM (origem)</small><b>—</b><span>pedidos/min no Nginx</span><svg class="spark" viewBox="0 0 100 26" preserveAspectRatio="none"></svg></div>
        <div class="infra-card" id="card-banco"><small>Banco</small><b>—</b><span>queries/s</span><svg class="spark" viewBox="0 0 100 26" preserveAspectRatio="none"></svg></div>
        <div class="infra-card" id="card-pecas"><small>Peças</small><b>—</b><span>—</span></div>
        <div class="infra-card" id="card-barrados"><small>Cloudflare barrou</small><b>—</b><span>na última hora</span></div>
        <div class="infra-card" id="card-realtime"><small>Realtime</small><b>—</b><span>usuários online</span></div>
    </div>

    <div class="infra-mapa" id="infra-mapa">
        <svg class="infra-arestas" id="infra-arestas" aria-hidden="true"></svg>

        <div class="infra-col-esq">
            <section class="infra-grupo">
                <h3>Internet</h3>
                <div class="infra-pilha">
                    <div class="infra-no" data-no="visitantes"></div>
                    <div class="infra-no" data-no="cloudflare"></div>
                    <div class="infra-bloqueios" id="infra-bloqueios" hidden></div>
                </div>
            </section>
        </div>

        <div>
            <section class="infra-grupo">
                <h3>OCI · <?= $e($nomeVm) ?> <em id="infra-vm-resumo"></em></h3>
                <div class="infra-vm-cab" id="infra-vm-cab"></div>
                <div class="infra-vm-grade">
                    <div class="infra-no" data-no="nginx"></div>
                    <div class="infra-no" data-no="php"></div>
                    <div class="infra-no" data-no="presenca"></div>
                    <div class="infra-no" data-no="redis"></div>
                    <div class="infra-no" data-no="crons"></div>
                    <div class="infra-no" data-no="fila_ia"></div>
                </div>
            </section>
        </div>

        <div class="infra-col-dir">
            <section class="infra-grupo">
                <h3>Banco <em>MySQL gerenciado OCI</em></h3>
                <div class="infra-pilha" id="infra-bancos"></div>
                <div class="infra-pilha" style="margin-top:14px">
                    <div class="infra-no" data-no="oci"></div>
                </div>
            </section>
            <section class="infra-grupo">
                <h3>Arquivos</h3>
                <div class="infra-pilha">
                    <div class="infra-no" data-no="s3"></div>
                </div>
            </section>
        </div>
    </div>

    <div class="infra-baixo">
        <div class="infra-painel">
            <h4>Atenção agora</h4>
            <div id="infra-alertas"><p class="infra-vazio">Aguardando a primeira leitura…</p></div>
        </div>
        <div class="infra-painel infra-detalhe" id="infra-detalhe">
            <h4>Detalhe</h4>
            <p class="infra-vazio">Clique numa peça do mapa.</p>
        </div>
    </div>
</div>

<script <?= $nonce ?>>
(function () {
    'use strict';
    var BASE = <?= json_encode(URL . '/master/infraestrutura', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
    var URL_PRESENCA = <?= json_encode($urlPresenca, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
    var raiz = document.getElementById('infra');
    var mapaEl = document.getElementById('infra-mapa');
    var svg = document.getElementById('infra-arestas');
    var estado = null, presenca = { conectado: false, dados: null, desde: null }, selecionado = 'vm', pausado = false;

    var fmt = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 0 });
    var fmt1 = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 1 });
    function num(v, casas) { return v === null || v === undefined ? '—' : (casas ? fmt1 : fmt).format(v); }
    function compacto(v) {
        if (v === null || v === undefined) return '—';
        if (v >= 1e6) return fmt1.format(v / 1e6) + ' mi';
        if (v >= 1e4) return fmt1.format(v / 1e3) + ' mil';
        return fmt.format(v);
    }
    function el(tag, cls, txt) { var n = document.createElement(tag); if (cls) n.className = cls; if (txt !== undefined) n.textContent = txt; return n; }
    var COR = { ok: '#22c55e', alerta: '#f59e0b', critico: '#ef4444', sem_dados: '#64748b' };

    var ICONES = {
        globo: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.2 3 14.8 0 18M12 3c-3 3.2-3 14.8 0 18"/>',
        nuvem: '<path d="M7 18h10a4 4 0 000-8 6 6 0 00-11.6 1.6A3.2 3.2 0 007 18z"/>',
        servidor: '<rect x="4" y="4" width="16" height="7" rx="2"/><rect x="4" y="13" width="16" height="7" rx="2"/><path d="M8 7.5h.01M8 16.5h.01"/>',
        camadas: '<path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 13l9 5 9-5"/>',
        banco: '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v12c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 12c0 1.7 3.1 3 7 3s7-1.3 7-3"/>',
        pasta: '<path d="M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"/>',
        relogio: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>',
        pulso: '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
        pessoas: '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M16 4.5a3 3 0 010 6M21 20c0-2.6-1.6-4.8-4-5.6"/>',
        robo: '<rect x="5" y="8" width="14" height="11" rx="2"/><path d="M12 4v4M9 13h.01M15 13h.01M9 16h6"/>',
        olho: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>'
    };
    var ICONE_NO = { visitantes: 'pessoas', cloudflare: 'nuvem', nginx: 'servidor', php: 'servidor', redis: 'camadas', crons: 'relogio', fila_ia: 'robo', presenca: 'pulso', s3: 'pasta', oci: 'olho' };

    function noPresenca() {
        var d = presenca.dados || {}, alunos = 0, prof = 0, escolas = 0;
        Object.keys(d).forEach(function (k) { var a = d[k].alunos || 0, p = d[k].professores || 0; alunos += a; prof += p; if (a + p > 0) escolas++; });
        var total = alunos + prof;
        var linhas = [['Endereço', URL_PRESENCA], ['Conexão deste painel', presenca.conectado ? 'conectada' : 'desconectada'], ['Alunos online', num(alunos)], ['Professores online', num(prof)], ['Escolas com alguém online', num(escolas)]];
        Object.keys(d).sort(function (a, b) { return ((d[b].alunos || 0) + (d[b].professores || 0)) - ((d[a].alunos || 0) + (d[a].professores || 0)); }).slice(0, 12).forEach(function (k) {
            var t = (d[k].alunos || 0) + (d[k].professores || 0);
            if (t > 0) linhas.push(['· ' + k, num(d[k].alunos) + ' alunos · ' + num(d[k].professores) + ' prof.']);
        });
        return {
            total: total, escolas: escolas,
            visitantes: { id: 'visitantes', titulo: 'Visitantes', status: presenca.dados ? 'ok' : 'sem_dados', resumo: presenca.dados ? num(total) + ' online · ' + num(escolas) + ' escolas' : 'navegador · app', linhas: linhas, barras: [], mensagem: presenca.dados ? null : 'O total de online vem do servidor de presença (ws-server).' },
            presenca: { id: 'presenca', titulo: 'Presença (ws-server)', status: presenca.conectado ? 'ok' : (presenca.desde ? 'critico' : 'sem_dados'), resumo: presenca.conectado ? num(total) + ' conexões · Node' : 'sem conexão', linhas: linhas.slice(0, 2), barras: [], mensagem: presenca.conectado ? null : 'Este painel não conseguiu abrir o WebSocket de presença em ' + URL_PRESENCA + '.' }
        };
    }

    function todosNos() {
        if (!estado) return {};
        var nos = Object.assign({}, estado.nos), p = noPresenca();
        nos.visitantes = p.visitantes; nos.presenca = p.presenca;
        return nos;
    }

    function pintarNo(caixa, no) {
        caixa.setAttribute('data-status', no.status || 'sem_dados');
        caixa.classList.toggle('selecionado', selecionado === no.id);
        caixa.innerHTML = '';
        var cab = el('div', 'infra-no-cab');
        var ico = el('span', 'infra-ico');
        ico.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + (ICONES[ICONE_NO[no.id] || 'banco']) + '</svg>';
        var txt = el('div', 'infra-no-txt');
        txt.appendChild(el('b', '', no.titulo));
        txt.appendChild(el('small', '', no.resumo || ''));
        cab.appendChild(ico); cab.appendChild(txt); cab.appendChild(el('span', 'infra-ponto'));
        caixa.appendChild(cab);
        if (no.barras && no.barras.length) {
            var bs = el('div', 'infra-barras');
            no.barras.forEach(function (b) { bs.appendChild(barra(b)); });
            caixa.appendChild(bs);
        }
    }

    function barra(b) {
        var atual = +b[1] || 0, max = +b[2] || 1, pct = Math.max(0, Math.min(100, 100 * atual / max));
        var item = el('div', 'infra-barra-item'), linha = el('div');
        linha.appendChild(el('span', '', b[0]));
        linha.appendChild(el('b', '', b[3] === '%' ? num(atual) + '%' : num(atual) + '/' + num(max)));
        var u = el('u'), i = el('i');
        i.style.width = pct + '%';
        i.style.background = pct >= 90 ? COR.critico : pct >= 70 ? COR.alerta : COR.ok;
        u.appendChild(i); item.appendChild(linha); item.appendChild(u);
        return item;
    }

    function spark(svgEl, valores) {
        var v = valores.filter(function (x) { return x !== null && x !== undefined; });
        if (v.length < 2) { svgEl.innerHTML = ''; return; }
        var max = Math.max.apply(null, v) || 1, min = Math.min.apply(null, v), faixa = (max - min) || 1;
        var pts = v.map(function (x, i) { return (i * 100 / (v.length - 1)).toFixed(1) + ',' + (24 - 22 * (x - min) / faixa).toFixed(1); }).join(' ');
        svgEl.innerHTML = '<polyline points="' + pts + '" fill="none" stroke="#7c6cf6" stroke-width="1.6" vector-effect="non-scaling-stroke"/>';
    }

    function card(id, valor, sub, status) {
        var c = document.getElementById(id);
        c.querySelector('b').textContent = valor;
        if (sub !== undefined) c.querySelector('span').textContent = sub;
        c.setAttribute('data-status', status || 'ok');
        return c;
    }

    function pintarCards(p) {
        var k = estado.cards, h = estado.historico || [];
        var cf = card('card-cloudflare', compacto(k.cloudflare_min), k.cloudflare_status === 'sem_dados' ? 'não configurada' : 'pedidos/min na borda', k.cloudflare_status);
        spark(cf.querySelector('svg'), k.cloudflare_serie || []);
        spark(card('card-origem', compacto(k.origem_min), 'pedidos/min no Nginx', estado.nos.nginx.status).querySelector('svg'), h.map(function (x) { return x.origem; }));
        var statusBanco = 'ok';
        Object.keys(estado.nos).forEach(function (id) { if (estado.nos[id].grupo === 'banco' && estado.nos[id].status === 'critico') statusBanco = 'critico'; });
        spark(card('card-banco', num(k.qps, 1), 'queries/s · ' + (k.escolas === null ? '—' : k.escolas + ' escolas'), statusBanco).querySelector('svg'), h.map(function (x) { return x.qps; }));
        var pc = k.pecas, totalOk = (pc.ok || 0) + (p.visitantes.status === 'ok' ? 1 : 0) + (p.presenca.status === 'ok' ? 1 : 0);
        var criticos = (pc.critico || 0) + (p.presenca.status === 'critico' ? 1 : 0);
        card('card-pecas', totalOk + ' ok', (pc.alerta || 0) + ' alerta · ' + criticos + ' crítico', criticos ? 'critico' : (pc.alerta ? 'alerta' : 'ok'));
        card('card-barrados', compacto(k.barrados_hora), k.barrados_dia === null ? 'na última hora' : 'última hora · ' + compacto(k.barrados_dia) + ' hoje', k.barrados_hora ? 'alerta' : 'ok');
        card('card-realtime', presenca.dados ? num(p.total) + ' online' : '—', presenca.dados ? p.escolas + ' escola(s) com usuários' : 'aguardando presença', presenca.conectado ? 'ok' : 'alerta');
    }

    function pintarBloqueios() {
        var cf = estado.nos.cloudflare, caixa = document.getElementById('infra-bloqueios');
        var lista = cf.bloqueios || [];
        var temDados = lista.some(function (b) { return b.hora !== null || b.dia !== null; });
        caixa.hidden = !temDados;
        if (!temDados) return;
        var cores = { ataque: '#ef4444', bots: '#f59e0b', excesso: '#d946ef', ip_pais: '#3b82f6', regras: '#22d3ee', outras: '#94a3b8' };
        caixa.innerHTML = '';
        var h = el('h4', '', 'Barrado pela Cloudflare ');
        h.appendChild(el('span', '', '1 h ' + compacto(estado.cards.barrados_hora) + ' · hoje ' + compacto(estado.cards.barrados_dia)));
        caixa.appendChild(h);
        var t = el('table');
        lista.forEach(function (b) {
            if (!b.hora && !b.dia) return;
            var tr = el('tr'), td = el('td'), bola = el('i');
            bola.style.background = cores[b.chave] || '#94a3b8';
            td.appendChild(bola); td.appendChild(document.createTextNode(b.rotulo));
            tr.appendChild(td); tr.appendChild(el('td', '', num(b.hora))); tr.appendChild(el('td', '', num(b.dia)));
            t.appendChild(tr);
        });
        caixa.appendChild(t);
    }

    function pintarVm() {
        var vm = estado.nos.vm, cab = document.getElementById('infra-vm-cab');
        document.getElementById('infra-vm-resumo').textContent = vm.resumo || '';
        cab.innerHTML = '';
        (vm.barras || []).forEach(function (b) { cab.appendChild(barra(b)); });
    }

    function pintarBancos() {
        var alvo = document.getElementById('infra-bancos'), ids = [];
        Object.keys(estado.nos).forEach(function (id) { if (estado.nos[id].grupo === 'banco') ids.push(id); });
        var atuais = Array.prototype.map.call(alvo.children, function (c) { return c.getAttribute('data-no'); });
        if (atuais.join() !== ids.join()) {
            alvo.innerHTML = '';
            ids.forEach(function (id) { var d = el('div', 'infra-no'); d.setAttribute('data-no', id); alvo.appendChild(d); });
        }
    }

    function pintarAlertas(nos) {
        var alvo = document.getElementById('infra-alertas'), lista = [];
        Object.keys(nos).forEach(function (id) {
            var n = nos[id];
            if (n.status === 'critico' || n.status === 'alerta') lista.push(n);
        });
        lista.sort(function (a, b) { return (b.status === 'critico') - (a.status === 'critico'); });
        alvo.innerHTML = '';
        if (!lista.length) { alvo.appendChild(el('p', 'infra-vazio', 'Tudo dentro do normal.')); return; }
        lista.forEach(function (n) {
            var linha = el('div', 'infra-alerta'), bola = el('i'), txt = el('div');
            bola.style.background = COR[n.status];
            txt.appendChild(el('b', '', n.titulo + ' — '));
            txt.appendChild(document.createTextNode(n.mensagem || n.resumo || ''));
            linha.appendChild(bola); linha.appendChild(txt);
            linha.addEventListener('click', function () { selecionar(n.id); });
            alvo.appendChild(linha);
        });
    }

    function pintarDetalhe(nos) {
        var n = nos[selecionado], alvo = document.getElementById('infra-detalhe');
        alvo.innerHTML = '';
        if (!n) { alvo.appendChild(el('h4', '', 'Detalhe')); alvo.appendChild(el('p', 'infra-vazio', 'Clique numa peça do mapa.')); return; }
        var h = el('h4', '', n.titulo + ' ');
        var st = el('span', '', ({ ok: '● ok', alerta: '● alerta', critico: '● crítico', sem_dados: '● sem leitura' })[n.status] || '');
        st.style.color = COR[n.status] || COR.sem_dados; st.style.fontWeight = '500'; st.style.fontSize = '12px';
        h.appendChild(st);
        if (n.coletado_em) h.appendChild(el('span', 'infra-vazio', ' · lido há ' + Math.max(0, Math.round(Date.now() / 1000 - n.coletado_em)) + ' s'));
        alvo.appendChild(h);
        if (n.mensagem) alvo.appendChild(el('div', 'infra-msg', n.mensagem));
        var t = el('table');
        (n.linhas || []).forEach(function (l) { var tr = el('tr'); tr.appendChild(el('td', '', l[0])); tr.appendChild(el('td', '', l[1])); t.appendChild(tr); });
        alvo.appendChild(t);
    }

    function selecionar(id) { selecionado = id; render(); }

    function render() {
        if (!estado) return;
        pintarBancos();
        var nos = todosNos(), p = noPresenca();
        document.querySelectorAll('#infra-mapa [data-no]').forEach(function (caixa) {
            var no = nos[caixa.getAttribute('data-no')];
            if (no) pintarNo(caixa, no);
        });
        pintarVm(); pintarBloqueios(); pintarCards(p); pintarAlertas(nos); pintarDetalhe(nos);
        desenharArestas();
    }

    // Arestas: curva entre as bordas mais próximas de cada par de caixas.
    function ancora(r, base, lado) {
        var x = r.left - base.left, y = r.top - base.top;
        if (lado === 'd') return [x + r.width, y + r.height / 2];
        if (lado === 'e') return [x, y + r.height / 2];
        if (lado === 'b') return [x + r.width / 2, y + r.height];
        return [x + r.width / 2, y];
    }
    function desenharArestas() {
        if (!estado || getComputedStyle(svg).display === 'none') return;
        var base = mapaEl.getBoundingClientRect();
        svg.setAttribute('viewBox', '0 0 ' + base.width + ' ' + base.height);
        var nos = todosNos(), partes = [], rotulos = [];
        (estado.arestas || []).forEach(function (a) {
            var de = mapaEl.querySelector('[data-no="' + a.de + '"]'), para = mapaEl.querySelector('[data-no="' + a.para + '"]');
            if (!de || !para) return;
            var r1 = de.getBoundingClientRect(), r2 = para.getBoundingClientRect();
            var dx = (r2.left + r2.width / 2) - (r1.left + r1.width / 2), dy = (r2.top + r2.height / 2) - (r1.top + r1.height / 2);
            // Liga pelas bordas que têm mais espaço livre entre as duas caixas.
            var folgaX = Math.max(r2.left - r1.right, r1.left - r2.right);
            var folgaY = Math.max(r2.top - r1.bottom, r1.top - r2.bottom);
            var horizontal = folgaX >= 40 || folgaX >= folgaY;
            var p1, p2, c1, c2;
            if (horizontal) {
                p1 = ancora(r1, base, dx > 0 ? 'd' : 'e'); p2 = ancora(r2, base, dx > 0 ? 'e' : 'd');
                var m = (p2[0] - p1[0]) / 2; c1 = [p1[0] + m, p1[1]]; c2 = [p2[0] - m, p2[1]];
            } else {
                p1 = ancora(r1, base, dy > 0 ? 'b' : 't'); p2 = ancora(r2, base, dy > 0 ? 't' : 'b');
                var n = (p2[1] - p1[1]) / 2; c1 = [p1[0], p1[1] + n]; c2 = [p2[0], p2[1] - n];
            }
            var d = 'M' + p1.join(',') + ' C' + c1.join(',') + ' ' + c2.join(',') + ' ' + p2.join(',');
            var st = (nos[a.para] || {}).status || 'sem_dados', stDe = (nos[a.de] || {}).status || 'sem_dados';
            var pior = [st, stDe].indexOf('critico') >= 0 ? 'critico' : ([st, stDe].indexOf('alerta') >= 0 ? 'alerta' : st);
            var cor = pior === 'critico' ? COR.critico : pior === 'alerta' ? COR.alerta : (pior === 'sem_dados' ? COR.sem_dados : '#7c6cf6');
            var fluxo = a.fluxo, ativo = pior !== 'sem_dados' && pior !== 'critico';
            var lg = fluxo ? Math.log10(fluxo + 1) : 0;
            var dur = fluxo ? Math.max(0.35, Math.min(2.6, 2.6 - lg * 0.55)) : 2.8;
            var larg = 1.6 + Math.min(2.6, lg * 0.7);
            partes.push('<path class="infra-aresta-base" d="' + d + '"/>');
            partes.push('<path class="infra-aresta' + (ativo ? '' : ' parada') + '" d="' + d + '" stroke="' + cor + '" stroke-width="' + larg.toFixed(1) + '" style="animation-duration:' + dur.toFixed(2) + 's"/>');
            if (a.rotulo) {
                var mx = (p1[0] + p2[0]) / 2, my = (p1[1] + p2[1]) / 2, w = a.rotulo.length * 5.6 + 12;
                // Rótulos de arestas que se cruzam no mesmo ponto: empurra para baixo até não colidir.
                for (var tentativa = 0; tentativa < 6 && rotulos.some(function (r) { return Math.abs(r[0] - mx) < (r[2] + w) / 2 && Math.abs(r[1] - my) < 17; }); tentativa++) { my += 18; }
                rotulos.push([mx, my, w]);
                partes.push('<rect class="infra-rotulo-fundo" x="' + (mx - w / 2) + '" y="' + (my - 8) + '" width="' + w + '" height="16" rx="8"/><text class="infra-rotulo" x="' + mx + '" y="' + (my + 3.5) + '" text-anchor="middle">' + a.rotulo.replace(/[<&]/g, '') + '</text>');
            }
        });
        svg.innerHTML = partes.join('');
    }

    // Indicador "ao vivo"
    var ultimoSnapshot = 0;
    function aoVivo(texto, ligado) {
        var a = document.getElementById('infra-ao-vivo');
        a.classList.toggle('ligado', !!ligado);
        a.querySelector('span').textContent = texto;
    }
    setInterval(function () {
        if (pausado) return;
        if (!ultimoSnapshot) return;
        var idade = Math.round((Date.now() - ultimoSnapshot) / 1000);
        if (idade > 10) aoVivo('sem atualização há ' + idade + ' s — reconectando', false);
    }, 2000);

    function receber(dados) {
        estado = dados; ultimoSnapshot = Date.now();
        aoVivo('ao vivo · ' + new Date().toLocaleTimeString('pt-BR') + (modo === 'polling' ? ' · modo consulta' : ''), true);
        render();
    }

    // Fluxo SSE com fallback para consulta a cada 3 s.
    var fonte = null, modo = 'sse', errosSse = 0, timerConsulta = null;
    function iniciar() {
        if (modo === 'polling') { consultar(); return; }
        if (!window.EventSource) { modo = 'polling'; consultar(); return; }
        fonte = new EventSource(BASE + '/fluxo');
        fonte.addEventListener('snapshot', function (ev) { errosSse = 0; try { receber(JSON.parse(ev.data)); } catch (e) {} });
        fonte.onerror = function () {
            errosSse++;
            if (errosSse >= 3 && !ultimoSnapshot) {
                fonte.close(); fonte = null; modo = 'polling'; consultar();
            }
        };
    }
    function parar() {
        if (fonte) { fonte.close(); fonte = null; }
        if (timerConsulta) { clearTimeout(timerConsulta); timerConsulta = null; }
    }
    function consultar() {
        fetch(BASE + '/dados', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) {
                if (r.status === 401) { aoVivo('sessão expirada — entre de novo no Master', false); throw new Error('401'); }
                return r.json();
            })
            .then(function (d) { receber(d); agendar(); })
            .catch(function (e) { if (String(e.message) !== '401') agendar(); });
    }
    function agendar() { if (!pausado && !document.hidden) timerConsulta = setTimeout(consultar, 3000); }

    document.addEventListener('visibilitychange', function () {
        if (pausado) return;
        if (document.hidden) { parar(); aoVivo('pausado (aba em segundo plano)', false); }
        else iniciar();
    });
    document.getElementById('infra-pausar').addEventListener('click', function () {
        pausado = !pausado;
        this.textContent = pausado ? 'Continuar' : 'Pausar';
        if (pausado) { parar(); aoVivo('pausado', false); } else iniciar();
    });
    document.getElementById('infra-tela-cheia').addEventListener('click', function () {
        if (document.fullscreenElement) document.exitFullscreen(); else if (raiz.requestFullscreen) raiz.requestFullscreen();
    });
    mapaEl.addEventListener('click', function (ev) {
        var caixa = ev.target.closest('[data-no]');
        if (caixa) selecionar(caixa.getAttribute('data-no'));
    });
    window.addEventListener('resize', function () { desenharArestas(); });
    document.addEventListener('fullscreenchange', function () { setTimeout(desenharArestas, 80); });

    // Presença: o mesmo ws-server que alimenta o dashboard do Master.
    var ws = null, tentativasWs = 0;
    function conectarPresenca() {
        if (tentativasWs >= 6) return;
        tentativasWs++;
        try { ws = new WebSocket(URL_PRESENCA); } catch (e) { return; }
        ws.onopen = function () { tentativasWs = 0; presenca.conectado = true; presenca.desde = Date.now(); ws.send(JSON.stringify({ type: 'get_dashboard' })); render(); };
        ws.onmessage = function (ev) {
            try { var m = JSON.parse(ev.data); if (m.type === 'dashboard' && m.data) { presenca.dados = m.data; render(); } } catch (e) {}
        };
        ws.onclose = function () { presenca.conectado = false; presenca.desde = presenca.desde || Date.now(); render(); setTimeout(conectarPresenca, Math.min(30000, 3000 * tentativasWs)); };
        ws.onerror = function () { if (ws) ws.close(); };
    }

    conectarPresenca();
    iniciar();
})();
</script>
