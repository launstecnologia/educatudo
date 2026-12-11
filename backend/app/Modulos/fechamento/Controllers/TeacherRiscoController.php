<?php

namespace App\Modulos\Fechamento\Controllers;

use App\Core\AuthManager;
use App\Core\BaseController;
use App\Core\LayoutHelper;
use App\Modulos\Diario\Models\ClassDiary;
use App\Modulos\Fechamento\Services\RiscoAcademicoService;

/**
 * Decisão 25: o professor vê o aviso de risco só quando a escola libera, e só os alunos das
 * turmas e matérias dele (grade horária). A conta é a mesma da coordenação (RiscoAcademicoService).
 */
class TeacherRiscoController extends BaseController
{
    private AuthManager $auth;

    public function __construct()
    {
        parent::__construct();
        $this->auth = new AuthManager();
        if (!$this->auth->isLoggedIn()) {
            $this->redirect('/');
        }
        $user = $this->auth->getUser();
        if (($user['tipo'] ?? '') !== 'professor') {
            $this->redirectToCorrectDashboard($user['tipo'] ?? '');
        }
        if (LayoutHelper::get(RiscoAcademicoService::CHAVE_PROFESSOR, '0') !== '1') {
            $this->setFlashMessage('A escola não liberou o aviso de risco para os professores.', 'error');
            $this->redirect(URL . '/professor/dashboard');
        }
    }

    public function index(): void
    {
        $user = $this->auth->getUser();
        $ano = (int) ($_GET['ano_letivo'] ?? date('Y'));
        $pares = (new ClassDiary())->paresDoProfessor((int) ($user['id'] ?? 0));
        $turmaIds = array_values(array_unique(array_map(static fn (array $p): int => $p['turma_id'], $pares)));
        $alunos = $turmaIds === [] ? [] : RiscoAcademicoService::doProfessor((new RiscoAcademicoService())->doAno($ano, $turmaIds), $pares);

        $this->viewWithLayout('professor', 'teacher/fechamento/risco', [
            'title' => 'Alunos em risco',
            'page_title' => 'Alunos em risco',
            'user' => $user,
            'current_page' => 'alunos-em-risco',
            'ano_letivo' => $ano,
            'alunos' => $alunos,
        ]);
    }
}
