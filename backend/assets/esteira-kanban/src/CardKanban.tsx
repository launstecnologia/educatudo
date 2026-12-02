import { useRef } from 'react';
import { useDraggable } from '@dnd-kit/core';
import { CORES_STATUS, ROTULOS_STATUS, type CardEsteira } from './tipos';

interface ConteudoProps {
  card: CardEsteira;
}

export function ConteudoCard({ card }: ConteudoProps) {
  const corStatus = CORES_STATUS[card.status] ?? 'bg-gray-100 text-gray-700';
  const rotuloStatus = ROTULOS_STATUS[card.status] ?? card.status;

  return (
    <>
      <div className="flex items-start justify-between gap-2">
        <p className="text-sm font-semibold text-gray-900 leading-snug break-words">{card.aluno_nome || 'Sem nome'}</p>
        {card.pode_arrastar ? (
          <i className="fa-solid fa-grip-vertical text-gray-300 text-xs mt-1" aria-hidden="true"></i>
        ) : (
          <i className="fa-solid fa-lock text-gray-300 text-xs mt-1" title="Avança pelas ações da ficha" aria-hidden="true"></i>
        )}
      </div>
      {card.serie_turma && <p className="text-xs text-gray-500 mt-0.5">{card.serie_turma}</p>}

      <span className={`inline-flex items-center mt-2 px-2 py-0.5 rounded-full text-[11px] font-medium ${corStatus}`}>
        {rotuloStatus}
      </span>

      {(card.resp_nome || card.resp_telefone) && (
        <div className="mt-2 text-xs text-gray-600 space-y-0.5">
          {card.resp_nome && (
            <p className="truncate">
              <i className="fa-regular fa-user mr-1.5 text-gray-400" aria-hidden="true"></i>
              {card.resp_nome}
            </p>
          )}
          {card.resp_telefone && (
            <p className="truncate">
              <i className="fa-solid fa-phone mr-1.5 text-gray-400" aria-hidden="true"></i>
              {card.resp_telefone}
            </p>
          )}
        </div>
      )}

      {card.proximo_passo && (
        <p className="mt-2 text-xs text-gray-700 border-t border-gray-100 pt-2">
          <i className="fa-solid fa-arrow-right mr-1.5 text-gray-400" aria-hidden="true"></i>
          {card.proximo_passo}
        </p>
      )}

      {card.sla_texto && (
        <p
          className={`mt-2 inline-flex items-center text-[11px] font-medium px-2 py-0.5 rounded-md ${
            card.sla_atrasado ? 'bg-red-50 text-red-700 border border-red-100' : 'bg-gray-50 text-gray-500'
          }`}
        >
          <i className={`fa-regular ${card.sla_atrasado ? 'fa-clock' : 'fa-hourglass-half'} mr-1.5`} aria-hidden="true"></i>
          {card.sla_texto}
        </p>
      )}
    </>
  );
}

interface CardProps {
  card: CardEsteira;
  rejeitado: boolean;
}

export function CardKanban({ card, rejeitado }: CardProps) {
  const { attributes, listeners, setNodeRef, isDragging } = useDraggable({
    id: card.id,
    data: { card },
    disabled: !card.pode_arrastar,
  });
  const arrastou = useRef(false);

  if (isDragging) arrastou.current = true;

  const classes = [
    'ek-card ek-entrar block bg-white rounded-lg border p-3 select-none',
    card.sla_atrasado ? 'border-red-200' : 'border-gray-200',
    card.pode_arrastar ? 'ek-alca' : 'cursor-pointer',
    isDragging ? 'ek-card-origem' : '',
    rejeitado ? 'ek-tremer' : '',
  ].join(' ');

  function abrirCard(e?: { preventDefault(): void }) {
    e?.preventDefault();
    if (arrastou.current) {
      arrastou.current = false;
      return;
    }
    window.dispatchEvent(
      new CustomEvent('esteira:abrir-card', {
        detail: {
          id: card.id,
          coluna: card.coluna,
          status: card.status,
          aluno_nome: card.aluno_nome,
          serie_turma: card.serie_turma,
          resp_nome: card.resp_nome,
          resp_telefone: card.resp_telefone,
          proximo_passo: card.proximo_passo,
          url: card.url,
        },
      })
    );
  }

  return (
    <div
      ref={setNodeRef}
      draggable={false}
      className={classes}
      {...attributes}
      {...listeners}
      role="button"
      tabIndex={0}
      aria-label={`Abrir processo de ${card.aluno_nome}`}
      onClick={(e) => abrirCard(e)}
      onKeyDown={(e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          abrirCard();
          return;
        }
        listeners?.onKeyDown?.(e);
      }}
    >
      <ConteudoCard card={card} />
    </div>
  );
}
