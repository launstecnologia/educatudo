import { createRoot } from 'react-dom/client';
import { App } from './App';
import { normalizarDados } from './api';
import { injetarEstilos } from './estilos';
import type { Configuracao, DadosKanban } from './tipos';

function lerDadosIniciais(): DadosKanban | null {
  const tag = document.getElementById('esteira-kanban-dados');
  if (!tag || !tag.textContent || tag.textContent.trim() === '') return null;
  try {
    return normalizarDados(JSON.parse(tag.textContent));
  } catch {
    return null;
  }
}

function montar(): void {
  const raiz = document.getElementById('esteira-kanban');
  if (!raiz || raiz.dataset.montado === '1') return;
  raiz.dataset.montado = '1';

  const meta = document.querySelector('meta[name="csrf-token"]');
  const cfg: Configuracao = {
    urlCards: raiz.dataset.urlCards ?? '',
    urlMover: raiz.dataset.urlMover ?? '',
    csrf: raiz.dataset.csrf || meta?.getAttribute('content') || '',
    urlLista: raiz.dataset.urlLista ?? '',
  };

  injetarEstilos();
  raiz.innerHTML = '';
  createRoot(raiz).render(<App cfg={cfg} inicial={lerDadosIniciais()} />);
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', montar);
} else {
  montar();
}
