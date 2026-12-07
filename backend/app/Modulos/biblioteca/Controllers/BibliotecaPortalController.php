<?php

namespace App\Modulos\Biblioteca\Controllers;

use App\Modulos\Biblioteca\Services\BibliotecaCatalogoService;
use App\Modulos\Biblioteca\Services\BibliotecaCirculacaoService;
use App\Modulos\Biblioteca\Services\BibliotecaContexto;
use App\Modulos\Biblioteca\Services\BibliotecaEscopoService;

abstract class BibliotecaPortalController extends \App\Core\BaseController
{
    protected $auth;
    protected $db;
    private BibliotecaCatalogoService $catalogo;
    private BibliotecaCirculacaoService $circulacao;

    public function __construct()
    {
        parent::__construct();
        $this->auth = new \App\Core\AuthManager();
        $this->db = \App\Core\Database::getInstance();
        $this->catalogo = new BibliotecaCatalogoService();
        $this->circulacao = new BibliotecaCirculacaoService();
        if (!$this->auth->isLoggedIn()) {
            $this->redirect('/');
            return;
        }
        $user = $this->auth->getUser();
        if (!$user || ($user['tipo'] ?? '') !== $this->tipo()) {
            $this->redirect($this->home());
        }
    }

    abstract protected function tipo(): string;

    abstract protected function layout(): string;

    abstract protected function baseUrl(): string;

    abstract protected function home(): string;

    public function index(): void
    {
        if (!$this->moduloLigado()) {
            return;
        }
        $leitor = $this->leitorAtual();
        $filtros = ['q' => str_replace(['%', '_'], '', trim((string) ($_GET['q'] ?? ''))), 'categoria_id' => (int) ($_GET['categoria_id'] ?? 0)];
        $model = $this->catalogo->model();
        $detalhe = isset($_GET['obra']);
        $consulta = $detalhe ? ['obra_id' => (int) $_GET['obra']] : $filtros;
        $total = $model->contarObras($consulta);
        $porPagina = 12;
        $paginas = max(1, (int) ceil($total / $porPagina));
        $page = max(1, min((int) ($_GET['page'] ?? 1), $paginas));
        $obras = $model->listarObras($consulta, $porPagina, ($page - 1) * $porPagina);
        $flash = $this->getFlashMessage();
        $this->viewWithLayout($this->layout(), $this->viewPortal(), [
            'title' => 'Biblioteca - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'biblioteca',
            'csrf_token' => $this->generateCsrfToken(),
            'flash_message' => $flash['message'] ?? '',
            'flash_type' => $flash['type'] ?? 'info',
            'base_url' => $this->baseUrl(),
            'obras' => $obras,
            'detalhe' => $detalhe,
            'origemMeus' => ($_GET['origem'] ?? '') === 'meus',
            'paginaOrigem' => max(1, (int) ($_GET['page'] ?? 1)),
            'categorias' => $model->categorias(),
            'filtros' => $filtros,
            'pagination' => ['page' => $page, 'total_pages' => $paginas, 'total' => $total],
            'leitor' => $leitor,
            'ativas' => $leitor ? $model->reservasAtivasDoLeitor((int) $leitor['id']) : [],
            'config' => $model->config(BibliotecaContexto::id()),
            'aba' => 'catalogo',
            'biblioteca_escopo' => $this->escopoPortal()->estado(),
        ] + $this->contextoLayout());
    }

    public function meus(): void
    {
        if (!$this->moduloLigado()) {
            return;
        }
        $leitor = $this->leitorAtual();
        $model = $this->catalogo->model();
        $hoje = date('Y-m-d');
        $flash = $this->getFlashMessage();
        $this->viewWithLayout($this->layout(), $this->viewPortal(), [
            'title' => 'Meus empréstimos - EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'biblioteca',
            'csrf_token' => $this->generateCsrfToken(),
            'flash_message' => $flash['message'] ?? '',
            'flash_type' => $flash['type'] ?? 'info',
            'base_url' => $this->baseUrl(),
            'leitor' => $leitor,
            'emprestimos' => $leitor ? $model->listarEmprestimos(['leitor_id' => (int) $leitor['id'], 'hoje' => $hoje], 50, 0) : [],
            'reservas' => $leitor ? $model->listarReservas(['portal' => true, 'leitor_id' => (int) $leitor['id']], 30, 0) : [],
            'pendencias_abertas' => $leitor ? $model->pendenciasAbertas((int) $leitor['id'], BibliotecaContexto::id()) : 0,
            'hoje' => $hoje,
            'config' => $model->config(BibliotecaContexto::id()),
            'aba' => 'meus',
            'biblioteca_escopo' => $this->escopoPortal()->estado(),
        ] + $this->contextoLayout());
    }

    public function reservar(): void
    {
        if (!$this->moduloLigado() || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Atualize a página.', 'error');
            $this->redirect($this->baseUrl());
            return;
        }
        $leitor = $this->leitorAtual();
        if ($leitor === null) {
            $this->setFlashMessage('Não foi possível identificar seu cadastro de leitor.', 'error');
            $this->redirect($this->baseUrl());
            return;
        }
        $resultado = $this->circulacao->reservar((int) ($_POST['obra_id'] ?? 0), (int) $leitor['id'], (int) $leitor['referencia_id'], true);
        $msg = ($resultado['status'] ?? '') === 'disponibilizada'
            ? 'Exemplar separado para retirada.'
            : 'Reserva registrada. Você entrou na fila.';
        if (empty($resultado['ok'])) {
            $this->setFlashMessage((string) ($resultado['erro'] ?? 'Não foi possível reservar.'), 'error');
        } else {
            $this->setFlashMessage($msg, 'success');
        }
        $this->redirect($this->baseUrl() . '/meus');
    }

    public function cancelar($id): void
    {
        $leitor = $this->leitorAtual();
        if (!$this->moduloLigado() || $leitor === null || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Não foi possível cancelar a reserva.', 'error');
            $this->redirect($this->baseUrl() . '/meus');
            return;
        }
        $resultado = $this->circulacao->cancelarReserva((int) $id, (int) $leitor['referencia_id'], (int) $leitor['id']);
        if (empty($resultado['ok'])) {
            $this->setFlashMessage((string) ($resultado['erro'] ?? 'Não foi possível cancelar.'), 'error');
        } else {
            $this->setFlashMessage('Reserva cancelada.', 'success');
        }
        $this->redirect($this->baseUrl() . '/meus');
    }

    public function ativa(): void
    {
        if (!$this->moduloLigado() || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Não foi possível trocar a biblioteca.', 'error');
            $this->redirect($this->baseUrl());
            return;
        }
        $user = $this->auth->getUser();
        $escopo = $this->escopoPortal();
        $lista = $this->tipo() === 'professor'
            ? $escopo->bibliotecasDoProfessor((int) ($user['id'] ?? 0))
            : $escopo->bibliotecasDoAluno((int) ($user['id'] ?? 0));
        $ok = $escopo->trocar((int) ($_POST['biblioteca_id'] ?? 0), $lista);
        $this->setFlashMessage($ok ? 'Biblioteca alterada.' : 'Biblioteca indisponível.', $ok ? 'success' : 'error');
        $this->redirect($this->baseUrl());
    }

    private function contextoLayout(): array
    {
        $user = $this->auth->getUser();
        $id = (int) ($user['id'] ?? 0);
        if ($this->tipo() === 'aluno') {
            $aluno = $this->db->fetch(
                'SELECT a.*, a.nome AS nome_aluno, t.nome AS turma_nome
                 FROM alunos a LEFT JOIN turmas t ON t.id = a.turma_id WHERE a.id = :id',
                ['id' => $id]
            );

            return ['aluno' => is_array($aluno) ? $aluno : ['nome_aluno' => $user['nome'] ?? '']];
        }
        $professor = $this->db->fetch('SELECT * FROM professores WHERE id = :id', ['id' => $id]);

        return ['professor' => is_array($professor) ? $professor : ['nome' => $user['nome'] ?? '']];
    }

    private function leitorAtual(): ?array
    {
        if (!$this->catalogo->model()->esquemaPronto()) {
            return null;
        }
        $user = $this->auth->getUser();
        $leitor = $this->catalogo->garantirLeitorPortal($this->tipo(), (int) ($user['id'] ?? 0));

        return $leitor;
    }

    private function moduloLigado(): bool
    {
        if (!\App\Core\LayoutHelper::isModuleEnabled('biblioteca')) {
            $this->setFlashMessage('A biblioteca está desativada.', 'error');
            $this->redirect($this->home());
            return false;
        }
        if (!$this->catalogo->model()->esquemaPronto()) {
            $this->setFlashMessage('A biblioteca ainda não foi instalada nesta escola.', 'error');
            $this->redirect($this->home());
            return false;
        }
        $user = $this->auth->getUser();
        $this->escopoPortal()->ligarPortal($this->tipo(), (int) ($user['id'] ?? 0));

        return true;
    }

    private function escopoPortal(): BibliotecaEscopoService
    {
        return new BibliotecaEscopoService($this->catalogo->model());
    }

    private function viewPortal(): string
    {
        return $this->tipo() === 'professor' ? 'professor/biblioteca/portal' : 'aluno/biblioteca/portal';
    }
}
