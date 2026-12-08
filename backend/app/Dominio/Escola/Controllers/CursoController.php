<?php

namespace App\Dominio\Escola\Controllers;
/**
 * EducaTudo - CRUD Curso (tabela curso, estrutura normalizada - migration 023)
 */


use App\Helpers\AdminPasswordHelper;
use App\Core\AuthManager;
use App\Core\BaseController;
use App\Core\Database;
use App\Models\User\Student;
use App\Painel\Admin\Services\TrilhaCadastroService;

if (!class_exists(__NAMESPACE__ . '\\CursoController', false)) {
class CursoController extends BaseController
{
    private $auth;
    private $db;

    public function __construct()
    {
        parent::__construct();
        $this->auth = new AuthManager();
        $this->db = Database::getInstance();
        $user = $this->auth->getUser();
        if ($user && $user['tipo'] !== 'admin' && $user['tipo'] !== 'admin_escola') {
            $this->redirect('/admin');
        }
    }

    private function tableExists()
    {
        try {
            return $this->db->fetch("SHOW TABLES LIKE 'curso'") !== false;
        } catch (\Exception $e) {
            return false;
        }
    }

    /** Verifica se a tabela curso tem as colunas tipo e possui_serie (migration 030). */
    private function hasTipoPossuiSerie()
    {
        try {
            $c = $this->db->fetch(
                "SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'curso' AND COLUMN_NAME = 'tipo'"
            );
            return ($c['n'] ?? 0) > 0;
        } catch (\Exception $e) {
            return false;
        }
    }

    private function hasCor(): bool
    {
        try {
            $c = $this->db->fetch(
                "SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'curso' AND COLUMN_NAME = 'cor'"
            );
            return ($c['n'] ?? 0) > 0;
        } catch (\Exception $e) {
            return false;
        }
    }

    private function corDoPost(): ?string
    {
        $cor = strtolower(trim((string) ($_POST['cor'] ?? '')));
        if ($cor === '') {
            return null;
        }
        if (!preg_match('/^#[0-9a-f]{6}$/', $cor)) {
            throw new \Exception('Escolha uma cor válida.');
        }
        return $cor;
    }

    private function proximaOrdem(): int
    {
        $linha = $this->db->fetch("SELECT COALESCE(MAX(ordem), 0) AS maior FROM curso");
        if (!is_array($linha)) {
            return 1;
        }

        return ((int) $linha['maior']) + 1;
    }

    /**
     * @param array<string,mixed> $campos
     */
    private function gravarCurso(?int $id, array $campos): void
    {
        $permitidas = ['nome', 'descricao', 'ativo', 'ordem', 'tipo', 'possui_serie', 'cor'];
        foreach (array_keys($campos) as $col) {
            if (!in_array($col, $permitidas, true)) {
                throw new \Exception('Campo inválido.');
            }
        }
        if ($id === null) {
            $cols = array_keys($campos);
            $vals = array_map(static fn (string $col): string => ':' . $col, $cols);
            $this->db->insert(
                'INSERT INTO curso (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ')',
                $campos
            );
            return;
        }
        $sets = [];
        foreach (array_keys($campos) as $col) {
            $sets[] = $col . ' = :' . $col;
        }
        $campos['id'] = $id;
        $this->db->update(
            'UPDATE curso SET ' . implode(', ', $sets) . ' WHERE id = :id',
            $campos
        );
    }

    public function index()
    {
        $this->redirect('/admin/cursos-series', 301);
    }

    public function cursosSeries()
    {
        $user = $this->auth->getUser();
        if (!$this->tableExists()) {
            $this->viewWithLayout('admin', 'admin/cursos-series/index', [
                'title' => 'Cursos e Séries / Anos Escolares - EducaTudo',
                'user' => $user,
                'current_page' => 'cursos-series',
                'schema_ready' => false,
                'list' => [],
                'series_por_curso' => [],
                'cursos' => [],
                'has_tipo_possui_serie' => false,
                'has_cor' => false,
            ]);
            return;
        }

        $list = $this->db->fetchAll(
            "SELECT c.*, (SELECT COUNT(*) FROM serie s WHERE s.curso_id = c.id) AS total_series
             FROM curso c ORDER BY c.ordem ASC, c.nome ASC"
        ) ?: [];

        $series = [];
        try {
            $series = $this->db->fetchAll(
                "SELECT s.*, c.nome AS curso_nome
                 FROM serie s
                 INNER JOIN curso c ON c.id = s.curso_id
                 ORDER BY c.ordem ASC, c.nome ASC, s.ordem ASC, s.nome ASC"
            ) ?: [];
        } catch (\Exception $e) {
            $series = [];
        }

        $seriesPorCurso = [];
        foreach ($series as $serie) {
            $cid = (int) ($serie['curso_id'] ?? 0);
            $seriesPorCurso[$cid][] = $serie;
        }

        $cursosAtivos = $this->db->fetchAll("SELECT id, nome FROM curso WHERE ativo = 1 ORDER BY ordem ASC, nome ASC") ?: [];

        $this->viewWithLayout('admin', 'admin/cursos-series/index', [
            'title' => 'Cursos e Séries / Anos Escolares - EducaTudo',
            'user' => $user,
            'current_page' => 'cursos-series',
            'schema_ready' => true,
            'list' => $list,
            'series_por_curso' => $seriesPorCurso,
            'cursos' => $cursosAtivos,
            'csrf_token' => $this->generateCsrfToken(),
            'status' => $_GET['status'] ?? '',
            'message' => $_GET['message'] ?? '',
            'has_tipo_possui_serie' => $this->hasTipoPossuiSerie(),
            'has_cor' => $this->hasCor(),
        ]);
    }

    public function logs()
    {
        $user = $this->auth->getUser();
        if (!$user || ($user['perfil_admin'] ?? '') !== 'dev') {
            $this->json(['error' => 'Sem permissão.'], 403);
            return;
        }

        try {
            $logs = (new TrilhaCadastroService($this->db))->listar('cursos_series');
        } catch (\Throwable $e) {
            $this->json(['error' => 'Não foi possível ler os logs de cursos e séries.'], 500);
            return;
        }

        $this->json(['success' => true, 'logs' => $logs]);
    }

    /**
     * Dados de um curso (JSON) para popular o offcanvas de edição
     */
    public function dados($id)
    {
        if (!$this->tableExists()) {
            $this->json(['error' => 'Tabela não disponível.'], 400);
            return;
        }
        $item = $this->db->fetch("SELECT * FROM curso WHERE id = :id", ['id' => $id]);
        if (!$item) {
            $this->json(['error' => 'Curso não encontrado.'], 404);
            return;
        }
        $this->json(['success' => true, 'item' => $item]);
    }

    public function store()
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido.'], 400);
            return;
        }
        if (!$this->tableExists()) {
            $this->json(['error' => 'Tabela não disponível.'], 400);
            return;
        }
        try {
            $nome = trim($_POST['nome'] ?? '');
            $descricao = trim($_POST['descricao'] ?? '') ?: null;
            $ativo = isset($_POST['ativo']) ? 1 : 0;
            $tipo = trim($_POST['tipo'] ?? '') === 'extra' ? 'extra' : 'regular';
            $possuiSerie = ($tipo === 'extra') ? 0 : (isset($_POST['possui_serie']) ? 1 : 0);
            if ($nome === '') {
                throw new \Exception('Nome é obrigatório.');
            }
            $existe = $this->db->fetch("SELECT id FROM curso WHERE nome = :nome", ['nome' => $nome]);
            if ($existe) {
                throw new \Exception('Já existe um curso com este nome.');
            }
            $campos = [
                'nome' => $nome,
                'descricao' => $descricao,
                'ativo' => $ativo,
                'ordem' => $this->proximaOrdem(),
            ];
            if ($this->hasTipoPossuiSerie()) {
                $campos['tipo'] = $tipo;
                $campos['possui_serie'] = $possuiSerie;
            }
            if ($this->hasCor()) {
                $campos['cor'] = $this->corDoPost();
            }
            $this->gravarCurso(null, $campos);
            $this->json(['success' => true, 'message' => 'Curso cadastrado com sucesso.']);
        } catch (\Exception $e) {
            $this->json(['error' => $e->getMessage()], 400);
        }
    }

    public function update($id)
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido.'], 400);
            return;
        }
        if (!$this->tableExists()) {
            $this->json(['error' => 'Tabela não disponível.'], 400);
            return;
        }
        try {
            $id = (int) $id;
            $nome = trim($_POST['nome'] ?? '');
            $descricao = trim($_POST['descricao'] ?? '') ?: null;
            $ativo = isset($_POST['ativo']) ? 1 : 0;
            if ($nome === '') {
                throw new \Exception('Nome é obrigatório.');
            }
            $item = $this->db->fetch("SELECT id, ordem FROM curso WHERE id = :id", ['id' => $id]);
            if (!$item) {
                throw new \Exception('Curso não encontrado.');
            }
            $existe = $this->db->fetch("SELECT id FROM curso WHERE nome = :nome AND id != :id", ['nome' => $nome, 'id' => $id]);
            if ($existe) {
                throw new \Exception('Já existe outro curso com este nome.');
            }
            $tipo = trim($_POST['tipo'] ?? '') === 'extra' ? 'extra' : 'regular';
            $possuiSerie = ($tipo === 'extra') ? 0 : (isset($_POST['possui_serie']) ? 1 : 0);
            $campos = [
                'nome' => $nome,
                'descricao' => $descricao,
                'ativo' => $ativo,
                'ordem' => (int) $item['ordem'],
            ];
            if ($this->hasTipoPossuiSerie()) {
                $campos['tipo'] = $tipo;
                $campos['possui_serie'] = $possuiSerie;
            }
            if ($this->hasCor()) {
                $campos['cor'] = $this->corDoPost();
            }
            $this->gravarCurso((int) $id, $campos);
            $this->json(['success' => true, 'message' => 'Curso atualizado com sucesso.']);
        } catch (\Exception $e) {
            $this->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Grava a ordem dos cursos depois do arraste na listagem.
     */
    public function reordenar()
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido.'], 400);
            return;
        }
        if (!$this->tableExists()) {
            $this->json(['error' => 'Tabela não disponível.'], 400);
            return;
        }

        $brutos = $_POST['ids'] ?? null;
        if (!is_array($brutos) || $brutos === []) {
            $this->json(['error' => 'Informe a ordem dos cursos.'], 400);
            return;
        }

        $ids = [];
        foreach ($brutos as $valor) {
            $cursoId = (int) $valor;
            if ($cursoId <= 0 || in_array($cursoId, $ids, true)) {
                $this->json(['error' => 'Ordem inválida.'], 400);
                return;
            }
            $ids[] = $cursoId;
        }

        $linhas = $this->db->fetchAll("SELECT id FROM curso");
        $idsBanco = [];
        foreach ($linhas as $linha) {
            $idsBanco[] = (int) $linha['id'];
        }
        $recebidos = $ids;
        sort($idsBanco);
        sort($recebidos);
        if ($idsBanco === [] || $idsBanco !== $recebidos) {
            $this->json(['error' => 'A lista não confere com os cursos cadastrados. Atualize a página e tente de novo.'], 400);
            return;
        }

        $this->db->beginTransaction();
        try {
            $posicao = 1;
            foreach ($ids as $cursoId) {
                $this->db->update(
                    "UPDATE curso SET ordem = :ordem WHERE id = :id",
                    ['ordem' => $posicao, 'id' => $cursoId]
                );
                $posicao++;
            }
            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            $this->json(['error' => 'Não foi possível salvar a ordem.'], 400);
            return;
        }

        $this->json(['success' => true]);
    }

    public function destroy($id)
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido.'], 400);
            return;
        }

        $user = $this->auth->getUser();
        $senha = trim((string) ($_POST['senha'] ?? ''));
        if ($senha === '') {
            $this->json(['error' => 'Digite sua senha para confirmar.'], 400);
            return;
        }
        if (!AdminPasswordHelper::verifyAdminPassword($this->db, $user, $senha)) {
            $this->json(['error' => 'Senha incorreta.'], 400);
            return;
        }

        $result = $this->deleteCursoById((int) $id);
        if ($result['deleted']) {
            $this->json(['success' => true, 'message' => 'Curso excluído.']);
            return;
        }

        $this->json(['error' => $result['error']], 400);
    }

    public function bulkDestroy()
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido.'], 400);
            return;
        }

        $user = $this->auth->getUser();
        $senha = trim((string) ($_POST['senha'] ?? ''));
        if ($senha === '') {
            $this->json(['error' => 'Digite sua senha para confirmar.'], 400);
            return;
        }
        if (!AdminPasswordHelper::verifyAdminPassword($this->db, $user, $senha)) {
            $this->json(['error' => 'Senha incorreta.'], 400);
            return;
        }

        $ids = AdminPasswordHelper::parseIds($_POST['curso_ids'] ?? []);
        if ($ids === []) {
            $this->json(['error' => 'Selecione ao menos um curso.'], 400);
            return;
        }

        $deleted = 0;
        $errors = [];
        foreach ($ids as $id) {
            $result = $this->deleteCursoById($id);
            if ($result['deleted']) {
                $deleted++;
            } else {
                $errors[] = $result['error'];
            }
        }

        if ($deleted === 0) {
            $this->json(['error' => implode(' ', $errors)], 400);
            return;
        }

        $message = $deleted . ' curso(s) excluído(s).';
        if ($errors !== []) {
            $message .= ' ' . count($errors) . ' não excluído(s): ' . implode(' ', array_slice($errors, 0, 3));
        }

        $this->json(['success' => true, 'message' => $message, 'deleted' => $deleted, 'errors' => $errors]);
    }

    /**
     * @return array{deleted: bool, error: string}
     */
    private function deleteCursoById(int $id): array
    {
        if (!$this->tableExists()) {
            return ['deleted' => false, 'error' => 'Estrutura não disponível.'];
        }

        $item = $this->db->fetch("SELECT id, nome FROM curso WHERE id = :id", ['id' => $id]);
        if (!$item) {
            return ['deleted' => false, 'error' => 'Curso #' . $id . ' não encontrado.'];
        }

        $temSerie = $this->db->fetch("SELECT id FROM serie WHERE curso_id = :id LIMIT 1", ['id' => $id]);
        if ($temSerie) {
            return ['deleted' => false, 'error' => '"' . $item['nome'] . '": possui séries vinculadas.'];
        }

        $this->db->delete("DELETE FROM curso WHERE id = :id", ['id' => $id]);

        return ['deleted' => true, 'error' => ''];
    }

    /**
     * Formulário de importação de alunos em curso extra (CSV).
     */
    public function importarAlunos($id)
    {
        if (isset($_GET['download_senhas']) && (string) $_GET['download_senhas'] === '1') {
            $linhas = $_SESSION['senhas_importacao_alunos'] ?? [];
            unset($_SESSION['senhas_importacao_alunos']);
            if (!is_array($linhas) || $linhas === []) {
                $this->redirect('/admin/curso/' . (int) $id . '/importar-alunos?status=error&message=' . rawurlencode('Não há senhas para baixar. Importe o arquivo novamente.'));
                return;
            }
            \App\Dominio\Pessoas\Services\ImportacaoAlunosSenhasCsv::enviarDownload(
                \App\Dominio\Pessoas\Services\ImportacaoAlunosSenhasCsv::normalizarLinhas($linhas)
            );
        }

        $user = $this->auth->getUser();
        if (!$this->tableExists()) {
            $this->redirect('/admin/curso');
            return;
        }
        $curso = $this->db->fetch("SELECT * FROM curso WHERE id = :id", ['id' => $id]);
        if (!$curso) {
            $this->redirect('/admin/curso?status=error&message=' . rawurlencode('Curso não encontrado.'));
            return;
        }
        $turmas = $this->listarTurmasDoCurso((int) $id);
        $turmaPreSelecionada = (int) ($_GET['turma_id'] ?? 0);
        $flash = $this->getFlashMessage();
        $baseUrl = rtrim((string) (defined('URL') ? URL : ''), '/');
        $senhasSessao = $_SESSION['senhas_importacao_alunos'] ?? [];
        $senhasDownloadUrl = '';
        if (is_array($senhasSessao) && $senhasSessao !== []) {
            $senhasDownloadUrl = $baseUrl . '/admin/curso/' . (int) $id . '/importar-alunos?download_senhas=1';
        }
        $data = [
            'title' => 'Importar alunos - ' . $curso['nome'],
            'user' => $user,
            'current_page' => 'curso',
            'curso' => $curso,
            'turmas' => $turmas,
            'turma_pre_selecionada' => $turmaPreSelecionada,
            'flash_message' => (string) ($flash['message'] ?? ''),
            'flash_type' => (string) ($flash['type'] ?? ''),
            'csrf_token' => $this->generateCsrfToken(),
            'senhas_download_url' => $senhasDownloadUrl,
        ];
        $this->viewWithLayout('admin', 'admin/curso/importar-alunos', $data);
    }

    /**
     * Processa upload de CSV: identifica por nome; cadastra se não existir; matricula na turma.
     */
    public function processarImportacaoAlunos($id)
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->redirect('/admin/curso/' . $id . '/importar-alunos?status=error&message=' . rawurlencode('Token inválido.'));
            return;
        }
        if (!$this->tableExists()) {
            $this->redirect('/admin/curso');
            return;
        }
        $curso = $this->db->fetch("SELECT * FROM curso WHERE id = :id", ['id' => $id]);
        if (!$curso) {
            $this->redirect('/admin/curso?status=error&message=' . rawurlencode('Curso não encontrado.'));
            return;
        }

        $cursoExtra = (isset($curso['tipo']) && $curso['tipo'] === 'extra');
        $turma_id = (int)($_POST['turma_id'] ?? 0);
        if ($turma_id <= 0) {
            $this->redirect('/admin/curso/' . $id . '/importar-alunos?status=error&message=' . rawurlencode('Selecione a turma.'));
            return;
        }
        $turma = $this->db->fetch(
            "SELECT id, nome, serie, ano_letivo, ano_letivo_id, tipo_ensino
               FROM turmas
              WHERE id = :id AND ativo = 1",
            ['id' => $turma_id]
        );
        if (!$turma) {
            $this->redirect('/admin/curso/' . $id . '/importar-alunos?status=error&message=' . rawurlencode('Turma inválida.'));
            return;
        }
        $turmaEhEnsinoMedio = $this->turmaEhEnsinoMedio($curso, $turma);

        $file = $_FILES['arquivo'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            $this->redirect('/admin/curso/' . $id . '/importar-alunos?status=error&message=' . rawurlencode('Envie um arquivo CSV.'));
            return;
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            $this->redirect('/admin/curso/' . $id . '/importar-alunos?status=error&message=' . rawurlencode('Aceito apenas arquivo .csv (exporte do Excel como CSV).'));
            return;
        }

        $anoLetivo = trim((string) ($turma['ano_letivo'] ?? ''));
        $ano_letivo_id = (int) ($turma['ano_letivo_id'] ?? 0);
        $hasMatricula = $this->db->fetch("SHOW TABLES LIKE 'matricula'");
        if ($ano_letivo_id <= 0 && $anoLetivo !== '' && $hasMatricula) {
            $al = $this->db->fetch(
                "SELECT id, ano FROM ano_letivo WHERE ano = :ano ORDER BY id DESC LIMIT 1",
                ['ano' => (int) $anoLetivo]
            );
            if ($al) {
                $ano_letivo_id = (int) $al['id'];
            }
        }
        if ($ano_letivo_id <= 0 && $anoLetivo === '' && $hasMatricula) {
            $al = $this->db->fetch(
                "SELECT id, ano FROM ano_letivo
                 WHERE ativo = 1 AND ano <= :ano
                   AND (data_inicio IS NULL OR data_inicio <= :hoje)
                 ORDER BY ano DESC LIMIT 1",
                ['ano' => (int) date('Y'), 'hoje' => date('Y-m-d')]
            );
            if ($al) {
                $ano_letivo_id = (int) $al['id'];
                if ($anoLetivo === '') {
                    $anoLetivo = (string) $al['ano'];
                }
            }
        }
        if ($anoLetivo === '') {
            $anoLetivo = (string) date('Y');
        }
        if (!$ano_letivo_id) {
            $this->redirect('/admin/curso/' . $id . '/importar-alunos?status=error&message=' . rawurlencode('Nenhum ano letivo ativo encontrado.'));
            return;
        }

        $studentModel = new Student();
        $movimentacao = new \App\Services\AlunoMovimentacaoService();

        $cadastrados = 0;
        $matriculados = 0;
        $erros = [];
        $senhasGeradas = [];

        $raw = file_get_contents($file['tmp_name']);
        if ($raw === false) {
            $this->redirect('/admin/curso/' . $id . '/importar-alunos?status=error&message=' . rawurlencode('Não foi possível ler o arquivo.'));
            return;
        }
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $lines = array_map('trim', preg_split('/\r\n|\r|\n/', $raw));
        $lines = array_values(array_filter($lines, function ($l) { return $l !== ''; }));
        $serieTurma = $turma['serie'] ?? 'Não informada';

        $delimiter = ',';
        if (!empty($lines)) {
            $first = $lines[0];
            if (strpos($first, ';') !== false && (strpos($first, ',') === false || substr_count($first, ';') >= substr_count($first, ','))) {
                $delimiter = ';';
            }
        }

        foreach ($lines as $num => $line) {
            $rowNum = $num + 1;
            $cols = str_getcsv($line, $delimiter, '"', '');
            $cols = array_map('trim', $cols);
            $nome = $cols[0] ?? '';
            $isHeader = (strtolower($nome) === 'nome' || strtolower($nome) === 'nome do aluno');
            if ($rowNum === 1 && $isHeader) {
                continue;
            }
            if ($nome === '') {
                $erros[] = "Linha {$rowNum}: nome vazio.";
                continue;
            }

            $email = isset($cols[1]) ? trim($cols[1]) : null;
            $data_nasc = null;
            if (isset($cols[2]) && trim($cols[2]) !== '') {
                $dn = trim($cols[2]);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dn)) {
                    $data_nasc = $dn;
                } elseif (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $dn, $m)) {
                    $data_nasc = sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
                }
            }
            $serie = isset($cols[3]) && trim($cols[3]) !== '' ? trim($cols[3]) : $serieTurma;
            if ($turmaEhEnsinoMedio && $this->seriePareceFundamental($serie)) {
                $erros[] = "Linha {$rowNum} ({$nome}): a série \"{$serie}\" parece do Ensino Fundamental e foi rejeitada para uma turma de Ensino Médio.";
                continue;
            }

            $alunos = $studentModel->findAllByNome($nome);

            if (count($alunos) === 0) {
                $nickname = $this->gerarNicknameUnico($nome, $studentModel);
                $raGerado = $this->gerarRaImportacao($studentModel, $rowNum, (int) $anoLetivo);
                $senhaTemporaria = \App\Helpers\SenhaTemporaria::gerar();
                try {
                    $alunoId = $studentModel->create([
                        'nome' => $nome,
                        'email' => $email,
                        'nickname' => $nickname,
                        'senha' => $senhaTemporaria,
                        'ra' => $raGerado,
                        'turma_id' => $turma_id,
                        'serie' => $serie,
                        'data_nasc' => $data_nasc,
                        'ativo' => 1,
                        'pagante' => 1,
                    ]);
                    $this->db->update(
                        "UPDATE alunos SET primeiro_acesso = 1 WHERE id = :id",
                        ['id' => (int) $alunoId]
                    );
                    $senhasGeradas[] = [
                        'nome' => $nome,
                        'ra' => $raGerado,
                        'login' => $nickname,
                        'senha' => $senhaTemporaria,
                    ];
                    $cadastrados++;
                    $movimentacao->vincularAlunoTurma($alunoId, $turma_id, $ano_letivo_id, true);
                    $matriculados++;
                } catch (\Throwable $e) {
                    error_log('Importar alunos linha ' . $rowNum . ': ' . $e->getMessage());
                    $erros[] = "Linha {$rowNum} ({$nome}): não foi possível cadastrar. Confira o nome e o e-mail.";
                }
                continue;
            }

            if (count($alunos) > 1) {
                $erros[] = "Linha {$rowNum} ({$nome}): mais de um aluno com este nome. Corrija ou cadastre manualmente.";
                continue;
            }

            $alunoId = (int) $alunos[0]['id'];
            try {
                $movimentacao->vincularAlunoTurma($alunoId, $turma_id, $ano_letivo_id, false);
                $matriculados++;
            } catch (\Throwable $e) {
                error_log('Importar alunos matrícula linha ' . $rowNum . ': ' . $e->getMessage());
                $erros[] = "Linha {$rowNum} ({$nome}): não foi possível matricular na turma.";
            }
        }

        $msg = "Importação concluída na turma {$turma['nome']} ({$anoLetivo}): {$cadastrados} alunos criados e {$matriculados} matrículas neste ano.";
        if ($cadastrados > 0) {
            $msg .= ' Quem não veio com RA na planilha recebeu um RA automático. As senhas temporárias aparecem abaixo. Anote antes de sair desta página.';
            $_SESSION['senhas_importacao_alunos'] = $senhasGeradas;
        }
        if (!empty($erros)) {
            $msg .= ' Erros: ' . count($erros) . ' — ' . implode(' ', array_slice($erros, 0, 3));
            if (count($erros) > 3) {
                $msg .= '...';
            }
        } elseif ($cadastrados === 0 && $matriculados === 0) {
            $msg .= ' Nenhum dado importado: confira se o arquivo tem mais de uma linha (cabeçalho "nome" e depois os nomes dos alunos). Se exportou do Excel, salve como "CSV UTF-8" ou "CSV".';
        }
        $statusUrl = ($cadastrados === 0 && $matriculados === 0) ? 'error' : 'success';
        $this->setFlashMessage($msg, $statusUrl === 'success' ? 'success' : 'error');
        $this->redirect('/admin/curso/' . $id . '/importar-alunos?turma_id=' . (int) $turma_id);
    }

    private function listarTurmasDoCurso(int $cursoId): array
    {
        try {
            $hasCol = $this->db->fetch("SHOW COLUMNS FROM turmas LIKE 'curso_novo_id'");
            if ($hasCol !== false) {
                $turmas = $this->db->fetchAll(
                    'SELECT id, nome, ano_letivo FROM turmas WHERE ativo = 1 AND curso_novo_id = :curso_id ORDER BY ano_letivo DESC, nome ASC',
                    ['curso_id' => $cursoId]
                );
                if (!empty($turmas)) {
                    return $turmas;
                }
            }
        } catch (\Exception $e) {
            // fallback abaixo
        }

        return $this->db->fetchAll('SELECT id, nome, ano_letivo FROM turmas WHERE ativo = 1 ORDER BY ano_letivo DESC, nome ASC') ?: [];
    }

    private function gerarRaImportacao(Student $studentModel, int $linha, int $anoLetivo = 0): string
    {
        $ano = $anoLetivo > 0 ? $anoLetivo : (int) date('Y');
        $base = 'IMP' . substr((string) $ano, -2) . str_pad((string) max(1, $linha), 3, '0', STR_PAD_LEFT);
        $ra = $base;
        $n = 0;
        while ($studentModel->raExists($ra)) {
            $n++;
            $ra = $base . $n;
            if ($n > 50) {
                $ra = $base . substr(uniqid(), -4);
                break;
            }
        }
        return substr($ra, 0, 50);
    }

    private function gerarNicknameUnico($nome, Student $studentModel)
    {
        $base = preg_replace('/[^a-zA-Z0-9]/', '', mb_strtolower($nome));
        $base = substr($base, 0, 20) ?: 'aluno';
        $nick = $base;
        $n = 0;
        while ($studentModel->nicknameExists($nick)) {
            $n++;
            $nick = $base . $n;
            if (strlen($nick) > 50) {
                $nick = $base . substr(uniqid(), -4);
            }
        }
        return $nick;
    }

    /**
     * @param array<string,mixed> $curso
     * @param array<string,mixed> $turma
     */
    private function turmaEhEnsinoMedio(array $curso, array $turma): bool
    {
        $blocos = [
            (string) ($curso['nome'] ?? ''),
            (string) ($curso['descricao'] ?? ''),
            (string) ($turma['tipo_ensino'] ?? ''),
            (string) ($turma['serie'] ?? ''),
        ];
        $texto = $this->normalizarTextoTurma(implode(' ', $blocos));

        return str_contains($texto, 'ensino medio')
            || preg_match('/\b[123](a|ª)?\s*(serie|ano)\b/u', $texto) === 1;
    }

    private function seriePareceFundamental(string $serie): bool
    {
        $texto = $this->normalizarTextoTurma($serie);
        if ($texto === '') {
            return false;
        }

        return preg_match('/\b(6|7|8|9)\s*(o|º|a|ª)?\s*ano\b/u', $texto) === 1
            || str_contains($texto, 'fundamental');
    }

    private function normalizarTextoTurma(string $texto): string
    {
        $texto = mb_strtolower(trim($texto));
        if ($texto === '') {
            return '';
        }

        return strtr($texto, [
            'á' => 'a',
            'à' => 'a',
            'â' => 'a',
            'ã' => 'a',
            'é' => 'e',
            'ê' => 'e',
            'í' => 'i',
            'ó' => 'o',
            'ô' => 'o',
            'õ' => 'o',
            'ú' => 'u',
            'ç' => 'c',
        ]);
    }

    /**
     * Download do modelo CSV para importação.
     */
    public function modeloCsv($id)
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="modelo_importacao_alunos.csv"');
        echo "\xEF\xBB\xBF";
        echo "nome,email,data_nasc,serie\n";
        echo "João Silva,joao@email.com,2010-05-15,1ª série\n";
        echo "Maria Santos,,,2ª série\n";
        exit;
    }
}
}

if (!class_exists('CursoController', false) && class_exists(__NAMESPACE__ . '\\CursoController', false)) {
    class_alias(__NAMESPACE__ . '\\CursoController', 'CursoController');
}
