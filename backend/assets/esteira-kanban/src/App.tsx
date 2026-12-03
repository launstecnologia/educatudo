import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  DndContext,
  DragOverlay,
  KeyboardSensor,
  PointerSensor,
  TouchSensor,
  closestCorners,
  useSensor,
  useSensors,
  type DragEndEvent,
  type DragStartEvent,
} from '@dnd-kit/core';
import { buscarCards, moverCard } from './api';
import { ColunaKanban } from './ColunaKanban';
import { ConteudoCard } from './CardKanban';
import type { CardEsteira, Configuracao, DadosKanban } from './tipos';

interface Props {
  cfg: Configuracao;
  inicial: DadosKanban | null;
}

interface Aviso {
  id: number;
  tipo: 'erro' | 'sucesso';
  texto: string;
}

export function App({ cfg, inicial }: Props) {
  const [dados, setDados] = useState<DadosKanban | null>(inicial);
  const [carregando, setCarregando] = useState(inicial === null);
  const [erroCarga, setErroCarga] = useState('');
  const [ativo, setAtivo] = useState<CardEsteira | null>(null);
  const [rejeitadoId, setRejeitadoId] = useState<number | null>(null);
  const [avisos, setAvisos] = useState<Aviso[]>([]);
  const [salvandoId, setSalvandoId] = useState<number | null>(null);
  const [salvandoTexto, setSalvandoTexto] = useState('Salvando…');
  const seqAviso = useRef(0);

  const sensores = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
    useSensor(TouchSensor, { activationConstraint: { delay: 200, tolerance: 6 } }),
    useSensor(KeyboardSensor, { keyboardCodes: { start: ['Space'], cancel: ['Escape'], end: ['Space'] } })
  );

  const avisar = useCallback((tipo: Aviso['tipo'], texto: string) => {
    const id = ++seqAviso.current;
    setAvisos((a) => [...a, { id, tipo, texto }]);
    window.setTimeout(() => setAvisos((a) => a.filter((x) => x.id !== id)), 4500);
  }, []);

  const recarregar = useCallback(async () => {
    if (!cfg.urlCards) return;
    setCarregando(true);
    setErroCarga('');
    try {
      setDados(await buscarCards(cfg));
    } catch (e) {
      setErroCarga(e instanceof Error ? e.message : 'Não foi possível carregar a esteira.');
    } finally {
      setCarregando(false);
    }
  }, [cfg]);

  useEffect(() => {
    if (inicial === null) void recarregar();
  }, [inicial, recarregar]);

  const porColuna = useMemo(() => {
    const mapa: Record<string, CardEsteira[]> = {};
    if (!dados) return mapa;
    for (const col of dados.colunas) mapa[col.chave] = [];
    for (const card of dados.cards) {
      (mapa[card.coluna] ??= []).push(card);
    }
    return mapa;
  }, [dados]);

  const total = dados?.cards.length ?? 0;
  const totalAtrasados = dados?.cards.filter((c) => c.sla_atrasado).length ?? 0;

  function aoIniciar(ev: DragStartEvent) {
    const card = (ev.active.data.current as { card?: CardEsteira } | undefined)?.card ?? null;
    setAtivo(card);
  }

  async function aoSoltar(ev: DragEndEvent) {
    setAtivo(null);
    const card = (ev.active.data.current as { card?: CardEsteira } | undefined)?.card;
    const destino = ev.over ? String(ev.over.id) : '';
    if (!card || !destino || destino === card.coluna || !dados) return;

    const anterior = dados;
    const tituloDestino = anterior.colunas.find((c) => c.chave === destino)?.titulo ?? destino;
    setDados({
      ...dados,
      cards: dados.cards.map((c) => (c.id === card.id ? { ...c, coluna: destino } : c)),
    });
    setSalvandoId(card.id);
    setSalvandoTexto(
      destino === 'reserva'
        ? 'Reservando a vaga e enviando o termo…'
        : `Movendo para ${tituloDestino}…`
    );

    try {
      const res = await moverCard(cfg, card.id, destino);
      if (res.card) {
        const atualizado = res.card;
        setDados((d) => (d ? { ...d, cards: d.cards.map((c) => (c.id === atualizado.id ? atualizado : c)) } : d));
      } else {
        void recarregar();
      }
      avisar('sucesso', res.mensagem || `${card.aluno_nome} movido para ${tituloDestino}.`);
    } catch (e) {
      setDados(anterior);
      setRejeitadoId(card.id);
      window.setTimeout(() => setRejeitadoId(null), 500);
      avisar('erro', e instanceof Error ? e.message : 'Movimento não permitido.');
    } finally {
      setSalvandoId(null);
    }
  }

  return (
    <div className="ek-raiz">
      <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div className="flex items-center gap-4 text-sm text-gray-600">
          <span>
            <strong className="text-gray-900">{total}</strong> {total === 1 ? 'processo' : 'processos'} na esteira
          </span>
          {totalAtrasados > 0 && (
            <span className="inline-flex items-center px-2 py-0.5 rounded-full bg-red-50 text-red-700 text-xs font-medium">
              <i className="fa-regular fa-clock mr-1.5" aria-hidden="true"></i>
              {totalAtrasados} com prazo vencido
            </span>
          )}
        </div>
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => void recarregar()}
            disabled={carregando || !cfg.urlCards}
            className="inline-flex items-center px-3 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors disabled:opacity-50"
          >
            <i className={`fa-solid fa-rotate mr-2 text-gray-500 ${carregando ? 'fa-spin' : ''}`} aria-hidden="true"></i>
            Atualizar
          </button>
          {cfg.urlLista && (
            <a
              href={cfg.urlLista}
              className="inline-flex items-center px-3 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors"
            >
              <i className="fa-solid fa-list mr-2 text-gray-500" aria-hidden="true"></i>
              Ver em lista
            </a>
          )}
        </div>
      </div>

      {erroCarga && (
        <div className="mb-4 p-3 rounded-xl text-sm bg-red-50 text-red-700 border border-red-200">
          <i className="fa-solid fa-circle-exclamation mr-1.5" aria-hidden="true"></i>
          {erroCarga}
        </div>
      )}

      {!dados && carregando && (
        <div className="p-10 text-center text-gray-400 bg-white rounded-xl border border-gray-200">
          <i className="fa-solid fa-spinner fa-spin text-2xl mb-3 block" aria-hidden="true"></i>
          Carregando esteira…
        </div>
      )}

      {dados && (
        <DndContext
          sensors={sensores}
          collisionDetection={closestCorners}
          onDragStart={aoIniciar}
          onDragEnd={(ev) => void aoSoltar(ev)}
          onDragCancel={() => setAtivo(null)}
          accessibility={{
            screenReaderInstructions: {
              draggable: 'Pressione espaço para pegar o card, use as setas para mudar de coluna e espaço para soltar. Enter abre o processo.',
            },
          }}
        >
          <div className="ek-quadro flex gap-4 overflow-x-auto pb-3">
            {dados.colunas.map((col) => (
              <ColunaKanban
                key={col.chave}
                coluna={col}
                cards={porColuna[col.chave] ?? []}
                rejeitadoId={rejeitadoId}
                arrastando={ativo !== null}
              />
            ))}
          </div>
          <DragOverlay dropAnimation={{ duration: 180, easing: 'ease-out' }}>
            {ativo ? (
              <div className="ek-card-overlay bg-white rounded-lg border border-gray-200 p-3 w-72">
                <ConteudoCard card={ativo} />
              </div>
            ) : null}
          </DragOverlay>
        </DndContext>
      )}

      <div className="fixed bottom-4 right-4 z-50 space-y-2" aria-live="polite">
        {avisos.map((a) => (
          <div
            key={a.id}
            className={`ek-toast flex items-start gap-2 max-w-sm px-4 py-3 rounded-lg shadow-lg text-sm border ${
              a.tipo === 'erro' ? 'bg-red-50 text-red-800 border-red-200' : 'bg-white text-gray-800 border-gray-200'
            }`}
            role={a.tipo === 'erro' ? 'alert' : 'status'}
          >
            <i
              className={`fa-solid ${a.tipo === 'erro' ? 'fa-circle-exclamation text-red-500' : 'fa-circle-check text-green-600'} mt-0.5`}
              aria-hidden="true"
            ></i>
            <span>{a.texto}</span>
          </div>
        ))}
      </div>

      {salvandoId !== null && (
        <div
          className="ek-overlay fixed inset-0 z-[80] flex items-center justify-center bg-slate-900/40 px-4"
          role="status"
          aria-live="assertive"
          aria-busy="true"
        >
          <div className="w-full max-w-sm rounded-2xl bg-white p-6 text-center shadow-xl border border-gray-200">
            <i className="fa-solid fa-spinner fa-spin text-2xl text-gray-700 mb-3" aria-hidden="true"></i>
            <p className="text-base font-semibold text-gray-900">{salvandoTexto}</p>
            <p className="text-sm text-gray-500 mt-2">Aguarde alguns segundos. Não feche esta página.</p>
          </div>
        </div>
      )}
    </div>
  );
}
