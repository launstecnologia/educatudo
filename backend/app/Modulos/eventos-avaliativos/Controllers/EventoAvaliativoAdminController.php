<?php

namespace App\Modulos\EventosAvaliativos\Controllers;

use App\Core\PeriodoLetivo;
use App\Modulos\Boletins\Services\AgrupamentoLinhaDemonstrativoService;
use App\Modulos\Boletins\Services\BoletimVisaoImpressaoService;
use App\Modulos\EventosAvaliativos\Models\BoletimLayout;
use App\Modulos\EventosAvaliativos\Models\EventoAvaliativo;
use App\Modulos\EventosAvaliativos\Services\EventoAvaliativoService;
use App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig;
use App\Modulos\RegrasAcademicas\Models\RegraAcademica;
use App\Modulos\RegrasAcademicas\Services\TipoNotaRegraService;
use App\Painel\Admin\Controllers\AdminBaseController;
use App\Painel\Admin\Services\TrilhaCadastroService;

if (!class_exists(__NAMESPACE__ . '\\EventoAvaliativoAdminController', false)) {
class EventoAvaliativoAdminController extends AdminBaseController
{
    private EventoAvaliativoService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new EventoAvaliativoService();
    }

    public function index(): void
    {
        if (!$this->permitido('visualizar')) {
            return;
        }
        $flash = $this->getFlashMessage();
        $ano = $this->anoNoCadastro((int) ($_GET['ano'] ?? 0));
        $periodoNum = (int) ($_GET['periodo'] ?? 0);
        $pronto = $this->service->model()->tabelasProntas();
        $flashStatus = ($flash['type'] ?? '') === 'error' ? 'error' : (($flash['message'] ?? '') !== '' ? 'success' : '');
        $flashMessage = (string) ($flash['message'] ?? '');

        $pedidoAno = (int) ($_GET['ano'] ?? 0);
        if ($pedidoAno <= 0 && $periodoNum <= 0) {
            $this->listaRegras($flashStatus, $flashMessage);
            return;
        }

        $regraId = (int) ($_GET['regra'] ?? 0);
        $regraNome = '';
        if ($regraId > 0) {
            $regraModel = new RegraAcademica();
            $regra = $regraModel->schemaPronto() ? $regraModel->findById($regraId) : null;
            if ($regra) {
                $regraNome = trim((string) ($regra['nome'] ?? ''));
                $anoRegra = (int) ($regra['ano_letivo'] ?? 0);
                if ($anoRegra >= 2000 && $anoRegra <= 2100) {
                    $ano = $anoRegra;
                }
            } else {
                $regraId = 0;
            }
        }
        $tituloRegra = $regraNome !== '' ? 'Chaveamento — ' . $regraNome : 'Chaveamento';
        $tituloEventos = 'Eventos avaliativos';

        $recuperacao = new RecuperacaoConfig();
        $periodoEspecial = $recuperacao->codigoAceito($ano, $periodoNum, $regraId);
        if (!$periodoEspecial && ($periodoNum < 1 || !PeriodoLetivo::numeroValido($ano, $periodoNum))) {
            $info = PeriodoLetivo::doAno($ano);
            $contagens = $pronto ? $this->service->model()->contarPorAno($ano) : [];
            $temRecNoPeriodo = false;
            if ($recuperacao->tabelaPronta()) {
                $linhasRec = $regraId > 0 ? $recuperacao->listarDaRegra($regraId) : $recuperacao->listar($ano);
                foreach ($linhasRec as $linhaRec) {
                    $quandoRec = (string) ($linhaRec['quando'] ?? '');
                    $aplicaRec = (string) ($linhaRec['aplica_em'] ?? '');
                    if ($quandoRec === 'bimestre' || ($quandoRec === 'par' && $aplicaRec === 'cada')) {
                        $temRecNoPeriodo = true;
                        break;
                    }
                }
            }
            $this->viewWithLayout('admin', 'admin/eventos-avaliativos/periodos', $this->dados([
                'title' => $tituloRegra . ' - EducaTudo',
                'regra_id' => $regraId,
                'regra_nome' => $regraNome,
                'ano' => $ano,
                'periodo' => $info,
                'contagens' => $contagens,
                'rascunhos' => $this->service->model()->contarRascunhosPorAno($ano),
                'slots' => $recuperacao->slotsParaTela($ano, $contagens, $regraId),
                'tem_rec_no_periodo' => $temRecNoPeriodo,
                'schema_pronto' => $pronto,
                'pode_cadastrar' => $this->permitido('cadastrar', true),
                'flash_status' => $flashStatus,
                'flash_message' => $flashMessage,
            ]));
            return;
        }

        $info = PeriodoLetivo::doAno($ano);
        $rotulo = $periodoEspecial
            ? (string) ($recuperacao->rotuloDoCodigo($ano, $periodoNum, $regraId) ?? 'Recuperação')
            : (string) ($info['rotulos'][$periodoNum] ?? ($periodoNum . 'º'));
        $opcoesPeriodo = [];
        foreach ((array) ($info['rotulos'] ?? []) as $numeroOpcao => $rotuloOpcao) {
            $opcoesPeriodo[] = [
                'numero' => (int) $numeroOpcao,
                'rotulo' => (string) $rotuloOpcao,
            ];
        }
        if ($periodoEspecial) {
            $jaTemPeriodo = false;
            foreach ($opcoesPeriodo as $opcaoPeriodo) {
                if ((int) $opcaoPeriodo['numero'] === $periodoNum) {
                    $jaTemPeriodo = true;
                    break;
                }
            }
            if (!$jaTemPeriodo) {
                $opcoesPeriodo[] = ['numero' => $periodoNum, 'rotulo' => $rotulo];
            }
        }
        $origemDup = $this->service->periodoOrigemDuplicacao($ano, $periodoNum, $regraId);
        $tituloLista = $rotulo !== '' ? $tituloEventos . ' — ' . $rotulo : $tituloEventos;
        $this->viewWithLayout('admin', 'admin/eventos-avaliativos/index', $this->dados([
            'title' => $tituloLista . ' - EducaTudo',
            'regra_id' => $regraId,
            'itens' => $pronto ? $this->service->model()->listar($ano, $periodoNum) : [],
            'schema_pronto' => $pronto,
            'pode_ordenar' => $pronto
                && $this->service->model()->temColunaOrdem()
                && $this->service->model()->temColunaOrdemBloco(),
            'pode_cadastrar' => $this->permitido('cadastrar', true),
            'pode_alterar' => $this->permitido('alterar', true),
            'pode_excluir' => $this->permitido('excluir', true),
            'ano' => $ano,
            'periodo_num' => $periodoNum,
            'periodo_rotulo' => $rotulo,
            'periodos_opcoes' => $opcoesPeriodo,
            'tipo_rotulo' => $periodoEspecial ? 'Recuperação' : 'Avaliação',
            'pode_duplicar' => $origemDup !== null,
            'rotulo_anterior' => (string) ($origemDup['rotulo'] ?? ''),
            'flash_status' => $flashStatus,
            'flash_message' => $flashMessage,
        ]));
    }

    public function duplicar(): void
    {
        if (!$this->permitido('cadastrar') || !$this->exigirSchema()) {
            return;
        }
        $ano = (int) ($_POST['ano'] ?? 0);
        $periodo = (int) ($_POST['periodo'] ?? 0);
        $regra = (int) ($_POST['regra'] ?? 0);
        $volta = '/admin/eventos-avaliativos?ano=' . $ano . '&periodo=' . $periodo . ($regra > 0 ? '&regra=' . $regra : '');
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect($volta);
            return;
        }
        $user = $this->auth->getUser() ?? [];
        $res = $this->service->duplicarDoPeriodoAnterior($ano, $periodo, (int) ($user['id'] ?? 0), $regra);
        if (empty($res['success'])) {
            $this->setFlashMessage((string) ($res['error'] ?? 'Não foi possível duplicar os eventos.'), 'error');
            $this->redirect($volta);
            return;
        }
        $criados = (int) ($res['criados'] ?? 0);
        $this->setFlashMessage($criados === 1 ? '1 evento entrou como rascunho.' : $criados . ' eventos entraram como rascunho.', 'success');
        $this->redirect($volta);
    }

    /** TEMP DEV: copiar notas do período anterior — remover depois. */
    public function duplicarNotas(): void
    {
        $user = $this->auth->getUser() ?? [];
        if (($user['perfil_admin'] ?? '') !== 'dev') {
            http_response_code(403);
            echo 'Acesso restrito ao perfil de desenvolvimento.';
            return;
        }
        if (!$this->permitido('cadastrar') || !$this->exigirSchema()) {
            return;
        }
        $ano = (int) ($_POST['ano'] ?? 0);
        $periodo = (int) ($_POST['periodo'] ?? 0);
        $regra = (int) ($_POST['regra'] ?? 0);
        $volta = '/admin/eventos-avaliativos?ano=' . $ano . '&periodo=' . $periodo . ($regra > 0 ? '&regra=' . $regra : '');
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect($volta);
            return;
        }
        $res = $this->service->duplicarNotasDoPeriodoAnterior($ano, $periodo, $regra);
        if (empty($res['success'])) {
            $this->setFlashMessage((string) ($res['error'] ?? 'Não foi possível duplicar as notas.'), 'error');
            $this->redirect($volta);
            return;
        }
        $copiadas = (int) ($res['copiadas'] ?? 0);
        $pares = (int) ($res['pares'] ?? 0);
        $this->setFlashMessage(
            '[DEV] ' . $copiadas . ' linha(s) de nota copiada(s) em ' . $pares . ' subevento(s).',
            'success'
        );
        $this->redirect($volta);
    }

    public function publicar($id): void
    {
        if (!$this->permitido('alterar') || !$this->exigirSchema()) {
            return;
        }
        $evento = $this->service->model()->findById((int) $id);
        $ano = (int) ($evento['ano_letivo'] ?? 0);
        $periodo = (int) ($evento['bimestre'] ?? 0);
        $regra = (int) ($_POST['regra'] ?? 0);
        $volta = '/admin/eventos-avaliativos?ano=' . $ano . '&periodo=' . $periodo . ($regra > 0 ? '&regra=' . $regra : '');
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect($volta);
            return;
        }
        if ($evento === null) {
            $this->setFlashMessage('Evento não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos');
            return;
        }
        $this->service->model()->publicar((int) $id);
        $this->setFlashMessage('Evento publicado.', 'success');
        $this->redirect($volta);
    }

    public function criar(): void
    {
        if (!$this->permitido('cadastrar') || !$this->exigirSchema()) {
            return;
        }
        $ano = $this->anoNoCadastro((int) ($_GET['ano'] ?? 0));
        $periodoNum = (int) ($_GET['periodo'] ?? 0);
        $regraId = (int) ($_GET['regra'] ?? 0);
        $recuperacao = new RecuperacaoConfig();
        if (!$recuperacao->codigoAceito($ano, $periodoNum, $regraId) && !PeriodoLetivo::numeroValido($ano, $periodoNum)) {
            $periodoNum = 1;
        }
        try {
            $catalogo = $this->service->catalogoFormulario($ano, $regraId);
        } catch (\Throwable $e) {
            error_log('EventoAvaliativoAdminController::criar catalogoFormulario: ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
            $this->setFlashMessage('Não foi possível carregar professores, matérias e turmas. Tente novamente.', 'error');
            $this->redirect($this->urlListaEvento($ano, $periodoNum, $regraId));
            return;
        }
        try {
            $escalaPadrao = number_format($this->service->escalaMaximaPadrao($ano, $regraId), 2, '.', '');
        } catch (\Throwable $e) {
            $escalaPadrao = '10.00';
        }
        try {
            $periodosExtra = $recuperacao->opcoesFormulario($ano, $periodoNum, $regraId);
        } catch (\Throwable $e) {
            error_log('EventoAvaliativoAdminController::criar opcoesFormulario: ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
            $periodosExtra = [];
        }
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/eventos-avaliativos/form', $this->dados([
            'flash_status' => ($flash['type'] ?? '') === 'error' ? 'error' : (($flash['message'] ?? '') !== '' ? 'success' : ''),
            'flash_message' => (string) ($flash['message'] ?? ''),
            'title' => 'Novo evento avaliativo - EducaTudo',
            'professores' => $catalogo['professores'],
            'materias' => $catalogo['materias'],
            'turmas' => $catalogo['turmas'],
            'periodo' => $catalogo['periodo'],
            'pares_sugeridos' => $catalogo['pares_sugeridos'] ?? [],
            'ano_letivo' => $ano,
            'anos' => $this->anosDoCadastro(),
            'bimestre_selecionado' => $periodoNum,
            'regra_id' => $regraId,
            'escala_max_padrao' => $escalaPadrao,
            'periodos_extra' => $periodosExtra,
            'criterios' => TipoNotaRegraService::CRITERIOS,
            'registros' => TipoNotaRegraService::REGISTROS,
            'criterios_professores' => TipoNotaRegraService::CRITERIOS_PROFESSORES,
            'canais' => TipoNotaRegraService::CANAIS_ORIGEM,
            'modos_offline' => TipoNotaRegraService::MODOS_OFFLINE,
            'agrupar' => $this->dadosAgrupar($ano, $periodoNum, []),
        ]));
    }

    public function alunosRecuperacao(): void
    {
        if (!$this->permitido('cadastrar', true) && !$this->permitido('alterar', true)) {
            $this->json(['ok' => false, 'erro' => 'Sem permissão.'], 403);
            return;
        }
        $ano = (int) ($_GET['ano'] ?? 0);
        $periodo = (int) ($_GET['periodo'] ?? 0);
        $regraId = (int) ($_GET['regra'] ?? 0);
        $turmas = [];
        foreach (explode(',', (string) ($_GET['turmas'] ?? '')) as $parte) {
            $id = (int) $parte;
            if ($id > 0) {
                $turmas[$id] = $id;
            }
        }
        $eventoId = (int) ($_GET['evento'] ?? 0);
        if ($eventoId > 0) {
            // Decisão 27: lista automática refeita pela média do período antes de mostrar.
            $this->service->sincronizarListaAutomatica($eventoId, (int) ($this->auth->getUser()['id'] ?? 0));
        }
        $res = $this->service->candidatosRecuperacao($ano, $periodo, array_values($turmas), $regraId, $eventoId);
        if (isset($res['error'])) {
            $this->json(['ok' => false, 'erro' => $res['error']], 422);
            return;
        }
        $this->json([
            'ok' => true,
            'media' => $res['media'],
            'escala_max' => $res['escala_max'] ?? null,
            'media_ciclo_configurada' => !empty($res['media_ciclo_configurada']),
            'media_ciclo_pendente' => !empty($res['media_ciclo_pendente']),
            'media_ciclo_codigo' => $res['media_ciclo_codigo'] ?? null,
            'media_ciclo_motivo' => (string) ($res['media_ciclo_motivo'] ?? ''),
            'tabela' => $this->service->model()->colunaMateriaPronta(),
            'criterio' => (string) ($res['criterio'] ?? 'media_ciclo'),
            'lista_automatica' => !empty($res['lista_automatica']),
            'alunos' => $res['alunos'],
        ]);
    }

    /**
     * JSON: matérias oficiais da matriz curricular das séries informadas.
     */
    public function materiasPorSeries(): void
    {
        if (!$this->permitido('cadastrar', true) && !$this->permitido('alterar', true) && !$this->permitido('visualizar', true)) {
            $this->json(['ok' => false, 'erro' => 'Sem permissão.'], 403);
            return;
        }
        $series = [];
        foreach (explode(',', (string) ($_GET['series'] ?? '')) as $parte) {
            $id = (int) $parte;
            if ($id > 0) {
                $series[$id] = $id;
            }
        }
        $materias = (new \App\Dominio\Escola\Models\MatrizCurricular())
            ->materiasAvaliaveisPorSeries(array_values($series));
        $this->json([
            'ok' => true,
            'materias' => $materias,
        ]);
    }

    public function salvar(): void
    {
        if (!$this->permitido('cadastrar') || !$this->exigirSchema()) {
            return;
        }
        $voltarCriar = '/admin/eventos-avaliativos/criar?ano=' . (int) ($_POST['ano_letivo'] ?? 0) . '&periodo=' . (int) ($_POST['bimestre'] ?? 0);
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect($voltarCriar);
            return;
        }
        $user = $this->auth->getUser() ?? [];
        try {
            $res = $this->service->criar($_POST, (int) ($user['id'] ?? 0));
        } catch (\Throwable $e) {
            error_log(sprintf(
                'EventoAvaliativoAdminController::salvar: %s: %s em %s:%d | %s',
                get_class($e),
                $e->getMessage(),
                $e->getFile(),
                $e->getLine(),
                $e->getTraceAsString()
            ));
            $this->setFlashMessage('Não foi possível criar o evento. Confira professores, matérias e datas.', 'error');
            $this->redirect($voltarCriar);
            return;
        }
        if (empty($res['success'])) {
            $this->setFlashMessage((string) ($res['error'] ?? 'Não foi possível criar o evento.'), 'error');
            $this->redirect($voltarCriar);
            return;
        }
        $agruparRes = $this->salvarAgruparDoPost($_POST);
        if (!empty($agruparRes['error'])) {
            $this->setFlashMessage(
                'Evento avaliativo criado. Agrupar não foi salvo: ' . $agruparRes['error'],
                'error'
            );
        } else {
            $this->setFlashMessage('Evento avaliativo criado.', 'success');
        }
        $this->redirect($this->urlListaEvento(
            (int) ($_POST['ano_letivo'] ?? 0),
            (int) ($_POST['bimestre'] ?? 0),
            (int) ($_POST['regra'] ?? 0)
        ));
    }

    public function editar($id): void
    {
        if (!$this->permitido('alterar') || !$this->exigirSchema()) {
            return;
        }
        $regraId = (int) ($_GET['regra'] ?? 0);
        $edicao = $this->service->dadosParaEdicao((int) $id, $regraId);
        if ($edicao === null) {
            $this->setFlashMessage('Evento não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos');
            return;
        }
        $ano = (int) ($edicao['ano_letivo'] ?? date('Y'));
        $catalogo = $this->service->catalogoFormulario($ano, $regraId, (array) ($edicao['turmas'] ?? []));
        $materiasEvento = [];
        foreach ((array) ($edicao['pares'] ?? []) as $par) {
            $mid = (int) ($par['materia_id'] ?? 0);
            if ($mid > 0) {
                $materiasEvento[$mid] = $mid;
            }
        }
        try {
            $escalaPadrao = number_format($this->service->escalaMaximaPadrao($ano, $regraId), 2, '.', '');
        } catch (\Throwable $e) {
            $escalaPadrao = '10.00';
        }
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/eventos-avaliativos/form', $this->dados([
            'flash_status' => ($flash['type'] ?? '') === 'error' ? 'error' : (($flash['message'] ?? '') !== '' ? 'success' : ''),
            'flash_message' => (string) ($flash['message'] ?? ''),
            'title' => 'Editar evento avaliativo - EducaTudo',
            'edicao' => $edicao,
            'professores' => $catalogo['professores'],
            'materias' => $catalogo['materias'],
            'turmas' => $catalogo['turmas'],
            'periodo' => $catalogo['periodo'],
            'ano_letivo' => $ano,
            'anos' => $this->anosDoCadastro($ano, true),
            'bimestre_selecionado' => (int) ($edicao['bimestre'] ?? 0),
            'regra_id' => $regraId,
            'escala_max_padrao' => $escalaPadrao,
            'periodos_extra' => (new RecuperacaoConfig())->opcoesFormulario($ano, (int) ($edicao['bimestre'] ?? 0), $regraId),
            'criterios' => TipoNotaRegraService::CRITERIOS,
            'registros' => TipoNotaRegraService::REGISTROS,
            'criterios_professores' => TipoNotaRegraService::CRITERIOS_PROFESSORES,
            'canais' => TipoNotaRegraService::CANAIS_ORIGEM,
            'modos_offline' => TipoNotaRegraService::MODOS_OFFLINE,
            'agrupar' => $this->dadosAgrupar($ano, (int) ($edicao['bimestre'] ?? 0), array_values($materiasEvento)),
        ]));
    }

    public function atualizar($id): void
    {
        if (!$this->permitido('alterar') || !$this->exigirSchema()) {
            return;
        }
        $id = (int) $id;
        $voltar = '/admin/eventos-avaliativos/' . $id . '/editar';
        try {
            $evento = $this->service->model()->findById($id);
        } catch (\Throwable $e) {
            $this->logarFalhaAtualizar($e);
            $this->setFlashMessage('Não foi possível carregar o evento. Tente novamente.', 'error');
            $this->redirect('/admin/eventos-avaliativos');
            return;
        }
        if ($evento === null) {
            $voltar = '/admin/eventos-avaliativos';
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect($voltar);
            return;
        }
        if ($evento === null) {
            $this->setFlashMessage('Evento não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos');
            return;
        }
        $user = $this->auth->getUser() ?? [];
        try {
            $res = $this->service->atualizar($id, $_POST, (int) ($user['id'] ?? 0));
        } catch (\Throwable $e) {
            $this->logarFalhaAtualizar($e);
            $this->setFlashMessage('Não foi possível salvar o evento. Confira professores, matérias e datas.', 'error');
            $this->redirect($voltar);
            return;
        }
        if (empty($res['success'])) {
            $this->setFlashMessage((string) ($res['error'] ?? 'Não foi possível salvar o evento.'), 'error');
            $this->redirect($voltar);
            return;
        }
        $agruparRes = $this->salvarAgruparDoPost($_POST);
        if (!empty($agruparRes['error'])) {
            $this->setFlashMessage(
                'Evento atualizado. Agrupar não foi salvo: ' . $agruparRes['error'],
                'error'
            );
        } else {
            $this->setFlashMessage('Evento atualizado.', 'success');
        }
        $this->redirect($this->urlListaEvento(
            (int) ($evento['ano_letivo'] ?? 0),
            (int) ($_POST['bimestre'] ?? ($evento['bimestre'] ?? 0)),
            (int) ($_POST['regra'] ?? 0)
        ));
    }

    private function logarFalhaAtualizar(\Throwable $e): void
    {
        error_log(sprintf(
            'EventoAvaliativoAdminController::atualizar: %s: %s em %s:%d | %s',
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        ));
    }

    public function detalhe($id): void
    {
        if (!$this->permitido('visualizar') || !$this->exigirSchema()) {
            return;
        }
        $evento = $this->service->model()->findById((int) $id);
        if ($evento === null) {
            $this->setFlashMessage('Evento não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos');
            return;
        }
        $this->redirect($this->urlListaEvento(
            (int) ($evento['ano_letivo'] ?? 0),
            (int) ($evento['bimestre'] ?? 0),
            (int) ($_GET['regra'] ?? 0)
        ));
    }

    /**
     * JSON: contagens de vínculos do evento (sem dados de aluno), para a confirmação de exclusão.
     */
    public function vinculos($id): void
    {
        if (!$this->permitido('excluir', true) && !$this->permitido('visualizar', true)) {
            $this->json(['ok' => false, 'erro' => 'Sem permissão.'], 403);
            return;
        }
        if (!$this->service->model()->tabelasProntas()) {
            $this->json(['ok' => false, 'erro' => 'Módulo ainda não está pronto nesta escola.'], 422);
            return;
        }
        $res = $this->service->consultarVinculos((int) $id);
        if (empty($res['ok'])) {
            $this->json(['ok' => false, 'erro' => (string) ($res['error'] ?? 'Evento não encontrado.')], 404);
            return;
        }
        $this->json($res);
    }

    public function mover($id): void
    {
        $ajax = $this->pedidoAjaxMover();
        if ($ajax) {
            if (!$this->permitido('alterar', true)) {
                $this->json(['ok' => false, 'erro' => 'Sem permissão.'], 403);
                return;
            }
            if (!$this->service->model()->tabelasProntas()) {
                $this->json(['ok' => false, 'erro' => 'Módulo ainda não está pronto nesta escola.'], 422);
                return;
            }
        } elseif (!$this->permitido('alterar') || !$this->exigirSchema()) {
            return;
        }
        $id = (int) $id;
        $evento = $this->service->model()->findById($id);
        $voltar = $evento === null
            ? '/admin/eventos-avaliativos'
            : $this->urlListaEvento(
                (int) ($evento['ano_letivo'] ?? 0),
                (int) ($evento['bimestre'] ?? 0),
                (int) ($_POST['regra'] ?? 0)
            );
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            if ($ajax) {
                $this->json(['ok' => false, 'erro' => 'Token inválido. Tente novamente.'], 419);
                return;
            }
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect($voltar);
            return;
        }
        $res = $this->service->reposicionarEvento($id, (string) ($_POST['direcao'] ?? ''));
        if ($ajax) {
            if (empty($res['success'])) {
                $this->json(['ok' => false, 'erro' => (string) ($res['error'] ?? 'Não foi possível reposicionar o evento.')], 422);
                return;
            }
            $this->json(['ok' => true]);
            return;
        }
        if (empty($res['success'])) {
            $this->setFlashMessage((string) ($res['error'] ?? 'Não foi possível reposicionar o evento.'), 'error');
        }
        $this->redirect($voltar . '#evento-' . $id);
    }

    public function moverSubevento($id, $blocoId): void
    {
        $ajax = $this->pedidoAjaxMover();
        if ($ajax) {
            if (!$this->permitido('alterar', true)) {
                $this->json(['ok' => false, 'erro' => 'Sem permissão.'], 403);
                return;
            }
            if (!$this->service->model()->tabelasProntas()) {
                $this->json(['ok' => false, 'erro' => 'Módulo ainda não está pronto nesta escola.'], 422);
                return;
            }
        } elseif (!$this->permitido('alterar') || !$this->exigirSchema()) {
            return;
        }
        $id = (int) $id;
        $blocoId = (int) $blocoId;
        $evento = $this->service->model()->findById($id);
        $voltar = $evento === null
            ? '/admin/eventos-avaliativos'
            : $this->urlListaEvento(
                (int) ($evento['ano_letivo'] ?? 0),
                (int) ($evento['bimestre'] ?? 0),
                (int) ($_POST['regra'] ?? 0)
            );
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            if ($ajax) {
                $this->json(['ok' => false, 'erro' => 'Token inválido. Tente novamente.'], 419);
                return;
            }
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect($voltar);
            return;
        }
        $res = $this->service->reposicionarSubevento($id, $blocoId, (string) ($_POST['direcao'] ?? ''));
        if ($ajax) {
            if (empty($res['success'])) {
                $this->json(['ok' => false, 'erro' => (string) ($res['error'] ?? 'Não foi possível reposicionar o subevento.')], 422);
                return;
            }
            $this->json(['ok' => true]);
            return;
        }
        if (empty($res['success'])) {
            $this->setFlashMessage((string) ($res['error'] ?? 'Não foi possível reposicionar o subevento.'), 'error');
        }
        $this->redirect($voltar . '#evento-' . $id);
    }

    public function reordenar(): void
    {
        if (!$this->permitido('alterar', true)) {
            $this->json(['ok' => false, 'erro' => 'Sem permissão.'], 403);
            return;
        }
        if (!$this->service->model()->tabelasProntas()) {
            $this->json(['ok' => false, 'erro' => 'Módulo ainda não está pronto nesta escola.'], 422);
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['ok' => false, 'erro' => 'Token inválido. Tente novamente.'], 419);
            return;
        }

        $ano = (int) ($_POST['ano'] ?? 0);
        $bimestre = (int) ($_POST['bimestre'] ?? $_POST['periodo'] ?? 0);
        $ids = $this->extrairIdsOrdenadosDoPost();
        if ($ids === null) {
            $this->json(['ok' => false, 'erro' => 'Informe a ordem dos eventos.'], 422);
            return;
        }

        $res = $this->service->reordenarEventos($ano, $bimestre, $ids);
        if (empty($res['success'])) {
            $this->json(['ok' => false, 'erro' => (string) ($res['error'] ?? 'Não foi possível salvar a ordem.')], 422);
            return;
        }
        $this->json(['ok' => true]);
    }

    public function reordenarSubeventos($id): void
    {
        if (!$this->permitido('alterar', true)) {
            $this->json(['ok' => false, 'erro' => 'Sem permissão.'], 403);
            return;
        }
        if (!$this->service->model()->tabelasProntas()) {
            $this->json(['ok' => false, 'erro' => 'Módulo ainda não está pronto nesta escola.'], 422);
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['ok' => false, 'erro' => 'Token inválido. Tente novamente.'], 419);
            return;
        }

        $eventoId = (int) $id;
        $ids = $this->extrairIdsOrdenadosDoPost();
        if ($ids === null) {
            $this->json(['ok' => false, 'erro' => 'Informe a ordem dos subeventos.'], 422);
            return;
        }

        $res = $this->service->reordenarSubeventos($eventoId, $ids);
        if (empty($res['success'])) {
            $this->json(['ok' => false, 'erro' => (string) ($res['error'] ?? 'Não foi possível salvar a ordem.')], 422);
            return;
        }
        $this->json(['ok' => true]);
    }

    /**
     * @return list<int>|null
     */
    private function extrairIdsOrdenadosDoPost(): ?array
    {
        $brutos = $_POST['ids'] ?? null;
        if ($brutos === null || $brutos === '') {
            return null;
        }
        if (is_string($brutos)) {
            $decodificado = json_decode($brutos, true);
            if (!is_array($decodificado)) {
                return null;
            }
            $brutos = $decodificado;
        }
        if (!is_array($brutos) || $brutos === []) {
            return null;
        }
        $ids = [];
        foreach ($brutos as $valor) {
            $id = (int) $valor;
            if ($id <= 0) {
                return null;
            }
            $ids[] = $id;
        }
        return $ids;
    }

    private function pedidoAjaxMover(): bool
    {
        if ($this->isAjaxRequest()) {
            return true;
        }
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        return str_contains($accept, 'application/json');
    }

    public function excluir($id): void
    {
        if (!$this->permitido('excluir') || !$this->exigirSchema()) {
            return;
        }
        $id = (int) $id;
        $evento = $this->service->model()->findById($id);
        $voltar = $evento === null
            ? '/admin/eventos-avaliativos'
            : '/admin/eventos-avaliativos?ano=' . (int) ($evento['ano_letivo'] ?? 0) . '&periodo=' . (int) ($evento['bimestre'] ?? 0);
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect($voltar);
            return;
        }
        $user = $this->auth->getUser() ?? [];
        $senha = (string) ($_POST['senha_confirmacao'] ?? '');
        unset($_POST['senha_confirmacao']);
        if ($senha === '' || !$this->senhaConfereUsuarioLogado($senha)) {
            $this->setFlashMessage($senha === '' ? 'Informe sua senha para confirmar a exclusão.' : 'Senha incorreta.', 'error');
            $this->redirect($voltar);
            return;
        }
        $forcar = false;
        $pediuConfirmacao = !empty($_POST['forcar_exclusao']) || array_key_exists('confirmacao_texto', $_POST);
        if ($pediuConfirmacao) {
            $texto = (string) ($_POST['confirmacao_texto'] ?? '');
            if ($texto !== 'EXCLUIR') {
                $this->setFlashMessage('Digite EXCLUIR (em maiúsculas) para confirmar a exclusão.', 'error');
                $this->redirect($voltar);
                return;
            }
            $forcar = true;
        }
        $res = $this->service->excluir($id, (int) ($user['id'] ?? 0), $forcar);
        if (empty($res['success'])) {
            $this->setFlashMessage((string) ($res['error'] ?? 'Não foi possível excluir.'), 'error');
            $this->redirect($voltar);
            return;
        }
        $this->setFlashMessage('Evento desativado. Ele não aparece mais na lista; notas e histórico foram preservados.', 'success');
        $this->redirect($voltar);
    }

    public function excluirSubevento($id, $blocoId): void
    {
        if (!$this->permitido('excluir') || !$this->exigirSchema()) {
            return;
        }
        $id = (int) $id;
        $blocoId = (int) $blocoId;
        $evento = $this->service->model()->findById($id);
        $voltar = $evento === null
            ? '/admin/eventos-avaliativos'
            : $this->urlListaEvento(
                (int) ($evento['ano_letivo'] ?? 0),
                (int) ($evento['bimestre'] ?? 0),
                (int) ($_POST['regra'] ?? 0)
            );
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect($voltar);
            return;
        }
        $user = $this->auth->getUser() ?? [];
        $senha = (string) ($_POST['senha_confirmacao'] ?? '');
        unset($_POST['senha_confirmacao']);
        $encerraEvento = $this->service->exclusaoDoSubeventoEncerra($id, $blocoId);
        $forcar = false;
        if ($encerraEvento) {
            if ($senha === '' || !$this->senhaConfereUsuarioLogado($senha)) {
                $this->setFlashMessage($senha === '' ? 'Informe sua senha para confirmar a exclusão.' : 'Senha incorreta.', 'error');
                $this->redirect($voltar);
                return;
            }
            $consulta = $this->service->consultarVinculos($id);
            if (!empty($consulta['exige_confirmacao_forte'])) {
                if ((string) ($_POST['confirmacao_texto'] ?? '') !== 'EXCLUIR') {
                    $this->setFlashMessage('Digite EXCLUIR (em maiúsculas) para confirmar a exclusão.', 'error');
                    $this->redirect($voltar);
                    return;
                }
                $forcar = true;
            }
        }
        $res = $this->service->excluirSubevento($id, $blocoId, (int) ($user['id'] ?? 0), $encerraEvento, $forcar);
        if (empty($res['success'])) {
            $this->setFlashMessage((string) ($res['error'] ?? 'Não foi possível excluir o subevento.'), 'error');
            $this->redirect($voltar);
            return;
        }
        $mensagem = !empty($res['evento_encerrado'])
            ? 'Subevento excluído. O evento ficou sem datas e também foi excluído.'
            : 'Subevento excluído.';
        $this->setFlashMessage($mensagem, 'success');
        $this->redirect($voltar);
    }

    public function boletim(): void
    {
        if (!$this->boletimPermitido('visualizar')) {
            return;
        }
        $anoRaw = strtolower(trim((string) ($_REQUEST['ano'] ?? '0')));
        // Padrão: todos os anos. Filtro só quando o usuário escolhe um ano específico.
        $ano = ($anoRaw === '' || $anoRaw === '0' || $anoRaw === 'todos' || $anoRaw === 'all')
            ? 0
            : $this->anoNoCadastro((int) $anoRaw);
        $layout = new BoletimLayout();
        $flash = $this->getFlashMessage();
        $usuario = $this->auth->getUser();
        $this->viewWithLayout('admin', 'admin/eventos-avaliativos/boletim_lista', $this->dados([
            'title' => 'Boletim - EducaTudo',
            'current_page' => 'boletim-layout',
            'ano' => $ano,
            'anos' => $this->anosDoCadastro(),
            'itens' => $layout->listar($ano),
            'schema_pronto' => $layout->identidadePronta(),
            'pode_alterar' => $this->boletimPermitido('alterar', true),
            'pode_excluir' => $this->boletimPermitido('excluir', true),
            'pode_dev' => is_array($usuario) && (string) ($usuario['perfil_admin'] ?? '') === 'dev',
            'flash_status' => ($flash['type'] ?? '') === 'error' ? 'error' : (($flash['message'] ?? '') !== '' ? 'success' : ''),
            'flash_message' => (string) ($flash['message'] ?? ''),
        ]));
    }

    public function logsBoletim(): void
    {
        $user = $this->auth->getUser();
        if (!$user || ($user['perfil_admin'] ?? '') !== 'dev') {
            $this->json(['error' => 'Sem permissão.'], 403);
            return;
        }

        try {
            $logs = (new TrilhaCadastroService($this->db))->listar('boletins');
        } catch (\Throwable $e) {
            $this->json(['error' => 'Não foi possível ler os logs de boletim.'], 500);
            return;
        }

        $this->json(['success' => true, 'logs' => $logs]);
    }

    public function novoBoletim(): void
    {
        if (!$this->boletimPermitido('alterar')) {
            return;
        }
        $this->renderBoletimForm(null);
    }

    public function criarBoletim(): void
    {
        if (!$this->boletimPermitido('alterar')) {
            return;
        }
        $ano = $this->anoNoCadastro((int) ($_REQUEST['ano'] ?? 0));
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim/novo?ano=' . $ano);
            return;
        }
        $res = (new BoletimLayout())->criar($_POST);
        if (!$res['ok']) {
            $this->setFlashMessage($res['erro'], 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim/novo?ano=' . $ano);
            return;
        }
        $this->vincularVidaEscolarDoBoletim((int) $res['id']);
        $idNovo = (int) $res['id'];
        $abrirZero = !empty($_POST['abrir_quadro_zero']) || !empty($_GET['do_zero']);
        if ($abrirZero) {
            $this->setFlashMessage('Boletim criado. Monte colunas e cabeçalhos do zero.', 'success');
            $this->redirect('/admin/eventos-avaliativos/boletim/' . $idNovo . '/montar-do-zero');
            return;
        }
        $this->setFlashMessage('Boletim criado. Configure os Demonstrativos e as colunas no Montar quadro.', 'success');
        $this->redirect('/admin/eventos-avaliativos/boletim/' . $idNovo . '/montar-quadro');
    }

    public function dadosBoletim($id): void
    {
        if (!$this->boletimPermitido('alterar')) {
            return;
        }
        $item = (new BoletimLayout())->find((int) $id);
        if ($item === null) {
            $this->setFlashMessage('Boletim não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim');
            return;
        }
        $this->renderBoletimForm($item);
    }

    public function atualizarBoletim($id): void
    {
        if (!$this->boletimPermitido('alterar')) {
            return;
        }
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim/' . $id . '/dados');
            return;
        }
        $res = (new BoletimLayout())->atualizarCadastro($id, $_POST);
        if (!$res['ok']) {
            $this->setFlashMessage($res['erro'], 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim/' . $id . '/dados');
            return;
        }
        $this->vincularVidaEscolarDoBoletim($id);
        $this->setFlashMessage('Dados do boletim salvos.', 'success');
        $this->redirect('/admin/eventos-avaliativos/boletim/' . $id . '/dados');
    }

    public function excluirBoletim($id): void
    {
        if (!$this->boletimPermitido('excluir')) {
            return;
        }
        $id = (int) $id;
        $layout = new BoletimLayout();
        if (!$layout->identidadePronta()) {
            $this->setFlashMessage('Rode a migration 2026_10_28_boletim_layouts_varios.sql no painel Master antes de excluir.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim?ano=' . $this->anoNoCadastro((int) ($_REQUEST['ano'] ?? 0)));
            return;
        }
        $item = $layout->find($id);
        $ano = $item === null ? $this->anoNoCadastro((int) ($_REQUEST['ano'] ?? 0)) : (int) $item['ano_letivo'];
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim?ano=' . $ano);
            return;
        }
        if ($item === null) {
            $this->setFlashMessage('Boletim não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim?ano=' . $ano);
            return;
        }
        $layout->excluir($id);
        $this->setFlashMessage('Boletim excluído.', 'success');
        $this->redirect('/admin/eventos-avaliativos/boletim?ano=' . $ano);
    }

    public function layoutBoletim($id): void
    {
        if (!$this->boletimPermitido('visualizar')) {
            return;
        }
        $layout = new BoletimLayout();
        $item = $layout->find((int) $id);
        if ($item === null) {
            $this->setFlashMessage('Boletim não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim');
            return;
        }
        $ano = (int) $item['ano_letivo'];
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/eventos-avaliativos/boletim', $this->dados([
            'title' => 'Layout do boletim - EducaTudo',
            'current_page' => 'boletim-layout',
            'boletim_id' => (int) $item['id'],
            'boletim_nome' => (string) $item['nome'],
            'boletim_finalidade' => (string) $item['finalidade'],
            'ano' => $ano,
            'catalogo' => $layout->catalogo($ano),
            'linhas' => $item['linhas'],
            'formula_final_media' => (string) $item['formula_final_media'],
            'variaveis_media' => $layout->variaveisMedia($ano),
            'schema_pronto' => true,
            'identidade_pronta' => $layout->identidadePronta(),
            'flash_status' => ($flash['type'] ?? '') === 'error' ? 'error' : (($flash['message'] ?? '') !== '' ? 'success' : ''),
            'flash_message' => (string) ($flash['message'] ?? ''),
        ]));
    }

    public function salvarBoletim($id): void
    {
        if (!$this->boletimPermitido('alterar')) {
            return;
        }
        $id = (int) $id;
        $layout = new BoletimLayout();
        $item = $layout->find($id);
        if ($item === null) {
            $this->setFlashMessage('Boletim não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim');
            return;
        }
        $ano = (int) $item['ano_letivo'];
        $voltar = '/admin/eventos-avaliativos/boletim/' . $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect($voltar);
            return;
        }
        $linhas = is_array($_POST['linhas'] ?? null) ? $_POST['linhas'] : [];
        if ($layout->filtrar($ano, $linhas) === []) {
            $this->setFlashMessage('Dê um nome à linha e marque ao menos uma coluna.', 'error');
            $this->redirect($voltar);
            return;
        }
        $formula = $layout->normalizarFormulaMedia($ano, (string) ($_POST['formula_final_media'] ?? ''));
        if (!$formula['ok']) {
            $this->setFlashMessage($formula['erro'], 'error');
            $this->redirect($voltar);
            return;
        }
        if (!$layout->salvarDoBoletim($id, $linhas, $formula['formula'])) {
            $this->setFlashMessage('Não foi possível salvar o layout.', 'error');
            $this->redirect($voltar);
            return;
        }
        $this->setFlashMessage('Layout do boletim salvo.', 'success');
        $this->redirect($voltar);
    }

    /**
     * Abre o builder do boletim (Demonstrativos + Eventos + colunas/cabeçalhos).
     */
    public function montarQuadroBoletim($id): void
    {
        if (!$this->boletimPermitido('alterar')) {
            return;
        }
        $id = (int) $id;
        $layout = new BoletimLayout();
        $item = $layout->find($id);
        if ($item === null) {
            $this->setFlashMessage('Boletim não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim');
            return;
        }
        $ano = (int) ($item['ano_letivo'] ?? 0);
        $svc = new BoletimVisaoImpressaoService();
        // Builder editável: Demonstrativos de notas + eventos avulsos + fórmula.
        $res = $svc->prepararMontarQuadro($id);
        if (empty($res['ok']) || (int) ($res['regra_id'] ?? 0) <= 0) {
            $this->setFlashMessage((string) ($res['erro'] ?? 'Não foi possível abrir o quadro de impressão.'), 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim?ano=' . $ano);
            return;
        }
        $regraId = (int) $res['regra_id'];
        $q = http_build_query([
            'regra_id' => $regraId,
            'voltar' => 'boletim-layout',
            'ano_letivo' => $ano,
            'quadro' => 'impressao',
            'layout_id' => $id,
        ]);
        $this->redirect('/admin/boletim-configuracao/assistente?' . $q);
    }

    /**
     * Abre o builder livre para montar colunas e cabeçalhos do zero.
     */
    public function montarQuadroLivreBoletim($id): void
    {
        if (!$this->boletimPermitido('alterar')) {
            return;
        }
        $id = (int) $id;
        $layout = new BoletimLayout();
        $item = $layout->find($id);
        if ($item === null) {
            $this->setFlashMessage('Boletim não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim');
            return;
        }
        $ano = (int) ($item['ano_letivo'] ?? 0);
        $svc = new BoletimVisaoImpressaoService();
        $res = $svc->prepararQuadroLivre($id);
        if (empty($res['ok']) || (int) ($res['regra_id'] ?? 0) <= 0) {
            $this->setFlashMessage((string) ($res['erro'] ?? 'Não foi possível abrir o quadro livre.'), 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim?ano=' . $ano);
            return;
        }
        $regraId = (int) $res['regra_id'];
        $q = http_build_query([
            'regra_id' => $regraId,
            'voltar' => 'boletim-layout',
            'ano_letivo' => $ano,
            'quadro' => 'impressao',
            'layout_id' => $id,
        ]);
        $this->redirect('/admin/boletim-configuracao/assistente?' . $q);
    }

    /**
     * Aplica o print Santa Maria (PP/PU/PE/MU/FAL) usando os demonstrativos do ano.
     */
    public function aplicarPrintSantaMariaBoletim($id): void
    {
        if (!$this->boletimPermitido('alterar')) {
            return;
        }
        $id = (int) $id;
        $layout = new BoletimLayout();
        $item = $layout->find($id);
        if ($item === null) {
            $this->setFlashMessage('Boletim não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim');
            return;
        }
        $ano = (int) ($item['ano_letivo'] ?? 0);
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim?ano=' . $ano);
            return;
        }
        $svc = new BoletimVisaoImpressaoService();
        $res = $svc->aplicarPrintSantaMaria($id);
        if (empty($res['ok']) || (int) ($res['regra_id'] ?? 0) <= 0) {
            $this->setFlashMessage((string) ($res['erro'] ?? 'Não foi possível aplicar o print Santa Maria.'), 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim?ano=' . $ano);
            return;
        }
        $msg = 'Print Santa Maria aplicado (PP/PU/PE → MU). Revise as fontes por bimestre e salve.';
        if (!empty($res['aviso'])) {
            $msg .= ' ' . (string) $res['aviso'];
        }
        $this->setFlashMessage($msg, 'success');
        $q = http_build_query([
            'regra_id' => (int) $res['regra_id'],
            'voltar' => 'boletim-layout',
            'ano_letivo' => $ano,
            'quadro' => 'santa-maria',
            'layout_id' => $id,
        ]);
        $this->redirect('/admin/boletim-configuracao/assistente?' . $q);
    }

    /**
     * Tela intermediária: puxar colunas de um Demonstrativo de notas.
     */
    public function puxarDemonstrativoBoletim($id): void
    {
        if (!$this->boletimPermitido('alterar')) {
            return;
        }
        $id = (int) $id;
        $layout = new BoletimLayout();
        $item = $layout->find($id);
        if ($item === null) {
            $this->setFlashMessage('Boletim não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim');
            return;
        }
        $ano = (int) ($item['ano_letivo'] ?? 0);
        $svc = new BoletimVisaoImpressaoService();
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/eventos-avaliativos/boletim_puxar_demonstrativo', $this->dados([
            'title' => 'Puxar do Demonstrativo - EducaTudo',
            'current_page' => 'boletim-layout',
            'boletim_id' => $id,
            'boletim_nome' => (string) ($item['nome'] ?? ''),
            'ano' => $ano,
            'demonstrativos' => $svc->listarDemonstrativosDoAno($ano),
            'flash_status' => ($flash['type'] ?? '') === 'error' ? 'error' : (($flash['message'] ?? '') !== '' ? 'success' : ''),
            'flash_message' => (string) ($flash['message'] ?? ''),
        ]));
    }

    public function puxarDemonstrativoBoletimExecutar($id): void
    {
        if (!$this->boletimPermitido('alterar')) {
            return;
        }
        $id = (int) $id;
        $layout = new BoletimLayout();
        $item = $layout->find($id);
        $ano = (int) ($item['ano_letivo'] ?? 0);
        if ($item === null) {
            $this->setFlashMessage('Boletim não encontrado.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim');
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim/' . $id . '/puxar-demonstrativo');
            return;
        }
        $fonteId = (int) ($_POST['regra_notas_id'] ?? 0);
        $svc = new BoletimVisaoImpressaoService();
        $res = $svc->puxarDoDemonstrativo($id, $fonteId);
        if (empty($res['ok']) || (int) ($res['regra_id'] ?? 0) <= 0) {
            $this->setFlashMessage((string) ($res['erro'] ?? 'Não foi possível puxar o demonstrativo.'), 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim/' . $id . '/puxar-demonstrativo');
            return;
        }
        $this->setFlashMessage('Colunas do demonstrativo copiadas. Ajuste e salve a visão de impressão.', 'success');
        $q = http_build_query([
            'regra_id' => (int) $res['regra_id'],
            'voltar' => 'boletim-layout',
            'ano_letivo' => $ano,
            'quadro' => 'impressao',
            'layout_id' => $id,
        ]);
        $this->redirect('/admin/boletim-configuracao/assistente?' . $q);
    }

    /**
     * @param array<string,mixed>|null $item
     */
    private function renderBoletimForm(?array $item): void
    {
        $layout = new BoletimLayout();
        if (!$layout->identidadePronta()) {
            $this->setFlashMessage('Rode a migration 2026_10_28_boletim_layouts_varios.sql no painel Master antes de criar outro boletim.', 'error');
            $this->redirect('/admin/eventos-avaliativos/boletim');
            return;
        }
        $ano = (int) ($item['ano_letivo'] ?? $this->anoNoCadastro((int) ($_GET['ano'] ?? 0)));
        $flash = $this->getFlashMessage();
        $doZero = $item === null && (
            !empty($_GET['do_zero']) || strtolower(trim((string) ($_GET['do_zero'] ?? ''))) === '1'
        );
        $this->viewWithLayout('admin', 'admin/eventos-avaliativos/boletim_form', $this->dados([
            'title' => ($item ? 'Editar boletim' : 'Novo boletim') . ' - EducaTudo',
            'current_page' => 'boletim-layout',
            'item' => $item,
            'ano' => $ano,
            'anos' => $this->anosDoCadastro($ano, $item !== null),
            'materias' => $this->materiasDoBoletim(),
            'series' => $this->seriesDoBoletim(),
            'turmas' => $this->turmasDoBoletim(),
            'regras_academicas' => $this->regrasDoBoletim((int) ($item['regra_academica_id'] ?? 0)),
            'so_regra' => (new \App\Modulos\RegrasAcademicas\Models\RegraAcademica())->boletimPronto(),
            'abrir_quadro_zero' => $doZero || $item === null,
            'flash_status' => ($flash['type'] ?? '') === 'error' ? 'error' : (($flash['message'] ?? '') !== '' ? 'success' : ''),
            'flash_message' => (string) ($flash['message'] ?? ''),
        ]));
    }

    private function anoNoCadastro(int $pedido): int
    {
        $anos = PeriodoLetivo::anosCadastrados();
        if ($anos === []) {
            return ($pedido >= 2000 && $pedido <= 2100) ? $pedido : (int) date('Y');
        }
        if (in_array($pedido, $anos, true)) {
            return $pedido;
        }
        return $anos[0];
    }

    /**
     * @return list<int>
     */
    private function anosDoCadastro(int $anoAtual = 0, bool $incluirAtual = false): array
    {
        $anos = PeriodoLetivo::anosCadastrados();
        if ($incluirAtual && $anoAtual > 0 && !in_array($anoAtual, $anos, true)) {
            $anos[] = $anoAtual;
            rsort($anos);
        }
        if ($anos === []) {
            $fallback = ($anoAtual >= 2000 && $anoAtual <= 2100) ? $anoAtual : (int) date('Y');
            return [$fallback];
        }
        return $anos;
    }

    private function vincularVidaEscolarDoBoletim(int $boletimId): void
    {
        if ($boletimId <= 0) {
            return;
        }
        try {
            $item = (new BoletimLayout())->find($boletimId);
            $ano = (int) ($item['ano_letivo'] ?? 0);
            if ($item === null || $ano <= 0 || (string) ($item['finalidade'] ?? '') !== 'oficial' || (int) ($item['ativo'] ?? 0) !== 1) {
                return;
            }
            $usuario = $this->auth->getUser();
            (new \App\Modulos\VidaEscolar\Services\VidaEscolarService())->garantirFichasDoLayoutOficial(
                $ano,
                [],
                is_array($usuario) ? $usuario : []
            );
        } catch (\Throwable $e) {
            error_log('Vida escolar ao salvar boletim #' . $boletimId . ': ' . $e->getMessage());
        }
    }

    private function boletimPermitido(string $acao, bool $apenasConsulta = false): bool
    {
        if ($apenasConsulta) {
            $user = $this->auth->getUser();
            $permissions = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user ?? []);
            return \App\Core\AdminPermissionMatrix::can($permissions, 'configuracao_boletim', $acao);
        }
        return $this->enforceAdminPermissionKey('configuracao_boletim', $acao, false);
    }

    /**
     * @return list<array{id:int,nome:string,eh_rotulo:bool}>
     */
    private function materiasDoBoletim(): array
    {
        $saida = [];
        try {
            foreach ((new \App\Dominio\Escola\Models\ComponenteCurricular())->getOficiaisParaMatriz(true) as $componente) {
                $id = (int) ($componente['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $saida[] = [
                    'id' => $id,
                    'nome' => (string) ($componente['nome'] ?? ''),
                    'eh_rotulo' => !empty($componente['eh_rotulo']),
                ];
            }
        } catch (\Throwable $e) {
            return [];
        }
        usort($saida, static fn (array $a, array $b): int => strcmp($a['nome'], $b['nome']));
        return $saida;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function seriesDoBoletim(): array
    {
        try {
            return \App\Core\Database::getInstance()->fetchAll(
                'SELECT s.id, s.nome, c.nome AS curso_nome
                 FROM serie s
                 LEFT JOIN curso c ON c.id = s.curso_id
                 WHERE s.ativo = 1
                 ORDER BY c.nome ASC, s.nome ASC
                 LIMIT 300'
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function turmasDoBoletim(): array
    {
        try {
            return \App\Core\Database::getInstance()->fetchAll(
                'SELECT t.id, t.nome, t.ano_letivo, s.nome AS serie_nome
                 FROM turmas t
                 LEFT JOIN serie s ON s.id = t.serie_id
                 WHERE t.ativo = 1 OR t.ativo IS NULL
                 ORDER BY t.ano_letivo DESC, t.nome ASC
                 LIMIT 800'
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    /**
     * @return list<array<string,mixed>>
     */
    private function regrasDoBoletim(int $incluirId = 0): array
    {
        try {
            $model = new \App\Modulos\RegrasAcademicas\Models\RegraAcademica();
            $lista = $model->getAll(['ativo' => 1]);
            if ($incluirId <= 0) {
                return $lista;
            }
            foreach ($lista as $regra) {
                if ((int) ($regra['id'] ?? 0) === $incluirId) {
                    return $lista;
                }
            }
            $extra = $model->findById($incluirId);
            if ($extra !== null) {
                $lista[] = $extra;
            }
            return $lista;
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function listaRegras(string $flashStatus, string $flashMessage): void
    {
        $anoAtual = (int) date('Y');
        $pedido = (int) ($_GET['ano_lista'] ?? 0);
        $anoFiltro = ($pedido >= 2000 && $pedido <= 2100) ? $pedido : 0;
        $anos = $this->anosDoCadastro($anoFiltro > 0 ? $anoFiltro : $anoAtual, true);
        if (!in_array($anoAtual, $anos, true)) {
            $anos[] = $anoAtual;
            rsort($anos);
        }
        $cursos = (new \App\Dominio\Escola\Models\ClassRoom())->getCursosNovo() ?: [];
        $pedidoCurso = (int) ($_GET['curso_id'] ?? 0);
        $cursoFiltro = 0;
        $cursoNome = '';
        foreach ($cursos as $curso) {
            $cursoId = (int) ($curso['id'] ?? 0);
            if ($pedidoCurso > 0 && $cursoId === $pedidoCurso) {
                $cursoFiltro = $cursoId;
                $cursoNome = (string) ($curso['nome'] ?? '');
                break;
            }
        }
        $regras = new RegraAcademica();
        $itens = [];
        if ($regras->schemaPronto()) {
            // Só regras ativas: inativas ficam no histórico de Regras de Aprovação.
            $consulta = ['ativo' => 1];
            if ($anoFiltro > 0) {
                $consulta['ano_letivo'] = $anoFiltro;
            }
            if ($cursoFiltro > 0) {
                $consulta['curso_id'] = $cursoFiltro;
            }
            $itens = $regras->getAll($consulta);
        }
        $filtrosAtivos = 0;
        if ($anoFiltro > 0) {
            $filtrosAtivos++;
        }
        if ($cursoFiltro > 0) {
            $filtrosAtivos++;
        }
        $this->viewWithLayout('admin', 'admin/eventos-avaliativos/lista', $this->dados([
            'title' => 'Regras de nota - EducaTudo',
            'itens' => $itens,
            'schema_pronto' => $regras->schemaPronto(),
            'ano_padrao' => $anoAtual,
            'ano_filtro' => $anoFiltro,
            'ano_atual' => $anoAtual,
            'filtros_ativos' => $filtrosAtivos,
            'anos' => $anos,
            'cursos' => $cursos,
            'curso_filtro' => $cursoFiltro,
            'curso_nome' => $cursoNome,
            'flash_status' => $flashStatus,
            'flash_message' => $flashMessage,
        ]));
    }

    /**
     * @param array<string,mixed> $extra
     * @return array<string,mixed>
     */
    private function dados(array $extra): array
    {
        return array_merge([
            'user' => $this->auth->getUser(),
            'current_page' => 'eventos-avaliativos',
            'csrf_token' => $this->generateCsrfToken(),
        ], $extra);
    }

    private function urlListaEvento(int $ano, int $periodo, int $regra = 0): string
    {
        $url = '/admin/eventos-avaliativos?ano=' . $ano . '&periodo=' . $periodo;
        if ($regra > 0) {
            $url .= '&regra=' . $regra;
        }

        return $url;
    }

    /**
     * @param list<int> $materiasEscopo
     * @return array<string,mixed>
     */
    private function dadosAgrupar(int $ano, int $bimestre, array $materiasEscopo = []): array
    {
        try {
            return (new AgrupamentoLinhaDemonstrativoService())->dadosParaFormulario($ano, $bimestre, $materiasEscopo);
        } catch (\Throwable $e) {
            return [
                'disponivel' => false,
                'motivo' => 'Não foi possível carregar o agrupamento.',
                'demonstrativo_id' => 0,
                'demonstrativo_nome' => '',
                'assistente_url' => '',
                'grupo' => [
                    'ativo' => false,
                    'nome' => '',
                    'modo' => 'media',
                    'materias_ids' => [],
                    'aplicar_em' => 'boletim',
                    'arredondamento' => 'todos',
                    'exemplo_sem_filhas' => false,
                    'agrupamento_id' => 0,
                ],
                'familias' => [],
                'familias_titulo' => [],
                'tem_ajuste_peca' => false,
            ];
        }
    }

    /**
     * @param array<string,mixed> $post
     * @return array{error?:string}
     */
    private function salvarAgruparDoPost(array $post): array
    {
        if (empty($post['grupo_linha_enviar'])) {
            return [];
        }
        $ano = (int) ($post['ano_letivo'] ?? 0);
        $bimestre = (int) ($post['bimestre'] ?? 0);
        try {
            $res = (new AgrupamentoLinhaDemonstrativoService())->salvarDoPost($ano, $bimestre, $post);
        } catch (\Throwable $e) {
            return ['error' => 'Falha ao salvar o agrupamento.'];
        }
        if (!empty($res['skipped'])) {
            return [];
        }
        if (empty($res['success'])) {
            return ['error' => (string) ($res['error'] ?? 'Não foi possível salvar o agrupamento.')];
        }

        return [];
    }

    private function exigirSchema(): bool
    {
        if ($this->service->model()->tabelasProntas()) {
            return true;
        }
        $this->setFlashMessage('Rode a migration 2026_10_26_eventos_avaliativos.sql no painel Master.', 'error');
        $this->redirect('/admin/eventos-avaliativos');
        return false;
    }

    private function senhaConfereUsuarioLogado(string $senha): bool
    {
        $senha = trim($senha);
        if ($senha === '') {
            return false;
        }
        $user = $this->auth->getUser();
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) {
            return false;
        }
        $row = $this->db->fetch(
            'SELECT senha_hash FROM usuarios WHERE id = :id LIMIT 1',
            ['id' => $uid]
        );
        if (!$row || empty($row['senha_hash'])) {
            return false;
        }

        return password_verify($senha, (string) $row['senha_hash']);
    }

    private function permitido(string $acao, bool $apenasConsulta = false): bool
    {
        if ($apenasConsulta) {
            $user = $this->auth->getUser();
            $permissions = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user ?? []);
            return \App\Core\AdminPermissionMatrix::can($permissions, 'provas_online', $acao);
        }
        return $this->enforceAdminPermissionKey('provas_online', $acao, false);
    }
}
}
