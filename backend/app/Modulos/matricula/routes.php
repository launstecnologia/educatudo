<?php
/**
 * Rotas autenticadas do módulo Matrícula (admin).
 * Rotas públicas (/matricula/*) ficam em config/routes/public.php.
 *
 * @var Router $router
 */

// Esteira de Matrícula (só PT). Rotas literais vencem /admin/matricula/{id} pela ordenação do Router.
$esteira = 'Modulos/matricula/MatriculaEsteiraAdminController@';
$router->get('/admin/matricula/esteira', $esteira . 'kanban');
$router->get('/admin/matricula/esteira/cards', $esteira . 'cards');
$router->get('/admin/matricula/esteira/agenda', $esteira . 'agendaListar');
$router->post('/admin/matricula/esteira/agenda', $esteira . 'agendaAlternar');
$router->post('/admin/matricula/esteira/leads', $esteira . 'leadStore');
$router->post('/admin/matricula/esteira/{id}/agendar', $esteira . 'leadAgendar');
$router->get('/admin/matricula/esteira/visita/nova', $esteira . 'visitaForm');
$router->post('/admin/matricula/esteira/visita', $esteira . 'visitaStore');
$router->get('/admin/matricula/esteira/{id}/visita/dados', $esteira . 'visitaDados');
$router->post('/admin/matricula/esteira/{id}/visita', $esteira . 'visitaUpdate');
$router->get('/admin/matricula/esteira/{id}/resumo', $esteira . 'resumo');
$router->get('/admin/matricula/esteira/aprovacoes', $esteira . 'aprovacoes');
$router->post('/admin/matricula/esteira/aprovacoes/{aprovacaoId}/decidir', $esteira . 'decidirAprovacao');
$router->post('/admin/matricula/esteira/{id}/mover', $esteira . 'mover');
$router->post('/admin/matricula/esteira/{id}/status', $esteira . 'transicionar');
$router->post('/admin/matricula/esteira/{id}/aprovacoes', $esteira . 'solicitarAprovacao');
$router->post('/admin/matricula/esteira/{id}/termo', $esteira . 'enviarTermo');
$router->post('/admin/matricula/esteira/{id}/ficha', $esteira . 'liberarFicha');
$router->get('/admin/matricula/esteira/{id}/analise', $esteira . 'analise');
$router->post('/admin/matricula/esteira/{id}/analise/aprovar', $esteira . 'aprovarAnalise');
$router->post('/admin/matricula/esteira/{id}/pendencias', $esteira . 'abrirPendencias');
$router->post('/admin/matricula/esteira/{id}/pendencias/{pendenciaId}/resolver', $esteira . 'resolverPendencia');
$router->post('/admin/matricula/esteira/{id}/contrato', $esteira . 'gerarContrato');
$router->post('/admin/matricula/esteira/{id}/contrato/enviar', $esteira . 'enviarContrato');
$router->post('/admin/matricula/esteira/{id}/contrato/confirmar', $esteira . 'confirmarContrato');
$router->post('/admin/matricula/esteira/{id}/efetivar', $esteira . 'efetivar');
$router->post('/admin/matricula/esteira/{id}/excluir', $esteira . 'excluir');
$router->post('/admin/matricula/esteira/{id}/encerrar', $esteira . 'encerrar');
$router->post('/admin/matricula/esteira/{id}/reabrir', $esteira . 'reabrir');
$router->post('/admin/matricula/esteira/{id}/responsavel', $esteira . 'atribuirResponsavel');
$router->get('/admin/matricula/esteira/{id}/interacoes', $esteira . 'interacoes');
$router->post('/admin/matricula/esteira/{id}/interacoes', $esteira . 'registrarInteracao');
$router->get('/admin/matricula/esteira/{id}/assinaturas/{assinaturaId}/{qual}', $esteira . 'baixarAssinatura');
$router->get('/admin/matricula/esteira/{id}/documentos/{documentoId}', $esteira . 'baixarDocumento');
$router->get('/admin/matricula/esteira/{id}/dados', $esteira . 'dados');
// URLs usadas pelas telas (show.php, análise e fila de aprovações)
$router->post('/admin/matricula/esteira/{id}/termo/enviar', $esteira . 'enviarTermo');
$router->post('/admin/matricula/esteira/{id}/entrada/pix', $esteira . 'gerarPixEntrada');
$router->post('/admin/matricula/esteira/{id}/entrada/forma', $esteira . 'definirFormaEntrada');
$router->post('/admin/matricula/esteira/{id}/entrada/pagar', $esteira . 'marcarEntradaPaga');
$router->post('/admin/matricula/esteira/{id}/ficha/liberar', $esteira . 'liberarFicha');
$router->post('/admin/matricula/esteira/{id}/contrato/preparar', $esteira . 'enviarContrato');
$router->post('/admin/matricula/esteira/{id}/analise/pendencia', $esteira . 'pendenciaAnalise');
$router->post('/admin/matricula/esteira/{id}/desconto/aprovar', $esteira . 'aprovarDesconto');
$router->post('/admin/matricula/esteira/{id}/desconto/recusar', $esteira . 'recusarDesconto');

// Alias PT + legado EN (/admin/enrollment)
foreach (['/admin/enrollment', '/admin/matricula'] as $base) {
    $router->get($base, 'Modulos/matricula/MatriculaAdminController@index');
    $router->get($base . '/config', 'Modulos/matricula/MatriculaAdminController@configForm');
    $router->post($base . '/config', 'Modulos/matricula/MatriculaAdminController@configStore');
    $router->get($base . '/create', 'Modulos/matricula/MatriculaAdminController@create');
    $router->post($base, 'Modulos/matricula/MatriculaAdminController@store');
    $router->get($base . '/plano/{id}/itens', 'Modulos/matricula/MatriculaAdminController@planoItens');
    $router->get($base . '/rematricula-lote', 'Modulos/matricula/MatriculaAdminController@rematriculaLoteForm');
    $router->post($base . '/rematricula-lote', 'Modulos/matricula/MatriculaAdminController@rematriculaLoteStore');
    $router->get($base . '/virada', 'Modulos/matricula/MatriculaViradaAdminController@form');
    $router->post($base . '/virada/clonar', 'Modulos/matricula/MatriculaViradaAdminController@clonar');
    $router->get($base . '/campanhas', 'Modulos/matricula/MatriculaCampanhaAdminController@index');
    $router->get($base . '/campanhas/create', 'Modulos/matricula/MatriculaCampanhaAdminController@create');
    $router->post($base . '/campanhas', 'Modulos/matricula/MatriculaCampanhaAdminController@store');
    $router->get($base . '/campanhas/{id}', 'Modulos/matricula/MatriculaCampanhaAdminController@show');
    $router->post($base . '/campanhas/{id}', 'Modulos/matricula/MatriculaCampanhaAdminController@update');
    $router->post($base . '/campanhas/{id}/status', 'Modulos/matricula/MatriculaCampanhaAdminController@status');
    $router->post($base . '/campanhas/{id}/mapa', 'Modulos/matricula/MatriculaCampanhaAdminController@salvarMapa');
    $router->post($base . '/campanhas/{id}/gerar', 'Modulos/matricula/MatriculaCampanhaAdminController@gerar');
    $router->post($base . '/campanhas/{id}/aplicar-plano', 'Modulos/matricula/MatriculaCampanhaAdminController@aplicarPlano');
    $router->get($base . '/score', 'Modulos/matricula/MatriculaAdminController@scorePanel');
    $router->post($base . '/score/recalcular', 'Modulos/matricula/MatriculaAdminController@recalcularScores');
    $router->get($base . '/{id}', 'Modulos/matricula/MatriculaAdminController@show');
    $router->get($base . '/{id}/edit', 'Modulos/matricula/MatriculaAdminController@edit');
    $router->post($base . '/{id}/edit', 'Modulos/matricula/MatriculaAdminController@update');
    $router->post($base . '/{id}/contrato', 'Modulos/matricula/MatriculaAdminController@gerarContrato');
    $router->post($base . '/{id}/contratos/{regraId}/gerar', 'Modulos/matricula/MatriculaAdminController@gerarContratoRegra');
    $router->get($base . '/{id}/contratos/{contratoId}/download', 'Modulos/matricula/MatriculaAdminController@downloadContratoRegra');
    $router->get($base . '/{id}/contrato/download', 'Modulos/matricula/MatriculaAdminController@downloadContrato');
    $router->post($base . '/{id}/contrato-assinado', 'Modulos/matricula/MatriculaAdminController@uploadContratoAssinado');
    $router->post($base . '/{id}/zapsign/sincronizar', 'Modulos/matricula/MatriculaAdminController@sincronizarZapSign');
    $router->post($base . '/{id}/status', 'Modulos/matricula/MatriculaAdminController@transicionar');
    $router->post($base . '/{id}/cancelar', 'Modulos/matricula/MatriculaAdminController@cancelar');
    $router->post($base . '/{id}/oferecer-vaga', 'Modulos/matricula/MatriculaAdminController@oferecerVaga');
    $router->post($base . '/{id}/documentos', 'Modulos/matricula/MatriculaAdminController@uploadDocumento');
    $router->post($base . '/{id}/documentos/{docId}/remover', 'Modulos/matricula/MatriculaAdminController@removerDocumento');
}

// Configurações globais (Z-Configuração)
$router->get('/admin/configuracao/assinatura-digital', 'Modulos/matricula/MatriculaAdminController@assinaturaDigitalForm');
$router->post('/admin/configuracao/assinatura-digital', 'Modulos/matricula/MatriculaAdminController@assinaturaDigitalStore');
$router->get('/admin/configuracao/matricula', 'Modulos/matricula/MatriculaAdminController@configForm');
$router->post('/admin/configuracao/matricula', 'Modulos/matricula/MatriculaAdminController@configStore');
$router->post('/admin/finance/plans/clonar', 'Modulos/matricula/MatriculaCampanhaAdminController@clonarPlanos');

