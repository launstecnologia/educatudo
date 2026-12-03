import { COLUNAS_PADRAO, type CardEsteira, type Coluna, type Configuracao, type DadosKanban } from './tipos';

type Bruto = Record<string, unknown>;

function texto(v: unknown): string {
  return v === null || v === undefined ? '' : String(v);
}

function normalizarColunas(bruto: unknown): Coluna[] {
  if (Array.isArray(bruto)) {
    const lista = bruto
      .map((c: Bruto | string) => {
        if (typeof c === 'string') return { chave: c, titulo: c };
        const chave = texto(c.chave ?? c.id ?? c.coluna);
        return { chave, titulo: texto(c.titulo ?? c.nome ?? c.rotulo ?? chave) };
      })
      .filter((c) => c.chave !== '');
    if (lista.length) return lista;
  } else if (bruto && typeof bruto === 'object') {
    const lista = Object.entries(bruto as Bruto).map(([chave, titulo]) => ({
      chave,
      titulo: typeof titulo === 'object' && titulo !== null ? texto((titulo as Bruto).titulo ?? chave) : texto(titulo),
    }));
    if (lista.length) return lista;
  }
  return COLUNAS_PADRAO;
}

function normalizarCard(c: Bruto): CardEsteira {
  return {
    id: Number(c.id) || 0,
    coluna: texto(c.coluna),
    status: texto(c.status),
    aluno_nome: texto(c.aluno_nome),
    serie_turma: texto(c.serie_turma),
    resp_nome: texto(c.resp_nome),
    resp_telefone: texto(c.resp_telefone),
    proximo_passo: texto(c.proximo_passo),
    sla_texto: texto(c.sla_texto),
    sla_atrasado: c.sla_atrasado === true || c.sla_atrasado === 1 || c.sla_atrasado === '1',
    url: texto(c.url),
    pode_arrastar: c.pode_arrastar === true || c.pode_arrastar === 1 || c.pode_arrastar === '1',
  };
}

export function normalizarDados(bruto: unknown): DadosKanban {
  const obj = (bruto && typeof bruto === 'object' ? bruto : {}) as Bruto;
  const cards = Array.isArray(obj.cards) ? (obj.cards as Bruto[]).map(normalizarCard) : [];
  return { colunas: normalizarColunas(obj.colunas), cards };
}

function mensagemErro(corpo: unknown, padrao: string): string {
  if (corpo && typeof corpo === 'object') {
    const o = corpo as Bruto;
    const m = o.erro ?? o.mensagem ?? o.message ?? o.error;
    if (typeof m === 'string' && m.trim() !== '') return m;
  }
  return padrao;
}

export async function buscarCards(cfg: Configuracao): Promise<DadosKanban> {
  const resp = await fetch(cfg.urlCards, {
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  });
  const corpo = await resp.json().catch(() => null);
  if (!resp.ok) throw new Error(mensagemErro(corpo, 'Não foi possível carregar a esteira.'));
  return normalizarDados(corpo);
}

export interface ResultadoMover {
  card?: CardEsteira;
  mensagem?: string;
}

export async function moverCard(cfg: Configuracao, id: number, colunaDestino: string): Promise<ResultadoMover> {
  const url = cfg.urlMover.replace('{id}', encodeURIComponent(String(id)));
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  };
  if (cfg.csrf) headers['X-CSRF-TOKEN'] = cfg.csrf;

  const resp = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers,
    body: JSON.stringify({ coluna_destino: colunaDestino }),
  });
  const corpo = (await resp.json().catch(() => null)) as Bruto | null;
  if (!resp.ok || (corpo && corpo.ok === false)) {
    throw new Error(mensagemErro(corpo, 'Movimento não permitido para esta etapa.'));
  }
  const mensagem = typeof corpo?.mensagem === 'string' ? corpo.mensagem : undefined;
  if (corpo && corpo.card && typeof corpo.card === 'object') {
    return { card: normalizarCard(corpo.card as Bruto), mensagem };
  }
  return { mensagem };
}
