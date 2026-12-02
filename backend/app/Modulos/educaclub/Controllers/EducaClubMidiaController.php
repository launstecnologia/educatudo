<?php

namespace App\Modulos\EducaClub\Controllers;

use App\Core\AuthManager;
use App\Core\BaseController;
use App\Core\Database;
use App\Core\LayoutHelper;
use App\Modulos\EducaClub\Services\EducaClubPublicacaoService;

class EducaClubMidiaController extends BaseController
{
    private EducaClubPublicacaoService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new EducaClubPublicacaoService();
    }

    public function admin($id): void
    {
        $this->exigirSessao(['admin', 'admin_escola']);
        $midia = $this->midia((int) $id);
        if (!$midia) {
            http_response_code(404);
            exit;
        }
        $this->service->midiaService()->entregar((string) $midia['chave'], (string) ($midia['mime'] ?? 'image/jpeg'));
    }

    public function professor($id): void
    {
        $user = $this->exigirSessao(['professor']);
        $midia = $this->midia((int) $id);
        if (!$midia) {
            http_response_code(404);
            exit;
        }
        $autor = ['tipo' => 'professor', 'id' => (int) ($user['id'] ?? 0)];
        $turmas = $this->service->acesso()->turmasDoProfessor($autor['id']);
        $alunos = $this->service->acesso()->alunosDasTurmas(array_map('intval', array_column($turmas, 'id')));
        if ((int) ($midia['publicacao_id'] ?? 0) <= 0) {
            $extra = $this->service->midiaVisivel((int) $id, $alunos);
            if (!$extra) {
                http_response_code(404);
                exit;
            }
            $this->service->midiaService()->entregar((string) $extra['chave'], (string) ($extra['mime'] ?? 'image/jpeg'));
        }
        $publicacao = $this->service->porId((int) $midia['publicacao_id']);
        $doAutor = $publicacao && $this->service->podeEditar($autor, $publicacao);
        $daTurma = $publicacao
            && ($publicacao['alcance'] ?? '') !== 'aluno'
            && $this->service->acesso()->publicacaoVisivelParaAlunos($publicacao, $alunos);
        $pode = $doAutor || $daTurma;
        if (!$pode) {
            http_response_code(404);
            exit;
        }
        $this->service->midiaService()->entregar((string) $midia['chave'], (string) ($midia['mime'] ?? 'image/jpeg'));
    }

    public function pais($id): void
    {
        $user = $this->exigirSessao(['pai']);
        $alunos = $this->service->acesso()->alunosDoResponsavel((int) ($user['id'] ?? 0));
        $midia = $this->service->midiaVisivel((int) $id, $alunos);
        if (!$midia) {
            http_response_code(404);
            exit;
        }
        $this->service->midiaService()->entregar((string) $midia['chave'], (string) ($midia['mime'] ?? 'image/jpeg'));
    }

    public function api($id): void
    {
        $responsavelId = (int) \App\Middleware\MobileApiAuthMiddleware::$parentId;
        if ($responsavelId <= 0 || !LayoutHelper::isModuleEnabled('educaclub')) {
            $this->json(['error' => ['code' => 'not_found', 'message' => 'Fotografia não encontrada.']], 404);
        }
        $alunos = $this->service->acesso()->alunosDoResponsavel($responsavelId);
        $midia = $this->service->midiaVisivel((int) $id, $alunos);
        if (!$midia) {
            $this->json(['error' => ['code' => 'not_found', 'message' => 'Fotografia não encontrada.']], 404);
        }
        $this->service->midiaService()->entregar((string) $midia['chave'], (string) ($midia['mime'] ?? 'image/jpeg'));
    }

    /** @param list<string> $tipos @return array<string, mixed> */
    private function exigirSessao(array $tipos): array
    {
        $auth = new AuthManager();
        $user = $auth->getUser();
        if (!$auth->isLoggedIn() || !in_array($user['tipo'] ?? '', $tipos, true) || !LayoutHelper::isModuleEnabled('educaclub')) {
            http_response_code(404);
            exit;
        }
        return is_array($user) ? $user : [];
    }

    private function midia(int $id): ?array
    {
        $row = Database::getInstance()->fetch('SELECT * FROM educaclub_midias WHERE id = :id', ['id' => $id]);
        return $row ?: null;
    }
}

if (!class_exists('EducaClubMidiaController', false) && class_exists(__NAMESPACE__ . '\\EducaClubMidiaController', false)) {
    class_alias(__NAMESPACE__ . '\\EducaClubMidiaController', 'EducaClubMidiaController');
}
