<?php

namespace App\Modulos\EducaClub\Controllers;

use App\Core\AuthManager;
use App\Core\BaseController;
use App\Core\LayoutHelper;
use App\Modulos\EducaClub\Services\EducaClubAlbumService;
use App\Modulos\EducaClub\Services\EducaClubInteracaoService;
use App\Modulos\EducaClub\Services\EducaClubPublicacaoService;
use App\Modulos\EducaClub\Services\EducaClubStoryService;

class PaisEducaClubController extends BaseController
{
    private AuthManager $auth;
    private EducaClubPublicacaoService $service;

    public function __construct()
    {
        parent::__construct();
        $this->auth = new AuthManager();
        $this->service = new EducaClubPublicacaoService();
        $user = $this->auth->getUser();
        if (!$this->auth->isLoggedIn() || ($user['tipo'] ?? '') !== 'pai') {
            $this->redirect('/pais');
        }
        if (!LayoutHelper::isModuleEnabled('educaclub')) {
            $this->setFlashMessage('EducaClub não está habilitado nesta escola.', 'error');
            $this->redirect(URL . '/pais/dashboard');
        }
    }

    public function index(): void
    {
        $responsavelId = (int) ($this->auth->getUser()['id'] ?? 0);
        $alunoId = (int) ($_GET['aluno_id'] ?? 0);
        $alunos = $this->service->acesso()->alunosDoResponsavel($responsavelId, $alunoId);
        if ($alunoId > 0 && $alunos === []) {
            $this->setFlashMessage('Aluno não vinculado.', 'error');
            $this->redirect(URL . '/pais/educaclub');
        }
        $config = $this->service->configuracao();
        $feed = ['itens' => [], 'proximo_cursor' => null];
        if (!empty($config['feed_habilitado'])) {
            $feed = $this->service->feed(
                $alunos,
                trim((string) ($_GET['cursor'] ?? '')) ?: null,
                10,
                (int) ($_GET['categoria_id'] ?? 0)
            );
        }
        $usuario = $this->usuario();
        $interacao = new EducaClubInteracaoService();
        $publicacoes = $interacao->anexar(
            $this->service->hidratar($feed['itens'], URL . '/pais/educaclub/midia'),
            $usuario
        );
        foreach ($publicacoes as &$publicacao) {
            $publicacao['comentarios'] = $interacao->listarComentarios((int) $publicacao['id'], $usuario);
            $publicacao['filhos_turma'] = $this->service->acesso()->filhosCobertos($publicacao['publicos'] ?? [], $alunos);
        }
        unset($publicacao);
        $interacao->registrarVisualizacoes(
            array_map(static fn ($item) => (int) $item['id'], $publicacoes),
            'responsavel',
            $usuario['id']
        );
        $stories = !empty($config['stories_habilitados'])
            ? (new EducaClubStoryService())->listarParaAlunos($alunos)
            : [];
        $this->viewWithLayout('parent', 'parents/educaclub/index', [
            'title' => 'EducaClub',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'filhos' => $this->service->acesso()->alunosDoResponsavel($responsavelId),
            'aluno_id' => $alunoId,
            'feed_habilitado' => !empty($config['feed_habilitado']),
            'publicacoes' => $publicacoes,
            'stories' => $stories,
            'proximo_cursor' => $feed['proximo_cursor'],
            'categorias' => $this->service->categorias(true),
            'categoria_id' => (int) ($_GET['categoria_id'] ?? 0),
            'mostrar_interacao' => true,
            'midia_base' => URL . '/pais/educaclub/midia',
            'csrf_token' => $this->generateCsrfToken(),
            'configuracao' => $config,
        ]);
    }

    public function reagir($id): void
    {
        $this->acao(function () use ($id) {
            (new EducaClubInteracaoService())->reagir($this->usuario(), (int) $id, (string) ($_POST['tipo'] ?? ''), $this->alunos());
        });
    }

    public function removerReacao($id): void
    {
        $this->acao(function () use ($id) {
            (new EducaClubInteracaoService())->removerReacao($this->usuario(), (int) $id);
        });
    }

    public function comentar($id): void
    {
        $this->acao(function () use ($id) {
            $pai = (int) ($_POST['comentario_pai_id'] ?? 0);
            (new EducaClubInteracaoService())->comentar(
                $this->usuario(),
                (int) $id,
                (string) ($_POST['texto'] ?? ''),
                $pai > 0 ? $pai : null,
                $this->alunos()
            );
        });
    }

    public function excluirComentario($id): void
    {
        $this->acao(function () use ($id) {
            (new EducaClubInteracaoService())->excluirComentario($this->usuario(), (int) $id);
        });
    }

    public function denunciar(): void
    {
        $this->acao(function () {
            (new EducaClubInteracaoService())->denunciar(
                $this->usuario(),
                (string) ($_POST['alvo_tipo'] ?? ''),
                (int) ($_POST['alvo_id'] ?? 0),
                (string) ($_POST['motivo'] ?? ''),
                $this->alunos()
            );
        });
    }

    public function albuns(): void
    {
        $alunos = $this->alunos();
        $this->viewWithLayout('parent', 'parents/educaclub/albuns', [
            'title' => 'Álbuns',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'albuns' => (new EducaClubAlbumService())->listarParaAlunos($alunos),
            'midia_base' => URL . '/pais/educaclub/midia',
        ]);
    }

    public function verStory($id): void
    {
        $this->acao(function () use ($id) {
            (new EducaClubStoryService())->registrarVista((int) $id, 'responsavel', $this->usuario()['id'], $this->alunos());
        });
    }

    /** @return array{tipo: string, id: int} */
    private function usuario(): array
    {
        return ['tipo' => 'responsavel', 'id' => (int) ($this->auth->getUser()['id'] ?? 0)];
    }

    /** @return list<array<string, mixed>> */
    private function alunos(): array
    {
        return $this->service->acesso()->alunosDoResponsavel($this->usuario()['id']);
    }

    private function acao(callable $callback): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect(URL . '/pais/educaclub');
        }
        try {
            $callback();
            $this->setFlashMessage('Registrado.', 'success');
        } catch (\InvalidArgumentException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect(URL . '/pais/educaclub');
    }
}

if (!class_exists('PaisEducaClubController', false) && class_exists(__NAMESPACE__ . '\\PaisEducaClubController', false)) {
    class_alias(__NAMESPACE__ . '\\PaisEducaClubController', 'PaisEducaClubController');
}
