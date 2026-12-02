export interface Coluna {
  chave: string;
  titulo: string;
}

export interface CardEsteira {
  id: number;
  coluna: string;
  status: string;
  aluno_nome: string;
  serie_turma: string;
  resp_nome: string;
  resp_telefone: string;
  proximo_passo: string;
  sla_texto: string;
  sla_atrasado: boolean;
  url: string;
  pode_arrastar: boolean;
}

export interface DadosKanban {
  colunas: Coluna[];
  cards: CardEsteira[];
}

export interface Configuracao {
  urlCards: string;
  urlMover: string;
  csrf: string;
  urlLista: string;
}

export const COLUNAS_PADRAO: Coluna[] = [
  { chave: 'visita', titulo: 'Visita' },
  { chave: 'reserva', titulo: 'Reserva' },
  { chave: 'ficha', titulo: 'Ficha' },
  { chave: 'analise', titulo: 'Análise' },
  { chave: 'contrato', titulo: 'Contrato' },
  { chave: 'efetivada', titulo: 'Efetivada' },
];

export const ROTULOS_STATUS: Record<string, string> = {
  visita_registrada: 'Visita registrada',
  aguardando_aprovacao: 'Aguardando aprovação',
  termo_enviado: 'Termo enviado',
  vaga_reservada: 'Vaga reservada',
  ficha_em_preenchimento: 'Ficha em preenchimento',
  pendencia_familia: 'Pendência da família',
  em_analise: 'Em análise',
  contrato_em_revisao: 'Contrato em revisão',
  contrato_enviado: 'Contrato enviado',
  assinado_familia: 'Assinado pela família',
  contrato_assinado: 'Contrato assinado',
  matricula_efetivada: 'Matrícula efetivada',
  reserva_expirada: 'Reserva expirada',
  desistencia: 'Desistência',
  nao_aprovada: 'Não aprovada',
  cancelada: 'Cancelada',
};

export const CORES_STATUS: Record<string, string> = {
  visita_registrada: 'bg-gray-100 text-gray-700',
  aguardando_aprovacao: 'bg-yellow-100 text-yellow-800',
  termo_enviado: 'bg-blue-100 text-blue-700',
  vaga_reservada: 'bg-indigo-100 text-indigo-700',
  ficha_em_preenchimento: 'bg-blue-100 text-blue-700',
  pendencia_familia: 'bg-orange-100 text-orange-700',
  em_analise: 'bg-purple-100 text-purple-700',
  contrato_em_revisao: 'bg-yellow-100 text-yellow-800',
  contrato_enviado: 'bg-blue-100 text-blue-700',
  assinado_familia: 'bg-teal-100 text-teal-700',
  contrato_assinado: 'bg-emerald-100 text-emerald-700',
  matricula_efetivada: 'bg-green-100 text-green-700',
  reserva_expirada: 'bg-red-100 text-red-700',
  desistencia: 'bg-red-100 text-red-700',
  nao_aprovada: 'bg-red-100 text-red-700',
  cancelada: 'bg-red-100 text-red-700',
};
