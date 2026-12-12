<?php

namespace App\Modulos\Fechamento\Controllers;
/**
 * EducaTudo - Painel de Fechamento, homologações e documentos do período.
 */


use App\Modulos\Boletim26Colag\Services\Boletim26ColagService;
use App\Modulos\Boletim26Colag\Services\PacoteSerieColagService;
use App\Modulos\Fechamento\Services\ApoioDigitacaoFechamentoService;
use App\Modulos\Fechamento\Services\FechamentoMaquinaEstados;
use App\Modulos\Fechamento\Services\FechamentoService;
use App\Modulos\Fechamento\Services\ImpressaoLoteFechamentoService;

if (!class_exists(__NAMESPACE__ . '\\FechamentoAdminController', false)) {
class FechamentoAdminController extends \App\Controllers\Admin\AdminBaseController
{
    private function service(): FechamentoService
    {
        return new FechamentoService();
    }

    private function podeAlterarResultadosFinais(): bool
    {
        $user = $this->auth->getUser() ?? [];
        $permissions = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user);
        return \App\Core\AdminPermissionMatrix::can($permissions, 'resultados_finais', 'alterar');
    }

    public function index(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $svc = $this->service();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $anoLetivo = $this->anoDaRequest($anos);
        [$periodoTipo, $periodoNumero] = $this->periodoDaRequest();
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        $flash = $this->getFlashMessage();

        $this->viewWithLayout('admin', 'admin/fechamento/index', [
            'title' => 'Fechamento - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'fechamento',
            'anos' => $anos,
            'ano_letivo' => $anoLetivo,
            'periodo_tipo' => $periodoTipo,
            'periodo_numero' => $periodoNumero,
            'turma_id' => $turmaId,
            'turmas' => $svc->homologacao()->model()->turmasAtivas($anoLetivo),
            'schema_pronto' => $svc->model()->schemaPronto(),
            'simular_regra_id' => $this->simularRegraId(),
            'pode_alterar' => $this->podeAlterarResultadosFinais(),
            'csrf_token' => $this->generateCsrfToken(),
            'flash_status' => $flash['type'] === 'success' ? 'success' : ($flash['message'] ? 'error' : ''),
            'flash_message' => $flash['message'] ?? '',
        ]);
    }

    /**
     * Só leitura: quem passa a ter "Notas incompletas" com a regra do componente sem nota
     * (Item 0-C). Contagem pedida antes do deploy da regra; não grava nada.
     */
    public function notasIncompletas(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $svc = $this->service();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $anoLetivo = $this->anoDaRequest($anos);

        $this->viewWithLayout('admin', 'admin/fechamento/notas-incompletas', [
            'title' => 'Componente sem nota - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'fechamento',
            'anos' => $anos,
            'ano_letivo' => $anoLetivo,
            'contagem' => $svc->homologacao()->contagemComponenteSemNota($anoLetivo),
        ]);
    }

    /** Decisões 21 e 25: alunos em risco no ano (permissão "Ver alunos em risco"). */
    public function alunosEmRisco(): void
    {
        if (!$this->enforceAdminPermissionKey(\App\Modulos\Fechamento\Services\RiscoAcademicoService::permissao(), 'visualizar', false)) {
            return;
        }
        $permissoes = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser(\App\Core\Database::getInstance(), (array) $this->auth->getUser());
        $svc = $this->service();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $anoLetivo = $this->anoDaRequest($anos);
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        $motivo = (string) ($_GET['motivo'] ?? '');
        $turmas = $svc->homologacao()->model()->turmasAtivas($anoLetivo);
        $risco = new \App\Modulos\Fechamento\Services\RiscoAcademicoService($svc->homologacao());

        $this->viewWithLayout('admin', 'admin/fechamento/risco', [
            'title' => 'Alunos em risco - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'fechamento',
            'anos' => $anos,
            'ano_letivo' => $anoLetivo,
            'turmas' => $turmas,
            'turma_id' => $turmaId,
            'motivo' => $motivo,
            'alunos' => $risco->doAno($anoLetivo, $turmaId > 0 ? [$turmaId] : [], $motivo),
            // Decisão 29: turmas com o ano encerrado não entram no aviso; a tela explica.
            'encerradas' => array_values(array_filter(
                array_map(static fn (array $t): int => (int) ($t['id'] ?? 0), $turmaId > 0 ? [['id' => $turmaId]] : $turmas),
                static fn (int $id): bool => $id > 0 && $risco->anoEncerrado($id, $anoLetivo)
            )),
            'professor_liberado' => \App\Core\LayoutHelper::get(\App\Modulos\Fechamento\Services\RiscoAcademicoService::CHAVE_PROFESSOR, '0') === '1',
            'pode_alterar' => \App\Core\AdminPermissionMatrix::can($permissoes, \App\Modulos\Fechamento\Services\RiscoAcademicoService::permissao(), 'alterar'),
            'csrf_token' => $this->generateCsrfToken(),
            'flash' => $this->getFlashMessage(),
        ]);
    }

    /** Decisão 25: a escola liga ou desliga o aviso para os professores (só as turmas e matérias de cada um). */
    public function liberarRiscoProfessor(): void
    {
        if (!$this->exigePadraoEduca()) {
            return;
        }
        if (!$this->enforceAdminPermissionKey(\App\Modulos\Fechamento\Services\RiscoAcademicoService::permissao(), 'alterar', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada. Tente de novo.', 'error');
            $this->redirect(URL . '/admin/fechamento/risco');
            return;
        }
        $valor = isset($_POST['professor_alunos_risco']) ? '1' : '0';
        \App\Core\Database::getInstance()->query(
            'INSERT INTO config_layout (config_key, config_value) VALUES (:chave, :valor)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)',
            ['chave' => \App\Modulos\Fechamento\Services\RiscoAcademicoService::CHAVE_PROFESSOR, 'valor' => $valor]
        );
        \App\Core\LayoutHelper::invalidateCache();
        \App\Core\Logger::info('Aviso de risco para professores ' . ($valor === '1' ? 'ligado' : 'desligado') . ' pelo usuário ' . (int) ($this->auth->getUser()['id'] ?? 0));
        $this->setFlashMessage($valor === '1' ? 'Professores passam a ver os alunos em risco das turmas e matérias deles.' : 'Aviso de risco desligado para os professores.', 'success');
        $this->redirect(URL . '/admin/fechamento/risco');
    }

    /**
     * Decisões 24 e 28: prazos de lançamento do ano (o que vale em cada período) e as exceções
     * por turma e matéria. Ver: quem tem "Liberar lançamento depois do prazo" (padrão:
     * coordenação e direção). Gravar exceção: ação "alterar" da mesma permissão.
     */
    public function prazos(): void
    {
        if (!$this->exigePadraoEduca()) {
            return;
        }
        $chave = \App\Modulos\Fechamento\Services\PrazoLancamentoService::PERMISSAO_EXCECAO;
        if (!$this->enforceAdminPermissionKey($chave, 'visualizar', false)) {
            return;
        }
        $permissoes = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser(\App\Core\Database::getInstance(), (array) $this->auth->getUser());
        $svc = $this->service();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $anoLetivo = $this->anoDaRequest($anos);
        $info = \App\Core\PeriodoLetivo::doAno($anoLetivo);
        $periodos = [];
        for ($n = 1, $q = \App\Core\PeriodoLetivo::quantidade((string) $info['tipo']); $n <= $q; $n++) {
            $periodos[$n] = \App\Core\PeriodoLetivo::prazo($anoLetivo, $n) + [
                'rotulo' => \App\Modulos\Fechamento\Services\ResultadoHomologacaoService::rotuloDoPeriodo((string) $info['tipo'], $n),
            ];
        }
        $turmasPrazo = $svc->homologacao()->model()->turmasAtivas($anoLetivo);
        $this->viewWithLayout('admin', 'admin/fechamento/prazos', [
            'title' => 'Prazos de lançamento - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'fechamento',
            'anos' => $anos,
            'ano_letivo' => $anoLetivo,
            'periodos' => $periodos,
            'turmas' => $turmasPrazo,
            'materias_por_turma' => $this->materiasDasTurmasDoPrazo($turmasPrazo),
            'excecoes' => (new \App\Modulos\Fechamento\Services\PrazoLancamentoService())->excecoesDoAno($anoLetivo),
            'pode_alterar' => \App\Core\AdminPermissionMatrix::can($permissoes, $chave, 'alterar'),
            'csrf_token' => $this->generateCsrfToken(),
            'flash' => $this->getFlashMessage(),
            'hoje' => date('Y-m-d'),
        ]);
    }

    /**
     * Escopo do Item 2: prazos de lançamento e aviso aos professores só existem na escola com o padrão
     * Educa. Na escola sem ele, a rota volta ao Fechamento, como se não existisse.
     */
    private function exigePadraoEduca(): bool
    {
        if (\App\Core\PadraoEduca::ativo()) {
            return true;
        }
        $this->redirect(URL . '/admin/fechamento');

        return false;
    }

    /**
     * @param list<array<string,mixed>> $turmas
     * @return array<int, list<array{id:int,nome:string}>>
     */
    private function materiasDasTurmasDoPrazo(array $turmas): array
    {
        $vida = new \App\Modulos\VidaEscolar\Models\VidaEscolar();
        $prazos = new \App\Modulos\Fechamento\Services\PrazoLancamentoService();

        return \App\Modulos\Fechamento\Services\PrazoLancamentoService::materiasPorTurma(
            $turmas,
            static fn (int $turmaId): array => $vida->componentesDaTurma($turmaId),
            static fn (int $maeId): array => $prazos->filhasDaMateria($maeId)
        );
    }

    public function criarExcecaoPrazo(): void
    {
        if (!$this->exigePadraoEduca()) {
            return;
        }
        $chave = \App\Modulos\Fechamento\Services\PrazoLancamentoService::PERMISSAO_EXCECAO;
        if (!$this->enforceAdminPermissionKey($chave, 'alterar', false)) {
            return;
        }
        $ano = (int) ($_POST['ano_letivo'] ?? 0);
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada. Tente de novo.', 'error');
            $this->redirect(URL . '/admin/fechamento/prazos?ano_letivo=' . $ano);
            return;
        }
        $turmaExc = (int) ($_POST['turma_id'] ?? 0);
        $porTurma = $this->materiasDasTurmasDoPrazo([['id' => $turmaExc]]);
        if ($turmaExc > 0 && !\App\Modulos\Fechamento\Services\PrazoLancamentoService::materiaDaTurma($porTurma, $turmaExc, (int) ($_POST['materia_id'] ?? 0))) {
            $this->setFlashMessage('Essa matéria não está na matriz da turma escolhida.', 'error');
            $this->redirect(URL . '/admin/fechamento/prazos?ano_letivo=' . $ano);
            return;
        }
        $r = (new \App\Modulos\Fechamento\Services\PrazoLancamentoService())->criarExcecao([
            'turma_id' => (int) ($_POST['turma_id'] ?? 0),
            'materia_id' => (int) ($_POST['materia_id'] ?? 0),
            'ano_letivo' => $ano,
            'periodo_numero' => (int) ($_POST['periodo_numero'] ?? 0),
            'ate' => (string) ($_POST['ate'] ?? ''),
            'motivo' => (string) ($_POST['motivo'] ?? ''),
        ], (int) ($this->auth->getUser()['id'] ?? 0));
        $this->setFlashMessage((string) $r['message'], !empty($r['success']) ? 'success' : 'error');
        $this->redirect(URL . '/admin/fechamento/prazos?ano_letivo=' . $ano);
    }

    public function revogarExcecaoPrazo(): void
    {
        if (!$this->exigePadraoEduca()) {
            return;
        }
        $chave = \App\Modulos\Fechamento\Services\PrazoLancamentoService::PERMISSAO_EXCECAO;
        if (!$this->enforceAdminPermissionKey($chave, 'alterar', false)) {
            return;
        }
        $ano = (int) ($_POST['ano_letivo'] ?? 0);
        if ($this->validateCsrf((string) ($_POST['csrf_token'] ?? ''))) {
            (new \App\Modulos\Fechamento\Services\PrazoLancamentoService())->revogarExcecao((int) ($_POST['id'] ?? 0), (int) ($this->auth->getUser()['id'] ?? 0));
            $this->setFlashMessage('Exceção revogada.', 'success');
        }
        $this->redirect(URL . '/admin/fechamento/prazos?ano_letivo=' . $ano);
    }

    public function painelLista(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', true)) {
            return;
        }
        $svc = $this->service();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $anoLetivo = $this->anoDaRequest($anos);
        [$periodoTipo, $periodoNumero] = $this->periodoDaRequest();
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        $paineis = $svc->painel($anoLetivo, $periodoTipo, $periodoNumero, $turmaId);
        $lote = (new ImpressaoLoteFechamentoService())->resumo($paineis);
        $loteQs = http_build_query([
            'ano_letivo' => $anoLetivo,
            'periodo_tipo' => $periodoTipo,
            'periodo_numero' => $periodoNumero,
            'turma_id' => $turmaId,
        ]);
        $homologadas = (int) ($lote['homologadas'] ?? 0);
        $total = (int) ($lote['total_turmas'] ?? 0);
        ob_start();
        $ano_letivo = $anoLetivo;
        $periodo_tipo = $periodoTipo;
        $periodo_numero = $periodoNumero;
        $pode_alterar = $this->podeAlterarResultadosFinais();
        $csrf_token = $this->generateCsrfToken();
        include __DIR__ . '/../Views/admin/_painel_linhas.php';
        $html = ob_get_clean();

        $this->json([
            'html' => $html ?: '',
            'lote' => [
                'pode' => !empty($lote['pode']),
                'titulo' => !empty($lote['pode'])
                    ? 'Gerar a consolidação final das turmas homologadas'
                    : ('Homologue todas as turmas deste filtro para gerar a consolidação final (' . $homologadas . ' de ' . $total . ').'),
                'href' => (defined('URL') ? URL : '') . '/admin/fechamento/impressao-lote?' . $loteQs,
            ],
        ]);
    }

    public function turma($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $turmaId = (int) $turmaId;
        $svc = $this->service();
        $model = $svc->homologacao()->model();
        $anos = $model->anosLetivosTurmas();
        $anoTurma = $model->anoDaTurma($turmaId);
        $anoLetivo = isset($_GET['ano_letivo'])
            ? $this->anoDaRequest($anos)
            : ($anoTurma > 0 ? $anoTurma : $this->anoDaRequest($anos));
        [$periodoTipo, $periodoNumero] = $this->periodoDaRequest();
        $alinhado = $model->alinharTurmaAoAnoLetivo($turmaId, $anoLetivo);
        if ((int) $alinhado['turma_id'] !== $turmaId || (int) $alinhado['ano_letivo'] !== $anoLetivo) {
            $this->redirect($this->urlTurma(
                (int) $alinhado['turma_id'],
                (int) $alinhado['ano_letivo'],
                $periodoTipo,
                $periodoNumero
            ));
            return;
        }
        $preview = $svc->homologacao()->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        if ($this->podeAlterarResultadosFinais() && $svc->concluirSeAlunosHomologados(
            $turmaId,
            $anoLetivo,
            $periodoTipo,
            $periodoNumero,
            $preview,
            (int) ($this->auth->getUser()['id'] ?? 0)
        )) {
            $preview = $svc->homologacao()->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        }
        $fechamento = $svc->model()->findVigente($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $historico = $fechamento ? $svc->model()->listarHistorico((int) $fechamento['id']) : [];
        $especiais = $model->listarEspeciaisTurma($turmaId, $anoLetivo);
        $componentes = [];
        try {
            $componentes = $this->componentesDaMatrizDaTurma((int) ($preview['turma']['matriz_curricular_id'] ?? 0));
            if ($componentes === []) {
                $componentes = (new \App\Models\Education\ComponenteCurricular())->getAll(false) ?: [];
            }
        } catch (\Throwable $e) {
            $componentes = [];
        }
        $flash = $this->getFlashMessage();

        $this->viewWithLayout('admin', 'admin/fechamento/turma', [
            'title' => 'Fechamento da turma - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'fechamento',
            'anos' => $anos,
            'ano_letivo' => $anoLetivo,
            'periodo_tipo' => $periodoTipo,
            'periodo_numero' => $periodoNumero,
            'turma_id' => $turmaId,
            'preview' => $preview,
            'fechamento' => $fechamento,
            'historico' => $historico,
            'especiais' => $especiais,
            'componentes' => $componentes,
            'csrf_token' => $this->generateCsrfToken(),
            'flash_status' => $flash['type'] === 'success' ? 'success' : ($flash['message'] ? 'error' : ''),
            'flash_message' => $flash['message'] ?? '',
        ]);
    }

    /**
     * @return list<array{id:int,nome:string}>
     */
    private function componentesDaMatrizDaTurma(int $matrizId): array
    {
        if ($matrizId <= 0) {
            return [];
        }
        try {
            $componentes = (new \App\Models\Education\MatrizCurricular())->getComponentes($matrizId);
        } catch (\Throwable $e) {
            return [];
        }

        $saida = [];
        foreach ($componentes as $item) {
            $id = (int) ($item['materia_id'] ?? 0);
            $nome = trim((string) ($item['materia_nome'] ?? ''));
            if ($id <= 0 || $nome === '' || isset($saida[$id])) {
                continue;
            }
            $saida[$id] = ['id' => $id, 'nome' => $nome];
        }

        return array_values($saida);
    }

    public function iniciar($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'alterar', false)) {
            return;
        }
        $turmaId = (int) $turmaId;
        [$anoLetivo, $periodoTipo, $periodoNumero] = $this->anoPeriodoDoPostTurma($turmaId);
        $voltar = $this->urlTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $result = $this->service()->transitar(
            $turmaId,
            $anoLetivo,
            $periodoTipo,
            $periodoNumero,
            FechamentoMaquinaEstados::EM_FECHAMENTO,
            (int) ($this->auth->getUser()['id'] ?? 0)
        );
        $this->setFlashMessage(
            $result['success'] ? 'Fechamento iniciado.' : ($result['error'] ?? 'Falha'),
            $result['success'] ? 'success' : 'error'
        );
        $this->redirect($voltar);
    }

    public function reabrir($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'alterar', false)) {
            return;
        }
        $turmaId = (int) $turmaId;
        [$anoLetivo, $periodoTipo, $periodoNumero] = $this->anoPeriodoDoPostTurma($turmaId);
        $voltar = $this->urlTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $result = $this->service()->transitar(
            $turmaId,
            $anoLetivo,
            $periodoTipo,
            $periodoNumero,
            FechamentoMaquinaEstados::ABERTO,
            (int) ($this->auth->getUser()['id'] ?? 0),
            'Reabertura: conferência com pendências, sem iniciar o fechamento.'
        );
        $this->setFlashMessage(
            $result['success'] ? 'Período voltou para aberto. Conferir turma não inicia o fechamento.' : ($result['error'] ?? 'Falha'),
            $result['success'] ? 'success' : 'error'
        );
        $this->redirect($voltar);
    }

    public function homologar($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'alterar', false)) {
            return;
        }
        $turmaId = (int) $turmaId;
        if ($turmaId <= 0) {
            $this->setFlashMessage('Turma inválida no homologar. Abra a turma pelo painel e tente de novo.', 'error');
            $this->redirect('/admin/fechamento');
            return;
        }
        [$anoLetivo, $periodoTipo, $periodoNumero] = $this->anoPeriodoDoPostTurma($turmaId);
        $voltar = (($_POST['origem'] ?? '') === 'painel')
            ? $this->urlPainel()
            : $this->urlTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $ids = [];
        foreach ((array) ($_POST['aluno_ids'] ?? []) as $id) {
            $ids[] = (int) $id;
        }
        $todos = !empty($_POST['homologar_todos']);
        $result = $this->service()->homologacao()->homologarTurma(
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
        } elseif (!empty($result['periodo_concluido']) && (int) ($result['homologados'] ?? 0) === 0) {
            $this->setFlashMessage('Os alunos já estavam homologados. O período foi homologado.', 'success');
        } else {
            $this->setFlashMessage(
                'Homologados: ' . (int) ($result['homologados'] ?? 0)
                . ' · ignorados: ' . (int) ($result['ignorados'] ?? 0) . '.',
                'success'
            );
        }
        $this->redirect($voltar);
    }

    public function homologarTodos(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'alterar', false)) {
            return;
        }
        $voltar = $this->urlPainel();
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        set_time_limit(180);

        $svc = $this->service();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $anoLetivo = (int) ($_POST['ano_letivo'] ?? 0);
        if (!in_array($anoLetivo, $anos, true)) {
            $anoLetivo = $this->anoDaRequest($anos);
        }
        [$periodoTipo, $periodoNumero] = $this->periodoDoPost();
        $turmaFiltro = (int) ($_POST['turma_id'] ?? 0);
        $paineis = $svc->painel($anoLetivo, $periodoTipo, $periodoNumero, $turmaFiltro);
        $usuarioId = (int) ($this->auth->getUser()['id'] ?? 0);

        $homologadas = 0;
        $jaHomologadas = 0;
        $falhas = [];
        foreach ($paineis as $painel) {
            $tid = (int) ($painel['turma']['id'] ?? 0);
            $nome = trim((string) ($painel['turma']['nome'] ?? ''));
            if ($nome === '') {
                $nome = 'Turma ' . $tid;
            }
            if ($tid <= 0) {
                continue;
            }
            if (!empty($painel['travado']) || FechamentoMaquinaEstados::estaTravado((string) ($painel['status'] ?? ''))) {
                $jaHomologadas++;
                continue;
            }
            $result = $svc->homologacao()->homologarTurma(
                $tid,
                $anoLetivo,
                $periodoTipo,
                $periodoNumero,
                $usuarioId,
                [],
                true
            );
            if (!empty($result['success'])) {
                $homologadas++;
                continue;
            }
            $falhas[] = $nome . ': ' . (string) ($result['error'] ?? 'não foi possível homologar');
        }

        if ($paineis === []) {
            $this->setFlashMessage('Nenhuma turma neste filtro.', 'error');
        } elseif ($homologadas === 0 && $falhas === []) {
            $this->setFlashMessage('Todas as turmas deste filtro já estão homologadas.', 'success');
        } elseif ($falhas !== []) {
            $this->setFlashMessage(
                $homologadas . ' turma(s) homologada(s). ' . implode(' ', array_slice($falhas, 0, 3)),
                $homologadas > 0 ? 'success' : 'error'
            );
        } else {
            $texto = $homologadas . ' turma(s) homologada(s).';
            if ($jaHomologadas > 0) {
                $texto .= ' ' . $jaHomologadas . ' já estavam homologadas.';
            }
            $this->setFlashMessage($texto, 'success');
        }
        $this->redirect($voltar);
    }

    public function retificar($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'excluir', false)) {
            return;
        }
        $turmaId = (int) $turmaId;
        [$anoLetivo, $periodoTipo, $periodoNumero] = $this->anoPeriodoDoPostTurma($turmaId);
        $voltar = $this->urlTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $result = $this->service()->retificar(
            $turmaId,
            $anoLetivo,
            $periodoTipo,
            $periodoNumero,
            (int) ($this->auth->getUser()['id'] ?? 0),
            (string) ($_POST['justificativa'] ?? '')
        );
        $this->setFlashMessage(
            $result['success']
                ? 'Retificação registrada. O snapshot homologado foi preservado; o período vigente está aberto para correção oficial.'
                    . (!empty($result['aviso']) ? ' ' . $result['aviso'] : '')
                : ($result['error'] ?? 'Falha'),
            $result['success'] ? (!empty($result['aviso']) ? 'warning' : 'success') : 'error'
        );
        $this->redirect($voltar);
    }

    public function homologacoes(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $svc = $this->service();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $anoLetivo = $this->anoDaRequest($anos);
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        $registros = $svc->model()->listarLivro($anoLetivo, $turmaId);
        $historicos = [];
        foreach ($registros as $reg) {
            $fid = (int) ($reg['id'] ?? 0);
            if ($fid > 0) {
                $historicos[$fid] = $svc->model()->listarHistorico($fid);
            }
        }
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/fechamento/homologacoes', [
            'title' => 'Homologações - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'homologacoes',
            'anos' => $anos,
            'ano_letivo' => $anoLetivo,
            'turma_id' => $turmaId,
            'turmas' => $svc->homologacao()->model()->turmasAtivas($anoLetivo),
            'registros' => $registros,
            'historicos' => $historicos,
            'schema_pronto' => $svc->model()->schemaPronto(),
            'csrf_token' => $this->generateCsrfToken(),
            'flash_status' => $flash['type'] === 'success' ? 'success' : ($flash['message'] ? 'error' : ''),
            'flash_message' => $flash['message'] ?? '',
        ]);
    }

    public function impressaoLote(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $recorte = $this->recorteImpressao(false);
        $svc = $recorte['svc'];
        $lote = $recorte['lote'];
        $anoLetivo = $recorte['ano'];
        $periodoTipo = $recorte['tipo'];
        $periodoNumero = $recorte['numero'];
        $turmaId = $recorte['turma_id'];
        $serie = $recorte['serie'];
        $segmento = $recorte['segmento'];
        $serieBruta = $recorte['serie_bruta'];
        $turmas = $recorte['turmas'];
        $escopoOk = $lote->escopoInformado($turmaId, $serie, $segmento);
        $paineis = $escopoOk
            ? $svc->painelImpressao($anoLetivo, $periodoTipo, $periodoNumero, $turmaId, $serie, $segmento)
            : [];
        $resumo = $lote->resumo($paineis);
        $voltar = $recorte['voltar'];
        if ((string) ($_GET['documento'] ?? '') !== '') {
            $this->setFlashMessage('Escolha a série e clique em Emitir tudo. Cada turma ganha o próprio PDF.', 'success');
            $this->redirect($voltar);
            return;
        }

        $jobs = $this->jobsDaQuery();
        if ($jobs !== []) {
            \App\Services\AIJobService::tentarDispararWorker();
        }

        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/fechamento/impressao-lote', [
            'title' => 'Impressão em lote - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'fechamento',
            'ano_letivo' => $anoLetivo,
            'periodo_tipo' => $periodoTipo,
            'periodo_numero' => $periodoNumero,
            'turma_id' => $turmaId,
            'serie' => $serie,
            'serie_bruta' => $serieBruta,
            'segmento' => $segmento,
            'segmentos' => $lote->segmentosDasTurmas($turmas),
            'series' => $this->seriesDasTurmas($turmas),
            'turmas' => $turmas,
            'escopo_ok' => $escopoOk,
            'linhas' => $this->linhasImpressao($paineis, $lote, $anoLetivo, $periodoTipo, $periodoNumero),
            'jobs' => $jobs,
            'impressao_lote' => $resumo,
            'documentos' => ImpressaoLoteFechamentoService::documentosDaEscola(),
            'pacote' => ImpressaoLoteFechamentoService::pacoteDaEscola(),
            'pacote_colag_ativo' => Boletim26ColagService::ativo(),
            'pode_preparar_historico' => $this->podeAlterarResultados(),
            'csrf_token' => $this->generateCsrfToken(),
            'flash_status' => $flash['type'] === 'success' ? 'success' : ($flash['message'] ? 'error' : ''),
            'flash_message' => $flash['message'] ?? '',
        ]);
    }

    /**
     * Excel completo da série (modelo Colag) — só tenant colag, após homologação do filtro.
     */
    public function pacoteColag(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        if (!Boletim26ColagService::ativo()) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Pacote Excel disponível apenas no Colag.';
            exit;
        }
        $recorte = $this->recorteImpressao(false);
        $svc = $recorte['svc'];
        $lote = $recorte['lote'];
        $anoLetivo = $recorte['ano'];
        $periodoTipo = $recorte['tipo'];
        $periodoNumero = $recorte['numero'];
        $turmaId = $recorte['turma_id'];
        $serie = $recorte['serie'];
        $segmento = $recorte['segmento'];
        $serieBruta = $recorte['serie_bruta'];
        $voltar = $recorte['voltar'];
        if (!$lote->escopoInformado($turmaId, $serie, $segmento)) {
            $this->setFlashMessage('Escolha a série (ou turma) antes de baixar o pacote Excel Colag.', 'error');
            $this->redirect($voltar);
            return;
        }
        $paineis = $svc->painelImpressao($anoLetivo, $periodoTipo, $periodoNumero, $turmaId, $serie, $segmento);
        $resumo = $lote->resumo($paineis);
        if (empty($resumo['pode']) || (int) ($resumo['homologadas'] ?? 0) < 1) {
            $this->setFlashMessage('Homologue todas as turmas deste filtro antes de baixar o pacote Excel Colag.', 'error');
            $this->redirect($voltar);
            return;
        }
        $turmaIds = [];
        foreach ($paineis as $painel) {
            if (($painel['status'] ?? '') !== FechamentoMaquinaEstados::HOMOLOGADO) {
                continue;
            }
            $tid = (int) ($painel['turma']['id'] ?? 0);
            if ($tid > 0) {
                $turmaIds[] = $tid;
            }
        }
        $limiarBruto = trim(str_replace(',', '.', (string) ($_GET['nota_minima'] ?? '6.5')));
        $limiar = is_numeric($limiarBruto) ? (float) $limiarBruto : 6.5;
        $limiar = max(0.0, min(10.0, $limiar));
        $rotulo = $serie !== '' ? $serie : ($serieBruta !== '' ? $serieBruta : 'Serie');
        try {
            $pacote = (new PacoteSerieColagService())->gerar($turmaIds, $anoLetivo, $rotulo, $limiar);
        } catch (\RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($voltar);
            return;
        } catch (\Throwable $e) {
            error_log('pacote-colag: ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível gerar o pacote Excel Colag. Tente novamente.', 'error');
            $this->redirect($voltar);
            return;
        }
        $nome = (string) ($pacote['nome_arquivo'] ?? ('pacote-colag-' . $anoLetivo . '.xls'));
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $nome . '"');
        header('Pragma: no-cache');
        header('Expires: 0');
        echo (string) ($pacote['xml'] ?? '');
        exit;
    }

    public function prepararHistoricos(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'alterar', false)) {
            return;
        }
        $recorte = $this->recorteImpressao(true);
        $svc = $recorte['svc'];
        $lote = $recorte['lote'];
        $anoLetivo = $recorte['ano'];
        $periodoTipo = $recorte['tipo'];
        $periodoNumero = $recorte['numero'];
        $turmaId = $recorte['turma_id'];
        $serie = $recorte['serie'];
        $segmento = $recorte['segmento'];
        $voltar = $recorte['voltar'];
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $paineis = $svc->painelImpressao($anoLetivo, $periodoTipo, $periodoNumero, $turmaId, $serie, $segmento);
        if (!$lote->escopoInformado($turmaId, $serie, $segmento)) {
            $this->setFlashMessage('Escolha uma turma ou uma série antes de preparar os históricos.', 'error');
            $this->redirect($voltar);
            return;
        }
        if ((int) $lote->resumo($paineis)['homologadas'] < 1) {
            $this->setFlashMessage('Prepare os históricos só nas turmas já homologadas.', 'error');
            $this->redirect($voltar);
            return;
        }
        $resultado = $lote->prepararHistoricos(
            $paineis,
            $anoLetivo,
            $periodoTipo,
            $periodoNumero,
            (int) ($this->auth->getUser()['id'] ?? 0)
        );
        $msg = 'Históricos preparados: ' . (int) $resultado['criados'] . ' rascunho(s) novo(s), '
            . (int) $resultado['existentes'] . ' já existente(s).';
        if ($resultado['falhas'] !== []) {
            $msg .= ' Falhas: ' . implode(' ', $resultado['falhas']);
        }
        $this->setFlashMessage($msg, $resultado['falhas'] === [] ? 'success' : 'error');
        $this->redirect($voltar);
    }

    public function enfileirarImpressao(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $recorte = $this->recorteImpressao(true);
        $anoLetivo = $recorte['ano'];
        $periodoTipo = $recorte['tipo'];
        $periodoNumero = $recorte['numero'];
        $turmaId = $recorte['turma_id'];
        $serie = $recorte['serie'];
        $segmento = $recorte['segmento'];
        $voltar = $recorte['voltar'];
        $lote = $recorte['lote'];
        $svc = $recorte['svc'];
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        if (!$lote->escopoInformado($turmaId, $serie, $segmento)) {
            $this->setFlashMessage('Escolha uma série, uma etapa ou uma turma. A escola inteira de uma vez deixa a geração pesada.', 'error');
            $this->redirect($voltar);
            return;
        }
        $pedido = (string) ($_POST['documento'] ?? '');
        $documentos = $pedido === 'pacote' ? ImpressaoLoteFechamentoService::pacoteDaEscola() : [$pedido];
        foreach ($documentos as $documento) {
            if (!isset(ImpressaoLoteFechamentoService::documentosDaEscola()[$documento])) {
                $this->setFlashMessage('Documento de impressão desconhecido.', 'error');
                $this->redirect($voltar);
                return;
            }
        }
        $paineis = $svc->painelImpressao($anoLetivo, $periodoTipo, $periodoNumero, $turmaId, $serie, $segmento);
        $alvos = [];
        $fora = [];
        foreach ($paineis as $painel) {
            $tid = (int) ($painel['turma']['id'] ?? 0);
            $nome = trim((string) ($painel['turma']['nome'] ?? 'Turma'));
            if ($tid <= 0) {
                continue;
            }
            if (($painel['status'] ?? '') !== FechamentoMaquinaEstados::HOMOLOGADO) {
                $fora[] = $nome !== '' ? $nome : 'Turma';
                continue;
            }
            $alvos[] = ['id' => $tid, 'nome' => $nome !== '' ? $nome : 'Turma', 'painel' => $painel];
        }
        if ($alvos === []) {
            $this->setFlashMessage('Nenhuma turma homologada neste recorte. Homologue a turma antes de emitir.', 'error');
            $this->redirect($voltar);
            return;
        }
        if (count($alvos) > ImpressaoLoteFechamentoService::MAX_TURMAS_GERACAO) {
            $this->setFlashMessage(
                'Este recorte tem ' . count($alvos) . ' turmas homologadas. O limite de uma geração é '
                . ImpressaoLoteFechamentoService::MAX_TURMAS_GERACAO . '.',
                'error'
            );
            $this->redirect($voltar);
            return;
        }

        $tenantSlug = $this->slugEscola();
        if ($tenantSlug === '') {
            $this->setFlashMessage('Não foi possível identificar a escola para salvar o PDF.', 'error');
            $this->redirect($voltar);
            return;
        }
        $userId = (int) ($this->auth->getUser()['id'] ?? 0);
        $regenerar = !empty($_POST['regenerar']);
        $avisos = [];
        if (in_array('historico', $documentos, true) && !$this->podeAlterarResultados()) {
            $documentos = array_values(array_filter(
                $documentos,
                static fn ($documento) => $documento !== 'historico'
            ));
            if ($documentos === []) {
                $this->setFlashMessage('Emitir o histórico exige permissão para alterar resultados finais.', 'error');
                $this->redirect($voltar);
                return;
            }
            $avisos[] = 'O histórico não entrou: falta permissão para alterar resultados finais.';
        }
        $jobs = [];
        $jaSalvos = 0;
        $mapa = $lote->mapaChavesDoPeriodo($anoLetivo, $periodoTipo, $periodoNumero, $tenantSlug);
        try {
            foreach ($alvos as $alvo) {
                foreach ($documentos as $documento) {
                    try {
                        $lote->exigirEscopoLeve([$alvo['painel']], $documento);
                    } catch (\Throwable $e) {
                        $avisos[] = $alvo['nome'] . ': ' . $e->getMessage();
                        continue;
                    }
                    $chave = $this->chavePdfSalva(
                        $lote,
                        $mapa,
                        $anoLetivo,
                        $periodoTipo,
                        $periodoNumero,
                        (int) $alvo['id'],
                        $documento,
                        $tenantSlug
                    );
                    if (!$regenerar && $chave !== '' && $lote->podeReaproveitarPdf(
                        $documento,
                        $chave,
                        $tenantSlug,
                        $alvo['painel'],
                        $anoLetivo,
                        $periodoTipo,
                        $periodoNumero,
                        true
                    )) {
                        $jaSalvos++;
                        continue;
                    }
                    $jobs[] = \App\Services\AIJobService::enqueue(
                        ImpressaoLoteFechamentoService::TIPO_JOB,
                        [
                            'documento' => $documento,
                            'ano_letivo' => $anoLetivo,
                            'periodo_tipo' => $periodoTipo,
                            'periodo_numero' => $periodoNumero,
                            'turma_id' => (int) $alvo['id'],
                            'serie' => '',
                            'turma_nome' => (string) $alvo['nome'],
                            'user_id' => $userId,
                            'tenant_slug' => $tenantSlug,
                        ],
                        $userId > 0 ? $userId : null,
                        'admin',
                        false
                    );
                }
            }
            if ($jobs !== []) {
                \App\Services\AIJobService::tentarDispararWorker();
            }
        } catch (\Throwable $e) {
            $this->setFlashMessage('Não foi possível iniciar a geração. Tente de novo em instantes.', 'error');
            $this->redirect($voltar);
            return;
        }

        if ($jobs === []) {
            $msg = $jaSalvos > 0
                ? 'Os PDFs deste recorte já estão salvos. Abra em Ações, em cada turma.'
                : 'Nada novo para gerar neste recorte.';
            if ($avisos !== []) {
                $msg .= ' ' . implode(' ', array_slice($avisos, 0, 3));
            }
            $this->setFlashMessage($msg, $avisos === [] ? 'success' : 'error');
            $this->redirect($voltar);
            return;
        }
        $aviso = 'Geração iniciada, um PDF por turma. O download aparece em Ações quando ficar pronto'
            . ($jaSalvos > 0 ? ' (' . $jaSalvos . ' já existia e foi reaproveitado).' : '.');
        if ($fora !== []) {
            $aviso .= ' Sem homologação, ficaram de fora: ' . implode(', ', $fora) . '.';
        }
        if ($avisos !== []) {
            $aviso .= ' ' . implode(' ', array_slice($avisos, 0, 2));
        }
        $this->setFlashMessage($aviso, 'success');
        $this->redirect($voltar . (str_contains($voltar, '?') ? '&' : '?') . 'jobs=' . implode(',', $jobs));
    }

    public function arquivoImpressao($id): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $jobId = (int) $id;
        $job = \App\Services\AIJobService::getJob($jobId);
        $voltar = '/admin/fechamento/impressao-lote';
        if (!$job || (string) ($job['job_type'] ?? '') !== ImpressaoLoteFechamentoService::TIPO_JOB) {
            $this->setFlashMessage('Impressão não encontrada.', 'error');
            $this->redirect($voltar);
            return;
        }
        $userId = (int) ($this->auth->getUser()['id'] ?? 0);
        if ($userId > 0 && (int) ($job['user_id'] ?? 0) !== $userId) {
            $this->setFlashMessage('Impressão não encontrada.', 'error');
            $this->redirect($voltar);
            return;
        }
        if ((string) ($job['status'] ?? '') !== 'done') {
            $this->setFlashMessage('A impressão ainda está sendo gerada.', 'success');
            $this->redirect($voltar . '?jobs=' . $jobId);
            return;
        }
        $resultado = json_decode((string) ($job['result'] ?? ''), true);
        $chave = is_array($resultado) ? (string) ($resultado['arquivo_key'] ?? '') : '';
        if ($chave !== '') {
            $this->redirect('/admin/fechamento/impressao-lote/pdf?chave=' . rawurlencode($chave));
            return;
        }
        $slug = is_array($resultado) ? (string) ($resultado['tenant_slug'] ?? '') : '';
        $path = ImpressaoLoteFechamentoService::caminhoArquivo($jobId, $slug);
        if ($path === null || !is_file($path)) {
            $this->setFlashMessage('O arquivo da impressão não está mais disponível.', 'error');
            $this->redirect($voltar);
            return;
        }
        $nome = is_array($resultado) ? (string) ($resultado['documento'] ?? 'impressao') : 'impressao';
        header('Content-Type: text/html; charset=UTF-8');
        header('Content-Disposition: inline; filename="' . $nome . '_' . $jobId . '.html"');
        readfile($path);
        exit;
    }

    public function abrirPdf(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $chave = (string) ($_GET['chave'] ?? '');
        $lote = new ImpressaoLoteFechamentoService();
        $voltar = '/admin/fechamento/impressao-lote';
        if (!$lote->chaveValida($chave)) {
            $this->setFlashMessage('PDF não encontrado.', 'error');
            $this->redirect($voltar);
            return;
        }
        $bin = $lote->lerPdf($chave, $this->slugEscola());
        if ($bin === null || $bin === '') {
            $this->setFlashMessage('PDF não encontrado.', 'error');
            $this->redirect($voltar);
            return;
        }
        $nome = basename($chave);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $nome . '"');
        header('Content-Length: ' . strlen($bin));
        echo $bin;
        exit;
    }

    public function documentos(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $svc = $this->service();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $anoLetivo = $this->anoDaRequest($anos);
        [$periodoTipo, $periodoNumero] = $this->periodoDaRequest();
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        $tipo = (string) ($_GET['tipo'] ?? '');
        $emissoes = $svc->homologacao()->model()->listarEmissoes($anoLetivo, $turmaId, $tipo);
        $paineis = $turmaId > 0
            ? [$svc->homologacao()->previewTurma($turmaId, $anoLetivo, $periodoTipo, $periodoNumero)]
            : [];
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/fechamento/documentos', [
            'title' => 'Documentos do período - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'documentos-periodo',
            'anos' => $anos,
            'ano_letivo' => $anoLetivo,
            'periodo_tipo' => $periodoTipo,
            'periodo_numero' => $periodoNumero,
            'turma_id' => $turmaId,
            'tipo' => $tipo,
            'turmas' => $svc->homologacao()->model()->turmasAtivas($anoLetivo),
            'emissoes' => $emissoes,
            'paineis' => $paineis,
            'csrf_token' => $this->generateCsrfToken(),
            'flash_status' => $flash['type'] === 'success' ? 'success' : ($flash['message'] ? 'error' : ''),
            'flash_message' => $flash['message'] ?? '',
        ]);
    }

    public function dadosHomologacoes($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', true)) {
            return;
        }
        $svc = $this->service();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $anoLetivo = $this->anoDaRequest($anos);
        $payload = $svc->dadosHomologacoes($anoLetivo, (int) $turmaId);
        $payload['success'] = true;
        $payload['ano_letivo'] = $anoLetivo;
        $payload['turma_id'] = (int) $turmaId;
        $this->json($payload);
    }

    public function dadosDocumentos($turmaId): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', true)) {
            return;
        }
        $svc = $this->service();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $anoLetivo = $this->anoDaRequest($anos);
        [$periodoTipo, $periodoNumero] = $this->periodoDaRequest();
        $payload = $svc->dadosDocumentos((int) $turmaId, $anoLetivo, $periodoTipo, $periodoNumero);
        $payload['success'] = true;
        $payload['ano_letivo'] = $anoLetivo;
        $payload['periodo_tipo'] = $periodoTipo;
        $payload['periodo_numero'] = $periodoNumero;
        $this->json($payload);
    }

    public function diagnosticoMenu(): void
    {
        $user = $this->auth->getUser();
        $perfil = (string) ($user['perfil_admin'] ?? '');
        if (!in_array($perfil, ['dev', 'diretor'], true)) {
            $this->setFlashMessage('Diagnóstico de menu disponível para direção e desenvolvimento.', 'error');
            $this->redirect('/admin/fechamento');
            return;
        }
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $matriz = \App\Core\AdminMenuDiagnostico::avaliar($user ?? []);
        $this->viewWithLayout('admin', 'admin/fechamento/diagnostico', [
            'title' => 'Diagnóstico do menu - EducaTudo',
            'user' => $user,
            'current_page' => 'diagnostico-menu',
            'matriz' => $matriz,
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function apoioDigitacao(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $svc = $this->service();
        $apoio = new ApoioDigitacaoFechamentoService();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $anoLetivo = $this->anoDaRequest($anos);
        [$periodoTipo, $periodoNumero] = $this->periodoDaRequest();
        $turmaId = (int) ($_GET['turma_id'] ?? 0);
        $turmas = $apoio->completarTurmas($svc->homologacao()->model()->turmasAtivas($anoLetivo));
        $emissoes = $apoio->listar($anoLetivo, $turmaId);
        $pagina = max(1, (int) ($_GET['pagina'] ?? 1));
        $porPagina = 10;
        $totalEmissoes = count($emissoes);
        $emissoesPagina = array_slice($emissoes, ($pagina - 1) * $porPagina, $porPagina);
        $flash = $this->getFlashMessage();

        $this->viewWithLayout('admin', 'admin/fechamento/apoio-digitacao', [
            'title' => 'Apoio à digitação - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'apoio-digitacao',
            'anos' => $anos,
            'ano_letivo' => $anoLetivo,
            'periodo_tipo' => $periodoTipo,
            'periodo_numero' => $periodoNumero,
            'turma_id' => $turmaId,
            'turmas' => $turmas,
            'escola' => $apoio->escola(),
            'schema_pronto' => $apoio->schemaPronto(),
            'emissoes' => $emissoesPagina,
            'emissoes_total' => $totalEmissoes,
            'pagina' => $pagina,
            'paginas' => max(1, (int) ceil($totalEmissoes / $porPagina)),
            'status_rotulos' => ApoioDigitacaoFechamentoService::STATUS,
            'csrf_token' => $this->generateCsrfToken(),
            'flash_status' => $flash['type'] === 'success' ? 'success' : ($flash['message'] ? 'error' : ''),
            'flash_message' => $flash['message'] ?? '',
        ]);
    }

    public function salvarCodigoApoioDigitacao(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'alterar', false)) {
            return;
        }
        $voltar = $this->urlApoioDigitacao();
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $result = (new ApoioDigitacaoFechamentoService())->salvarCodigoEscola((string) ($_POST['codigo_estadual'] ?? ''));
        $this->setFlashMessage(
            ($result['success'] ?? false) ? 'Código estadual salvo.' : (string) ($result['error'] ?? 'Não foi possível salvar.'),
            ($result['success'] ?? false) ? 'success' : 'error'
        );
        $this->redirect($voltar);
    }

    public function emitirApoioDigitacao(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'alterar', false)) {
            return;
        }
        $turmaId = (int) ($_POST['turma_id'] ?? 0);
        $anoLetivo = \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao($turmaId, $_POST);
        [$periodoTipo, $periodoNumero] = $this->periodoDoPost();
        $voltar = $this->urlApoioDigitacao($anoLetivo, $periodoTipo, $periodoNumero, $turmaId);
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $apoio = new ApoioDigitacaoFechamentoService();
        $salvo = $apoio->salvarTurmaOficial(
            $turmaId,
            (string) ($_POST['numero_classe_oficial'] ?? ''),
            (string) ($_POST['codigo_curso_oficial'] ?? '')
        );
        if (!($salvo['success'] ?? false)) {
            $this->setFlashMessage((string) ($salvo['error'] ?? 'Não foi possível salvar a turma.'), 'error');
            $this->redirect($voltar);
            return;
        }
        $user = $this->auth->getUser();
        $result = $apoio->emitir(
            $turmaId,
            $anoLetivo,
            $periodoTipo,
            $periodoNumero,
            (int) ($user['id'] ?? 0),
            trim((string) ($user['nome'] ?? $user['name'] ?? ''))
        );
        $this->setFlashMessage(
            ($result['success'] ?? false) ? 'Planilha e TXT gerados. A versão anterior foi mantida.' : (string) ($result['error'] ?? 'Não foi possível gerar.'),
            ($result['success'] ?? false) ? 'success' : 'error'
        );
        $this->redirect($voltar);
    }

    public function statusApoioDigitacao(): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'alterar', false)) {
            return;
        }
        $voltar = $this->urlApoioDigitacao();
        if (!$this->csrfOuRedirect($voltar)) {
            return;
        }
        $result = (new ApoioDigitacaoFechamentoService())->atualizarStatus(
            (int) ($_POST['id'] ?? 0),
            (string) ($_POST['status'] ?? ''),
            (string) ($_POST['protocolo'] ?? '')
        );
        $this->setFlashMessage(
            ($result['success'] ?? false) ? 'Situação atualizada.' : (string) ($result['error'] ?? 'Não foi possível atualizar.'),
            ($result['success'] ?? false) ? 'success' : 'error'
        );
        $this->redirect($voltar);
    }

    public function arquivoApoioDigitacao($id, $formato): void
    {
        if (!$this->enforceAdminPermissionKey('resultados_finais', 'visualizar', false)) {
            return;
        }
        $formato = (string) $formato;
        if (!in_array($formato, ['planilha', 'txt'], true)) {
            $this->setFlashMessage('Arquivo não encontrado.', 'error');
            $this->redirect($this->urlApoioDigitacao());
            return;
        }
        $arquivo = (new ApoioDigitacaoFechamentoService())->arquivo((int) $id, $formato);
        if ($arquivo === null) {
            $this->setFlashMessage('Arquivo não encontrado.', 'error');
            $this->redirect($this->urlApoioDigitacao());
            return;
        }
        header('Content-Type: ' . $arquivo['mime']);
        header('Content-Disposition: attachment; filename="' . $arquivo['nome'] . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($arquivo['caminho']);
        exit;
    }

    private function urlApoioDigitacao(int $ano = 0, string $tipo = '', int $numero = -1, int $turmaId = 0): string
    {
        if ($ano <= 0) {
            $ano = \App\Modulos\Fechamento\Services\AnoLetivoDaTurma::daRequisicao($turmaId, $_POST + $_GET);
        }
        if ($tipo === '') {
            $tipo = (string) ($_POST['periodo_tipo'] ?? $_GET['periodo_tipo'] ?? 'ano');
        }
        if ($numero < 0) {
            $numero = (int) ($_POST['periodo_numero'] ?? $_GET['periodo_numero'] ?? 0);
        }
        if ($turmaId <= 0) {
            $turmaId = (int) ($_POST['turma_id_filtro'] ?? $_GET['turma_id'] ?? 0);
        }
        $qs = [
            'ano_letivo' => $ano,
            'periodo_tipo' => $tipo,
            'periodo_numero' => $numero,
        ];
        if ($turmaId > 0) {
            $qs['turma_id'] = $turmaId;
        }
        $pagina = (int) ($_GET['pagina'] ?? 0);
        if ($pagina > 1) {
            $qs['pagina'] = $pagina;
        }

        return '/admin/fechamento/apoio-digitacao?' . http_build_query($qs);
    }

    /**
     * @param list<int> $anos
     */
    private function anoDaRequest(array $anos): int
    {
        $anoLetivo = isset($_GET['ano_letivo']) && $_GET['ano_letivo'] !== ''
            ? (int) $_GET['ano_letivo']
            : \App\Core\PeriodoLetivo::anoEmCurso();
        if (!in_array($anoLetivo, $anos, true)) {
            $anoLetivo = (int) ($anos[0] ?? date('Y'));
        }
        return $anoLetivo;
    }

    /**
     * @return array{0:string,1:int}
     */
    private function periodoDaRequest(): array
    {
        $tipo = (string) ($_GET['periodo_tipo'] ?? 'ano');
        if (!isset(\App\Models\Education\ResultadoAcademico::PERIODO_TIPOS[$tipo])) {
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
        if (!isset(\App\Models\Education\ResultadoAcademico::PERIODO_TIPOS[$tipo])) {
            $tipo = 'ano';
        }
        $numero = (int) ($_POST['periodo_numero'] ?? 0);
        if ($tipo === 'ano') {
            $numero = 0;
        }
        return [$tipo, $numero];
    }

    /**
     * @return array{
     *   ano:int,tipo:string,numero:int,turma_id:int,serie:string,segmento:string,serie_bruta:string,
     *   turmas:list<array<string,mixed>>,voltar:string,svc:FechamentoService,lote:ImpressaoLoteFechamentoService
     * }
     */
    private function recorteImpressao(bool $post): array
    {
        $svc = $this->service();
        $anos = $svc->homologacao()->model()->anosLetivosTurmas();
        $fonte = $post ? $_POST : $_GET;
        if ($post) {
            $anoLetivo = (int) ($fonte['ano_letivo'] ?? 0);
            if (!in_array($anoLetivo, $anos, true)) {
                $anoLetivo = (int) ($anos[0] ?? date('Y'));
            }
            [$periodoTipo, $periodoNumero] = $this->periodoDoPost();
        } else {
            $anoLetivo = $this->anoDaRequest($anos);
            [$periodoTipo, $periodoNumero] = $this->periodoDaRequest();
        }
        $turmaId = (int) ($fonte['turma_id'] ?? 0);
        $serieBruta = trim((string) ($fonte['serie'] ?? ''));
        $lote = new ImpressaoLoteFechamentoService();
        $partes = $lote->interpretarSerie($serieBruta);
        if ($partes['segmento'] !== '') {
            $serieBruta = ImpressaoLoteFechamentoService::PREFIXO_ETAPA . $partes['segmento'];
        }
        $turmas = $svc->homologacao()->model()->turmasAtivas($anoLetivo);
        if ($turmaId > 0 && $partes['serie'] === '' && $partes['segmento'] === '') {
            $partes['serie'] = $this->serieDaTurma($turmas, $turmaId);
            $serieBruta = $partes['serie'];
        }

        return [
            'ano' => $anoLetivo,
            'tipo' => $periodoTipo,
            'numero' => $periodoNumero,
            'turma_id' => $turmaId,
            'serie' => $partes['serie'],
            'segmento' => $partes['segmento'],
            'serie_bruta' => $serieBruta,
            'turmas' => $turmas,
            'svc' => $svc,
            'lote' => $lote,
            'voltar' => $this->urlImpressaoLote($anoLetivo, $periodoTipo, $periodoNumero, $turmaId, $serieBruta),
        ];
    }

    private function urlImpressaoLote(int $ano, string $tipo, int $numero, int $turmaId = 0, string $serie = ''): string
    {
        $qs = [
            'ano_letivo' => $ano,
            'periodo_tipo' => $tipo,
            'periodo_numero' => $numero,
        ];
        if ($turmaId > 0) {
            $qs['turma_id'] = $turmaId;
        }
        $serie = trim($serie);
        if ($serie !== '') {
            $qs['serie'] = $serie;
        }

        return '/admin/fechamento/impressao-lote?' . http_build_query($qs);
    }

    /**
     * @param list<array<string,mixed>> $turmas
     * @return list<string>
     */
    private function seriesDasTurmas(array $turmas): array
    {
        $series = [];
        foreach ($turmas as $turma) {
            $serie = trim((string) ($turma['serie'] ?? ''));
            if ($serie !== '') {
                $series[$serie] = $serie;
            }
        }
        $lista = array_values($series);
        sort($lista, SORT_NATURAL);

        return $lista;
    }

    /**
     * @param list<array<string,mixed>> $turmas
     */
    private function serieDaTurma(array $turmas, int $turmaId): string
    {
        foreach ($turmas as $turma) {
            if ((int) ($turma['id'] ?? 0) === $turmaId) {
                return trim((string) ($turma['serie'] ?? ''));
            }
        }

        return '';
    }

    /**
     * Um PDF por turma. Trocar o filtro não mistura o arquivo de outra classe.
     *
     * @param list<array<string,mixed>> $paineis
     * @return list<array{id:int,nome:string,alunos:int,status:string,status_rotulo:string,homologada:bool,pdfs:array<string,string>}>
     */
    private function linhasImpressao(
        array $paineis,
        ImpressaoLoteFechamentoService $lote,
        int $ano,
        string $periodoTipo,
        int $periodoNumero
    ): array {
        $slug = $this->slugEscola();
        $temHomologada = false;
        foreach ($paineis as $painel) {
            if (($painel['status'] ?? '') === FechamentoMaquinaEstados::HOMOLOGADO) {
                $temHomologada = true;
                break;
            }
        }
        $mapa = ($slug !== '' && $temHomologada)
            ? $lote->mapaChavesDoPeriodo($ano, $periodoTipo, $periodoNumero, $slug)
            : ['ok' => true, 'chaves' => []];
        $linhas = [];
        foreach ($paineis as $painel) {
            $tid = (int) ($painel['turma']['id'] ?? 0);
            if ($tid <= 0) {
                continue;
            }
            $homologada = ($painel['status'] ?? '') === FechamentoMaquinaEstados::HOMOLOGADO;
            $pdfs = [];
            if ($homologada && $slug !== '') {
                foreach (array_keys(ImpressaoLoteFechamentoService::documentosDaEscola()) as $documento) {
                    $chave = $this->chavePdfSalva($lote, $mapa, $ano, $periodoTipo, $periodoNumero, $tid, $documento, $slug);
                    if ($chave !== '') {
                        $pdfs[$documento] = $chave;
                    }
                }
            }
            $nome = trim((string) ($painel['turma']['nome'] ?? ''));
            $linhas[] = [
                'id' => $tid,
                'nome' => $nome !== '' ? $nome : 'Turma',
                'alunos' => (int) ($painel['resumo']['total'] ?? 0),
                'status' => (string) ($painel['status'] ?? ''),
                'status_rotulo' => (string) ($painel['status_rotulo'] ?? ''),
                'homologada' => $homologada,
                'pdfs' => $pdfs,
            ];
        }

        return $linhas;
    }

    /**
     * @param array{ok:bool,chaves:array<string,true>} $mapa
     */
    private function chavePdfSalva(
        ImpressaoLoteFechamentoService $lote,
        array $mapa,
        int $ano,
        string $periodoTipo,
        int $periodoNumero,
        int $turmaId,
        string $documento,
        string $slug
    ): string {
        foreach (ImpressaoLoteFechamentoService::chavesPdf($ano, $periodoTipo, $periodoNumero, $turmaId, '', $documento) as $chave) {
            if (!empty($mapa['ok'])) {
                if (!empty($mapa['chaves'][$chave])) {
                    return $chave;
                }
                continue;
            }
            if ($lote->pdfSalvo($chave, $slug)) {
                return $chave;
            }
        }

        return '';
    }

    private function slugEscola(): string
    {
        $slug = defined('TENANT_SLUG') ? (string) TENANT_SLUG : '';
        if ($slug === '' && is_array($this->config ?? null)) {
            $slug = (string) ($this->config['tenant']['slug'] ?? ($this->config['school']['code'] ?? ''));
        }
        $limpo = preg_replace('/[^a-z0-9_-]/i', '', $slug);

        return is_string($limpo) ? $limpo : '';
    }

    /**
     * @return list<int>
     */
    private function jobsDaQuery(): array
    {
        $ids = [];
        foreach (explode(',', (string) ($_GET['jobs'] ?? '')) as $parte) {
            $id = (int) $parte;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Ano/período do POST, com fallback no ano da turma (nunca date('Y') às cegas —
     * em 2026 isso mandava o fechamento de 2025 para um ano vazio).
     *
     * @return array{0:int,1:string,2:int}
     */
    private function anoPeriodoDoPostTurma(int $turmaId): array
    {
        [$periodoTipo, $periodoNumero] = $this->periodoDoPost();
        // GET na action do form é backup se o POST perder o campo.
        $anoLetivo = (int) ($_POST['ano_letivo'] ?? $_GET['ano_letivo'] ?? 0);
        $periodoTipo = (string) ($_POST['periodo_tipo'] ?? $_GET['periodo_tipo'] ?? $periodoTipo);
        if (isset($_POST['periodo_numero']) || isset($_GET['periodo_numero'])) {
            $periodoNumero = (int) ($_POST['periodo_numero'] ?? $_GET['periodo_numero'] ?? $periodoNumero);
        }
        if ($periodoTipo === 'ano') {
            $periodoNumero = 0;
        }
        $model = $this->service()->homologacao()->model();
        $anoTurma = $model->anoDaTurma($turmaId);
        if ($anoLetivo <= 0) {
            $anoLetivo = $anoTurma > 0 ? $anoTurma : (int) date('Y');
        }
        // Se o ano do POST/GET não tem alunos e a turma é de outro ano, usa o ano da turma.
        if ($anoTurma > 0 && $anoLetivo !== $anoTurma) {
            $alunosNoAno = $model->alunosDaTurma($turmaId, $anoLetivo);
            if ($alunosNoAno === []) {
                $anoLetivo = $anoTurma;
            }
        }

        return [$anoLetivo, $periodoTipo, $periodoNumero];
    }

    private function urlPainel(): string
    {
        $qs = [];
        foreach (['ano_letivo', 'periodo_tipo', 'periodo_numero', 'turma_id'] as $chave) {
            $valor = $_POST[$chave] ?? $_GET[$chave] ?? null;
            if ($valor === null || $valor === '' || $valor === '0') {
                continue;
            }
            $qs[$chave] = $valor;
        }
        return '/admin/fechamento' . ($qs !== [] ? ('?' . http_build_query($qs)) : '');
    }

    private function urlTurma(int $turmaId, ?int $ano = null, ?string $tipo = null, ?int $numero = null): string
    {
        $anoQs = $ano ?? ($_GET['ano_letivo'] ?? $_POST['ano_letivo'] ?? null);
        if ($anoQs === null || $anoQs === '') {
            $anoTurma = $this->service()->homologacao()->model()->anoDaTurma($turmaId);
            $anoQs = $anoTurma > 0 ? $anoTurma : null;
        }
        $qs = array_filter([
            'ano_letivo' => $anoQs,
            'periodo_tipo' => $tipo ?? ($_GET['periodo_tipo'] ?? $_POST['periodo_tipo'] ?? 'ano'),
            'periodo_numero' => $numero ?? ($_GET['periodo_numero'] ?? $_POST['periodo_numero'] ?? 0),
        ], static fn ($v) => $v !== null && $v !== '');
        return '/admin/fechamento/turma/' . $turmaId . ($qs ? ('?' . http_build_query($qs)) : '');
    }

    public function implantar(): void
    {
        if (!$this->podeImplantarAcademico()) {
            $_SESSION['error_message'] = 'Sem permissão para esta ação.';
            $this->redirect('/admin/academico');
            return;
        }
        $ano = (int) ($_GET['ano_letivo'] ?? date('Y'));
        $diag = (new \App\Services\ImplantacaoAcademicaService())->diagnosticar($ano);
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/fechamento/implantar', [
            'title' => 'Implantar acadêmico — EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'implantar-academico',
            'diag' => $diag,
            'flash_status' => $flash['type'] === 'success' ? 'success' : ($flash['message'] ? 'error' : ''),
            'flash_message' => $flash['message'] ?? '',
        ]);
    }

    private function podeAlterarResultados(): bool
    {
        $user = $this->auth->getUser();
        if (!class_exists('AdminPermissionMatrix')) {
        }
        $permissions = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user ?? []);

        return \App\Core\AdminPermissionMatrix::can($permissions, 'resultados_finais', 'alterar');
    }

    private function podeImplantarAcademico(): bool
    {
        $user = $this->auth->getUser();
        if (!class_exists('AdminPermissionMatrix')) {
        }
        $permissions = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $user ?? []);
        return \App\Core\AdminPermissionMatrix::can($permissions, 'configuracao_boletim', 'visualizar')
            || \App\Core\AdminPermissionMatrix::can($permissions, 'resultados_finais', 'visualizar');
    }

    private function simularRegraId(): int
    {
        try {
            $ultima = (new \App\Models\System\BoletimConfig())->getUltimaRegraNotas();
            return (int) ($ultima['id'] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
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
}
}

if (!class_exists('FechamentoAdminController', false) && class_exists(__NAMESPACE__ . '\\FechamentoAdminController', false)) {
    class_alias(__NAMESPACE__ . '\\FechamentoAdminController', 'FechamentoAdminController');
}
