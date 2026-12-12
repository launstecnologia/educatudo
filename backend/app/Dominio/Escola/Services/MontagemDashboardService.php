<?php

namespace App\Dominio\Escola\Services;

use App\Core\LayoutHelper;

/**
 * Ordem e visibilidade dos blocos dos dashboards.
 *
 * Duas formas de montagem convivem na mesma chave de configuração:
 * - lista plana (v1, telas atuais dos portais): ordem e visibilidade por bloco;
 * - layout em linhas e colunas (v2, montagem do Layout do Sistema).
 *
 * Sem montagem salva, ou com montagem v1, cada portal continua na tela de hoje.
 * A tela montada por widgets só aparece quando a escola salva um layout v2
 * (ver montagemV2Ativa()).
 */
class MontagemDashboardService
{
    /** @var list<string> */
    public const PERFIS = ['aluno', 'professor', 'admin'];

    /** Tamanhos do grid do aluno */
    public const TAMANHO_MINI = 'mini';
    public const TAMANHO_ACAO = 'acao';
    public const TAMANHO_FAIXA = 'faixa';

    /** @var array<string, list<string>> */
    private const LEGADO_ALUNO = [
        'numeros' => ['exercicios', 'redacoes', 'chat_ia', 'media_acertos'],
        'acoes' => ['jornadas_abertas', 'mural', 'resultados'],
        'atalhos' => [],
    ];

    /** @var array<string, array{itens: list<array<string, mixed>>, personalizada: bool}> */
    private static array $memo = [];

    public static function chaveConfig(string $perfil): string
    {
        return 'dashboard_montagem_' . $perfil;
    }

    private static function chaveMemo(string $perfil): string
    {
        $tenant = defined('TENANT_ID') ? (string) TENANT_ID : '';

        return $tenant . ':' . $perfil;
    }

    /**
     * @return list<array{chave:string,nome:string,descricao:string,tamanho?:string,modulo?:string|null}>
     */
    public static function catalogo(string $perfil): array
    {
        $map = [
            'aluno' => array_merge(
                [
                    ['chave' => 'slider', 'nome' => 'Slider', 'descricao' => 'Faixa de imagens do dashboard.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => null],
                    ['chave' => 'exercicios', 'nome' => 'Exercícios (números)', 'descricao' => 'Card de exercícios realizados e limite do dia.', 'tamanho' => self::TAMANHO_MINI, 'modulo' => null],
                    ['chave' => 'redacoes', 'nome' => 'Redações (números)', 'descricao' => 'Card de redações e limite do dia.', 'tamanho' => self::TAMANHO_MINI, 'modulo' => null],
                    ['chave' => 'chat_ia', 'nome' => 'Chat IA (números)', 'descricao' => 'Card de interações com a IA e limite do dia.', 'tamanho' => self::TAMANHO_MINI, 'modulo' => null],
                    ['chave' => 'media_acertos', 'nome' => 'Média de acertos', 'descricao' => 'Card com a média de acertos.', 'tamanho' => self::TAMANHO_MINI, 'modulo' => null],
                    ['chave' => 'jornadas_abertas', 'nome' => 'Jornadas em aberto', 'descricao' => 'Atalho para jornadas abertas.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'jornadas', 'tipo' => 'bloco'],
                    ['chave' => 'mural', 'nome' => 'Mural de recados', 'descricao' => 'Atalho para o mural.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'bloco'],
                    ['chave' => 'resultados', 'nome' => 'Resultados', 'descricao' => 'Atalho para notas e boletim.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'bloco'],
                    ['chave' => 'jornada_redacao', 'nome' => 'Jornada de redação', 'descricao' => 'Atalho para propostas de redação.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'redacao_configuravel', 'tipo' => 'bloco'],
                    ['chave' => 'provas_para_fazer', 'nome' => 'Provas para fazer', 'descricao' => 'Lista de provas disponíveis agora.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => 'aluno_provas'],
                    ['chave' => 'aulas_online', 'nome' => 'Aulas online', 'descricao' => 'Aulas ao vivo ou agendadas.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => 'aulas_online'],
                    ['chave' => 'jornadas_ativas', 'nome' => 'Jornadas ativas', 'descricao' => 'Lista das jornadas da turma.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => 'jornadas'],
                    ['chave' => 'agenda', 'nome' => 'Agenda do mês', 'descricao' => 'Calendário do mês na tela inicial.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => null],
                    ['chave' => 'destaque_mural', 'nome' => 'Recado na tela inicial', 'descricao' => 'Destaque de recados não lidos no topo.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => null],
                    ['chave' => 'minicursos_andamento', 'nome' => 'MiniCursos em andamento', 'descricao' => 'Lista dos minicursos que o aluno está fazendo.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => 'aluno_minicursos'],
                ],
                self::catalogoAtalhosAluno()
            ),
            'professor' => array_merge(
                [
                    ['chave' => 'resumo', 'nome' => 'Resumo', 'descricao' => 'Jornadas, mensagens e turmas.', 'tamanho' => self::TAMANHO_FAIXA],
                    ['chave' => 'calendario', 'nome' => 'Calendário escolar', 'descricao' => 'Acesso rápido ao calendário letivo.', 'tamanho' => self::TAMANHO_ACAO],
                    ['chave' => 'aulas_hoje', 'nome' => 'Aulas de hoje', 'descricao' => 'Grade do dia e horários.', 'tamanho' => self::TAMANHO_ACAO],
                    ['chave' => 'desempenho', 'nome' => 'Desempenho das turmas', 'descricao' => 'Acompanhe médias e andamento das turmas.', 'tamanho' => self::TAMANHO_ACAO],
                    ['chave' => 'jornadas_recentes', 'nome' => 'Jornadas recentes', 'descricao' => 'Últimas jornadas criadas.', 'tamanho' => self::TAMANHO_ACAO],
                    ['chave' => 'provas', 'nome' => 'Provas (lista)', 'descricao' => 'Eventos de prova online, impressa e lançamento.', 'tamanho' => self::TAMANHO_ACAO],
                ],
                self::catalogoAtalhosProfessor()
            ),
            'admin' => self::catalogoAdmin(),
        ];

        return $map[$perfil] ?? [];
    }

    /**
     * Widgets da Visão da Escola + atalhos do painel admin.
     *
     * @return list<array{chave:string,nome:string,descricao:string,tamanho:string,modulo:?string,tipo?:string}>
     */
    private static function catalogoAdmin(): array
    {
        return array_merge(
            [
                ['chave' => 'kpis', 'nome' => 'Indicadores', 'descricao' => 'Matriculados, turmas, frequência e média.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'evolucao', 'nome' => 'Evolução das notas', 'descricao' => 'Gráfico de evolução das notas no período.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'desempenho', 'nome' => 'Desempenho', 'descricao' => 'Disciplina, distribuição e situação dos alunos.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'frequencia_hoje', 'nome' => 'Frequência por turma', 'descricao' => 'Chamadas e frequência no período.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'atencao_pedagogica', 'nome' => 'Atenção pedagógica', 'descricao' => 'Alunos abaixo da média e alertas.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'calendario', 'nome' => 'Próximos eventos', 'descricao' => 'Eventos do calendário escolar.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'ocorrencias', 'nome' => 'Ocorrências (widget)', 'descricao' => 'Ocorrências dos últimos 14 dias.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'pendencias', 'nome' => 'Para fazer', 'descricao' => 'Diários em atraso, notas e ocorrências abertas.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'avaliacoes', 'nome' => 'Avaliações', 'descricao' => 'Resumo de avaliações e correções.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'conselho', 'nome' => 'Conselho de Classe', 'descricao' => 'Situação dos conselhos por turma.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'alunos_em_risco', 'nome' => 'Alunos em risco', 'descricao' => 'Quantos alunos estão em atenção ou perigo por frequência ou média parcial.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'matriculas', 'nome' => 'Matrículas e movimentações', 'descricao' => 'Ativas, transferências e novas no período.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'avisos', 'nome' => 'Avisos (online / alertas)', 'descricao' => 'Alunos online e alertas sensíveis.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => null, 'tipo' => 'bloco'],
                ['chave' => 'aulas_online', 'nome' => 'Aulas online', 'descricao' => 'Aulas ao vivo ou agendadas.', 'tamanho' => self::TAMANHO_FAIXA, 'modulo' => 'aulas_online', 'tipo' => 'bloco'],
            ],
            self::catalogoAtalhosAdmin()
        );
    }

    /**
     * @return list<array{chave:string,nome:string,descricao:string,tamanho:string,modulo:?string,tipo:string}>
     */
    private static function catalogoAtalhosAdmin(): array
    {
        return [
            ['chave' => 'atalho_alunos', 'nome' => 'Alunos', 'descricao' => 'Lista e cadastro de alunos.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_turmas', 'nome' => 'Turmas', 'descricao' => 'Turmas do ano letivo.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_diario', 'nome' => 'Diário de classe', 'descricao' => 'Chamada e lançamentos.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_provas', 'nome' => 'Provas', 'descricao' => 'Provas online e impressas.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'provas', 'tipo' => 'atalho'],
            ['chave' => 'atalho_matricula', 'nome' => 'Matrícula', 'descricao' => 'Esteira e processos de matrícula.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'processo_matricula', 'tipo' => 'atalho'],
            ['chave' => 'atalho_boletim', 'nome' => 'Boletins', 'descricao' => 'Boletins e resultados.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_ocorrencias', 'nome' => 'Ocorrências', 'descricao' => 'Registro de ocorrências.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_calendario', 'nome' => 'Calendário letivo', 'descricao' => 'Datas e eventos do calendário.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_conselho', 'nome' => 'Conselho (atalho)', 'descricao' => 'Abrir conselho de classe.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_financeiro', 'nome' => 'Financeiro', 'descricao' => 'Dashboard financeiro da escola.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_relatorios', 'nome' => 'Relatórios', 'descricao' => 'Relatórios gerais.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_professores', 'nome' => 'Professores', 'descricao' => 'Cadastro de professores.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_jornadas', 'nome' => 'Jornadas', 'descricao' => 'Jornadas pedagógicas.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'jornadas', 'tipo' => 'atalho'],
            ['chave' => 'atalho_assistente', 'nome' => 'Assistente', 'descricao' => 'Assistente da escola.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'assistente', 'tipo' => 'atalho'],
        ];
    }

    public static function ehAtalhoAdmin(string $chave): bool
    {
        $item = self::itemCatalogo('admin', $chave);

        return ($item['tipo'] ?? '') === 'atalho';
    }

    /**
     * @return array{titulo:string,texto:string,cta:string,href:string,borda:string,bg_icone:string,cor_icone:string,cor_cta:string,icone:string,contagem?:string|int|null}|array{}
     */
    public static function metaAtalhoAdmin(string $chave): array
    {
        $map = [
            'atalho_alunos' => [
                'titulo' => 'Alunos', 'texto' => 'Lista e cadastro de alunos.', 'cta' => 'Abrir alunos →',
                'href' => '/admin/students', 'borda' => 'border-emerald-500', 'bg_icone' => 'bg-emerald-100',
                'cor_icone' => 'text-emerald-600', 'cor_cta' => 'text-emerald-600', 'icone' => 'fa-solid fa-user-graduate',
            ],
            'atalho_turmas' => [
                'titulo' => 'Turmas', 'texto' => 'Turmas do ano letivo.', 'cta' => 'Abrir turmas →',
                'href' => '/admin/turmas', 'borda' => 'border-sky-500', 'bg_icone' => 'bg-sky-100',
                'cor_icone' => 'text-sky-600', 'cor_cta' => 'text-sky-600', 'icone' => 'fa-solid fa-chalkboard',
            ],
            'atalho_diario' => [
                'titulo' => 'Diário de classe', 'texto' => 'Chamada e lançamentos.', 'cta' => 'Abrir diário →',
                'href' => '/admin/diario', 'borda' => 'border-amber-500', 'bg_icone' => 'bg-amber-100',
                'cor_icone' => 'text-amber-600', 'cor_cta' => 'text-amber-600', 'icone' => 'fa-solid fa-book',
            ],
            'atalho_provas' => [
                'titulo' => 'Provas', 'texto' => 'Provas online e impressas.', 'cta' => 'Abrir provas →',
                'href' => '/admin/provas', 'borda' => 'border-violet-500', 'bg_icone' => 'bg-violet-100',
                'cor_icone' => 'text-violet-600', 'cor_cta' => 'text-violet-600', 'icone' => 'fa-solid fa-file-pen',
            ],
            'atalho_matricula' => [
                'titulo' => 'Matrícula', 'texto' => 'Esteira e processos.', 'cta' => 'Abrir matrícula →',
                'href' => '/admin/matricula/esteira', 'borda' => 'border-indigo-500', 'bg_icone' => 'bg-indigo-100',
                'cor_icone' => 'text-indigo-600', 'cor_cta' => 'text-indigo-600', 'icone' => 'fa-solid fa-clipboard-list',
            ],
            'atalho_boletim' => [
                'titulo' => 'Boletins', 'texto' => 'Boletins e resultados.', 'cta' => 'Abrir boletins →',
                'href' => '/admin/boletins', 'borda' => 'border-teal-500', 'bg_icone' => 'bg-teal-100',
                'cor_icone' => 'text-teal-600', 'cor_cta' => 'text-teal-600', 'icone' => 'fa-solid fa-chart-column',
            ],
            'atalho_ocorrencias' => [
                'titulo' => 'Ocorrências', 'texto' => 'Registro de ocorrências.', 'cta' => 'Abrir ocorrências →',
                'href' => '/admin/ocorrencias', 'borda' => 'border-rose-500', 'bg_icone' => 'bg-rose-100',
                'cor_icone' => 'text-rose-600', 'cor_cta' => 'text-rose-600', 'icone' => 'fa-solid fa-triangle-exclamation',
            ],
            'atalho_calendario' => [
                'titulo' => 'Calendário letivo', 'texto' => 'Datas e eventos.', 'cta' => 'Abrir calendário →',
                'href' => '/admin/calendario-letivo', 'borda' => 'border-blue-500', 'bg_icone' => 'bg-blue-100',
                'cor_icone' => 'text-blue-600', 'cor_cta' => 'text-blue-600', 'icone' => 'fa-regular fa-calendar',
            ],
            'atalho_conselho' => [
                'titulo' => 'Conselho de Classe', 'texto' => 'Abrir conselhos.', 'cta' => 'Abrir conselho →',
                'href' => '/admin/conselhos', 'borda' => 'border-fuchsia-500', 'bg_icone' => 'bg-fuchsia-100',
                'cor_icone' => 'text-fuchsia-600', 'cor_cta' => 'text-fuchsia-600', 'icone' => 'fa-solid fa-people-group',
            ],
            'atalho_financeiro' => [
                'titulo' => 'Financeiro', 'texto' => 'Dashboard financeiro.', 'cta' => 'Abrir financeiro →',
                'href' => '/admin/financeiro', 'borda' => 'border-lime-500', 'bg_icone' => 'bg-lime-100',
                'cor_icone' => 'text-lime-600', 'cor_cta' => 'text-lime-600', 'icone' => 'fa-solid fa-wallet',
            ],
            'atalho_relatorios' => [
                'titulo' => 'Relatórios', 'texto' => 'Relatórios gerais.', 'cta' => 'Abrir relatórios →',
                'href' => '/admin/relatorios', 'borda' => 'border-cyan-500', 'bg_icone' => 'bg-cyan-100',
                'cor_icone' => 'text-cyan-600', 'cor_cta' => 'text-cyan-600', 'icone' => 'fa-solid fa-chart-pie',
            ],
            'atalho_professores' => [
                'titulo' => 'Professores', 'texto' => 'Cadastro de professores.', 'cta' => 'Abrir professores →',
                'href' => '/admin/teachers', 'borda' => 'border-orange-500', 'bg_icone' => 'bg-orange-100',
                'cor_icone' => 'text-orange-600', 'cor_cta' => 'text-orange-600', 'icone' => 'fa-solid fa-chalkboard-user',
            ],
            'atalho_jornadas' => [
                'titulo' => 'Jornadas', 'texto' => 'Jornadas pedagógicas.', 'cta' => 'Abrir jornadas →',
                'href' => '/admin/jornadas', 'borda' => 'border-purple-500', 'bg_icone' => 'bg-purple-100',
                'cor_icone' => 'text-purple-600', 'cor_cta' => 'text-purple-600', 'icone' => 'fa-solid fa-route',
            ],
            'atalho_assistente' => [
                'titulo' => 'Assistente', 'texto' => 'Assistente da escola.', 'cta' => 'Abrir assistente →',
                'href' => '/admin/assistente', 'borda' => 'border-slate-500', 'bg_icone' => 'bg-slate-100',
                'cor_icone' => 'text-slate-600', 'cor_cta' => 'text-slate-600', 'icone' => 'fa-solid fa-comments',
            ],
        ];

        return $map[$chave] ?? [];
    }

    /**
     * @return list<string>
     */
    public static function padrao(string $perfil): array
    {
        return array_column(self::catalogo($perfil), 'chave');
    }

    public static function tamanhoWidget(string $chave): string
    {
        foreach (self::PERFIS as $perfil) {
            foreach (self::catalogo($perfil) as $item) {
                if ($item['chave'] === $chave) {
                    return (string) ($item['tamanho'] ?? self::TAMANHO_FAIXA);
                }
            }
        }

        return self::TAMANHO_FAIXA;
    }

    public static function moduloWidget(string $chave): ?string
    {
        foreach (self::catalogo('aluno') as $item) {
            if ($item['chave'] === $chave) {
                $mod = $item['modulo'] ?? null;

                return $mod !== null && $mod !== '' ? (string) $mod : null;
            }
        }

        return null;
    }

    /**
     * Widget liberado pelos módulos da escola (FeatureGate / LayoutHelper).
     */
    public static function moduloDisponivel(string $chave): bool
    {
        $modulo = self::moduloWidget($chave);
        if ($modulo === null) {
            return true;
        }

        if ($modulo === 'redacao_configuravel') {
            return LayoutHelper::isModuleEnabled('redacao_configuravel')
                && LayoutHelper::isModuleEnabled('aluno_redacao_configuravel');
        }

        if ($modulo === 'carteirinha') {
            if (!LayoutHelper::isModuleEnabled('carteirinha')) {
                return false;
            }
            if (class_exists(\App\Modulos\Carteirinha\Services\CarteirinhaService::class)) {
                return \App\Modulos\Carteirinha\Services\CarteirinhaService::escolaUsa();
            }

            return true;
        }

        return LayoutHelper::isModuleEnabled($modulo);
    }

    /**
     * @return array{chave:string,nome:string,descricao:string,tamanho?:string,modulo?:string|null,tipo?:string}|null
     */
    public static function itemCatalogo(string $perfil, string $chave): ?array
    {
        foreach (self::catalogo($perfil) as $item) {
            if (($item['chave'] ?? '') === $chave) {
                return $item;
            }
        }

        return null;
    }

    public static function ehAtalhoAluno(string $chave): bool
    {
        $item = self::itemCatalogo('aluno', $chave);

        return ($item['tipo'] ?? '') === 'atalho';
    }

    public static function ehAtalhoProfessor(string $chave): bool
    {
        $item = self::itemCatalogo('professor', $chave);

        return ($item['tipo'] ?? '') === 'atalho';
    }

    /**
     * @return array{titulo:string,texto:string,cta:string,href:string,borda:string,bg_icone:string,cor_icone:string,cor_cta:string,icone:string,contagem?:string|int|null}|array{}
     */
    public static function metaAtalhoProfessor(string $chave): array
    {
        $map = [
            'atalho_planos_aula' => [
                'titulo' => 'Planos de aula', 'texto' => 'Crie e gerencie planos de aula.', 'cta' => 'Abrir planos →',
                'href' => '/professor/planos-aula', 'borda' => 'border-lime-500', 'bg_icone' => 'bg-lime-100',
                'cor_icone' => 'text-lime-600', 'cor_cta' => 'text-lime-600', 'icone' => 'fa-solid fa-book-open',
            ],
            'atalho_provas_pendentes' => [
                'titulo' => 'Provas a fazer', 'texto' => 'Prova online ou impressa pendente.', 'cta' => 'Abrir provas →',
                'href' => '/professor/provas', 'borda' => 'border-emerald-500', 'bg_icone' => 'bg-emerald-100',
                'cor_icone' => 'text-emerald-600', 'cor_cta' => 'text-emerald-600', 'icone' => 'fa-solid fa-file-pen',
            ],
            'atalho_lancamento_notas' => [
                'titulo' => 'Lançamento de notas', 'texto' => 'Lance notas dos eventos da coordenação.', 'cta' => 'Abrir lançamentos →',
                'href' => '/professor/provas', 'borda' => 'border-amber-500', 'bg_icone' => 'bg-amber-100',
                'cor_icone' => 'text-amber-600', 'cor_cta' => 'text-amber-600', 'icone' => 'fa-solid fa-clipboard-list',
            ],
            'atalho_jornadas' => [
                'titulo' => 'Jornadas', 'texto' => 'Crie e acompanhe jornadas.', 'cta' => 'Abrir jornadas →',
                'href' => '/professor/jornadas', 'borda' => 'border-cyan-500', 'bg_icone' => 'bg-cyan-100',
                'cor_icone' => 'text-cyan-600', 'cor_cta' => 'text-cyan-600', 'icone' => 'fa-solid fa-route',
            ],
            'atalho_chat' => [
                'titulo' => 'Chat com alunos', 'texto' => 'Mensagens dos alunos.', 'cta' => 'Abrir chat →',
                'href' => '/professor/chat', 'borda' => 'border-purple-500', 'bg_icone' => 'bg-purple-100',
                'cor_icone' => 'text-purple-600', 'cor_cta' => 'text-purple-600', 'icone' => 'fa-solid fa-message',
            ],
            'atalho_grade_horaria' => [
                'titulo' => 'Grade horária', 'texto' => 'Sua grade e horários da semana.', 'cta' => 'Abrir grade →',
                'href' => '/professor/grade-horaria', 'borda' => 'border-sky-500', 'bg_icone' => 'bg-sky-100',
                'cor_icone' => 'text-sky-600', 'cor_cta' => 'text-sky-600', 'icone' => 'fa-regular fa-calendar-days',
            ],
            'atalho_calendario' => [
                'titulo' => 'Calendário letivo', 'texto' => 'Datas e informações do calendário.', 'cta' => 'Abrir calendário →',
                'href' => '/professor/calendario-letivo', 'borda' => 'border-indigo-500', 'bg_icone' => 'bg-indigo-100',
                'cor_icone' => 'text-indigo-600', 'cor_cta' => 'text-indigo-600', 'icone' => 'fa-regular fa-calendar',
            ],
        ];

        return $map[$chave] ?? [];
    }

    /**
     * @return list<array{chave:string,nome:string,descricao:string,tamanho:string,modulo:?string,tipo:string}>
     */
    private static function catalogoAtalhosProfessor(): array
    {
        return [
            ['chave' => 'atalho_planos_aula', 'nome' => 'Planos de aula', 'descricao' => 'Atalho para criar e gerenciar planos.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_provas_pendentes', 'nome' => 'Provas a fazer', 'descricao' => 'Prova online ou impressa pendente de elaboração.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_lancamento_notas', 'nome' => 'Lançamento de notas', 'descricao' => 'Atalho para lançar notas de eventos.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_jornadas', 'nome' => 'Jornadas (atalho)', 'descricao' => 'Atalho para jornadas.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_chat', 'nome' => 'Chat com alunos', 'descricao' => 'Atalho para o chat.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_grade_horaria', 'nome' => 'Grade horária', 'descricao' => 'Atalho para a grade horária.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_calendario', 'nome' => 'Calendário letivo', 'descricao' => 'Atalho para o calendário letivo.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
        ];
    }

    /**
     * Metadados visuais dos cards-atalho do aluno.
     *
     * @return array{titulo:string,texto:string,cta:string,href:string,borda:string,bg_icone:string,cor_icone:string,cor_cta:string,icone:string,contagem?:string|int|null}|array{}
     */
    public static function metaAtalhoAluno(string $chave): array
    {
        $map = [
            'atalho_grade_horaria' => [
                'titulo' => 'Grade horária', 'texto' => 'Veja suas aulas da semana.', 'cta' => 'Abrir grade →',
                'href' => '/grade-horaria', 'borda' => 'border-sky-500', 'bg_icone' => 'bg-sky-100',
                'cor_icone' => 'text-sky-600', 'cor_cta' => 'text-sky-600', 'icone' => 'fa-regular fa-calendar-days',
            ],
            'atalho_carteirinha' => [
                'titulo' => 'Carteirinha', 'texto' => 'Carteirinha digital do aluno.', 'cta' => 'Abrir carteirinha →',
                'href' => '/aluno/carteirinha', 'borda' => 'border-indigo-500', 'bg_icone' => 'bg-indigo-100',
                'cor_icone' => 'text-indigo-600', 'cor_cta' => 'text-indigo-600', 'icone' => 'fa-solid fa-id-card',
            ],
            'atalho_agenda' => [
                'titulo' => 'Agenda completa', 'texto' => 'Todos os compromissos na agenda.', 'cta' => 'Abrir agenda →',
                'href' => '/agenda', 'borda' => 'border-violet-500', 'bg_icone' => 'bg-violet-100',
                'cor_icone' => 'text-violet-600', 'cor_cta' => 'text-violet-600', 'icone' => 'fa-regular fa-calendar',
            ],
            'atalho_exercicios' => [
                'titulo' => 'Exercícios', 'texto' => 'Listas e exercícios personalizados.', 'cta' => 'Abrir exercícios →',
                'href' => '/exercicios-personalizados/minhas-listas', 'borda' => 'border-blue-500', 'bg_icone' => 'bg-blue-100',
                'cor_icone' => 'text-blue-600', 'cor_cta' => 'text-blue-600', 'icone' => 'fa-solid fa-list-check',
            ],
            'atalho_redacoes' => [
                'titulo' => 'Redações', 'texto' => 'Escreva e acompanhe suas redações.', 'cta' => 'Abrir redações →',
                'href' => '/redacoes', 'borda' => 'border-green-500', 'bg_icone' => 'bg-green-100',
                'cor_icone' => 'text-green-600', 'cor_cta' => 'text-green-600', 'icone' => 'fa-solid fa-pen',
            ],
            'atalho_simulados' => [
                'titulo' => 'Simulados', 'texto' => 'Treine com simulados.', 'cta' => 'Abrir simulados →',
                'href' => '/simulados', 'borda' => 'border-orange-500', 'bg_icone' => 'bg-orange-100',
                'cor_icone' => 'text-orange-600', 'cor_cta' => 'text-orange-600', 'icone' => 'fa-solid fa-clipboard-question',
            ],
            'atalho_minicursos' => [
                'titulo' => 'MiniCursos', 'texto' => 'Cursos curtos liberados para você.', 'cta' => 'Abrir MiniCursos →',
                'href' => '/minicursos', 'borda' => 'border-fuchsia-500', 'bg_icone' => 'bg-fuchsia-100',
                'cor_icone' => 'text-fuchsia-600', 'cor_cta' => 'text-fuchsia-600', 'icone' => 'fa-solid fa-graduation-cap',
            ],
            'atalho_aulas_online' => [
                'titulo' => 'Aulas online', 'texto' => 'Entre nas aulas ao vivo.', 'cta' => 'Abrir aulas →',
                'href' => '/aluno/aulas-online', 'borda' => 'border-rose-500', 'bg_icone' => 'bg-rose-100',
                'cor_icone' => 'text-rose-600', 'cor_cta' => 'text-rose-600', 'icone' => 'fa-solid fa-video',
            ],
            'atalho_ead' => [
                'titulo' => 'EducaEAD', 'texto' => 'Ambiente EAD / AVA.', 'cta' => 'Abrir EAD →',
                'href' => '/ead', 'borda' => 'border-teal-500', 'bg_icone' => 'bg-teal-100',
                'cor_icone' => 'text-teal-600', 'cor_cta' => 'text-teal-600', 'icone' => 'fa-solid fa-laptop',
            ],
            'atalho_forum' => [
                'titulo' => 'EducaForum', 'texto' => 'Participe das discussões.', 'cta' => 'Abrir fórum →',
                'href' => '/forum', 'borda' => 'border-cyan-500', 'bg_icone' => 'bg-cyan-100',
                'cor_icone' => 'text-cyan-600', 'cor_cta' => 'text-cyan-600', 'icone' => 'fa-solid fa-comments',
            ],
            'atalho_drive' => [
                'titulo' => 'EducaDrive', 'texto' => 'Arquivos e materiais.', 'cta' => 'Abrir drive →',
                'href' => '/drive', 'borda' => 'border-amber-500', 'bg_icone' => 'bg-amber-100',
                'cor_icone' => 'text-amber-600', 'cor_cta' => 'text-amber-600', 'icone' => 'fa-solid fa-hard-drive',
            ],
            'atalho_jornadas' => [
                'titulo' => 'Jornadas', 'texto' => 'Jornadas da sua turma.', 'cta' => 'Abrir jornadas →',
                'href' => '/jornadas', 'borda' => 'border-cyan-500', 'bg_icone' => 'bg-cyan-100',
                'cor_icone' => 'text-cyan-600', 'cor_cta' => 'text-cyan-600', 'icone' => 'fa-solid fa-route',
            ],
            'atalho_provas' => [
                'titulo' => 'Provas e notas', 'texto' => 'Provas online e resultados.', 'cta' => 'Abrir provas →',
                'href' => '/notas-boletins#notas', 'borda' => 'border-emerald-500', 'bg_icone' => 'bg-emerald-100',
                'cor_icone' => 'text-emerald-600', 'cor_cta' => 'text-emerald-600', 'icone' => 'fa-solid fa-file-lines',
            ],
            'atalho_planos_aula' => [
                'titulo' => 'Planos de aula', 'texto' => 'Materiais e planos liberados.', 'cta' => 'Abrir planos →',
                'href' => '/aluno/planos-aula', 'borda' => 'border-lime-500', 'bg_icone' => 'bg-lime-100',
                'cor_icone' => 'text-lime-600', 'cor_cta' => 'text-lime-600', 'icone' => 'fa-solid fa-book-open',
            ],
            'atalho_chat_professor' => [
                'titulo' => 'Chat com professor', 'texto' => 'Mensagens com seus professores.', 'cta' => 'Abrir chat →',
                'href' => '/aluno/chat-professor', 'borda' => 'border-purple-500', 'bg_icone' => 'bg-purple-100',
                'cor_icone' => 'text-purple-600', 'cor_cta' => 'text-purple-600', 'icone' => 'fa-solid fa-message',
            ],
            'atalho_arquivos' => [
                'titulo' => 'Arquivos', 'texto' => 'Arquivos liberados pela escola.', 'cta' => 'Abrir arquivos →',
                'href' => '/aluno/arquivos', 'borda' => 'border-stone-500', 'bg_icone' => 'bg-stone-100',
                'cor_icone' => 'text-stone-600', 'cor_cta' => 'text-stone-600', 'icone' => 'fa-solid fa-folder-open',
            ],
            'atalho_apostilas' => [
                'titulo' => 'Apostilas', 'texto' => 'Apostilas e materiais de estudo.', 'cta' => 'Abrir apostilas →',
                'href' => '/aluno/apostilas', 'borda' => 'border-yellow-500', 'bg_icone' => 'bg-yellow-100',
                'cor_icone' => 'text-yellow-600', 'cor_cta' => 'text-yellow-600', 'icone' => 'fa-solid fa-book',
            ],
            'atalho_recuperacao' => [
                'titulo' => 'Recuperação', 'texto' => 'Atividades de recuperação.', 'cta' => 'Abrir recuperação →',
                'href' => '/aluno/recuperacao', 'borda' => 'border-red-500', 'bg_icone' => 'bg-red-100',
                'cor_icone' => 'text-red-600', 'cor_cta' => 'text-red-600', 'icone' => 'fa-solid fa-heart-pulse',
            ],
            'atalho_links_uteis' => [
                'titulo' => 'Links úteis', 'texto' => 'Links selecionados pela escola.', 'cta' => 'Abrir links →',
                'href' => '/aluno/links-uteis', 'borda' => 'border-blue-400', 'bg_icone' => 'bg-blue-50',
                'cor_icone' => 'text-blue-500', 'cor_cta' => 'text-blue-500', 'icone' => 'fa-solid fa-link',
            ],
            'atalho_educashop' => [
                'titulo' => 'EducaShop', 'texto' => 'Loja da escola.', 'cta' => 'Abrir loja →',
                'href' => '/educashop', 'borda' => 'border-pink-500', 'bg_icone' => 'bg-pink-100',
                'cor_icone' => 'text-pink-600', 'cor_cta' => 'text-pink-600', 'icone' => 'fa-solid fa-cart-shopping',
            ],
            'atalho_educahits' => [
                'titulo' => 'EducaHits', 'texto' => 'Conteúdos e hits educacionais.', 'cta' => 'Abrir EducaHits →',
                'href' => '/educa-hits', 'borda' => 'border-red-400', 'bg_icone' => 'bg-red-50',
                'cor_icone' => 'text-red-500', 'cor_cta' => 'text-red-500', 'icone' => 'fa-solid fa-music',
            ],
            'atalho_expo_colag' => [
                'titulo' => 'Expo Colag', 'texto' => 'Exposição e trabalhos.', 'cta' => 'Abrir Expo →',
                'href' => '/expo-colag', 'borda' => 'border-indigo-400', 'bg_icone' => 'bg-indigo-50',
                'cor_icone' => 'text-indigo-500', 'cor_cta' => 'text-indigo-500', 'icone' => 'fa-solid fa-images',
            ],
        ];

        return $map[$chave] ?? [];
    }

    /**
     * @return list<array{chave:string,nome:string,descricao:string,tamanho:string,modulo:?string,tipo:string}>
     */
    private static function catalogoAtalhosAluno(): array
    {
        return [
            ['chave' => 'atalho_grade_horaria', 'nome' => 'Grade horária', 'descricao' => 'Atalho para a grade horária.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_carteirinha', 'nome' => 'Carteirinha', 'descricao' => 'Atalho para a carteirinha digital.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'carteirinha', 'tipo' => 'atalho'],
            ['chave' => 'atalho_agenda', 'nome' => 'Agenda completa', 'descricao' => 'Atalho para a página de agenda.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => null, 'tipo' => 'atalho'],
            ['chave' => 'atalho_exercicios', 'nome' => 'Exercícios', 'descricao' => 'Atalho para listas de exercícios.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'exercicios_ia', 'tipo' => 'atalho'],
            ['chave' => 'atalho_redacoes', 'nome' => 'Redações', 'descricao' => 'Atalho para redações.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'redacoes', 'tipo' => 'atalho'],
            ['chave' => 'atalho_simulados', 'nome' => 'Simulados', 'descricao' => 'Atalho para simulados.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'simulados', 'tipo' => 'atalho'],
            ['chave' => 'atalho_minicursos', 'nome' => 'MiniCursos', 'descricao' => 'Atalho para MiniCursos.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'aluno_minicursos', 'tipo' => 'atalho'],
            ['chave' => 'atalho_aulas_online', 'nome' => 'Aulas online (atalho)', 'descricao' => 'Atalho para aulas online.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'aulas_online', 'tipo' => 'atalho'],
            ['chave' => 'atalho_ead', 'nome' => 'EducaEAD', 'descricao' => 'Atalho para o EAD.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'ead', 'tipo' => 'atalho'],
            ['chave' => 'atalho_forum', 'nome' => 'EducaForum', 'descricao' => 'Atalho para o fórum.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'forum', 'tipo' => 'atalho'],
            ['chave' => 'atalho_drive', 'nome' => 'EducaDrive', 'descricao' => 'Atalho para o drive.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'drive', 'tipo' => 'atalho'],
            ['chave' => 'atalho_jornadas', 'nome' => 'Jornadas (atalho)', 'descricao' => 'Atalho para jornadas.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'jornadas', 'tipo' => 'atalho'],
            ['chave' => 'atalho_provas', 'nome' => 'Provas e notas', 'descricao' => 'Atalho para provas/notas.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'aluno_provas', 'tipo' => 'atalho'],
            ['chave' => 'atalho_planos_aula', 'nome' => 'Planos de aula', 'descricao' => 'Atalho para planos de aula.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'aluno_planos_aula', 'tipo' => 'atalho'],
            ['chave' => 'atalho_chat_professor', 'nome' => 'Chat professor', 'descricao' => 'Atalho para chat com professor.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'chat_professor', 'tipo' => 'atalho'],
            ['chave' => 'atalho_arquivos', 'nome' => 'Arquivos', 'descricao' => 'Atalho para arquivos do aluno.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'aluno_arquivos', 'tipo' => 'atalho'],
            ['chave' => 'atalho_apostilas', 'nome' => 'Apostilas', 'descricao' => 'Atalho para apostilas.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'aluno_apostilas', 'tipo' => 'atalho'],
            ['chave' => 'atalho_recuperacao', 'nome' => 'Recuperação', 'descricao' => 'Atalho para recuperação.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'aluno_recuperacao', 'tipo' => 'atalho'],
            ['chave' => 'atalho_links_uteis', 'nome' => 'Links úteis', 'descricao' => 'Atalho para links úteis.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'aluno_links_uteis', 'tipo' => 'atalho'],
            ['chave' => 'atalho_educashop', 'nome' => 'EducaShop', 'descricao' => 'Atalho para a loja.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'educashop', 'tipo' => 'atalho'],
            ['chave' => 'atalho_educahits', 'nome' => 'EducaHits', 'descricao' => 'Atalho para EducaHits.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'educahits', 'tipo' => 'atalho'],
            ['chave' => 'atalho_expo_colag', 'nome' => 'Expo Colag', 'descricao' => 'Atalho para Expo Colag.', 'tamanho' => self::TAMANHO_ACAO, 'modulo' => 'expo_colag', 'tipo' => 'atalho'],
        ];
    }

    /**
     * Layout legado acao_cards (XDQ/COLAG ou config).
     */
    public static function layoutAcaoCards(): bool
    {
        if (LayoutHelper::get('dashboard_aluno_layout', '') === 'acao_cards') {
            return true;
        }

        $slug = '';
        if (defined('TENANT_SLUG')) {
            $slug = strtolower(trim((string) TENANT_SLUG));
        }
        if ($slug === '') {
            $slug = strtolower(trim((string) LayoutHelper::get('tenant_slug', '')));
        }

        return in_array($slug, ['xdq', 'xdaquestao', 'x-da-questao', 'colag'], true);
    }

    /**
     * @return list<array{chave:string,nome:string,descricao:string,visivel:bool,tamanho?:string,modulo?:string|null,modulo_ok?:bool}>
     */
    public static function ler(string $perfil): array
    {
        return self::montado($perfil)['itens'];
    }

    /**
     * Itens do aluno com metadados de tamanho/módulo para admin e render.
     *
     * @return list<array{chave:string,nome:string,descricao:string,visivel:bool,tamanho:string,modulo:?string,modulo_ok:bool}>
     */
    public static function lerAluno(): array
    {
        return self::lerComMetadados('aluno');
    }

    /**
     * @return list<array{chave:string,nome:string,descricao:string,visivel:bool,tamanho:string,modulo:?string,modulo_ok:bool}>
     */
    public static function lerProfessor(): array
    {
        return self::lerComMetadados('professor');
    }

    /**
     * @return list<array{chave:string,nome:string,descricao:string,visivel:bool,tamanho:string,modulo:?string,modulo_ok:bool}>
     */
    public static function lerAdmin(): array
    {
        return self::lerComMetadados('admin');
    }

    /**
     * @return list<array{chave:string,nome:string,descricao:string,visivel:bool,tamanho:string,modulo:?string,modulo_ok:bool}>
     */
    private static function lerComMetadados(string $perfil): array
    {
        $itens = [];
        foreach (self::ler($perfil) as $item) {
            $chave = (string) $item['chave'];
            $itens[] = [
                'chave' => $chave,
                'nome' => (string) ($item['nome'] ?? $chave),
                'descricao' => (string) ($item['descricao'] ?? ''),
                'visivel' => !empty($item['visivel']),
                'tamanho' => self::tamanhoWidget($chave),
                'modulo' => $perfil === 'aluno'
                    ? self::moduloWidget($chave)
                    : ($perfil === 'admin' ? self::moduloWidgetAdmin($chave) : null),
                'modulo_ok' => $perfil === 'aluno'
                    ? self::moduloDisponivel($chave)
                    : ($perfil === 'admin' ? self::moduloDisponivelAdmin($chave) : true),
                'tipo' => (string) (self::itemCatalogo($perfil, $chave)['tipo'] ?? 'bloco'),
            ];
        }

        return $itens;
    }

    private static function moduloWidgetAdmin(string $chave): ?string
    {
        $item = self::itemCatalogo('admin', $chave);
        $mod = $item['modulo'] ?? null;

        return $mod !== null && $mod !== '' ? (string) $mod : null;
    }

    private static function moduloDisponivelAdmin(string $chave): bool
    {
        $modulo = self::moduloWidgetAdmin($chave);
        if ($modulo === null) {
            return true;
        }

        return LayoutHelper::isModuleEnabled($modulo);
    }

    public static function visivel(string $perfil, string $chave): bool
    {
        $telaHoje = self::telaDeHoje($perfil);
        if ($telaHoje !== null && isset($telaHoje['visivel'][$chave])) {
            return $telaHoje['visivel'][$chave];
        }
        // Chaves da lista antiga (numeros/acoes): visível se algum widget dela estiver visível.
        if ($perfil === 'aluno' && !empty(self::LEGADO_ALUNO[$chave])) {
            foreach (self::LEGADO_ALUNO[$chave] as $filho) {
                if (self::visivel($perfil, $filho)) {
                    return true;
                }
            }

            return false;
        }

        foreach (self::ler($perfil) as $item) {
            if ($item['chave'] === $chave) {
                return $item['visivel'];
            }
        }

        return true;
    }

    /**
     * Blocos da tela de hoje (sem montagem v2), na ordem em que estão no HTML de cada portal.
     * A tela de hoje só aplica a ordem salva (CSS order) quando ela difere desta.
     */
    private const ORDEM_TELA_HOJE = [
        'admin' => ['avisos', 'aulas_online', 'kpis', 'evolucao', 'desempenho', 'frequencia_hoje',
            'atencao_pedagogica', 'calendario', 'ocorrencias', 'pendencias', 'avaliacoes', 'conselho',
            'alunos_em_risco', 'matriculas'],
        'aluno' => ['slider', 'numeros', 'acoes', 'atalhos', 'aulas_online', 'jornadas_ativas', 'agenda'],
        'professor' => ['calendario', 'aulas_hoje', 'desempenho', 'resumo', 'jornadas_recentes', 'provas'],
    ];

    public static function ordemPersonalizada(string $perfil): bool
    {
        $telaHoje = self::telaDeHoje($perfil);
        if ($telaHoje !== null) {
            return $telaHoje['personalizada'];
        }

        return self::montado($perfil)['personalizada'];
    }

    /**
     * Blocos da tela de hoje sem montagem v2: lista salva (v1) aplicada sobre
     * ORDEM_TELA_HOJE. Chave salva fora da lista é ignorada; chave da lista que não
     * foi salva vai para o fim, visível. Personalizada = salva e fora da ordem do HTML.
     * Com montagem v2 salva, devolve null (vale a montagem).
     *
     * @return array{visivel: array<string,bool>, posicao: array<string,int>, personalizada: bool}|null
     */
    private static function telaDeHoje(string $perfil): ?array
    {
        $memoKey = 'tela_hoje_' . $perfil;
        if (array_key_exists($memoKey, self::$memo)) {
            return self::$memo[$memoKey];
        }
        $base = self::ORDEM_TELA_HOJE[$perfil] ?? [];
        $salvos = self::salvosBruto($perfil);
        if ($base === [] || ($salvos !== null && self::ehLayoutV2($salvos))) {
            return self::$memo[$memoKey] = null;
        }
        $ordem = [];
        $visivel = [];
        foreach ($salvos ?? [] as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $chave = (string) ($linha['chave'] ?? '');
            if (!in_array($chave, $base, true) || isset($visivel[$chave])) {
                continue;
            }
            $ordem[] = $chave;
            $visivel[$chave] = !empty($linha['visivel']);
        }
        foreach ($base as $chave) {
            if (!isset($visivel[$chave])) {
                $ordem[] = $chave;
                $visivel[$chave] = true;
            }
        }

        return self::$memo[$memoKey] = [
            'visivel' => $visivel,
            'posicao' => array_flip($ordem),
            'personalizada' => $salvos !== null && $ordem !== $base,
        ];
    }

    public static function posicao(string $perfil, string $chave): int
    {
        $telaHoje = self::telaDeHoje($perfil);
        if ($telaHoje !== null && isset($telaHoje['posicao'][$chave])) {
            return $telaHoje['posicao'][$chave];
        }
        // Chave da lista antiga ocupa a posição do primeiro widget dela.
        if ($perfil === 'aluno' && !empty(self::LEGADO_ALUNO[$chave])) {
            return min(array_map(
                static fn (string $filho): int => self::posicao($perfil, $filho),
                self::LEGADO_ALUNO[$chave]
            ));
        }

        $i = 0;
        foreach (self::ler($perfil) as $item) {
            if ($item['chave'] === $chave) {
                return $i;
            }
            $i++;
        }

        return $i;
    }

    /**
     * Agrupa widgets consecutivos do mesmo tamanho em linhas de grid.
     *
     * @param list<array{chave:string,visivel:bool,tamanho?:string,...}> $itens
     * @return list<array{tamanho:string,widgets:list<array<string,mixed>>}>
     */
    public static function agruparLinhas(array $itens): array
    {
        $linhas = [];
        $atual = null;

        foreach ($itens as $item) {
            if (empty($item['visivel'])) {
                continue;
            }
            $chave = (string) ($item['chave'] ?? '');
            if ($chave === '') {
                continue;
            }
            if (!self::moduloDisponivel($chave)) {
                continue;
            }

            $tamanho = (string) ($item['tamanho'] ?? self::tamanhoWidget($chave));
            if ($atual === null || $atual['tamanho'] !== $tamanho || $tamanho === self::TAMANHO_FAIXA) {
                if ($atual !== null) {
                    $linhas[] = $atual;
                }
                $atual = ['tamanho' => $tamanho, 'widgets' => [$item]];
                if ($tamanho === self::TAMANHO_FAIXA) {
                    $linhas[] = $atual;
                    $atual = null;
                }
                continue;
            }

            $atual['widgets'][] = $item;
        }

        if ($atual !== null) {
            $linhas[] = $atual;
        }

        return $linhas;
    }

    /**
     * @return array{itens: list<array<string, mixed>>, personalizada: bool}
     */
    private static function montado(string $perfil): array
    {
        $memoKey = self::chaveMemo($perfil);
        if (isset(self::$memo[$memoKey])) {
            return self::$memo[$memoKey];
        }

        $catalogo = self::catalogo($perfil);
        $porChave = [];
        foreach ($catalogo as $item) {
            $porChave[$item['chave']] = $item;
        }

        $salvosBrutos = self::salvos($perfil);
        $personalizada = $salvosBrutos !== null;
        $salvos = $salvosBrutos !== null ? self::expandirSalvos($perfil, $salvosBrutos) : null;

        $ordem = [];
        $visivel = [];
        if ($salvos === null) {
            foreach (self::padraoComVisibilidade($perfil) as $chave => $vis) {
                $ordem[] = $chave;
                $visivel[$chave] = $vis;
            }
        } else {
            foreach ($salvos as $linha) {
                if (!is_array($linha)) {
                    continue;
                }
                $chave = (string) ($linha['chave'] ?? '');
                if (!isset($porChave[$chave]) || isset($visivel[$chave])) {
                    continue;
                }
                $ordem[] = $chave;
                $visivel[$chave] = !empty($linha['visivel']);
            }
            foreach ($catalogo as $item) {
                if (!isset($visivel[$item['chave']])) {
                    $ordem[] = $item['chave'];
                    $visivel[$item['chave']] = self::visibilidadePadraoWidget($perfil, $item['chave']);
                }
            }
        }

        // Slider × números do dia na tela de hoje: quem decide é a view, pelos slides
        // ativos ($dashboard_sliders). Esconder aqui pelo JSON salvo sumiria com os
        // números quando todos os slides estão desativados.

        $itens = [];
        foreach ($ordem as $chave) {
            $item = $porChave[$chave];
            $item['visivel'] = $visivel[$chave];
            $itens[] = $item;
        }

        $ordemPadrao = array_keys(self::padraoComVisibilidade($perfil));
        self::$memo[$memoKey] = [
            'itens' => $itens,
            'personalizada' => $personalizada && ($ordem !== $ordemPadrao || self::visibilidadesDiferentes($visivel, self::padraoComVisibilidade($perfil))),
        ];

        return self::$memo[$memoKey];
    }

    /**
     * @return array<string, bool> chave => visivel
     */
    private static function padraoComVisibilidade(string $perfil): array
    {
        $out = [];
        foreach (self::padrao($perfil) as $chave) {
            $out[$chave] = self::visibilidadePadraoWidget($perfil, $chave);
        }

        return $out;
    }

    private static function visibilidadePadraoWidget(string $perfil, string $chave): bool
    {
        if ($perfil === 'professor') {
            // Atalhos nascem na paleta; o padrão traz o core do dia a dia.
            if (self::ehAtalhoProfessor($chave)) {
                return false;
            }

            return true;
        }

        if ($perfil !== 'aluno') {
            return true;
        }

        if ($chave === 'jornada_redacao') {
            return self::layoutAcaoCards();
        }

        if (in_array($chave, ['exercicios', 'redacoes', 'chat_ia', 'media_acertos'], true) && self::layoutAcaoCards()) {
            return false;
        }

        // Atalhos e blocos extras nascem ocultos — a escola arrasta para a Inicial.
        if (self::ehAtalhoAluno($chave) || in_array($chave, ['destaque_mural', 'minicursos_andamento'], true)) {
            return false;
        }

        return true;
    }

    private static function escolaTemSlider(): bool
    {
        // Não fazer json_decode do payload completo: slides com base64 podem ter
        // centenas de MB e estourar memória só para saber se há itens.
        $bruto = LayoutHelper::get('dashboard_slider_items', '');
        if (!is_string($bruto)) {
            return false;
        }
        $trim = trim($bruto);
        if ($trim === '' || $trim === '[]' || $trim === 'null') {
            return false;
        }

        return $trim[0] === '[';
    }

    /**
     * @param array<string, bool> $atual
     * @param array<string, bool> $padrao
     */
    private static function visibilidadesDiferentes(array $atual, array $padrao): bool
    {
        foreach ($padrao as $chave => $vis) {
            if (($atual[$chave] ?? true) !== $vis) {
                return true;
            }
        }

        return false;
    }

    /**
     * Expande chaves legadas (numeros/acoes/atalhos) para widgets unitários.
     *
     * @param list<array<string, mixed>> $salvos
     * @return list<array{chave:string,visivel:bool}>
     */
    private static function expandirSalvos(string $perfil, array $salvos): array
    {
        if ($perfil !== 'aluno') {
            return $salvos;
        }

        $out = [];
        $vistos = [];
        foreach ($salvos as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $chave = (string) ($linha['chave'] ?? '');
            $vis = !empty($linha['visivel']);
            if ($chave === '' || isset(self::LEGADO_ALUNO[$chave])) {
                $filhos = self::LEGADO_ALUNO[$chave] ?? [];
                foreach ($filhos as $filho) {
                    if (isset($vistos[$filho])) {
                        continue;
                    }
                    $vistos[$filho] = true;
                    $out[] = ['chave' => $filho, 'visivel' => $vis];
                }
                continue;
            }
            if (isset($vistos[$chave])) {
                continue;
            }
            $vistos[$chave] = true;
            $out[] = ['chave' => $chave, 'visivel' => $vis];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private static function salvos(string $perfil): ?array
    {
        $json = self::salvosBruto($perfil);
        if ($json === null) {
            return null;
        }
        // Layout v2 (objeto com linhas) não é lista plana.
        if (self::ehLayoutV2($json)) {
            return self::listaPlanaDoLayout($perfil, self::normalizarLayout($perfil, $json));
        }

        return $json;
    }

    /**
     * @return array<string, mixed>|list<mixed>|null
     */
    private static function salvosBruto(string $perfil): ?array
    {
        $bruto = LayoutHelper::get(self::chaveConfig($perfil), '');
        if (!is_string($bruto) || trim($bruto) === '') {
            return null;
        }
        $json = json_decode($bruto, true);
        if (!is_array($json)) {
            return null;
        }

        return $json;
    }

    /**
     * A tela montada por widgets (v2) só vale quando a escola salvou um layout v2.
     * Sem montagem ou com a lista antiga (v1), o portal segue na tela de hoje.
     */
    public static function montagemV2Ativa(string $perfil): bool
    {
        $json = self::salvosBruto($perfil);

        return $json !== null && self::ehLayoutV2($json);
    }

    /**
     * @param array<string, mixed>|list<mixed> $json
     */
    public static function ehLayoutV2(array $json): bool
    {
        return isset($json['versao']) || isset($json['linhas']);
    }

    /**
     * Layout tipo Elementor: linhas com colunas (span 1–12) e widgets empilhados.
     *
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}
     */
    public static function lerLayoutAluno(): array
    {
        return self::lerLayout('aluno');
    }

    public static function lerLayoutProfessor(): array
    {
        return self::lerLayout('professor');
    }

    /**
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}
     */
    public static function lerLayoutAdmin(): array
    {
        return self::lerLayout('admin');
    }

    /**
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}
     */
    public static function lerLayout(string $perfil): array
    {
        $json = self::salvosBruto($perfil);
        if ($json === null) {
            return self::layoutPadrao($perfil);
        }
        if (self::ehLayoutV2($json)) {
            return self::normalizarLayout($perfil, $json);
        }

        $lista = self::expandirSalvos($perfil, $json);

        return self::converterListaParaLayout($lista);
    }

    /**
     * Presets de colunas (soma 12) para a UI admin.
     *
     * @return array<string, list<int>>
     */
    public static function presetsColunas(): array
    {
        return [
            '1' => [12],
            '2' => [6, 6],
            '2_8_4' => [8, 4],
            '2_4_8' => [4, 8],
            '2_9_3' => [9, 3],
            '2_3_9' => [3, 9],
            '3' => [4, 4, 4],
            '3_3_6_3' => [3, 6, 3],
            '4' => [3, 3, 3, 3],
        ];
    }

    /**
     * Normaliza layout v2 sem fallback para o padrão.
     * Retorna null quando não há nenhuma linha válida (útil no save).
     *
     * @param array<string, mixed> $layout
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}|null
     */
    public static function normalizarLayoutAlunoOuNulo(array $layout): ?array
    {
        return self::normalizarLayoutOuNulo('aluno', $layout);
    }

    public static function normalizarLayoutProfessorOuNulo(array $layout): ?array
    {
        return self::normalizarLayoutOuNulo('professor', $layout);
    }

    /**
     * @param array<string, mixed> $layout
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}|null
     */
    public static function normalizarLayoutAdminOuNulo(array $layout): ?array
    {
        return self::normalizarLayoutOuNulo('admin', $layout);
    }

    /**
     * @param array<string, mixed> $layout
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}|null
     */
    public static function normalizarLayoutOuNulo(string $perfil, array $layout): ?array
    {
        $permitidas = array_fill_keys(self::padrao($perfil), true);
        $usados = [];
        $linhasOut = [];
        $linhasIn = $layout['linhas'] ?? [];
        if (!is_array($linhasIn)) {
            $linhasIn = [];
        }

        foreach ($linhasIn as $linha) {
            if (!is_array($linha)) {
                continue;
            }
            $colunasIn = $linha['colunas'] ?? [];
            if (!is_array($colunasIn) || $colunasIn === []) {
                continue;
            }
            $colunasOut = [];
            $somaSpan = 0;
            foreach ($colunasIn as $col) {
                if (!is_array($col)) {
                    continue;
                }
                $span = (int) ($col['span'] ?? 0);
                if ($span < 1) {
                    $span = 1;
                }
                if ($span > 12) {
                    $span = 12;
                }
                $widgetsIn = $col['widgets'] ?? [];
                if (!is_array($widgetsIn)) {
                    $widgetsIn = [];
                }
                $widgetsOut = [];
                foreach ($widgetsIn as $w) {
                    $chave = is_array($w) ? (string) ($w['chave'] ?? '') : (string) $w;
                    if ($chave === '' || !isset($permitidas[$chave]) || isset($usados[$chave])) {
                        continue;
                    }
                    $usados[$chave] = true;
                    $widgetsOut[] = $chave;
                }
                $colunasOut[] = ['span' => $span, 'widgets' => $widgetsOut];
                $somaSpan += $span;
            }
            if ($colunasOut === []) {
                continue;
            }
            // Normaliza spans para somar 12 quando possível.
            if ($somaSpan !== 12 && $somaSpan > 0) {
                $fator = 12 / $somaSpan;
                $ajustados = [];
                $acc = 0;
                $n = count($colunasOut);
                foreach ($colunasOut as $i => $c) {
                    if ($i === $n - 1) {
                        $ajustados[] = ['span' => max(1, 12 - $acc), 'widgets' => $c['widgets']];
                    } else {
                        $s = max(1, (int) round($c['span'] * $fator));
                        $ajustados[] = ['span' => $s, 'widgets' => $c['widgets']];
                        $acc += $s;
                    }
                }
                $colunasOut = $ajustados;
            }
            $linhasOut[] = ['colunas' => $colunasOut];
        }

        if ($linhasOut === []) {
            return null;
        }

        return ['versao' => 2, 'linhas' => $linhasOut];
    }

    /**
     * @param array<string, mixed> $layout
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}
     */
    public static function normalizarLayoutAluno(array $layout): array
    {
        return self::normalizarLayout('aluno', $layout);
    }

    /**
     * @param array<string, mixed> $layout
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}
     */
    public static function normalizarLayout(string $perfil, array $layout): array
    {
        return self::normalizarLayoutOuNulo($perfil, $layout) ?? self::layoutPadrao($perfil);
    }

    /**
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}
     */
    public static function layoutPadraoAluno(): array
    {
        return self::layoutPadrao('aluno');
    }

    /**
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}
     */
    public static function layoutPadrao(string $perfil): array
    {
        if ($perfil === 'admin') {
            return self::layoutPadraoAdmin();
        }

        $visiveis = [];
        foreach (self::padraoComVisibilidade($perfil) as $chave => $vis) {
            if ($vis) {
                $visiveis[] = ['chave' => $chave, 'visivel' => true];
            }
        }
        if ($perfil === 'aluno' && self::escolaTemSlider()) {
            $visiveis = array_values(array_filter(
                $visiveis,
                static fn (array $i): bool => !in_array($i['chave'], ['exercicios', 'redacoes', 'chat_ia', 'media_acertos'], true)
            ));
        }

        return self::converterListaParaLayout($visiveis);
    }

    /**
     * Equivalente ao grid fixo histórico da Visão da Escola.
     *
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}
     */
    public static function layoutPadraoAdmin(): array
    {
        return [
            'versao' => 2,
            'linhas' => [
                ['colunas' => [['span' => 12, 'widgets' => ['kpis']]]],
                ['colunas' => [
                    ['span' => 7, 'widgets' => ['evolucao']],
                    ['span' => 5, 'widgets' => ['frequencia_hoje']],
                ]],
                ['colunas' => [['span' => 12, 'widgets' => ['desempenho']]]],
                ['colunas' => [
                    ['span' => 8, 'widgets' => ['atencao_pedagogica']],
                    ['span' => 4, 'widgets' => ['calendario', 'ocorrencias']],
                ]],
                ['colunas' => [['span' => 12, 'widgets' => ['pendencias']]]],
                ['colunas' => [
                    ['span' => 3, 'widgets' => ['avaliacoes']],
                    ['span' => 3, 'widgets' => ['conselho']],
                    ['span' => 3, 'widgets' => ['matriculas']],
                    ['span' => 3, 'widgets' => ['alunos_em_risco']],
                ]],
            ],
        ];
    }

    /**
     * @param list<array{chave:string,visivel?:bool}> $lista
     * @return array{versao:int,linhas:list<array{colunas:list<array{span:int,widgets:list<string>}>}>}
     */
    public static function converterListaParaLayout(array $lista): array
    {
        $linhas = [];
        $buffer = [];
        $bufferTam = null;

        $flush = static function () use (&$linhas, &$buffer, &$bufferTam): void {
            if ($buffer === [] || $bufferTam === null) {
                $buffer = [];
                $bufferTam = null;
                return;
            }
            $n = count($buffer);
            if ($bufferTam === self::TAMANHO_FAIXA) {
                foreach ($buffer as $chave) {
                    $linhas[] = ['colunas' => [['span' => 12, 'widgets' => [$chave]]]];
                }
            } elseif ($bufferTam === self::TAMANHO_MINI) {
                // 1→12, 2→6, 3→4, 4→3
                $span = (int) floor(12 / max(1, $n));
                $cols = [];
                $acc = 0;
                foreach ($buffer as $i => $chave) {
                    $s = ($i === $n - 1) ? max(1, 12 - $acc) : $span;
                    $cols[] = ['span' => $s, 'widgets' => [$chave]];
                    $acc += $s;
                }
                $linhas[] = ['colunas' => $cols];
            } else { // acao — até 3 por linha
                $span = (int) floor(12 / max(1, $n));
                $cols = [];
                $acc = 0;
                foreach ($buffer as $i => $chave) {
                    $s = ($i === $n - 1) ? max(1, 12 - $acc) : $span;
                    $cols[] = ['span' => $s, 'widgets' => [$chave]];
                    $acc += $s;
                }
                $linhas[] = ['colunas' => $cols];
            }
            $buffer = [];
            $bufferTam = null;
        };

        foreach ($lista as $item) {
            if (!is_array($item) || empty($item['visivel'])) {
                continue;
            }
            $chave = (string) ($item['chave'] ?? '');
            if ($chave === '') {
                continue;
            }
            $tam = self::tamanhoWidget($chave);
            if ($tam === self::TAMANHO_FAIXA) {
                $flush();
                $linhas[] = ['colunas' => [['span' => 12, 'widgets' => [$chave]]]];
                continue;
            }
            $max = $tam === self::TAMANHO_MINI ? 4 : 3;
            if ($bufferTam !== null && ($bufferTam !== $tam || count($buffer) >= $max)) {
                $flush();
            }
            $bufferTam = $tam;
            $buffer[] = $chave;
            if (count($buffer) >= $max) {
                $flush();
            }
        }
        $flush();

        if ($linhas === []) {
            $linhas[] = ['colunas' => [['span' => 12, 'widgets' => []]]];
        }

        return ['versao' => 2, 'linhas' => $linhas];
    }

    /**
     * @param array{versao?:int,linhas?:list<array{colunas:list<array{span:int,widgets:list<string>}>}>} $layout
     * @return list<array{chave:string,visivel:bool}>
     */
    /**
     * @param array{versao?:int,linhas?:list<array{colunas:list<array{span:int,widgets:list<string>}>}>} $layout
     * @return list<array{chave:string,visivel:bool}>
     */
    public static function listaPlanaDoLayout(string $perfil, array $layout): array
    {
        $ordem = [];
        $noLayout = [];
        foreach ($layout['linhas'] ?? [] as $linha) {
            foreach ($linha['colunas'] ?? [] as $col) {
                foreach ($col['widgets'] ?? [] as $chave) {
                    $chave = (string) $chave;
                    if ($chave === '' || isset($noLayout[$chave])) {
                        continue;
                    }
                    $noLayout[$chave] = true;
                    $ordem[] = $chave;
                }
            }
        }

        $out = [];
        foreach ($ordem as $chave) {
            $out[] = [
                'chave' => $chave,
                'visivel' => true,
            ];
        }
        foreach (self::padrao($perfil) as $chave) {
            if (isset($noLayout[$chave])) {
                continue;
            }
            $out[] = [
                'chave' => $chave,
                'visivel' => false,
            ];
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    public static function widgetsNoLayoutAluno(array $layout): array
    {
        return self::widgetsNoLayout($layout);
    }

    /**
     * @return list<string>
     */
    public static function widgetsNoLayout(array $layout): array
    {
        $out = [];
        foreach ($layout['linhas'] ?? [] as $linha) {
            foreach ($linha['colunas'] ?? [] as $col) {
                foreach ($col['widgets'] ?? [] as $chave) {
                    $chave = (string) $chave;
                    if ($chave !== '' && !in_array($chave, $out, true)) {
                        $out[] = $chave;
                    }
                }
            }
        }

        return $out;
    }

    /** Limpa memo (útil após salvar / em testes). */
    public static function limparMemo(): void
    {
        self::$memo = [];
    }
}
