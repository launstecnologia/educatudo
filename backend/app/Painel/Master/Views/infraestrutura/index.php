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
.infra-zoom{display:flex}
.infra-zoom .infra-botao{border-radius:0;margin-left:-1px;min-width:34px}
.infra-zoom .infra-botao:first-child{border-radius:10px 0 0 10px;margin-left:0}
.infra-zoom .infra-botao:last-child{border-radius:0 10px 10px 0}
#infra-zoom-valor{min-width:56px;font-variant-numeric:tabular-nums}
/* O mapa não "segura" a rolagem ao ser redesenhado (scroll anchoring desligado). */
.infra{overflow-anchor:none}
.infra-janela{overflow-x:auto;overflow-y:hidden;padding-bottom:2px}
.infra-cards{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px;margin-bottom:16px}
.infra-card{background:var(--grupo);border:1px solid var(--borda);border-radius:14px;padding:12px 14px;min-width:0;position:relative;overflow:hidden}
.infra-card[data-status=alerta]{border-color:rgba(245,158,11,.7)}
.infra-card[data-status=critico]{border-color:rgba(239,68,68,.8)}
.infra-card small{display:block;font-size:10.5px;letter-spacing:.12em;text-transform:uppercase;color:var(--fraco)}
.infra-card b{display:block;font-size:24px;font-weight:700;margin-top:4px;white-space:nowrap}
.infra-card span{display:block;font-size:11.5px;color:var(--fraco);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.infra-card svg.spark{position:absolute;right:12px;top:30px;width:38%;height:26px;opacity:.75}
.infra-mapa{position:relative;display:grid;grid-template-columns:minmax(0,.8fr) minmax(0,3fr) minmax(0,1.05fr);gap:40px;align-items:start}
.infra-mapa>div,.infra-vm-grade>*,.infra-pilha>*{min-width:0}
.infra-col-dir .infra-grupo+.infra-grupo{margin-top:18px}
.infra-arestas{position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:1;overflow:visible}
.infra-grupo{background:var(--grupo);border:1px solid var(--borda);border-radius:16px;padding:14px}
.infra-grupo+.infra-grupo{margin-top:18px}
.infra-grupo h3{margin:0 0 12px;font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#cbd5e1;display:flex;align-items:center;gap:8px}
.infra-grupo h3 em{font-style:normal;font-weight:500;color:var(--fraco);letter-spacing:0;text-transform:none;font-size:12px}
.infra-pilha{display:flex;flex-direction:column;gap:14px}
.infra-col-esq .infra-pilha{gap:30px}
.infra-oci-grade{display:grid;grid-template-columns:minmax(170px,.75fr) minmax(0,2fr);gap:36px;align-items:center}
.infra-oci-vms{display:flex;flex-direction:column;gap:22px}
.infra-oci-futuras{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:22px 40px}
.infra-pilha-vm{gap:22px}
.infra-sub{border:1px solid var(--borda);border-radius:14px;padding:12px}
.infra-sub h4{margin:0 0 10px;font-size:11.5px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#9fb3d6}
.infra-sub h4 em{font-style:normal;font-weight:500;color:var(--fraco);letter-spacing:0;text-transform:none}
.infra-sub.infra-futuro h4{color:var(--fraco)}
.infra-oci-base{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px 24px;margin-top:26px}
.infra-faixa{grid-column:1/-1}
.infra-faixa-grade{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px 120px}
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
.infra-ico.logo{background:#18294a;background:color-mix(in srgb,var(--marca) 14%,#111c31);color:var(--marca);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--marca) 30%,transparent)}
.infra-ico.logo svg{width:18px;height:18px}
.infra-h3-logo{display:inline-flex;width:16px;height:16px}
.infra-h3-logo svg,.infra-card-logo svg{width:100%;height:100%}
.infra-card-logo{display:inline-block;width:11px;height:11px;margin-right:6px;vertical-align:-1px}
.infra-no-txt{min-width:0;flex:1}
.infra-no-txt b{display:block;font-size:13.5px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.infra-no-txt small{display:block;font-family:ui-monospace,Menlo,monospace;font-size:11px;color:var(--fraco);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.infra-ponto{flex:none;width:9px;height:9px;border-radius:50%;background:var(--sem)}
[data-status=ok]>.infra-no-cab .infra-ponto{background:var(--ok)}
[data-status=alerta]>.infra-no-cab .infra-ponto{background:var(--alerta)}
[data-status=critico]>.infra-no-cab .infra-ponto{background:var(--critico)}
/* Peças futuras (ainda não existem): tracejadas e apagadas. */
.infra-no[data-status=desligado]{border-style:dashed;background:transparent;opacity:.6}
.infra-no[data-status=desligado] .infra-ico{filter:grayscale(1)}
[data-status=desligado]>.infra-no-cab .infra-ponto{background:transparent;box-shadow:inset 0 0 0 1.5px var(--sem)}
.infra-futuro{background:transparent;border-style:dashed}
.infra-futuro h3{opacity:.7}
.infra-no.rodando{border-color:#7c6cf6;animation:infra-rodando 1.6s ease-in-out infinite}
@keyframes infra-rodando{50%{box-shadow:0 0 16px rgba(124,108,246,.45)}}
.infra-aresta.futura{animation:none;stroke-dasharray:3 6;opacity:.45}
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
.infra-consultas{margin-top:16px}
.infra-consultas-cab{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:10px}
.infra-consultas-cab h4{margin:0}
.infra-consultas-cab small{display:block;color:var(--fraco);font-size:11.5px;margin-top:3px}
.infra-abas{display:flex}
.infra-abas .infra-botao{border-radius:0;margin-left:-1px}
.infra-abas .infra-botao:first-child{border-radius:10px 0 0 10px;margin-left:0}
.infra-abas .infra-botao:last-child{border-radius:0 10px 10px 0}
.infra-abas .infra-botao.ativa{background:#2a2466;border-color:#7c6cf6}
.infra-tabela{width:100%;border-collapse:collapse;font-size:12px}
.infra-tabela th{text-align:left;font-weight:600;color:var(--fraco);font-size:11px;padding:6px 8px;border-bottom:1px solid var(--borda);white-space:nowrap}
.infra-tabela td{padding:7px 8px;border-top:1px solid var(--borda);vertical-align:top}
.infra-tabela td.num{text-align:right;font-family:ui-monospace,Menlo,monospace;white-space:nowrap}
.infra-tabela tr.linha{cursor:pointer}
.infra-tabela tr.linha:hover td{background:#14203a}
.infra-tabela code{font-family:ui-monospace,Menlo,monospace;font-size:11.5px;color:#c7d2fe;word-break:break-word}
.infra-tabela .dica{display:block;color:#fbbf24;font-size:11px;margin-top:3px}
.infra-tabela tr.aberta td{background:#101a30}
.infra-tabela pre{margin:0;white-space:pre-wrap;word-break:break-word;font:11.5px/1.5 ui-monospace,Menlo,monospace;color:#e2e8f0;background:#0b1220;border:1px solid var(--borda);border-radius:8px;padding:10px;max-height:320px;overflow:auto}
.infra-tag{display:inline-block;font-size:10.5px;padding:1px 6px;border-radius:6px;background:#1c2a44;color:#9fb3d6;white-space:nowrap}
.infra-tag.ruim{background:#3a1d1d;color:#fca5a5}
.infra-tag.alerta{background:#3a2e12;color:#fcd34d}
.infra-tag.info{background:#172a4a;color:#93c5fd}
.infra-tag.ok{background:#12301f;color:#86efac}
.infra-corr-item{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:4px 10px;align-items:start;padding:8px 0;border-top:1px solid var(--borda);font-size:12px}
.infra-corr-item:first-of-type{border-top:0}
.infra-corr-item b{font-weight:600;color:var(--texto)}
.infra-corr-item .sub{grid-column:2 / 4;color:var(--fraco);font-size:11.5px}
.infra-corr-num{font-family:ui-monospace,Menlo,monospace;color:#c7d2fe}
.infra-corr-aviso{display:grid;grid-template-columns:48px 18px minmax(0,1fr);gap:6px;padding:5px 0;font-size:11.5px;border-top:1px solid var(--borda)}
.infra-corr-aviso:first-of-type{border-top:0}
.infra-corr-aviso time{color:var(--fraco);font-family:ui-monospace,Menlo,monospace}
.infra-corr-aviso p{margin:2px 0 0;color:var(--fraco);white-space:pre-line;overflow:hidden;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical}
.infra-corr-hist{font-size:11.5px;color:var(--fraco);padding:4px 0;border-top:1px solid var(--borda);line-height:1.4}
.infra-corr-hist:first-of-type{border-top:0}
.infra-corr-hist time{font-family:ui-monospace,Menlo,monospace;color:#c7d2fe;margin-right:6px}
.infra-trafego-chips{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 10px}
.infra-trafego-chips .infra-tag{font-size:11.5px;padding:3px 8px}
.infra-trafego-grade{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;margin-top:12px}
.infra-trafego-lista{border:1px solid var(--borda);border-radius:10px;padding:10px;min-width:0}
.infra-trafego-lista h5{margin:0 0 6px;font-size:11.5px;color:var(--fraco);font-weight:600}
.infra-trafego-item{position:relative;display:flex;justify-content:space-between;gap:8px;font-size:11.5px;padding:3px 0}
.infra-trafego-item code{font-family:ui-monospace,Menlo,monospace;color:#c7d2fe;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0}
.infra-trafego-item .num{font-family:ui-monospace,Menlo,monospace;white-space:nowrap}
.infra-trafego-acoes{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}
.infra-botao.perigo{background:#3a1d1d;border-color:#b91c1c;color:#fecaca}
.infra-botao.perigo:hover{background:#4c1f1f}
.infra-botao:disabled{opacity:.5;cursor:not-allowed}
.infra-bloqueados{margin-top:12px}
.infra-bloqueado{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:6px 0;border-top:1px solid var(--borda)}
.infra-bloqueado:first-of-type{border-top:0}
.infra-bloqueado code{font-family:ui-monospace,Menlo,monospace;color:#fca5a5;font-size:12px}
.infra-bloqueado small{display:block;color:var(--fraco);font-size:11px;margin-top:2px}
.infra-msg-ok{border-color:#166534!important;background:#0f2a1c!important;color:#bbf7d0!important;margin-bottom:10px}
.infra-msg-erro{margin-bottom:10px}
.infra-trafego-item i{position:absolute;left:0;bottom:0;height:2px;background:#7c6cf6;opacity:.6;border-radius:2px}
.infra-vigia{margin-top:12px;padding-top:10px;border-top:1px solid var(--borda)}
.infra-vigia h5{margin:0 0 6px;font-size:12px;font-weight:600}
.infra-vigia h5 span{font-weight:500}
.infra-vigia-item{display:flex;gap:10px;font-size:12px;padding:3px 0;color:#cbd5e1}
.infra-vigia-hora{flex:none;color:var(--fraco);font-family:ui-monospace,Menlo,monospace;font-size:11px;padding-top:1px}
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
  .infra-oci-base{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@container infra (max-width:1180px){.infra-oci-grade{grid-template-columns:minmax(0,1fr)}.infra-oci-lb{max-width:320px}}
@container infra (max-width:1100px){.infra-cards{grid-template-columns:repeat(3,minmax(0,1fr))}}
@container infra (max-width:880px){
  .infra-mapa{grid-template-columns:minmax(0,1fr);gap:18px}
  .infra-col-esq .infra-pilha{grid-template-columns:minmax(0,1fr)}
  .infra-faixa-grade{grid-template-columns:minmax(0,1fr)}
  .infra-oci-futuras{grid-template-columns:minmax(0,1fr)}
  .infra-arestas{display:none}
  .infra-baixo{grid-template-columns:1fr}
  .infra-vm-cab{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@container infra (max-width:560px){.infra-vm-grade{grid-template-columns:minmax(0,1fr)}.infra-cards{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (prefers-reduced-motion:reduce){.infra-no.rodando,.infra-aresta,.infra-ao-vivo.ligado i,.infra-no[data-status=critico]{animation:none}}
</style>

<div class="infra" id="infra">
    <div class="infra-barra">
        <div class="infra-ao-vivo" id="infra-ao-vivo"><i></i><span>conectando…</span></div>
        <div style="display:flex;gap:8px">
            <button type="button" class="infra-botao" id="infra-pausar">Pausar</button>
            <div class="infra-zoom" role="group" aria-label="Zoom do mapa">
                <button type="button" class="infra-botao" id="infra-zoom-menos" title="Diminuir zoom" aria-label="Diminuir zoom">−</button>
                <button type="button" class="infra-botao" id="infra-zoom-valor" title="Voltar para 100%">100%</button>
                <button type="button" class="infra-botao" id="infra-zoom-mais" title="Aumentar zoom" aria-label="Aumentar zoom">+</button>
            </div>
            <button type="button" class="infra-botao" id="infra-tela-cheia">Tela cheia</button>
        </div>
    </div>

    <div class="infra-cards">
        <div class="infra-card" id="card-cloudflare"><small><i class="infra-card-logo" data-logo="cloudflare"></i>Cloudflare</small><b>—</b><span>pedidos/min na borda</span><svg class="spark" viewBox="0 0 100 26" preserveAspectRatio="none"></svg></div>
        <div class="infra-card" id="card-origem"><small><i class="infra-card-logo" data-logo="oracle"></i>VM (origem)</small><b>—</b><span>pedidos/min no Nginx</span><svg class="spark" viewBox="0 0 100 26" preserveAspectRatio="none"></svg></div>
        <div class="infra-card" id="card-banco"><small><i class="infra-card-logo" data-logo="mysql"></i>Banco</small><b>—</b><span>queries/s</span><svg class="spark" viewBox="0 0 100 26" preserveAspectRatio="none"></svg></div>
        <div class="infra-card" id="card-pecas"><small>Componentes</small><b>—</b><span>—</span></div>
        <div class="infra-card" id="card-barrados"><small>Cloudflare barrou</small><b>—</b><span>na última hora</span></div>
        <div class="infra-card" id="card-realtime"><small>Realtime</small><b>—</b><span>usuários online</span></div>
    </div>

    <div class="infra-janela" id="infra-janela">
    <div class="infra-mapa" id="infra-mapa">
        <svg class="infra-arestas" id="infra-arestas" aria-hidden="true"></svg>

        <div class="infra-col-esq">
            <section class="infra-grupo">
                <h3>Acesso público</h3>
                <div class="infra-pilha">
                    <div class="infra-no" data-no="visitantes"></div>
                    <div class="infra-no" data-no="cloudflare"></div>
                    <div class="infra-bloqueios" id="infra-bloqueios" hidden></div>
                </div>
            </section>
            <section class="infra-grupo">
                <h3>Automação</h3>
                <div class="infra-pilha">
                    <div class="infra-no" data-no="seguranca"></div>
                    <div class="infra-no" data-no="vigia"></div>
                    <div class="infra-no" data-no="autocorrecao"></div>
                </div>
            </section>
        </div>

        <div class="infra-col-meio">
            <section class="infra-grupo">
                <h3><span class="infra-h3-logo" data-logo="oracle"></span>Oracle Cloud Infrastructure <em>OCI</em></h3>
                <div class="infra-oci-grade">
                    <div class="infra-oci-lb">
                        <div class="infra-no" data-no="lb_futuro"></div>
                    </div>
                    <div class="infra-oci-vms">
                        <section class="infra-sub">
                            <h4>VM 01 · ativa · <?= $e($nomeVm) ?> <em id="infra-vm-resumo"></em></h4>
                            <div class="infra-vm-cab" id="infra-vm-cab"></div>
                            <div class="infra-vm-grade">
                                <div class="infra-no" data-no="nginx"></div>
                                <div class="infra-no" data-no="php"></div>
                                <div class="infra-no" data-no="presenca"></div>
                                <div class="infra-no" data-no="proxysql_futuro"></div>
                                <div class="infra-no" data-no="crons"></div>
                                <div class="infra-no" data-no="fila_ia"></div>
                            </div>
                        </section>
                        <div class="infra-oci-futuras">
                            <section class="infra-sub infra-futuro">
                                <h4>VM 02 · desabilitada</h4>
                                <div class="infra-pilha infra-pilha-vm">
                                    <div class="infra-no" data-no="vm2_futuro"></div>
                                    <div class="infra-no" data-no="proxysql2_futuro"></div>
                                </div>
                            </section>
                            <section class="infra-sub infra-futuro">
                                <h4>VM 03 · desabilitada</h4>
                                <div class="infra-pilha infra-pilha-vm">
                                    <div class="infra-no" data-no="vm3_futuro"></div>
                                    <div class="infra-no" data-no="proxysql3_futuro"></div>
                                </div>
                            </section>
                        </div>
                    </div>
                </div>
                <div class="infra-oci-base">
                    <div class="infra-no" data-no="cron_vm_futuro"></div>
                    <div class="infra-no" data-no="redis"></div>
                    <div class="infra-no" data-no="s3"></div>
                    <div class="infra-no" data-no="fss_futuro"></div>
                </div>
            </section>
        </div>

        <div class="infra-col-dir">
            <section class="infra-grupo">
                <h3><span class="infra-h3-logo" data-logo="mysql"></span>MySQL HeatWave <em>gerenciado pela OCI</em></h3>
                <div class="infra-pilha" id="infra-bancos"></div>
                <div class="infra-pilha" style="margin-top:14px">
                    <div class="infra-no" data-no="celula2_futuro"></div>
                    <div class="infra-no" data-no="celula3_futuro"></div>
                    <div class="infra-no" data-no="oci"></div>
                </div>
            </section>
        </div>

        <div class="infra-faixa">
            <section class="infra-grupo">
                <h3>Proteção dos dados</h3>
                <div class="infra-faixa-grade">
                    <div class="infra-no" data-no="backup_oci_futuro"></div>
                    <div class="infra-no" data-no="backup_banco"></div>
                </div>
            </section>
        </div>
    </div>
    </div>

    <div class="infra-baixo">
        <div class="infra-painel">
            <h4>Atenção agora</h4>
            <div id="infra-alertas"><p class="infra-vazio">Aguardando a primeira leitura…</p></div>
        </div>
        <div class="infra-painel infra-detalhe" id="infra-detalhe">
            <h4>Detalhe</h4>
            <p class="infra-vazio">Clique num componente do mapa.</p>
        </div>
    </div>

    <div class="infra-painel infra-consultas" id="infra-consultas" hidden></div>
    <div class="infra-painel infra-consultas" id="infra-trafego" hidden></div>
    <div class="infra-painel infra-consultas" id="infra-correcoes"><h4>Telegram e correções</h4><p class="infra-vazio">Carregando…</p></div>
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
        olho: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        binoculo: '<circle cx="6.5" cy="16" r="3.5"/><circle cx="17.5" cy="16" r="3.5"/><path d="M10 16h4M3.5 14l2-8.5h3l1.5 8M20.5 14l-2-8.5h-3l-1.5 8M10 9h4"/>',
        escudo: '<path d="M12 3l7 3v5c0 4.6-3 8.4-7 10-4-1.6-7-5.4-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/>',
        chave: '<path d="M14.7 6.3a4 4 0 00-5.4 5.4L3.5 17.5a1.8 1.8 0 002.5 2.5l5.8-5.8a4 4 0 005.4-5.4l-2.6 2.6-2.4-.5-.5-2.4 2.6-2.6z"/><path d="M19 3v3M17.5 4.5h3"/>'
    };
    var ICONE_NO = { visitantes: 'pessoas', cloudflare: 'nuvem', nginx: 'servidor', php: 'servidor', redis: 'camadas', crons: 'relogio', fila_ia: 'robo', presenca: 'pulso', s3: 'pasta', oci: 'olho', vigia: 'binoculo', seguranca: 'escudo', autocorrecao: 'chave' };

    // Logos das tecnologias (Simple Icons, CC0). Peças sem logo seguem com o ícone de linha.
    var LOGOS = {
        "cloudflare":["#F38020","M16.5088 16.8447c.1475-.5068.0908-.9707-.1553-1.3154-.2246-.3164-.6045-.499-1.0615-.5205l-8.6592-.1123a.1559.1559 0 0 1-.1333-.0713c-.0283-.042-.0351-.0986-.021-.1553.0278-.084.1123-.1484.2036-.1562l8.7359-.1123c1.0351-.0489 2.1601-.8868 2.5537-1.9136l.499-1.3013c.0215-.0561.0293-.1128.0147-.168-.5625-2.5463-2.835-4.4453-5.5499-4.4453-2.5039 0-4.6284 1.6177-5.3876 3.8614-.4927-.3658-1.1187-.5625-1.794-.499-1.2026.119-2.1665 1.083-2.2861 2.2856-.0283.31-.0069.6128.0635.894C1.5683 13.171 0 14.7754 0 16.752c0 .1748.0142.3515.0352.5273.0141.083.0844.1475.1689.1475h15.9814c.0909 0 .1758-.0645.2032-.1553l.12-.4268zm2.7568-5.5634c-.0771 0-.1611 0-.2383.0112-.0566 0-.1054.0415-.127.0976l-.3378 1.1744c-.1475.5068-.0918.9707.1543 1.3164.2256.3164.6055.498 1.0625.5195l1.8437.1133c.0557 0 .1055.0263.1329.0703.0283.043.0351.1074.0214.1562-.0283.084-.1132.1485-.204.1553l-1.921.1123c-1.041.0488-2.1582.8867-2.5527 1.914l-.1406.3585c-.0283.0713.0215.1416.0986.1416h6.5977c.0771 0 .1474-.0489.169-.126.1122-.4082.1757-.837.1757-1.2803 0-2.6025-2.125-4.727-4.7344-4.727"],
        "nginx":["#009639","M12 0L1.605 6v12L12 24l10.395-6V6L12 0zm6 16.59c0 .705-.646 1.29-1.529 1.29-.631 0-1.351-.255-1.801-.81l-6-7.141v6.66c0 .721-.57 1.29-1.274 1.29H7.32c-.721 0-1.29-.6-1.29-1.29V7.41c0-.705.63-1.29 1.5-1.29.646 0 1.38.255 1.83.81l5.97 7.141V7.41c0-.721.6-1.29 1.29-1.29h.075c.72 0 1.29.6 1.29 1.29v9.18H18z"],
        "php":["#8B8FD8","M7.01 10.207h-.944l-.515 2.648h.838c.556 0 .97-.105 1.242-.314.272-.21.455-.559.55-1.049.092-.47.05-.802-.124-.995-.175-.193-.523-.29-1.047-.29zM12 5.688C5.373 5.688 0 8.514 0 12s5.373 6.313 12 6.313S24 15.486 24 12c0-3.486-5.373-6.312-12-6.312zm-3.26 7.451c-.261.25-.575.438-.917.551-.336.108-.765.164-1.285.164H5.357l-.327 1.681H3.652l1.23-6.326h2.65c.797 0 1.378.209 1.744.628.366.418.476 1.002.33 1.752a2.836 2.836 0 0 1-.305.847c-.143.255-.33.49-.561.703zm4.024.715l.543-2.799c.063-.318.039-.536-.068-.651-.107-.116-.336-.174-.687-.174H11.46l-.704 3.625H9.388l1.23-6.327h1.367l-.327 1.682h1.218c.767 0 1.295.134 1.586.401s.378.7.263 1.299l-.572 2.944h-1.389zm7.597-2.265a2.782 2.782 0 0 1-.305.847c-.143.255-.33.49-.561.703a2.44 2.44 0 0 1-.917.551c-.336.108-.765.164-1.286.164h-1.18l-.327 1.682h-1.378l1.23-6.326h2.649c.797 0 1.378.209 1.744.628.366.417.477 1.001.331 1.751zM17.766 10.207h-.943l-.516 2.648h.838c.557 0 .971-.105 1.242-.314.272-.21.455-.559.551-1.049.092-.47.049-.802-.125-.995s-.524-.29-1.047-.29z"],
        "redis":["#FF4438","M22.71 13.145c-1.66 2.092-3.452 4.483-7.038 4.483-3.203 0-4.397-2.825-4.48-5.12.701 1.484 2.073 2.685 4.214 2.63 4.117-.133 6.94-3.852 6.94-7.239 0-4.05-3.022-6.972-8.268-6.972-3.752 0-8.4 1.428-11.455 3.685C2.59 6.937 3.885 9.958 4.35 9.626c2.648-1.904 4.748-3.13 6.784-3.744C8.12 9.244.886 17.05 0 18.425c.1 1.261 1.66 4.648 2.424 4.648.232 0 .431-.133.664-.365a100.49 100.49 0 0 0 5.54-6.765c.222 3.104 1.748 6.898 6.014 6.898 3.819 0 7.604-2.756 9.33-8.965.2-.764-.73-1.361-1.261-.73zm-4.349-5.013c0 1.959-1.926 2.922-3.685 2.922-.941 0-1.664-.247-2.235-.568 1.051-1.592 2.092-3.225 3.21-4.973 1.972.334 2.71 1.43 2.71 2.619z"],
        "node":["#5FA04E","M11.998,24c-0.321,0-0.641-0.084-0.922-0.247l-2.936-1.737c-0.438-0.245-0.224-0.332-0.08-0.383 c0.585-0.203,0.703-0.25,1.328-0.604c0.065-0.037,0.151-0.023,0.218,0.017l2.256,1.339c0.082,0.045,0.197,0.045,0.272,0l8.795-5.076 c0.082-0.047,0.134-0.141,0.134-0.238V6.921c0-0.099-0.053-0.192-0.137-0.242l-8.791-5.072c-0.081-0.047-0.189-0.047-0.271,0 L3.075,6.68C2.99,6.729,2.936,6.825,2.936,6.921v10.15c0,0.097,0.054,0.189,0.139,0.235l2.409,1.392 c1.307,0.654,2.108-0.116,2.108-0.89V7.787c0-0.142,0.114-0.253,0.256-0.253h1.115c0.139,0,0.255,0.112,0.255,0.253v10.021 c0,1.745-0.95,2.745-2.604,2.745c-0.508,0-0.909,0-2.026-0.551L2.28,18.675c-0.57-0.329-0.922-0.945-0.922-1.604V6.921 c0-0.659,0.353-1.275,0.922-1.603l8.795-5.082c0.557-0.315,1.296-0.315,1.848,0l8.794,5.082c0.57,0.329,0.924,0.944,0.924,1.603 v10.15c0,0.659-0.354,1.273-0.924,1.604l-8.794,5.078C12.643,23.916,12.324,24,11.998,24z M19.099,13.993 c0-1.9-1.284-2.406-3.987-2.763c-2.731-0.361-3.009-0.548-3.009-1.187c0-0.528,0.235-1.233,2.258-1.233 c1.807,0,2.473,0.389,2.747,1.607c0.024,0.115,0.129,0.199,0.247,0.199h1.141c0.071,0,0.138-0.031,0.186-0.081 c0.048-0.054,0.074-0.123,0.067-0.196c-0.177-2.098-1.571-3.076-4.388-3.076c-2.508,0-4.004,1.058-4.004,2.833 c0,1.925,1.488,2.457,3.895,2.695c2.88,0.282,3.103,0.703,3.103,1.269c0,0.983-0.789,1.402-2.642,1.402 c-2.327,0-2.839-0.584-3.011-1.742c-0.02-0.124-0.126-0.215-0.253-0.215h-1.137c-0.141,0-0.254,0.112-0.254,0.253 c0,1.482,0.806,3.248,4.655,3.248C17.501,17.007,19.099,15.91,19.099,13.993z"],
        "mysql":["#5B9BD5","M16.405 5.501c-.115 0-.193.014-.274.033v.013h.014c.054.104.146.18.214.273.054.107.1.214.154.32l.014-.015c.094-.066.14-.172.14-.333-.04-.047-.046-.094-.08-.14-.04-.067-.126-.1-.18-.153zM5.77 18.695h-.927a50.854 50.854 0 00-.27-4.41h-.008l-1.41 4.41H2.45l-1.4-4.41h-.01a72.892 72.892 0 00-.195 4.41H0c.055-1.966.192-3.81.41-5.53h1.15l1.335 4.064h.008l1.347-4.064h1.095c.242 2.015.384 3.86.428 5.53zm4.017-4.08c-.378 2.045-.876 3.533-1.492 4.46-.482.716-1.01 1.073-1.583 1.073-.153 0-.34-.046-.566-.138v-.494c.11.017.24.026.386.026.268 0 .483-.075.647-.222.197-.18.295-.382.295-.605 0-.155-.077-.47-.23-.944L6.23 14.615h.91l.727 2.36c.164.536.233.91.205 1.123.4-1.064.678-2.227.835-3.483zm12.325 4.08h-2.63v-5.53h.885v4.85h1.745zm-3.32.135l-1.016-.5c.09-.076.177-.158.255-.25.433-.506.648-1.258.648-2.253 0-1.83-.718-2.746-2.155-2.746-.704 0-1.254.232-1.65.697-.43.508-.646 1.256-.646 2.245 0 .972.19 1.686.574 2.14.35.41.877.615 1.583.615.264 0 .506-.033.725-.098l1.325.772.36-.622zM15.5 17.588c-.225-.36-.337-.94-.337-1.736 0-1.393.424-2.09 1.27-2.09.443 0 .77.167.977.5.224.362.336.936.336 1.723 0 1.404-.424 2.108-1.27 2.108-.445 0-.77-.167-.978-.5zm-1.658-.425c0 .47-.172.856-.516 1.156-.344.3-.803.45-1.384.45-.543 0-1.064-.172-1.573-.515l.237-.476c.438.22.833.328 1.19.328.332 0 .593-.073.783-.22a.754.754 0 00.3-.615c0-.33-.23-.61-.648-.845-.388-.213-1.163-.657-1.163-.657-.422-.307-.632-.636-.632-1.177 0-.45.157-.81.47-1.085.315-.278.72-.415 1.22-.415.512 0 .98.136 1.4.41l-.213.476a2.726 2.726 0 00-1.064-.23c-.283 0-.502.068-.654.206a.685.685 0 00-.248.524c0 .328.234.61.666.85.393.215 1.187.67 1.187.67.433.305.648.63.648 1.168zm9.382-5.852c-.535-.014-.95.04-1.297.188-.1.04-.26.04-.274.167.055.053.063.14.11.214.08.134.218.313.346.407.14.11.28.216.427.31.26.16.555.255.81.416.145.094.293.213.44.313.073.05.12.14.214.172v-.02c-.046-.06-.06-.147-.105-.214-.067-.067-.134-.127-.2-.193a3.223 3.223 0 00-.695-.675c-.214-.146-.682-.35-.77-.595l-.013-.014c.146-.013.32-.066.46-.106.227-.06.435-.047.67-.106.106-.027.213-.06.32-.094v-.06c-.12-.12-.21-.283-.334-.395a8.867 8.867 0 00-1.104-.823c-.21-.134-.476-.22-.697-.334-.08-.04-.214-.06-.26-.127-.12-.146-.19-.34-.275-.514a17.69 17.69 0 01-.547-1.163c-.12-.262-.193-.523-.34-.763-.69-1.137-1.437-1.826-2.586-2.5-.247-.14-.543-.2-.856-.274-.167-.008-.334-.02-.5-.027-.11-.047-.216-.174-.31-.235-.38-.24-1.364-.76-1.644-.072-.18.434.267.862.422 1.082.115.153.26.328.34.5.047.116.06.235.107.356.106.294.207.622.347.897.073.14.153.287.247.413.054.073.146.107.167.227-.094.136-.1.334-.154.5-.24.757-.146 1.693.194 2.25.107.166.362.534.703.393.3-.12.234-.5.32-.835.02-.08.007-.133.048-.187v.015c.094.188.188.367.274.555.206.328.566.668.867.895.16.12.287.328.487.402v-.02h-.015c-.043-.058-.1-.086-.154-.133a3.445 3.445 0 01-.35-.4 8.76 8.76 0 01-.747-1.218c-.11-.21-.202-.436-.29-.643-.04-.08-.04-.2-.107-.24-.1.146-.247.273-.32.453-.127.288-.14.642-.188 1.01-.027.007-.014 0-.027.014-.214-.052-.287-.274-.367-.46-.2-.475-.233-1.238-.06-1.785.047-.14.247-.582.167-.716-.042-.127-.174-.2-.247-.303a2.478 2.478 0 01-.24-.427c-.16-.374-.24-.788-.414-1.162-.08-.173-.22-.354-.334-.513-.127-.18-.267-.307-.368-.52-.033-.073-.08-.194-.027-.274.014-.054.042-.075.094-.09.088-.072.335.022.422.062.247.1.455.194.662.334.094.066.195.193.315.226h.14c.214.047.455.014.655.073.355.114.675.28.962.46a5.953 5.953 0 012.085 2.286c.08.154.115.295.188.455.14.33.313.663.455.982.14.315.275.636.476.897.1.14.502.213.682.286.133.06.34.115.46.188.23.14.454.3.67.454.11.076.443.243.463.378z"],
        "oracle":["#F80000","M16.412 4.412h-8.82a7.588 7.588 0 0 0-.008 15.176h8.828a7.588 7.588 0 0 0 0-15.176zm-.193 12.502H7.786a4.915 4.915 0 0 1 0-9.828h8.433a4.914 4.914 0 1 1 0 9.828z"],
        "s3":["#569A31","M20.913 13.147l.12-.895c.947.576 1.258.922 1.354 1.071-.16.031-.562.046-1.474-.176zm-2.174 7.988a.547.547 0 0 0-.005.073c0 .084-.207.405-1.124.768a10.28 10.28 0 0 1-1.438.432c-1.405.325-3.128.504-4.853.504-4.612 0-7.412-1.184-7.412-1.704a.547.547 0 0 0-.005-.073L1.81 5.602c.135.078.28.154.432.227.042.02.086.038.128.057.134.062.272.122.417.18l.179.069c.154.058.314.114.478.168.043.013.084.029.13.043.207.065.423.127.646.187l.176.044c.175.044.353.087.534.127a23.414 23.414 0 0 0 .843.17l.121.023c.252.045.508.085.768.122.071.011.144.02.216.03.2.027.4.053.604.077l.24.027c.245.026.49.05.74.07l.081.009c.275.022.552.04.83.056l.233.012c.21.01.422.018.633.025a33.088 33.088 0 0 0 2.795-.026l.232-.011c.278-.016.555-.034.83-.056l.08-.008c.25-.02.497-.045.742-.072l.238-.026c.205-.024.408-.05.609-.077.07-.01.141-.019.211-.03.261-.037.519-.078.772-.122l.111-.02c.215-.04.427-.082.634-.125l.212-.047c.186-.041.368-.085.546-.13l.166-.042c.225-.06.444-.122.654-.189.04-.012.077-.026.115-.038a10.6 10.6 0 0 0 .493-.173c.058-.021.114-.044.17-.066.15-.06.293-.12.43-.185.038-.017.079-.034.116-.052.153-.073.3-.15.436-.228l-.976 7.245c-2.488-.78-5.805-2.292-7.311-3a1.09 1.09 0 0 0-1.088-1.085c-.6 0-1.088.489-1.088 1.088 0 .6.488 1.089 1.088 1.089.196 0 .378-.056.537-.148 1.72.812 5.144 2.367 7.715 3.15zm-7.42-20.047c5.677 0 9.676 1.759 9.75 2.736l-.014.113c-.01.033-.031.067-.048.101-.015.028-.026.057-.047.087-.024.033-.058.068-.09.102-.028.03-.051.06-.084.09-.038.035-.087.07-.133.105-.04.03-.074.06-.119.091-.053.036-.116.071-.177.107-.05.03-.095.06-.15.09-.068.036-.147.073-.222.11-.059.028-.114.057-.177.085-.084.038-.177.074-.268.111-.068.027-.13.054-.203.082-.097.036-.205.072-.31.107-.075.026-.148.053-.228.079-.111.035-.233.069-.35.103-.085.024-.165.05-.253.073-.124.034-.258.065-.389.098-.093.022-.181.046-.278.068-.139.032-.287.061-.433.091-.098.02-.191.041-.293.06-.155.03-.32.057-.482.084-.1.018-.198.036-.302.052-.166.026-.342.048-.515.072-.11.014-.213.03-.325.044-.181.023-.372.041-.56.06-.11.012-.218.025-.332.036-.188.016-.386.029-.58.043-.122.009-.24.02-.364.028-.207.012-.422.02-.635.028-.12.005-.234.012-.354.016a35.605 35.605 0 0 1-2.069 0c-.12-.004-.234-.011-.352-.016-.214-.008-.43-.016-.637-.028-.122-.008-.238-.02-.36-.027-.195-.015-.394-.028-.584-.044-.11-.01-.215-.024-.324-.035-.19-.02-.384-.038-.568-.06l-.315-.044c-.176-.024-.355-.046-.525-.073-.1-.015-.192-.033-.29-.05-.167-.028-.335-.055-.494-.086-.096-.018-.183-.038-.276-.056-.151-.032-.305-.062-.45-.095-.09-.02-.173-.043-.26-.064-.138-.034-.277-.067-.407-.102-.082-.022-.157-.046-.235-.069a11.75 11.75 0 0 1-.368-.108c-.075-.024-.141-.049-.213-.073-.11-.037-.223-.075-.325-.113-.067-.025-.125-.051-.188-.077-.096-.038-.195-.076-.282-.115-.06-.027-.11-.054-.166-.08-.08-.039-.162-.077-.233-.116-.052-.028-.094-.055-.142-.084-.063-.038-.13-.075-.185-.113-.043-.029-.075-.058-.113-.086-.048-.037-.098-.073-.139-.11-.032-.029-.054-.057-.08-.087-.033-.035-.069-.07-.093-.104-.02-.03-.031-.058-.046-.086-.018-.035-.039-.068-.049-.102l-.015-.113c.076-.977 4.074-2.736 9.748-2.736zm12.182 12.124c-.118-.628-.84-1.291-2.31-2.128l.963-7.16a.531.531 0 0 0 .005-.073C22.16 1.581 16.447 0 11.32 0 6.194 0 .482 1.581.482 3.851a.58.58 0 0 0 .005.072L2.819 21.25c.071 2.002 5.236 2.75 8.5 2.75 1.805 0 3.615-.188 5.098-.531.598-.138 1.133-.3 1.592-.48 1.18-.467 1.789-1.053 1.813-1.739l.945-7.018c.557.131 1.016.197 1.389.197.54 0 .902-.137 1.134-.413a.956.956 0 0 0 .21-.804Z"]};
    var LOGO_NO = { backup_banco: 's3', cloudflare: 'cloudflare', nginx: 'nginx', php: 'php', redis: 'redis', presenca: 'node', s3: 's3', oci: 'oracle' };
    function svgLogo(nome) { var l = LOGOS[nome]; return l ? '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' + l[1] + '"/></svg>' : ''; }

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

    // Peças planejadas para quando o sistema escalar. Aparecem desligadas, com ligações tracejadas.
    var desligado = function (id, titulo, resumo, papel, extra) {
        return Object.assign({ id: id, titulo: titulo, status: 'desligado', resumo: resumo, linhas: [['Situação', 'Desabilitado · expansão prevista'], ['Papel', papel]] }, extra || {});
    };
    var FUTUROS = {
        lb_futuro: desligado('lb_futuro', 'OCI Load Balancer', 'desligado · entre VMs', 'Distribui os pedidos da Cloudflare entre as VMs de aplicação.', { logo: 'oracle' }),
        vm2_futuro: desligado('vm2_futuro', 'Aplicação 02', 'Nginx + PHP', 'Cópia da VM 01 atrás do balanceador.', { logo: 'nginx' }),
        vm3_futuro: desligado('vm3_futuro', 'Aplicação 03', 'Nginx + PHP', 'Cópia da VM 01 atrás do balanceador.', { logo: 'nginx' }),
        proxysql_futuro: desligado('proxysql_futuro', 'ProxySQL', 'desligado · roteia escolas', 'Fica entre o PHP e o MySQL: reaproveita conexões e manda cada escola para a célula dela.'),
        proxysql2_futuro: desligado('proxysql2_futuro', 'ProxySQL', 'desligado', 'Mesmo papel do ProxySQL da VM 01.'),
        proxysql3_futuro: desligado('proxysql3_futuro', 'ProxySQL', 'desligado', 'Mesmo papel do ProxySQL da VM 01.'),
        cron_vm_futuro: desligado('cron_vm_futuro', 'VM de cron', 'desligada', 'Tira os crons das VMs de aplicação quando houver mais de uma.', { logo: 'oracle' }),
        fss_futuro: desligado('fss_futuro', 'OCI File Storage', 'desligado · FSS', 'Disco de arquivos compartilhado entre as VMs.', { logo: 'oracle' }),
        celula2_futuro: desligado('celula2_futuro', 'Célula 02', 'desligada · próximas escolas', 'Segundo servidor de escolas: entra quando a célula 01 encher.', { grupo: 'banco' }),
        celula3_futuro: desligado('celula3_futuro', 'Célula 03', 'desligada · próximas escolas', 'Terceiro servidor de escolas.', { grupo: 'banco' }),
        backup_oci_futuro: desligado('backup_oci_futuro', 'Backup por escola', 'desligado · outra região OCI', 'Cópia de cada escola em outra região da Oracle Cloud.', { logo: 'oracle' })
    };
    function arestasTodas() {
        var reais = (estado && estado.arestas) || [], principal = null;
        Object.keys((estado && estado.nos) || {}).forEach(function (id) { if (!principal && estado.nos[id].grupo === 'banco') principal = id; });
        var f = function (de, para, rotulo) { return { de: de, para: para, futura: true, rotulo: rotulo }; };
        var futuras = [
            f('cloudflare', 'lb_futuro'), f('lb_futuro', 'nginx'), f('lb_futuro', 'vm2_futuro'), f('lb_futuro', 'vm3_futuro'),
            f('php', 'proxysql_futuro'), f('vm2_futuro', 'proxysql2_futuro'), f('vm3_futuro', 'proxysql3_futuro'),
            f('proxysql_futuro', 'celula2_futuro'), f('proxysql_futuro', 'celula3_futuro')
        ];
        if (principal) {
            futuras.push(f('proxysql_futuro', principal), f(principal, 'backup_oci_futuro', 'outra região'));
        }
        futuras.push(f('backup_oci_futuro', 'backup_banco', 'cópia externa'));
        // O vigia lê tudo: Cloudflare (barrados, 5xx), logs do PHP, consultas do MySQL e métricas da OCI.
        var au = function (de, para, rotulo) { return { de: de, para: para, fluxo: null, rotulo: rotulo }; };
        var automacao = [au('cloudflare', 'seguranca', 'waf · 5xx'), au('php', 'vigia', 'logs'), au('oci', 'vigia', 'métricas'),
            au('seguranca', 'vigia', 'eventos'), au('vigia', 'autocorrecao', 'telegram')];
        if (principal) automacao.push(au(principal, 'vigia', 'consultas'));
        return reais.concat(automacao, futuras);
    }

    // Automação: vigia (cron a cada minuto), segurança (Cloudflare) e a rotina de autocorreção (Telegram).
    function quandoFoi(t) {
        if (!t) return '—';
        var s = Math.max(0, Math.round(Date.now() / 1000 - t));
        if (s < 90) return 'há ' + s + ' s';
        if (s < 5400) return 'há ' + Math.round(s / 60) + ' min';
        if (s < 172800) return 'há ' + Math.round(s / 3600) + ' h';
        return 'há ' + Math.round(s / 86400) + ' dias';
    }
    function nosAutomacao() {
        var d = correcoes.dados || {}, v = d.vigia || {}, c = d.correcoes || {}, r = c.resumo || {}, av = d.avisos || [];
        var inicioDia = new Date(); inicioDia.setHours(0, 0, 0, 0);
        var hoje = av.filter(function (a) { return a.t * 1000 >= inicioDia.getTime() && a.tipo !== 'resumo'; }).length;
        var idade = v.rodou_em ? Date.now() / 1000 - v.rodou_em : null;
        var stVigia = idade === null ? 'sem_dados' : idade < 180 ? 'ok' : idade < 600 ? 'alerta' : 'critico';
        var vigia = {
            id: 'vigia', titulo: 'Vigia', status: correcoes.dados ? stVigia : 'sem_dados',
            resumo: v.rodou_em ? 'rodou ' + quandoFoi(v.rodou_em) + ' · ' + hoje + ' aviso' + (hoje === 1 ? '' : 's') + ' hoje' : 'aguardando leitura',
            linhas: [['O que faz', 'Confere os componentes, logs, 5xx e consultas lentas a cada minuto e avisa no Telegram'],
                ['Última rodada', v.rodou_em ? horaCurta(v.rodou_em) + ' (' + quandoFoi(v.rodou_em) + ')' : '—'],
                ['Componentes acompanhados', num(v.componentes || 0)],
                ['Avisos hoje', num(hoje)],
                ['Último aviso', av[0] ? horaCurta(av[0].t) + ' · ' + av[0].titulo : '—']],
            mensagem: stVigia === 'critico' ? 'O vigia não roda há mais de 10 min: confira o cron do container PHP.' : null
        };
        var k = (estado && estado.cards) || {}, cf = (estado && estado.nos && estado.nos.cloudflare && estado.nos.cloudflare.metricas) || {};
        var nIps = bloqueios.lista ? bloqueios.lista.length : null, e5 = cf.erros_5xx_10min || {}, total5 = 0;
        Object.keys(e5).forEach(function (s) { total5 += +e5[s] || 0; });
        var seguranca = {
            id: 'seguranca', titulo: 'Segurança', status: !estado ? 'sem_dados' : (total5 >= 100 ? 'critico' : (total5 >= 20 || bloqueios.erro ? 'alerta' : 'ok')),
            resumo: compacto(k.barrados_hora || 0) + ' barrados/h' + (nIps !== null ? ' · ' + nIps + ' IP' + (nIps === 1 ? '' : 's') + ' bloqueado' + (nIps === 1 ? '' : 's') : ''),
            linhas: [['Cloudflare barrou (1 h)', compacto(k.barrados_hora || 0)], ['Cloudflare barrou (hoje)', k.barrados_dia === null || k.barrados_dia === undefined ? '—' : compacto(k.barrados_dia)],
                ['IPs bloqueados por você', nIps === null ? '—' : num(nIps)], ['Erros 5xx (10 min)', num(total5)],
                ['Onde agir', 'Clique na Cloudflare para ver quem acessa e bloquear IPs']],
            mensagem: bloqueios.erro || null
        };
        var stCorr = !c.publicado_em ? 'sem_dados' : (r.problemas ? 'critico' : (r.aguardando || c.atrasado ? 'alerta' : 'ok'));
        var partes = [];
        if (r.aguardando) partes.push(r.aguardando + ' aguardando ok');
        if (r.em_andamento) partes.push(r.em_andamento + ' no ar');
        if (r.resolvidas) partes.push(r.resolvidas + ' resolvida' + (r.resolvidas === 1 ? '' : 's'));
        var autocorrecao = {
            id: 'autocorrecao', titulo: 'Autocorreção', status: stCorr,
            resumo: c.publicado_em ? (partes.join(' · ') || 'nada pendente') : 'sem dados da rotina',
            linhas: [['Como funciona', 'Analisa erros e consultas lentas às 7h30, propõe no Telegram e sobe só depois do seu "ok N"'],
                ['Aguardando seu ok', num(r.aguardando || 0)], ['No ar / conferindo', num(r.em_andamento || 0)],
                ['Resolvidas', num(r.resolvidas || 0)], ['Com problema', num(r.problemas || 0)],
                ['Rotina atualizada', c.publicado_em ? horaCurta(c.publicado_em) + ' (' + quandoFoi(c.publicado_em) + ')' : '—']],
            mensagem: c.atrasado ? 'A rotina não atualiza há mais de 2 dias (ela roda no Mac: ligado e com o app aberto?).' : 'Lista completa no quadro "Telegram e correções", abaixo do mapa.'
        };
        return { vigia: vigia, seguranca: seguranca, autocorrecao: autocorrecao };
    }

    function todosNos() {
        if (!estado) return {};
        var nos = Object.assign({}, estado.nos), p = noPresenca(), au = nosAutomacao();
        nos.visitantes = p.visitantes; nos.presenca = p.presenca;
        nos.vigia = au.vigia; nos.seguranca = au.seguranca; nos.autocorrecao = au.autocorrecao;
        Object.keys(FUTUROS).forEach(function (id) { nos[id] = FUTUROS[id]; });
        return nos;
    }

    function pintarNo(caixa, no) {
        caixa.setAttribute('data-status', no.status || 'sem_dados');
        caixa.classList.toggle('selecionado', selecionado === no.id);
        caixa.classList.toggle('rodando', !!no.rodando);
        caixa.innerHTML = '';
        var cab = el('div', 'infra-no-cab');
        var ico = el('span', 'infra-ico'), marca = no.logo || LOGO_NO[no.id] || (no.grupo === 'banco' ? 'mysql' : '');
        if (LOGOS[marca]) {
            ico.className = 'infra-ico logo';
            ico.style.setProperty('--marca', LOGOS[marca][0]);
            ico.innerHTML = svgLogo(marca);
        } else {
            ico.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + (ICONES[ICONE_NO[no.id] || 'banco']) + '</svg>';
        }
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
        if (!lista.length) alvo.appendChild(el('p', 'infra-vazio', 'Tudo dentro do normal.'));
        lista.forEach(function (n) {
            var linha = el('div', 'infra-alerta'), bola = el('i'), txt = el('div');
            bola.style.background = COR[n.status];
            txt.appendChild(el('b', '', n.titulo + ' — '));
            txt.appendChild(document.createTextNode(n.mensagem || n.resumo || ''));
            linha.appendChild(bola); linha.appendChild(txt);
            linha.addEventListener('click', function () { selecionar(n.id); });
            alvo.appendChild(linha);
        });
        pintarVigia(alvo);
    }

    // Avisos que o vigia (cron a cada minuto) mandou pelo Telegram.
    function pintarVigia(alvo) {
        var v = estado.vigia || {}, caixa = el('div', 'infra-vigia');
        var cab = el('h5', '', 'Avisos no Telegram ');
        var idade = v.rodou_em ? Math.round(Date.now() / 1000 - v.rodou_em) : null;
        var situacao = !v.telegram ? 'Telegram não configurado' : (idade === null ? 'vigia ainda não rodou' : (idade > 300 ? 'vigia parado há ' + Math.round(idade / 60) + ' min' : 'vigia ativo'));
        var sit = el('span', '', '· ' + situacao);
        sit.style.color = !v.telegram || idade === null || idade > 300 ? COR.alerta : COR.ok;
        cab.appendChild(sit);
        caixa.appendChild(cab);
        var icone = { problema: '⚠️', piorou: '🔴', melhorou: '🟡', resolvido: '✅', lembrete: '⏰', resumo: '📋' };
        (v.avisos || []).forEach(function (a) {
            var linha = el('div', 'infra-vigia-item');
            var quando = new Date(a.t * 1000).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
            linha.appendChild(el('span', 'infra-vigia-hora', quando));
            linha.appendChild(el('span', '', (icone[a.tipo] || '•') + ' ' + a.titulo + (a.tipo === 'resumo' ? '' : ' — ' + (a.texto || a.tipo)) + (a.enviado ? '' : ' (não enviado)')));
            caixa.appendChild(linha);
        });
        if (!(v.avisos || []).length) caixa.appendChild(el('p', 'infra-vazio', 'Nenhum aviso enviado ainda.'));
        alvo.appendChild(caixa);
    }

    // Consultas mais pesadas do MySQL: busca sob demanda (só com um MySQL selecionado) e a cada 60 s.
    var consultas = { ordem: 'total', dados: null, buscadoEm: 0, buscando: false, abertas: {} };
    function pintarConsultas(nos) {
        var painel = document.getElementById('infra-consultas'), n = nos[selecionado];
        var mostrar = !!(n && n.grupo === 'banco' && n.status !== 'desligado');
        painel.hidden = !mostrar;
        if (mostrar && !consultas.buscando && Date.now() - consultas.buscadoEm > 60000) buscarConsultas();
    }
    function buscarConsultas() {
        consultas.buscando = true;
        if (!consultas.dados) desenharConsultas();
        fetch(BASE + '/consultas?ordem=' + encodeURIComponent(consultas.ordem), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { consultas.dados = d; })
            .catch(function () { consultas.dados = { erro: 'Não foi possível buscar as consultas agora.' }; })
            .then(function () { consultas.buscando = false; consultas.buscadoEm = Date.now(); desenharConsultas(); });
    }
    function tempo(ms) {
        if (ms === null || ms === undefined) return '—';
        if (ms >= 60000) return fmt1.format(ms / 60000) + ' min';
        if (ms >= 1000) return fmt1.format(ms / 1000) + ' s';
        return fmt1.format(ms) + ' ms';
    }
    function desenharConsultas() {
        var painel = document.getElementById('infra-consultas'), d = consultas.dados;
        painel.innerHTML = '';
        var cab = el('div', 'infra-consultas-cab'), tit = el('div');
        tit.appendChild(el('h4', '', 'Consultas mais pesadas do MySQL'));
        var sub = 'Agrupadas pela forma da consulta (valores viram ?). Clique numa linha para ver o SQL inteiro.';
        if (d && d.desde) sub = 'Acumulado desde ' + new Date(d.desde.replace(' ', 'T')).toLocaleDateString('pt-BR') + ' · ' + sub;
        tit.appendChild(el('small', '', sub));
        cab.appendChild(tit);
        var abas = el('div', 'infra-abas');
        [['total', 'Tempo total'], ['media', 'Mais lentas'], ['vezes', 'Mais frequentes'], ['linhas', 'Mais linhas lidas']].forEach(function (a) {
            var b = el('button', 'infra-botao' + (consultas.ordem === a[0] ? ' ativa' : ''), a[1]);
            b.type = 'button';
            b.addEventListener('click', function () { consultas.ordem = a[0]; consultas.abertas = {}; consultas.dados = null; buscarConsultas(); });
            abas.appendChild(b);
        });
        cab.appendChild(abas);
        painel.appendChild(cab);

        if (!d) { painel.appendChild(el('p', 'infra-vazio', 'Buscando no performance_schema…')); return; }
        if (d.erro) { painel.appendChild(el('div', 'infra-msg', d.erro)); return; }
        var ig = d.ignoradas || {}, partes = [];
        if (ig.backup && ig.backup.qtd) partes.push('backup noturno (' + tempo(ig.backup.total_s * 1000) + ')');
        if (ig.monitoramento && ig.monitoramento.qtd) partes.push('monitoramento da OCI (' + tempo(ig.monitoramento.total_s * 1000) + ')');
        if (partes.length || d.tabela_cheia) {
            var aviso = el('p', 'infra-vazio', (partes.length ? 'Fora do ranking: ' + partes.join(' e ') + '. ' : '')
                + (d.tabela_cheia ? 'A tabela de estatísticas do MySQL está cheia: formas de consulta novas podem não aparecer.' : ''));
            aviso.style.margin = '0 0 8px';
            painel.appendChild(aviso);
        }

        var t = el('table', 'infra-tabela'), hr = el('tr');
        ['#', 'Escola', 'Consulta', 'Vezes', 'Média', 'Máx', 'Total', 'Linhas lidas → devolvidas', 'Sem índice'].forEach(function (h, i) {
            var th = el('th', '', h); if (i >= 3) th.style.textAlign = 'right'; hr.appendChild(th);
        });
        var thead = el('thead'); thead.appendChild(hr); t.appendChild(thead);
        var tb = el('tbody');
        (d.consultas || []).forEach(function (c, i) {
            var tr = el('tr', 'linha' + (consultas.abertas[c.digest] ? ' aberta' : ''));
            tr.appendChild(el('td', 'num', String(i + 1)));
            var esc = el('td'); esc.appendChild(el('span', 'infra-tag', (c.escola || '—').replace(/^educa_\d+_/, ''))); tr.appendChild(esc);
            var sq = el('td'); sq.appendChild(el('code', '', c.sql.length > 150 ? c.sql.slice(0, 150) + '…' : c.sql));
            (c.dicas || []).slice(0, 2).forEach(function (x) { sq.appendChild(el('span', 'dica', '→ ' + x)); });
            tr.appendChild(sq);
            tr.appendChild(el('td', 'num', num(c.vezes)));
            tr.appendChild(el('td', 'num', tempo(c.media_ms)));
            tr.appendChild(el('td', 'num', tempo(c.max_ms)));
            tr.appendChild(el('td', 'num', tempo(c.total_s * 1000)));
            tr.appendChild(el('td', 'num', compacto(c.lidas) + ' → ' + compacto(c.devolvidas)));
            var si = el('td', 'num'); si.appendChild(el('span', 'infra-tag' + (c.sem_indice_pct >= 50 ? ' ruim' : ''), c.sem_indice_pct + '%')); tr.appendChild(si);
            tr.addEventListener('click', function () { consultas.abertas[c.digest] = !consultas.abertas[c.digest]; desenharConsultas(); });
            tb.appendChild(tr);
            if (consultas.abertas[c.digest]) {
                var det = el('tr', 'aberta'), td = el('td');
                td.colSpan = 9;
                td.appendChild(el('pre', '', c.sql));
                (c.dicas || []).forEach(function (x) { td.appendChild(el('span', 'dica', '→ ' + x)); });
                var info = el('p', 'infra-vazio', 'Banco: ' + (c.escola || '—') + (c.ultima ? ' · última execução ' + new Date(c.ultima.replace(' ', 'T')).toLocaleString('pt-BR') : '') + (c.tmp_disco ? ' · ' + num(c.tmp_disco) + ' tabelas temporárias em disco' : ''));
                info.style.margin = '6px 0 0';
                td.appendChild(info);
                var copiar = el('button', 'infra-botao', 'Copiar SQL');
                copiar.type = 'button'; copiar.style.marginTop = '8px';
                copiar.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    if (navigator.clipboard) navigator.clipboard.writeText(c.sql).then(function () { copiar.textContent = 'Copiado'; });
                });
                td.appendChild(copiar);
                det.appendChild(td);
                tb.appendChild(det);
            }
        });
        t.appendChild(tb);
        if (!(d.consultas || []).length) painel.appendChild(el('p', 'infra-vazio', 'Nenhuma consulta da plataforma nesta lista.'));
        else painel.appendChild(t);
    }

    // Quem bate na Cloudflare: busca sob demanda (só com a Cloudflare selecionada) e a cada 60 s.
    var trafego = { periodo: '1h', filtro: 'todos', dados: null, buscadoEm: 0, buscando: false, abertos: {} };
    var TIPOS_IP = {
        suspeito: ['Suspeito', 'ruim'], robo: ['Robô', 'alerta'], buscador: ['Buscador', 'info'],
        integracao: ['Integração', 'info'], normal: ['Navegador', '']
    };
    function pintarTrafego(nos) {
        var painel = document.getElementById('infra-trafego'), n = nos[selecionado];
        var mostrar = !!(n && n.id === 'cloudflare' && n.status !== 'sem_dados');
        painel.hidden = !mostrar;
        if (mostrar && !trafego.buscando && Date.now() - trafego.buscadoEm > 60000) { buscarTrafego(); buscarBloqueios(); }
    }
    // IPs bloqueados na Cloudflare (regras de acesso por IP). Escrita só com confirmação.
    var bloqueios = { lista: null, erro: null, msg: null, enviando: {} };
    function porIpBloqueado() {
        var m = {};
        (bloqueios.lista || []).forEach(function (b) { m[b.ip] = b; });
        return m;
    }
    function buscarBloqueios() {
        return fetch(BASE + '/bloqueios', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { bloqueios.lista = d.bloqueios || []; bloqueios.erro = d.erro || null; })
            .catch(function () { bloqueios.erro = 'Não foi possível ler os bloqueios da Cloudflare.'; })
            .then(function () { if (trafego.dados) desenharTrafego(); });
    }
    function enviarBloqueio(caminho, corpo, chave) {
        var meta = document.querySelector('meta[name="csrf-token"]');
        bloqueios.enviando[chave] = true; bloqueios.msg = null; desenharTrafego();
        return fetch(BASE + caminho, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': meta ? meta.getAttribute('content') : '' },
            body: JSON.stringify(corpo)
        })
            .then(function (r) { return r.json().catch(function () { return { ok: false, erro: 'Resposta inválida (HTTP ' + r.status + ').' }; }); })
            .catch(function () { return { ok: false, erro: 'Falha de rede ao falar com o servidor.' }; })
            .then(function (d) {
                delete bloqueios.enviando[chave];
                bloqueios.msg = d.ok ? [d.erro || (caminho.indexOf('remover') >= 0 ? 'Bloqueio removido.' : 'IP ' + corpo.ip + ' bloqueado na Cloudflare.'), 'ok'] : [d.erro || 'Não foi possível concluir.', 'erro'];
                return buscarBloqueios();
            });
    }
    function bloquearIp(ip) {
        var texto = 'Bloquear ' + ip.ip + ' na Cloudflare?\n\nO IP fica impedido de acessar todos os subdomínios do educatudo.com até você desbloquear.';
        if (!window.confirm(texto)) return;
        enviarBloqueio('/bloqueios', { ip: ip.ip, motivo: (ip.motivos || []).join('; ') }, ip.ip);
    }
    function desbloquearIp(b) {
        if (!window.confirm('Desbloquear ' + b.ip + '? Ele volta a acessar a plataforma.')) return;
        enviarBloqueio('/bloqueios/remover', { id: b.id }, b.id);
    }
    function buscarTrafego() {
        trafego.buscando = true;
        if (!trafego.dados) desenharTrafego();
        fetch(BASE + '/trafego?periodo=' + encodeURIComponent(trafego.periodo), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { trafego.dados = d; })
            .catch(function () { trafego.dados = { erro: 'Não foi possível consultar a Cloudflare agora.' }; })
            .then(function () { trafego.buscando = false; trafego.buscadoEm = Date.now(); desenharTrafego(); });
    }
    function abas(opcoes, atual, aoEscolher) {
        var a = el('div', 'infra-abas');
        opcoes.forEach(function (o) {
            var b = el('button', 'infra-botao' + (atual === o[0] ? ' ativa' : ''), o[1]);
            b.type = 'button';
            b.addEventListener('click', function () { aoEscolher(o[0]); });
            a.appendChild(b);
        });
        return a;
    }
    function listaSimples(titulo, itens, rotulo) {
        var box = el('div', 'infra-trafego-lista');
        box.appendChild(el('h5', '', titulo));
        if (!itens.length) { box.appendChild(el('p', 'infra-vazio', 'Nada no período.')); return box; }
        var maior = itens[0].pedidos || 1;
        itens.forEach(function (it) {
            var linha = el('div', 'infra-trafego-item');
            var txt = el('code', '', rotulo(it)); txt.title = rotulo(it);
            linha.appendChild(txt);
            linha.appendChild(el('span', 'num', compacto(it.pedidos)));
            var barra = el('i'); barra.style.width = Math.max(2, 100 * it.pedidos / maior) + '%';
            linha.appendChild(barra);
            box.appendChild(linha);
        });
        return box;
    }
    function desenharTrafego() {
        var painel = document.getElementById('infra-trafego'), d = trafego.dados;
        painel.innerHTML = '';
        var cab = el('div', 'infra-consultas-cab'), tit = el('div');
        tit.appendChild(el('h4', '', 'Quem está batendo na Cloudflare'));
        tit.appendChild(el('small', '', 'Números amostrados pela Cloudflare (estimativa). Clique num IP para ver o que ele acessou.'));
        cab.appendChild(tit);
        cab.appendChild(abas([['1h', 'Última hora'], ['24h', '24 horas'], ['7d', '7 dias']], trafego.periodo, function (p) {
            trafego.periodo = p; trafego.abertos = {}; trafego.dados = null; buscarTrafego();
        }));
        painel.appendChild(cab);

        if (!d) { painel.appendChild(el('p', 'infra-vazio', 'Consultando a Cloudflare…')); return; }
        if (d.erro) { painel.appendChild(el('div', 'infra-msg', d.erro)); return; }

        if (bloqueios.msg) {
            var aviso = el('div', 'infra-msg infra-msg-' + bloqueios.msg[1], bloqueios.msg[0]);
            painel.appendChild(aviso);
        }
        var bloq = porIpBloqueado();
        var r = d.resumo || {}, tp = d.tipos || {}, chips = el('div', 'infra-trafego-chips');
        [
            [num(d.total) + ' pedidos', ''],
            [num(r['2xx_3xx']) + ' ok', ''],
            [num(r['4xx']) + ' erros 4xx', r['4xx'] > (d.total || 0) * 0.2 ? 'alerta' : ''],
            [num(r['5xx']) + ' erros 5xx', r['5xx'] ? 'ruim' : '']
        ].forEach(function (c) { chips.appendChild(el('span', 'infra-tag ' + c[1], c[0])); });
        painel.appendChild(chips);

        var filtros = el('div', 'infra-consultas-cab');
        filtros.appendChild(abas([
            ['todos', 'Todos (' + (d.ips || []).length + ')'], ['suspeito', 'Suspeitos (' + (tp.suspeito || 0) + ')'],
            ['robo', 'Robôs (' + ((tp.robo || 0) + (tp.buscador || 0)) + ')'], ['normal', 'Navegadores (' + (tp.normal || 0) + ')'],
            ['integracao', 'Integrações (' + (tp.integracao || 0) + ')']
        ], trafego.filtro, function (f) { trafego.filtro = f; desenharTrafego(); }));
        filtros.appendChild(el('small', 'infra-vazio', 'Top 40 IPs por pedidos no período'));
        painel.appendChild(filtros);

        var ips = (d.ips || []).filter(function (i) {
            if (trafego.filtro === 'todos') return true;
            if (trafego.filtro === 'robo') return i.tipo === 'robo' || i.tipo === 'buscador';
            return i.tipo === trafego.filtro;
        });
        var t = el('table', 'infra-tabela'), hr = el('tr');
        ['#', 'IP', 'Tipo', 'O que mais acessou', 'Pedidos', '% do total', '4xx', '5xx'].forEach(function (h, i) {
            var th = el('th', '', h); if (i >= 4) th.style.textAlign = 'right'; hr.appendChild(th);
        });
        var thead = el('thead'); thead.appendChild(hr); t.appendChild(thead);
        var tb = el('tbody');
        ips.forEach(function (ip, i) {
            var tr = el('tr', 'linha' + (trafego.abertos[ip.ip] ? ' aberta' : ''));
            tr.appendChild(el('td', 'num', String(i + 1)));
            var c1 = el('td'); c1.appendChild(el('code', '', ip.ip)); c1.appendChild(document.createTextNode(' '));
            c1.appendChild(el('span', 'infra-tag', ip.pais || '?')); tr.appendChild(c1);
            var tipo = TIPOS_IP[ip.tipo] || [ip.tipo, ''];
            var c2 = el('td'); c2.appendChild(el('span', 'infra-tag ' + tipo[1], tipo[0]));
            if (bloq[ip.ip]) { c2.appendChild(document.createTextNode(' ')); c2.appendChild(el('span', 'infra-tag ruim', '⛔ Bloqueado')); }
            tr.appendChild(c2);
            var c3 = el('td'), top = (ip.caminhos || [])[0];
            c3.appendChild(el('code', '', top ? top.host.replace('.educatudo.com', '') + ' ' + top.caminho : '—'));
            (ip.motivos || []).slice(0, 3).forEach(function (m) { c3.appendChild(el('span', 'dica', '→ ' + m)); });
            tr.appendChild(c3);
            tr.appendChild(el('td', 'num', num(ip.pedidos)));
            tr.appendChild(el('td', 'num', fmt1.format(ip.parcela_pct) + '%'));
            tr.appendChild(el('td', 'num', num(ip.erros_4xx)));
            tr.appendChild(el('td', 'num', num(ip.erros_5xx)));
            tr.addEventListener('click', function () { trafego.abertos[ip.ip] = !trafego.abertos[ip.ip]; desenharTrafego(); });
            tb.appendChild(tr);
            if (!trafego.abertos[ip.ip]) return;
            var det = el('tr', 'aberta'), td = el('td');
            td.colSpan = 8;
            (ip.motivos || []).forEach(function (m) { td.appendChild(el('span', 'dica', '→ ' + m)); });
            var grade = el('div', 'infra-trafego-grade');
            grade.appendChild(listaSimples('Caminhos', ip.caminhos || [], function (c) { return c.host + c.caminho; }));
            grade.appendChild(listaSimples('Navegador (user-agent)', ip.navegadores || [], function (u) { return u.ua || '(vazio)'; }));
            grade.appendChild(listaSimples('Respostas', ip.status || [], function (s) { return 'HTTP ' + s.status; }));
            td.appendChild(grade);
            var copiar = el('button', 'infra-botao', 'Copiar IP');
            copiar.type = 'button'; copiar.style.marginTop = '8px';
            copiar.addEventListener('click', function (ev) {
                ev.stopPropagation();
                if (navigator.clipboard) navigator.clipboard.writeText(ip.ip).then(function () { copiar.textContent = 'Copiado'; });
            });
            var acoes = el('div', 'infra-trafego-acoes');
            acoes.appendChild(copiar);
            var daCf = (ip.motivos || []).some(function (m) { return m.indexOf('rede da própria Cloudflare') >= 0; });
            var ja = bloq[ip.ip], ocupado = bloqueios.enviando[ip.ip] || (ja && bloqueios.enviando[ja.id]);
            var acao = el('button', 'infra-botao ' + (ja ? '' : 'perigo'), ocupado ? 'Enviando…' : (ja ? 'Desbloquear' : '⛔ Bloquear na Cloudflare'));
            acao.type = 'button';
            acao.disabled = !!ocupado || (!ja && daCf) || bloqueios.lista === null;
            if (!ja && daCf) acao.title = 'IP compartilhado da Cloudflare: bloquear derruba gente legítima.';
            acao.addEventListener('click', function (ev) { ev.stopPropagation(); if (ja) desbloquearIp(ja); else bloquearIp(ip); });
            acoes.appendChild(acao);
            td.appendChild(acoes);
            var como = el('p', 'infra-vazio', ja
                ? 'Bloqueado em ' + new Date(ja.criado_em).toLocaleString('pt-BR') + (ja.nota ? ' · ' + ja.nota : '')
                : (daCf ? 'IP compartilhado da Cloudflare (Worker/WARP): para barrar esse tráfego, crie uma regra no WAF por caminho (/wp-admin, /.env) ou user-agent.'
                        : 'O bloqueio vale para todos os subdomínios e pode ser desfeito aqui mesmo.'));
            como.style.margin = '6px 0 0';
            td.appendChild(como);
            det.appendChild(td);
            tb.appendChild(det);
        });
        t.appendChild(tb);
        if (!ips.length) painel.appendChild(el('p', 'infra-vazio', 'Nenhum IP nesta categoria no período.'));
        else painel.appendChild(t);

        var caixa = el('div', 'infra-trafego-lista infra-bloqueados');
        caixa.appendChild(el('h5', '', 'IPs bloqueados na Cloudflare' + (bloqueios.lista ? ' (' + bloqueios.lista.length + ')' : '')));
        if (bloqueios.erro) caixa.appendChild(el('div', 'infra-msg', bloqueios.erro));
        else if (bloqueios.lista === null) caixa.appendChild(el('p', 'infra-vazio', 'Lendo os bloqueios…'));
        else if (!bloqueios.lista.length) caixa.appendChild(el('p', 'infra-vazio', 'Nenhum IP bloqueado.'));
        (bloqueios.lista || []).forEach(function (b) {
            var linha = el('div', 'infra-bloqueado');
            var info = el('div');
            info.appendChild(el('code', '', b.ip));
            info.appendChild(el('small', '', new Date(b.criado_em).toLocaleString('pt-BR') + (b.nota ? ' · ' + b.nota : '')));
            linha.appendChild(info);
            var bt = el('button', 'infra-botao', bloqueios.enviando[b.id] ? 'Enviando…' : 'Desbloquear');
            bt.type = 'button'; bt.disabled = !!bloqueios.enviando[b.id];
            bt.addEventListener('click', function () { desbloquearIp(b); });
            linha.appendChild(bt);
            caixa.appendChild(linha);
        });
        painel.appendChild(caixa);

        var grade = el('div', 'infra-trafego-grade');
        grade.appendChild(listaSimples('Caminhos mais acessados', (d.caminhos || []).slice(0, 12), function (c) { return c.host.replace('.educatudo.com', '') + ' ' + c.caminho; }));
        grade.appendChild(listaSimples('Erros (4xx/5xx) por caminho', (d.erros || []).slice(0, 12), function (c) { return c.status + ' · ' + c.host.replace('.educatudo.com', '') + ' ' + c.caminho; }));
        grade.appendChild(listaSimples('Países', (d.paises || []).slice(0, 12), function (p) { return p.pais || '?'; }));
        grade.appendChild(listaSimples('Navegadores (user-agent)', (d.navegadores || []).slice(0, 12), function (u) { return u.ua || '(vazio)'; }));
        painel.appendChild(grade);
    }

    function pintarDetalhe(nos) {
        var n = nos[selecionado], alvo = document.getElementById('infra-detalhe');
        alvo.innerHTML = '';
        if (!n) { alvo.appendChild(el('h4', '', 'Detalhe')); alvo.appendChild(el('p', 'infra-vazio', 'Clique num componente do mapa.')); return; }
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

    // Contêiner que rola a página (no Master é uma div com overflow, não a janela).
    function rolador() {
        if (document.fullscreenElement === raiz) return raiz;
        for (var n = raiz.parentElement; n && n !== document.body; n = n.parentElement) {
            var o = getComputedStyle(n).overflowY;
            if (o === 'auto' || o === 'scroll') return n;
        }
        return document.scrollingElement || document.documentElement;
    }

    function render() {
        if (!estado) return;
        // Redesenhar troca o conteúdo das caixas: guarda e devolve a rolagem para a tela não pular.
        var rol = rolador(), topo = rol.scrollTop, esquerda = janela.scrollLeft;
        renderizar();
        if (Math.abs(rol.scrollTop - topo) > 1) rol.scrollTop = topo;
        if (Math.abs(janela.scrollLeft - esquerda) > 1) janela.scrollLeft = esquerda;
    }

    function renderizar() {
        pintarBancos();
        var nos = todosNos(), p = noPresenca();
        document.querySelectorAll('#infra-mapa [data-no]').forEach(function (caixa) {
            var no = nos[caixa.getAttribute('data-no')];
            if (no) pintarNo(caixa, no);
        });
        pintarVm(); pintarBloqueios(); pintarCards(p); pintarAlertas(nos); pintarDetalhe(nos); pintarConsultas(nos); pintarTrafego(nos);
        desenharArestas();
    }

    // Arestas: rotas em ângulo reto numa grade fina que desviam das caixas (nada passa por trás de um card).
    // Caixas vizinhas frente a frente, sem nada no meio, ligam por uma reta curta.
    var CEL = 6, FOLGA = 6, CURVA = 9, zoom = 1, cacheRotas = { chave: '', rotas: null };
    var PASSO = [[1, 0], [0, 1], [-1, 0], [0, -1]]; // direita, baixo, esquerda, cima

    function relativo(n, base) {
        var r = n.getBoundingClientRect();
        return { x: r.left - base.left, y: r.top - base.top, w: r.width, h: r.height, n: n };
    }
    function cruza(a, b) { return a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h; }

    function montarGrade(base, obst) {
        var cols = Math.ceil(base.width / CEL) + 1, rows = Math.ceil(base.height / CEL) + 1;
        var g = { cols: cols, rows: rows, bloq: new Uint8Array(cols * rows), uso: new Uint8Array(cols * rows) };
        obst.forEach(function (o) {
            var c0 = Math.max(0, Math.floor((o.x - FOLGA) / CEL)), c1 = Math.min(cols - 1, Math.ceil((o.x + o.w + FOLGA) / CEL));
            var r0 = Math.max(0, Math.floor((o.y - FOLGA) / CEL)), r1 = Math.min(rows - 1, Math.ceil((o.y + o.h + FOLGA) / CEL));
            for (var r = r0; r <= r1; r++) for (var c = c0; c <= c1; c++) {
                var cx = (c + 0.5) * CEL, cy = (r + 0.5) * CEL;
                if (cx > o.x - FOLGA && cx < o.x + o.w + FOLGA && cy > o.y - FOLGA && cy < o.y + o.h + FOLGA) g.bloq[r * cols + c] = 1;
            }
        });
        return g;
    }

    // Pontos de saída/chegada: logo fora de cada lado da caixa, no miolo do lado.
    function portas(g, r) {
        var lista = [], off = FOLGA + CEL;
        [0, 1, 2, 3].forEach(function (d) {
            var vertical = d === 0 || d === 2, ini = vertical ? r.y : r.x, tam = vertical ? r.h : r.w, meio = ini + tam / 2;
            for (var p = ini + tam * 0.2; p <= ini + tam * 0.8 + 0.1; p += CEL) {
                var x = d === 0 ? r.x + r.w + off : d === 2 ? r.x - off : p;
                var y = d === 1 ? r.y + r.h + off : d === 3 ? r.y - off : p;
                var col = Math.floor(x / CEL), row = Math.floor(y / CEL);
                if (col < 0 || row < 0 || col >= g.cols || row >= g.rows || g.bloq[row * g.cols + col]) continue;
                lista.push({ c: row * g.cols + col, col: col, row: row, d: d, custo: Math.abs(p - meio) / CEL * 0.35 });
            }
        });
        return lista;
    }

    function heapPush(h, it) { h.push(it); var i = h.length - 1; while (i) { var p = (i - 1) >> 1; if (h[p][0] <= h[i][0]) break; var t = h[p]; h[p] = h[i]; h[i] = t; i = p; } }
    function heapPop(h) {
        var topo = h[0], ult = h.pop();
        if (h.length) { h[0] = ult; var i = 0; for (;;) { var l = 2 * i + 1, r = l + 1, m = i; if (l < h.length && h[l][0] < h[m][0]) m = l; if (r < h.length && h[r][0] < h[m][0]) m = r; if (m === i) break; var t = h[m]; h[m] = h[i]; h[i] = t; i = m; } }
        return topo;
    }

    // A* com custo de curva (poucas dobras) e de células já usadas (linhas não se sobrepõem).
    function rotear(g, de, para) {
        var ini = portas(g, de), fim = portas(g, para), alvo = {};
        if (!ini.length || !fim.length) return null;
        fim.forEach(function (p) { if (!alvo[p.c] || alvo[p.c].custo > p.custo) alvo[p.c] = p; });
        var cols = g.cols, n = cols * g.rows * 4, custo = new Float64Array(n).fill(Infinity), veio = new Int32Array(n).fill(-1), heap = [];
        var ax0 = para.x - FOLGA - CEL, ax1 = para.x + para.w + FOLGA + CEL, ay0 = para.y - FOLGA - CEL, ay1 = para.y + para.h + FOLGA + CEL;
        function h(c) { var cx = (c % cols + 0.5) * CEL, cy = (Math.floor(c / cols) + 0.5) * CEL; return (Math.max(ax0 - cx, 0, cx - ax1) + Math.max(ay0 - cy, 0, cy - ay1)) / CEL; }
        ini.forEach(function (p) { var s = p.c * 4 + p.d; if (p.custo < custo[s]) { custo[s] = p.custo; heapPush(heap, [p.custo + h(p.c), s, p.custo]); } });
        var limite = 60000;
        while (heap.length && limite--) {
            var it = heapPop(heap), s = it[1], gS = it[2];
            if (gS > custo[s]) continue;
            var c = s >> 2, d = s & 3, a = alvo[c];
            if (a && d === (a.d + 2) % 4) {
                var celulas = [];
                for (var k = s; k >= 0; k = veio[k]) celulas.push(k);
                celulas.reverse();
                return { celulas: celulas.map(function (x) { return x >> 2; }), dIni: celulas[0] & 3, dFim: a.d };
            }
            var col = c % cols, row = (c - col) / cols;
            for (var nd = 0; nd < 4; nd++) {
                if (nd === (d + 2) % 4) continue;
                var c2col = col + PASSO[nd][0], c2row = row + PASSO[nd][1];
                if (c2col < 0 || c2row < 0 || c2col >= cols || c2row >= g.rows) continue;
                var c2 = c2row * cols + c2col;
                if (g.bloq[c2]) continue;
                var ng = gS + 1 + (nd !== d ? 4 : 0) + g.uso[c2] * 2.5, s2 = c2 * 4 + nd;
                if (ng < custo[s2]) { custo[s2] = ng; veio[s2] = s; heapPush(heap, [ng + h(c2), s2, ng]); }
            }
        }
        return null;
    }

    function centro(g, c) { return [(c % g.cols + 0.5) * CEL, (Math.floor(c / g.cols) + 0.5) * CEL]; }
    function bordaNaDirecao(r, d, p) {
        if (d === 0) return [r.x + r.w, p[1]];
        if (d === 2) return [r.x, p[1]];
        if (d === 1) return [p[0], r.y + r.h];
        return [p[0], r.y];
    }
    function enxugar(pts) {
        var out = [pts[0]];
        for (var i = 1; i < pts.length - 1; i++) {
            var a = out[out.length - 1], b = pts[i], c = pts[i + 1];
            if ((a[0] === b[0] && b[0] === c[0]) || (a[1] === b[1] && b[1] === c[1])) continue;
            out.push(b);
        }
        out.push(pts[pts.length - 1]);
        return out;
    }
    function marcarUso(g, pts) {
        for (var i = 1; i < pts.length; i++) {
            var a = pts[i - 1], b = pts[i], passos = Math.max(1, Math.ceil(Math.hypot(b[0] - a[0], b[1] - a[1]) / CEL));
            for (var k = 0; k <= passos; k++) {
                var col = Math.floor((a[0] + (b[0] - a[0]) * k / passos) / CEL), row = Math.floor((a[1] + (b[1] - a[1]) * k / passos) / CEL);
                if (col >= 0 && row >= 0 && col < g.cols && row < g.rows && g.uso[row * g.cols + col] < 4) g.uso[row * g.cols + col]++;
            }
        }
    }

    // Reta curta entre caixas frente a frente, se o corredor entre elas estiver livre.
    function reta(de, para, obst) {
        var ox0 = Math.max(de.x, para.x), ox1 = Math.min(de.x + de.w, para.x + para.w);
        var oy0 = Math.max(de.y, para.y), oy1 = Math.min(de.y + de.h, para.y + para.h), pts = null, corr = null;
        if (ox1 - ox0 >= 24) {
            var x = Math.round((ox0 + ox1) / 2);
            if (para.y >= de.y + de.h) { pts = [[x, de.y + de.h], [x, para.y]]; corr = { x: x - 4, y: de.y + de.h, w: 8, h: para.y - de.y - de.h }; }
            else if (de.y >= para.y + para.h) { pts = [[x, de.y], [x, para.y + para.h]]; corr = { x: x - 4, y: para.y + para.h, w: 8, h: de.y - para.y - para.h }; }
        } else if (oy1 - oy0 >= 16) {
            var y = Math.round((oy0 + oy1) / 2);
            if (para.x >= de.x + de.w) { pts = [[de.x + de.w, y], [para.x, y]]; corr = { x: de.x + de.w, y: y - 4, w: para.x - de.x - de.w, h: 8 }; }
            else if (de.x >= para.x + para.w) { pts = [[de.x, y], [para.x + para.w, y]]; corr = { x: para.x + para.w, y: y - 4, w: de.x - para.x - para.w, h: 8 }; }
        }
        if (!pts) return null;
        for (var i = 0; i < obst.length; i++) if (obst[i].n !== de.n && obst[i].n !== para.n && cruza(obst[i], corr)) return null;
        return pts;
    }

    function calcularRotas(base) {
        CEL = 6 * zoom; FOLGA = 6 * zoom; CURVA = 9 * zoom;
        var obst = [];
        mapaEl.querySelectorAll('.infra-no, .infra-bloqueios:not([hidden]), .infra-grupo > h3, .infra-sub > h4, #infra-vm-cab').forEach(function (n) {
            var r = relativo(n, base);
            if (r.w && r.h) obst.push(r);
        });
        var arestas = arestasTodas();
        var chave = Math.round(base.width) + 'x' + Math.round(base.height) + '|' + obst.map(function (o) { return [Math.round(o.x), Math.round(o.y), Math.round(o.w), Math.round(o.h)].join(','); }).join(';')
            + '|' + zoom + '|' + arestas.map(function (a) { return a.de + '>' + a.para; }).join(',');
        if (cacheRotas.chave === chave) return cacheRotas.rotas;
        var g = montarGrade(base, obst), rotas = [];
        // Retas primeiro (ocupam o corredor), depois as rotas mais longas.
        var pendentes = [];
        arestas.forEach(function (a, i) {
            var de = mapaEl.querySelector('[data-no="' + a.de + '"]'), para = mapaEl.querySelector('[data-no="' + a.para + '"]');
            if (!de || !para) return;
            var r1 = relativo(de, base), r2 = relativo(para, base), pts = reta(r1, r2, obst);
            if (pts) { marcarUso(g, pts); rotas[i] = pts; } else pendentes.push([i, r1, r2]);
        });
        pendentes.forEach(function (p) {
            var r = rotear(g, p[1], p[2]), pts;
            if (r) {
                var meio = r.celulas.map(function (c) { return centro(g, c); });
                pts = enxugar([bordaNaDirecao(p[1], r.dIni, meio[0])].concat(meio, [bordaNaDirecao(p[2], r.dFim, meio[meio.length - 1])]));
            } else {
                // Sem caminho livre (tela muito apertada): liga os centros das bordas mais próximas.
                pts = [[p[1].x + p[1].w, p[1].y + p[1].h / 2], [p[2].x, p[2].y + p[2].h / 2]];
            }
            marcarUso(g, pts);
            rotas[p[0]] = pts;
        });
        cacheRotas = { chave: chave, rotas: rotas };
        return rotas;
    }

    function tracado(pts) {
        var d = 'M' + pts[0][0].toFixed(1) + ',' + pts[0][1].toFixed(1);
        for (var i = 1; i < pts.length - 1; i++) {
            var a = pts[i - 1], b = pts[i], c = pts[i + 1];
            var l1 = Math.hypot(b[0] - a[0], b[1] - a[1]), l2 = Math.hypot(c[0] - b[0], c[1] - b[1]), r = Math.min(CURVA, l1 / 2, l2 / 2);
            var p1 = [b[0] - (b[0] - a[0]) / l1 * r, b[1] - (b[1] - a[1]) / l1 * r], p2 = [b[0] + (c[0] - b[0]) / l2 * r, b[1] + (c[1] - b[1]) / l2 * r];
            d += ' L' + p1[0].toFixed(1) + ',' + p1[1].toFixed(1) + ' Q' + b[0].toFixed(1) + ',' + b[1].toFixed(1) + ' ' + p2[0].toFixed(1) + ',' + p2[1].toFixed(1);
        }
        var u = pts[pts.length - 1];
        return d + ' L' + u[0].toFixed(1) + ',' + u[1].toFixed(1);
    }

    function desenharArestas() {
        if (!estado || getComputedStyle(svg).display === 'none') return;
        var base = mapaEl.getBoundingClientRect();
        svg.setAttribute('viewBox', '0 0 ' + base.width + ' ' + base.height);
        var nos = todosNos(), partes = [], textos = [], rotulos = [], rotas = calcularRotas(base);
        arestasTodas().forEach(function (a, i) {
            var pts = rotas[i];
            if (!pts) return;
            var d = tracado(pts);
            var st = (nos[a.para] || {}).status || 'sem_dados', stDe = (nos[a.de] || {}).status || 'sem_dados';
            var pior = [st, stDe].indexOf('critico') >= 0 ? 'critico' : ([st, stDe].indexOf('alerta') >= 0 ? 'alerta' : st);
            var cor = pior === 'critico' ? COR.critico : pior === 'alerta' ? COR.alerta : (pior === 'sem_dados' ? COR.sem_dados : '#7c6cf6');
            var fluxo = a.fluxo, ativo = pior !== 'sem_dados' && pior !== 'critico';
            var lg = fluxo ? Math.log10(fluxo + 1) : 0;
            var dur = fluxo ? Math.max(0.35, Math.min(2.6, 2.6 - lg * 0.55)) : 2.8;
            var larg = 1.6 + Math.min(2.6, lg * 0.7);
            partes.push('<path class="infra-aresta-base" d="' + d + '"/>');
            if (a.futura) { cor = COR.sem_dados; larg = 1.4; }
            if (a.parada) ativo = false;
            partes.push('<path class="infra-aresta' + (a.futura ? ' futura' : (ativo ? '' : ' parada')) + '" d="' + d + '" stroke="' + cor + '" stroke-width="' + larg.toFixed(1) + '" style="animation-duration:' + dur.toFixed(2) + 's"/>');
            if (a.rotulo) {
                // Rótulo no meio do trecho mais longo; desliza ao longo dele se bater em outro rótulo.
                var maior = 1, tam = 0;
                for (var k = 1; k < pts.length; k++) { var l = Math.hypot(pts[k][0] - pts[k - 1][0], pts[k][1] - pts[k - 1][1]); if (l > tam) { tam = l; maior = k; } }
                var A = pts[maior - 1], B = pts[maior], w = (a.rotulo.length * 5.6 + 12) * zoom, pos = 0.5, mx, my;
                var bate = function (x, y) { return rotulos.some(function (r) { return Math.abs(r[0] - x) < (r[2] + w) / 2 + 2 && Math.abs(r[1] - y) < 18 * zoom; }); };
                var opcoes = [0.5, 0.35, 0.65, 0.22, 0.78, 0.12, 0.88];
                for (var o = 0; o < opcoes.length; o++) { pos = opcoes[o]; mx = A[0] + (B[0] - A[0]) * pos; my = A[1] + (B[1] - A[1]) * pos; if (!bate(mx, my)) break; }
                mx = Math.max(w / 2 + 2, Math.min(base.width - w / 2 - 2, mx)); // não corta na borda do mapa
                rotulos.push([mx, my, w]);
                textos.push('<rect class="infra-rotulo-fundo" x="' + (mx - w / 2).toFixed(1) + '" y="' + (my - 8 * zoom).toFixed(1) + '" width="' + w.toFixed(1) + '" height="' + (16 * zoom).toFixed(1) + '" rx="' + (8 * zoom).toFixed(1) + '"/><text class="infra-rotulo" style="font-size:' + (10 * zoom).toFixed(1) + 'px" x="' + mx.toFixed(1) + '" y="' + (my + 3.5 * zoom).toFixed(1) + '" text-anchor="middle">' + a.rotulo.replace(/[<&]/g, '') + '</text>');
            }
        });
        svg.innerHTML = partes.join('') + textos.join('');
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

    // ---- Telegram e correções: avisos do vigia + propostas da rotina (aprovadas pelo Telegram).
    var correcoes = { dados: null, buscando: false };
    function buscarCorrecoes() {
        if (correcoes.buscando || pausado || document.hidden) return;
        correcoes.buscando = true;
        fetch(BASE + '/correcoes', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) { correcoes.dados = d; })
            .catch(function () { if (!correcoes.dados) correcoes.dados = { erro: 'Não foi possível carregar agora.' }; })
            .then(function () { correcoes.buscando = false; desenharCorrecoes(); render(); });
        if (Date.now() - (correcoes.bloqueiosEm || 0) > 300000) { correcoes.bloqueiosEm = Date.now(); buscarBloqueios().then(render); }
    }
    function horaCurta(t) {
        if (!t) return '—';
        var d = new Date(t * 1000), hoje = new Date();
        var hm = d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
        return d.toDateString() === hoje.toDateString() ? hm : d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }) + ' ' + hm;
    }
    var ICONE_AVISO = { problema: '⚠️', piorou: '🔴', melhorou: '🟡', resolvido: '✅', lembrete: '⏰', resumo: '📋' };
    function desenharCorrecoes() {
        var painel = document.getElementById('infra-correcoes'), d = correcoes.dados;
        painel.innerHTML = '';
        var cab = el('div', 'infra-consultas-cab'), tit = el('div');
        tit.appendChild(el('h4', '', 'Telegram e correções'));
        var pub = d && d.correcoes && d.correcoes.publicado_em;
        tit.appendChild(el('small', '', 'Avisos do vigia e correções propostas no Telegram (responda "ok N" lá para aprovar)'
            + (pub ? ' · rotina atualizada ' + horaCurta(pub) : '')));
        cab.appendChild(tit);
        painel.appendChild(cab);
        if (!d) { painel.appendChild(el('p', 'infra-vazio', 'Carregando…')); return; }
        if (d.erro) { painel.appendChild(el('p', 'infra-vazio', d.erro)); return; }

        var c = d.correcoes || {}, r = c.resumo || {};
        var chips = el('div', 'infra-trafego-chips');
        chips.appendChild(el('span', 'infra-tag' + (r.aguardando ? ' alerta' : ''), (r.aguardando || 0) + ' aguardando seu ok'));
        chips.appendChild(el('span', 'infra-tag info', (r.em_andamento || 0) + ' no ar / subindo'));
        chips.appendChild(el('span', 'infra-tag ok', (r.resolvidas || 0) + ' resolvidas'));
        if (r.problemas) chips.appendChild(el('span', 'infra-tag ruim', r.problemas + ' com problema'));
        if (c.atrasado) chips.appendChild(el('span', 'infra-tag alerta', 'rotina sem atualizar há mais de 2 dias (Mac desligado?)'));
        painel.appendChild(chips);

        var grade = el('div', 'infra-trafego-grade');

        var lista = el('div', 'infra-trafego-lista');
        lista.appendChild(el('h5', '', 'Correções'));
        if (!(c.itens || []).length) lista.appendChild(el('p', 'infra-vazio', 'Nenhuma proposta ainda. A análise roda todo dia às 7h30.'));
        (c.itens || []).forEach(function (it) {
            var linha = el('div', 'infra-corr-item');
            linha.appendChild(el('span', 'infra-corr-num', (it.tipo === 'migration' ? '🗄️ #' : '🛠️ #') + it.id));
            var meio = el('div');
            meio.appendChild(el('b', '', it.titulo));
            linha.appendChild(meio);
            linha.appendChild(el('span', 'infra-tag ' + (it.status_classe || ''), it.status_rotulo));
            var partes = [];
            if (it.escola) partes.push(it.escola);
            partes.push('proposta ' + horaCurta(it.criado_em));
            if (it.deploy_em) partes.push((it.tipo === 'migration' ? 'rodou ' : 'no ar ') + horaCurta(it.deploy_em));
            if (it.status === 'no_ar' && it.verificar_em) partes.push('confere ' + horaCurta(it.verificar_em));
            if (it.commit) partes.push('commit ' + it.commit);
            if (it.resultado) partes.push(it.resultado);
            linha.appendChild(el('div', 'sub', partes.join(' · ')));
            lista.appendChild(linha);
        });
        grade.appendChild(lista);

        var avisos = el('div', 'infra-trafego-lista');
        avisos.appendChild(el('h5', '', 'Enviado no Telegram pelo vigia'));
        if (!(d.avisos || []).length) avisos.appendChild(el('p', 'infra-vazio', 'Nenhum aviso ainda.'));
        (d.avisos || []).forEach(function (a) {
            var linha = el('div', 'infra-corr-aviso');
            linha.appendChild(el('time', '', horaCurta(a.t)));
            linha.appendChild(el('span', '', ICONE_AVISO[a.tipo] || '•'));
            var corpo = el('div');
            corpo.appendChild(el('b', '', a.titulo + (a.enviado ? '' : ' (falhou o envio)')));
            if (a.texto) corpo.appendChild(el('p', '', a.texto));
            linha.appendChild(corpo);
            avisos.appendChild(linha);
        });
        grade.appendChild(avisos);

        var hist = el('div', 'infra-trafego-lista');
        hist.appendChild(el('h5', '', 'O que a rotina fez'));
        if (!(c.historico || []).length) hist.appendChild(el('p', 'infra-vazio', 'Sem registros.'));
        (c.historico || []).forEach(function (l) {
            var x = el('div', 'infra-corr-hist'), m = /^(\S+ \S+) (.*)$/.exec(l);
            if (m && /^\d{2}\/\d{2} \d{2}:\d{2}$/.test(m[1])) { x.appendChild(el('time', '', m[1])); x.appendChild(document.createTextNode(m[2])); }
            else x.textContent = l;
            hist.appendChild(x);
        });
        grade.appendChild(hist);

        painel.appendChild(grade);
    }
    buscarCorrecoes();
    setInterval(buscarCorrecoes, 60000);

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
    // Zoom do mapa: o layout fica com a largura de 100% e é ampliado/reduzido por inteiro;
    // acima de 100% a janela do mapa rola para os lados.
    var janela = document.getElementById('infra-janela');
    var NIVEIS = [0.6, 0.7, 0.8, 0.9, 1, 1.15, 1.3, 1.5, 1.75, 2];
    function aplicarZoom(z) {
        var centro = janela.scrollWidth > janela.clientWidth ? (janela.scrollLeft + janela.clientWidth / 2) / janela.scrollWidth : 0.5;
        zoom = z;
        if (zoom === 1) { mapaEl.style.zoom = ''; mapaEl.style.width = ''; }
        else { mapaEl.style.width = janela.clientWidth + 'px'; mapaEl.style.zoom = String(zoom); }
        document.getElementById('infra-zoom-valor').textContent = Math.round(zoom * 100) + '%';
        try { localStorage.setItem('infra_mapa_zoom', String(zoom)); } catch (e) {}
        janela.scrollLeft = Math.max(0, centro * janela.scrollWidth - janela.clientWidth / 2);
        desenharArestas();
    }
    function passoZoom(dir) {
        var i = NIVEIS.indexOf(zoom);
        if (i < 0) i = NIVEIS.indexOf(1);
        aplicarZoom(NIVEIS[Math.max(0, Math.min(NIVEIS.length - 1, i + dir))]);
    }
    document.getElementById('infra-zoom-mais').addEventListener('click', function () { passoZoom(1); });
    document.getElementById('infra-zoom-menos').addEventListener('click', function () { passoZoom(-1); });
    document.getElementById('infra-zoom-valor').addEventListener('click', function () { aplicarZoom(1); });
    // Pinça do trackpad / Ctrl + roda sobre o mapa.
    janela.addEventListener('wheel', function (ev) {
        if (!ev.ctrlKey) return;
        ev.preventDefault();
        passoZoom(ev.deltaY < 0 ? 1 : -1);
    }, { passive: false });
    try { var salvo = parseFloat(localStorage.getItem('infra_mapa_zoom')); if (NIVEIS.indexOf(salvo) >= 0 && salvo !== 1) aplicarZoom(salvo); } catch (e) {}

    window.addEventListener('resize', function () {
        if (zoom !== 1) { mapaEl.style.width = ''; mapaEl.style.zoom = ''; aplicarZoom(zoom); } else desenharArestas();
    });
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

    document.querySelectorAll('#infra [data-logo]').forEach(function (n) {
        var l = LOGOS[n.getAttribute('data-logo')];
        if (l) { n.style.color = l[0]; n.innerHTML = svgLogo(n.getAttribute('data-logo')); }
    });
    conectarPresenca();
    iniciar();
})();
</script>
