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
        $formulario = $this->dadosFormularioLista($turmas);
        $this->viewWithLayout('professor', 'professor/educaclub/index', array_merge([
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
            'flash' => $this->getFlashMessage(),
        ], $formulario));
    }

    public function criar(): void
    {
        $this->redirect(URL . '/professor/educaclub?novo=1');
    }

    public function editar($id): void
    {
        $publicacao = $this->service->porId((int) $id);
        if (!$publicacao || !$this->service->podeEditar($this->autor(), $publicacao)) {
            $this->setFlashMessage('Publicação não encontrada.', 'error');
            $this->redirect(URL . '/professor/educaclub');
        }
        $this->redirect(URL . '/professor/educaclub?editar=' . (int) $id);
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

    /**
     * @param list<array<string,mixed>> $turmas
     * @return array<string,mixed>
     */
    private function dadosFormularioLista(array $turmas): array
    {
        $config = $this->service->configuracao();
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
                $publicacao = $this->mesclarMidiasDoBanco($publicacao, $editarId, URL . '/professor/educaclub/midia');
            }
        } elseif ($editarId > 0) {
            $atual = $this->service->porId($editarId);
            if ($atual && $this->service->podeEditar($this->autor(), $atual)) {
                $itens = $this->service->hidratar([$atual], URL . '/professor/educaclub/midia');
                $publicacao = $itens[0] ?? $atual;
                $alunosMarcados = $this->service->alunosMarcados($editarId);
                $abrir = true;
            }
        }

        return [
            'publicacao' => $publicacao,
            'alunos_formulario' => $this->service->acesso()->alunosDasTurmas(array_map('intval', array_column($turmas, 'id'))),
            'series' => [],
            'cursos' => [],
            'etapas' => [],
            'permite_escola' => false,
            'alunos_marcados' => $alunosMarcados,
            'permite_individual' => !empty($config['publicacao_individual']),
            'base' => URL . '/professor/educaclub',
            'abrir_formulario' => $abrir,
        ];
    }

    private function gravar(?int $id): void
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect(URL . '/professor/educaclub');
        }
        try {
            $resultado = $this->service->salvar($this->autor(), $_POST, $_FILES['fotos'] ?? [], $id, $_FILES['videos'] ?? []);
            unset($_SESSION['educaclub_formulario']);
            $this->setFlashMessage($this->mensagem($resultado['status']), 'success');
            $this->redirect(URL . '/professor/educaclub');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->guardarRascunhoFormulario($_POST, $id);
            $this->setFlashMessage($e->getMessage(), 'error');
            $destino = $id
                ? URL . '/professor/educaclub?editar=' . $id
                : URL . '/professor/educaclub?novo=1';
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
