// Carga dos blocos do painel de gestão (public/static/js/dashboard-gestao.js), sem navegador.
// Rodar: node tests/js/painel-gestao-carga.test.mjs  (o PainelGestaoCargaTest.php roda este arquivo)
import fs from 'node:fs';
import vm from 'node:vm';
import path from 'node:path';
import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';

const aqui = path.dirname(fileURLToPath(import.meta.url));
const fonte = fs.readFileSync(process.env.PAINEL_JS || path.join(aqui, '../../public/static/js/dashboard-gestao.js'), 'utf8');
const esperar = () => new Promise((r) => setImmediate(r));
async function assentar() { for (let i = 0; i < 20; i++) await esperar(); }

function montar(blocos) {
    const chamadas = [];
    const handlers = {};
    const valores = { ano_letivo_id: '12', bimestre: '1' };
    const elementos = blocos.map((chave) => ({
        dataset: { widget: chave }, innerHTML: '',
        classList: { add() {}, remove() {} }, setAttribute() {}, removeAttribute() {},
    }));
    const root = {
        dataset: { widgetUrl: '/w', filtrosUrl: '/f', baseUrl: '' },
        querySelectorAll: () => elementos,
    };
    const form = {
        values: valores, parentElement: null,
        addEventListener: (ev, fn) => { handlers[ev] = fn; },
        querySelector: () => null,
    };
    const botaoAtualizar = { addEventListener: (ev, fn) => { handlers['atualizar:' + ev] = fn; } };
    class FormData { constructor(f) { this.f = f; } forEach(cb) { Object.entries(this.f.values).forEach(([k, v]) => cb(v, k)); } }
    function fetch(url, opts = {}) {
        return new Promise((resolve, reject) => {
            const c = { url, resolve: (data) => resolve({ json: () => Promise.resolve(data) }), abortada: false };
            if (opts.signal) opts.signal.addEventListener('abort', () => { c.abortada = true; reject(new Error('abort')); });
            chamadas.push(c);
        });
    }
    const ctx = {
        window: { addEventListener() {} }, URLSearchParams, AbortController, FormData, fetch, Promise, console,
        document: {
            getElementById: (id) => ({ 'dash-gestao-root': root, 'dash-filtros': form, 'dash-atualizar': botaoAtualizar }[id] || null),
        },
    };
    vm.runInNewContext(fonte, ctx);
    return { chamadas, handlers, valores, elementos };
}

const resposta = (url) => {
    const ano = (url.match(/ano_letivo_id=(\d+)/) || [])[1];
    if (url.startsWith('/f')) return { filtro: {}, series: [], turmas: [] };
    return { ok: true, disponivel: false, motivo: 'ANO' + ano, cards: [], perigo: Number(ano), atencao: 0 };
};
const blocosDe = (chamadas) => chamadas.filter((c) => c.url.startsWith('/w/')).map((c) => c.url.split('?')[0].slice(3));
// Responde o que estiver pendente (e o que surgir depois), até não sobrar nada que o filtro aceite.
const responderTudo = async (t, filtro = () => true) => {
    for (let rodada = 0; rodada < 6; rodada++) {
        for (const c of t.chamadas) if (!c.respondida && !c.abortada && filtro(c)) { c.respondida = true; c.resolve(resposta(c.url)); }
        await assentar();
    }
};

const falhas = [];
async function cenario(nome, fn) {
    try { await fn(); console.log('ok   ' + nome); } catch (e) { falhas.push(nome); console.log('FALHA ' + nome + ': ' + e.message.split('\n')[0]); }
}

// 1) Rápidos primeiro; os lentos só depois que os rápidos terminam.
await cenario('1) Rápidos primeiro; os lentos só depois que os rápidos terminam.', async () => {
    const t = montar(['kpis', 'alunos_em_risco', 'matriculas', 'conselho']);
    assert.deepEqual(blocosDe(t.chamadas), ['kpis', 'matriculas'], 'lentos não podem sair junto com os rápidos');
    await responderTudo(t);
    assert.deepEqual(blocosDe(t.chamadas), ['kpis', 'matriculas', 'alunos_em_risco', 'conselho']);
});

// 2) Trocar o ano e clicar em "Aplicar filtros": cada bloco do ano novo sai uma vez só.
await cenario('2) Trocar o ano e clicar em "Aplicar filtros": cada bloco do ano novo sai uma vez só.', async () => {
    const t = montar(['kpis', 'alunos_em_risco']);
    await responderTudo(t);
    t.chamadas.length = 0;
    t.valores.ano_letivo_id = '14';
    t.handlers.change({ target: { name: 'ano_letivo_id' } });
    t.handlers.submit({ preventDefault() {} });
    await responderTudo(t);
    const doAno14 = t.chamadas.filter((c) => c.url.startsWith('/w/') && c.url.includes('ano_letivo_id=14'));
    assert.deepEqual(doAno14.map((c) => c.url.split('?')[0]).sort(), ['/w/alunos_em_risco', '/w/kpis'], 'bloco repetido na troca de filtro');
});

// 3) Resposta lenta do ano anterior não sobrescreve o bloco do ano novo.
await cenario('3) Resposta lenta do ano anterior não sobrescreve o bloco do ano novo.', async () => {
    const t = montar(['kpis', 'alunos_em_risco']);
    await responderTudo(t, (c) => c.url.startsWith('/w/kpis'));          // 2025: só os rápidos respondem
    const riscoAntigo = t.chamadas.find((c) => c.url.startsWith('/w/alunos_em_risco'));
    t.valores.ano_letivo_id = '14';
    t.handlers.change({ target: { name: 'ano_letivo_id' } });
    await responderTudo(t, (c) => c !== riscoAntigo);                   // 2026 inteiro desenhado
    riscoAntigo.respondida = true;
    riscoAntigo.resolve(resposta(riscoAntigo.url));                      // 2025 chega atrasado
    await assentar();
    const risco = t.elementos.find((e) => e.dataset.widget === 'alunos_em_risco');
    assert.ok(risco.innerHTML.includes('>14<'), 'o bloco tem que mostrar o ano 14: ' + risco.innerHTML);
    assert.ok(!risco.innerHTML.includes('>12<'), 'o bloco não pode voltar ao ano 12');
});

// 4) "Atualizar dados" recarrega com o mesmo filtro e pede recálculo.
await cenario('4) "Atualizar dados" recarrega com o mesmo filtro e pede recálculo.', async () => {
    const t = montar(['kpis']);
    await responderTudo(t);
    t.chamadas.length = 0;
    t.handlers.submit({ preventDefault() {} });
    assert.equal(blocosDe(t.chamadas).length, 0, 'mesmo filtro já carregado: não recarrega');
    t.handlers['atualizar:click']({ preventDefault() {} });
    assert.equal(t.chamadas.length, 1);
    assert.ok(t.chamadas[0].url.includes('atualizar=1'));
});

if (falhas.length) { console.log(falhas.length + ' de 4 cenários falharam'); process.exit(1); }
console.log('ok: 4 cenários');
