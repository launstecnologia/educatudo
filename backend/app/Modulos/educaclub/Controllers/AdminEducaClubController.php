<?php

namespace App\Modulos\EducaClub\Controllers;

use App\Core\AuthManager;
use App\Core\BaseController;
use App\Core\LayoutHelper;
use App\Modulos\EducaClub\Services\EducaClubAlbumService;
use App\Modulos\EducaClub\Services\EducaClubAprovacaoService;
use App\Modulos\EducaClub\Services\EducaClubInteracaoService;
use App\Modulos\EducaClub\Services\EducaClubPublicacaoService;
use App\Modulos\EducaClub\Services\EducaClubStoryService;

class AdminEducaClubController extends BaseController
{
    private AuthManager $auth;
    private EducaClubPublicacaoService $service;

    public function __construct()
    {
        parent::__construct();
        $this->auth = new AuthManager();
        $this->service = new EducaClubPublicacaoService();
        $user = $this->auth->getUser();
        if (!$this->auth->isLoggedIn() || !in_array($user['tipo'] ?? '', ['admin', 'admin_escola'], true)) {
            $this->redirect('/admin');
        }
        if (!LayoutHelper::isModuleEnabled('educaclub')) {
            $this->setFlashMessage('EducaClub não está habilitado nesta escola.', 'error');
            $this->redirect(URL . '/admin/dashboard');
        }
    }

    public function index(): void
    {
        $pagina = max(1, (int) ($_GET['page'] ?? 1));
        $filtros = [
            'status' => trim((string) ($_GET['status'] ?? '')),
            'turma_id' => (int) ($_GET['turma_id'] ?? 0),
            'categoria_id' => (int) ($_GET['categoria_id'] ?? 0),
        ];
        $lista = $this->service->listarAdmin($filtros, $pagina);
        $publicacoes = $this->service->hidratar($lista['itens'], URL . '/admin/educaclub/midia');
        $this->viewWithLayout('admin', 'admin/educaclub/index', [
            'title' => 'EducaClub',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'publicacoes' => (new EducaClubInteracaoService())->anexar($publicacoes, null),
            'pagina' => $lista['pagina'],
            'paginas' => $lista['paginas'],
            'total' => $lista['total'],
            'filtros' => $filtros,
            'turmas' => $this->service->turmasAtivas(),
            'categorias' => $this->service->categorias(true),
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
        $autor = $this->autor();
        if (!$publicacao || !$this->service->podeEditar($autor, $publicacao)) {
            $this->setFlashMessage('Publicação não encontrada.', 'error');
            $this->redirect(URL . '/admin/educaclub');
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

    public function interacoes($id): void
    {
        $publicacao = $this->service->porId((int) $id);
        if (!$publicacao || ($publicacao['status'] ?? '') === 'excluida') {
            $this->setFlashMessage('Publicação não encontrada.', 'error');
            $this->redirect(URL . '/admin/educaclub');
        }
        $hidratada = $this->service->hidratar([$publicacao], URL . '/admin/educaclub/midia');
        $this->viewWithLayout('admin', 'admin/educaclub/interacoes', [
            'title' => 'Interações',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'publicacao' => $hidratada[0] ?? $publicacao,
            'painel' => (new EducaClubInteracaoService())->painel((int) $id),
        ]);
    }

    public function excluir($id): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect(URL . '/admin/educaclub');
        }
        try {
            $this->service->excluir($this->autor(), (int) $id);
            $this->setFlashMessage('Publicação excluída.', 'success');
        } catch (\InvalidArgumentException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect(URL . '/admin/educaclub');
    }

    public function configuracoes(): void
    {
        $this->viewWithLayout('admin', 'admin/educaclub/config', [
            'title' => 'Configurações do EducaClub',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'configuracao' => $this->service->configuracao(),
            'categorias' => $this->service->categorias(),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function salvarConfiguracoes(): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect(URL . '/admin/educaclub/configuracoes');
        }
        try {
            $this->service->salvarConfiguracao($_POST);
            $alunoId = (int) ($_POST['imagem_aluno_id'] ?? 0);
            if ($alunoId > 0) {
                $this->service->definirImagemAluno($alunoId, !empty($_POST['imagem_permitido']));
            }
            $this->setFlashMessage('Configurações salvas.', 'success');
        } catch (\InvalidArgumentException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect(URL . '/admin/educaclub/configuracoes');
    }

    public function aprovacoes(): void
    {
        $_GET['status'] = 'aguardando_aprovacao';
        $this->index();
    }

    public function aprovar($id): void
    {
        $this->comCsrf(function () use ($id) {
            $status = (new EducaClubAprovacaoService())->aprovar($this->autor(), (int) $id);
            $this->setFlashMessage($status === 'agendada' ? 'Aprovada e agendada.' : 'Publicação aprovada.', 'success');
        });
    }

    public function rejeitar($id): void
    {
        $this->comCsrf(function () use ($id) {
            (new EducaClubAprovacaoService())->rejeitar($this->autor(), (int) $id, (string) ($_POST['motivo'] ?? ''));
            $this->setFlashMessage('Publicação rejeitada.', 'success');
        });
    }

    public function bloquear($id): void
    {
        $this->comCsrf(function () use ($id) {
            (new EducaClubAprovacaoService())->bloquear($this->autor(), (int) $id, !empty($_POST['bloquear']));
            $this->setFlashMessage('Interações atualizadas.', 'success');
        });
    }

    public function moderacao(): void
    {
        $interacao = new EducaClubInteracaoService();
        $this->viewWithLayout('admin', 'admin/educaclub/moderacao', [
            'title' => 'Moderação',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'comentarios' => $interacao->comentariosPendentes(),
            'denuncias' => $interacao->denunciasAbertas(),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function moderarComentario($id): void
    {
        $this->comCsrf(function () use ($id) {
            (new EducaClubInteracaoService())->moderarComentario((int) $id, (string) ($_POST['status'] ?? ''));
            $this->setFlashMessage('Comentário atualizado.', 'success');
        }, URL . '/admin/educaclub/moderacao');
    }

    public function resolverDenuncia($id): void
    {
        $this->comCsrf(function () use ($id) {
            (new EducaClubInteracaoService())->resolverDenuncia((int) $id, (string) ($_POST['status'] ?? ''));
            $this->setFlashMessage('Denúncia atualizada.', 'success');
        }, URL . '/admin/educaclub/moderacao');
    }

    public function albuns(): void
    {
        $this->viewWithLayout('admin', 'admin/educaclub/albuns', [
            'title' => 'Álbuns',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'albuns' => (new EducaClubAlbumService())->listarTodos(),
            'csrf_token' => $this->generateCsrfToken(),
            'formulario' => $this->dadosPublico(),
            'base' => URL . '/admin/educaclub',
        ]);
    }

    public function salvarAlbum(): void
    {
        $this->comCsrf(function () {
            (new EducaClubAlbumService())->salvar($this->autor(), $_POST, $_FILES['fotos'] ?? [], $_FILES['videos'] ?? []);
            $this->setFlashMessage('Álbum salvo.', 'success');
        }, URL . '/admin/educaclub/albuns');
    }

    public function stories(): void
    {
        $this->viewWithLayout('admin', 'admin/educaclub/stories', [
            'title' => 'Stories',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'csrf_token' => $this->generateCsrfToken(),
            'formulario' => $this->dadosPublico(),
            'base' => URL . '/admin/educaclub',
        ]);
    }

    public function salvarStory(): void
    {
        $this->comCsrf(function () {
            (new EducaClubStoryService())->criar($this->autor(), $_POST, $_FILES['midia'] ?? []);
            $this->setFlashMessage('Story publicado.', 'success');
        }, URL . '/admin/educaclub/stories');
    }

    /** @return array<string, mixed> */
    private function dadosPublico(): array
    {
        $config = $this->service->configuracao();
        return [
            'turmas' => $this->service->turmasAtivas(),
            'alunos' => $this->service->acesso()->alunosDasTurmas(array_map('intval', array_column($this->service->turmasAtivas(), 'id'))),
            'series' => $this->service->seriesAtivas(),
            'cursos' => $this->service->cursosAtivos(),
            'etapas' => $this->service->etapasAtivas(),
            'permite_escola' => true,
            'permite_individual' => !empty($config['publicacao_individual']),
        ];
    }

    private function comCsrf(callable $callback, string $destino = ''): void
    {
        $destino = $destino !== '' ? $destino : URL . '/admin/educaclub';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect($destino);
        }
        try {
            $callback();
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect($destino);
    }

    private function formulario(?array $publicacao): void
    {
        $turmas = $this->service->turmasAtivas();
        $itens = $publicacao ? $this->service->hidratar([$publicacao], URL . '/admin/educaclub/midia') : [];
        $this->viewWithLayout('admin', 'admin/educaclub/form', [
            'title' => $publicacao ? 'Editar publicação' : 'Nova publicação',
            'current_page' => 'educaclub',
            'user' => $this->auth->getUser(),
            'publicacao' => $itens[0] ?? null,
            'turmas' => $turmas,
            'alunos' => $this->service->acesso()->alunosDasTurmas(array_map('intval', array_column($turmas, 'id'))),
            'categorias' => $this->service->categorias(true),
            'series' => $this->service->seriesAtivas(),
            'cursos' => $this->service->cursosAtivos(),
            'etapas' => $this->service->etapasAtivas(),
            'permite_escola' => true,
            'alunos_marcados' => $publicacao ? $this->service->alunosMarcados((int) $publicacao['id']) : [],
            'permite_individual' => !empty($this->service->configuracao()['publicacao_individual']),
            'base' => URL . '/admin/educaclub',
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    private function gravar(?int $id): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect(URL . '/admin/educaclub');
        }
        try {
            $resultado = $this->service->salvar($this->autor(), $_POST, $_FILES['fotos'] ?? [], $id, $_FILES['videos'] ?? []);
            $this->setFlashMessage($this->mensagem($resultado['status']), 'success');
            $this->redirect(URL . '/admin/educaclub');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($id ? URL . '/admin/educaclub/' . $id . '/editar' : URL . '/admin/educaclub/criar');
        }
    }

    /** @return array{tipo: string, id: int} */
    private function autor(): array
    {
        $user = $this->auth->getUser();
        return ['tipo' => 'admin', 'id' => (int) ($user['id'] ?? 0)];
    }

    private function mensagem(string $status): string
    {
        return match ($status) {
            'rascunho' => 'Rascunho salvo.',
            'agendada' => 'Publicação agendada.',
            'aguardando_aprovacao' => 'Publicação enviada para aprovação.',
            default => 'Publicação disponível no feed.',
        };
    }
}

if (!class_exists('AdminEducaClubController', false) && class_exists(__NAMESPACE__ . '\\AdminEducaClubController', false)) {
    class_alias(__NAMESPACE__ . '\\AdminEducaClubController', 'AdminEducaClubController');
}
