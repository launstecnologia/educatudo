<?php

namespace App\Dominio\Escola\Controllers;
/**
 * EducaTudo - Controller da Grade Horária de Aulas
 * Admin: \CRUD + importação por imagem (IA)
 */


use App\Core\AuthManager;
use App\Core\BaseController;
use App\Core\Database;
use App\Painel\Admin\Services\TrilhaCadastroService;
if (!class_exists(__NAMESPACE__ . '\\GradeHorariaController', false)) {
class GradeHorariaController extends BaseController
{
    private $auth;
    private $db;

    private static $DIAS_SEMANA = [
        1 => 'Segunda-feira',
        2 => 'Terça-feira',
        3 => 'Quarta-feira',
        4 => 'Quinta-feira',
        5 => 'Sexta-feira',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    /**
     * Normaliza texto para comparação: minúsculas, sem acentos, símbolos °ºª tratados, espaços colapsados
     */
    private static function normalizarParaBusca($s)
    {
        $s = (string) $s;
        $s = str_replace(['°', 'º', 'ª'], ' ', $s);
        $s = mb_strtolower(trim($s));
        $s = preg_replace('/\s+/', ' ', $s);
        $map = ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c'];
        foreach ($map as $de => $para) {
            $s = str_replace($de, $para, $s);
        }
        return $s;
    }

    /**
     * Extrai array de itens da grade a partir da resposta da IA (JSON em vários formatos possíveis)
     */
    private static function extrairItensGradeDaResposta($resposta)
    {
        $resposta = trim((string) $resposta);
        if ($resposta === '') return null;

        // Remove marcadores de code block se existirem
        $resposta = preg_replace('/^```(?:json)?\s*/i', '', $resposta);
        $resposta = preg_replace('/\s*```\s*$/i', '', $resposta);
        $resposta = trim($resposta);

        // Tenta decodificar a resposta inteira (pode ser objeto com chave "aulas", "itens", "questoes", etc.)
        $decoded = json_decode($resposta, true);
        if (is_array($decoded)) {
            if (isset($decoded['aulas']) && is_array($decoded['aulas'])) return $decoded['aulas'];
            if (isset($decoded['itens']) && is_array($decoded['itens'])) return $decoded['itens'];
            if (isset($decoded['questoes']) && is_array($decoded['questoes'])) return $decoded['questoes'];
            if (isset($decoded[0]) && is_array($decoded[0])) return $decoded;
        }

        // Extrai o primeiro array JSON [...] por contagem de colchetes
        $start = strpos($resposta, '[');
        if ($start === false) return null;
        $depth = 0;
        $len = strlen($resposta);
        for ($i = $start; $i < $len; $i++) {
            $c = $resposta[$i];
            if ($c === '[') $depth++;
            if ($c === ']') {
                $depth--;
                if ($depth === 0) {
                    $jsonStr = substr($resposta, $start, $i - $start + 1);
                    $jsonStr = preg_replace('/,\s*]/', ']', $jsonStr);
                    $jsonStr = preg_replace('/,\s*}/', '}', $jsonStr);
                    $itens = json_decode($jsonStr, true);
                    return is_array($itens) ? $itens : null;
                }
            }
        }

        // Resposta truncada (sem ] de fechamento): tenta recuperar objetos completos
        if ($depth > 0) {
            $corte = substr($resposta, $start);
            // Última ocorrência de "},\n" ou "}, " (fim de um objeto completo)
            if (preg_match_all('/\}\s*,/s', $corte, $matches, PREG_OFFSET_CAPTURE)) {
                $last = end($matches[0]);
                $pos = $last[1] + strlen($last[0]); // após "},"
                $jsonStr = substr($corte, 0, $pos) . ']';
                $jsonStr = preg_replace('/,\s*]/', ']', $jsonStr);
                $itens = json_decode($jsonStr, true);
                if (is_array($itens) && !empty($itens)) {
                    return $itens;
                }
            }
        }

        // Fallback: regex para pegar conteúdo entre primeiro [ e último ]
        if (preg_match('/\[[\s\S]*\]/s', $resposta, $m)) {
            $jsonStr = preg_replace('/,\s*]/', ']', $m[0]);
            $jsonStr = preg_replace('/,\s*}/', '}', $jsonStr);
            $itens = json_decode($jsonStr, true);
            return is_array($itens) ? $itens : null;
        }

        return null;
    }

    /**
     * Encontra ID no mapa: primeiro por chave exata, depois por chave que contenha o valor ou valor que contenha a chave
     */
    private static function buscarMelhorMatch($valorNormalizado, array $map)
    {
        if ($valorNormalizado === '') return null;
        if (isset($map[$valorNormalizado])) return $map[$valorNormalizado];
        foreach ($map as $chave => $id) {
            if ($chave !== '' && (strpos($chave, $valorNormalizado) !== false || strpos($valorNormalizado, $chave) !== false)) {
                return $id;
            }
        }
        return null;
    }

    public function __construct()
    {
        parent::__construct();
        $this->auth = new AuthManager();
        $this->db = Database::getInstance();

        $user = $this->auth->getUser();
        if (!$user || !in_array($user['tipo'], ['admin', 'admin_escola'], true)) {
            $this->redirectToCorrectDashboard($user['tipo'] ?? null);
        }
    }

    /**
     * Lista a grade horária
     */
    public function index()
    {
        $user = $this->auth->getUser();
        $filtros = $this->filtrosDaRequest();

        $turmas = $this->db->fetchAll(
            "SELECT id, nome, serie, tipo_ensino, ano_letivo FROM turmas WHERE ativo = 1 ORDER BY nome"
        ) ?: [];
        $professores = $this->professoresComMaterias();
        $materias = $this->materiasOperacionais();

        $tiposEnsino = [];
        $series = [];
        foreach ($turmas as $turma) {
            $tipo = trim((string) ($turma['tipo_ensino'] ?? ''));
            $serie = trim((string) ($turma['serie'] ?? ''));
            if ($tipo !== '') {
                $tiposEnsino[$tipo] = $tipo;
            }
            if ($serie !== '') {
                $series[$serie] = $serie;
            }
        }
        ksort($tiposEnsino, SORT_NATURAL | SORT_FLAG_CASE);
        ksort($series, SORT_NATURAL | SORT_FLAG_CASE);

        $turmasFiltro = $turmas;
        if ($filtros['tipo_ensino'] !== '') {
            $turmasFiltro = array_values(array_filter($turmasFiltro, static function ($turma) use ($filtros) {
                return strcasecmp((string) ($turma['tipo_ensino'] ?? ''), $filtros['tipo_ensino']) === 0;
            }));
            $series = [];
            foreach ($turmasFiltro as $turma) {
                $serie = trim((string) ($turma['serie'] ?? ''));
                if ($serie !== '') {
                    $series[$serie] = $serie;
                }
            }
            ksort($series, SORT_NATURAL | SORT_FLAG_CASE);
            if ($filtros['serie'] !== '' && !isset($series[$filtros['serie']])) {
                $filtros['serie'] = '';
            }
        }
        if ($filtros['serie'] !== '') {
            $turmasFiltro = array_values(array_filter($turmasFiltro, static function ($turma) use ($filtros) {
                return strcasecmp((string) ($turma['serie'] ?? ''), $filtros['serie']) === 0;
            }));
        }

        $turmaPedida = (int) $filtros['turma_id'];
        $filtros = $this->fixarTurmaDaGrade($turmasFiltro, $filtros);
        if ((int) $filtros['turma_id'] > 0 && (int) $filtros['turma_id'] !== $turmaPedida) {
            $this->redirect('/admin/grade-horaria' . $this->queryFiltrosGrade($filtros));
        }

        $data = [
            'title' => 'Grade Horária de Aulas - EducaTudo',
            'user' => $user,
            'current_page' => 'grade_horaria',
            'itens' => $this->listarItens($filtros),
            'dias_semana' => self::$DIAS_SEMANA,
            'turmas' => $turmas,
            'turmas_filtro' => $turmasFiltro,
            'tipos_ensino' => array_values($tiposEnsino),
            'series' => array_values($series),
            'professores' => $professores,
            'materias' => $materias,
            'filtros' => $filtros,
            'csrf_token' => $this->generateCsrfToken(),
        ];

        $this->viewWithLayout('admin', 'admin/grade-horaria/index', $data);
    }

    /**
     * PDF da grade na visão/filtros atuais (semana, dia ou lista).
     */
    public function pdf()
    {
        $filtros = $this->filtrosDaRequest();
        $turmas = $this->db->fetchAll(
            "SELECT id, nome, serie, tipo_ensino, ano_letivo FROM turmas WHERE ativo = 1 ORDER BY nome"
        ) ?: [];
        $professores = $this->db->fetchAll("SELECT id, nome FROM professores WHERE ativo = 1 ORDER BY nome") ?: [];
        $materias = $this->materiasOperacionais();

        $filtros = $this->fixarTurmaDaGrade($turmas, $filtros);

        $html = $this->renderizarHtml('admin/grade-horaria/pdf', [
            'itens' => $this->listarItens($filtros),
            'filtros' => $filtros,
            'dias_semana' => self::$DIAS_SEMANA,
            'turmas' => $turmas,
            'turmas_filtro' => $turmas,
            'professores' => $professores,
            'materias' => $materias,
            'gerado_em' => date('d/m/Y H:i'),
        ]);

        $orientacao = ($filtros['visao'] === 'dia') ? 'portrait' : 'landscape';
        $this->outputPdf($html, 'grade-horaria.pdf', $orientacao);
    }

    /**
     * PDF com uma grade por professor: em cada horário, a turma e a sala.
     * A turma fixa da tela é ignorada para o professor ver a semana inteira.
     */
    public function pdfProfessores()
    {
        $filtros = $this->filtrosDaRequest();
        $filtros['turma_id'] = 0;
        $filtros['visao'] = 'semana';
        $filtros['dia'] = 0;

        $turmas = $this->db->fetchAll(
            "SELECT id, nome, serie, tipo_ensino, ano_letivo FROM turmas WHERE ativo = 1 ORDER BY nome"
        ) ?: [];
        $professores = $this->db->fetchAll("SELECT id, nome FROM professores WHERE ativo = 1 ORDER BY nome") ?: [];
        $materias = $this->materiasOperacionais();
        $itens = $this->listarItens($filtros);

        $porProfessor = [];
        foreach ($itens as $item) {
            $professorId = (int) ($item['professor_id'] ?? 0);
            if ($professorId <= 0) {
                continue;
            }
            if (!isset($porProfessor[$professorId])) {
                $porProfessor[$professorId] = [
                    'id' => $professorId,
                    'nome' => (string) ($item['professor_nome'] ?? ''),
                    'itens' => [],
                ];
            }
            $porProfessor[$professorId]['itens'][] = $item;
        }
        uasort($porProfessor, static function ($a, $b) {
            return strcasecmp((string) $a['nome'], (string) $b['nome']);
        });

        $html = $this->renderizarHtml('admin/grade-horaria/pdf-professores', [
            'grades_professores' => array_values($porProfessor),
            'filtros' => $filtros,
            'dias_semana' => self::$DIAS_SEMANA,
            'turmas' => $turmas,
            'turmas_filtro' => $turmas,
            'professores' => $professores,
            'materias' => $materias,
            'gerado_em' => date('d/m/Y H:i'),
        ]);

        $this->outputPdf($html, 'grade-professores.pdf', 'landscape');
    }

    /**
     * Modelo CSV da grade, aberto pelo Excel.
     */
    public function modeloPlanilha(): void
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="modelo-grade-horaria.csv"');
        echo "\xEF\xBB\xBF";
        echo "dia;horario_de;horario_ate;turma;professor;componente;periodo\n";
        echo "segunda;07:00;07:50;1A;Nome do Professor;Matemática;manha\n";
        echo "terca;13:00;13:50;1A;Nome do Professor;História;tarde\n";
        exit;
    }

    /**
     * Lê a planilha e devolve o preview para conferir antes de salvar.
     */
    public function processarPlanilha(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            echo json_encode(['success' => false, 'error' => 'Token inválido.']);
            return;
        }
        if (empty($_FILES['planilha']) || !is_array($_FILES['planilha'])) {
            echo json_encode(['success' => false, 'error' => 'Envie uma planilha .xlsx ou .csv.']);
            return;
        }

        try {
            $preview = (new \App\Dominio\Escola\Services\ImportacaoGradeHorariaPlanilha())->lerArquivo($_FILES['planilha']);
            echo json_encode($preview, JSON_UNESCAPED_UNICODE);
        } catch (\RuntimeException $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            error_log('Grade horária planilha: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Não foi possível ler a planilha. Use o modelo ou salve como CSV.']);
        }
    }

    /**
     * Dados de uma aula (JSON) para popular o offcanvas de edição
     */
    public function dados($id)
    {
        $item = $this->db->fetch("SELECT * FROM grade_horaria WHERE id = :id", ['id' => (int) $id]);
        if (!$item) {
            $this->json(['error' => 'Registro não encontrado.'], 404);
            return;
        }

        $this->json([
            'success' => true,
            'item' => [
                'id' => (int) $item['id'],
                'dia_semana' => (int) $item['dia_semana'],
                'periodo' => $item['periodo'],
                'horario_de' => substr((string) $item['horario_de'], 0, 5),
                'horario_ate' => substr((string) $item['horario_ate'], 0, 5),
                'turma_id' => (int) $item['turma_id'],
                'professor_id' => (int) $item['professor_id'],
                'materia_id' => (int) $item['materia_id'],
            ],
        ]);
    }

    /**
     * Salva nova aula na grade
     */
    public function store()
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido.'], 400);
            return;
        }

        $dia_semana = (int) ($_POST['dia_semana'] ?? 0);
        $horario_de = trim($_POST['horario_de'] ?? '');
        $horario_ate = trim($_POST['horario_ate'] ?? '');
        $turma_id = (int) ($_POST['turma_id'] ?? 0);
        $professor_id = (int) ($_POST['professor_id'] ?? 0);
        $materia_id = (int) ($_POST['materia_id'] ?? 0);
        $periodo = in_array($_POST['periodo'] ?? '', ['manha', 'tarde']) ? $_POST['periodo'] : 'manha';

        if ($dia_semana < 1 || $dia_semana > 7 || !$horario_de || !$horario_ate || !$turma_id || !$professor_id || !$materia_id) {
            $this->json(['error' => 'Preencha todos os campos obrigatórios.'], 400);
            return;
        }

        $choque = $this->mensagemChoqueHorario($dia_semana, $horario_de, $horario_ate, $turma_id, $professor_id, 0);
        if ($choque !== null) {
            $this->json(['error' => $choque], 400);
            return;
        }

        try {
            $this->db->insert(
                "INSERT INTO grade_horaria (dia_semana, horario_de, horario_ate, turma_id, professor_id, materia_id, periodo)
                 VALUES (:dia_semana, :horario_de, :horario_ate, :turma_id, :professor_id, :materia_id, :periodo)",
                [
                    'dia_semana' => $dia_semana,
                    'horario_de' => $horario_de,
                    'horario_ate' => $horario_ate,
                    'turma_id' => $turma_id,
                    'professor_id' => $professor_id,
                    'materia_id' => $materia_id,
                    'periodo' => $periodo,
                ]
            );
            $this->json(['success' => true, 'message' => 'Aula adicionada à grade com sucesso.']);
        } catch (\Exception $e) {
            error_log("Erro ao salvar grade horária: " . $e->getMessage());
            $this->json(['error' => 'Erro ao salvar: ' . $e->getMessage()], 400);
        }
    }

    /**
     * Atualiza registro
     */
    public function update($id)
    {
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['error' => 'Token inválido.'], 400);
            return;
        }

        $item = $this->db->fetch("SELECT id FROM grade_horaria WHERE id = :id", ['id' => (int) $id]);
        if (!$item) {
            $this->json(['error' => 'Registro não encontrado.'], 404);
            return;
        }

        $dia_semana = (int) ($_POST['dia_semana'] ?? 0);
        $horario_de = trim($_POST['horario_de'] ?? '');
        $horario_ate = trim($_POST['horario_ate'] ?? '');
        $turma_id = (int) ($_POST['turma_id'] ?? 0);
        $professor_id = (int) ($_POST['professor_id'] ?? 0);
        $materia_id = (int) ($_POST['materia_id'] ?? 0);
        $periodo = in_array($_POST['periodo'] ?? '', ['manha', 'tarde']) ? $_POST['periodo'] : 'manha';

        if ($dia_semana < 1 || $dia_semana > 7 || !$horario_de || !$horario_ate || !$turma_id || !$professor_id || !$materia_id) {
            $this->json(['error' => 'Preencha todos os campos obrigatórios.'], 400);
            return;
        }

        $choque = $this->mensagemChoqueHorario($dia_semana, $horario_de, $horario_ate, $turma_id, $professor_id, (int) $id);
        if ($choque !== null) {
            $this->json(['error' => $choque], 400);
            return;
        }

        try {
            $this->db->query(
                "UPDATE grade_horaria SET dia_semana = :dia_semana, horario_de = :horario_de, horario_ate = :horario_ate,
                 turma_id = :turma_id, professor_id = :professor_id, materia_id = :materia_id, periodo = :periodo
                 WHERE id = :id",
                [
                    'id' => (int) $id,
                    'dia_semana' => $dia_semana,
                    'horario_de' => $horario_de,
                    'horario_ate' => $horario_ate,
                    'turma_id' => $turma_id,
                    'professor_id' => $professor_id,
                    'materia_id' => $materia_id,
                    'periodo' => $periodo,
                ]
            );
            $this->json(['success' => true, 'message' => 'Aula atualizada com sucesso.']);
        } catch (\Exception $e) {
            error_log("Erro ao atualizar grade horária: " . $e->getMessage());
            $this->json(['error' => 'Erro ao atualizar: ' . $e->getMessage()], 400);
        }
    }

    /**
     * Remove registro
     */
    public function destroy($id)
    {
        $id = (int) $id;
        $filtrosVolta = $this->filtrosDaRequest();
        $turmaPost = (int) ($_POST['turma_id'] ?? 0);
        if ($turmaPost > 0) {
            $filtrosVolta['turma_id'] = $turmaPost;
        }
        $voltar = '/admin/grade-horaria' . $this->queryFiltrosGrade($filtrosVolta);

        if (!$this->verifyCsrfToken($_POST['_token'] ?? $_GET['_token'] ?? '')) {
            $_SESSION['error_message'] = 'Token inválido.';
            $this->redirect($voltar);
            return;
        }

        try {
            if ((int) ($filtrosVolta['turma_id'] ?? 0) <= 0) {
                $aula = $this->db->fetch(
                    'SELECT turma_id FROM grade_horaria WHERE id = :id LIMIT 1',
                    ['id' => $id]
                );
                $turmaAula = (int) ($aula['turma_id'] ?? 0);
                if ($turmaAula > 0) {
                    $filtrosVolta['turma_id'] = $turmaAula;
                    $voltar = '/admin/grade-horaria' . $this->queryFiltrosGrade($filtrosVolta);
                }
            }
            $this->db->delete('DELETE FROM grade_horaria WHERE id = :id', ['id' => $id]);
            $_SESSION['success_message'] = 'Aula removida da grade.';
        } catch (\Exception $e) {
            $_SESSION['error_message'] = 'Erro ao remover.';
        }
        $this->redirect($voltar);
    }

    /**
     * Processa imagem da grade com IA: extrai dados e retorna preview (não salva).
     * O usuário confirma na tela e chama salvarImportacaoIA para gravar.
     */
    public function processarImagemIA()
    {
        header('Content-Type: application/json; charset=utf-8');

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            echo json_encode(['success' => false, 'error' => 'Token inválido.']);
            return;
        }

        if (empty($_FILES['imagem']) || $_FILES['imagem']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'error' => 'Envie uma imagem (foto ou scan da grade horária).']);
            return;
        }

        $file = $_FILES['imagem'];
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string) finfo_file($finfo, (string) $file['tmp_name']) : (string) ($file['type'] ?? '');
        if ($finfo) {
            finfo_close($finfo);
        }

        if (!isset($allowed[$mime]) || (int) $file['size'] > 12 * 1024 * 1024) {
            echo json_encode(['success' => false, 'error' => 'Arquivo inválido ou muito grande. Use JPG, PNG ou WEBP (máx. 12MB).']);
            return;
        }

        try {
            $slug = defined('TENANT_SLUG') ? (string) TENANT_SLUG : '';
            $slug = strtolower((string) (preg_replace('/[^a-z0-9_-]/i', '', $slug) ?? ''));
            if ($slug === '') {
                throw new \Exception('Não foi possível preparar o envio da imagem. Cadastre as aulas manualmente ou tente de novo.');
            }
            $dir = dirname(__DIR__, 4) . '/storage/tmp/grade_horaria_ia/' . $slug;
            if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
                throw new \Exception('Não foi possível preparar o envio da imagem. Cadastre as aulas manualmente ou tente de novo.');
            }

            $nomeSeguro = preg_replace('/[^a-zA-Z0-9_.-]+/', '-', basename((string) ($file['name'] ?? 'grade')));
            $filename = 'grade-' . (int) ($this->auth->getUser()['id'] ?? 0) . '-' . bin2hex(random_bytes(8)) . '-' . $nomeSeguro;
            $path = $dir . '/' . $filename;
            if (!move_uploaded_file((string) $file['tmp_name'], $path)) {
                throw new \Exception('Não foi possível salvar a imagem para processamento.');
            }
            @chmod($path, 0600);

            $user = $this->auth->getUser();
            $jobId = \App\Services\AIJobService::enqueue('grade_horaria_importar_imagem', [
                'turma_id' => (int) ($_POST['turma_id'] ?? 0),
                'arquivo' => [
                    'path' => $path,
                    'slug' => $slug,
                    'nome' => substr((string) ($file['name'] ?? 'grade'), 0, 180),
                    'mime' => $mime,
                    'tamanho' => (int) ($file['size'] ?? 0),
                ],
            ], (int) ($user['id'] ?? 0), 'admin');

            echo json_encode([
                'success' => true,
                'job_id' => $jobId,
                'message' => 'Imagem enviada. A IA está lendo a grade em segundo plano.',
            ]);
        } catch (\Exception $e) {
            error_log('Grade horária IA: ' . $e->getMessage());
            $msgGrade = $e->getMessage();
            if (!str_contains($msgGrade, 'Não foi possível') && !str_contains($msgGrade, 'Arquivo inválido')) {
                $msgGrade = 'Não foi possível ler a imagem. Cadastre as aulas manualmente ou envie outra foto (JPG, PNG ou WEBP).';
            }
            echo json_encode(['success' => false, 'error' => $msgGrade]);
        }
    }

    /**
     * Salva itens da importação por imagem após o usuário confirmar o preview
     */
    public function salvarImportacaoIA()
    {
        header('Content-Type: application/json; charset=utf-8');

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        if (!$this->verifyCsrfToken($input['_token'] ?? '')) {
            echo json_encode(['success' => false, 'error' => 'Token inválido.']);
            return;
        }

        $itens = $input['itens'] ?? [];
        if (!is_array($itens) || empty($itens)) {
            echo json_encode(['success' => false, 'error' => 'Nenhum item para salvar.']);
            return;
        }

        $inseridos = 0;
        foreach ($itens as $row) {
            $dia_semana = (int) ($row['dia_semana'] ?? 0);
            $horario_de = isset($row['horario_de']) ? preg_replace('/[^\d:]/', '', $row['horario_de']) : '';
            $horario_ate = isset($row['horario_ate']) ? preg_replace('/[^\d:]/', '', $row['horario_ate']) : '';
            $turma_id = (int) ($row['turma_id'] ?? 0);
            $professor_id = (int) ($row['professor_id'] ?? 0);
            $materia_id = (int) ($row['materia_id'] ?? 0);
            $periodo = isset($row['periodo']) && in_array($row['periodo'], ['manha', 'tarde']) ? $row['periodo'] : 'manha';

            if ($dia_semana < 1 || $dia_semana > 7 || strlen($horario_de) !== 5 || strlen($horario_ate) !== 5 || !$turma_id || !$professor_id || !$materia_id) {
                continue;
            }

            if ($this->mensagemChoqueHorario($dia_semana, $horario_de, $horario_ate, $turma_id, $professor_id, 0) !== null) {
                continue;
            }

            try {
                $this->db->insert(
                    "INSERT INTO grade_horaria (dia_semana, horario_de, horario_ate, turma_id, professor_id, materia_id, periodo)
                     VALUES (:dia_semana, :horario_de, :horario_ate, :turma_id, :professor_id, :materia_id, :periodo)",
                    [
                        'dia_semana' => $dia_semana,
                        'horario_de' => $horario_de,
                        'horario_ate' => $horario_ate,
                        'turma_id' => $turma_id,
                        'professor_id' => $professor_id,
                        'materia_id' => $materia_id,
                        'periodo' => $periodo,
                    ]
                );
                $inseridos++;
            } catch (\Exception $e) {
                // ignora item duplicado ou erro
            }
        }

        echo json_encode([
            'success' => true,
            'inseridos' => $inseridos,
            'message' => $inseridos . ' aula(s) adicionada(s) à grade.',
        ]);
    }

    /**
     * A grade abre uma turma de cada vez. Sem turma na URL, fica a primeira da lista filtrada.
     *
     * @param list<array<string, mixed>> $turmas
     * @param array{tipo_ensino:string,serie:string,turma_id:int,periodo:string,professor_id:int,materia_id:int,visao:string,dia:int} $filtros
     * @return array{tipo_ensino:string,serie:string,turma_id:int,periodo:string,professor_id:int,materia_id:int,visao:string,dia:int}
     */
    private function fixarTurmaDaGrade(array $turmas, array $filtros): array
    {
        $ids = [];
        foreach ($turmas as $turma) {
            $id = (int) ($turma['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return $filtros;
        }
        if (in_array((int) $filtros['turma_id'], $ids, true)) {
            return $filtros;
        }

        $anoCurso = \App\Core\PeriodoLetivo::anoEmCurso();
        $preferida = 0;
        foreach ($turmas as $turma) {
            if ((int) ($turma['ano_letivo'] ?? 0) === $anoCurso && (int) ($turma['id'] ?? 0) > 0) {
                $preferida = (int) $turma['id'];
                break;
            }
        }
        $filtros['turma_id'] = $preferida > 0 ? $preferida : $ids[0];

        return $filtros;
    }

    /**
     * @param array{tipo_ensino:string,serie:string,turma_id:int,periodo:string,professor_id:int,materia_id:int,visao:string,dia:int} $filtros
     */
    private function queryFiltrosGrade(array $filtros): string
    {
        $limpo = [];
        if (($filtros['tipo_ensino'] ?? '') !== '') {
            $limpo['tipo_ensino'] = $filtros['tipo_ensino'];
        }
        if (($filtros['serie'] ?? '') !== '') {
            $limpo['serie'] = $filtros['serie'];
        }
        if ((int) ($filtros['turma_id'] ?? 0) > 0) {
            $limpo['turma_id'] = (int) $filtros['turma_id'];
        }
        if (($filtros['periodo'] ?? '') !== '') {
            $limpo['periodo'] = $filtros['periodo'];
        }
        if ((int) ($filtros['professor_id'] ?? 0) > 0) {
            $limpo['professor_id'] = (int) $filtros['professor_id'];
        }
        if ((int) ($filtros['materia_id'] ?? 0) > 0) {
            $limpo['materia_id'] = (int) $filtros['materia_id'];
        }
        $visao = (string) ($filtros['visao'] ?? 'semana');
        if ($visao !== '' && $visao !== 'semana') {
            $limpo['visao'] = $visao;
        }
        if ((int) ($filtros['dia'] ?? 0) > 0) {
            $limpo['dia'] = (int) $filtros['dia'];
        }

        return $limpo === [] ? '' : ('?' . http_build_query($limpo));
    }

    /**
     * @return array{tipo_ensino:string,serie:string,turma_id:int,periodo:string,professor_id:int,materia_id:int,visao:string,dia:int}
     */
    private function filtrosDaRequest(): array
    {
        $periodo = strtolower(trim((string) ($_GET['periodo'] ?? '')));
        $visao = strtolower(trim((string) ($_GET['visao'] ?? 'semana')));
        $dia = (int) ($_GET['dia'] ?? 0);

        return [
            'tipo_ensino' => mb_substr(trim((string) ($_GET['tipo_ensino'] ?? '')), 0, 80),
            'serie' => mb_substr(trim((string) ($_GET['serie'] ?? '')), 0, 80),
            'turma_id' => (int) ($_GET['turma_id'] ?? 0),
            'periodo' => in_array($periodo, ['manha', 'tarde'], true) ? $periodo : '',
            'professor_id' => (int) ($_GET['professor_id'] ?? 0),
            'materia_id' => (int) ($_GET['materia_id'] ?? 0),
            'visao' => in_array($visao, ['semana', 'dia', 'lista'], true) ? $visao : 'semana',
            'dia' => ($dia >= 1 && $dia <= 7) ? $dia : 0,
        ];
    }

    /**
     * @param array{tipo_ensino:string,serie:string,turma_id:int,periodo:string,professor_id:int,materia_id:int,visao:string,dia:int} $filtros
     * @return list<array<string,mixed>>
     */
    private function listarItens(array $filtros): array
    {
        return (new \App\Dominio\Escola\Services\GradeHorariaLeitura())->listar($filtros);
    }

    private function renderizarHtml(string $view, array $viewData): string
    {
        $arquivo = $this->resolveViewPath($view);
        if ($arquivo === null) {
            throw new \Exception('View não encontrada: ' . $view);
        }
        ob_start();
        extract($viewData, EXTR_SKIP);
        require $arquivo;
        return (string) ob_get_clean();
    }

    private function outputPdf(string $html, string $filename, string $orientation = 'landscape'): void
    {
        $orientation = $orientation === 'portrait' ? 'portrait' : 'landscape';
        $old = ini_get('display_errors');
        ini_set('display_errors', '0');
        try {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            $options = new \Dompdf\Options();
            $options->set('isHtml5ParserEnabled', true);
            $options->set('isRemoteEnabled', false);
            $options->set('defaultFont', 'DejaVu Sans');
            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', $orientation);
            $dompdf->render();
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $filename . '"');
            header('Cache-Control: private, max-age=0, must-revalidate');
            echo $dompdf->output();
            exit;
        } finally {
            ini_set('display_errors', (string) $old);
        }
    }

    /**
     * Professores ativos com a lista de matérias que lecionam (nomes no JSON).
     *
     * @return list<array{id:int,nome:string,materias:list<mixed>}>
     */
    private function professoresComMaterias(): array
    {
        $professores = $this->db->fetchAll(
            "SELECT id, nome, materias FROM professores WHERE ativo = 1 ORDER BY nome"
        ) ?: [];
        foreach ($professores as &$professor) {
            $lista = json_decode((string) ($professor['materias'] ?? '[]'), true);
            $professor['id'] = (int) ($professor['id'] ?? 0);
            $professor['nome'] = (string) ($professor['nome'] ?? '');
            $professor['materias'] = is_array($lista) ? array_values($lista) : [];
        }
        unset($professor);

        return $professores;
    }

    /**
     * Grade usa só desdobramentos/componentes com aula — rótulo de área não entra no horário.
     *
     * @return list<array<string,mixed>>
     */
    private function materiasOperacionais(): array
    {
        $out = [];
        foreach ((new \App\Models\Education\ComponenteCurricular())->getAvaliaveis(true) as $m) {
            $out[] = [
                'id' => (int) ($m['id'] ?? 0),
                'nome' => (string) ($m['nome'] ?? ''),
            ];
        }
        return $out;
    }

    public function logs()
    {
        $user = $this->auth->getUser();
        if (!$user || ($user['perfil_admin'] ?? '') !== 'dev') {
            $this->json(['error' => 'Sem permissão.'], 403);
            return;
        }

        try {
            $logs = (new TrilhaCadastroService($this->db))->listar('grade');
        } catch (\Throwable $e) {
            $this->json(['error' => 'Não foi possível ler os logs da grade horária.'], 500);
            return;
        }

        $this->json(['success' => true, 'logs' => $logs]);
    }

    private function horaGrade(string $hora): string
    {
        $hora = preg_replace('/[^\d:]/', '', $hora) ?? '';
        if (!preg_match('/^(\d{1,2}):(\d{2})/', $hora, $m)) {
            return '';
        }
        $h = (int) $m[1];
        $min = (int) $m[2];
        if ($h > 23 || $min > 59) {
            return '';
        }

        return sprintf('%02d:%02d:00', $h, $min);
    }

    /**
     * Impede o mesmo professor, ou a mesma turma, em dois horários que se cruzam no mesmo dia.
     */
    private function mensagemChoqueHorario(int $dia, string $de, string $ate, int $turmaId, int $professorId, int $ignorarId): ?string
    {
        $de = $this->horaGrade($de);
        $ate = $this->horaGrade($ate);
        if ($dia < 1 || $de === '' || $ate === '' || $turmaId <= 0 || $professorId <= 0) {
            return null;
        }
        $row = $this->db->fetch(
            "SELECT g.turma_id, g.professor_id, t.nome AS turma_nome, p.nome AS professor_nome
             FROM grade_horaria g
             INNER JOIN turmas t ON t.id = g.turma_id
             INNER JOIN professores p ON p.id = g.professor_id
             WHERE g.dia_semana = :dia
               AND g.id <> :ignorar
               AND TIME(g.horario_de) < TIME(:ate)
               AND TIME(g.horario_ate) > TIME(:de)
               AND (
                    g.turma_id = :turma
                    OR (
                        g.professor_id = :prof
                        AND t.ano_letivo <=> (SELECT ano_letivo FROM turmas WHERE id = :turma_ano)
                    )
               )
             LIMIT 1",
            [
                'dia' => $dia,
                'ignorar' => $ignorarId,
                'ate' => $ate,
                'de' => $de,
                'turma' => $turmaId,
                'turma_ano' => $turmaId,
                'prof' => $professorId,
            ]
        );
        if (!$row) {
            return null;
        }
        $turmaNome = trim((string) ($row['turma_nome'] ?? 'outra turma'));
        if ((int) ($row['professor_id'] ?? 0) === $professorId && (int) ($row['turma_id'] ?? 0) !== $turmaId) {
            $professorNome = trim((string) ($row['professor_nome'] ?? 'Este professor'));

            return $professorNome . ' já tem aula neste horário em ' . $turmaNome . '.';
        }

        return 'Esta turma já tem aula neste horário.';
    }
}
}

if (!class_exists('GradeHorariaController', false) && class_exists(__NAMESPACE__ . '\\GradeHorariaController', false)) {
    class_alias(__NAMESPACE__ . '\\GradeHorariaController', 'GradeHorariaController');
}
