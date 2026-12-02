<?php

namespace App\API\Controllers\V1;

use App\Core\BaseController;
use App\Core\LayoutHelper;
use App\Middleware\MobileApiAuthMiddleware;
use App\Modulos\EducaClub\Services\EducaClubAlbumService;
use App\Modulos\EducaClub\Services\EducaClubInteracaoService;
use App\Modulos\EducaClub\Services\EducaClubPublicacaoService;
use App\Modulos\EducaClub\Services\EducaClubStoryService;

class MobileEducaClubController extends BaseController
{
    private EducaClubPublicacaoService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new EducaClubPublicacaoService();
    }

    public function feed(): void
    {
        $responsavelId = (int) MobileApiAuthMiddleware::$parentId;
        if ($responsavelId <= 0) {
            $this->json(['error' => ['code' => 'unauthorized', 'message' => 'Não autorizado.']], 401);
        }
        if (!LayoutHelper::isModuleEnabled('educaclub')) {
            $this->json(['error' => ['code' => 'disabled', 'message' => 'EducaClub não está habilitado nesta escola.']], 404);
        }
        $config = $this->service->configuracao();
        if (empty($config['feed_habilitado'])) {
            $this->json(['data' => [], 'meta' => ['next_cursor' => null]]);
        }
        $alunoId = (int) ($_GET['aluno_id'] ?? $_GET['student_id'] ?? 0);
        $alunos = $this->service->acesso()->alunosDoResponsavel($responsavelId, $alunoId);
        if ($alunoId > 0 && $alunos === []) {
            $this->json(['error' => ['code' => 'forbidden', 'message' => 'Aluno não vinculado.']], 403);
        }
        $feed = $this->service->feed(
            $alunos,
            trim((string) ($_GET['cursor'] ?? '')) ?: null,
            (int) ($_GET['limit'] ?? 10),
            (int) ($_GET['categoria_id'] ?? 0)
        );
        $usuario = ['tipo' => 'responsavel', 'id' => $responsavelId];
        $interacao = new EducaClubInteracaoService();
        $itens = $interacao->anexar($this->service->hidratar($feed['itens'], ''), $usuario);
        $interacao->registrarVisualizacoes(array_map(static fn ($item) => (int) $item['id'], $itens), 'responsavel', $responsavelId);
        $this->json([
            'data' => array_map(function (array $item) use ($alunos) {
                $item['filhos_turma'] = $this->service->acesso()->filhosCobertos($item['publicos'] ?? [], $alunos);
                return $this->service->serializarApi($item);
            }, $itens),
            'meta' => ['next_cursor' => $feed['proximo_cursor']],
        ]);
    }

    public function reagir($id): void
    {
        $this->agir(function (array $usuario, array $alunos) use ($id) {
            (new EducaClubInteracaoService())->reagir($usuario, (int) $id, (string) ($this->corpo()['tipo'] ?? ''), $alunos);
            $this->json(['data' => ['ok' => true]]);
        });
    }

    public function removerReacao($id): void
    {
        $this->agir(function (array $usuario) use ($id) {
            (new EducaClubInteracaoService())->removerReacao($usuario, (int) $id);
            $this->json(['data' => ['ok' => true]]);
        });
    }

    public function comentarios($id): void
    {
        $this->agir(function (array $usuario, array $alunos) use ($id) {
            $this->publicacaoVisivel((int) $id, $alunos);
            $rows = (new EducaClubInteracaoService())->listarComentarios((int) $id, $usuario);
            $this->json(['data' => array_map(static function (array $row) {
                return [
                    'id' => (int) $row['id'],
                    'parent_id' => $row['comentario_pai_id'] !== null ? (int) $row['comentario_pai_id'] : null,
                    'author_name' => (string) $row['autor_nome'],
                    'text' => (string) $row['texto'],
                    'status' => (string) $row['status'],
                    'mine' => (bool) $row['meu'],
                ];
            }, $rows)]);
        });
    }

    public function comentar($id): void
    {
        $this->agir(function (array $usuario, array $alunos) use ($id) {
            $corpo = $this->corpo();
            $pai = (int) ($corpo['parent_id'] ?? 0);
            $novo = (new EducaClubInteracaoService())->comentar(
                $usuario,
                (int) $id,
                (string) ($corpo['text'] ?? ''),
                $pai > 0 ? $pai : null,
                $alunos
            );
            $this->json(['data' => ['id' => $novo]], 201);
        });
    }

    public function denunciar(): void
    {
        $this->agir(function (array $usuario, array $alunos) {
            $corpo = $this->corpo();
            $alvo = (string) ($corpo['target_type'] ?? '');
            if ($alvo === 'post') {
                $alvo = 'publicacao';
            }
            if ($alvo === 'comment') {
                $alvo = 'comentario';
            }
            (new EducaClubInteracaoService())->denunciar(
                $usuario,
                $alvo,
                (int) ($corpo['target_id'] ?? 0),
                (string) ($corpo['reason'] ?? ''),
                $alunos
            );
            $this->json(['data' => ['ok' => true]]);
        });
    }

    public function stories(): void
    {
        $this->agir(function (array $usuario, array $alunos) {
            $rows = (new EducaClubStoryService())->listarParaAlunos($alunos);
            $this->json(['data' => array_map(static function (array $story) {
                return [
                    'id' => (int) $story['id'],
                    'author_name' => (string) ($story['autor_nome'] ?? ''),
                    'text' => (string) ($story['texto'] ?? ''),
                    'expires_at' => $story['expira_em'],
                    'media_id' => (int) ($story['midia']['id'] ?? 0),
                    'media_type' => (string) ($story['midia']['tipo'] ?? 'foto'),
                ];
            }, $rows)]);
        });
    }

    public function verStory($id): void
    {
        $this->agir(function (array $usuario, array $alunos) use ($id) {
            (new EducaClubStoryService())->registrarVista((int) $id, 'responsavel', (int) $usuario['id'], $alunos);
            $this->json(['data' => ['ok' => true]]);
        });
    }

    public function albuns(): void
    {
        $this->agir(function (array $usuario, array $alunos) {
            $rows = (new EducaClubAlbumService())->listarParaAlunos($alunos);
            $this->json(['data' => array_map(static function (array $album) {
                $midias = [];
                foreach ($album['midias'] as $midia) {
                    $midias[] = [
                        'id' => (int) $midia['id'],
                        'type' => (string) ($midia['tipo'] ?? 'foto'),
                    ];
                }
                return [
                    'id' => (int) $album['id'],
                    'title' => (string) $album['titulo'],
                    'description' => (string) ($album['descricao'] ?? ''),
                    'media' => $midias,
                ];
            }, $rows)]);
        });
    }

    /** @param callable(array{tipo: string, id: int}, list<array<string, mixed>>): void $callback */
    private function agir(callable $callback): void
    {
        $responsavelId = (int) MobileApiAuthMiddleware::$parentId;
        if ($responsavelId <= 0) {
            $this->json(['error' => ['code' => 'unauthorized', 'message' => 'Não autorizado.']], 401);
        }
        if (!LayoutHelper::isModuleEnabled('educaclub')) {
            $this->json(['error' => ['code' => 'disabled', 'message' => 'EducaClub não está habilitado nesta escola.']], 404);
        }
        $usuario = ['tipo' => 'responsavel', 'id' => $responsavelId];
        $alunos = $this->service->acesso()->alunosDoResponsavel($responsavelId);
        try {
            $callback($usuario, $alunos);
        } catch (\InvalidArgumentException $e) {
            $this->json(['error' => ['code' => 'invalid', 'message' => $e->getMessage()]], 422);
        }
    }

    /** @param list<array<string, mixed>> $alunos */
    private function publicacaoVisivel(int $id, array $alunos): void
    {
        $publicacao = $this->service->porId($id);
        if (!$publicacao || !$this->service->acesso()->publicacaoVisivelParaAlunos($publicacao, $alunos)) {
            throw new \InvalidArgumentException('Publicação não encontrada.');
        }
    }

    /** @return array<string, mixed> */
    private function corpo(): array
    {
        $json = json_decode((string) file_get_contents('php://input'), true);
        return is_array($json) ? $json : $_POST;
    }
}

if (!class_exists('MobileEducaClubController', false) && class_exists(__NAMESPACE__ . '\\MobileEducaClubController', false)) {
    class_alias(__NAMESPACE__ . '\\MobileEducaClubController', 'MobileEducaClubController');
}
