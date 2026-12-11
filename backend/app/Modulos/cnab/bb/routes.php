<?php
/**
 * Remessa e Retorno CNAB 240 — Banco do Brasil.
 *
 * @var \App\Core\Router $router
 */

$base = 'Modulos/cnab/bb/CnabBbAdminController';

$router->get('/admin/finance/cnab', "{$base}@index");
$router->get('/admin/finance/cnab/carteiras', "{$base}@carteiras");
$router->get('/admin/finance/cnab/carteiras/nova', "{$base}@novaCarteira");
$router->get('/admin/finance/cnab/carteiras/{id}/editar', "{$base}@editarCarteira");
$router->post('/admin/finance/cnab/carteiras/salvar', "{$base}@salvarCarteira");

$router->get('/admin/finance/cnab/titulos', "{$base}@titulos");
$router->post('/admin/finance/cnab/titulos/criar', "{$base}@criarTitulos");

$router->get('/admin/finance/cnab/remessas', "{$base}@remessas");
$router->get('/admin/finance/cnab/remessas/nova', "{$base}@novaRemessa");
$router->post('/admin/finance/cnab/remessas/gerar', "{$base}@gerarRemessa");
$router->get('/admin/finance/cnab/remessas/{id}', "{$base}@verRemessa");
$router->get('/admin/finance/cnab/remessas/{id}/download', "{$base}@downloadRemessa");
$router->post('/admin/finance/cnab/remessas/{id}/exportada', "{$base}@marcarExportada");
$router->post('/admin/finance/cnab/remessas/{id}/envio', "{$base}@informarEnvio");

$router->get('/admin/finance/cnab/retornos', "{$base}@retornos");
$router->post('/admin/finance/cnab/retornos/importar', "{$base}@importarRetorno");
$router->get('/admin/finance/cnab/retornos/{id}', "{$base}@verRetorno");
$router->post('/admin/finance/cnab/retornos/{id}/processar', "{$base}@processarRetorno");

$router->get('/admin/finance/cnab/inconsistencias', "{$base}@inconsistencias");
$router->post('/admin/finance/cnab/inconsistencias/{id}/resolver', "{$base}@resolverInconsistencia");

$router->get('/admin/finance/cnab/homologacao', "{$base}@homologacao");
$router->post('/admin/finance/cnab/homologacao/item', "{$base}@homologacaoItem");
$router->post('/admin/finance/cnab/homologacao/evidencia', "{$base}@homologacaoEvidencia");
$router->post('/admin/finance/cnab/homologacao/aprovar', "{$base}@homologarCarteira");

$router->get('/admin/finance/cnab/titulos/{id}/boleto.pdf', "{$base}@boletoPdf");
$router->get('/admin/finance/cnab/titulos/{id}/boleto-teste.pdf', "{$base}@boletoTeste");
$router->get('/admin/finance/cnab/titulos/{id}/linha-digitavel', "{$base}@boletoLinha");
$router->post('/admin/finance/cnab/titulos/boletos-lote', "{$base}@boletoLote");

// Portal do responsável — somente após registro bancário confirmado.
$router->get('/pais/filhos/{alunoId}/boletos/{tituloId}.pdf', 'Modulos/cnab/bb/CnabBbPaisController@boletoPdf');
$router->get('/pais/filhos/{alunoId}/boletos-banco/{tituloId}.pdf', 'Modulos/cnab/bb/CnabBbPaisController@boletoBancoPdf');
$router->get('/pais/filhos/{alunoId}/boletos/{tituloId}/linha', 'Modulos/cnab/bb/CnabBbPaisController@linhaDigitavel');
