import { useDroppable } from '@dnd-kit/core';
import { CardKanban } from './CardKanban';
import type { CardEsteira, Coluna } from './tipos';

interface Props {
  coluna: Coluna;
  cards: CardEsteira[];
  rejeitadoId: number | null;
  arrastando: boolean;
}

export function ColunaKanban({ coluna, cards, rejeitadoId, arrastando }: Props) {
  const { setNodeRef, isOver } = useDroppable({ id: coluna.chave });
  const atrasados = cards.filter((c) => c.sla_atrasado).length;

  return (
    <section
      className={`ek-coluna flex flex-col w-72 shrink-0 rounded-xl border border-gray-200 bg-gray-50 ${
        isOver ? 'ek-coluna-alvo' : ''
      }`}
      aria-label={`Coluna ${coluna.titulo}`}
    >
      <header className="flex items-center justify-between gap-2 px-3 py-2.5 border-b border-gray-200 bg-white rounded-t-xl">
        <h3 className="text-sm font-semibold text-gray-800 truncate">{coluna.titulo}</h3>
        <div className="flex items-center gap-1.5">
          {atrasados > 0 && (
            <span
              className="inline-flex items-center px-1.5 h-5 rounded-full bg-red-50 text-red-700 text-[11px] font-semibold"
              title={`${atrasados} com prazo vencido`}
            >
              <i className="fa-regular fa-clock mr-1" aria-hidden="true"></i>
              {atrasados}
            </span>
          )}
          <span className="ek-contador inline-flex items-center justify-center min-w-[1.5rem] h-5 px-1.5 rounded-full text-[11px] font-semibold">
            {cards.length}
          </span>
        </div>
      </header>
      <div ref={setNodeRef} className="ek-lista flex-1 p-2 space-y-2 overflow-y-auto" style={{ maxHeight: 'calc(100vh - 260px)' }}>
        {cards.map((card) => (
          <CardKanban key={`${card.id}-${card.coluna}`} card={card} rejeitado={rejeitadoId === card.id} />
        ))}
        {cards.length === 0 && (
          <div
            className={`flex items-center justify-center h-24 rounded-lg border border-dashed text-xs ${
              arrastando ? 'border-gray-400 text-gray-500' : 'border-gray-300 text-gray-400'
            }`}
          >
            {arrastando ? 'Soltar aqui' : 'Nenhum processo'}
          </div>
        )}
      </div>
    </section>
  );
}
