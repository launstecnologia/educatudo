const CSS = `
.ek-raiz { --ek-primaria: var(--primary-color, #7c3aed); }
.ek-quadro { scroll-snap-type: x proximity; scrollbar-width: thin; }
.ek-coluna { scroll-snap-align: start; transition: box-shadow .15s ease, background-color .15s ease; }
.ek-coluna-alvo { background-color: #f1f5f9; box-shadow: inset 0 0 0 2px var(--ek-primaria); }
.ek-lista { min-height: 6rem; }
.ek-card { transition: box-shadow .15s ease, transform .15s ease, opacity .15s ease; }
.ek-card:hover { box-shadow: 0 4px 12px -4px rgba(15, 23, 42, .15); }
.ek-card:focus-visible { outline: 2px solid var(--ek-primaria); outline-offset: 2px; }
.ek-card-origem { opacity: .35; }
.ek-card-overlay { transform: rotate(2deg) scale(1.02); box-shadow: 0 12px 28px -8px rgba(15, 23, 42, .3); cursor: grabbing; }
.ek-entrar { animation: ek-entrar .24s ease-out both; }
.ek-tremer { animation: ek-tremer .45s ease-in-out; }
.ek-toast { animation: ek-toast .2s ease-out both; }
.ek-alca { cursor: grab; touch-action: none; }
.ek-cta { background-color: var(--ek-primaria); color: var(--primary-text-color, #fff); }
.ek-contador { background-color: var(--ek-primaria); color: var(--primary-text-color, #fff); }
@keyframes ek-entrar { from { opacity: 0; transform: translateY(6px) scale(.98); } to { opacity: 1; transform: none; } }
@keyframes ek-tremer { 0%, 100% { transform: translateX(0); } 20%, 60% { transform: translateX(-5px); } 40%, 80% { transform: translateX(5px); } }
@keyframes ek-toast { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) {
  .ek-entrar, .ek-tremer, .ek-toast { animation: none; }
  .ek-card, .ek-coluna { transition: none; }
  .ek-card-overlay { transform: none; }
}
`;

export function injetarEstilos(): void {
  if (document.getElementById('esteira-kanban-estilos')) return;
  const tag = document.createElement('style');
  tag.id = 'esteira-kanban-estilos';
  tag.textContent = CSS;
  document.head.appendChild(tag);
}
