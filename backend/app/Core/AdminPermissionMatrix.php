<?php

namespace App\Core;

class AdminPermissionMatrix
{
    /**
     * Indica se a tabela admin_perfis_permissao existe no SCHEMA atual (evita 42S02 antes da migration).
     *
     * Cache estático, mas chaveado por tenant: `static` em PHP-FPM persiste por
     * toda a vida do worker (não só pelo request), e o mesmo worker atende
     * requests de escolas diferentes. Sem a chave por tenant, o resultado de
     * UMA escola vazava pra próxima escola atendida pelo mesmo worker.
     *
     * @param Database $db
     */
    public static function adminPerfisPermissaoTableExists($db): bool
    {
        static $cache;
        $cache ??= new \WeakMap();
        $tenantKey = $db;
        if (isset($cache[$tenantKey])) {
            return $cache[$tenantKey];
        }
        try {
            $row = $db->fetch(
                "SELECT 1 AS ok FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = 'admin_perfis_permissao'
                 LIMIT 1"
            );
            $cache[$tenantKey] = !empty($row['ok']);
        } catch (\Throwable $e) {
            $cache[$tenantKey] = false;
        }

        return $cache[$tenantKey];
    }

    /**
     * @return array<string, array{label: string, prefixes: list<string>}>
     */
    public static function moduleCatalog(): array
    {
        return self::semPermissoesDoPadraoEduca([
            'dashboard' => ['label' => 'Dashboard', 'prefixes' => ['/admin/dashboard']],

            'alunos' => ['label' => 'Alunos', 'prefixes' => ['/admin/students']],

            'ano_letivo' => ['label' => 'Ano Letivo', 'prefixes' => ['/admin/ano-letivo']],
            'curso' => ['label' => 'Curso', 'prefixes' => ['/admin/curso', '/admin/cursos', '/admin/cursos-series']],
            'series' => ['label' => 'Série', 'prefixes' => ['/admin/serie', '/admin/cursos-series']],
            'matriz_curricular' => ['label' => 'Matriz Curricular', 'prefixes' => ['/admin/matrizes-curriculares']],
            'regras_academicas' => ['label' => 'Regras de Aprovação', 'prefixes' => ['/admin/regras-academicas']],
            'resultados_finais' => ['label' => 'Resultados Finais / Fechamento', 'prefixes' => [
                '/admin/resultados-finais',
                '/admin/fechamento',
                '/admin/homologacoes',
                '/admin/documentos-periodo',
                '/admin/diagnostico-menu',
            ]],
            // Decisão 25: o aviso de risco tem permissão própria; padrão coordenação e direção.
            'alunos_em_risco' => ['label' => 'Ver alunos em risco', 'prefixes' => ['/admin/fechamento/risco']],
            'liberar_lancamento' => ['label' => 'Liberar lançamento depois do prazo', 'prefixes' => ['/admin/fechamento/prazos']],
            'salas' => ['label' => 'Salas / Ambientes', 'prefixes' => ['/admin/salas']],
            'turmas' => ['label' => 'Turmas', 'prefixes' => ['/admin/turmas']],

            'exercicios' => ['label' => 'Exercícios', 'prefixes' => ['/admin/exercises']],
            'jornadas_aluno' => ['label' => 'Jornada do Aluno', 'prefixes' => ['/admin/consulta-jornadas-aluno', '/admin/jornadas']],
            'provas_online' => ['label' => 'Lançamento de Notas', 'prefixes' => ['/admin/consulta-provas-aluno', '/admin/consulta-provas-professor', '/admin/provas', '/admin/provas-professor', '/admin/blocos-modelo', '/admin/eventos-avaliativos', '/admin/leitor-gabarito']],
            'assistente' => ['label' => 'Assistente', 'prefixes' => ['/admin/assistente', '/admin/assistente-provas', '/admin/consulta-assistente', '/admin/doc-sistema']],
            'redacao_professor' => ['label' => 'Jornada da Redação', 'prefixes' => ['/admin/redacao-professor']],
            'inclusao' => ['label' => 'EducaInclui (Acessibilidade)', 'prefixes' => ['/admin/inclusao']],
            'listagem_avaliacoes' => ['label' => 'Listagem', 'prefixes' => ['/admin/students/exercicio-ia']],
            'relatorio_avaliacoes' => ['label' => 'Relatório', 'prefixes' => ['/admin/reports']],

            'denuncias_forum' => ['label' => 'Denúncias Fórum', 'prefixes' => ['/forum/moderation']],
            'forum' => ['label' => 'Fórum', 'prefixes' => ['/forum']],
            'mural_recados' => ['label' => 'Mural de Recados', 'prefixes' => ['/admin/mural-recados']],
            'educaclub' => ['label' => 'EducaClub', 'prefixes' => ['/admin/educaclub']],
            'reunioes' => ['label' => 'Reuniões', 'prefixes' => ['/admin/reunioes']],
            'comunicacao_escolar' => ['label' => 'Comunicação Escolar', 'prefixes' => ['/admin/comunicacao-escolar']],
            'calendario_escolar' => ['label' => 'Avisos à família', 'prefixes' => ['/admin/calendario-escolar']],
            'notificacoes' => ['label' => 'Notificações', 'prefixes' => ['/admin/notifications']],
            'notificacoes_push' => ['label' => 'Notificações Push', 'prefixes' => ['/admin/push-notifications']],

            'configuracao_boletim' => ['label' => 'Avaliações e Modelo de Boletim', 'prefixes' => ['/admin/boletim', '/admin/boletim-configuracao', '/admin/boletins', '/admin/implantar-academico']],
            'vida_escolar' => ['label' => 'Vida Escolar (documentos e prontuário)', 'prefixes' => [
                '/admin/vida-escolar',
                '/admin/students/%id%/vida-escolar',
            ]],
            'grupos_regras_notas' => ['label' => 'Quadro de Notas', 'prefixes' => ['/admin/grupos-regras-notas', '/admin/quadros-notas']],
            'modo_manutencao' => ['label' => 'Modo Manutenção', 'prefixes' => ['/admin/maintenance']],
            'slider_dashboard' => ['label' => 'Slider Dashboard', 'prefixes' => ['/admin/settings']],
            'montagem_dashboard_aluno' => [
                'label' => 'Montagem Inicial (aluno)',
                'prefixes' => ['/admin/dev/aparencia/dashboard'],
            ],
            'montagem_menu_aluno' => [
                'label' => 'Montagem Menu (aluno)',
                'prefixes' => ['/admin/dev/aparencia/menu'],
            ],
            'montagem_menu_professor' => [
                'label' => 'Montagem Menu (professor)',
                'prefixes' => ['/admin/dev/aparencia/professor/navbar'],
            ],
            'avatares_alunos' => ['label' => 'Avatares dos Alunos', 'prefixes' => ['/admin/avatares-alunos']],
            'app_educa' => ['label' => 'App Educa', 'prefixes' => ['/admin/configuracoes/aplicativos']],
            'educaconnect_visualizar' => ['label' => 'EducaConnect — visualizar', 'prefixes' => ['/admin/educaconnect']],
            'educaconnect_configurar' => ['label' => 'EducaConnect — configurar', 'prefixes' => ['/admin/educaconnect/configuracao']],
            'educaconnect_assumir' => ['label' => 'EducaConnect — assumir', 'prefixes' => ['/admin/educaconnect/assumir']],
            'educaconnect_enviar' => ['label' => 'EducaConnect — enviar', 'prefixes' => ['/admin/educaconnect/enviar']],
            'educaconnect_transferir' => ['label' => 'EducaConnect — transferir', 'prefixes' => ['/admin/educaconnect/transferir']],
            'educaconnect_exportar' => ['label' => 'EducaConnect — exportar', 'prefixes' => ['/admin/educaconnect/exportar']],
            'educaconnect_aprovar' => ['label' => 'EducaConnect — aprovar', 'prefixes' => ['/admin/educaconnect/aprovar']],
            'educaconnect_custos' => ['label' => 'EducaConnect — custos', 'prefixes' => ['/admin/educaconnect/custos']],
            'dev_settings' => ['label' => 'Dev Settings (dev)', 'prefixes' => ['/admin/dev', '/admin/dev-settings']],
            'tickets_dev' => ['label' => 'Tickets (dev)', 'prefixes' => ['/admin/dev/tickets', '/admin/tickets']],

            'apostilas_ia' => ['label' => 'IA da Apostila', 'prefixes' => ['/admin/apostilas-ia']],
            'apostilas' => ['label' => 'Minha Apostila', 'prefixes' => ['/admin/apostilas']],
            'arquivos' => ['label' => 'Arquivos', 'prefixes' => ['/admin/arquivos']],
            'educa_site_publicar' => ['label' => 'Educa Site — Publicar', 'prefixes' => ['/admin/educa-site/publicar', '/admin/educa-site/previa', '/admin/educa-site/publicacoes']],
            'educa_site_midia' => ['label' => 'Educa Site — Mídia', 'prefixes' => ['/admin/educa-site/arquivos']],
            'educa_site' => ['label' => 'Educa Site', 'prefixes' => ['/admin/educa-site']],
            'expo_colag' => ['label' => 'Expo Colag', 'prefixes' => ['/admin/expo-colag']],
            'educahits_portal' => ['label' => 'EducaHits (portal)', 'prefixes' => ['/admin/educa-hits']],
            'minicursos' => ['label' => 'Minicursos', 'prefixes' => ['/admin/minicursos']],
            'planos_aula' => ['label' => 'Planos de Aula', 'prefixes' => ['/admin/planos-aula']],
            'ava' => ['label' => 'AVA / EAD', 'prefixes' => ['/admin/ava']],

            // Cobre o hub e o módulo novo em /admin/finance/* (planos, contratos, DRE…).
            'financeiro_dashboard' => ['label' => 'Financeiro Escolar', 'prefixes' => [
                '/admin/financeiro-escolar',
                '/admin/finance',
                '/admin/financeiro',
            ]],
            'educamail_configurar' => ['label' => 'EducaMail — configurar envio', 'prefixes' => ['/admin/educamail']],
            'educamail_consultar' => ['label' => 'EducaMail — histórico e auditoria', 'prefixes' => ['/admin/educamail/historico', '/admin/educamail/auditoria']],
            'educamail_supressoes' => ['label' => 'EducaMail — supressões e consentimentos', 'prefixes' => ['/admin/educamail/supressoes']],
            'educamail_modelos' => ['label' => 'EducaMail — modelos', 'prefixes' => ['/admin/educamail/modelos']],
            'educamail_campanhas' => ['label' => 'EducaMail — campanhas', 'prefixes' => ['/admin/educamail/campanhas']],
            'educamail_aprovar' => ['label' => 'EducaMail — aprovar campanhas', 'prefixes' => ['/admin/educamail/aprovacoes']],
            'educamail_reprocessar' => ['label' => 'EducaMail — reprocessar/cancelar envio', 'prefixes' => ['/admin/educamail/fila']],
            'educamail_exportar' => ['label' => 'EducaMail — exportar histórico', 'prefixes' => ['/admin/educamail/exportar']],
            'bancario_logs' => ['label' => 'Bancário — Logs', 'prefixes' => ['/admin/finance/bancario/logs']],
            'bancario_perfis' => ['label' => 'Bancário — Perfis de cobrança', 'prefixes' => ['/admin/finance/bancario/perfis']],
            'bancario_rotas' => ['label' => 'Bancário — Rotas de recebimento', 'prefixes' => ['/admin/finance/bancario/rotas']],
            'bancario_teste' => ['label' => 'Bancário — Testar conexão', 'prefixes' => ['/admin/finance/bancario/testar']],
            'bancario_ativacao' => ['label' => 'Bancário — Ativar integração', 'prefixes' => [
                '/admin/finance/bancario/ativar',
                '/admin/finance/bancario/suspender',
            ]],
            'bancario_credenciais' => ['label' => 'Bancário — Credenciais', 'prefixes' => [
                '/admin/finance/bancario/salvar',
                '/admin/finance/bancario/nova',
                '/admin/finance/bancario/vincular-unidade',
            ]],
            'bancario_cobrancas' => ['label' => 'Bancário — Cobranças', 'prefixes' => [
                '/admin/finance/bancario/sandbox',
            ]],
            'bancario_conciliacao' => ['label' => 'Bancário — Conciliação', 'prefixes' => []],
            'bancario_devolucoes' => ['label' => 'Bancário — Devoluções', 'prefixes' => []],
            'bancario_webhooks' => ['label' => 'Bancário — Webhooks', 'prefixes' => []],
            'bancario' => ['label' => 'Integração bancária', 'prefixes' => ['/admin/finance/bancario']],
            'cnab_configurar' => ['label' => 'CNAB — Configurar carteira', 'prefixes' => [
                '/admin/finance/cnab/carteiras',
            ]],
            'cnab_remessa' => ['label' => 'CNAB — Remessas', 'prefixes' => ['/admin/finance/cnab/remessas']],
            'cnab_retorno' => ['label' => 'CNAB — Retornos', 'prefixes' => ['/admin/finance/cnab/retornos']],
            'cnab_inconsistencias' => ['label' => 'CNAB — Inconsistências', 'prefixes' => ['/admin/finance/cnab/inconsistencias']],
            'cnab_homologar' => ['label' => 'CNAB — Homologação', 'prefixes' => ['/admin/finance/cnab/homologacao']],
            'cnab' => ['label' => 'Remessa e Retorno (CNAB)', 'prefixes' => ['/admin/finance/cnab']],
            'financeiro_relatorio_pagantes' => ['label' => 'Relatório Pagantes', 'prefixes' => ['/admin/financeiro/relatorio-pagantes']],
            'educashop' => ['label' => 'EducaShop', 'prefixes' => ['/admin/educashop']],
            'educa_fiscal_consultar' => ['label' => 'Educa Fiscal — Consultar', 'prefixes' => ['/admin/educa-fiscal']],
            'educa_fiscal_configurar' => ['label' => 'Educa Fiscal — Configurar', 'prefixes' => ['/admin/educa-fiscal/configurar']],
            'educa_fiscal_emitir' => ['label' => 'Educa Fiscal — Emitir', 'prefixes' => ['/admin/educa-fiscal/emitir']],
            'educa_fiscal_cancelar' => ['label' => 'Educa Fiscal — Cancelar', 'prefixes' => ['/admin/educa-fiscal/cancelar']],
            'educa_fiscal_exportar' => ['label' => 'Educa Fiscal — Exportar', 'prefixes' => ['/admin/educa-fiscal/exportar']],
            'educa_fiscal_dados_pessoais' => ['label' => 'Educa Fiscal — Dados pessoais', 'prefixes' => ['/admin/educa-fiscal/dados-pessoais']],

            'faltas' => ['label' => 'Faltas', 'prefixes' => ['/admin/faltas', '/admin/faltas/lancar', '/admin/frequencia']],
            'presenca' => ['label' => 'Gestão de Presença', 'prefixes' => ['/admin/presenca', '/admin/frequencia']],
            'carteirinha' => ['label' => 'Carteirinha', 'prefixes' => ['/admin/carteirinha']],
            'diario_classe' => ['label' => 'Diário de Classe', 'prefixes' => ['/admin/diario']],
            'conformidade' => ['label' => 'Painel de Conformidade', 'prefixes' => ['/admin/conformidade']],
            'calendario_letivo' => ['label' => 'Calendário Letivo', 'prefixes' => ['/admin/calendario-letivo']],
            'bncc' => ['label' => 'BNCC e Plano de Curso', 'prefixes' => ['/admin/bncc', '/admin/plano-curso']],
            'documentos_institucionais' => ['label' => 'Documentos Institucionais', 'prefixes' => ['/admin/documentos-institucionais']],
            'modelos_documentos' => ['label' => 'Layout de Documentos', 'prefixes' => ['/admin/modelos-documentos']],
            'documentos_professor' => ['label' => 'Documentos do Professor', 'prefixes' => ['/admin/teachers-documentos']],
            'saude_academica' => ['label' => 'Saúde Acadêmica', 'prefixes' => ['/admin/saude-academica']],
            'grade_horaria' => ['label' => 'Grade Horária', 'prefixes' => ['/admin/grade-horaria']],
            'materias' => ['label' => 'Componentes Curriculares', 'prefixes' => ['/admin/componentes-curriculares']],
            'unidades' => ['label' => 'Unidades da Escola', 'prefixes' => ['/admin/unidades']],
            'almoxarifado' => ['label' => 'Almoxarifado', 'prefixes' => ['/admin/almoxarifado']],
            'patrimonio' => ['label' => 'Patrimônio', 'prefixes' => ['/admin/patrimonio']],
            'biblioteca_acervo' => ['label' => 'Biblioteca — Acervo', 'prefixes' => ['/admin/biblioteca/acervo']],
            'biblioteca_exemplares' => ['label' => 'Biblioteca — Exemplares', 'prefixes' => ['/admin/biblioteca/exemplares']],
            'biblioteca_circulacao' => ['label' => 'Biblioteca — Circulação', 'prefixes' => ['/admin/biblioteca/emprestimos', '/admin/biblioteca/devolucoes']],
            'biblioteca_reservas' => ['label' => 'Biblioteca — Reservas', 'prefixes' => ['/admin/biblioteca/reservas']],
            'biblioteca_pendencias' => ['label' => 'Biblioteca — Pendências', 'prefixes' => ['/admin/biblioteca/pendencias']],
            'biblioteca_inventario' => ['label' => 'Biblioteca — Inventário', 'prefixes' => ['/admin/biblioteca/inventario']],
            'biblioteca_relatorios' => ['label' => 'Biblioteca — Relatórios', 'prefixes' => ['/admin/biblioteca/relatorios']],
            'biblioteca_configuracoes' => ['label' => 'Biblioteca — Configurações', 'prefixes' => ['/admin/biblioteca/configuracoes']],
            'biblioteca' => ['label' => 'Biblioteca', 'prefixes' => ['/admin/biblioteca']],
            'ocorrencias' => ['label' => 'Ocorrências', 'prefixes' => ['/admin/ocorrencias']],
            'conselho_classe' => ['label' => 'Conselho de Classe', 'prefixes' => ['/admin/conselhos']],
            'educasync' => ['label' => 'EducaSync', 'prefixes' => ['/admin/educasync']],
            'pacotes_creditos' => ['label' => 'Pacotes de Créditos', 'prefixes' => ['/admin/creditos/pacotes']],

            'alertas_sensiveis' => ['label' => 'Alertas Sensíveis', 'prefixes' => ['/admin/monitoramento/alertas-sensiveis', '/admin/monitoramento/alertas']],
            'alunos_online' => ['label' => 'Alunos Online', 'prefixes' => ['/admin/alunos-online', '/admin/api/alunos-online']],
            'reconhecimento_facial' => ['label' => 'Reconhecimento Facial', 'prefixes' => ['/admin/reconhecimento-facial']],

            'relatorios_gerais' => ['label' => 'Gerais', 'prefixes' => ['/admin/reports', '/admin/relatorios']],
            'censo_escolar' => ['label' => 'Censo Escolar', 'prefixes' => ['/admin/censo']],

            'configuracao_prompt' => ['label' => 'Configuração de Prompt', 'prefixes' => ['/admin/dev/prompts-redacao']],
            'tentativas_login' => ['label' => 'Tentativas de login', 'prefixes' => ['/admin/tentativas-login', '/admin/dev/logins']],

            'administradores' => ['label' => 'Administradores', 'prefixes' => ['/admin/usuarios', '/admin/permissoes-perfis']],
            'professores' => ['label' => 'Professores', 'prefixes' => ['/admin/teachers']],
            'transferencia' => ['label' => 'Movimentação de alunos', 'prefixes' => [
                '/admin/students/transfer',
                '/admin/students/remanejamento',
                '/admin/students/transferencia-escolar',
            ]],
            'lista_chamada' => ['label' => 'Lista de Chamada', 'prefixes' => [
                '/admin/turmas/%id%/lista-chamada',
            ]],

            'acao_rapida_editar_aluno' => ['label' => 'Ação Rápida: \Editar Aluno', 'prefixes' => ['/admin/students/%id%/edit']],
            'acao_rapida_acessar_aluno' => ['label' => 'Ação Rápida: \Acessar como Aluno', 'prefixes' => ['/admin/students/%id%/acessar-como']],
            'acao_rapida_acessar_pai' => ['label' => 'Ação Rápida: \Acessar como Pai', 'prefixes' => ['/admin/students/%id%/acessar-como-pai']],
            'acao_rapida_ativar_desativar' => ['label' => 'Ação Rápida: \Ativar/Desativar Aluno', 'prefixes' => [
                '/admin/students/%id%/toggle-status',
                '/admin/students/%id%/inactivate',
                '/admin/students/%id%/activate',
            ]],
            'acao_rapida_resetar_senha' => ['label' => 'Ação Rápida: \Resetar Senha', 'prefixes' => ['/admin/students/%id%/password']],
            'acao_rapida_cadastrar_responsavel' => ['label' => 'Ação Rápida: \Cadastrar Responsável', 'prefixes' => ['/admin/students/cadastrar-pai']],
            'acao_rapida_analise_tudinha' => ['label' => 'Ação Rápida: Análise da Tudinha', 'prefixes' => ['/admin/students/%id%/analise-tudinha']],
            'acao_rapida_excluir_aluno' => ['label' => 'Ação Rápida: \Excluir Aluno', 'prefixes' => [
                '/admin/students/%id%/excluir',
            ]],

            'responsaveis_vinculados' => ['label' => 'Responsáveis Vinculados', 'prefixes' => ['/admin/students/responsavel/atualizar', '/admin/students/cadastrar-pai']],
            'matriculas_aluno' => ['label' => 'Matrículas do Aluno', 'prefixes' => ['/admin/students/%id%/matricula', '/admin/students/%id%/matricula-sincronizar-cadastro', '/admin/students/%id%/matricula/%matricula_id%/encerrar', '/admin/turmas/%id%/vincular-aluno']],
            'processos_matricula' => ['label' => 'Processos de Matrícula', 'prefixes' => ['/admin/enrollment', '/admin/matricula', '/admin/configuracao/matricula', '/admin/configuracao/assinatura-digital']],
            'declaracoes_aluno' => ['label' => 'Documentação e Autorização do Aluno', 'prefixes' => [
                '/admin/students/%id%/declaracoes',
                '/admin/students/%id%/historico-escolar',
                '/admin/paineis/documentos',
                '/admin/documentos-familia',
            ]],
            'documentos_aluno' => ['label' => 'Documentos / Checklist do Aluno', 'prefixes' => ['/admin/students/%id%/documentos']],

            'tab_relatorio' => ['label' => 'Aba Relatório', 'prefixes' => []],
            'tab_exercicios_bd' => ['label' => 'Aba Exercícios BD', 'prefixes' => []],
            'tab_exercicios_ia' => ['label' => 'Aba Exercícios IA', 'prefixes' => []],
            'tab_redacao' => ['label' => 'Aba Redação', 'prefixes' => []],
            'tab_ocorrencias' => ['label' => 'Aba Ocorrências', 'prefixes' => []],
            'tab_jornadas' => ['label' => 'Aba Jornadas', 'prefixes' => []],
            'tab_provas' => ['label' => 'Aba Provas', 'prefixes' => []],
            'tab_notas' => ['label' => 'Aba Notas', 'prefixes' => []],
            'tab_boletim' => ['label' => 'Aba Boletim', 'prefixes' => []],
            'tab_acessos' => ['label' => 'Aba Acessos', 'prefixes' => []],
        ], \App\Core\PadraoEduca::ativo());
    }

    /**
     * @return array<string, array{label: string, items: list<string>}>
     */
    public static function permissionSections(): array
    {
        return self::semPermissoesDoPadraoEduca([
            'dashboard' => ['label' => 'Dashboard', 'items' => ['dashboard', 'assistente']],
            'rotina_academica' => ['label' => 'Rotina Acadêmica', 'items' => [
                'alunos', 'ano_letivo', 'calendario_letivo', 'materias',
                'curso', 'grade_horaria', 'educasync', 'matriz_curricular', 'professores',
                'salas', 'series', 'turmas',
            ]],
            'avaliacoes' => ['label' => 'Avaliações e Lançamentos', 'items' => [
                'provas_online', 'exercicios', 'listagem_avaliacoes', 'relatorio_avaliacoes',
            ]],
            'fechamento' => ['label' => 'Fechamento', 'items' => [
                'configuracao_boletim', 'grupos_regras_notas', 'regras_academicas',
                'resultados_finais', 'alunos_em_risco', 'liberar_lancamento', 'conselho_classe', 'vida_escolar',
            ]],
            'educaconnect' => ['label' => 'EducaConnect', 'items' => [
                'educaconnect_visualizar', 'educaconnect_configurar', 'educaconnect_assumir', 'educaconnect_enviar',
                'educaconnect_transferir', 'educaconnect_exportar', 'educaconnect_aprovar', 'educaconnect_custos',
            ]],
            'educamail' => ['label' => 'EducaMail (e-mail)', 'items' => [
                'educamail_configurar', 'educamail_consultar', 'educamail_supressoes', 'educamail_modelos',
                'educamail_campanhas', 'educamail_aprovar', 'educamail_reprocessar', 'educamail_exportar',
            ]],
            'comunicacao' => ['label' => 'Comunicação', 'items' => [
                'comunicacao_escolar', 'calendario_escolar', 'forum', 'denuncias_forum', 'mural_recados', 'educaclub', 'reunioes',
                'notificacoes', 'notificacoes_push',
            ]],
            'conteudo' => ['label' => 'Conteúdo', 'items' => ['arquivos', 'educahits_portal', 'apostilas_ia', 'apostilas', 'expo_colag']],
            'financeiro' => ['label' => 'Financeiro', 'items' => [
                'financeiro_dashboard', 'financeiro_relatorio_pagantes',
                'bancario', 'bancario_credenciais', 'bancario_teste', 'bancario_ativacao',
                'bancario_rotas', 'bancario_perfis', 'bancario_logs',
                'bancario_cobrancas', 'bancario_conciliacao', 'bancario_devolucoes', 'bancario_webhooks',
                'cnab', 'cnab_configurar', 'cnab_remessa', 'cnab_retorno', 'cnab_inconsistencias', 'cnab_homologar',
            ]],
            'educashop_grupo' => ['label' => 'EducaShop', 'items' => ['educashop']],
            'educa_fiscal' => ['label' => 'Educa Fiscal', 'items' => [
                'educa_fiscal_consultar', 'educa_fiscal_configurar', 'educa_fiscal_emitir', 'educa_fiscal_cancelar',
                'educa_fiscal_exportar', 'educa_fiscal_dados_pessoais',
            ]],
            'secretaria' => ['label' => 'Secretaria', 'items' => [
                'censo_escolar', 'diario_classe', 'faltas', 'presenca', 'carteirinha',
                'documentos_institucionais', 'modelos_documentos', 'documentos_professor',
                'processos_matricula', 'transferencia', 'ocorrencias', 'almoxarifado', 'patrimonio',
                'biblioteca', 'biblioteca_acervo', 'biblioteca_exemplares', 'biblioteca_circulacao', 'biblioteca_reservas', 'biblioteca_pendencias', 'biblioteca_inventario', 'biblioteca_relatorios', 'biblioteca_configuracoes',
                'pacotes_creditos',
            ]],
            'paineis' => ['label' => 'Painéis', 'items' => [
                'relatorios_gerais', 'conformidade', 'saude_academica',
            ]],
            'monitoramento' => ['label' => 'Monitoramento', 'items' => ['alertas_sensiveis', 'alunos_online', 'tentativas_login', 'reconhecimento_facial']],
            'pedagogico' => ['label' => 'Pedagógico', 'items' => [
                'planos_aula', 'ava', 'bncc', 'minicursos',
                'inclusao', 'redacao_professor', 'jornadas_aluno',
            ]],
            'sistema' => ['label' => 'Sistema', 'items' => ['avatares_alunos', 'configuracao_prompt', 'tickets_dev']],
            'usuarios' => ['label' => 'Usuários', 'items' => ['administradores', 'lista_chamada']],
            'configuracoes' => ['label' => 'Z-Configuração', 'items' => [
                'dev_settings', 'unidades', 'modo_manutencao', 'slider_dashboard',
                'educa_site', 'educa_site_midia', 'educa_site_publicar',
            ]],
            'acoes_rapidas_aluno' => ['label' => 'Aluno • Ações Rápidas', 'items' => ['acao_rapida_editar_aluno', 'acao_rapida_acessar_aluno', 'acao_rapida_acessar_pai', 'acao_rapida_ativar_desativar', 'acao_rapida_resetar_senha', 'acao_rapida_cadastrar_responsavel', 'acao_rapida_analise_tudinha', 'acao_rapida_excluir_aluno']],
            'aluno_complementares' => ['label' => 'Aluno • Responsáveis e Matrículas', 'items' => ['responsaveis_vinculados', 'matriculas_aluno', 'declaracoes_aluno', 'documentos_aluno']],
            'aluno_tabs' => ['label' => 'Aluno • Abas Internas', 'items' => ['tab_relatorio', 'tab_exercicios_bd', 'tab_exercicios_ia', 'tab_redacao', 'tab_ocorrencias', 'tab_jornadas', 'tab_provas', 'tab_notas', 'tab_boletim', 'tab_acessos']],
        ], \App\Core\PadraoEduca::ativo());
    }

    /**
     * @return array<string, string>
     */
    public static function actionLabels(): array
    {
        return [
            'visualizar' => 'Visualizar',
            'cadastrar' => 'Cadastrar',
            'alterar' => 'Alterar',
            'excluir' => 'Excluir',
        ];
    }

    /**
     * @return array<string, array<string, bool>>
     */
    public static function defaultPermissionsByProfile(string $perfil): array
    {
        $all = self::allowAll();

        switch ($perfil) {
            case 'dev':
                return $all;
            case 'diretor':
                return self::denyModules($all, ['dev_settings', 'tickets_dev', 'configuracao_prompt']);
            case 'coordenador':
                return self::onlyModules($all, [
                    'dashboard', 'alunos', 'assistente', 'ano_letivo', 'curso', 'series', 'matriz_curricular', 'regras_academicas', 'resultados_finais', 'alunos_em_risco', 'liberar_lancamento', 'vida_escolar', 'salas', 'turmas',
                    'exercicios', 'jornadas_aluno', 'provas_online', 'redacao_professor', 'inclusao', 'listagem_avaliacoes', 'relatorio_avaliacoes',
                    'denuncias_forum', 'forum', 'mural_recados', 'educaclub', 'reunioes', 'comunicacao_escolar', 'calendario_escolar', 'notificacoes', 'notificacoes_push',
                    'configuracao_boletim', 'grupos_regras_notas', 'avatares_alunos',
                    'apostilas_ia', 'apostilas', 'arquivos', 'expo_colag', 'educa_site', 'educa_site_midia', 'educa_site_publicar', 'minicursos', 'planos_aula', 'ava',
                    'faltas', 'presenca', 'carteirinha', 'diario_classe', 'conformidade', 'calendario_letivo', 'bncc', 'documentos_institucionais', 'modelos_documentos', 'documentos_professor', 'saude_academica', 'grade_horaria', 'educasync', 'materias', 'almoxarifado', 'patrimonio', 'biblioteca', 'biblioteca_acervo', 'biblioteca_exemplares', 'biblioteca_circulacao', 'biblioteca_reservas', 'biblioteca_pendencias', 'biblioteca_inventario', 'biblioteca_relatorios', 'biblioteca_configuracoes', 'ocorrencias', 'conselho_classe', 'censo_escolar', 'pacotes_creditos',
                    'alertas_sensiveis', 'alunos_online', 'reconhecimento_facial',
                    'relatorios_gerais',
                    'administradores', 'professores', 'transferencia', 'lista_chamada',
                    'acao_rapida_editar_aluno', 'acao_rapida_acessar_aluno', 'acao_rapida_acessar_pai', 'acao_rapida_ativar_desativar',
                    'acao_rapida_resetar_senha', 'acao_rapida_cadastrar_responsavel', 'acao_rapida_analise_tudinha', 'acao_rapida_excluir_aluno',
                    'responsaveis_vinculados', 'matriculas_aluno', 'processos_matricula', 'declaracoes_aluno', 'documentos_aluno',
                    'tab_relatorio', 'tab_exercicios_bd', 'tab_exercicios_ia', 'tab_redacao', 'tab_ocorrencias', 'tab_jornadas', 'tab_provas', 'tab_notas', 'tab_boletim', 'tab_acessos'
                ]);
            case 'aee':
                // Atendimento Educacional Especializado: foco no EducaInclui (vê laudo),
                // com acesso de leitura ao aluno e aos resultados das avaliações.
                return self::onlyModules($all, [
                    'dashboard', 'alunos', 'inclusao', 'provas_online',
                    'relatorio_avaliacoes', 'tab_relatorio', 'tab_provas', 'tab_notas',
                ]);
            case 'financeiro':
                return self::onlyModules($all, [
                    'dashboard', 'financeiro_dashboard', 'financeiro_relatorio_pagantes', 'educashop', 'pacotes_creditos', 'tab_relatorio',
                    'bancario', 'bancario_credenciais', 'bancario_teste', 'bancario_ativacao',
                    'bancario_rotas', 'bancario_perfis', 'bancario_logs',
                    'bancario_cobrancas', 'bancario_conciliacao', 'bancario_devolucoes', 'bancario_webhooks',
                    'cnab', 'cnab_configurar', 'cnab_remessa', 'cnab_retorno', 'cnab_inconsistencias', 'cnab_homologar',
                ]);
            case 'secretaria':
                return self::onlyModules($all, [
                    'dashboard', 'alunos', 'ano_letivo', 'curso', 'series', 'matriz_curricular', 'regras_academicas', 'resultados_finais', 'vida_escolar', 'salas', 'turmas',
                    'exercicios', 'jornadas_aluno', 'provas_online', 'redacao_professor',
                    'configuracao_boletim', 'grupos_regras_notas', 'relatorios_gerais',
                    'faltas', 'presenca', 'carteirinha', 'diario_classe', 'conformidade', 'calendario_letivo', 'bncc', 'documentos_institucionais', 'modelos_documentos', 'documentos_professor', 'saude_academica', 'grade_horaria', 'educasync', 'materias', 'almoxarifado', 'patrimonio', 'biblioteca', 'biblioteca_acervo', 'biblioteca_exemplares', 'biblioteca_circulacao', 'biblioteca_reservas', 'biblioteca_pendencias', 'biblioteca_inventario', 'biblioteca_relatorios', 'biblioteca_configuracoes', 'ocorrencias', 'conselho_classe', 'censo_escolar', 'reunioes',
                    'professores', 'transferencia', 'lista_chamada', 'reconhecimento_facial',
                    'acao_rapida_ativar_desativar',
                    'responsaveis_vinculados', 'matriculas_aluno', 'processos_matricula', 'declaracoes_aluno', 'documentos_aluno',
                    'tab_relatorio', 'tab_ocorrencias', 'tab_jornadas', 'tab_provas', 'tab_notas', 'tab_boletim', 'tab_acessos'
                ]);
            default:
                return [];
        }
    }

    /**
     * @return array<string, array<string, bool>>
     */
    public static function sanitizePermissions($raw): array
    {
        $catalog = self::moduleCatalog();
        $actions = array_keys(self::actionLabels());
        $sanitized = [];
        if (!is_array($raw)) {
            return $sanitized;
        }

        foreach ($catalog as $moduleKey => $_moduleDef) {
            $row = $raw[$moduleKey] ?? null;
            if (!is_array($row)) {
                continue;
            }
            $sanitized[$moduleKey] = [];
            foreach ($actions as $action) {
                $sanitized[$moduleKey][$action] = !empty($row[$action]);
            }
        }

        return $sanitized;
    }

    /**
     * Chave nova no catálogo ainda não gravada no JSON do perfil usa o padrão daquele perfil.
     * O que já foi salvo (ligado ou desligado) permanece.
     *
     * @param array<string, array<string, bool>> $sanitized
     * @param array<string, mixed> $raw
     * @return array<string, array<string, bool>>
     */
    public static function completarAusentes(array $sanitized, array $raw, string $perfil): array
    {
        $base = self::defaultPermissionsByProfile($perfil);
        foreach (self::moduleCatalog() as $moduleKey => $_moduleDef) {
            if (isset($raw[$moduleKey]) && is_array($raw[$moduleKey])) {
                continue;
            }
            if (isset($base[$moduleKey])) {
                $sanitized[$moduleKey] = $base[$moduleKey];
            }
        }

        $herdaFinanceiro = $sanitized['financeiro_dashboard'] ?? null;
        if (is_array($herdaFinanceiro)) {
            foreach (self::chavesBancario() as $chaveBancaria) {
                if (isset($raw[$chaveBancaria]) && is_array($raw[$chaveBancaria])) {
                    continue;
                }
                $sanitized[$chaveBancaria] = [
                    'visualizar' => !empty($herdaFinanceiro['visualizar']),
                    'cadastrar' => !empty($herdaFinanceiro['cadastrar']),
                    'alterar' => !empty($herdaFinanceiro['alterar']),
                    'excluir' => !empty($herdaFinanceiro['excluir']),
                ];
            }
        }

        if (!isset($raw['carteirinha']) || !is_array($raw['carteirinha'])) {
            foreach (['censo_escolar', 'declaracoes_aluno', 'transferencia'] as $chave) {
                if (empty($sanitized[$chave]['visualizar'])) {
                    continue;
                }
                $sanitized['carteirinha'] = [
                    'visualizar' => true,
                    'cadastrar' => true,
                    'alterar' => true,
                    'excluir' => true,
                ];
                break;
            }
        }

        return $sanitized;
    }

    /**
     * Rotas de sessão que não são um módulo da matriz.
     * Qualquer outro caminho sem module_key é recusado para quem tem permissão customizada.
     *
     * @return list<string>
     */
    public static function rotasExcecaoSemModulo(): array
    {
        return [
            '/logout',
            '/admin/ai-job',
            '/admin/boletim-26-colag',
            // Sino pessoal (qualquer perfil admin lê as próprias notificações)
            '/notifications',
        ];
    }

    public static function rotaExcecaoSemModulo(string $path): bool
    {
        $path = rtrim($path, '/') ?: '/';
        foreach (self::rotasExcecaoSemModulo() as $excecao) {
            if ($path === $excecao || str_starts_with($path, $excecao . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{module_key:?string, action_key:?string}
     */
    public static function resolveModuleAndAction(string $requestUri, string $method): array
    {
        $path = parse_url($requestUri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = '/';
        }

        if ($path === '/admin/eventos-avaliativos/boletim' || str_starts_with($path, '/admin/eventos-avaliativos/boletim/')) {
            $acao = self::resolveAction($path, $method);
            if ($acao === 'cadastrar') {
                $acao = 'alterar';
            }
            return [
                'module_key' => 'configuracao_boletim',
                'action_key' => $acao,
            ];
        }

        // Prefixo mais longo vence (ex.: /admin/financeiro/relatorio-pagantes
        // não cai no genérico /admin/financeiro).
        $moduleKey = null;
        $melhorTamanho = -1;
        foreach (self::moduleCatalog() as $key => $def) {
            foreach ($def['prefixes'] as $prefix) {
                if ($prefix === '' || str_contains($prefix, '%')) {
                    continue;
                }
                if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                    $tamanho = strlen($prefix);
                    if ($tamanho > $melhorTamanho) {
                        $melhorTamanho = $tamanho;
                        $moduleKey = $key;
                    }
                }
            }
        }

        return ['module_key' => $moduleKey, 'action_key' => self::resolveAction($path, $method)];
    }

    public static function can(array $permissions, string $moduleKey, string $actionKey = 'visualizar'): bool
    {
        return !empty($permissions[$moduleKey][$actionKey]);
    }

    private static function resolveAction(string $path, string $method): string
    {
        $m = strtoupper(trim($method));
        if ($m === 'GET' || $m === 'HEAD' || $m === 'OPTIONS') {
            return 'visualizar';
        }

        // Endpoints MCP / tools JSON / assistente de consulta são leitura (POST com CSRF).
        // Endpoints MCP / assistente (POST com CSRF) são consulta/chat, não alteração de cadastro.
        if (preg_match('#/mcp(/|$)#i', $path)
            || preg_match('#/(assistente|assistente-provas)(/|$)#i', $path)
            || preg_match('#/consulta-(provas|jornadas)-aluno#i', $path)
            || preg_match('#/consulta-provas-professor#i', $path)
            || preg_match('#/consulta-assistente#i', $path)
            || preg_match('#/doc-sistema#i', $path)) {
            return 'visualizar';
        }

        if (preg_match('#/(delete|destroy|remove|excluir)(/|$)#i', $path)) {
            return 'excluir';
        }
        if (preg_match('#/(edit|update|editar|atualizar|senha|avatar|toggle|inactivate|encerrar|sincronizar)(/|$)#i', $path)) {
            return 'alterar';
        }
        if (preg_match('#/(create|store|new|novo|criar|salvar|cadastrar)(/|$)#i', $path)) {
            return 'cadastrar';
        }
        if ($m === 'POST' && preg_match('#^/admin/(quadros-notas|grupos-regras-notas|eventos-avaliativos)$#', $path)) {
            return 'cadastrar';
        }

        return 'alterar';
    }

    /**
     * @return array<string, array<string, bool>>
     */
    public static function effectivePermissionsForUser(Database $db, array $user): array
    {
        $perfil = (string) ($user['perfil_admin'] ?? '');
        $base = self::defaultPermissionsByProfile($perfil);

        $userId = (int) ($user['id'] ?? 0);
        if ($userId <= 0) {
            return self::aplicarRestricaoZConfiguracao($perfil, $base);
        }

        try {
            if (self::adminPerfisPermissaoTableExists($db)) {
                $row = $db->fetch(
                    'SELECT u.permissoes_admin_json, p.permissoes_json AS perfil_permissoes_json
                     FROM usuarios u
                     LEFT JOIN admin_perfis_permissao p ON p.id = u.perfil_permissao_id AND p.ativo = 1
                     WHERE u.id = ? LIMIT 1',
                    [$userId]
                );
            } else {
                $row = $db->fetch(
                    'SELECT u.permissoes_admin_json, NULL AS perfil_permissoes_json
                     FROM usuarios u
                     WHERE u.id = ? LIMIT 1',
                    [$userId]
                );
            }
        } catch (\Throwable $e) {
            return self::aplicarRestricaoZConfiguracao($perfil, $base);
        }

        $raw = trim((string) ($row['permissoes_admin_json'] ?? ''));
        if ($raw === '') {
            $raw = trim((string) ($row['perfil_permissoes_json'] ?? ''));
        }
        if ($raw === '') {
            return self::aplicarRestricaoZConfiguracao($perfil, $base);
        }

        $decoded = json_decode($raw, true);
        $sanitized = self::sanitizePermissions(is_array($decoded) ? $decoded : []);
        if ($sanitized !== []) {
            $sanitized = self::completarAusentes($sanitized, is_array($decoded) ? $decoded : [], $perfil);
        }
        $efetivas = $sanitized === [] ? $base : $sanitized;

        return self::aplicarRestricaoZConfiguracao($perfil, $efetivas);
    }

    /** @return list<string> */
    public static function chavesBancario(): array
    {
        return [
            'bancario',
            'bancario_credenciais',
            'bancario_teste',
            'bancario_ativacao',
            'bancario_rotas',
            'bancario_perfis',
            'bancario_logs',
            'bancario_cobrancas',
            'bancario_conciliacao',
            'bancario_devolucoes',
            'bancario_webhooks',
        ];
    }

    /** @return list<string> */
    public static function chavesCnab(): array
    {
        return [
            'cnab',
            'cnab_configurar',
            'cnab_remessa',
            'cnab_retorno',
            'cnab_inconsistencias',
            'cnab_homologar',
        ];
    }

    /**
     * Instituição, manutenção, slider, montagens do Layout do Sistema e Dev Settings: só direção e dev.
     *
     * @return list<string>
     */
    public static function chavesZConfiguracao(): array
    {
        return [
            'dev_settings',
            'unidades',
            'modo_manutencao',
            'slider_dashboard',
            'montagem_dashboard_aluno',
            'montagem_menu_aluno',
            'montagem_menu_professor',
            'educamail_configurar',
        ];
    }

    public static function perfilPodeAcessarZConfiguracao(string $perfil): bool
    {
        return in_array($perfil, ['dev', 'diretor'], true);
    }

    /**
     * @param array<string, array<string, bool>> $permissions
     */
    public static function usuarioPodeVerZConfiguracao(array $permissions): bool
    {
        foreach (self::chavesZConfiguracao() as $chave) {
            if (!empty($permissions[$chave]['visualizar'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * JSON de perfil salvo não pode reabrir Z-Configuração para coordenador/secretaria.
     *
     * @param array<string, array<string, bool>> $permissions
     * @return array<string, array<string, bool>>
     */
    public static function aplicarRestricaoZConfiguracao(string $perfil, array $permissions): array
    {
        if (self::perfilPodeAcessarZConfiguracao($perfil)) {
            return $permissions;
        }

        return self::denyModules($permissions, self::chavesZConfiguracao());
    }

    /**
     * @return array<string, array<string, bool>>
     */
    /** Permissões que só existem com o padrão Educa (decisões 24, 25 e 28 do Item 2). */
    public const PERMISSOES_DO_PADRAO_EDUCA = ['alunos_em_risco', 'liberar_lancamento'];

    /**
     * Escola sem o padrão Educa (escopo do Item 2): o catálogo e as seções como eram, sem as
     * permissões novas. Serve para o catálogo (chave => módulo) e para as seções (chave => items).
     *
     * @param array<string,mixed> $lista
     * @return array<string,mixed>
     */
    private static function semPermissoesDoPadraoEduca(array $lista, bool $padraoEduca): array
    {
        if ($padraoEduca) {
            return $lista;
        }
        foreach (self::PERMISSOES_DO_PADRAO_EDUCA as $chave) {
            unset($lista[$chave]);
        }
        foreach ($lista as $k => $item) {
            if (is_array($item) && isset($item['items']) && is_array($item['items'])) {
                $lista[$k]['items'] = array_values(array_diff($item['items'], self::PERMISSOES_DO_PADRAO_EDUCA));
            }
        }

        return $lista;
    }

    private static function allowAll(): array
    {
        $result = [];
        foreach (array_keys(self::moduleCatalog()) as $moduleKey) {
            $result[$moduleKey] = [
                'visualizar' => true,
                'cadastrar' => true,
                'alterar' => true,
                'excluir' => true,
            ];
        }

        return $result;
    }

    /**
     * @param array<string, array<string, bool>> $base
     * @param list<string> $keys
     * @return array<string, array<string, bool>>
     */
    private static function onlyModules(array $base, array $keys): array
    {
        $allowed = array_fill_keys($keys, true);
        foreach ($base as $module => $_actions) {
            if (!isset($allowed[$module])) {
                $base[$module] = [
                    'visualizar' => false,
                    'cadastrar' => false,
                    'alterar' => false,
                    'excluir' => false,
                ];
            }
        }

        return $base;
    }

    /**
     * @param array<string, array<string, bool>> $base
     * @param list<string> $keys
     * @return array<string, array<string, bool>>
     */
    private static function denyModules(array $base, array $keys): array
    {
        foreach ($keys as $module) {
            if (isset($base[$module])) {
                $base[$module] = [
                    'visualizar' => false,
                    'cadastrar' => false,
                    'alterar' => false,
                    'excluir' => false,
                ];
            }
        }

        return $base;
    }
}

if (!class_exists('AdminPermissionMatrix', false) && class_exists(__NAMESPACE__ . '\\AdminPermissionMatrix', false)) {
    class_alias(__NAMESPACE__ . '\\AdminPermissionMatrix', 'AdminPermissionMatrix');
}
