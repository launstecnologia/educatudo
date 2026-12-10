<?php
/**
 * Rotas autenticadas do módulo Biblioteca.
 *
 * @var Router $router
 */

$router->get('/admin/biblioteca', 'Modulos/biblioteca/BibliotecaAdminController@index');
$router->post('/admin/biblioteca/captura', 'Modulos/biblioteca/BibliotecaAdminController@captura');
$router->post('/admin/biblioteca/identificar', 'Modulos/biblioteca/BibliotecaAdminController@identificar');
$router->post('/admin/biblioteca/capa-online', 'Modulos/biblioteca/BibliotecaAdminController@capaOnline');
$router->post('/admin/biblioteca/sugerir-classificacao', 'Modulos/biblioteca/BibliotecaAdminController@sugerir');
$router->get('/admin/biblioteca/retirada', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@retirada');
$router->post('/admin/biblioteca/retirada', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@retirada');
$router->get('/admin/biblioteca/acervo', 'Modulos/biblioteca/BibliotecaAdminController@acervo');
$router->get('/admin/biblioteca/acervo/nova', 'Modulos/biblioteca/BibliotecaAdminController@obraForm');
$router->post('/admin/biblioteca/acervo/salvar', 'Modulos/biblioteca/BibliotecaAdminController@salvarObra');
$router->get('/admin/biblioteca/acervo/{id}/editar', 'Modulos/biblioteca/BibliotecaAdminController@obraForm');
$router->post('/admin/biblioteca/acervo/{id}/atualizar', 'Modulos/biblioteca/BibliotecaAdminController@salvarObra');
$router->post('/admin/biblioteca/acervo/{id}/desativar', 'Modulos/biblioteca/BibliotecaAdminController@desativarObra');
$router->post('/admin/biblioteca/acervo/{id}/exemplares-lote', 'Modulos/biblioteca/BibliotecaAdminController@salvarExemplaresLote');
$router->get('/admin/biblioteca/acervo/{id}', 'Modulos/biblioteca/BibliotecaAdminController@obra');

$router->get('/admin/biblioteca/exemplares', 'Modulos/biblioteca/BibliotecaAdminController@exemplares');
$router->get('/admin/biblioteca/exemplares/novo', 'Modulos/biblioteca/BibliotecaAdminController@exemplarForm');
$router->post('/admin/biblioteca/exemplares/salvar', 'Modulos/biblioteca/BibliotecaAdminController@salvarExemplar');
$router->get('/admin/biblioteca/exemplares/{id}/editar', 'Modulos/biblioteca/BibliotecaAdminController@exemplarForm');
$router->post('/admin/biblioteca/exemplares/{id}/atualizar', 'Modulos/biblioteca/BibliotecaAdminController@salvarExemplar');
$router->post('/admin/biblioteca/exemplares/{id}/baixa', 'Modulos/biblioteca/BibliotecaAdminController@baixarExemplar');

$router->get('/admin/biblioteca/leitores', 'Modulos/biblioteca/BibliotecaAdminController@leitores');
$router->get('/admin/biblioteca/leitores/buscar', 'Modulos/biblioteca/BibliotecaAdminController@buscarPessoas');
$router->post('/admin/biblioteca/leitores/salvar', 'Modulos/biblioteca/BibliotecaAdminController@salvarLeitor');
$router->get('/admin/biblioteca/leitores/{id}', 'Modulos/biblioteca/BibliotecaAdminController@leitor');
$router->post('/admin/biblioteca/leitores/{id}/atualizar', 'Modulos/biblioteca/BibliotecaAdminController@atualizarLeitor');
$router->post('/admin/biblioteca/leitores/{id}/liberar-bloqueio', 'Modulos/biblioteca/BibliotecaAdminController@liberarBloqueio');

$router->get('/admin/biblioteca/emprestimos', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@emprestimos');
$router->get('/admin/biblioteca/emprestimos/buscar-leitores', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@buscarLeitoresEmprestimo');
$router->get('/admin/biblioteca/emprestimos/buscar-exemplares', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@buscarExemplaresEmprestimo');
$router->post('/admin/biblioteca/emprestimos/salvar', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@salvarEmprestimo');
$router->post('/admin/biblioteca/emprestimos/{id}/renovar', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@renovar');
$router->post('/admin/biblioteca/emprestimos/{id}/cancelar', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@cancelarEmprestimo');
$router->get('/admin/biblioteca/balcao', 'Modulos/biblioteca/BibliotecaBalcaoAdminController@index');
$router->post('/admin/biblioteca/balcao/ler', 'Modulos/biblioteca/BibliotecaBalcaoAdminController@ler');
$router->post('/admin/biblioteca/balcao/confirmar', 'Modulos/biblioteca/BibliotecaBalcaoAdminController@confirmar');
$router->get('/admin/biblioteca/devolucoes', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@devolucoes');
$router->post('/admin/biblioteca/devolucoes/salvar', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@salvarDevolucao');

$router->get('/admin/biblioteca/reservas', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@reservas');
$router->post('/admin/biblioteca/reservas/salvar', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@salvarReserva');
$router->post('/admin/biblioteca/reservas/{id}/cancelar', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@cancelarReserva');

$router->get('/admin/biblioteca/pendencias', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@pendencias');
$router->post('/admin/biblioteca/pendencias/{id}/regularizar', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@regularizar');
$router->get('/admin/biblioteca/pendencias/{id}/recibo', 'Modulos/biblioteca/BibliotecaCirculacaoAdminController@recibo');

$router->get('/admin/biblioteca/inventario', 'Modulos/biblioteca/BibliotecaGestaoAdminController@inventario');
$router->post('/admin/biblioteca/inventario/salvar', 'Modulos/biblioteca/BibliotecaGestaoAdminController@abrirInventario');
$router->get('/admin/biblioteca/inventario/{id}', 'Modulos/biblioteca/BibliotecaGestaoAdminController@sessao');
$router->post('/admin/biblioteca/inventario/{id}/itens', 'Modulos/biblioteca/BibliotecaGestaoAdminController@salvarItens');
$router->post('/admin/biblioteca/inventario/{id}/fechar', 'Modulos/biblioteca/BibliotecaGestaoAdminController@fecharInventario');

$router->get('/admin/biblioteca/relatorios', 'Modulos/biblioteca/BibliotecaGestaoAdminController@relatorios');
$router->get('/admin/biblioteca/relatorios/csv', 'Modulos/biblioteca/BibliotecaGestaoAdminController@csv');
$router->get('/admin/biblioteca/configuracoes', 'Modulos/biblioteca/BibliotecaGestaoAdminController@configuracoes');
$router->post('/admin/biblioteca/configuracoes/atualizar', 'Modulos/biblioteca/BibliotecaGestaoAdminController@salvarConfiguracoes');
$router->get('/admin/biblioteca/bibliotecas', 'Modulos/biblioteca/BibliotecaBibliotecasAdminController@index');
$router->get('/admin/biblioteca/bibliotecas/nova', 'Modulos/biblioteca/BibliotecaBibliotecasAdminController@form');
$router->post('/admin/biblioteca/bibliotecas/salvar', 'Modulos/biblioteca/BibliotecaBibliotecasAdminController@salvar');
$router->get('/admin/biblioteca/bibliotecas/{id}/editar', 'Modulos/biblioteca/BibliotecaBibliotecasAdminController@form');
$router->post('/admin/biblioteca/bibliotecas/{id}/atualizar', 'Modulos/biblioteca/BibliotecaBibliotecasAdminController@salvar');
$router->post('/admin/biblioteca/ativa', 'Modulos/biblioteca/BibliotecaBibliotecasAdminController@ativa');
$router->get('/admin/biblioteca/etiquetas', 'Modulos/biblioteca/BibliotecaEtiquetasAdminController@index');
$router->post('/admin/biblioteca/etiquetas/fila', 'Modulos/biblioteca/BibliotecaEtiquetasAdminController@fila');
$router->post('/admin/biblioteca/etiquetas/fila/remover', 'Modulos/biblioteca/BibliotecaEtiquetasAdminController@remover');
$router->get('/admin/biblioteca/etiquetas/pdf', 'Modulos/biblioteca/BibliotecaEtiquetasAdminController@pdf');
$router->post('/admin/biblioteca/etiquetas/impresso', 'Modulos/biblioteca/BibliotecaEtiquetasAdminController@impresso');
$router->get('/admin/biblioteca/etiquetas/teste', 'Modulos/biblioteca/BibliotecaEtiquetasAdminController@teste');
$router->get('/admin/biblioteca/configuracoes/etiqueta', 'Modulos/biblioteca/BibliotecaEtiquetasAdminController@config');
$router->post('/admin/biblioteca/configuracoes/etiqueta', 'Modulos/biblioteca/BibliotecaEtiquetasAdminController@salvarConfig');
$router->get('/admin/biblioteca/classificacoes', 'Modulos/biblioteca/BibliotecaClassificacoesAdminController@index');
$router->post('/admin/biblioteca/classificacoes/salvar', 'Modulos/biblioteca/BibliotecaClassificacoesAdminController@salvar');
$router->post('/admin/biblioteca/classificacoes/importar', 'Modulos/biblioteca/BibliotecaClassificacoesAdminController@importar');
$router->post('/admin/biblioteca/classificacoes/ordenar', 'Modulos/biblioteca/BibliotecaClassificacoesAdminController@ordenar');

$router->get('/biblioteca', 'Modulos/biblioteca/BibliotecaAlunoController@index');
$router->get('/biblioteca/meus', 'Modulos/biblioteca/BibliotecaAlunoController@meus');
$router->post('/biblioteca/reservas', 'Modulos/biblioteca/BibliotecaAlunoController@reservar');
$router->post('/biblioteca/reservas/{id}/cancelar', 'Modulos/biblioteca/BibliotecaAlunoController@cancelar');
$router->post('/biblioteca/ativa', 'Modulos/biblioteca/BibliotecaAlunoController@ativa');

$router->get('/professor/biblioteca', 'Modulos/biblioteca/BibliotecaProfessorController@index');
$router->get('/professor/biblioteca/meus', 'Modulos/biblioteca/BibliotecaProfessorController@meus');
$router->post('/professor/biblioteca/reservas', 'Modulos/biblioteca/BibliotecaProfessorController@reservar');
$router->post('/professor/biblioteca/reservas/{id}/cancelar', 'Modulos/biblioteca/BibliotecaProfessorController@cancelar');
$router->post('/professor/biblioteca/ativa', 'Modulos/biblioteca/BibliotecaProfessorController@ativa');
