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
        $formulario = $this->dadosFormularioLista();
        $this->viewWithLayout('admin', 'admin/educaclub/index', array_merge([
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
            'flash' => $this->getFlashMessage(),
        ], $formulario));
    }

    public function criar(): void
    {
        $this->redirect(URL . '/admin/educaclub?novo=1');
    }

    public function editar($id): void
    {
        $publicacao = $this->service->porId((int) $id);
        $autor = $this->autor();
        if (!$publicacao || !$this->service->podeEditar($autor, $publicacao)) {
            $this->setFlashMessage('Publicação não encontrada.', 'error');
            $this->redirect(URL . '/admin/educaclub');
        }
        $this->redirect(URL . '/admin/educaclub?editar=' . (int) $id);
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

    /** @return array<string,mixed> */
    private function dadosFormularioLista(): array
    {
        $turmas = $this->service->turmasAtivas();
        $rascunho = $this->consumirRascunhoFormulario();
        $editarId = (int) ($_GET['editar'] ?? 0);
        $abrirNovo = isset($_GET['novo']) || ($rascunho !== null && empty($rascunho['id']));
        $publicacao = null;
        $alunosMarcados = [];
        $abrir = $abrirNovo;

        if ($rascunho !== null) {
            $publicacao = $rascunho['publicacao'];
            $alunosMarcados = $rascunho['alunos_marcados'];
            $abrir = true;
            if (!empty($rascunho['id'])) {
                $editarId = (int) $rascunho['id'];
                $publicacao = $this->mesclarMidiasDoBanco($publicacao, $editarId, URL . '/admin/educaclub/midia');
            }
        } elseif ($editarId > 0) {
            $atual = $this->service->porId($editarId);
            if ($atual && $this->service->podeEditar($this->autor(), $atual)) {
                $itens = $this->service->hidratar([$atual], URL . '/admin/educaclub/midia');
                $publicacao = $itens[0] ?? $atual;
                $alunosMarcados = $this->service->alunosMarcados($editarId);
                $abrir = true;
            }
        }

        return [
            'publicacao' => $publicacao,
            'alunos_formulario' => $this->service->acesso()->alunosDasTurmas(array_map('intval', array_column($turmas, 'id'))),
            'series' => $this->service->seriesAtivas(),
            'cursos' => $this->service->cursosAtivos(),
            'etapas' => $this->service->etapasAtivas(),
            'permite_escola' => true,
            'alunos_marcados' => $alunosMarcados,
            'permite_individual' => !empty($this->service->configuracao()['publicacao_individual']),
            'base' => URL . '/admin/educaclub',
            'abrir_formulario' => $abrir,
        ];
    }

    private function gravar(?int $id): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect(URL . '/admin/educaclub');
        }
        try {
            $resultado = $this->service->salvar($this->autor(), $_POST, $_FILES['fotos'] ?? [], $id, $_FILES['videos'] ?? []);
            unset($_SESSION['educaclub_formulario']);
            $this->setFlashMessage($this->mensagem($resultado['status']), 'success');
            $this->redirect(URL . '/admin/educaclub');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->guardarRascunhoFormulario($_POST, $id);
            $this->setFlashMessage($e->getMessage(), 'error');
            $destino = $id
                ? URL . '/admin/educaclub?editar=' . $id
                : URL . '/admin/educaclub?novo=1';
            $this->redirect($destino);
        }
    }

    /** @param array<string,mixed> $post */
    private function guardarRascunhoFormulario(array $post, ?int $id): void
    {
        $_SESSION['educaclub_formulario'] = [
            'id' => $id,
            'publicacao' => $this->montarPublicacaoDoPost($post, $id),
            'alunos_marcados' => array_values(array_unique(array_filter(array_map('intval', (array) ($post['alunos_identificaveis'] ?? []))))),
        ];
    }

    /** @return array{id:?int,publicacao:array<string,mixed>,alunos_marcados:list<int>}|null */
    private function consumirRascunhoFormulario(): ?array
    {
        $dados = $_SESSION['educaclub_formulario'] ?? null;
        unset($_SESSION['educaclub_formulario']);
        if (!is_array($dados) || !isset($dados['publicacao']) || !is_array($dados['publicacao'])) {
            return null;
        }
        return [
            'id' => isset($dados['id']) ? (int) $dados['id'] : null,
            'publicacao' => $dados['publicacao'],
            'alunos_marcados' => array_values(array_map('intval', (array) ($dados['alunos_marcados'] ?? []))),
        ];
    }

    /**
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    private function montarPublicacaoDoPost(array $post, ?int $id): array
    {
        $alcance = (string) ($post['alcance'] ?? 'turma');
        $publicos = [];
        if ($alcance === 'escola') {
            $publicos[] = ['tipo' => 'escola', 'referencia_id' => 0, 'referencia_texto' => ''];
        } elseif ($alcance === 'etapa') {
            foreach ((array) ($post['publicos_texto'] ?? []) as $texto) {
                $texto = trim((string) $texto);
                if ($texto !== '') {
                    $publicos[] = ['tipo' => 'etapa', 'referencia_id' => 0, 'referencia_texto' => $texto];
                }
            }
        } else {
            $campo = [
                'turma' => 'turmas',
                'serie' => 'series',
                'curso' => 'cursos',
                'aluno' => 'alunos_publico',
            ][$alcance] ?? 'turmas';
            foreach ((array) ($post[$campo] ?? []) as $ref) {
                $refId = (int) $ref;
                if ($refId > 0) {
                    $publicos[] = ['tipo' => $alcance, 'referencia_id' => $refId, 'referencia_texto' => ''];
                }
            }
        }

        $remover = array_values(array_unique(array_filter(array_map('intval', (array) ($post['remover_midia'] ?? [])))));

        return [
            'id' => $id,
            'titulo' => (string) ($post['titulo'] ?? ''),
            'texto' => (string) ($post['texto'] ?? ''),
            'categoria_id' => (int) ($post['categoria_id'] ?? 0) ?: null,
            'data_atividade' => (string) ($post['data_atividade'] ?? ''),
            'alcance' => $alcance,
            'publicos' => $publicos,
            'fixada' => !empty($post['fixada']) ? 1 : 0,
            'permite_reacoes' => !empty($post['permite_reacoes']) ? 1 : 0,
            'permite_comentarios' => !empty($post['permite_comentarios']) ? 1 : 0,
            'enviar_notificacao' => !empty($post['enviar_notificacao']) ? 1 : 0,
            'agendada_para' => (string) ($post['agendada_para'] ?? ''),
            'midias' => [],
            'remover_midia_ids' => $remover,
        ];
    }

    /**
     * @param array<string,mixed> $publicacao
     * @return array<string,mixed>
     */
    private function mesclarMidiasDoBanco(array $publicacao, int $id, string $baseMidia): array
    {
        $atual = $this->service->porId($id);
        if (!$atual || !$this->service->podeEditar($this->autor(), $atual)) {
            return $publicacao;
        }
        $itens = $this->service->hidratar([$atual], $baseMidia);
        $midias = $itens[0]['midias'] ?? [];
        $remover = array_map('intval', (array) ($publicacao['remover_midia_ids'] ?? []));
        if ($remover !== []) {
            $midias = array_values(array_filter(
                is_array($midias) ? $midias : [],
                static fn ($m) => !in_array((int) ($m['id'] ?? 0), $remover, true)
            ));
        }
        $publicacao['midias'] = $midias;
        return $publicacao;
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
