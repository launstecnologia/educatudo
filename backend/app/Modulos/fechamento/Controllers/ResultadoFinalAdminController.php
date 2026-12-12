<?php

namespace App\Modulos\Fechamento\Controllers;

use App\Painel\Admin\Controllers\AdminBaseController;
/**
 * EducaTudo - Resultados finais: fechamento, documentos oficiais e relatórios.
 */


use App\Models\Education\ComponenteCurricular;
use App\Services\DocumentoOficialService;
use App\Models\Education\ResultadoAcademico;
use App\Services\ResultadoHomologacaoService;

if (!class_exists(__NAMESPACE__ . '\\ResultadoFinalAdminController', false)) {
class ResultadoFinalAdminController extends AdminBaseController
{
    private function homologacao(): ResultadoHomologacaoService
    {
        return new ResultadoHomologacaoService();
    }

    private function documentos(): DocumentoOficialService
    {
        return new DocumentoOficialService($this->homologacao());
    }

    public function index(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
        $this->redirect('/admin/fechamento' . ($qs !== '' ? '?' . $qs : ''));
    }

    public function turma($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $this->redirect($this->urlTurma((int) $turmaId));
    }

    public function homologar($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'alterar', false)) {
            return;
        }
        $turmaId = (int) $turmaId;
        $voltar = $this->urlTurma($turmaId);
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $anoLetivo = \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao((int) $turmaId, $_POST);
        [$periodoTipo, $periodoNumero] = $this->periodoDoPost();
        $ids = [];
        foreach ((array) ($_POST['aluno_ids'] ?? []) as $id) {
            $ids[] = (int) $id;
        }
        $todos = !empty($_POST['homologar_todos']);
        $result = $this->homologacao()->homologarTurma(
            $turmaId,
            $anoLetivo,
            $periodoTipo,
            $periodoNumero,
            (int) ($this->auth->getUser()['id'] ?? 0),
            $todos ? [] : $ids,
            $todos
        );
        if (empty($result['success'])) {
            $this->setFlashMessage($result['error'] ?? 'Não foi possível homologar.', 'error');
        } else {
            $this->setFlashMessage(
                'Homologados: ' . (int) ($result['homologados'] ?? 0)
                . ' · ignorados: ' . (int) ($result['ignorados'] ?? 0) . '.',
                'success'
            );
        }
        $this->redirect($voltar);
    }

    public function reabrir($resultadoId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'excluir', false)) {
            return;
        }
        $resultadoId = (int) $resultadoId;
        $doc = $this->homologacao()->model()->findById($resultadoId);
        $voltar = $doc ? $this->urlTurma((int) $doc['turma_id'], (int) $doc['ano_letivo'], (string) $doc['periodo_tipo'], (int) $doc['periodo_numero']) : '/admin/resultados-finais';
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $result = $this->homologacao()->reabrir(
            $resultadoId,
            (int) ($this->auth->getUser()['id'] ?? 0),
            (string) ($_POST['motivo'] ?? '')
        );
        $this->setFlashMessage($result['error'] ?? 'Falha', 'error');
        $this->redirect($voltar);
    }

    public function especial($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'alterar', false)) {
            return;
        }
        $turmaId = (int) $turmaId;
        $voltar = $this->urlTurma($turmaId);
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $input = $_POST;
        $input['turma_id'] = $turmaId;
        $input['ano_letivo'] = \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao((int) $turmaId, $_POST);
        $result = $this->homologacao()->salvarEspecial($input, (int) ($this->auth->getUser()['id'] ?? 0));
        $this->setFlashMessage($result['success'] ? 'Situação especial registrada.' : ($result['error'] ?? 'Falha'), $result['success'] ? 'success' : 'error');
        $this->redirect($voltar);
    }

    public function excluirEspecial($turmaId, $id): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'excluir', false)) {
            return;
        }
        $voltar = $this->urlTurma((int) $turmaId);
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $this->homologacao()->model()->excluirEspecial((int) $id, (int) $turmaId);
        $this->setFlashMessage('Situação especial removida.', 'success');
        $this->redirect($voltar);
    }

    public function ficha($alunoId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $alunoId = (int) $alunoId;
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        [$periodoTipo, $periodoNumero] = $this->periodoDaRequest();
        if ($turmaId <= 0) {
            $aluno = $this->db->fetch('SELECT turma_id FROM alunos WHERE id = :id LIMIT 1', ['id' => $alunoId]);
            $turmaId = (int) ($aluno['turma_id'] ?? 0);
        }
        $anoLetivo = \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao($turmaId, $_GET);
        $payload = $this->documentos()->montarFicha($alunoId, $turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        if (!$payload) {
            $this->setFlashMessage('Não foi possível montar a ficha deste aluno.', 'error');
            $this->redirect($turmaId > 0 ? $this->urlTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero) : '/admin/resultados-finais');
            return;
        }
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/resultados-finais/ficha', [
            'title' => 'Ficha Individual - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'resultados-finais',
            'payload' => $payload,
            'aluno_id' => $alunoId,
            'turma_id' => $turmaId,
            'ano_letivo' => $anoLetivo,
            'periodo_tipo' => $periodoTipo,
            'periodo_numero' => $periodoNumero,
            'csrf_token' => $this->generateCsrfToken(),
            'flash_status' => $flash['type'] === 'success' ? 'success' : ($flash['message'] ? 'error' : ''),
            'flash_message' => $flash['message'] ?? '',
        ]);
    }

    public function fichaPdf($alunoId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $alunoId = (int) $alunoId;
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        if ($turmaId <= 0) {
            $aluno = $this->db->fetch('SELECT turma_id FROM alunos WHERE id = :id LIMIT 1', ['id' => $alunoId]);
            $turmaId = (int) ($aluno['turma_id'] ?? 0);
        }
        $anoLetivo = \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao($turmaId, $_GET);
        try {
            $this->prepararSaidaPdf();
            $emitido = $this->documentos()->emitirFicha(
                $alunoId,
                $turmaId,
                $anoLetivo,
                (string) ($_GET['periodo_tipo'] ?? 'ano'),
                (int) ($_GET['periodo_numero'] ?? 0),
                (int) ($this->auth->getUser()['id'] ?? 0),
                $this->config ?? null
            );
            $this->outputPdf($emitido['html'], 'ficha_individual_' . (int) $alunoId . '.pdf', $emitido['orientacao'], $emitido['papel'] ?? 'A4', $alunoId, 'Ficha do aluno');
        } catch (\Throwable $e) {
            $this->abortarSaidaPdf();
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/students/' . (int) $alunoId);
        }
    }

    public function ata($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $turmaId = (int) $turmaId;
        $anoLetivo = \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao((int) $turmaId, $_GET);
        [$periodoTipo, $periodoNumero] = $this->periodoDaRequest();
        $preview = $this->homologacao()->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/resultados-finais/ata', [
            'title' => 'Ata de Resultados Finais - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'resultados-finais',
            'preview' => $preview,
            'ano_letivo' => $anoLetivo,
            'periodo_tipo' => $periodoTipo,
            'periodo_numero' => $periodoNumero,
            'csrf_token' => $this->generateCsrfToken(),
            'flash_status' => $flash['type'] === 'success' ? 'success' : ($flash['message'] ? 'error' : ''),
            'flash_message' => $flash['message'] ?? '',
        ]);
    }

    public function ataPdf($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        try {
            $this->prepararSaidaPdf();
            $emitido = $this->documentos()->emitirAta(
                (int) $turmaId,
                \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao((int) $turmaId, $_GET),
                (string) ($_GET['periodo_tipo'] ?? 'ano'),
                (int) ($_GET['periodo_numero'] ?? 0),
                (int) ($this->auth->getUser()['id'] ?? 0),
                $this->config ?? null
            );
            $this->outputPdf($emitido['html'], 'ata_resultados_turma_' . (int) $turmaId . '.pdf', $emitido['orientacao'], $emitido['papel'] ?? 'A4');
        } catch (\Throwable $e) {
            $this->abortarSaidaPdf();
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($this->urlTurma((int) $turmaId));
        }
    }

    public function ataConselhoPdf($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        try {
            $this->prepararSaidaPdf();
            $emitido = $this->documentos()->emitirAtaCompleta(
                (int) $turmaId,
                \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao((int) $turmaId, $_GET),
                (string) ($_GET['periodo_tipo'] ?? 'ano'),
                (int) ($_GET['periodo_numero'] ?? 0),
                (int) ($this->auth->getUser()['id'] ?? 0),
                $this->config ?? null,
                false
            );
            $this->outputPdf(
                $emitido['html'],
                'ata_conselho_turma_' . (int) $turmaId . '.pdf',
                $emitido['orientacao'] !== '' ? $emitido['orientacao'] : 'landscape',
                $emitido['papel'] ?? 'A4'
            );
        } catch (\Throwable $e) {
            $this->abortarSaidaPdf();
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($this->urlTurma((int) $turmaId));
        }
    }

    public function ataConselhoExcel($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        try {
            $planilha = $this->documentos()->planilhaAtaCompleta(
                (int) $turmaId,
                \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao((int) $turmaId, $_GET),
                (string) ($_GET['periodo_tipo'] ?? 'ano'),
                (int) ($_GET['periodo_numero'] ?? 0),
                $this->config ?? null
            );
            $this->abortarSaidaPdf();
            $nome = $this->nomeArquivoPdf((string) ($planilha['nome'] ?? 'ata-conselho.xlsx'));
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $nome . '"');
            header('Content-Length: ' . strlen((string) $planilha['bytes']));
            echo $planilha['bytes'];
            exit;
        } catch (\Throwable $e) {
            $this->abortarSaidaPdf();
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($this->urlTurma((int) $turmaId));
        }
    }

    public function ataItinerarioPdf($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        try {
            $this->prepararSaidaPdf();
            \App\Modulos\ModelosDocumentos\Services\AtaCompletaTurmaService::exigirDisponivel();
            $contextos = $this->contextosAtaItinerario((int) $turmaId);
            $html = (new \App\Modulos\ModelosDocumentos\Services\AtaCompletaTurmaService())->htmlLista($contextos);
            $html = str_replace('<!--LOGO-->', (string) ($contextos[0]['logo_html'] ?? ''), $html);
            $this->outputPdf($html, 'ata_itinerario_turma_' . (int) $turmaId . '.pdf', 'landscape', 'A4');
        } catch (\Throwable $e) {
            $this->abortarSaidaPdf();
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($this->urlTurma((int) $turmaId));
        }
    }

    public function ataItinerarioExcel($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        try {
            \App\Modulos\ModelosDocumentos\Services\AtaCompletaTurmaService::exigirDisponivel();
            $contextos = $this->contextosAtaItinerario((int) $turmaId);
            $bytes = (new \App\Modulos\ModelosDocumentos\Services\AtaCompletaTurmaService())->xlsxLista($contextos);
            $turma = (string) ($contextos[0]['turma_nome'] ?? 'turma');
            $slug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $turma));
            $slug = trim($slug, '-');
            if ($slug === '') {
                $slug = 'turma-' . (int) $turmaId;
            }
            $this->abortarSaidaPdf();
            $nome = $this->nomeArquivoPdf('ata-itinerario-' . $slug . '.xlsx');
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $nome . '"');
            header('Content-Length: ' . strlen($bytes));
            echo $bytes;
            exit;
        } catch (\Throwable $e) {
            $this->abortarSaidaPdf();
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($this->urlTurma((int) $turmaId));
        }
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function contextosAtaItinerario(int $turmaId): array
    {
        $contextos = (new \App\Modulos\Boletim26Colag\Services\Boletim26ColagService())->contextosAtaItinerario(
            $turmaId,
            \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao((int) $turmaId, $_GET)
        );
        $logo = '';
        try {
            $logo = (new \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService($this->db))
                ->logoHtmlInstitucional(null, $this->config ?? null);
        } catch (\Throwable $e) {
            $logo = '';
        }
        foreach ($contextos as $i => $contexto) {
            $contextos[$i]['logo_html'] = $logo;
        }

        return $contextos;
    }

    public function boletimPdf($alunoId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $alunoId = (int) $alunoId;
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        if ($turmaId <= 0) {
            $aluno = $this->db->fetch('SELECT turma_id FROM alunos WHERE id = :id LIMIT 1', ['id' => $alunoId]);
            $turmaId = (int) ($aluno['turma_id'] ?? 0);
        }
        try {
            $this->prepararSaidaPdf();
            $emitido = $this->documentos()->emitirBoletim(
                $alunoId,
                $turmaId,
                \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao((int) $turmaId, $_GET),
                (string) ($_GET['periodo_tipo'] ?? 'ano'),
                (int) ($_GET['periodo_numero'] ?? 0),
                (int) ($this->auth->getUser()['id'] ?? 0),
                $this->config ?? null
            );
            $this->outputPdf($emitido['html'], 'boletim_oficial_' . (int) $alunoId . '.pdf', $emitido['orientacao'], $emitido['papel'] ?? 'A4', $alunoId, 'Boletim');
        } catch (\Throwable $e) {
            $this->abortarSaidaPdf();
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/students/' . (int) $alunoId);
        }
    }

    public function relatorios(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $svc = $this->homologacao();
        $anos = $svc->model()->anosLetivosTurmas();
        $anoLetivo = isset($_GET['ano_letivo']) && $_GET['ano_letivo'] !== ''
            ? (int) $_GET['ano_letivo']
            : \App\Core\PeriodoLetivo::anoEmCurso();
        if (!in_array($anoLetivo, $anos, true)) {
            $anoLetivo = (int) ($anos[0] ?? date('Y'));
        }
        [$periodoTipo, $periodoNumero] = $this->periodoDaRequest();
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        $tipo = (string) ($_GET['tipo'] ?? 'relatorio_fechamento');
        if (!isset(ResultadoAcademico::DOCUMENTO_TIPOS[$tipo]) || !str_starts_with($tipo, 'relatorio_')) {
            $tipo = 'relatorio_fechamento';
        }
        $turmas = $svc->model()->turmasAtivas($anoLetivo);
        $linhas = [];
        $preview = null;
        if ($turmaId > 0) {
            $preview = $svc->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
            $linhas = $this->documentos()->filtrarRelatorio($preview['linhas'], $tipo);
        }
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/resultados-finais/relatorios', [
            'title' => 'Relatórios acadêmicos - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'resultados-finais',
            'anos' => $anos,
            'ano_letivo' => $anoLetivo,
            'periodo_tipo' => $periodoTipo,
            'periodo_numero' => $periodoNumero,
            'turma_id' => $turmaId,
            'tipo' => $tipo,
            'turmas' => $turmas,
            'preview' => $preview,
            'linhas' => $linhas,
            'csrf_token' => $this->generateCsrfToken(),
            'flash_status' => $flash['type'] === 'success' ? 'success' : ($flash['message'] ? 'error' : ''),
            'flash_message' => $flash['message'] ?? '',
        ]);
    }

    public function relatorioPdf(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        $tipo = (string) ($_GET['tipo'] ?? 'relatorio_fechamento');
        if ($turmaId <= 0) {
            $this->setFlashMessage('Selecione uma turma.', 'error');
            $this->redirect('/admin/resultados-finais/relatorios');
            return;
        }
        try {
            $this->prepararSaidaPdf();
            $emitido = $this->documentos()->emitirRelatorio(
                $tipo,
                $turmaId,
                \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao((int) $turmaId, $_GET),
                (string) ($_GET['periodo_tipo'] ?? 'ano'),
                (int) ($_GET['periodo_numero'] ?? 0),
                (int) ($this->auth->getUser()['id'] ?? 0),
                $this->config ?? null
            );
            $this->outputPdf($emitido['html'], $tipo . '_turma_' . $turmaId . '.pdf', $emitido['orientacao'], $emitido['papel'] ?? 'A4');
        } catch (\Throwable $e) {
            $this->abortarSaidaPdf();
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/resultados-finais/relatorios?turma_id=' . $turmaId);
        }
    }

    public function relatorioCsv(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        $tipo = (string) ($_GET['tipo'] ?? 'relatorio_fechamento');
        if (!isset(ResultadoAcademico::DOCUMENTO_TIPOS[$tipo]) || !str_starts_with($tipo, 'relatorio_')) {
            $tipo = 'relatorio_fechamento';
        }
        $anoLetivo = \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao((int) $turmaId, $_GET);
        [$periodoTipo, $periodoNumero] = $this->periodoDaRequest();
        if ($turmaId <= 0) {
            $this->setFlashMessage('Selecione uma turma.', 'error');
            $this->redirect('/admin/resultados-finais/relatorios');
            return;
        }
        $preview = $this->homologacao()->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $linhas = $this->documentos()->filtrarRelatorio($preview['linhas'], $tipo);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $this->nomeArquivoPdf($tipo . '_turma_' . $turmaId . '.csv') . '"');
        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($out, ['Aluno', 'RA', 'Média', 'Frequência', 'Situação', 'Status', 'Pendências'], ';');
        foreach ($linhas as $linha) {
            $media = $linha['avaliado']['media_final'] ?? '';
            $freq = $linha['frequencia']['percentual'] ?? '';
            fputcsv($out, [
                $this->csvCelula((string) ($linha['aluno']['nome'] ?? '')),
                $this->csvCelula((string) ($linha['aluno']['ra'] ?? '')),
                is_numeric($media) ? number_format((float) $media, 2, ',', '') : '',
                is_numeric($freq) ? number_format((float) $freq, 1, ',', '') : '',
                $linha['rotulo'] ?? '',
                $linha['status'] ?? '',
                implode(' | ', $linha['pendencias'] ?? []),
            ], ';');
        }
        fclose($out);
        exit;
    }

    public function layouts(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $model = $this->homologacao()->model();
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/resultados-finais/layouts', [
            'title' => 'Layouts dos documentos - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'layouts_documentos',
            'tipos' => \App\Modulos\ModelosDocumentos\Services\AtaCompletaTurmaService::disponivel()
                ? ResultadoAcademico::DOCUMENTO_TIPOS
                : array_diff_key(ResultadoAcademico::DOCUMENTO_TIPOS, ['ata_completa' => true]),
            'escolhidos' => $model->listarLayoutsEscola(),
            'modelos' => $this->documentos()->modelosDisponiveis(),
            'config' => $model->getConfigFechamento(),
            'csrf_token' => $this->generateCsrfToken(),
            'flash_status' => $flash['type'] === 'success' ? 'success' : ($flash['message'] ? 'error' : ''),
            'flash_message' => $flash['message'] ?? '',
        ]);
    }

    public function salvarLayouts(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'alterar', false)) {
            return;
        }
        if (!$this->csrfOuRedirect('/admin/resultados-finais/layouts')) {
            return;
        }
        $model = $this->homologacao()->model();
        $layouts = is_array($_POST['layouts'] ?? null) ? $_POST['layouts'] : [];
        // Defeito 9: "Padrão" (vazio) apaga a escolha; só se grava modelo do próprio tipo.
        $modelos = $this->documentos()->modelosDisponiveis();
        foreach ($layouts as $tipo => $codigo) {
            $gravar = \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService::codigoParaGravarEmLayouts((string) $tipo, (string) $codigo, $modelos);
            if ($gravar === '') {
                $model->limparLayout((string) $tipo);
            } elseif ($gravar !== null) {
                $model->salvarLayout((string) $tipo, $gravar);
            }
        }
        $model->salvarConfigFechamento([
            'exigir_conselho' => !empty($_POST['exigir_conselho']),
            'exigir_frequencia' => !empty($_POST['exigir_frequencia']),
            'exigir_notas' => !empty($_POST['exigir_notas']),
        ], (int) ($this->auth->getUser()['id'] ?? 0));
        $this->setFlashMessage('Layouts e regras de fechamento salvos.', 'success');
        $this->redirect('/admin/resultados-finais/layouts');
    }

    /**
     * @return array{0:string,1:int}
     */
    private function periodoDaRequest(): array
    {
        $tipo = (string) ($_GET['periodo_tipo'] ?? 'ano');
        if (!isset(ResultadoAcademico::PERIODO_TIPOS[$tipo])) {
            $tipo = 'ano';
        }
        $numero = (int) ($_GET['periodo_numero'] ?? 0);
        if ($tipo === 'ano') {
            $numero = 0;
        }
        return [$tipo, $numero];
    }

    /**
     * @return array{0:string,1:int}
     */
    private function periodoDoPost(): array
    {
        $tipo = (string) ($_POST['periodo_tipo'] ?? 'ano');
        if (!isset(ResultadoAcademico::PERIODO_TIPOS[$tipo])) {
            $tipo = 'ano';
        }
        $numero = (int) ($_POST['periodo_numero'] ?? 0);
        if ($tipo === 'ano') {
            $numero = 0;
        }
        return [$tipo, $numero];
    }

    private function urlTurma(int $turmaId, ?int $ano = null, ?string $tipo = null, ?int $numero = null): string
    {
        $qs = array_filter([
            'ano_letivo' => $ano ?? ($_GET['ano_letivo'] ?? $_POST['ano_letivo'] ?? null),
            'periodo_tipo' => $tipo ?? ($_GET['periodo_tipo'] ?? $_POST['periodo_tipo'] ?? 'ano'),
            'periodo_numero' => $numero ?? ($_GET['periodo_numero'] ?? $_POST['periodo_numero'] ?? 0),
        ], static fn ($v) => $v !== null && $v !== '');
        return '/admin/fechamento/turma/' . $turmaId . ($qs ? ('?' . http_build_query($qs)) : '');
    }

    private function csrfOuRedirect(string $voltar): bool
    {
        if ($this->verifyCsrfToken($_POST['_token'] ?? '')) {
            return true;
        }
        $this->setFlashMessage('Token inválido. Tente novamente.', 'error');
        $this->redirect($voltar);
        return false;
    }

    private function nomeArquivoPdf(string $filename): string
    {
        $limpo = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
        return (is_string($limpo) && $limpo !== '') ? $limpo : 'documento.pdf';
    }

    private function csvCelula(string $valor): string
    {
        if ($valor !== '' && preg_match('/^[=+\-@\t\r]/', $valor)) {
            return "'" . $valor;
        }
        return $valor;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function componentesCatalogo(): array
    {
        try {
            return (new ComponenteCurricular())->getAll(false) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function prepararSaidaPdf(): void
    {
        ini_set('display_errors', '0');
        if (ob_get_level() === 0) {
            ob_start();
        }
    }

    private function abortarSaidaPdf(): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
    }

    private function outputPdf(string $html, string $filename, string $orientation = 'portrait', string $paper = 'A4', int $alunoId = 0, string $titulo = ''): void
    {
        $orientation = $orientation === 'landscape' ? 'landscape' : 'portrait';
        $paper = strtoupper($paper) === 'A5' ? 'A5' : 'A4';
        $old = ini_get('display_errors');
        ini_set('display_errors', '0');
        try {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            $options = new \Dompdf\Options();
            $options->set('isHtml5ParserEnabled', true);
            $options->set('isRemoteEnabled', false);
            $options->set('defaultFont', 'DejaVu Sans');
            $chroot = defined('BASE_PATH') ? (BASE_PATH . '/storage') : null;
            if (is_string($chroot) && is_dir($chroot)) {
                $options->setChroot($chroot);
            }
            $pdfFolha = (new \App\Modulos\ModelosDocumentos\Services\GeradorPdfFolhaService())->gerarSeFolhaOficial($html);
            if (is_string($pdfFolha)) {
                $this->arquivarPdfAluno($alunoId, $titulo, $filename, $pdfFolha);
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="' . $this->nomeArquivoPdf($filename) . '"');
                echo $pdfFolha;
                exit;
            }
            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper($paper, $orientation);
            \App\Modulos\ModelosDocumentos\Services\GeradorPdfFolhaService::configurarRodapeDompdf($dompdf);
            $dompdf->render();
            $bin = $dompdf->output();
            $this->arquivarPdfAluno($alunoId, $titulo, $filename, $bin);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $this->nomeArquivoPdf($filename) . '"');
            echo $bin;
            exit;
        } finally {
            ini_set('display_errors', (string) $old);
        }
    }

    private function arquivarPdfAluno(int $alunoId, string $titulo, string $filename, string $bin): void
    {
        if ($alunoId <= 0 || $bin === '') {
            return;
        }
        try {
            $user = $this->auth->getUser() ?: [];
            (new \App\Modulos\VidaEscolar\Services\ArquivoPdfAlunoService($this->db))->guardar(
                $alunoId,
                $titulo === 'Ficha do aluno' ? 'ficha' : 'boletim',
                $titulo !== '' ? $titulo : 'Documento',
                $bin,
                $filename,
                (int) ($user['id'] ?? 0) ?: null,
                (string) ($user['nome'] ?? ''),
                $this->config ?? null
            );
        } catch (\Throwable $e) {
            error_log('Resultado final arquivar PDF: ' . $e->getMessage());
        }
    }
}
}

if (!class_exists('ResultadoFinalAdminController', false) && class_exists(__NAMESPACE__ . '\\ResultadoFinalAdminController', false)) {
    class_alias(__NAMESPACE__ . '\\ResultadoFinalAdminController', 'ResultadoFinalAdminController');
}
