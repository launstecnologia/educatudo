<?php
// Painel admin master (multi-tenant): login e dashboard no banco master
$router->get('/master', 'Master/MasterAuthController@index');
$router->post('/master/setup', 'Master/MasterAuthController@setup');
$router->post('/master/login', 'Master/MasterAuthController@autenticar');
$router->get('/master/verificar', 'Master/MasterAuthController@verificar');
$router->post('/master/verificar', 'Master/MasterAuthController@confirmarCodigo');
$router->post('/master/verificar/reenviar', 'Master/MasterAuthController@reenviarCodigo');
$router->get('/master/verificar/cancelar', 'Master/MasterAuthController@cancelarVerificacao');
$router->get('/master/dashboard', 'Master/MasterAuthController@dashboard');
$router->get('/master/logout', 'Master/MasterAuthController@logout');
$router->get('/master/escolas', 'Master/MasterEscolasController@index');
$router->get('/master/escolas/criar', 'Master/MasterEscolasController@create');
$router->post('/master/escolas/salvar', 'Master/MasterEscolasController@store');
$router->get('/master/escolas/editar', 'Master/MasterEscolasController@edit');
$router->post('/master/escolas/atualizar', 'Master/MasterEscolasController@update');
$router->post('/master/escolas/manutencao', 'Master/MasterEscolasController@toggleManutencao');
$router->post('/master/escolas/clonar', 'Master/MasterEscolasController@clonar');
$router->post('/master/escolas/clonar-retry', 'Master/MasterEscolasController@clonarRetry');
$router->get('/master/escolas/clonar-jobs', 'Master/MasterEscolasController@clonarJobs');
$router->post('/master/escolas/verificar-dominio', 'Master/MasterEscolasController@verificarDominio');
$router->get('/master/escolas/verificar-dominios-cron', 'Master/MasterEscolasController@verificarDominiosCron');
$router->get('/master/migrations', 'Master/MasterMigrationsController@index');
$router->post('/master/migrations/executar-todas', 'Master/MasterMigrationsController@executarTodas');
$router->post('/master/migrations/executar-selecionadas-escolas', 'Master/MasterMigrationsController@executarSelecionadasEmEscolas');

$router->get('/master/migracao-dados', 'Master/PreviaSponteController@index');
$router->post('/master/migracao-dados', 'Master/PreviaSponteController@consultar');

// Performance Profiler (diagnóstico de queries/páginas lentas — só popula dado com APP_DEBUG=true)
$router->get('/master/performance', 'Master/MasterPerformanceController@index');
$router->post('/master/performance/toggle', 'Master/MasterPerformanceController@toggle');
$router->get('/master/performance/export', 'Master/MasterPerformanceController@export');

// Mapa de infraestrutura em tempo real (Cloudflare → VM → MySQL OCI / S3)
$router->get('/master/infraestrutura', 'Master/MasterInfraestruturaController@index');
$router->get('/master/infraestrutura/fluxo', 'Master/MasterInfraestruturaController@fluxo');
$router->get('/master/infraestrutura/dados', 'Master/MasterInfraestruturaController@dados');
$router->get('/master/infraestrutura/consultas', 'Master/MasterInfraestruturaController@consultas');
$router->get('/master/infraestrutura/trafego', 'Master/MasterInfraestruturaController@trafego');
$router->get('/master/infraestrutura/correcoes', 'Master/MasterInfraestruturaController@correcoes');
$router->get('/master/infraestrutura/bloqueios', 'Master/MasterInfraestruturaController@bloqueios');
$router->post('/master/infraestrutura/bloqueios', 'Master/MasterInfraestruturaController@bloquearIp');
$router->post('/master/infraestrutura/bloqueios/remover', 'Master/MasterInfraestruturaController@desbloquearIp');

// Wiki documentação (doc_sistema/)
$router->get('/master/documentacao', 'Master/MasterDocSistemaController@index');
$router->get('/master/documentacao/{pagina}', 'Master/MasterDocSistemaController@index');

$router->get('/master/precificacao', 'Master/MasterPrecificacaoController@index');
$router->post('/master/precificacao/salvar', 'Master/MasterPrecificacaoController@salvar');
$router->get('/master/creditos-catalogo/tabelas', 'Master/MasterCreditosCatalogoController@tabelasIndex');
$router->post('/master/creditos-catalogo/tabelas/criar', 'Master/MasterCreditosCatalogoController@tabelaCriar');
$router->get('/master/creditos-catalogo/tabelas/{id}/editar', 'Master/MasterCreditosCatalogoController@tabelaEditar');
$router->post('/master/creditos-catalogo/tabelas/{id}/salvar-itens', 'Master/MasterCreditosCatalogoController@tabelaSalvarItens');
$router->post('/master/creditos-catalogo/tabelas/{id}/toggle', 'Master/MasterCreditosCatalogoController@tabelaToggle');
$router->post('/master/creditos-catalogo/tabelas/{id}/padrao', 'Master/MasterCreditosCatalogoController@tabelaDefinirPadrao');
$router->get('/master/creditos-catalogo/pacotes', 'Master/MasterCreditosCatalogoController@pacotesIndex');
$router->get('/master/creditos-catalogo/pacotes/{id}/dados', 'Master/MasterCreditosCatalogoController@pacoteDados');
$router->post('/master/creditos-catalogo/pacotes/salvar', 'Master/MasterCreditosCatalogoController@pacoteSalvar');
$router->post('/master/creditos-catalogo/pacotes/toggle', 'Master/MasterCreditosCatalogoController@pacoteToggle');
$router->get('/master/creditos-catalogo/planos', 'Master/MasterCreditosCatalogoController@planosIndex');
$router->get('/master/creditos-catalogo/planos/{id}/dados', 'Master/MasterCreditosCatalogoController@planoDados');
$router->post('/master/creditos-catalogo/planos/salvar', 'Master/MasterCreditosCatalogoController@planoSalvar');
$router->post('/master/creditos-catalogo/planos/toggle', 'Master/MasterCreditosCatalogoController@planoToggle');
$router->get('/master/asaas', 'Master/MasterAsaasConfigController@index');
$router->get('/master/bancario', 'Master/MasterBancarioController@index');
$router->post('/master/bancario/habilitar', 'Master/MasterBancarioController@habilitar');
$router->post('/master/asaas/salvar', 'Master/MasterAsaasConfigController@salvar');
$router->post('/master/asaas/reconciliar', 'Master/MasterAsaasConfigController@reconciliar');
$router->get('/master/asaas/reconciliar-cron', 'Master/MasterAsaasConfigController@reconciliarCron');
$router->get('/master/asaas/cancelar-pendentes-cron', 'Master/MasterAsaasConfigController@cancelarPendentesCron');
$router->get('/master/faturamento', 'Master/MasterFaturamentoController@index');
$router->get('/master/mensalidade', 'Master/MasterMensalidadeController@index');
$router->get('/master/mensalidade/escola/{id}', 'Master/MasterMensalidadeController@escola');
$router->post('/master/mensalidade/salvar', 'Master/MasterMensalidadeController@salvar');
$router->get('/master/creditos/alunos', 'Master/MasterCreditosAlunosController@index');
$router->get('/master/creditos/alunos/extrato', 'Master/MasterCreditosAlunosController@extrato');
$router->get('/master/creditos/alunos/extrato/pdf', 'Master/MasterCreditosAlunosController@extratoPdf');
$router->post('/master/creditos/alunos/creditar', 'Master/MasterCreditosAlunosController@creditar');
$router->get('/master/creditos/extrato', 'Master/MasterCreditosExtratoController@index');
$router->get('/master/llm-custos', 'Master/MasterLlmCustosController@index');
$router->get('/master/llm-custos/dia', 'Master/MasterLlmCustosController@detalheDia');
$router->get('/master/fila-ia', 'Master/MasterFilaIaController@index');
$router->get('/master/fila-ia/job', 'Master/MasterFilaIaController@job');
$router->get('/master/fila-ia/cron', 'Master/MasterFilaIaController@cron');
$router->post('/master/fila-ia/destravar', 'Master/MasterFilaIaController@destravar');
$router->post('/master/fila-ia/reenfileirar', 'Master/MasterFilaIaController@reenfileirar');
$router->get('/master/crons', 'Master/MasterCronController@index');
$router->post('/master/crons/{id}/salvar', 'Master/MasterCronController@salvar');
$router->post('/master/crons/{id}/alternar', 'Master/MasterCronController@alternar');
$router->post('/master/crons/{id}/executar', 'Master/MasterCronController@executar');
$router->post('/master/crons/adicionar', 'Master/MasterCronController@adicionar');
$router->post('/master/crons/{id}/excluir', 'Master/MasterCronController@excluir');
$router->get('/master/crons/{id}/logs', 'Master/MasterCronController@logs');
$router->get('/master/creditos/asaas/checkout', 'Master/MasterCreditosCheckoutController@iniciar');
$router->post('/master/creditos/asaas/checkout', 'Master/MasterCreditosCheckoutController@iniciar');
$router->post('/master/webhooks/asaas', 'Master/MasterAsaasWebhookController@handle');
$router->post('/webhooks/jaas/recording', 'Webhooks/JaasWebhookController@recording');
$router->get('/master/usuarios', 'Master/MasterUsuariosController@index');
$router->get('/master/usuarios/criar', 'Master/MasterUsuariosController@create');
$router->post('/master/usuarios/salvar', 'Master/MasterUsuariosController@store');
$router->get('/master/usuarios/editar', 'Master/MasterUsuariosController@edit');
$router->post('/master/usuarios/atualizar', 'Master/MasterUsuariosController@update');
$router->post('/master/usuarios/desativar', 'Master/MasterUsuariosController@desativar');
$router->post('/master/migrations/executar-escola', 'Master/MasterMigrationsController@executarEscola');
    $router->post('/master/migrations/executar-escola-selecionadas', 'Master/MasterMigrationsController@executarEscolaSelecionadas');
    $router->get('/master/migrations/job', 'Master/MasterMigrationsController@job');
    $router->post('/master/migrations/marcar-executadas', 'Master/MasterMigrationsController@marcarExecutadas');
    $router->post('/master/migrations/executar-master', 'Master/MasterMigrationsController@executarMaster');
    $router->post('/master/migrations/executar-master-selecionadas', 'Master/MasterMigrationsController@executarMasterSelecionadas');

// Detalhes da escola (Master)
$router->get('/master/escolas/{id}/detalhes', 'Master/MasterEscolaDetailController@visaoGeral');
$router->get('/master/escolas/{id}/provas-ao-vivo/pdf', 'Master/MasterEscolaDetailController@provasAoVivoPdf');
$router->get('/master/escolas/{id}/provas-ao-vivo', 'Master/MasterEscolaDetailController@provasAoVivo');
$router->get('/master/escolas/{id}/usuarios', 'Master/MasterEscolaDetailController@usuarios');
$router->get('/master/escolas/{id}/professores', 'Master/MasterEscolaDetailController@professores');
$router->post('/master/escolas/{id}/professores/{professorId}/tudicoins', 'Master/MasterEscolaDetailController@professorCreditarTudicoins');
$router->post('/master/escolas/{id}/professores/{professorId}/acesso', 'Master/MasterEscolaDetailController@professorAtualizarAcesso');
$router->get('/master/escolas/{id}/alunos', 'Master/MasterEscolaDetailController@alunos');
$router->post('/master/escolas/{id}/alunos/{alunoId}/acesso', 'Master/MasterEscolaDetailController@alunoAtualizarAcesso');
$router->post('/master/escolas/{id}/usuarios/criar', 'Master/MasterEscolaDetailController@usuarioStore');
$router->post('/master/escolas/{id}/usuarios/atualizar', 'Master/MasterEscolaDetailController@usuarioUpdate');
$router->get('/master/escolas/{id}/modulos', 'Master/MasterEscolaDetailController@modulos');
$router->post('/master/escolas/{id}/modulos', 'Master/MasterEscolaDetailController@modulosSalvar');
$router->get('/master/escolas/{id}/creditos', 'Master/MasterEscolaDetailController@creditos');
$router->post('/master/escolas/{id}/creditos', 'Master/MasterEscolaDetailController@creditosSalvar');
$router->post('/master/escolas/{id}/creditos/renovar', 'Master/MasterEscolaDetailController@creditosRenovarTodos');
$router->post('/master/escolas/{id}/creditos/catalogo-vinculos', 'Master/MasterEscolaDetailController@creditosCatalogoVinculosSalvar');
$router->post('/master/escolas/{id}/creditos/plano', 'Master/MasterEscolaDetailController@creditosPlanoAplicar');
$router->post('/master/escolas/{id}/creditos/cortesias', 'Master/MasterEscolaDetailController@creditosCortesiaCriar');
$router->post('/master/escolas/{id}/creditos/cortesias/{cortesiaId}/cancelar', 'Master/MasterEscolaDetailController@creditosCortesiaCancelar');
$router->get('/master/escolas/{id}/layout', 'Master/MasterEscolaDetailController@layout');
$router->post('/master/escolas/{id}/layout', 'Master/MasterEscolaDetailController@layoutSalvar');
$router->get('/master/escolas/{id}/sliders', 'Master/MasterEscolaDetailController@sliders');
$router->post('/master/escolas/{id}/sliders', 'Master/MasterEscolaDetailController@slidersSalvar');
$router->get('/master/escolas/{id}/exportar-config-json', 'Master/MasterEscolaDetailController@exportarConfigJson');
$router->post('/master/escolas/{id}/importar-config-json', 'Master/MasterEscolaDetailController@importarConfigJson');
$router->get('/master/escolas/{id}/links-uteis', 'Master/MasterEscolaDetailController@linksUteis');
$router->post('/master/escolas/{id}/links-uteis', 'Master/MasterEscolaDetailController@linksUteisSalvar');
$router->get('/master/escolas/{id}/apps-externos', 'Master/MasterEscolaDetailController@appsExternos');
$router->post('/master/escolas/{id}/apps-externos', 'Master/MasterEscolaDetailController@appsExternosSalvar');
$router->get('/master/escolas/{id}/lex', 'Master/MasterLexController@index');
$router->post('/master/escolas/{id}/lex', 'Master/MasterLexController@salvar');
$router->post('/master/escolas/{id}/lex/testar', 'Master/MasterLexController@testar');
$router->post('/master/escolas/{id}/lex/simular', 'Master/MasterLexController@simular');
$router->post('/master/escolas/{id}/lex/sincronizar', 'Master/MasterLexController@sincronizar');
$router->get('/master/escolas/{id}/prompts', 'Master/MasterEscolaDetailController@prompts');
$router->post('/master/escolas/{id}/prompts', 'Master/MasterEscolaDetailController@promptsSalvar');
$router->get('/master/entrar-como', 'Master/MasterEscolaDetailController@entrarComo');
$router->get('/master/logs', 'Master/MasterLogsController@index');
$router->get('/master/logs/baixar', 'Master/MasterLogsController@baixar');
$router->get('/master/logs/baixar-todos', 'Master/MasterLogsController@baixarTodos');
$router->post('/master/logs/excluir', 'Master/MasterLogsController@excluir');
$router->get('/master/log-provas', 'Master/MasterLogProvasController@index');
$router->get('/master/tickets', 'Master/MasterTicketsController@index');
$router->get('/master/tickets/dados', 'Master/MasterTicketsController@dados');
$router->get('/master/tickets/ver', 'Master/MasterTicketsController@exibir');
$router->post('/master/tickets/responder', 'Master/MasterTicketsController@responder');
$router->post('/master/tickets/fechar', 'Master/MasterTicketsController@fechar');
$router->post('/master/tickets/em-andamento', 'Master/MasterTicketsController@marcarAndamento');
$router->get('/master/escolas/{id}/limites', 'Master/MasterEscolaDetailController@limites');
$router->post('/master/escolas/{id}/limites', 'Master/MasterEscolaDetailController@limitesSalvar');
$router->get('/master/escolas/{id}/banco', 'Master/MasterEscolaDetailController@banco');
$router->post('/master/escolas/{id}/schema', 'Master/MasterEscolaDetailController@baixarSchema');
$router->get('/master/escolas/{id}/limpar-dados', 'Master/MasterEscolaDetailController@limparDados');
$router->post('/master/escolas/{id}/limpar-dados', 'Master/MasterEscolaDetailController@limparDadosExecutar');
$router->get('/master/escolas/{id}/zerar-e-popular', 'Master/MasterEscolaDetailController@zerarEPopular');
$router->post('/master/escolas/{id}/zerar-e-popular', 'Master/MasterEscolaDetailController@zerarEPopularExecutar');

// Master: teste de exercícios (página sem login)
$router->get('/master/teste-exercicios', 'Master/MasterTesteExerciciosController@index');
$router->post('/master/teste-exercicios/gerar', 'Master/MasterTesteExerciciosController@gerar');
// No subdomínio master: master.educatudo.com/teste-exercicios
$router->get('/teste-exercicios', 'Master/MasterTesteExerciciosController@index');
$router->post('/teste-exercicios/gerar', 'Master/MasterTesteExerciciosController@gerar');

// Bases Curriculares (Gestão Curricular 2.0)
$router->get('/master/curriculos', 'Master/CurriculumMasterController@index');
$router->get('/master/curriculos/importar', 'Master/CurriculumMasterController@importarForm');
$router->post('/master/curriculos/importar', 'Master/CurriculumMasterController@importar');
$router->post('/master/curriculos/sincronizar', 'Master/CurriculumMasterController@sincronizar');

// Mini Cursos — catálogo / importador de pacotes
$router->get('/master/minicursos', 'Modulos/minicursos/MasterMinicursoPacoteController@index');
$router->get('/master/minicursos/importar', 'Modulos/minicursos/MasterMinicursoPacoteController@uploadForm');
$router->post('/master/minicursos/importar', 'Modulos/minicursos/MasterMinicursoPacoteController@upload');
$router->get('/master/minicursos/previa', 'Modulos/minicursos/MasterMinicursoPacoteController@previa');
$router->post('/master/minicursos/confirmar', 'Modulos/minicursos/MasterMinicursoPacoteController@confirmar');
$router->get('/master/minicursos/{id}/aula/{lessonId}', 'Modulos/minicursos/MasterMinicursoPacoteController@aula');
$router->post('/master/minicursos/{id}/aula/{lessonId}', 'Modulos/minicursos/MasterMinicursoPacoteController@aulaSalvar');
$router->get('/master/minicursos/{id}/aula/{lessonId}/previa', 'Modulos/minicursos/MasterMinicursoPacoteController@aulaPrevia');
$router->post('/master/minicursos/{id}/aula/{lessonId}/previa/virtual-pc', 'Modulos/minicursos/MasterMinicursoPacoteController@aulaPreviaVirtualPc');
$router->post('/master/minicursos/{id}/aula/{lessonId}/previa/virtual-pc-reiniciar', 'Modulos/minicursos/MasterMinicursoPacoteController@aulaPreviaVirtualPcReiniciar');
$router->get('/master/minicursos/{id}/arquivo', 'Modulos/minicursos/MasterMinicursoPacoteController@arquivo');
$router->get('/master/minicursos/{id}', 'Modulos/minicursos/MasterMinicursoPacoteController@show');
$router->post('/master/minicursos/{id}/publicar', 'Modulos/minicursos/MasterMinicursoPacoteController@publicar');
$router->post('/master/minicursos/{id}/liberar', 'Modulos/minicursos/MasterMinicursoPacoteController@liberar');
$router->post('/master/minicursos/{id}/excluir', 'Modulos/minicursos/MasterMinicursoPacoteController@excluir');

$router->get('/master/app-educa', 'Master/MasterAppEducaController@index');
$router->post('/master/app-educa', 'Master/MasterAppEducaController@salvarGlobal');
$router->post('/master/app-educa/escolas/{id}/autorizar', 'Master/MasterAppEducaController@autorizarEscola');
$router->get('/master/escolas/{id}/aplicativos', 'Master/MasterAppEducaController@escolaDetalhe');
$router->post('/master/escolas/{id}/aplicativos', 'Master/MasterAppEducaController@escolaSalvar');

$router->get('/master/educaconnect', 'Master/MasterEducaConnectController@index');
$router->post('/master/educaconnect/quota', 'Master/MasterEducaConnectController@quota');

$router->get('/master/integracoes/educamail', 'Master/MasterEducaMailController@index');
$router->post('/master/integracoes/educamail/provedor', 'Master/MasterEducaMailController@salvarProvedor');
$router->post('/master/integracoes/educamail/credencial', 'Master/MasterEducaMailController@salvarCredencial');
$router->post('/master/integracoes/educamail/credencial/revogar', 'Master/MasterEducaMailController@revogarCredencial');
$router->post('/master/integracoes/educamail/testar-api', 'Master/MasterEducaMailController@testarApi');
$router->post('/master/integracoes/educamail/testar-smtp', 'Master/MasterEducaMailController@testarSmtp');
$router->post('/master/integracoes/educamail/testar-envio', 'Master/MasterEducaMailController@testarEnvio');
$router->post('/master/integracoes/educamail/dominios', 'Master/MasterEducaMailController@registrarDominio');
$router->get('/master/integracoes/educamail/dominios/{id}', 'Master/MasterEducaMailController@dominio');
$router->post('/master/integracoes/educamail/dominios/{id}/provisionar', 'Master/MasterEducaMailController@provisionarDominio');
$router->post('/master/integracoes/educamail/dominios/{id}/verificar', 'Master/MasterEducaMailController@verificarDominio');
$router->post('/master/integracoes/educamail/dominios/{id}/ativar', 'Master/MasterEducaMailController@ativarDominio');
$router->post('/master/integracoes/educamail/dominios/{id}/remetente', 'Master/MasterEducaMailController@remetente');
$router->post('/master/integracoes/educamail/escolas/{id}', 'Master/MasterEducaMailController@salvarEscola');
$router->post('/master/integracoes/educamail/escolas/{id}/suspender', 'Master/MasterEducaMailController@suspenderEscola');
$router->post('/master/integracoes/educamail/escolas/{id}/reativar', 'Master/MasterEducaMailController@reativarEscola');
$router->post('/master/integracoes/educamail/supressoes/{id}/excluir', 'Master/MasterEducaMailController@removerSupressao');
