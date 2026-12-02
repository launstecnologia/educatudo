<?php

namespace App\Modulos\EducaClub\Controllers;

use App\Core\AuthManager;
use App\Core\BaseController;
use App\Core\LayoutHelper;
use App\Modulos\EducaClub\Services\EducaClubAlbumService;
use App\Modulos\EducaClub\Services\EducaClubInteracaoService;
use App\Modulos\EducaClub\Services\EducaClubPublicacaoService;
use App\Modulos\EducaClub\Services\EducaClubStoryService;

class ProfessorEducaClubController extends BaseController
{
    private AuthManager $auth;
    private EducaClubPublicacaoService $service;

    public function __construct()
    {
        parent::__construct();
        $this->auth = new AuthManager();
        $this->service = new EducaClubPublicacaoService();
        $user = $this->auth->getUser();
        if (!$this->auth->isLoggedIn() || ($user['tipo'] ?? '') !== 'professor') {
            $this->redirect('/professor');
        }
        if (!LayoutHelper::isModuleEnabled('educaclub')) {
            $this->setFlashMessage('EducaClub não está habilitado nesta escola.', 'error');
            $this->redirect(URL . '/professor/dashboard');
        }
    }

    public function index(): void
    {
        $user = $this->auth->getUser();
        $professorId = (int) ($user['id'] ?? 0);
        $visao = (string) ($_GET['visao'] ?? 'feed');
        $turmas = $this->service->acesso()->turmasDoProfessor($professorId);
        if ($visao === 'feed') {
            $alunos = $this->service->acesso()->alunosDasTurmas(array_map('intval', array_column($turmas, 'id')));
            $feed = $this->service->feed(
                $alunos,
                trim((string) ($_GET['cursor'] ?? '')) ?: null,
                10,
                (int) ($_GET['categoria_id'] ?? 0),
                ['tipo' => 'professor', 'id' => $professorId]
            );
            $publicacoes = (new EducaClubInteracaoService())->anexar(
                $this->service->hidratar($feed['itens'], URL . '/professor/educaclub/midia'),
                ['tipo' => 'professor', 'id' => $professorId]
            );
            $proximo = $feed['proximo_cursor'];
            $pagina = 1;
            $paginas = 1;
        } else {
            $lista = $this->service->listarAutor('professor', $professorId, $visao, max(1, (int) ($_GET['page'] ?? 1)));
            $publicacoes = $this->service->hidratar($lista['itens'], URL . '/professor/educaclub/midia');
            $proximo = null;
            $pagina = $lista['pagina'];
            $paginas = $lista['paginas'];
        }
        $this->viewWithLayout('professor', 'professor/educaclub/index', [
            'title' => 'EducaClub',
            'current_page' => 'educaclub',
            'user' => $user,
            'publicacoes' => $publicacoes,
            'visao' => $visao,
            'proximo_cursor' => $proximo,
            'pagina' => $pagina,
            'paginas' => $paginas,
            'turmas' => $turmas,
            'categorias' => $this->service->categorias(true),
            'categoria_id' => (int) ($_GET['categoria_id'] ?? 0),
            'mostrar_views' => true,
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function criar(): void
    {
        $this->formulario(null);
    }

    public function editar($id): void
    {
        $publicacao = $this->service->porId((int) $id);
        if (!$publicacao || !$this->service->podeEditar($this->autor(), $publicacao)) {
            $this->setFlashMessage('Publicação não encontrada.', 'error');
            $this->redirect(URL . '/professor/educaclub');
        }
        $this->formulario($publicacao);
    }

    public function salvar(): void
    {
        $this->gravar(null);
    }

    public function atualizar($id): void
    {
        $this->gravar((int) $id);
    }

    public function excluir($id): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect(URL . '/professor/educaclub');
        }
        try {
            $this->service->excluir($this->autor(), (int) $id);
            $this->setFlashMessage('Publicação excluída.', 'success');
        } catch (\InvalidArgumentException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect(URL . '/professor/educaclub');
    }

    public function albuns(): void
    {
        $turmas = $this->service->acesso()->turmasDoProfessor((int) $this->autor()['id']);
        $this->viewWithLayout('professor', 'professor/educaclub/albuns', [
            'title' => 'Álbuns',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'albuns' => (new EducaClubAlbumService())->listarAutor('professor', (int) $this->autor()['id']),
            'csrf_token' => $this->generateCsrfToken(),
            'formulario' => [
                'turmas' => $turmas,
                'alunos' => $this->service->acesso()->alunosDasTurmas(array_map('intval', array_column($turmas, 'id'))),
                'series' => [],
                'cursos' => [],
                'etapas' => [],
                'permite_escola' => false,
                'permite_individual' => !empty($this->service->configuracao()['publicacao_individual']),
            ],
            'base' => URL . '/professor/educaclub',
        ]);
    }

    public function salvarAlbum(): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect(URL . '/professor/educaclub/albuns');
        }
        try {
            (new EducaClubAlbumService())->salvar($this->autor(), $_POST, $_FILES['fotos'] ?? [], $_FILES['videos'] ?? []);
            $this->setFlashMessage('Álbum salvo.', 'success');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect(URL . '/professor/educaclub/albuns');
    }

    public function stories(): void
    {
        $turmas = $this->service->acesso()->turmasDoProfessor((int) $this->autor()['id']);
        $this->viewWithLayout('professor', 'professor/educaclub/stories', [
            'title' => 'Stories',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'csrf_token' => $this->generateCsrfToken(),
            'formulario' => [
                'turmas' => $turmas,
                'alunos' => $this->service->acesso()->alunosDasTurmas(array_map('intval', array_column($turmas, 'id'))),
                'series' => [],
                'cursos' => [],
                'etapas' => [],
                'permite_escola' => false,
                'permite_individual' => !empty($this->service->configuracao()['publicacao_individual']),
            ],
            'base' => URL . '/professor/educaclub',
        ]);
    }

    public function salvarStory(): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect(URL . '/professor/educaclub/stories');
        }
        try {
            (new EducaClubStoryService())->criar($this->autor(), $_POST, $_FILES['midia'] ?? []);
            $this->setFlashMessage('Story publicado.', 'success');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect(URL . '/professor/educaclub/stories');
    }

    private function formulario(?array $publicacao): void
    {
        $turmas = $this->service->acesso()->turmasDoProfessor((int) $this->autor()['id']);
        $config = $this->service->configuracao();
        $itens = $publicacao ? $this->service->hidratar([$publicacao], URL . '/professor/educaclub/midia') : [];
        $this->viewWithLayout('professor', 'professor/educaclub/form', [
            'title' => $publicacao ? 'Editar publicação' : 'Nova publicação',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'publicacao' => $itens[0] ?? null,
            'turmas' => $turmas,
            'alunos' => $this->service->acesso()->alunosDasTurmas(array_map('intval', array_column($turmas, 'id'))),
            'categorias' => $this->service->categorias(true),
            'series' => [],
            'cursos' => [],
            'etapas' => [],
            'permite_escola' => false,
            'permite_individual' => !empty($config['publicacao_individual']),
            'alunos_marcados' => $publicacao ? $this->service->alunosMarcados((int) $publicacao['id']) : [],
            'base' => URL . '/professor/educaclub',
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    private function gravar(?int $id): void
    {
        $destino = $id ? URL . '/professor/educaclub/' . $id . '/editar' : URL . '/professor/educaclub/criar';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect($destino);
        }
        try {
            $resultado = $this->service->salvar($this->autor(), $_POST, $_FILES['fotos'] ?? [], $id, $_FILES['videos'] ?? []);
            $this->setFlashMessage($this->mensagem($resultado['status']), 'success');
            $this->redirect(URL . '/professor/educaclub');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($destino);
        }
    }

    /** @return array{tipo: string, id: int} */
    private function autor(): array
    {
        $user = $this->auth->getUser();
        return ['tipo' => 'professor', 'id' => (int) ($user['id'] ?? 0)];
    }

    private function mensagem(string $status): string
    {
        return match ($status) {
            'rascunho' => 'Rascunho salvo.',
            'agendada' => 'Publicação agendada.',
            'aguardando_aprovacao' => 'Publicação enviada para aprovação da coordenação.',
            default => 'Publicação disponível para os responsáveis.',
        };
    }
}

if (!class_exists('ProfessorEducaClubController', false) && class_exists(__NAMESPACE__ . '\\ProfessorEducaClubController', false)) {
    class_alias(__NAMESPACE__ . '\\ProfessorEducaClubController', 'ProfessorEducaClubController');
}
