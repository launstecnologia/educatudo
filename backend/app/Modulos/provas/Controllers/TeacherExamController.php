<?php

namespace App\Modulos\Provas\Controllers;
/**
 * EducaTudo - ProvaProfessorController
 * Gerencia provas individuais dos professores
 */


use App\Helpers\AlunoLancamentoNotaHelper;
use App\Services\AssessmentVersionGenerator;
use App\Core\AuthManager;
use App\Core\BaseController;
use App\Core\Database;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamBlock;
use App\Models\Exams\ExamBlockManualGrade;
use App\Modulos\EducaInclui\Services\MascaraResolver;
use App\Core\PeriodoLetivo;
use App\Models\Exams\TeacherExam;
use App\Modulos\EnacColag\Services\ImportacaoEnacPlanilhaService;
use App\Modulos\Provas\Models\ExamEvaluationType;
use App\Modulos\Provas\Services\ImportacaoNotasPlanilha;
use App\Modulos\Provas\Services\ModificarNotaProvaOnlineService;

class TeacherExamController extends BaseController
{
    private $authManager;
    private $db;
    private $provaProfessorModel;
    private $provaModel;
    private $blocoModel;
    
    public function __construct()
    {
        parent::__construct();
        $this->authManager = new AuthManager();
        $this->db = Database::getInstance();
        $this->provaProfessorModel = new TeacherExam();
        $this->provaModel = new Exam();
        $this->blocoModel = new ExamBlock();
        
        if (!$this->authManager->isLoggedIn()) {
            $this->redirect('/');
        }
    }
    
    /**
     * Lista provas do professor (acesso professor)
     */
    public function index()
    {
        $user = $this->authManager->getUser();
        
        if ($user['tipo'] !== 'professor') {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }
        
        $provas = $this->provaProfessorModel->findByProfessor($user['id']);
        
        $data = [
            'title' => 'Minhas Provas - EducaTudo',
            'user' => $user,
            'provas' => $provas,
            'current_page' => 'provas'
        ];
        
        $this->viewWithLayout('professor', 'teacher/provas-professor/index', $data);
    }
    
    /**
     * Gerenciar provas de um bloco (acesso coordenação)
     */
    public function gerenciar($blocoId)
    {
        $user = $this->authManager->getUser();
        
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }
        
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->setFlashMessage('Bloco não encontrado', 'error');
            $this->redirect('/admin/provas');
            return;
        }

        if (($bloco['formato_evento'] ?? 'online_questoes') === 'lancamento_nota') {
            $data = $this->montarDadosGerenciarLancamentoNotas((int) $blocoId, $user, $bloco);
            $this->viewWithLayout('admin', 'admin/exams/blocks/manage', $data);
            return;
        }
        
        // Busca provas enviadas para aprovação OU retornadas ao professor (rascunho com observação).
        // Na prova impressa da escola, o rascunho sem professor também entra na lista.
        $escolaConstroi = ($bloco['formato_evento'] ?? '') === 'prova_impressa'
            && ($bloco['configuracao_nota'] ?? '') === 'coordenacao_calcula';
        $filtroStatus = $escolaConstroi
            ? "p.status IN ('enviada', 'aguardando_aprovacao', 'aprovada', 'reprovada', 'pendente', 'agendada', 'rascunho')"
            : "p.status IN ('enviada', 'aguardando_aprovacao', 'aprovada', 'reprovada', 'pendente', 'agendada')
                 OR (p.status = 'rascunho' AND p.observacao_coordenacao IS NOT NULL AND TRIM(p.observacao_coordenacao) != '')";
        $provas = $this->db->fetchAll(
            "SELECT p.id, p.titulo, p.descricao, p.materia_id, p.professor_id, 
                    p.data_inicio, p.data_fim, p.tempo_limite, p.valor_total,
                    p.ativo, p.created_at, p.updated_at, p.deleted_at,
                    p.status as status_original,
                    p.liberada,
                    COALESCE(p.data_envio, p.created_at) as data_envio,
                    p.observacao_coordenacao,
                    p.observacao_coordenacao_data,
                    pr.nome as professor_nome,
                    m.nome as materia_nome,
                    (SELECT COUNT(*) FROM provas_questoes pq WHERE pq.prova_id = p.id) as numero_questoes,
                    CASE 
                        WHEN p.status IN ('aguardando_aprovacao', 'enviada') THEN 'enviada'
                        WHEN p.status = 'aprovada' THEN 'aprovada'
                        WHEN p.status = 'rascunho' AND p.observacao_coordenacao IS NOT NULL AND TRIM(p.observacao_coordenacao) != '' THEN 'retornada'
                        WHEN p.status = 'rascunho' OR p.status = 'agendada' THEN 'em_andamento'
                        WHEN p.status = 'reprovada' THEN 'reprovada'
                        ELSE 'em_andamento'
                    END as status_professor
             FROM provas p
             INNER JOIN provas_blocos_vinculo pbp ON p.id = pbp.prova_id
             LEFT JOIN professores pr ON p.professor_id = pr.id
             LEFT JOIN materias m ON p.materia_id = m.id
             WHERE pbp.bloco_id = :bloco_id
             AND p.deleted_at IS NULL
             AND (
                 {$filtroStatus}
             )
             ORDER BY m.nome ASC, pr.nome ASC",
            ['bloco_id' => $blocoId]
        );
        
        
        // Contagem por status (atualizada para os novos status)
        $contagem = [
            'em_andamento' => 0,
            'enviada' => 0,
            'nao_enviada' => 0,
            'aprovada' => 0,
            'reprovada' => 0,
            'retornada' => 0,
            'nao_avaliada' => 0,
            'aprovado' => 0,
            'concluido' => 0,
            'com_professor' => 0,
        ];
        
        // Conta provas por status usando status_original
        foreach ($provas as $prova) {
            if (self::provaEstaComProfessor($prova)) {
                $contagem['com_professor']++;
            }
            $statusOriginal = $prova['status_original'] ?? '';
            $liberada = isset($prova['liberada']) ? (int)$prova['liberada'] : 0;
            $observacao = trim($prova['observacao_coordenacao'] ?? '');
            $ehRetornada = ($statusOriginal === 'rascunho' && $observacao !== '');
            
            if ($ehRetornada) {
                $contagem['retornada']++;
            } elseif (in_array($statusOriginal, Exam::STATUS_ENVIADA, true)) {
                $contagem['enviada']++;
                $contagem['nao_avaliada']++;
            } elseif ($statusOriginal === 'aprovada') {
                $contagem['aprovada']++;
                if ($liberada == 1) {
                    // Verifica se há alunos fazendo ou se todos terminaram
                    $alunosFazendo = $this->db->fetch(
                        "SELECT COUNT(*) as total FROM provas_realizacoes 
                         WHERE prova_id = :prova_id 
                         AND status = 'iniciado'",
                        ['prova_id' => $prova['id']]
                    );
                    $totalAlunos = $this->db->fetch(
                        "SELECT COUNT(DISTINCT aluno_id) as total FROM provas_realizacoes 
                         WHERE prova_id = :prova_id",
                        ['prova_id' => $prova['id']]
                    );
                    $alunosFinalizados = $this->db->fetch(
                        "SELECT COUNT(DISTINCT aluno_id) as total FROM provas_realizacoes 
                         WHERE prova_id = :prova_id 
                         AND status = 'finalizado'",
                        ['prova_id' => $prova['id']]
                    );
                    
                    if ($alunosFazendo && $alunosFazendo['total'] > 0) {
                        $contagem['em_andamento']++;
                    } elseif ($totalAlunos && $alunosFinalizados && 
                              $totalAlunos['total'] > 0 && 
                              $totalAlunos['total'] == $alunosFinalizados['total']) {
                        $contagem['concluido']++;
                    } else {
                        $contagem['aprovado']++;
                    }
                } else {
                    $contagem['aprovado']++;
                }
            } elseif ($statusOriginal === 'reprovada') {
                $contagem['reprovada']++;
            } elseif ($statusOriginal === 'rascunho' || $statusOriginal === 'agendada') {
                $contagem['em_andamento']++;
            } else {
                $contagem['em_andamento']++;
            }
        }
        
        // Busca professores do bloco para contar não enviadas
        $professoresBloco = $this->db->fetchAll(
            "SELECT DISTINCT pbp.professor_id, pbp.materia_id
             FROM provas_blocos_professores pbp
             WHERE pbp.bloco_id = :bloco_id",
            ['bloco_id' => $blocoId]
        );
        
        // Cria mapa de provas criadas
        $provasCriadas = [];
        foreach ($provas as $prova) {
            $key = (int) ($prova['professor_id'] ?? 0) . '_' . (int) ($prova['materia_id'] ?? 0);
            $provasCriadas[$key] = true;
        }
        
        // Conta provas não enviadas (professores que ainda não criaram prova)
        foreach ($professoresBloco as $profBloco) {
            $key = (int) ($profBloco['professor_id'] ?? 0) . '_' . (int) ($profBloco['materia_id'] ?? 0);
            if (!isset($provasCriadas[$key])) {
                $contagem['nao_enviada']++;
                $contagem['com_professor']++;
            }
        }
        
        // Agrupa por matéria
        $provasPorMateria = [];
        foreach ($provas as $prova) {
            $materiaNome = $prova['materia_nome'] ?? 'Sem matéria';
            if (!isset($provasPorMateria[$materiaNome])) {
                $provasPorMateria[$materiaNome] = [];
            }
            // Adiciona campos necessários para a view
            // A query agora retorna 'p.status as status_original' explicitamente
            $statusOriginal = $prova['status_original'] ?? '';
            
            // ============================================
            // LÓGICA SIMPLIFICADA - APENAS 4 STATUS
            // ============================================
            // 1. "Não avaliada" - Professor enviou para aprovação (status = 'aguardando_aprovacao')
            // 2. "Aprovado" - Coordenação aprovou (status = 'aprovada')
            // 3. "Em Andamento" - Aluno fazendo a prova no momento (status = 'aprovada' + liberada + aluno iniciado)
            // 4. "Concluído" - Todos os alunos finalizaram (status = 'aprovada' + liberada + todos finalizados)
            // ============================================
            
            // Busca status DIRETAMENTE do banco para garantir dados atualizados
            $provaBanco = $this->db->fetch(
                "SELECT status, liberada FROM provas WHERE id = :id",
                ['id' => $prova['id']]
            );
            
            if (!$provaBanco) {
                $statusExibicao = 'nao_avaliada';
            } else {
                $statusBanco = $provaBanco['status'] ?? '';
                $liberadaBanco = (int)($provaBanco['liberada'] ?? 0);
                
                // STATUS 1: Não avaliada
                if (in_array($statusBanco, Exam::STATUS_ENVIADA, true)) {
                    $statusExibicao = 'nao_avaliada';
                }
                // STATUS 2, 3 ou 4: \Aprovada
                elseif ($statusBanco === 'aprovada') {
                    // Se está liberada, verifica se há alunos fazendo ou se todos terminaram
                    if ($liberadaBanco == 1) {
                        // Verifica alunos fazendo (status = 'iniciado')
                        $alunosFazendo = $this->db->fetch(
                            "SELECT COUNT(*) as total FROM provas_realizacoes 
                             WHERE prova_id = :prova_id AND status = 'iniciado'",
                            ['prova_id' => $prova['id']]
                        );
                        
                        // Verifica se todos finalizaram
                        $totalAlunos = $this->db->fetch(
                            "SELECT COUNT(DISTINCT aluno_id) as total FROM provas_realizacoes 
                             WHERE prova_id = :prova_id",
                            ['prova_id' => $prova['id']]
                        );
                        $alunosFinalizados = $this->db->fetch(
                            "SELECT COUNT(DISTINCT aluno_id) as total FROM provas_realizacoes 
                             WHERE prova_id = :prova_id AND status = 'finalizado'",
                            ['prova_id' => $prova['id']]
                        );
                        
                        $total = (int)($totalAlunos['total'] ?? 0);
                        $fazendo = (int)($alunosFazendo['total'] ?? 0);
                        $finalizados = (int)($alunosFinalizados['total'] ?? 0);
                        
                        // STATUS 3: \Em Andamento (há alunos fazendo)
                        if ($fazendo > 0) {
                            $statusExibicao = 'em_andamento';
                        }
                        // STATUS 4: Concluído (todos finalizaram)
                        elseif ($total > 0 && $total === $finalizados) {
                            $statusExibicao = 'concluido';
                        }
                        // STATUS 2: \Aprovado (liberada mas ninguém começou ainda)
                        else {
                            $statusExibicao = 'aprovado';
                        }
                    } else {
                        // STATUS 2: \Aprovado (mas não liberada ainda)
                        $statusExibicao = 'aprovado';
                    }
                }
                // STATUS: \Prova excluída (reprovada)
                elseif ($statusBanco === 'reprovada') {
                    $statusExibicao = 'reprovada';
                }
                // STATUS: \Pendente ou agendada (vinculada ao bloco, aguardando professor enviar à coordenação)
                elseif ($statusBanco === 'pendente' || $statusBanco === 'agendada') {
                    $statusExibicao = 'pendente';
                }
                // Outros status (rascunho com observação = retornada; demais = não avaliada)
                else {
                    $obs = trim($prova['observacao_coordenacao'] ?? '');
                    if ($statusBanco === 'rascunho' && $obs !== '') {
                        $statusExibicao = 'retornada';
                    } elseif ($statusBanco === 'rascunho') {
                        $statusExibicao = 'elaboracao';
                    } else {
                        $statusExibicao = 'nao_avaliada';
                    }
                }
            }
            
            $provaView = [
                'id' => $prova['id'],
                'prova_id' => $prova['id'],
                'professor_id' => $prova['professor_id'] ?? null,
                'materia_id' => $prova['materia_id'] ?? null,
                'professor_nome' => $prova['professor_nome'] ?? 'Sem professor',
                'materia_nome' => $prova['materia_nome'] ?? 'Sem matéria',
                'status' => $statusExibicao, // Status calculado (nao_avaliada, aprovado, em_andamento, concluido, retornada)
                'status_original' => $provaBanco['status'] ?? $statusOriginal, // Status real do banco
                'liberada' => isset($prova['liberada']) ? (int)$prova['liberada'] : 0,
                'numero_questoes' => $prova['numero_questoes'] ?? 0,
                'data_envio' => $prova['data_envio'] ?? null,
                'observacao_coordenacao' => $prova['observacao_coordenacao'] ?? null,
                'travada' => ($statusOriginal === 'aprovada' || in_array($statusOriginal, Exam::STATUS_ENVIADA, true)) ? 1 : 0
            ];
            $provasPorMateria[$materiaNome][] = $provaView;
        }
        
        // Adiciona matérias sem provas criadas
        foreach ($professoresBloco as $profBloco) {
            $key = (int) ($profBloco['professor_id'] ?? 0) . '_' . (int) ($profBloco['materia_id'] ?? 0);
            if (!isset($provasCriadas[$key])) {
                $materia = $this->db->fetch(
                    "SELECT nome FROM materias WHERE id = :id",
                    ['id' => $profBloco['materia_id']]
                );
                $professor = null;
                if ((int) ($profBloco['professor_id'] ?? 0) > 0) {
                    $professor = $this->db->fetch(
                        "SELECT nome FROM professores WHERE id = :id",
                        ['id' => (int) $profBloco['professor_id']]
                    );
                }
                
                $materiaNome = $materia['nome'] ?? 'Sem matéria';
                if (!isset($provasPorMateria[$materiaNome])) {
                    $provasPorMateria[$materiaNome] = [];
                }
                
                $provasPorMateria[$materiaNome][] = [
                    'id' => null,
                    'prova_id' => null,
                    'professor_id' => $profBloco['professor_id'],
                    'materia_id' => $profBloco['materia_id'],
                    'professor_nome' => is_array($professor) ? (string) ($professor['nome'] ?? 'Sem professor') : 'Sem professor',
                    'materia_nome' => $materiaNome,
                    'status' => 'nao_enviada',
                    'numero_questoes' => 0,
                    'data_envio' => null,
                    'travada' => 0
                ];
            }
        }
        
        // Todas enviadas = nenhuma prova com o professor (nem criada, rascunho, reprovada, retornada).
        $todasProvasEnviadas = ($contagem['com_professor'] === 0);
        
        // Todas as provas do bloco estão aprovadas (pela coordenação)
        $todasProvasAprovadas = false;
        if (!empty($provas)) {
            $todasProvasAprovadas = true;
            foreach ($provas as $prova) {
                $statusOriginal = $prova['status_original'] ?? '';
                if ($statusOriginal !== 'aprovada') {
                    $todasProvasAprovadas = false;
                    break;
                }
            }
        }
        
        $statusBloco = $bloco['status'] ?? 'aguardando';
        // Se bloco ainda está "aguardando" e todas as provas já estão aprovadas, atualiza o status do bloco
        if ($statusBloco === 'aguardando' && $todasProvasEnviadas && $todasProvasAprovadas) {
            $this->db->query(
                "UPDATE provas_blocos SET status = 'aprovado', ativo = 1 WHERE id = :bloco_id",
                ['bloco_id' => $blocoId]
            );
            $bloco['status'] = 'aprovado';
            $statusBloco = 'aprovado';
        }
        
        // Botão "Aprovação Final": exibir quando todas enviadas E (há pendente OU todas aprovadas e bloco ainda aguardando)
        $temAprovacaoPendente = false;
        foreach ($provas as $prova) {
            $statusOriginal = $prova['status_original'] ?? '';
            if (in_array($statusOriginal, Exam::STATUS_ENVIADA, true)) {
                $temAprovacaoPendente = true;
                break;
            }
        }
        $mostrarBotaoAprovacaoFinal = $todasProvasEnviadas && ($temAprovacaoPendente || ($todasProvasAprovadas && $statusBloco === 'aguardando'));

        // Filtro por status (Enviadas, Não Enviadas, Retornado Professor, Excluído, Todas)
        $filterStatus = trim($_GET['status'] ?? '');
        $statusFilterMap = [
            'enviada' => 'nao_avaliada',   // exibido como "Enviada"
            'nao_enviada' => 'nao_enviada',
            'retornada' => 'retornada',     // Retornado Professor
            'excluido' => 'reprovada',      // Excluído = prova excluída
        ];
        if ($filterStatus !== '' && isset($statusFilterMap[$filterStatus])) {
            $statusExibicaoFiltro = $statusFilterMap[$filterStatus];
            foreach ($provasPorMateria as $materiaNome => $lista) {
                $provasPorMateria[$materiaNome] = array_values(array_filter($lista, function ($p) use ($statusExibicaoFiltro) {
                    return ($p['status'] ?? '') === $statusExibicaoFiltro;
                }));
            }
            // Remove matérias sem itens após o filtro
            $provasPorMateria = array_filter($provasPorMateria, function ($lista) {
                return count($lista) > 0;
            });
        }
        
        // Contagem de provas canceladas no bloco (botão Cancelados)
        $totalCanceladas = 0;
        try {
            $rowCanceladas = $this->db->fetch(
                "SELECT COUNT(*) AS c
                 FROM provas_realizacoes pr
                 INNER JOIN provas_blocos_vinculo pbp ON pbp.prova_id = pr.prova_id AND pbp.bloco_id = :bloco_id
                 INNER JOIN provas p ON p.id = pr.prova_id AND p.deleted_at IS NULL
                 WHERE pr.status = 'cancelada'",
                ['bloco_id' => (int) $blocoId]
            );
            $totalCanceladas = (int) ($rowCanceladas['c'] ?? 0);
        } catch (\Exception $e) {
            error_log('gerenciar: contagem canceladas: ' . $e->getMessage());
        }

        $flash = $this->getFlashMessage();
        $data = [
            'title' => 'Gerenciar Provas - EducaTudo',
            'user' => $user,
            'bloco' => $bloco,
            'provas' => $provas,
            'provasPorMateria' => $provasPorMateria,
            'contagem' => $contagem,
            'mostrarBotaoAprovacaoFinal' => $mostrarBotaoAprovacaoFinal,
            'status_filtro' => $filterStatus,
            'total_canceladas' => $totalCanceladas,
            'csrf_token' => $this->generateCsrfToken(),
            'flash_message' => (string) ($flash['message'] ?? ''),
            'flash_type' => (string) ($flash['type'] ?? 'info'),
            'current_page' => 'provas_blocos'
        ];
        
        $this->viewWithLayout('admin', 'admin/exams/blocks/manage', $data);
    }
    
    /**
     * Lista provas disponíveis para vincular ao bloco (professor/matéria que ainda não têm prova no bloco).
     * GET admin/provas/blocos/{id}/provas-disponiveis?professor_id=&materia_id=
     */
    public function provasDisponiveisParaVincular($blocoId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->json(['error' => 'Não autorizado'], 403);
            return;
        }
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->json(['error' => 'Bloco não encontrado'], 404);
            return;
        }
        $professorId = (int)($_GET['professor_id'] ?? 0);
        $materiaId = (int)($_GET['materia_id'] ?? 0);
        if ($professorId <= 0 || $materiaId <= 0) {
            $this->json(['error' => 'professor_id e materia_id são obrigatórios'], 400);
            return;
        }
        $provas = $this->blocoModel->getProvasDisponiveisParaVincular($blocoId, $professorId, $materiaId);
        $this->json(['provas' => $provas]);
    }
    
    /**
     * Vincula uma prova ao bloco (recuperação de provas desvinculadas).
     * POST admin/provas/blocos/{id}/vincular body: { prova_id: number }
     */
    public function vincularProva($blocoId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->json(['success' => false, 'error' => 'Não autorizado'], 403);
            return;
        }
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $provaId = isset($input['prova_id']) ? (int)$input['prova_id'] : 0;
        if ($provaId <= 0) {
            $this->json(['success' => false, 'error' => 'prova_id é obrigatório']);
            return;
        }
        $result = $this->blocoModel->vincularProva($blocoId, $provaId);
        if ($result['success']) {
            $this->json(['success' => true, 'message' => 'Prova vinculada ao bloco.']);
            return;
        }
        $this->json(['success' => false, 'error' => $result['error'] ?? 'Erro ao vincular prova'], 400);
    }
    
    /**
     * Troca a prova vinculada por outra (mesmo professor/matéria).
     * POST admin/provas/blocos/{id}/trocar-prova body: { prova_atual_id: number, nova_prova_id: number }
     */
    public function trocarProva($blocoId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->json(['success' => false, 'error' => 'Não autorizado'], 403);
            return;
        }
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $provaAtualId = isset($input['prova_atual_id']) ? (int)$input['prova_atual_id'] : 0;
        $novaProvaId = isset($input['nova_prova_id']) ? (int)$input['nova_prova_id'] : 0;
        if ($provaAtualId <= 0 || $novaProvaId <= 0) {
            $this->json(['success' => false, 'error' => 'prova_atual_id e nova_prova_id são obrigatórios']);
            return;
        }
        $result = $this->blocoModel->trocarProva($blocoId, $provaAtualId, $novaProvaId);
        if ($result['success']) {
            $this->json(['success' => true, 'message' => 'Prova trocada com sucesso.']);
            return;
        }
        $this->json(['success' => false, 'error' => $result['error'] ?? 'Erro ao trocar prova'], 400);
    }
    
    /**
     * Aprova uma prova
     */
    public function aprovar($id)
    {
        $user = $this->authManager->getUser();
        
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->json(['error' => 'Não autorizado'], 403);
            return;
        }
        
        try {
            $provaProfessor = $this->provaProfessorModel->findById($id);
            
            if (!$provaProfessor) {
                throw new \Exception('Prova não encontrada');
            }
            
            if ($provaProfessor['status'] !== 'enviada') {
                throw new \Exception('Apenas provas enviadas podem ser aprovadas');
            }
            
            $this->provaProfessorModel->updateStatus($id, 'aprovada');

            // EducaInclui: ao aprovar a prova do professor, pré-gera as versões adaptadas
            // dos alunos com máscara significativa para esta prova, para já entrarem na
            // fila de aprovação da coordenação (/admin/inclusao/versoes).
            $provaIdReal = (int) ($provaProfessor['prova_id'] ?? 0);
            $blocoIdReal = (int) ($provaProfessor['bloco_id'] ?? 0);
            error_log("[EducaInclui] aprovar() prova_professor_id={$id} prova_id={$provaIdReal} bloco_id={$blocoIdReal}");
            if ($provaIdReal > 0 && $blocoIdReal > 0) {
                $this->pregerarVersoesAdaptadasBloco($blocoIdReal, [$provaIdReal]);
            }

            $this->json([
                'success' => true,
                'message' => 'Prova aprovada com sucesso'
            ]);
            
        } catch (\Exception $e) {
            error_log("Erro ao aprovar prova: " . $e->getMessage());
            $this->json(['error' => $e->getMessage()], 400);
        }
    }
    
    /**
     * Reprova uma prova
     */
    public function reprovar($id)
    {
        $user = $this->authManager->getUser();
        
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->json(['error' => 'Não autorizado'], 403);
            return;
        }
        
        try {
            $provaProfessor = $this->provaProfessorModel->findById($id);
            
            if (!$provaProfessor) {
                throw new \Exception('Prova não encontrada');
            }
            
            if ($provaProfessor['status'] !== 'enviada') {
                throw new \Exception('Apenas provas enviadas podem ser reprovadas');
            }
            
            $this->provaProfessorModel->updateStatus($id, 'reprovada', ['travada' => 1]);
            
            $this->json([
                'success' => true,
                'message' => 'Prova reprovada'
            ]);
            
        } catch (\Exception $e) {
            error_log("Erro ao reprovar prova: " . $e->getMessage());
            $this->json(['error' => $e->getMessage()], 400);
        }
    }
    
    /**
     * Professor envia sua prova
     */
    public function enviar($id)
    {
        $user = $this->authManager->getUser();
        
        if ($user['tipo'] !== 'professor') {
            $this->json(['error' => 'Não autorizado'], 403);
            return;
        }
        
        try {
            $provaProfessor = $this->provaProfessorModel->findById($id);
            
            if (!$provaProfessor) {
                throw new \Exception('Prova não encontrada');
            }
            
            if ($provaProfessor['professor_id'] != $user['id']) {
                throw new \Exception('Você não tem permissão para enviar esta prova');
            }
            
            if ($provaProfessor['status'] !== 'em_andamento') {
                throw new \Exception('Apenas provas em andamento podem ser enviadas');
            }
            
            if ($provaProfessor['travada']) {
                throw new \Exception('Esta prova está travada e não pode ser enviada');
            }
            
            // Verifica se tem prova criada
            if (empty($provaProfessor['prova_id'])) {
                throw new \Exception('Crie a prova antes de enviar');
            }
            
            // Verifica se a prova tem questões
            $questoes = $this->provaModel->getQuestoes($provaProfessor['prova_id']);
            if (empty($questoes)) {
                throw new \Exception('A prova deve ter pelo menos uma questão');
            }
            
            $this->provaProfessorModel->updateStatus($id, 'enviada', [
                'data_envio' => date('Y-m-d H:i:s'),
                'travada' => 1
            ]);
            
            $this->json([
                'success' => true,
                'message' => 'Prova enviada com sucesso! Aguardando aprovação da coordenação.'
            ]);
            
        } catch (\Exception $e) {
            error_log("Erro ao enviar prova: " . $e->getMessage());
            $this->json(['error' => $e->getMessage()], 400);
        }
    }
    
    /**
     * Verifica prazos expirados (pode ser chamado por cron)
     */
    public function verificarPrazos()
    {
        try {
            $atualizadas = $this->provaProfessorModel->verificarPrazosExpirados();
            
            return [
                'success' => true,
                'message' => "{$atualizadas} prova(s) atualizada(s)",
                'atualizadas' => $atualizadas
            ];
        } catch (\Exception $e) {
            error_log("Erro ao verificar prazos: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Visualiza bloco completo (todas as provas juntas)
     */
    public function visualizarCompleto($blocoId)
    {
        $user = $this->authManager->getUser();
        
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }
        
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->setFlashMessage('Bloco não encontrado', 'error');
            $this->redirect('/admin/provas');
            return;
        }
        
        // Busca todas as provas do bloco com questões (exclui provas excluídas/reprovadas e soft-deleted)
        $provas = $this->db->fetchAll(
            "SELECT p.*,
                    pr.nome as professor_nome,
                    m.nome as materia_nome,
                    pbp.ordem
             FROM provas_blocos_vinculo pbp
             INNER JOIN provas p ON pbp.prova_id = p.id
             LEFT JOIN professores pr ON p.professor_id = pr.id
             LEFT JOIN materias m ON p.materia_id = m.id
             WHERE pbp.bloco_id = :bloco_id
             AND p.deleted_at IS NULL
             AND (p.status IS NULL OR p.status != 'reprovada')
             ORDER BY pbp.ordem ASC, m.nome ASC",
            ['bloco_id' => $blocoId]
        );
        
        // Para cada prova, busca questões
        foreach ($provas as &$prova) {
            $questoes = $this->provaModel->getQuestoes($prova['id']);
            foreach ($questoes as &$questao) {
                if ($questao['tipo'] === 'multipla_escolha') {
                    $questao['alternativas'] = $this->provaModel->getAlternativas($questao['id']);
                }
            }
            $prova['questoes'] = $questoes;
        }
        
        $data = [
            'title' => 'Visualizar Bloco Completo - EducaTudo',
            'user' => $user,
            'bloco' => $bloco,
            'provas' => $provas,
            'current_page' => 'provas_blocos',
            'additional_css' => '<link rel="stylesheet" href="' . URL . '/public/static/css/mathlive-static.css">',
            'additional_js' => '<script src="' . URL . '/public/static/js/mathlive.min.js"></script><script>document.addEventListener("DOMContentLoaded",function(){if(typeof MathLive!=="undefined"&&MathLive.renderMathInDocument)MathLive.renderMathInDocument();});</script>',
        ];
        
        $this->viewWithLayout('admin', 'admin/exams/blocks/view-full', $data);
    }
    
    /**
     * Aprovação final do bloco (libera para alunos)
     */
    public function aprovarFinal($blocoId)
    {
        $user = $this->authManager->getUser();
        
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->json(['error' => 'Não autorizado'], 403);
            return;
        }
        
        try {
            $bloco = $this->blocoModel->findById($blocoId);
            if (!$bloco) {
                throw new \Exception('Bloco não encontrado');
            }
            
            // Busca provas aprovadas do bloco; se não houver, usa todas as provas do bloco (ex.: bloco duplicado em rascunho)
            $provasAprovadas = $this->db->fetchAll(
                "SELECT p.id, p.status
                 FROM provas_blocos_vinculo pbp
                 INNER JOIN provas p ON pbp.prova_id = p.id
                 WHERE pbp.bloco_id = :bloco_id
                 AND p.deleted_at IS NULL
                 ORDER BY pbp.ordem ASC",
                ['bloco_id' => $blocoId]
            );
            
            if (empty($provasAprovadas)) {
                throw new \Exception('Nenhuma prova encontrada no bloco.');
            }
            
            $provaIds = array_column($provasAprovadas, 'id');
            $temApenasRascunho = true;
            foreach ($provasAprovadas as $p) {
                if (($p['status'] ?? '') === 'aprovada') {
                    $temApenasRascunho = false;
                    break;
                }
            }
            // Se todas estão em rascunho (ex.: bloco duplicado), aprova e libera
            if ($temApenasRascunho) {
                $placeholders = str_repeat('?,', count($provaIds) - 1) . '?';
                $this->db->query(
                    "UPDATE provas SET status = 'aprovada' WHERE id IN ($placeholders)",
                    $provaIds
                );
            } else {
                // Só libera as que já estão aprovadas
                $provasAprovadas = $this->db->fetchAll(
                    "SELECT p.id FROM provas_blocos_vinculo pbp INNER JOIN provas p ON pbp.prova_id = p.id
                     WHERE pbp.bloco_id = :bloco_id AND p.status = 'aprovada' AND p.deleted_at IS NULL",
                    ['bloco_id' => $blocoId]
                );
                $provaIds = array_column($provasAprovadas, 'id');
                if (empty($provaIds)) {
                    throw new \Exception('Nenhuma prova aprovada encontrada no bloco.');
                }
            }
            
            // Libera as provas (liberada = 1, ativo = 1)
            $placeholders = str_repeat('?,', count($provaIds) - 1) . '?';
            
            $this->db->query(
                "UPDATE provas 
                 SET liberada = 1, ativo = 1 
                 WHERE id IN ($placeholders)",
                $provaIds
            );
            
            // Marca bloco como aprovado (admin ainda precisa "Liberar" para os alunos)
            $this->db->query(
                "UPDATE provas_blocos 
                 SET status = 'aprovado', ativo = 1 
                 WHERE id = :bloco_id",
                ['bloco_id' => $blocoId]
            );

            // EducaInclui: ao aprovar o bloco, pré-gera as versões adaptadas dos alunos
            // com máscara significativa para todas as provas do bloco, para já entrarem
            // na fila de aprovação da coordenação (/admin/inclusao/versoes).
            $this->pregerarVersoesAdaptadasBloco((int) $blocoId, array_map('intval', $provaIds));

            $this->json([
                'success' => true,
                'message' => 'Bloco aprovado com sucesso! Libere o bloco para que os alunos possam realizar as provas na data e horário programados.'
            ]);
            
        } catch (\Exception $e) {
            error_log("Erro ao aprovar bloco final: " . $e->getMessage());
            $this->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * EducaInclui — pré-gera versões adaptadas (clones) para alunos com máscara
     * significativa em todas as provas do bloco, no momento da aprovação final.
     * As versões caem na fila /admin/inclusao/versoes para aprovação da coordenação
     * antes de serem entregues. A entrega (Opção B) faz a versão rodar com tempo
     * próprio dentro do bloco. Idempotente (ensureDraft não regenera) e tolerante a
     * falhas para nunca quebrar a aprovação do bloco.
     *
     * @param list<int> $provaIds
     */
    private function pregerarVersoesAdaptadasBloco(int $blocoId, array $provaIds): void
    {
        $provaIds = array_values(array_unique(array_filter(array_map('intval', $provaIds), static fn($v) => $v > 0)));
        if ($blocoId <= 0 || $provaIds === []) {
            error_log("[EducaInclui] pregerarBloco ABORT bloco_id={$blocoId} provaIds=" . json_encode($provaIds));
            return;
        }
        try {
            error_log("[EducaInclui] pregerarBloco INICIO bloco_id={$blocoId} provaIds=" . json_encode($provaIds));

            // Turmas do bloco (provas_blocos_turmas + turma_id direto do bloco).
            $turmaIds = [];
            $turmaRows = $this->db->fetchAll(
                "SELECT turma_id FROM provas_blocos_turmas WHERE bloco_id = :bloco_id",
                ['bloco_id' => $blocoId]
            );
            foreach ($turmaRows as $r) {
                if (!empty($r['turma_id'])) {
                    $turmaIds[] = (int) $r['turma_id'];
                }
            }
            $blocoRow = $this->db->fetch("SELECT turma_id FROM provas_blocos WHERE id = :id", ['id' => $blocoId]);
            if (!empty($blocoRow['turma_id'])) {
                $turmaIds[] = (int) $blocoRow['turma_id'];
            }
            $turmaIds = array_values(array_unique($turmaIds));
            $blocoParaTodas = $turmaIds === []; // sem turmas vinculadas = bloco aberto a todos
            error_log("[EducaInclui] pregerarBloco turmas_bloco=" . json_encode($turmaIds) . " paraTodas=" . ($blocoParaTodas ? '1' : '0'));

            // Máscaras ativas e vigentes (poucos alunos): itera por elas, não por turma.
            $masks = $this->db->fetchAll(
                "SELECT aluno_id FROM mascaras_alunos
                 WHERE status = 'ativa'
                   AND (data_inicio IS NULL OR data_inicio <= CURDATE())
                   AND (data_fim IS NULL OR data_fim >= CURDATE())"
            );
            error_log("[EducaInclui] pregerarBloco mascaras_ativas=" . count($masks));
            if (empty($masks)) {
                return;
            }

            $gen = new AssessmentVersionGenerator();
            foreach ($masks as $m) {
                $alunoId = (int) ($m['aluno_id'] ?? 0);
                if ($alunoId <= 0) {
                    continue;
                }
                $mask = MascaraResolver::resolveForAluno($alunoId);
                $req = !empty($mask['active']) && MascaraResolver::requiresClone($mask['rules']);
                error_log("[EducaInclui] pregerarBloco aluno_id={$alunoId} ativa=" . (!empty($mask['active']) ? '1' : '0') . " requiresClone=" . ($req ? '1' : '0'));
                if (!$req) {
                    continue;
                }
                if (!$blocoParaTodas) {
                    $row = $this->db->fetch("SELECT turma_id FROM alunos WHERE id = :id", ['id' => $alunoId]);
                    $turmaAluno = (int) ($row['turma_id'] ?? 0);
                    if ($turmaAluno <= 0 || !in_array($turmaAluno, $turmaIds, true)) {
                        error_log("[EducaInclui] pregerarBloco aluno_id={$alunoId} PULADO turma_aluno={$turmaAluno} nao esta nas turmas do bloco");
                        continue;
                    }
                }
                foreach ($provaIds as $pid) {
                    $ver = $gen->ensureDraft($pid, $alunoId, (int) $mask['mascara_id'], $mask['rules']);
                    error_log("[EducaInclui] pregerarBloco ensureDraft prova_id={$pid} aluno_id={$alunoId} resultado=" . ($ver ? ('version_id=' . ($ver['id'] ?? '?')) : 'null'));
                }
            }
        } catch (\Throwable $e) {
            error_log('pregerarVersoesAdaptadasBloco: ' . $e->getMessage());
        }
    }

    /**
     * Resultados do bloco (admin) — redireciona para o dashboard novo; mantém relatório de notas no lançamento manual.
     */
    public function resultadosBlocoAdmin($blocoId)
    {
        $user = $this->authManager->getUser();
        
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }
        
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->setFlashMessage('Bloco não encontrado', 'error');
            $this->redirect('/admin/provas');
            return;
        }

        if (($bloco['formato_evento'] ?? 'online_questoes') === 'lancamento_nota') {
            $relatorio = $this->montarRelatorioLancamentoNotasAdmin($bloco, $_GET);
            $todasLinhas = is_array($relatorio['linhas'] ?? null) ? $relatorio['linhas'] : [];
            $matriz = is_array($relatorio['matriz'] ?? null) ? $relatorio['matriz'] : [
                'colunas' => [],
                'linhas' => [],
                'media_minima' => 6.0,
            ];
            $alunosMatriz = is_array($matriz['linhas'] ?? null) ? $matriz['linhas'] : [];
            $totaisMatriz = $this->totaisMatrizRelatorioNotas($alunosMatriz, (float) ($matriz['media_minima'] ?? 6.0));
            $nomeEventoHeader = trim((string) ($bloco['titulo'] ?? 'Evento'));
            $eventoAvaliativoId = (int) ($bloco['evento_avaliativo_id'] ?? 0);
            if ($eventoAvaliativoId > 0 && \App\Core\LayoutHelper::isModuleEnabled('eventos_avaliativos')) {
                try {
                    $eventoPai = (new \App\Modulos\EventosAvaliativos\Models\EventoAvaliativo())->findById($eventoAvaliativoId);
                    $nomePai = trim((string) ($eventoPai['nome'] ?? ''));
                    if ($nomePai !== '') {
                        $nomeEventoHeader = $nomePai;
                    }
                } catch (\Throwable $e) {
                    // Mantém o título do bloco.
                }
            }
            $this->viewWithLayout('admin', 'admin/exams/blocks/results_lancamento_notas', [
                'title' => 'Relatório de notas — ' . ($bloco['titulo'] ?? 'Evento'),
                'user' => $user,
                'bloco' => $bloco,
                'nome_evento_header' => $nomeEventoHeader,
                'notas_linhas' => $todasLinhas,
                'notas_linhas_exportacao' => $todasLinhas,
                'matriz' => $matriz,
                'matriz_exportacao' => $matriz,
                'filtros' => $relatorio['filtros'],
                'opcoes_filtro' => $relatorio['opcoes'],
                'totais' => $totaisMatriz,
                'media_minima' => (float) ($matriz['media_minima'] ?? 6.0),
                'current_page' => 'provas_blocos',
            ]);
            return;
        }

        $this->redirect('/admin/provas/blocos/' . (int) $blocoId . '/resultados-novos' . $this->qsRetornoLista());
    }

    /**
     * Dashboard de desempenho do lançamento de notas (coordenação).
     * GET /admin/provas/blocos/{id}/desempenho
     */
    public function desempenhoLancamentoNotas($blocoId): void
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'], true)) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        $blocoId = (int) $blocoId;
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->setFlashMessage('Bloco não encontrado', 'error');
            $this->redirect('/admin/provas');
            return;
        }
        if (($bloco['formato_evento'] ?? '') !== 'lancamento_nota') {
            $this->setFlashMessage('Desempenho disponível apenas para eventos de lançamento de notas.', 'error');
            $this->redirect('/admin/provas/blocos/' . $blocoId . '/gerenciar');
            return;
        }

        $dados = $this->prepararDadosDesempenhoLancamento($bloco, $_GET);
        $nomeEventoHeader = $this->nomeEventoHeaderDoBloco($bloco);

        $this->viewWithLayout('admin', 'admin/exams/blocks/results_desempenho_lancamento', [
            'title' => 'Desempenho — ' . ($bloco['titulo'] ?? 'Evento'),
            'user' => $user,
            'bloco' => $bloco,
            'nome_evento_header' => $nomeEventoHeader,
            'desempenho' => $dados['desempenho'],
            'media_minima' => $dados['media_minima'],
            'filtros_desempenho' => $dados['filtros_desempenho'],
            'opcoes_filtro' => $dados['opcoes_filtro'],
            'serie_linha' => $dados['serie_linha'],
            'serie_linha_titulo' => $dados['serie_linha_titulo'],
            'serie_linha_legenda' => $dados['serie_linha_legenda'],
            'serie_linha_modo' => $dados['serie_linha_modo'],
            'current_page' => 'provas_blocos',
        ]);
    }

    /**
     * PDF oficial do dashboard de desempenho (Dompdf).
     * GET /admin/provas/blocos/{id}/desempenho-pdf
     */
    public function desempenhoLancamentoNotasPdf($blocoId): void
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'], true)) {
            http_response_code(403);
            exit('Sem permissão');
        }

        $blocoId = (int) $blocoId;
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            http_response_code(404);
            exit('Bloco não encontrado');
        }
        if (($bloco['formato_evento'] ?? '') !== 'lancamento_nota') {
            http_response_code(400);
            exit('PDF disponível apenas para eventos de lançamento de notas.');
        }

        $dados = $this->prepararDadosDesempenhoLancamento($bloco, $_GET);
        $nomeEventoHeader = $this->nomeEventoHeaderDoBloco($bloco);
        $logoDataUri = $this->logoEscolaDataUriParaPdf();
        $nomeEscola = trim((string) env('ESCOLA_NOME', ''));
        if ($nomeEscola === '') {
            $nomeEscola = trim((string) (\App\Core\LayoutHelper::get('escola_nome', '') ?: 'Escola'));
        }

        $periodoTxt = '';
        $bim = (int) ($bloco['bimestre'] ?? 0);
        $ano = (int) ($bloco['ano_letivo'] ?? 0);
        if ($ano <= 0) {
            $ano = (int) date('Y');
        }
        if ($bim > 0) {
            $rotulo = (new \App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig())->rotuloVisivel($ano, $bim);
            $periodoTxt = $rotulo !== '' ? $rotulo : ($bim . 'º período');
        }
        if ($ano > 0) {
            $periodoTxt = trim($periodoTxt . ($periodoTxt !== '' ? ' · ' : '') . $ano);
        }

        $filtros = is_array($dados['filtros_desempenho'] ?? null) ? $dados['filtros_desempenho'] : [];
        $opcoes = is_array($dados['opcoes_filtro'] ?? null) ? $dados['opcoes_filtro'] : [];
        $recorteTxt = [];
        $tid = (int) ($filtros['turma_id'] ?? 0);
        $praw = (string) ($filtros['professor_id'] ?? '');
        if ($tid > 0) {
            $turmasOp = is_array($opcoes['turmas'] ?? null) ? $opcoes['turmas'] : [];
            $recorteTxt[] = 'Turma: ' . (string) ($turmasOp[$tid] ?? ('#' . $tid));
        }
        if ($praw === 'coordenacao') {
            $recorteTxt[] = 'Professor: Coordenação / grade';
        } elseif ($praw !== '' && ctype_digit($praw)) {
            $profsOp = is_array($opcoes['professores'] ?? null) ? $opcoes['professores'] : [];
            $pid = (int) $praw;
            $recorteTxt[] = 'Professor: ' . (string) ($profsOp[$pid] ?? ('#' . $pid));
        }

        $html = $this->capturarViewHtml('admin/exams/blocks/results_desempenho_lancamento_pdf', [
            'bloco' => $bloco,
            'nome_evento_header' => $nomeEventoHeader,
            'nome_escola' => $nomeEscola,
            'logo_url' => $logoDataUri,
            'periodo_texto' => $periodoTxt,
            'recorte_texto' => implode(' · ', $recorteTxt),
            'desempenho' => $dados['desempenho'],
            'media_minima' => $dados['media_minima'],
            'serie_linha' => $dados['serie_linha'],
            'serie_linha_titulo' => $dados['serie_linha_titulo'],
            'gerado_em' => date('d/m/Y H:i'),
        ]);

        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        if (defined('BASE_PATH') && is_dir(BASE_PATH . '/storage')) {
            $options->setChroot(BASE_PATH . '/storage');
        }
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) ($bloco['titulo'] ?? 'evento')) ?: 'evento';
        $filename = 'desempenho-notas-' . $slug . '-' . date('Ymd') . '.pdf';
        $dompdf->stream($filename, ['Attachment' => false]);
        exit;
    }

    /**
     * PDF oficial do relatório de notas lançadas (Dompdf).
     * GET /admin/provas/blocos/{id}/resultados-pdf
     */
    public function resultadosLancamentoNotasPdf($blocoId): void
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'], true)) {
            http_response_code(403);
            exit('Sem permissão');
        }

        $blocoId = (int) $blocoId;
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            http_response_code(404);
            exit('Bloco não encontrado');
        }
        if (($bloco['formato_evento'] ?? '') !== 'lancamento_nota') {
            http_response_code(400);
            exit('PDF disponível apenas para eventos de lançamento de notas.');
        }

        $relatorio = $this->montarRelatorioLancamentoNotasAdmin($bloco, []);
        $matriz = is_array($relatorio['matriz'] ?? null) ? $relatorio['matriz'] : [
            'colunas' => [],
            'linhas' => [],
            'media_minima' => 6.0,
        ];
        $mediaMinima = (float) ($matriz['media_minima'] ?? 6.0);
        $totais = $this->totaisMatrizRelatorioNotas(
            is_array($matriz['linhas'] ?? null) ? $matriz['linhas'] : [],
            $mediaMinima
        );
        $nomeEventoHeader = $this->nomeEventoHeaderDoBloco($bloco);
        $logoDataUri = $this->logoEscolaDataUriParaPdf();
        $nomeEscola = trim((string) env('ESCOLA_NOME', ''));
        if ($nomeEscola === '') {
            $nomeEscola = trim((string) (\App\Core\LayoutHelper::get('escola_nome', '') ?: 'Escola'));
        }

        $periodoTxt = '';
        $bim = (int) ($bloco['bimestre'] ?? 0);
        $ano = (int) ($bloco['ano_letivo'] ?? 0);
        if ($ano <= 0) {
            $ano = (int) date('Y');
        }
        if ($bim > 0) {
            $rotulo = (new \App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig())->rotuloVisivel($ano, $bim);
            $periodoTxt = $rotulo !== '' ? $rotulo : ($bim . 'º período');
        }
        if ($ano > 0) {
            $periodoTxt = trim($periodoTxt . ($periodoTxt !== '' ? ' · ' : '') . $ano);
        }

        $html = $this->capturarViewHtml('admin/exams/blocks/results_lancamento_notas_pdf', [
            'bloco' => $bloco,
            'nome_evento_header' => $nomeEventoHeader,
            'nome_escola' => $nomeEscola,
            'logo_url' => $logoDataUri,
            'periodo_texto' => $periodoTxt,
            'matriz' => $matriz,
            'totais' => $totais,
            'media_minima' => $mediaMinima,
            'gerado_em' => date('d/m/Y H:i'),
        ]);

        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        if (defined('BASE_PATH') && is_dir(BASE_PATH . '/storage')) {
            $options->setChroot(BASE_PATH . '/storage');
        }
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) ($bloco['titulo'] ?? 'evento')) ?: 'evento';
        $filename = 'relatorio-notas-' . $slug . '-' . date('Ymd') . '.pdf';
        $dompdf->stream($filename, ['Attachment' => false]);
        exit;
    }

    /** Mantém a origem da lista (eventos ou provas) ao abrir o dashboard de resultados. */
    private function qsRetornoLista(): string
    {
        $de = (string) ($_GET['de'] ?? '');
        if ($de !== 'eventos' && $de !== 'provas') {
            return '';
        }
        $params = ['de' => $de];
        if ($de === 'eventos') {
            $ano = (int) ($_GET['ano'] ?? 0);
            $periodo = (int) ($_GET['periodo'] ?? 0);
            $regra = (int) ($_GET['regra'] ?? 0);
            if ($ano >= 2000 && $ano <= 2100) {
                $params['ano'] = $ano;
            }
            if ($periodo > 0 && $periodo < 100) {
                $params['periodo'] = $periodo;
            }
            if ($regra > 0) {
                $params['regra'] = $regra;
            }
        }

        return '?' . http_build_query($params);
    }

    /**
     * Exporta CSV (Excel) com todas as notas do evento.
     * Uma linha por aluno e uma coluna por matéria e professor.
     * A mesma matéria com dois professores vira duas colunas.
     */
    public function exportarNotasLancamentoExcel($blocoId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'], true)) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        $blocoId = (int) $blocoId;
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco || (($bloco['formato_evento'] ?? '') !== 'lancamento_nota')) {
            $this->setFlashMessage('Evento de lançamento de notas não encontrado.', 'error');
            $this->redirect('/admin/provas');
            return;
        }

        $relatorio = $this->montarRelatorioLancamentoNotasAdmin($bloco, []);
        $linhas = $relatorio['linhas'] ?? [];

        $colunas = [];
        foreach ($linhas as $ln) {
            $mid = (int) ($ln['materia_id'] ?? 0);
            $pid = (int) ($ln['professor_id'] ?? 0);
            if ($mid <= 0) {
                continue;
            }
            $chaveCol = $pid . '_' . $mid;
            if (isset($colunas[$chaveCol])) {
                continue;
            }
            $nomeMateria = trim((string) ($ln['materia_nome'] ?? ''));
            if ($nomeMateria === '') {
                $nomeMateria = 'Matéria #' . $mid;
            }
            $nomeProfessor = trim((string) ($ln['professor_nome'] ?? ''));
            if ($nomeProfessor === '') {
                $nomeProfessor = $pid > 0 ? ('Professor #' . $pid) : 'Coordenação';
            }
            $colunas[$chaveCol] = [
                'materia' => $nomeMateria,
                'professor' => $nomeProfessor,
                'rotulo' => $nomeMateria . ' — ' . $nomeProfessor,
            ];
        }
        uasort($colunas, static function (array $a, array $b): int {
            $cmp = strnatcasecmp((string) ($a['materia'] ?? ''), (string) ($b['materia'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }

            return strnatcasecmp((string) ($a['professor'] ?? ''), (string) ($b['professor'] ?? ''));
        });

        $porAluno = [];
        foreach ($linhas as $ln) {
            $tid = (int) ($ln['turma_id'] ?? 0);
            $aid = (int) ($ln['aluno_id'] ?? 0);
            if ($tid <= 0 || $aid <= 0) {
                continue;
            }
            $chave = $tid . '_' . $aid;
            if (!isset($porAluno[$chave])) {
                $porAluno[$chave] = [
                    'turma' => (string) ($ln['turma_nome'] ?? ''),
                    'aluno' => (string) ($ln['aluno_nome'] ?? ''),
                    'transferido' => !empty($ln['transferido']),
                    'notas' => [],
                ];
            }
            $mid = (int) ($ln['materia_id'] ?? 0);
            $pid = (int) ($ln['professor_id'] ?? 0);
            if ($mid <= 0) {
                continue;
            }
            $chaveCol = $pid . '_' . $mid;
            $notaRaw = $ln['nota'] ?? null;
            $notaFmt = ($notaRaw === null || $notaRaw === '')
                ? ''
                : number_format((float) $notaRaw, 2, ',', '.');
            if (!isset($porAluno[$chave]['notas'][$chaveCol]) || $porAluno[$chave]['notas'][$chaveCol] === '') {
                $porAluno[$chave]['notas'][$chaveCol] = $notaFmt;
            }
        }

        uasort($porAluno, static function (array $a, array $b): int {
            $cmp = strcasecmp((string) ($a['turma'] ?? ''), (string) ($b['turma'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcasecmp((string) ($a['aluno'] ?? ''), (string) ($b['aluno'] ?? ''));
        });

        $csvCell = static function ($value): string {
            $text = str_replace('"', '""', (string) ($value ?? ''));
            return '"' . $text . '"';
        };

        $cabecalho = ['Turma', 'Aluno', 'Transferido'];
        foreach ($colunas as $coluna) {
            $cabecalho[] = (string) ($coluna['rotulo'] ?? '');
        }

        $linhasCsv = [];
        $linhasCsv[] = implode(';', array_map($csvCell, $cabecalho));
        foreach ($porAluno as $aluno) {
            $nomeExport = AlunoLancamentoNotaHelper::rotuloNomeComTransferencia(
                (string) ($aluno['aluno'] ?? ''),
                !empty($aluno['transferido']),
                (int) ($aluno['aluno_id'] ?? 0),
                (int) ($aluno['turma_id'] ?? 0)
            );
            $row = [
                $aluno['turma'],
                $nomeExport,
                !empty($aluno['transferido']) ? 'Sim' : 'Não',
            ];
            foreach (array_keys($colunas) as $chaveCol) {
                $row[] = (string) ($aluno['notas'][$chaveCol] ?? '');
            }
            $linhasCsv[] = implode(';', array_map($csvCell, $row));
        }

        $titulo = (string) ($bloco['titulo'] ?? 'notas');
        $slug = preg_replace('/[^a-zA-Z0-9_-]+/', '-', $titulo);
        $slug = trim((string) $slug, '-');
        if ($slug === '') {
            $slug = 'notas-evento';
        }
        $filename = 'notas-todas-materias-' . $slug . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo "\xEF\xBB\xBF" . implode("\n", $linhasCsv);
        exit;
    }

    /**
     * Relatório consolidado de notas (vários eventos selecionados).
     */
    public function relatorioNotasLoteAdmin()
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'], true)) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        $pacote = $this->montarRelatorioNotasLoteAdmin($_GET['ids'] ?? []);
        if (($pacote['erro'] ?? '') !== '') {
            $this->setFlashMessage((string) $pacote['erro'], 'error');
            $this->redirect('/admin/provas');
            return;
        }

        $this->viewWithLayout('admin', 'admin/exams/blocks/results_lancamento_notas_lote', [
            'title' => 'Relatório de notas — eventos selecionados',
            'user' => $user,
            'eventos' => $pacote['eventos'],
            'notas_linhas' => $pacote['linhas'],
            'totais' => $pacote['totais'],
            'ids_selecionados' => $pacote['ids'],
            'avisos' => $pacote['avisos'],
            'current_page' => 'provas_blocos',
        ]);
    }

    /**
     * Excel consolidado (CSV) dos eventos selecionados.
     */
    public function exportarNotasLancamentoExcelLote()
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'], true)) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        $pacote = $this->montarRelatorioNotasLoteAdmin($_GET['ids'] ?? []);
        if (($pacote['erro'] ?? '') !== '') {
            $this->setFlashMessage((string) $pacote['erro'], 'error');
            $this->redirect('/admin/provas');
            return;
        }

        $csvCell = static function ($value): string {
            $text = str_replace('"', '""', (string) ($value ?? ''));
            return '"' . $text . '"';
        };

        $linhasCsv = [];
        $linhasCsv[] = implode(';', array_map($csvCell, [
            'Evento',
            'Data',
            'Tipo de nota',
            'Matéria',
            'Professor',
            'Turma',
            'Aluno',
            'Transferido',
            'Nota',
            'Atualizado',
        ]));

        foreach ($pacote['linhas'] as $ln) {
            $notaRaw = $ln['nota'] ?? null;
            $notaFmt = ($notaRaw === null || $notaRaw === '')
                ? ''
                : number_format((float) $notaRaw, 2, ',', '.');
            $linhasCsv[] = implode(';', array_map($csvCell, [
                (string) ($ln['evento_titulo'] ?? ''),
                (string) ($ln['evento_data'] ?? ''),
                (string) ($ln['evento_tipo_nota'] ?? ''),
                (string) ($ln['materia_nome'] ?? ''),
                (string) ($ln['professor_nome'] ?? ''),
                (string) ($ln['turma_nome'] ?? ''),
                AlunoLancamentoNotaHelper::rotuloNomeComTransferencia(
                    (string) ($ln['aluno_nome'] ?? ''),
                    !empty($ln['transferido']),
                    (int) ($ln['aluno_id'] ?? 0),
                    (int) ($ln['turma_id'] ?? 0)
                ),
                !empty($ln['transferido']) ? 'Sim' : 'Não',
                $notaFmt,
                !empty($ln['updated_at']) ? date('d/m/Y H:i', strtotime((string) $ln['updated_at'])) : '',
            ]));
        }

        $filename = 'relatorio-notas-eventos-' . date('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo "\xEF\xBB\xBF" . implode("\n", $linhasCsv);
        exit;
    }

    /**
     * @param mixed $idsRaw
     * @return array{
     *   erro:string,
     *   ids:list<int>,
     *   eventos:list<array<string,mixed>>,
     *   linhas:list<array<string,mixed>>,
     *   totais:array{total:int,com_nota:int,sem_nota:int,transferidos:int,eventos:int},
     *   avisos:list<string>
     * }
     */
    private function montarRelatorioNotasLoteAdmin($idsRaw): array
    {
        $ids = $this->normalizarIdsRelatorioLote($idsRaw);
        $vazio = [
            'erro' => '',
            'ids' => [],
            'eventos' => [],
            'linhas' => [],
            'totais' => ['total' => 0, 'com_nota' => 0, 'sem_nota' => 0, 'transferidos' => 0, 'eventos' => 0],
            'avisos' => [],
        ];
        if ($ids === []) {
            $vazio['erro'] = 'Selecione pelo menos um evento para gerar o relatório.';
            return $vazio;
        }
        if (count($ids) > 100) {
            $vazio['erro'] = 'Selecione no máximo 100 eventos por relatório.';
            return $vazio;
        }

        $eventos = [];
        $linhas = [];
        $avisos = [];
        $ignorados = 0;

        foreach ($ids as $blocoId) {
            $bloco = $this->blocoModel->findById($blocoId);
            if (!$bloco) {
                $ignorados++;
                continue;
            }
            if (($bloco['formato_evento'] ?? 'online_questoes') !== 'lancamento_nota') {
                $ignorados++;
                continue;
            }

            $tipoNota = '';
            $tipoId = (int) ($bloco['tipo_avaliacao_id'] ?? 0);
            if ($tipoId > 0) {
                try {
                    $tipoRow = $this->db->fetch(
                        'SELECT nome FROM provas_tipos_avaliacao WHERE id = :id AND deleted_at IS NULL LIMIT 1',
                        ['id' => $tipoId]
                    );
                    $tipoNota = trim((string) ($tipoRow['nome'] ?? ''));
                } catch (\Throwable $e) {
                    $tipoNota = '';
                }
            }

            $dataEvento = '';
            if (!empty($bloco['data_prova'])) {
                $ts = strtotime((string) $bloco['data_prova']);
                $dataEvento = $ts ? date('d/m/Y', $ts) : (string) $bloco['data_prova'];
            }

            $relatorio = $this->montarRelatorioLancamentoNotasAdmin($bloco, []);
            $titulo = (string) ($bloco['titulo'] ?? ('Evento #' . $blocoId));
            $eventos[] = [
                'id' => $blocoId,
                'titulo' => $titulo,
                'data' => $dataEvento,
                'tipo_nota' => $tipoNota,
                'total' => (int) ($relatorio['totais']['total'] ?? 0),
                'com_nota' => (int) ($relatorio['totais']['com_nota'] ?? 0),
                'sem_nota' => (int) ($relatorio['totais']['sem_nota'] ?? 0),
            ];

            foreach ($relatorio['linhas'] as $ln) {
                $ln['evento_id'] = $blocoId;
                $ln['evento_titulo'] = $titulo;
                $ln['evento_data'] = $dataEvento;
                $ln['evento_tipo_nota'] = $tipoNota;
                $linhas[] = $ln;
            }
        }

        if ($eventos === []) {
            $vazio['erro'] = 'Nenhum dos eventos selecionados é de lançamento de notas. O relatório usa só eventos desse formato.';
            return $vazio;
        }
        if ($ignorados > 0) {
            $avisos[] = $ignorados . ' evento(s) ignorado(s) (prova online ou não encontrado).';
        }

        usort($linhas, static function (array $a, array $b): int {
            $cmp = strcasecmp((string) ($a['evento_titulo'] ?? ''), (string) ($b['evento_titulo'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcasecmp((string) ($a['materia_nome'] ?? ''), (string) ($b['materia_nome'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcasecmp((string) ($a['professor_nome'] ?? ''), (string) ($b['professor_nome'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcasecmp((string) ($a['turma_nome'] ?? ''), (string) ($b['turma_nome'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcmp(
                AlunoLancamentoNotaHelper::normalizarNome((string) ($a['aluno_nome'] ?? '')),
                AlunoLancamentoNotaHelper::normalizarNome((string) ($b['aluno_nome'] ?? ''))
            );
        });

        $comNota = 0;
        $semNota = 0;
        $transferidos = 0;
        foreach ($linhas as $ln) {
            if (($ln['nota'] ?? null) !== null && $ln['nota'] !== '') {
                $comNota++;
            } else {
                $semNota++;
            }
            if (!empty($ln['transferido'])) {
                $transferidos++;
            }
        }

        return [
            'erro' => '',
            'ids' => array_column($eventos, 'id'),
            'eventos' => $eventos,
            'linhas' => $linhas,
            'totais' => [
                'total' => count($linhas),
                'com_nota' => $comNota,
                'sem_nota' => $semNota,
                'transferidos' => $transferidos,
                'eventos' => count($eventos),
            ],
            'avisos' => $avisos,
        ];
    }

    /**
     * @param mixed $idsRaw
     * @return list<int>
     */
    private function normalizarIdsRelatorioLote($idsRaw): array
    {
        if (is_string($idsRaw)) {
            $idsRaw = preg_split('/[,\s]+/', $idsRaw) ?: [];
        }
        if (!is_array($idsRaw)) {
            return [];
        }
        $ids = [];
        foreach ($idsRaw as $id) {
            $n = (int) $id;
            if ($n > 0) {
                $ids[$n] = $n;
            }
        }
        return array_values($ids);
    }

    /**
     * Dashboard pedagógico de resultados do bloco.
     */
    public function resultadosBlocoAdminNovo($blocoId)
    {
        $user = $this->authManager->getUser();

        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        $blocoId = (int) $blocoId;
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->setFlashMessage('Bloco não encontrado', 'error');
            $this->redirect('/admin/provas');
            return;
        }

        if (($bloco['formato_evento'] ?? 'online_questoes') === 'lancamento_nota') {
            $this->setFlashMessage('Use o relatório de notas para eventos de lançamento manual.', 'info');
            $this->redirect('/admin/provas/blocos/' . $blocoId . '/resultados');
            return;
        }

        $service = new \App\Services\ExamBlockResultsDashboardService($this->db);
        $dashboard = $service->build($blocoId, $bloco);

        $this->viewWithLayout('admin', 'admin/exams/blocks/results_dashboard', [
            'title' => 'Resultados da Avaliação — ' . ($bloco['titulo'] ?? ''),
            'user' => $user,
            'bloco' => $bloco,
            'dashboard' => $dashboard,
            'csrf_token' => $this->generateCsrfToken(),
            'current_page' => 'provas_blocos',
        ]);
    }
    
    /**
     * Lista de provas canceladas no bloco: alunos que precisam de liberação para refazer.
     */
    public function canceladasBlocoAdmin($blocoId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->setFlashMessage('Bloco não encontrado', 'error');
            $this->redirect('/admin/provas');
            return;
        }
        $rows = $this->db->fetchAll(
            "SELECT pr.prova_id, pr.aluno_id, p.titulo as prova_titulo, m.nome as materia_nome,
                    a.nome as aluno_nome, a.ra as aluno_ra,
                    (SELECT COUNT(*) FROM provas_respostas prr
                     WHERE prr.prova_id = pr.prova_id AND prr.aluno_id = pr.aluno_id) AS respostas_count
             FROM provas_realizacoes pr
             INNER JOIN provas_blocos_vinculo pbp ON pbp.prova_id = pr.prova_id AND pbp.bloco_id = :bloco_id
             INNER JOIN provas p ON p.id = pr.prova_id AND p.deleted_at IS NULL
             LEFT JOIN materias m ON p.materia_id = m.id
             INNER JOIN alunos a ON a.id = pr.aluno_id
             WHERE pr.status = 'cancelada'
             ORDER BY a.nome ASC, m.nome ASC, p.titulo ASC",
            ['bloco_id' => $blocoId]
        );
        // Histórico de validações de nota deste bloco
        $historicoValidacoes = $this->provaModel->getHistoricoValidacoesBloco((int) $blocoId);

        $flash = $this->getFlashMessage();
        $data = [
            'title' => 'Provas canceladas - EducaTudo',
            'user' => $user,
            'bloco' => $bloco,
            'canceladas' => $rows,
            'historico_validacoes' => $historicoValidacoes,
            'current_page' => 'provas_blocos',
            'flash_message' => $flash['message'] ?? null,
            'flash_type' => $flash['type'] ?? 'info',
            'csrf_token' => $this->generateCsrfToken(),
        ];
        $this->viewWithLayout('admin', 'admin/exams/blocks/canceladas', $data);
    }

    /**
     * Libera nova tentativa para todas as provas canceladas do bloco.
     */
    public function liberarTentativasBlocoAdmin($blocoId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        $blocoId = (int) $blocoId;
        $redirect = '/admin/provas/blocos/' . $blocoId . '/canceladas';

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Recarregue a página e tente novamente.', 'error');
            $this->redirect($redirect);
            return;
        }

        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->setFlashMessage('Bloco não encontrado', 'error');
            $this->redirect('/admin/provas');
            return;
        }

        try {
            $liberadas = $this->provaModel->liberarNovaTentativaBloco($blocoId);
        } catch (\Exception $e) {
            $this->setFlashMessage('Não foi possível liberar as tentativas. Tente novamente.', 'error');
            $this->redirect($redirect);
            return;
        }

        if ($liberadas > 0) {
            $msg = $liberadas === 1
                ? 'Nova tentativa liberada para 1 prova cancelada. O aluno poderá realizá-la novamente.'
                : 'Nova tentativa liberada para ' . $liberadas . ' provas canceladas. Os alunos poderão realizá-las novamente.';
            $this->setFlashMessage($msg, 'success');
        } else {
            $this->setFlashMessage('Não havia provas canceladas para liberar.', 'error');
        }
        $this->redirect($redirect);
    }
    
    /**
     * Página do resultado de um aluno no bloco: lista provas do bloco com link para resultado de cada prova
     */
    public function resultadoAlunoBloco($blocoId, $alunoId)
    {
        $user = $this->authManager->getUser();
        
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }
        
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->setFlashMessage('Bloco não encontrado', 'error');
            $this->redirect('/admin/provas');
            return;
        }
        
        $aluno = $this->db->fetch("SELECT id, nome, ra FROM alunos WHERE id = :id", ['id' => $alunoId]);
        if (!$aluno) {
            $this->setFlashMessage('Aluno não encontrado', 'error');
            $this->redirect('/admin/provas/blocos/' . $blocoId . '/resultados-novos');
            return;
        }
        
        $provas = $this->db->fetchAll(
            "SELECT p.id, p.titulo, p.materia_id, m.nome as materia_nome
             FROM provas_blocos_vinculo pbp
             INNER JOIN provas p ON pbp.prova_id = p.id
             LEFT JOIN materias m ON p.materia_id = m.id
             WHERE pbp.bloco_id = :bloco_id AND p.deleted_at IS NULL
             ORDER BY pbp.ordem ASC, m.nome ASC",
            ['bloco_id' => $blocoId]
        );
        
        $realizacoes = [];
        if (!empty($provas)) {
            $provaIds = array_column($provas, 'id');
            $placeholders = implode(',', array_fill(0, count($provaIds), '?'));
            $params = $provaIds;
            $params[] = $alunoId;
            $rows = $this->db->fetchAll(
                "SELECT prova_id, status, nota FROM provas_realizacoes WHERE prova_id IN ($placeholders) AND aluno_id = ?",
                $params
            );
            foreach ($rows as $r) {
                $realizacoes[$r['prova_id']] = $r;
            }
        }
        
        $flash = $this->getFlashMessage();
        $data = [
            'title' => 'Resultado do Aluno no Bloco - EducaTudo',
            'user' => $user,
            'bloco' => $bloco,
            'aluno' => $aluno,
            'provas' => $provas,
            'realizacoes' => $realizacoes,
            'csrf_token' => $this->generateCsrfToken(),
            'current_page' => 'provas_blocos',
            'flash_message' => $flash['message'] ?? null,
            'flash_type' => $flash['type'] ?? 'info'
        ];
        
        $this->viewWithLayout('admin', 'admin/exams/blocks/student-result', $data);
    }

    /**
     * Reabre o bloco para um aluno: reabre apenas a última matéria finalizada
     * (a que estava em andamento quando o tempo acabou), para o aluno continuar só o que faltava.
     * As demais matérias já finalizadas permanecem finalizadas.
     */
    public function reabrirBlocoAluno($blocoId, $alunoId)
    {
        $user = $this->authManager->getUser();

        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->setFlashMessage('Bloco não encontrado', 'error');
            $this->redirect('/admin/provas');
            return;
        }

        $aluno = $this->db->fetch("SELECT id FROM alunos WHERE id = :id", ['id' => $alunoId]);
        if (!$aluno) {
            $this->setFlashMessage('Aluno não encontrado', 'error');
            $this->redirect('/admin/provas/blocos/' . (int)$blocoId . '/resultados-novos');
            return;
        }

        // Apenas a realização finalizada mais recente (a matéria em que estava quando o tempo acabou)
        $realizacao = $this->db->fetch(
            "SELECT pr.id
             FROM provas_realizacoes pr
             INNER JOIN provas_blocos_vinculo pbp ON pbp.prova_id = pr.prova_id AND pbp.bloco_id = :bloco_id
             WHERE pr.aluno_id = :aluno_id AND pr.status = 'finalizado'
             ORDER BY pr.finalizado_em DESC
             LIMIT 1",
            ['bloco_id' => (int)$blocoId, 'aluno_id' => (int)$alunoId]
        );

        if ($realizacao) {
            $this->db->query(
                "UPDATE provas_realizacoes SET status = 'iniciado', finalizado_em = NULL, nota = NULL WHERE id = :id",
                ['id' => $realizacao['id']]
            );
            $this->db->query(
                "UPDATE provas_blocos SET gabarito_liberado = 0 WHERE id = :id AND deleted_at IS NULL",
                ['id' => (int)$blocoId]
            );
            $this->setFlashMessage('Prova reaberta. O aluno pode continuar apenas a matéria que estava em andamento.', 'success');
        } else {
            $this->setFlashMessage('Nenhuma realização finalizada encontrada para reabrir.', 'info');
        }

        $this->redirect('/admin/provas/blocos/' . (int)$blocoId . '/resultados-novos');
    }

    /**
     * Libera manualmente o gabarito/resultado do bloco para os alunos.
     */
    public function liberarGabaritoBloco($blocoId)
    {
        $user = $this->authManager->getUser();

        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        $blocoId = (int)$blocoId;
        $origem = (string)($_POST['origem'] ?? '');
        $redirect = $origem === 'gerenciar'
            ? '/admin/provas/blocos/' . $blocoId . '/gerenciar'
            : '/admin/provas/blocos/' . $blocoId . '/resultados-novos';

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Recarregue a página e tente novamente.', 'error');
            $this->redirect($redirect);
            return;
        }

        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->setFlashMessage('Bloco não encontrado', 'error');
            $this->redirect('/admin/provas');
            return;
        }

        if (!empty($bloco['gabarito_liberado'])) {
            $this->setFlashMessage('O gabarito deste bloco já foi liberado.', 'info');
            $this->redirect($redirect);
            return;
        }

        $this->db->query(
            "UPDATE provas_blocos
             SET gabarito_liberado = 1
             WHERE id = :id AND deleted_at IS NULL",
            ['id' => $blocoId]
        );

        $this->setFlashMessage('Gabarito liberado com sucesso para os alunos.', 'success');
        $this->redirect($redirect);
    }

    /**
     * Matriz de Desempenho do Bloco – tabela cruzada alunos x questões por matéria
     */
    public function relatorioAcertosBloco($blocoId)
    {
        $user = $this->authManager->getUser();

        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->setFlashMessage('Bloco não encontrado', 'error');
            $this->redirect('/admin/provas');
            return;
        }

        // Provas do bloco ordenadas
        $provas = $this->db->fetchAll(
            "SELECT p.id, p.titulo, p.materia_id, p.valor_total, m.nome as materia_nome, pbp.ordem
             FROM provas_blocos_vinculo pbp
             INNER JOIN provas p ON pbp.prova_id = p.id
             LEFT JOIN materias m ON p.materia_id = m.id
             WHERE pbp.bloco_id = :bloco_id AND p.deleted_at IS NULL
             ORDER BY pbp.ordem ASC, m.nome ASC",
            ['bloco_id' => $blocoId]
        );

        if (empty($provas)) {
            $data = [
                'title' => 'Matriz de Desempenho - EducaTudo',
                'user' => $user,
                'bloco' => $bloco,
                'materias' => [],
                'alunos' => [],
                'totalQuestoes' => 0,
                'current_page' => 'provas_blocos'
            ];
            $this->viewWithLayout('admin', 'admin/exams/blocks/relatorio-acertos', $data);
            return;
        }

        $provaIds = array_column($provas, 'id');
        $placeholders = implode(',', array_fill(0, count($provaIds), '?'));

        // Questões de cada prova (com alternativas)
        $materias = [];
        $todasQuestoes = [];
        $questoesAlternativas = [];
        $totalQuestoes = 0;

        foreach ($provas as $prova) {
            $questoes = $this->provaModel->getQuestoes($prova['id']);
            foreach ($questoes as &$q) {
                $q['alternativas'] = $this->provaModel->getAlternativas($q['id']);
                $questoesAlternativas[$q['id']] = $q;
                $todasQuestoes[] = $q['id'];
            }
            unset($q);
            $totalQuestoes += count($questoes);
            $materias[] = [
                'prova_id' => $prova['id'],
                'materia_nome' => $prova['materia_nome'] ?? $prova['titulo'],
                'valor_total' => $prova['valor_total'] ?? 0,
                'questoes' => $questoes
            ];
        }

        // Todos os alunos das turmas do bloco (cobre múltiplas fontes de vínculo)
        // 1) provas_blocos_turmas
        // 2) provas_turmas das provas vinculadas ao bloco
        // 3) provas.turma_id das provas vinculadas ao bloco
        $alunos = $this->db->fetchAll(
            "SELECT DISTINCT a.id, a.nome, a.ra, t.nome as turma_nome
             FROM alunos a
             INNER JOIN turmas t ON a.turma_id = t.id
             WHERE a.ativo = 1
             AND a.turma_id IN (
                SELECT turma_id FROM provas_blocos_turmas WHERE bloco_id = :bloco_id_1
                UNION
                SELECT pt.turma_id
                FROM provas_blocos_vinculo pbv
                INNER JOIN provas_turmas pt ON pt.prova_id = pbv.prova_id
                WHERE pbv.bloco_id = :bloco_id_2
                UNION
                SELECT p.turma_id
                FROM provas_blocos_vinculo pbv
                INNER JOIN provas p ON p.id = pbv.prova_id
                WHERE pbv.bloco_id = :bloco_id_3
                AND p.turma_id IS NOT NULL
             )
             ORDER BY a.nome ASC",
            [
                'bloco_id_1' => $blocoId,
                'bloco_id_2' => $blocoId,
                'bloco_id_3' => $blocoId
            ]
        );

        // Fallback 1: turma_id direto no bloco
        if (empty($alunos) && !empty($bloco['turma_id'])) {
            $alunos = $this->db->fetchAll(
                "SELECT a.id, a.nome, a.ra, t.nome as turma_nome
                 FROM alunos a
                 INNER JOIN turmas t ON a.turma_id = t.id
                 WHERE a.turma_id = :turma_id
                 AND a.ativo = 1
                 ORDER BY a.nome ASC",
                ['turma_id' => $bloco['turma_id']]
            );
        }

        // Fallback 2: alunos que realmente já fizeram prova do bloco
        if (empty($alunos)) {
            $alunos = $this->db->fetchAll(
                "SELECT DISTINCT a.id, a.nome, a.ra, t.nome as turma_nome
                 FROM provas_blocos_vinculo pbv
                 INNER JOIN provas_realizacoes pr ON pr.prova_id = pbv.prova_id
                 INNER JOIN alunos a ON a.id = pr.aluno_id
                 LEFT JOIN turmas t ON t.id = a.turma_id
                 WHERE pbv.bloco_id = :bloco_id
                 ORDER BY a.nome ASC",
                ['bloco_id' => $blocoId]
            );
        }

        // Realizações em batch
        $realizacoesRaw = $this->db->fetchAll(
            "SELECT pr.aluno_id, pr.prova_id, pr.status, pr.nota
             FROM provas_realizacoes pr
             WHERE pr.prova_id IN ($placeholders)",
            $provaIds
        );
        $realizacoesMap = [];
        foreach ($realizacoesRaw as $r) {
            $realizacoesMap[$r['aluno_id'] . '_' . $r['prova_id']] = $r;
        }

        // Respostas em batch
        $respostasRaw = $this->db->fetchAll(
            "SELECT r.aluno_id, r.questao_id, r.correta, r.alternativa_id, r.prova_id
             FROM provas_respostas r
             WHERE r.prova_id IN ($placeholders)",
            $provaIds
        );
        $respostasMap = [];
        foreach ($respostasRaw as $r) {
            $respostasMap[$r['aluno_id'] . '_' . $r['questao_id']] = $r;
        }

        // Estatísticas por questão (para linha de resumo)
        $estatsPorQuestao = [];
        foreach ($todasQuestoes as $qid) {
            $estatsPorQuestao[$qid] = ['acertos' => 0, 'total' => 0];
        }

        // Montar dados por aluno
        $alunosData = [];
        foreach ($alunos as $aluno) {
            $totalAcertos = 0;
            $notaTotal = 0;
            $fezAlgumaProva = false;
            $respostasAluno = [];

            foreach ($materias as $mat) {
                $provaId = $mat['prova_id'];
                $keyReal = $aluno['id'] . '_' . $provaId;
                $realizacao = $realizacoesMap[$keyReal] ?? null;

                if ($realizacao && $realizacao['status'] === 'finalizado') {
                    $fezAlgumaProva = true;
                    $notaTotal += floatval($realizacao['nota'] ?? 0);
                }

                foreach ($mat['questoes'] as $q) {
                    $keyResp = $aluno['id'] . '_' . $q['id'];
                    $resp = $respostasMap[$keyResp] ?? null;
                    if (!empty($q['invalidada'])) {
                        $respostasAluno[$q['id']] = [
                            'correta' => null,
                            'invalidada' => true,
                            'alternativa_id' => $resp['alternativa_id'] ?? null,
                        ];
                        continue;
                    }

                    if ($resp) {
                        $acertou = (int)$resp['correta'];
                        $respostasAluno[$q['id']] = [
                            'correta' => $acertou,
                            'alternativa_id' => $resp['alternativa_id']
                        ];
                        $totalAcertos += $acertou;
                        $estatsPorQuestao[$q['id']]['acertos'] += $acertou;
                        $estatsPorQuestao[$q['id']]['total'] += 1;
                    } else {
                        $respostasAluno[$q['id']] = null;
                    }
                }
            }

            $obs = '';
            if (!$fezAlgumaProva) {
                $obs = 'FALTA';
            }

            $alunosData[] = [
                'id' => $aluno['id'],
                'nome' => $aluno['nome'],
                'ra' => $aluno['ra'],
                'turma_nome' => $aluno['turma_nome'],
                'respostas' => $respostasAluno,
                'total_acertos' => $totalAcertos,
                'nota' => $notaTotal,
                'obs' => $obs,
                'fez_prova' => $fezAlgumaProva
            ];
        }

        $data = [
            'title' => 'Matriz de Desempenho - EducaTudo',
            'user' => $user,
            'bloco' => $bloco,
            'materias' => $materias,
            'alunos' => $alunosData,
            'totalQuestoes' => $totalQuestoes,
            'estatsPorQuestao' => $estatsPorQuestao,
            'questoesAlternativas' => $questoesAlternativas,
            'totalAlunosAtivos' => count($alunos),
            'current_page' => 'provas_blocos'
        ];

        $this->viewWithLayout('admin', 'admin/exams/blocks/relatorio-acertos', $data);
    }

    /**
     * Coordenação: lista notas lançadas por professor/matéria (evento em modo lançamento).
     */
    public function notasLancadasAdmin($blocoId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco || (($bloco['formato_evento'] ?? '') !== 'lancamento_nota')) {
            $this->setFlashMessage('Evento não encontrado ou não é lançamento de notas.', 'error');
            $this->redirect('/admin/provas');
            return;
        }
        $professorId = (int) ($_GET['professor_id'] ?? 0);
        $materiaId = (int) ($_GET['materia_id'] ?? 0);
        if ($professorId <= 0 || $materiaId <= 0) {
            $this->setFlashMessage('Professor e matéria são obrigatórios.', 'error');
            $this->redirect('/admin/provas/blocos/' . (int) $blocoId . '/gerenciar');
            return;
        }
        $ok = false;
        foreach ($bloco['professores'] ?? [] as $pe) {
            if ((int) ($pe['professor_id'] ?? 0) === $professorId && (int) ($pe['materia_id'] ?? 0) === $materiaId) {
                $ok = true;
                break;
            }
        }
        if (!$ok) {
            $this->setFlashMessage('Combinação professor/matéria inválida para este evento.', 'error');
            $this->redirect('/admin/provas/blocos/' . (int) $blocoId . '/gerenciar');
            return;
        }
        $filtros = $this->filtrosLancamentoNotasCoordenacao($_GET);
        $turmaIdFiltro = $filtros['turma_id'];
        $serieIdFiltro = $filtros['serie_id'];
        $ordenarFiltro = $filtros['ordenar'];
        $pagina = $filtros['pagina'];
        $porPagina = $filtros['por_pagina'];

        $notasModel = new ExamBlockManualGrade();
        $linhas = $notasModel->fetchNotasDetalheAdmin((int) $blocoId, $professorId, $materiaId);
        $linhas = $this->enriquecerLinhasNotasLancadas($linhas, (int) ($bloco['ano_letivo'] ?? 0));

        $turmasFiltro = [];
        $seriesFiltro = [];
        foreach ($linhas as $ln) {
            $tidOpt = (int) ($ln['turma_id'] ?? 0);
            if ($tidOpt > 0) {
                $turmasFiltro[$tidOpt] = (string) ($ln['turma_nome'] ?? ('Turma #' . $tidOpt));
            }
            $sidOpt = (int) ($ln['serie_id'] ?? 0);
            if ($sidOpt > 0) {
                $seriesFiltro[$sidOpt] = (string) ($ln['serie_nome'] ?? ('Série #' . $sidOpt));
            }
        }
        asort($turmasFiltro, SORT_NATURAL | SORT_FLAG_CASE);
        asort($seriesFiltro, SORT_NATURAL | SORT_FLAG_CASE);

        if ($turmaIdFiltro > 0 || $serieIdFiltro > 0) {
            $linhas = array_values(array_filter($linhas, static function (array $ln) use ($turmaIdFiltro, $serieIdFiltro): bool {
                if ($turmaIdFiltro > 0 && (int) ($ln['turma_id'] ?? 0) !== $turmaIdFiltro) {
                    return false;
                }
                if ($serieIdFiltro > 0 && (int) ($ln['serie_id'] ?? 0) !== $serieIdFiltro) {
                    return false;
                }
                return true;
            }));
        }

        $linhas = $this->ordenarLinhasLancamentoCoordenacao($linhas, $ordenarFiltro, true);
        $totalLinhas = count($linhas);
        $totalPaginas = max(1, (int) ceil($totalLinhas / max(1, $porPagina)));
        if ($pagina > $totalPaginas) {
            $pagina = $totalPaginas;
        }
        $linhasPagina = array_slice($linhas, ($pagina - 1) * $porPagina, $porPagina);

        $profNome = $this->db->fetch('SELECT nome FROM professores WHERE id = :id', ['id' => $professorId]);
        $matNome = $this->db->fetch('SELECT nome FROM materias WHERE id = :id', ['id' => $materiaId]);

        $this->viewWithLayout('admin', 'admin/exams/blocks/manage_lancamento_notas_ver', [
            'title' => 'Notas lançadas — ' . ($bloco['titulo'] ?? 'Evento'),
            'user' => $user,
            'bloco' => $bloco,
            'professor_id' => $professorId,
            'materia_id' => $materiaId,
            'professor_nome' => $profNome['nome'] ?? '',
            'materia_nome' => $matNome['nome'] ?? '',
            'linhas' => $linhasPagina,
            'linhas_export' => $linhas,
            'turmas_filtro' => $turmasFiltro,
            'series_filtro' => $seriesFiltro,
            'turma_id_filtro' => $turmaIdFiltro,
            'serie_id_filtro' => $serieIdFiltro,
            'ordenar_filtro' => $ordenarFiltro,
            'pagina' => $pagina,
            'por_pagina' => $porPagina,
            'total_linhas' => $totalLinhas,
            'total_paginas' => $totalPaginas,
            'current_page' => 'provas_blocos',
        ]);
    }

    /**
     * Coordenação: copia notas de outro evento interno para o evento bimestral atual.
     * A combinação professor/matéria deve existir nos dois eventos.
     */
    public function importarNotasInternas($blocoId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'], true)) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        $blocoId = (int) $blocoId;
        $retornarLancamento = !empty($_POST['retornar_lancamento']);
        $materiaIdFiltroRetorno = max(0, (int) ($_POST['materia_id_filtro'] ?? 0));
        $redirect = $retornarLancamento
            ? '/admin/provas/blocos/' . $blocoId . '/lancar-notas-coordenacao?materia_id=' . $materiaIdFiltroRetorno
            : '/admin/provas/blocos/' . $blocoId . '/gerenciar';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Recarregue a página e tente novamente.', 'error');
            $this->redirect($redirect);
            return;
        }

        $destino = $this->blocoModel->findById($blocoId);
        if (!$destino || (($destino['formato_evento'] ?? '') !== 'lancamento_nota')) {
            $this->setFlashMessage('O evento de destino não aceita lançamento de notas internas.', 'error');
            $this->redirect('/admin/provas');
            return;
        }

        $fonteId = (int) ($_POST['fonte_bloco_id'] ?? 0);
        $professorId = (int) ($_POST['fonte_professor_id'] ?? 0);
        $materiaId = (int) ($_POST['fonte_materia_id'] ?? 0);
        $sobrescrever = !empty($_POST['sobrescrever']);
        if ($fonteId <= 0 || $fonteId === $blocoId || $professorId <= 0 || $materiaId <= 0) {
            $this->setFlashMessage('Selecione um evento e um professor/matéria válidos.', 'error');
            $this->redirect($redirect);
            return;
        }

        $fonte = $this->blocoModel->findById($fonteId);
        if (!$fonte || (($fonte['formato_evento'] ?? '') !== 'lancamento_nota')) {
            $this->setFlashMessage('O evento de origem não está disponível para importação.', 'error');
            $this->redirect($redirect);
            return;
        }

        $origemValida = false;
        foreach ($fonte['professores'] ?? [] as $combo) {
            if ((int) ($combo['professor_id'] ?? 0) === $professorId
                && (int) ($combo['materia_id'] ?? 0) === $materiaId) {
                $origemValida = true;
                break;
            }
        }

        $comboDestino = null;
        foreach ($this->combosLancamentoNotaBloco($destino) as $combo) {
            if ((int) $combo['professor_id'] === $professorId && (int) $combo['materia_id'] === $materiaId) {
                $comboDestino = $combo;
                break;
            }
        }
        if (!$origemValida || $comboDestino === null) {
            $this->setFlashMessage('Professor e matéria precisam estar vinculados tanto ao evento de origem quanto ao de destino.', 'error');
            $this->redirect($redirect);
            return;
        }

        $notasModel = new ExamBlockManualGrade();
        $notasOrigem = $notasModel->fetchNotasParaImportacao($fonteId, $professorId, $materiaId);
        if (empty($notasOrigem)) {
            $this->setFlashMessage('Não há notas preenchidas nessa origem.', 'warning');
            $this->redirect($redirect);
            return;
        }

        // O turma_id do destino pode ser diferente do registrado na origem; o aluno é a chave de encontro.
        $alunosDestino = $this->alunosAtivosPorTurmas($comboDestino['turma_ids'], 0, (int) $blocoId, $materiaId);
        $turmaDestinoPorAluno = [];
        foreach ($alunosDestino as $aluno) {
            $aid = (int) ($aluno['id'] ?? 0);
            $tid = (int) ($aluno['turma_id'] ?? 0);
            if ($aid > 0 && $tid > 0 && !isset($turmaDestinoPorAluno[$aid])) {
                $turmaDestinoPorAluno[$aid] = $tid;
            }
        }

        $existentes = $notasModel->fetchMap($blocoId, $professorId, $materiaId);
        $linhas = [];
        $ignoradasForaTurma = 0;
        $preservadas = 0;
        foreach ($notasOrigem as $notaOrigem) {
            $aid = (int) ($notaOrigem['aluno_id'] ?? 0);
            if ($aid <= 0 || !isset($turmaDestinoPorAluno[$aid])) {
                $ignoradasForaTurma++;
                continue;
            }
            $tid = $turmaDestinoPorAluno[$aid];
            $existente = $existentes[$tid . '_' . $aid]['nota'] ?? null;
            if (!$sobrescrever && $existente !== null && $existente !== '') {
                $preservadas++;
                continue;
            }
            $linhas[] = [
                'turma_id' => $tid,
                'aluno_id' => $aid,
                'nota' => (float) $notaOrigem['nota'],
                'observacao' => (string) ($notaOrigem['observacao'] ?? ''),
            ];
        }

        if (!empty($linhas)) {
            $this->db->beginTransaction();
            try {
                $notasModel->upsertLinhas($blocoId, $professorId, $materiaId, $linhas);
                $this->db->commit();
            } catch (\Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollback();
                }
                error_log('importarNotasInternas: ' . $e->getMessage());
                $this->setFlashMessage(
                    str_contains($e->getMessage(), 'homologado') ? $e->getMessage() : 'Não foi possível importar as notas. Nenhuma alteração foi concluída.',
                    'error'
                );
                $this->redirect($redirect);
                return;
            }
        }

        $partes = [count($linhas) . ' nota(s) importada(s)'];
        if ($preservadas > 0) {
            $partes[] = $preservadas . ' nota(s) existente(s) preservada(s)';
        }
        if ($ignoradasForaTurma > 0) {
            $partes[] = $ignoradasForaTurma . ' aluno(s) fora das turmas do destino ignorado(s)';
        }
        $this->setFlashMessage(implode('; ', $partes) . '.', empty($linhas) ? 'warning' : 'success');
        $this->redirect($redirect);
    }

    /**
     * Planilha modelo: código do aluno, disciplina e nota em branco.
     */
    public function modeloNotasPlanilha($blocoId): void
    {
        $blocoId = (int) $blocoId;
        $bloco = $this->exigirEventoLancamentoCoordenacao($blocoId);
        if ($bloco === null) {
            return;
        }

        $notaUnica = !empty($bloco['nota_unica_todas_materias']);
        $materiaIdContexto = $this->materiaIdDoContexto($_GET);
        $elegiveis = $this->alunosPorComboLancamento($bloco, $materiaIdContexto);
        $vistos = [];
        $linhas = [];
        foreach ($elegiveis as $row) {
            $codigo = trim((string) ($row['codigo_aluno'] ?? ''));
            if ($codigo === '') {
                $codigo = trim((string) ($row['ra'] ?? ''));
            }
            $disciplina = $notaUnica ? '' : (string) ($row['materia_nome'] ?? '');
            $chave = $codigo . '|' . $disciplina . '|' . (int) ($row['aluno_id'] ?? 0) . '|' . (int) ($row['turma_id'] ?? 0);
            if (isset($vistos[$chave])) {
                continue;
            }
            $vistos[$chave] = true;
            $linhas[] = [
                $codigo,
                $disciplina,
                '',
                (string) ($row['aluno_nome'] ?? ''),
                (string) ($row['turma_nome'] ?? ''),
            ];
        }
        usort($linhas, static function (array $a, array $b): int {
            $cmp = strnatcasecmp((string) $a[1], (string) $b[1]);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strnatcasecmp((string) $a[4], (string) $b[4]);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strnatcasecmp((string) $a[3], (string) $b[3]);
        });

        $csv = static function (string $valor): string {
            return '"' . str_replace('"', '""', $valor) . '"';
        };
        $saida = [implode(';', array_map($csv, ['codigo', 'disciplina', 'nota', 'nome', 'turma']))];
        foreach ($linhas as $linha) {
            $saida[] = implode(';', array_map($csv, $linha));
        }

        $titulo = preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) ($bloco['titulo'] ?? 'notas'));
        $titulo = trim((string) $titulo, '-');
        if ($titulo === '') {
            $titulo = 'notas';
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="modelo-notas-' . $titulo . '.csv"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo "\xEF\xBB\xBF" . implode("\n", $saida);
        exit;
    }

    /**
     * @param array<string,mixed> $origem
     */
    private function materiaIdDoContexto(array $origem): int
    {
        foreach ([
            'materia_id',
            'materia_id_filtro',
            'fonte_materia_id',
            'destino_materia_id',
            'materia_destino_id',
            'target_materia_id',
        ] as $chave) {
            $materiaId = (int) ($origem[$chave] ?? 0);
            if ($materiaId > 0) {
                return $materiaId;
            }
        }

        return 0;
    }

    /**
     * Importa notas a partir de CSV, Excel ou Word (código ou nome, disciplina, nota).
     */
    public function importarNotasPlanilha($blocoId): void
    {
        $blocoId = (int) $blocoId;
        $bloco = $this->exigirEventoLancamentoCoordenacao($blocoId);
        if ($bloco === null) {
            return;
        }
        $filtros = $this->filtrosLancamentoNotasCoordenacao($_POST);
        // Após importar, mostra todas as turmas/séries — o filtro antigo escondia quem entrou de outro arquivo.
        $urlVolta = $this->urlLancamentoNotasCoordenacao($blocoId, [
            'materia_id' => (int) ($filtros['materia_id'] ?? 0),
            'professor_id' => (int) ($filtros['professor_id'] ?? 0),
            'turma_id' => 0,
            'serie_id' => 0,
            'aluno' => (string) ($filtros['aluno'] ?? ''),
            'ordenar' => (string) ($filtros['ordenar'] ?? 'nome'),
            'por_pagina' => (int) ($filtros['por_pagina'] ?? 40),
        ]);
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Recarregue a página.', 'error');
            $this->redirect($urlVolta);
            return;
        }

        $servico = new ImportacaoNotasPlanilha();
        try {
            $linhasArquivo = $servico->lerArquivos(is_array($_FILES['planilha'] ?? null) ? $_FILES['planilha'] : []);
        } catch (\RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($urlVolta);
            return;
        }

        $notaUnica = !empty($bloco['nota_unica_todas_materias']);
        $materiaFiltroImport = (int) ($filtros['materia_id'] ?? 0);
        $professorFiltroImport = (int) ($filtros['professor_id'] ?? 0);
        // Word costuma vir só com nome/nota: usa a disciplina já filtrada na tela.
        $elegiveisImport = $this->alunosPorComboLancamento($bloco, $materiaFiltroImport);
        $professoresNaDisciplina = [];
        foreach ($elegiveisImport as $rowProfDisc) {
            $pidDisc = (int) ($rowProfDisc['professor_id'] ?? 0);
            if ($pidDisc > 0) {
                $professoresNaDisciplina[$pidDisc] = true;
            }
        }
        // Com 2+ professores, a mesma nota não pode ir para todos (ex.: Ana Paula 3,0 e Paulo 2,0).
        if (!$notaUnica && count($professoresNaDisciplina) > 1 && $professorFiltroImport <= 0) {
            $this->setFlashMessage(
                'Esta disciplina tem mais de um professor. Selecione o professor na tela (bolinhas ou Filtros) e importe o Word dele. Sem isso a nota entraria igual para todos.',
                'error'
            );
            $this->redirect($urlVolta);
            return;
        }
        if ($professorFiltroImport > 0) {
            $elegiveisImport = array_values(array_filter(
                $elegiveisImport,
                static function (array $row) use ($professorFiltroImport): bool {
                    return (int) ($row['professor_id'] ?? 0) === $professorFiltroImport;
                }
            ));
        }
        if (!$notaUnica && $materiaFiltroImport > 0) {
            if ($elegiveisImport === []) {
                $this->setFlashMessage(
                    'A disciplina selecionada não tem alunos elegíveis neste evento. Confira o filtro e tente de novo.',
                    'error'
                );
                $this->redirect($urlVolta);
                return;
            }
            $nomeMateriaFiltro = '';
            foreach ($elegiveisImport as $rowEleg) {
                if ((int) ($rowEleg['materia_id'] ?? 0) !== $materiaFiltroImport) {
                    continue;
                }
                $nomeMateriaFiltro = trim((string) ($rowEleg['materia_nome'] ?? ''));
                if ($nomeMateriaFiltro !== '') {
                    break;
                }
            }
            if ($nomeMateriaFiltro === '') {
                $this->setFlashMessage(
                    'Não foi possível identificar a disciplina filtrada neste evento. Selecione a disciplina na tela e importe de novo.',
                    'error'
                );
                $this->redirect($urlVolta);
                return;
            }
            foreach ($linhasArquivo as &$linhaArq) {
                if (!is_array($linhaArq)) {
                    continue;
                }
                if (trim((string) ($linhaArq['disciplina'] ?? '')) === '') {
                    $linhaArq['disciplina'] = $nomeMateriaFiltro;
                }
            }
            unset($linhaArq);
        } elseif (!$notaUnica && $materiaFiltroImport <= 0) {
            $faltaDisc = false;
            foreach ($linhasArquivo as $linhaCheck) {
                if (!is_array($linhaCheck)) {
                    continue;
                }
                if (trim((string) ($linhaCheck['codigo'] ?? '')) === ''
                    && trim((string) ($linhaCheck['nome'] ?? '')) === ''
                ) {
                    continue;
                }
                if (trim((string) ($linhaCheck['disciplina'] ?? '')) === '') {
                    $faltaDisc = true;
                    break;
                }
            }
            if ($faltaDisc) {
                $this->setFlashMessage(
                    'No Word/planilha sem coluna de disciplina, selecione a disciplina na tela de lançamento antes de importar. Ou inclua a coluna disciplina no arquivo.',
                    'error'
                );
                $this->redirect($urlVolta);
                return;
            }
        }
        $cruzamento = $servico->cruzar(
            $linhasArquivo,
            $elegiveisImport,
            $notaUnica,
            $this->escalaMaximaDoBloco($bloco)
        );
        $resultado = $this->aplicarCruzamentoImportacaoNotas(
            $blocoId,
            $bloco,
            $cruzamento,
            !empty($_POST['substituir']),
            $urlVolta,
            'planilha'
        );
        if ($resultado === null) {
            return;
        }

        $this->setFlashMessage(
            $this->montarMensagemImportacaoNotas($resultado, $cruzamento, 'planilha', count(ImportacaoNotasPlanilha::separarUploads(is_array($_FILES['planilha'] ?? null) ? $_FILES['planilha'] : []))),
            $this->tipoFlashImportacaoNotas($resultado, $cruzamento)
        );
        $this->redirect($urlVolta);
    }

    /**
     * Importa planilha ENAC (Colag): TOTAL → nota pela tabela de descarte 30% e lança no evento.
     * Entrada HTTP fica no módulo enac-colag; a lógica de elegíveis/upsert permanece aqui.
     */
    public function importarEnacColag($blocoId): void
    {
        $blocoId = (int) $blocoId;
        if (!\App\Core\FeatureGate::isModuleEnabled('enac_colag')) {
            $this->setFlashMessage('O módulo ENAC Colag não está habilitado nesta escola.', 'error');
            $this->redirect('/admin/provas');
            return;
        }
        $bloco = $this->exigirEventoLancamentoCoordenacao($blocoId);
        if ($bloco === null) {
            return;
        }
        $filtros = $this->filtrosLancamentoNotasCoordenacao($_POST);
        // Após importar, abre sem filtro de série/turma — senão parece que a outra série “não entrou”.
        $urlVolta = $this->urlLancamentoNotasCoordenacao($blocoId, [
            'materia_id' => (int) ($filtros['materia_id'] ?? 0),
            'professor_id' => (int) ($filtros['professor_id'] ?? 0),
            'turma_id' => 0,
            'serie_id' => 0,
            'aluno' => (string) ($filtros['aluno'] ?? ''),
            'ordenar' => (string) ($filtros['ordenar'] ?? 'nome'),
            'por_pagina' => (int) ($filtros['por_pagina'] ?? 40),
        ]);
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Recarregue a página.', 'error');
            $this->redirect($urlVolta);
            return;
        }

        $servico = new ImportacaoEnacPlanilhaService();
        try {
            $lido = $servico->lerArquivos(is_array($_FILES['planilha'] ?? null) ? $_FILES['planilha'] : []);
        } catch (\RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect($urlVolta);
            return;
        }

        $notaUnica = !empty($bloco['nota_unica_todas_materias']);
        $materiaFiltro = 0;
        $professorFiltroEnac = (int) ($filtros['professor_id'] ?? 0);
        if (!$notaUnica) {
            $materiaFiltro = (int) ($filtros['materia_id'] ?? 0);
            if ($materiaFiltro <= 0) {
                $this->setFlashMessage(
                    'Selecione a disciplina na tela de lançamento antes de importar o ENAC.',
                    'error'
                );
                $this->redirect($urlVolta);
                return;
            }
        }
        if (($lido['linhas'] ?? []) === []) {
            $errosLidos = is_array($lido['erros'] ?? null) ? $lido['erros'] : [];
            $this->setFlashMessage(
                'Nenhuma pontuação ENAC válida para lançar.'
                . ($errosLidos !== [] ? ' ' . implode(' ', array_slice($errosLidos, 0, 5)) : ''),
                'warning'
            );
            $this->redirect($urlVolta);
            return;
        }

        $elegiveisEnac = $this->alunosPorComboLancamento($bloco, $materiaFiltro);
        $profsEnac = [];
        foreach ($elegiveisEnac as $rowEnac) {
            $pidEnac = (int) ($rowEnac['professor_id'] ?? 0);
            if ($pidEnac > 0) {
                $profsEnac[$pidEnac] = true;
            }
        }
        if (!$notaUnica && count($profsEnac) > 1 && $professorFiltroEnac <= 0) {
            $this->setFlashMessage(
                'Esta disciplina tem mais de um professor. Selecione o professor na tela antes de importar o ENAC.',
                'error'
            );
            $this->redirect($urlVolta);
            return;
        }
        if ($professorFiltroEnac > 0) {
            $elegiveisEnac = array_values(array_filter(
                $elegiveisEnac,
                static function (array $row) use ($professorFiltroEnac): bool {
                    return (int) ($row['professor_id'] ?? 0) === $professorFiltroEnac;
                }
            ));
        }
        $cruzamento = $servico->cruzar(
            $lido['linhas'],
            $elegiveisEnac,
            $notaUnica,
            $this->escalaMaximaDoBloco($bloco)
        );
        $cruzamento['erros'] = array_merge(
            is_array($lido['erros'] ?? null) ? $lido['erros'] : [],
            $cruzamento['erros']
        );
        $cruzamento['ignoradas'] = (int) ($cruzamento['ignoradas'] ?? 0) + (int) ($lido['ignoradas'] ?? 0);
        $resultado = $this->aplicarCruzamentoImportacaoNotas(
            $blocoId,
            $bloco,
            $cruzamento,
            !empty($_POST['substituir']),
            $urlVolta,
            'ENAC'
        );
        if ($resultado === null) {
            return;
        }

        $mensagem = $this->montarMensagemImportacaoNotas(
            $resultado,
            $cruzamento,
            'ENAC',
            (int) ($lido['arquivos'] ?? 0)
        );
        if ((int) ($lido['abaixo_de_20'] ?? 0) > 0) {
            $mensagem .= ' ' . (int) $lido['abaixo_de_20'] . ' nota(s) com total abaixo de 20 (lançadas como 4,0).';
        }
        $this->setFlashMessage($mensagem, $this->tipoFlashImportacaoNotas($resultado, $cruzamento));
        $this->redirect($urlVolta);
    }

    private function baixarHistoricoNotasExcel(int $blocoId): void
    {
        $linhas = [];
        foreach ((new ExamBlockManualGrade())->fetchLogPorBloco($blocoId, null) as $registro) {
            $linhas[] = [
                $registro['id'], $registro['criado_em'], $registro['aluno_nome'], $registro['turma_nome'],
                $registro['materia_nome'], $registro['professor_nome'], $registro['alterado_por_nome'],
                $registro['nota_anterior'], $registro['nota_nova'],
                $registro['observacao_anterior'], $registro['observacao_nova'],
            ];
        }
        $arquivo = (new \App\Painel\Admin\Services\RelatorioCompletoArquivo())->excel(['abas' => [[
            'nome' => 'Histórico',
            'colunas' => ['ID da alteração', 'Data e hora', 'Aluno', 'Turma', 'Matéria', 'Professor', 'Alterado por',
                'Nota anterior', 'Nota nova', 'Observação anterior', 'Observação nova'],
            'linhas' => $linhas,
        ]]]);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="historico-notas-evento-' . $blocoId . '.xlsx"');
        header('Cache-Control: private, no-store');
        echo $arquivo;
    }

    /**
     * Coordenação: formulário para lançar notas diretamente no evento (matéria específica ou todas).
     */
    public function lancarNotasCoordenacao($blocoId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        $blocoId = (int) $blocoId;
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco || (($bloco['formato_evento'] ?? '') !== 'lancamento_nota')) {
            $this->setFlashMessage('Evento não encontrado ou não está em lançamento de notas.', 'error');
            $this->redirect('/admin/provas');
            return;
        }

        if (($bloco['configuracao_nota'] ?? '') !== 'coordenacao_calcula') {
            $this->setFlashMessage('Este evento está configurado para lançamento pelo professor.', 'error');
            $this->redirect('/admin/provas/blocos/' . $blocoId . '/gerenciar');
            return;
        }

        if (($_GET['exportar'] ?? '') === 'historico_excel') {
            $this->baixarHistoricoNotasExcel($blocoId);
            return;
        }

        $notaUnicaTodasMaterias = !empty($bloco['nota_unica_todas_materias']);
        $filtros = $this->filtrosLancamentoNotasCoordenacao($_GET);
        $materiaIdFiltro = $notaUnicaTodasMaterias ? 0 : $filtros['materia_id'];
        $professorIdFiltro = $notaUnicaTodasMaterias ? 0 : (int) ($filtros['professor_id'] ?? 0);
        $turmaIdFiltro = $filtros['turma_id'];
        $serieIdFiltro = $filtros['serie_id'];
        $alunoFiltro = (string) ($filtros['aluno'] ?? '');
        $ordenarFiltro = $filtros['ordenar'];
        $pagina = $filtros['pagina'];
        $porPagina = $filtros['por_pagina'];
        $materiasFiltro = $this->materiasDoBlocoLancamento($bloco);
        $combosFiltro = $notaUnicaTodasMaterias ? [] : $this->combosLancamentoNotaBloco($bloco);
        usort($combosFiltro, static function (array $a, array $b): int {
            $cmp = strcasecmp((string) ($a['materia_nome'] ?? ''), (string) ($b['materia_nome'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcasecmp((string) ($a['professor_nome'] ?? ''), (string) ($b['professor_nome'] ?? ''));
        });
        if (!$notaUnicaTodasMaterias && $combosFiltro !== []) {
            $comboAtivo = null;
            foreach ($combosFiltro as $comboCand) {
                if ((int) ($comboCand['materia_id'] ?? 0) === $materiaIdFiltro
                    && (int) ($comboCand['professor_id'] ?? 0) === $professorIdFiltro) {
                    $comboAtivo = $comboCand;
                    break;
                }
            }
            // Sem professor+matéria na URL: volta à lista do gerenciar (igual “Provas por professor e matéria”).
            if ($comboAtivo === null) {
                $this->redirect('/admin/provas/blocos/' . $blocoId . '/gerenciar');
                return;
            }
            $materiaIdFiltro = (int) ($comboAtivo['materia_id'] ?? 0);
            $professorIdFiltro = (int) ($comboAtivo['professor_id'] ?? 0);
        } elseif (!$notaUnicaTodasMaterias && $materiasFiltro !== []) {
            if ($materiaIdFiltro <= 0 || !isset($materiasFiltro[$materiaIdFiltro])) {
                $this->redirect('/admin/provas/blocos/' . $blocoId . '/gerenciar');
                return;
            }
        }
        $anoLetivoEvento = (int) ($bloco['ano_letivo'] ?? 0);
        $combos = $this->combosLancamentoNotaBloco($bloco, $materiaIdFiltro);
        $professoresFiltro = [];
        foreach ($combosFiltro !== [] ? $combosFiltro : $combos as $comboProf) {
            $pidLista = (int) ($comboProf['professor_id'] ?? 0);
            if ($pidLista <= 0 && trim((string) ($comboProf['professor_nome'] ?? '')) === '') {
                continue;
            }
            $chaveProf = $pidLista > 0 ? $pidLista : 0;
            $nomeLista = trim((string) ($comboProf['professor_nome'] ?? ''));
            $professoresFiltro[$chaveProf] = $nomeLista !== '' ? $nomeLista : ('Professor #' . $chaveProf);
        }
        asort($professoresFiltro, SORT_NATURAL | SORT_FLAG_CASE);
        if ($professorIdFiltro > 0 || ($combosFiltro !== [] && $professorIdFiltro === 0)) {
            $combos = array_values(array_filter($combos, static function (array $combo) use ($professorIdFiltro): bool {
                return (int) ($combo['professor_id'] ?? 0) === $professorIdFiltro;
            }));
        }
        $professorNomeFiltro = '';
        foreach ($combosFiltro as $comboNome) {
            if ((int) ($comboNome['materia_id'] ?? 0) === $materiaIdFiltro
                && (int) ($comboNome['professor_id'] ?? 0) === $professorIdFiltro) {
                $professorNomeFiltro = trim((string) ($comboNome['professor_nome'] ?? ''));
                break;
            }
        }
        if ($professorNomeFiltro === '' && isset($professoresFiltro[$professorIdFiltro])) {
            $professorNomeFiltro = (string) $professoresFiltro[$professorIdFiltro];
        }
        $notasModel = new ExamBlockManualGrade();
        $existentes = $notasModel->fetchTodasNotasBlocoAdmin($blocoId);
        $indexNotas = $this->indexarNotasLancadasBloco($existentes, $this->combosLancamentoNotaBloco($bloco));

        $linhas = [];
        foreach ($combos as $combo) {
            $alunos = $this->alunosAtivosPorTurmas($combo['turma_ids'], $anoLetivoEvento, $blocoId, (int) ($combo['materia_id'] ?? 0));
            foreach ($alunos as $al) {
                $tid = (int) ($al['turma_id'] ?? 0);
                $aid = (int) ($al['id'] ?? 0);
                if ($tid <= 0 || $aid <= 0) {
                    continue;
                }
                $ant = $this->buscarNotaLancadaIndex(
                    $indexNotas,
                    (int) $combo['professor_id'],
                    (int) $combo['materia_id'],
                    $tid,
                    $aid,
                    false
                ) ?? ['nota' => null, 'observacao' => ''];
                $linhas[] = [
                    'professor_id' => $combo['professor_id'],
                    'professor_nome' => $combo['professor_nome'],
                    'materia_id' => $combo['materia_id'],
                    'materia_nome' => $combo['materia_nome'],
                    'turma_id' => $tid,
                    'turma_nome' => (string) ($al['turma_nome'] ?? ''),
                    'serie_id' => (int) ($al['serie_id'] ?? 0),
                    'serie_nome' => (string) ($al['serie_nome'] ?? ''),
                    'numero_chamada' => (int) ($al['numero_chamada'] ?? 0),
                    'sexo' => (string) ($al['sexo'] ?? ''),
                    'aluno_id' => $aid,
                    'aluno_nome' => (string) ($al['nome'] ?? ''),
                    'codigo_aluno' => trim((string) ($al['codigo_aluno'] ?? '')),
                    'ra' => trim((string) ($al['ra'] ?? '')),
                    'transferido' => !empty($al['transferido']) ? 1 : 0,
                    'rotulo_saida' => (string) ($al['rotulo_saida'] ?? ''),
                    'nota' => $ant['nota'] ?? null,
                    'observacao' => (string) ($ant['observacao'] ?? ''),
                ];
            }
        }

        if ($notaUnicaTodasMaterias) {
            $linhasUnicas = [];
            foreach ($linhas as $ln) {
                $tid = (int) ($ln['turma_id'] ?? 0);
                $aid = (int) ($ln['aluno_id'] ?? 0);
                if ($tid <= 0 || $aid <= 0) {
                    continue;
                }
                $key = $tid . '_' . $aid;
                if (!isset($linhasUnicas[$key])) {
                    $linhasUnicas[$key] = $ln;
                    continue;
                }
                if (($linhasUnicas[$key]['nota'] === null || $linhasUnicas[$key]['nota'] === '')
                    && ($ln['nota'] !== null && $ln['nota'] !== '')) {
                    $linhasUnicas[$key]['nota'] = $ln['nota'];
                }
                if (trim((string) ($linhasUnicas[$key]['observacao'] ?? '')) === ''
                    && trim((string) ($ln['observacao'] ?? '')) !== '') {
                    $linhasUnicas[$key]['observacao'] = (string) $ln['observacao'];
                }
            }
            $linhas = array_values($linhasUnicas);
        }

        $turmasFiltro = [];
        $seriesFiltro = [];
        foreach ($linhas as $ln) {
            $tidOpt = (int) ($ln['turma_id'] ?? 0);
            if ($tidOpt > 0) {
                $turmasFiltro[$tidOpt] = (string) ($ln['turma_nome'] ?? ('Turma #' . $tidOpt));
            }
            $sidOpt = (int) ($ln['serie_id'] ?? 0);
            if ($sidOpt > 0) {
                $seriesFiltro[$sidOpt] = (string) ($ln['serie_nome'] ?? ('Série #' . $sidOpt));
            }
        }
        asort($turmasFiltro, SORT_NATURAL | SORT_FLAG_CASE);
        asort($seriesFiltro, SORT_NATURAL | SORT_FLAG_CASE);

        if ($turmaIdFiltro > 0 || $serieIdFiltro > 0) {
            $linhas = array_values(array_filter($linhas, static function (array $ln) use ($turmaIdFiltro, $serieIdFiltro): bool {
                if ($turmaIdFiltro > 0 && (int) ($ln['turma_id'] ?? 0) !== $turmaIdFiltro) {
                    return false;
                }
                if ($serieIdFiltro > 0 && (int) ($ln['serie_id'] ?? 0) !== $serieIdFiltro) {
                    return false;
                }
                return true;
            }));
        }

        if ($alunoFiltro !== '') {
            $termoAluno = mb_strtolower(AlunoLancamentoNotaHelper::normalizarNome($alunoFiltro), 'UTF-8');
            $termoAlunoCompacto = preg_replace('/\s+/', '', $termoAluno) ?? $termoAluno;
            $linhas = array_values(array_filter($linhas, static function (array $ln) use ($termoAluno, $termoAlunoCompacto): bool {
                $nome = mb_strtolower(AlunoLancamentoNotaHelper::normalizarNome((string) ($ln['aluno_nome'] ?? '')), 'UTF-8');
                $codigo = mb_strtolower(trim((string) ($ln['codigo_aluno'] ?? '')), 'UTF-8');
                $ra = mb_strtolower(trim((string) ($ln['ra'] ?? '')), 'UTF-8');
                $codigoCompacto = preg_replace('/\s+/', '', $codigo) ?? $codigo;
                $raCompacto = preg_replace('/\s+/', '', $ra) ?? $ra;
                if ($termoAluno !== '' && mb_strpos($nome, $termoAluno) !== false) {
                    return true;
                }
                if ($termoAlunoCompacto !== '' && (
                    mb_strpos($codigoCompacto, $termoAlunoCompacto) !== false
                    || mb_strpos($raCompacto, $termoAlunoCompacto) !== false
                )) {
                    return true;
                }
                return false;
            }));
        }

        $linhas = $this->ordenarLinhasLancamentoCoordenacao($linhas, $ordenarFiltro, $notaUnicaTodasMaterias);

        $totalLinhas = count($linhas);
        $totalPaginas = max(1, (int) ceil($totalLinhas / $porPagina));
        if ($pagina > $totalPaginas) {
            $pagina = $totalPaginas;
        }
        $offset = ($pagina - 1) * $porPagina;
        $linhasPagina = array_slice($linhas, $offset, $porPagina);

        $edicaoDesbloqueada = $this->sessaoDesbloqueioLancamentoValida($blocoId);
        $escalaMax = $this->escalaMaximaDoBloco($bloco);

        $materiaNomeFiltro = '';
        if ($materiaIdFiltro > 0) {
            $materiaNomeFiltro = (string) ($materiasFiltro[$materiaIdFiltro] ?? '');
            if ($materiaNomeFiltro === '') {
                foreach ($combosFiltro as $comboNomeMat) {
                    if ((int) ($comboNomeMat['materia_id'] ?? 0) === $materiaIdFiltro) {
                        $materiaNomeFiltro = trim((string) ($comboNomeMat['materia_nome'] ?? ''));
                        break;
                    }
                }
            }
        }

        $this->viewWithLayout('admin', 'admin/exams/blocks/lancar_notas_coordenacao', [
            'title' => 'Lançamento de notas — ' . ($bloco['titulo'] ?? 'Evento'),
            'user' => $user,
            'bloco' => $bloco,
            'bloqueios_turma' => $notasModel->bloqueiosPorTurma((int) $blocoId, $linhasPagina),
            'linhas' => $linhasPagina,
            'materias_filtro' => $materiasFiltro,
            'combos_filtro' => $combosFiltro,
            'professores_filtro' => $professoresFiltro,
            'turmas_filtro' => $turmasFiltro,
            'series_filtro' => $seriesFiltro,
            'materia_id_filtro' => $materiaIdFiltro,
            'materia_nome_filtro' => $materiaNomeFiltro,
            'professor_id_filtro' => $professorIdFiltro,
            'professor_nome_filtro' => $professorNomeFiltro,
            'turma_id_filtro' => $turmaIdFiltro,
            'serie_id_filtro' => $serieIdFiltro,
            'aluno_filtro' => $alunoFiltro,
            'ordenar_filtro' => $ordenarFiltro,
            'pagina' => $pagina,
            'por_pagina' => $porPagina,
            'total_linhas' => $totalLinhas,
            'total_paginas' => $totalPaginas,
            'edicao_desbloqueada' => $edicaoDesbloqueada,
            'mostrar_professor' => false,
            'enac_colag_habilitado' => \App\Core\FeatureGate::isModuleEnabled('enac_colag'),
            'escala_max' => $escalaMax,
            'csrf_token' => $this->generateCsrfToken(),
            'flash' => $this->getFlashMessage(),
            'current_page' => 'provas_blocos',
        ]);
    }

    /**
     * Log paginado de alterações de notas do evento (scroll progressivo no offcanvas).
     */
    public function lancarNotasCoordenacaoLog($blocoId): void
    {
        $user = $this->authManager->getUser();
        if (!in_array((string) ($user['tipo'] ?? ''), ['admin', 'admin_escola'], true)) {
            $this->json(['ok' => false, 'erro' => 'Não autorizado'], 403);
            return;
        }

        $blocoId = (int) $blocoId;
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco || (($bloco['formato_evento'] ?? '') !== 'lancamento_nota')) {
            $this->json(['ok' => false, 'erro' => 'Evento inválido'], 404);
            return;
        }
        if (($bloco['configuracao_nota'] ?? '') !== 'coordenacao_calcula') {
            $this->json(['ok' => false, 'erro' => 'Evento não disponível para este log.'], 422);
            return;
        }

        $pagina = max(1, (int) ($_GET['pagina'] ?? 1));
        $porPagina = 40;
        $offset = ($pagina - 1) * $porPagina;
        $notasModel = new ExamBlockManualGrade();
        $brutos = $notasModel->fetchLogPorBloco($blocoId, $porPagina + 1, $offset);
        $temMais = count($brutos) > $porPagina;
        if ($temMais) {
            array_pop($brutos);
        }

        $itens = [];
        foreach ($brutos as $h) {
            $na = $h['nota_anterior'] ?? null;
            $nn = $h['nota_nova'] ?? null;
            $itens[] = [
                'id' => (int) ($h['id'] ?? 0),
                'quando' => !empty($h['criado_em']) ? date('d/m/Y H:i', strtotime((string) $h['criado_em'])) : '—',
                'aluno' => (string) ($h['aluno_nome'] ?? ''),
                'materia' => (string) ($h['materia_nome'] ?? ''),
                'turma' => (string) ($h['turma_nome'] ?? ''),
                'nota_anterior' => ($na === null || $na === '') ? '—' : number_format((float) $na, 2, ',', '.'),
                'nota_nova' => ($nn === null || $nn === '') ? '—' : number_format((float) $nn, 2, ',', '.'),
                'por' => (string) ($h['alterado_por_nome'] ?? 'Sistema'),
            ];
        }

        $this->json([
            'ok' => true,
            'itens' => $itens,
            'pagina' => $pagina,
            'tem_mais' => $temMais,
        ]);
    }

    /**
     * Coordenação: salva notas lançadas diretamente no evento.
     */
    public function lancarNotasCoordenacaoSalvar($blocoId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'], ['admin', 'admin_escola'])) {
            $this->redirectToCorrectDashboard($user['tipo']);
            return;
        }

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Token inválido. Recarregue a página.', 'error');
            $this->redirect('/admin/provas');
            return;
        }

        $blocoId = (int) $blocoId;
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco || (($bloco['formato_evento'] ?? '') !== 'lancamento_nota')) {
            $this->setFlashMessage('Evento inválido.', 'error');
            $this->redirect('/admin/provas');
            return;
        }
        if (($bloco['configuracao_nota'] ?? '') !== 'coordenacao_calcula') {
            $this->setFlashMessage('Este evento está configurado para lançamento pelo professor.', 'error');
            $this->redirect('/admin/provas/blocos/' . $blocoId . '/gerenciar');
            return;
        }

        $notaUnicaTodasMaterias = !empty($bloco['nota_unica_todas_materias']);
        $escalaMax = $this->escalaMaximaDoBloco($bloco);
        $escalaMaxRotulo = (string) (int) $escalaMax;
        $filtros = $this->filtrosLancamentoNotasCoordenacao($_POST);
        $materiaIdFiltro = $notaUnicaTodasMaterias ? 0 : $filtros['materia_id'];
        $professorIdFiltro = $notaUnicaTodasMaterias ? 0 : (int) ($filtros['professor_id'] ?? 0);
        $urlVolta = $this->urlLancamentoNotasCoordenacao($blocoId, [
            'materia_id' => $materiaIdFiltro,
            'professor_id' => $professorIdFiltro,
            'turma_id' => $filtros['turma_id'],
            'serie_id' => $filtros['serie_id'],
            'aluno' => (string) ($filtros['aluno'] ?? ''),
            'ordenar' => $filtros['ordenar'],
            'pagina' => $filtros['pagina'],
            'por_pagina' => $filtros['por_pagina'],
        ]);
        $combos = $this->combosLancamentoNotaBloco($bloco, $materiaIdFiltro);
        if ($professorIdFiltro > 0) {
            $combos = array_values(array_filter($combos, static function (array $combo) use ($professorIdFiltro): bool {
                return (int) ($combo['professor_id'] ?? 0) === $professorIdFiltro;
            }));
        }

        $notasModel = new ExamBlockManualGrade();
        if (!$notasModel->tableExists()) {
            $this->setFlashMessage('Tabela de notas ainda não existe. Execute a migração SQL no banco.', 'error');
            $this->redirect($urlVolta);
            return;
        }

        $notasPost = $_POST['notas'] ?? [];
        $obsPost = $_POST['observacoes'] ?? [];
        if (!is_array($notasPost)) {
            $notasPost = [];
        }
        if (!is_array($obsPost)) {
            $obsPost = [];
        }

        $existentes = $notasModel->fetchTodasNotasBlocoAdmin($blocoId);
        $indexExistente = $this->indexarNotasLancadasBloco($existentes, $this->combosLancamentoNotaBloco($bloco));

        $alteraExistente = false;
        $coletarAlteracao = function (int $pid, int $mid, int $tid, int $aid, $valorRaw, string $obs) use (&$alteraExistente, &$indexExistente): void {
            $antRaw = $this->buscarNotaLancadaIndex($indexExistente, $pid, $mid, $tid, $aid, false);
            if ($antRaw === null) {
                return;
            }
            $ant = [
                'nota' => isset($antRaw['nota']) && $antRaw['nota'] !== null && $antRaw['nota'] !== ''
                    ? (float) $antRaw['nota']
                    : null,
                'observacao' => trim((string) ($antRaw['observacao'] ?? '')),
            ];
            $valorStr = is_string($valorRaw) ? trim(str_replace(',', '.', $valorRaw)) : '';
            $notaNova = null;
            if ($valorStr !== '' && is_numeric($valorStr)) {
                $notaNova = round((float) $valorStr, 2);
            }
            $obsNova = trim($obs);
            $notaAnt = $ant['nota'];
            $mudouNota = ($notaAnt === null && $notaNova !== null)
                || ($notaAnt !== null && $notaNova === null)
                || ($notaAnt !== null && $notaNova !== null && abs($notaAnt - $notaNova) > 0.0001);
            // Só exige senha se já havia nota e ela mudou (ou observação de linha já com nota).
            if ($notaAnt !== null && ($mudouNota || $obsNova !== (string) ($ant['observacao'] ?? ''))) {
                $alteraExistente = true;
            }
        };

        if ($notaUnicaTodasMaterias) {
            foreach ($combos as $combo) {
                $pid = (int) ($combo['professor_id'] ?? 0);
                $mid = (int) ($combo['materia_id'] ?? 0);
                if ($mid <= 0) {
                    continue;
                }
                $alunos = $this->alunosAtivosPorTurmas($combo['turma_ids'], (int) ($bloco['ano_letivo'] ?? 0), $blocoId, $mid);
                foreach ($alunos as $al) {
                    $tid = (int) ($al['turma_id'] ?? 0);
                    $aid = (int) ($al['id'] ?? 0);
                    if ($tid <= 0 || $aid <= 0 || !empty($al['transferido'])) {
                        continue;
                    }
                    if (!isset($notasPost[$pid][$mid][$tid][$aid]) && !isset($obsPost[$pid][$mid][$tid][$aid])) {
                        continue;
                    }
                    $valorRaw = $notasPost[$pid][$mid][$tid][$aid] ?? '';
                    $obs = isset($obsPost[$pid][$mid][$tid][$aid]) ? (string) $obsPost[$pid][$mid][$tid][$aid] : '';
                    $coletarAlteracao($pid, $mid, $tid, $aid, $valorRaw, $obs);
                }
            }
        } else {
            foreach ($combos as $combo) {
                $pid = (int) ($combo['professor_id'] ?? 0);
                $mid = (int) ($combo['materia_id'] ?? 0);
                if ($mid <= 0) {
                    continue;
                }
                $alunos = $this->alunosAtivosPorTurmas($combo['turma_ids'], (int) ($bloco['ano_letivo'] ?? 0), $blocoId, $mid);
                foreach ($alunos as $al) {
                    $tid = (int) ($al['turma_id'] ?? 0);
                    $aid = (int) ($al['id'] ?? 0);
                    if ($tid <= 0 || $aid <= 0 || !empty($al['transferido'])) {
                        continue;
                    }
                    if (!isset($notasPost[$pid][$mid][$tid][$aid]) && !isset($obsPost[$pid][$mid][$tid][$aid])) {
                        continue;
                    }
                    $valorRaw = $notasPost[$pid][$mid][$tid][$aid] ?? '';
                    $obs = isset($obsPost[$pid][$mid][$tid][$aid]) ? (string) $obsPost[$pid][$mid][$tid][$aid] : '';
                    $coletarAlteracao($pid, $mid, $tid, $aid, $valorRaw, $obs);
                }
            }
        }

        $usuarioId = (int) ($user['id'] ?? 0);

        if ($notaUnicaTodasMaterias) {
            // Captura uma nota base por aluno (informada em qualquer matéria) e replica para todas.
            $mapBaseAluno = [];
            foreach ($combos as $combo) {
                $pid = (int) ($combo['professor_id'] ?? 0);
                $mid = (int) ($combo['materia_id'] ?? 0);
                if ($mid <= 0) {
                    continue;
                }
                $alunos = $this->alunosAtivosPorTurmas($combo['turma_ids'], (int) ($bloco['ano_letivo'] ?? 0), $blocoId, $mid);
                foreach ($alunos as $al) {
                    $tid = (int) ($al['turma_id'] ?? 0);
                    $aid = (int) ($al['id'] ?? 0);
                    if ($tid <= 0 || $aid <= 0 || !empty($al['transferido'])) {
                        continue;
                    }
                    $valorRaw = $notasPost[$pid][$mid][$tid][$aid] ?? '';
                    $obs = isset($obsPost[$pid][$mid][$tid][$aid]) ? (string) $obsPost[$pid][$mid][$tid][$aid] : '';
                    $valorStr = is_string($valorRaw) ? trim(str_replace(',', '.', $valorRaw)) : '';
                    if ($valorStr === '' && trim($obs) === '') {
                        continue;
                    }
                    $notaVal = null;
                    if ($valorStr !== '') {
                        if (!is_numeric($valorStr)) {
                            $this->setFlashMessage('Nota inválida para um ou mais alunos.', 'error');
                            $this->redirect($urlVolta);
                            return;
                        }
                        $nf = (float) $valorStr;
                        if ($nf < 0 || $nf > $escalaMax) {
                            $this->setFlashMessage('Notas devem estar entre 0 e ' . $escalaMaxRotulo . '.', 'error');
                            $this->redirect($urlVolta);
                            return;
                        }
                        $notaVal = round($nf, 2);
                    }
                    $mapBaseAluno[$aid] = [
                        'nota' => $notaVal,
                        'observacao' => substr($obs, 0, 500),
                    ];
                }
            }

            foreach ($combos as $combo) {
                $pid = (int) ($combo['professor_id'] ?? 0);
                $mid = (int) ($combo['materia_id'] ?? 0);
                if ($mid <= 0) {
                    continue;
                }
                $alunos = $this->alunosAtivosPorTurmas($combo['turma_ids'], (int) ($bloco['ano_letivo'] ?? 0), $blocoId, $mid);
                $linhas = [];
                foreach ($alunos as $al) {
                    $tid = (int) ($al['turma_id'] ?? 0);
                    $aid = (int) ($al['id'] ?? 0);
                    if ($tid <= 0 || $aid <= 0 || !empty($al['transferido']) || !array_key_exists($aid, $mapBaseAluno)) {
                        continue;
                    }
                    $linhas[] = [
                        'turma_id' => $tid,
                        'aluno_id' => $aid,
                        'nota' => $mapBaseAluno[$aid]['nota'],
                        'observacao' => $mapBaseAluno[$aid]['observacao'],
                    ];
                }
                try {
                    $notasModel->upsertLinhas($blocoId, $pid, $mid, $linhas, $usuarioId);
                } catch (\RuntimeException $e) {
                    $this->setFlashMessage($e->getMessage(), 'error');
                    $this->redirect($urlVolta);
                    return;
                }
            }

            $this->setFlashMessage('Notas salvas e replicadas para todas as matérias do evento.', 'success');
            $this->redirect($urlVolta);
            return;
        }

        foreach ($combos as $combo) {
            $pid = (int) ($combo['professor_id'] ?? 0);
            $mid = (int) ($combo['materia_id'] ?? 0);
            if ($mid <= 0) {
                continue;
            }
            $alunos = $this->alunosAtivosPorTurmas($combo['turma_ids'], (int) ($bloco['ano_letivo'] ?? 0), $blocoId, $mid);
            $linhas = [];
            foreach ($alunos as $al) {
                $tid = (int) ($al['turma_id'] ?? 0);
                $aid = (int) ($al['id'] ?? 0);
                if ($tid <= 0 || $aid <= 0 || !empty($al['transferido'])) {
                    continue;
                }
                $temNotaPost = isset($notasPost[$pid][$mid][$tid][$aid]);
                $temObsPost = isset($obsPost[$pid][$mid][$tid][$aid]);
                if (!$temNotaPost && !$temObsPost) {
                    continue;
                }
                $valorRaw = $temNotaPost ? $notasPost[$pid][$mid][$tid][$aid] : '';
                $obs = isset($obsPost[$pid][$mid][$tid][$aid]) ? (string) $obsPost[$pid][$mid][$tid][$aid] : '';
                $valorStr = is_string($valorRaw) ? trim(str_replace(',', '.', $valorRaw)) : '';
                $notaVal = null;
                if ($valorStr !== '') {
                    if (!is_numeric($valorStr)) {
                        $this->setFlashMessage('Nota inválida para um ou mais alunos.', 'error');
                        $this->redirect($urlVolta);
                        return;
                    }
                    $nf = (float) $valorStr;
                    if ($nf < 0 || $nf > $escalaMax) {
                        $this->setFlashMessage('Notas devem estar entre 0 e ' . $escalaMaxRotulo . '.', 'error');
                        $this->redirect($urlVolta);
                        return;
                    }
                    $notaVal = round($nf, 2);
                }
                $pidGravar = $pid;
                $antRaw = $this->buscarNotaLancadaIndex($indexExistente, $pid, $mid, $tid, $aid, false);
                if ($antRaw !== null) {
                    $pidNota = (int) ($antRaw['professor_id'] ?? -1);
                    if ($pidNota >= 0) {
                        $pidGravar = $pidNota;
                    }
                }
                $linhas[] = [
                    'professor_id' => $pidGravar,
                    'turma_id' => $tid,
                    'aluno_id' => $aid,
                    'nota' => $notaVal,
                    'observacao' => substr($obs, 0, 500),
                ];
            }
            $porProfessor = [];
            foreach ($linhas as $linha) {
                $pidGravar = (int) ($linha['professor_id'] ?? $pid);
                $porProfessor[$pidGravar][] = $linha;
            }
            try {
                foreach ($porProfessor as $pidGravar => $linhasProfessor) {
                    $notasModel->upsertLinhas($blocoId, (int) $pidGravar, $mid, $linhasProfessor, $usuarioId);
                }
            } catch (\RuntimeException $e) {
                $this->setFlashMessage($e->getMessage(), 'error');
                $this->redirect($urlVolta);
                return;
            }
        }

        $this->setFlashMessage('Notas salvas com sucesso.', 'success');
        $this->redirect($urlVolta);
    }

    /**
     * Autosave de uma célula (nota/observação) no lançamento da coordenação.
     */
    public function lancarNotasCoordenacaoSalvarAjax($blocoId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'] ?? '', ['admin', 'admin_escola'], true)) {
            $this->json(['success' => false, 'message' => 'Sem permissão.'], 403);
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->json(['success' => false, 'message' => 'Token inválido. Recarregue a página.'], 419);
            return;
        }

        $blocoId = (int) $blocoId;
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco || (($bloco['formato_evento'] ?? '') !== 'lancamento_nota')) {
            $this->json(['success' => false, 'message' => 'Evento inválido.'], 404);
            return;
        }
        if (($bloco['configuracao_nota'] ?? '') !== 'coordenacao_calcula') {
            $this->json(['success' => false, 'message' => 'Este evento está configurado para lançamento pelo professor.'], 422);
            return;
        }

        $pid = (int) ($_POST['professor_id'] ?? 0);
        $mid = (int) ($_POST['materia_id'] ?? 0);
        $tid = (int) ($_POST['turma_id'] ?? 0);
        $aid = (int) ($_POST['aluno_id'] ?? 0);
        if ($pid < 0 || $mid <= 0 || $tid <= 0 || $aid <= 0) {
            $this->json(['success' => false, 'message' => 'Dados incompletos para salvar a nota.'], 400);
            return;
        }

        $notaUnicaTodasMaterias = !empty($bloco['nota_unica_todas_materias']);
        $escalaMax = $this->escalaMaximaDoBloco($bloco);
        $escalaMaxRotulo = (string) (int) $escalaMax;
        $anoLetivo = (int) ($bloco['ano_letivo'] ?? 0);
        $combos = $this->combosLancamentoNotaBloco($bloco, 0);
        $comboOk = false;
        foreach ($combos as $combo) {
            if ((int) ($combo['professor_id'] ?? 0) !== $pid || (int) ($combo['materia_id'] ?? 0) !== $mid) {
                continue;
            }
            $turmasCombo = array_map('intval', is_array($combo['turma_ids'] ?? null) ? $combo['turma_ids'] : []);
            if (in_array($tid, $turmasCombo, true)) {
                $comboOk = true;
                break;
            }
        }
        if (!$comboOk) {
            $this->json(['success' => false, 'message' => 'Combinação de professor/matéria/turma inválida.'], 403);
            return;
        }

        $alunos = $this->alunosAtivosPorTurmas([$tid], $anoLetivo, $blocoId, $mid);
        $alunoOk = false;
        foreach ($alunos as $al) {
            if ((int) ($al['id'] ?? 0) === $aid) {
                if (!empty($al['transferido'])) {
                    $this->json(['success' => false, 'message' => 'Aluno transferido: nota não pode ser alterada.'], 422);
                    return;
                }
                $alunoOk = true;
                break;
            }
        }
        if (!$alunoOk) {
            $this->json(['success' => false, 'message' => 'Aluno não encontrado neste lançamento.'], 403);
            return;
        }

        $valorRaw = (string) ($_POST['nota'] ?? '');
        $obs = substr(trim((string) ($_POST['observacao'] ?? '')), 0, 500);
        $valorStr = trim(str_replace(',', '.', $valorRaw));
        $notaVal = null;
        if ($valorStr !== '') {
            if (!is_numeric($valorStr)) {
                $this->json(['success' => false, 'message' => 'Nota inválida.'], 400);
                return;
            }
            $nf = (float) $valorStr;
            if ($nf < 0 || $nf > $escalaMax) {
                $this->json(['success' => false, 'message' => 'Notas devem estar entre 0 e ' . $escalaMaxRotulo . '.'], 400);
                return;
            }
            $notaVal = round($nf, 2);
        }

        $notasModel = new ExamBlockManualGrade();
        if (!$notasModel->tableExists()) {
            $this->json(['success' => false, 'message' => 'Tabela de notas ainda não existe. Execute a migração SQL no banco.'], 500);
            return;
        }

        // Alvos efetivos: origem + (se nota única) combos em que o aluno está ativo.
        $alvos = [[
            'professor_id' => $pid,
            'materia_id' => $mid,
            'turma_id' => $tid,
            'aluno_id' => $aid,
        ]];
        if ($notaUnicaTodasMaterias) {
            foreach ($combos as $combo) {
                $pidCombo = (int) ($combo['professor_id'] ?? 0);
                $midCombo = (int) ($combo['materia_id'] ?? 0);
                if ($midCombo <= 0) {
                    continue;
                }
                $turmasCombo = array_values(array_filter(array_map(
                    'intval',
                    is_array($combo['turma_ids'] ?? null) ? $combo['turma_ids'] : []
                )));
                if ($turmasCombo === []) {
                    continue;
                }
                $alunosCombo = $this->alunosAtivosPorTurmas($turmasCombo, $anoLetivo, $blocoId, $midCombo);
                foreach ($alunosCombo as $alCombo) {
                    if ((int) ($alCombo['id'] ?? 0) !== $aid || !empty($alCombo['transferido'])) {
                        continue;
                    }
                    $tidCombo = (int) ($alCombo['turma_id'] ?? 0);
                    if ($tidCombo <= 0) {
                        continue;
                    }
                    $alvos[] = [
                        'professor_id' => $pidCombo,
                        'materia_id' => $midCombo,
                        'turma_id' => $tidCombo,
                        'aluno_id' => $aid,
                    ];
                }
            }
        }

        $alvosUnicos = [];
        foreach ($alvos as $alvo) {
            $chaveAlvo = (int) $alvo['professor_id'] . ':' . (int) $alvo['materia_id'] . ':' . (int) $alvo['turma_id'] . ':' . (int) $alvo['aluno_id'];
            $alvosUnicos[$chaveAlvo] = $alvo;
        }
        $alvos = array_values($alvosUnicos);

        $this->db->beginTransaction();
        try {
            // A linha do aluno existe mesmo no primeiro lançamento. Serializa também a nota única.
            $this->db->fetch('SELECT id FROM alunos WHERE id = :id FOR UPDATE', ['id' => $aid]);
            $existentes = $notasModel->fetchTodasNotasBlocoAdmin($blocoId);
            $indexExistente = $this->indexarNotasLancadasBloco($existentes, $this->combosLancamentoNotaBloco($bloco));
            // A nota exibida pode estar no professor que lançou. A correção grava nessa mesma linha.
            foreach ($alvos as $i => $alvo) {
                $antRaw = $this->buscarNotaLancadaIndex(
                    $indexExistente,
                    (int) $alvo['professor_id'],
                    (int) $alvo['materia_id'],
                    (int) $alvo['turma_id'],
                    (int) $alvo['aluno_id'],
                    false
                );
                if ($i === 0 && isset($_POST['nota_original'], $_POST['observacao_original'])) {
                    $original = trim(str_replace(',', '.', (string) $_POST['nota_original']));
                    $atual = $antRaw['nota'] ?? null;
                    $igual = $original === '' ? $atual === null
                        : is_numeric($original) && $atual !== null && round((float) $original, 2) === round((float) $atual, 2);
                    if (!$igual || trim((string) $_POST['observacao_original']) !== trim((string) ($antRaw['observacao'] ?? ''))) {
                        throw new \RuntimeException('Nota ou observação alterada em outra sessão. Sua edição não foi salva. Recarregue a página e confira o lançamento.');
                    }
                }
                if ($antRaw === null) {
                    continue;
                }
                $pidNota = (int) ($antRaw['professor_id'] ?? -1);
                if ($pidNota >= 0) {
                    $alvos[$i]['professor_id'] = $pidNota;
                }
            }

            $usuarioId = (int) ($user['id'] ?? 0);
            $porProfessorMateria = [];
            foreach ($alvos as $alvo) {
                $chavePm = (int) $alvo['professor_id'] . ':' . (int) $alvo['materia_id'];
                if (!isset($porProfessorMateria[$chavePm])) {
                    $porProfessorMateria[$chavePm] = [
                        'professor_id' => (int) $alvo['professor_id'],
                        'materia_id' => (int) $alvo['materia_id'],
                        'linhas' => [],
                    ];
                }
                $porProfessorMateria[$chavePm]['linhas'][] = [
                    'turma_id' => (int) $alvo['turma_id'],
                    'aluno_id' => (int) $alvo['aluno_id'],
                    'nota' => $notaVal,
                    'observacao' => $obs,
                ];
            }
            foreach ($porProfessorMateria as $grupo) {
                $notasModel->upsertLinhas(
                    $blocoId,
                    (int) $grupo['professor_id'],
                    (int) $grupo['materia_id'],
                    $grupo['linhas'],
                    $usuarioId
                );
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            if (!$e instanceof \RuntimeException || $e instanceof \PDOException) {
                throw $e;
            }
            $this->json(['success' => false, 'message' => $e->getMessage()], 409);
            return;
        }

        $this->json([
            'success' => true,
            'message' => $notaUnicaTodasMaterias
                ? 'Nota salva e replicada para todas as matérias.'
                : 'Nota salva.',
            'nota' => $notaVal,
            'observacao' => $obs,
        ]);
    }

    /**
     * Monta o relatório completo do evento de lançamento (com e sem nota),
     * incluindo transferidos e filtros da tela.
     *
     * @param array<string,mixed> $bloco
     * @param array<string,mixed> $origem
     * @return array{
     *   linhas:list<array<string,mixed>>,
     *   filtros:array<string,mixed>,
     *   opcoes:array<string,array<int|string,string>>,
     *   totais:array{total:int,com_nota:int,sem_nota:int,transferidos:int}
     * }
     */
    private function montarRelatorioLancamentoNotasAdmin(array $bloco, array $origem): array
    {
        $blocoId = (int) ($bloco['id'] ?? 0);
        $anoLetivoEvento = (int) ($bloco['ano_letivo'] ?? 0);
        $filtros = [
            'professor_id' => (int) ($origem['professor_id'] ?? 0),
            'professor_filtro' => trim((string) ($origem['professor_id'] ?? '')),
            'materia_id' => (int) ($origem['materia_id'] ?? 0),
            'turma_id' => (int) ($origem['turma_id'] ?? 0),
            'aluno' => trim((string) ($origem['aluno'] ?? '')),
            'situacao_nota' => (string) ($origem['situacao_nota'] ?? ''),
            'transferido' => (string) ($origem['transferido'] ?? ''),
        ];
        if ($filtros['professor_filtro'] === 'coordenacao') {
            $filtros['professor_id'] = 0;
        }
        if (!in_array($filtros['situacao_nota'], ['', 'com_nota', 'sem_nota'], true)) {
            $filtros['situacao_nota'] = '';
        }
        if (!in_array($filtros['transferido'], ['', '1', '0'], true)) {
            $filtros['transferido'] = '';
        }

        $notasModel = new ExamBlockManualGrade();
        $existentes = $notasModel->fetchTodasNotasBlocoAdmin($blocoId);
        $indexNotas = $this->indexarNotasLancadasBloco($existentes, $this->combosLancamentoNotaBloco($bloco));

        $combos = $this->combosLancamentoNotaBloco($bloco, 0);
        $comboKeys = [];
        foreach ($combos as $c) {
            $comboKeys[(int) ($c['professor_id'] ?? 0) . '_' . (int) ($c['materia_id'] ?? 0)] = true;
        }
        // Inclui vínculos sem professor (coordenação) mesmo quando já existem combos com professor.
        foreach ($bloco['professores'] ?? [] as $pe) {
            $mid = (int) ($pe['materia_id'] ?? 0);
            $pid = (int) ($pe['professor_id'] ?? 0);
            if ($mid <= 0 || $pid > 0) {
                continue;
            }
            $ck = '0_' . $mid;
            if (isset($comboKeys[$ck])) {
                continue;
            }
            $turmaIds = [];
            foreach ($pe['turmas'] ?? [] as $t) {
                $tid = is_array($t) ? (int) ($t['id'] ?? 0) : (int) $t;
                if ($tid > 0) {
                    $turmaIds[$tid] = $tid;
                }
            }
            if ($turmaIds === []) {
                continue;
            }
            $comboKeys[$ck] = true;
            $combos[] = [
                'professor_id' => 0,
                'professor_nome' => (string) (($pe['professor_nome'] ?? '') !== '' ? $pe['professor_nome'] : 'Coordenação'),
                'materia_id' => $mid,
                'materia_nome' => (string) ($pe['materia_nome'] ?? ''),
                'turma_ids' => array_values($turmaIds),
            ];
        }

        $linhas = [];
        $vistos = [];
        foreach ($combos as $combo) {
            $alunos = $this->alunosAtivosPorTurmas($combo['turma_ids'], $anoLetivoEvento, $blocoId, (int) ($combo['materia_id'] ?? 0));
            foreach ($alunos as $al) {
                $tid = (int) ($al['turma_id'] ?? 0);
                $aid = (int) ($al['id'] ?? 0);
                if ($tid <= 0 || $aid <= 0) {
                    continue;
                }
                $pid = (int) ($combo['professor_id'] ?? 0);
                $mid = (int) ($combo['materia_id'] ?? 0);
                $k = $pid . '_' . $mid . '_' . $tid . '_' . $aid;
                if (isset($vistos[$k])) {
                    continue;
                }
                $vistos[$k] = true;
                $ant = $this->buscarNotaLancadaIndex($indexNotas, $pid, $mid, $tid, $aid, true);
                $linhas[] = [
                    'professor_id' => $pid,
                    'professor_nome' => (string) ($combo['professor_nome'] ?? ($ant['professor_nome'] ?? '')),
                    'materia_id' => $mid,
                    'materia_nome' => (string) ($combo['materia_nome'] ?? ($ant['materia_nome'] ?? '')),
                    'turma_id' => $tid,
                    'turma_nome' => (string) ($al['turma_nome'] ?? ($ant['turma_nome'] ?? '')),
                    'aluno_id' => $aid,
                    'aluno_nome' => (string) ($al['nome'] ?? ($ant['aluno_nome'] ?? '')),
                    'transferido' => !empty($al['transferido']) ? 1 : (int) ($ant['transferido'] ?? 0),
                    'nota' => $ant['nota'] ?? null,
                    'observacao' => (string) ($ant['observacao'] ?? ''),
                    'updated_at' => $ant['updated_at'] ?? null,
                ];
            }
        }

        // Notas órfãs (aluno saiu da turma, mas a nota permanece no relatório).
        foreach ($indexNotas['por_chave'] as $ln) {
            $linhas[] = [
                'professor_id' => (int) ($ln['professor_id'] ?? 0),
                'professor_nome' => (string) ($ln['professor_nome'] ?? ''),
                'materia_id' => (int) ($ln['materia_id'] ?? 0),
                'materia_nome' => (string) ($ln['materia_nome'] ?? ''),
                'turma_id' => (int) ($ln['turma_id'] ?? 0),
                'turma_nome' => (string) ($ln['turma_nome'] ?? ''),
                'aluno_id' => (int) ($ln['aluno_id'] ?? 0),
                'aluno_nome' => (string) ($ln['aluno_nome'] ?? ''),
                'transferido' => !empty($ln['transferido']) ? 1 : 0,
                'nota' => $ln['nota'] ?? null,
                'observacao' => (string) ($ln['observacao'] ?? ''),
                'updated_at' => $ln['updated_at'] ?? null,
            ];
        }

        $professoresFiltro = [];
        $materiasFiltro = [];
        $turmasFiltro = [];
        $temCoordenacao = false;
        foreach ($linhas as $ln) {
            $pid = (int) ($ln['professor_id'] ?? 0);
            $mid = (int) ($ln['materia_id'] ?? 0);
            $tid = (int) ($ln['turma_id'] ?? 0);
            if ($pid > 0) {
                $professoresFiltro[$pid] = (string) ($ln['professor_nome'] ?? ('Professor #' . $pid));
            } else {
                $temCoordenacao = true;
            }
            if ($mid > 0) {
                $materiasFiltro[$mid] = (string) ($ln['materia_nome'] ?? ('Matéria #' . $mid));
            }
            if ($tid > 0) {
                $turmasFiltro[$tid] = (string) ($ln['turma_nome'] ?? ('Turma #' . $tid));
            }
        }
        asort($professoresFiltro, SORT_NATURAL | SORT_FLAG_CASE);
        asort($materiasFiltro, SORT_NATURAL | SORT_FLAG_CASE);
        asort($turmasFiltro, SORT_NATURAL | SORT_FLAG_CASE);

        $alunoBusca = $filtros['aluno'] !== ''
            ? mb_strtolower(AlunoLancamentoNotaHelper::normalizarNome($filtros['aluno']), 'UTF-8')
            : '';
        $filtroProfessorRaw = (string) ($filtros['professor_filtro'] ?? '');

        $filtradas = array_values(array_filter($linhas, static function (array $ln) use ($filtros, $alunoBusca, $filtroProfessorRaw): bool {
            if ($filtroProfessorRaw === 'coordenacao') {
                if ((int) ($ln['professor_id'] ?? 0) !== 0) {
                    return false;
                }
            } elseif ($filtros['professor_id'] > 0 && (int) ($ln['professor_id'] ?? 0) !== $filtros['professor_id']) {
                return false;
            }
            if ($filtros['materia_id'] > 0 && (int) ($ln['materia_id'] ?? 0) !== $filtros['materia_id']) {
                return false;
            }
            if ($filtros['turma_id'] > 0 && (int) ($ln['turma_id'] ?? 0) !== $filtros['turma_id']) {
                return false;
            }
            $temNota = ($ln['nota'] !== null && $ln['nota'] !== '');
            if ($filtros['situacao_nota'] === 'com_nota' && !$temNota) {
                return false;
            }
            if ($filtros['situacao_nota'] === 'sem_nota' && $temNota) {
                return false;
            }
            if ($filtros['transferido'] === '1' && empty($ln['transferido'])) {
                return false;
            }
            if ($filtros['transferido'] === '0' && !empty($ln['transferido'])) {
                return false;
            }
            if ($alunoBusca !== '') {
                $nome = mb_strtolower(AlunoLancamentoNotaHelper::normalizarNome((string) ($ln['aluno_nome'] ?? '')), 'UTF-8');
                if ($nome === '' || strpos($nome, $alunoBusca) === false) {
                    return false;
                }
            }
            return true;
        }));

        usort($filtradas, static function (array $a, array $b): int {
            $cmp = strcasecmp((string) ($a['materia_nome'] ?? ''), (string) ($b['materia_nome'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcasecmp((string) ($a['professor_nome'] ?? ''), (string) ($b['professor_nome'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcasecmp((string) ($a['turma_nome'] ?? ''), (string) ($b['turma_nome'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcmp(
                AlunoLancamentoNotaHelper::normalizarNome((string) ($a['aluno_nome'] ?? '')),
                AlunoLancamentoNotaHelper::normalizarNome((string) ($b['aluno_nome'] ?? ''))
            );
        });

        $comNota = 0;
        $semNota = 0;
        $transferidos = 0;
        foreach ($filtradas as $ln) {
            if ($ln['nota'] !== null && $ln['nota'] !== '') {
                $comNota++;
            } else {
                $semNota++;
            }
            if (!empty($ln['transferido'])) {
                $transferidos++;
            }
        }

        return [
            'linhas' => $filtradas,
            'matriz' => $this->montarMatrizRelatorioNotas($filtradas),
            'filtros' => $filtros,
            'opcoes' => [
                'professores' => $professoresFiltro,
                'materias' => $materiasFiltro,
                'turmas' => $turmasFiltro,
                'tem_coordenacao' => $temCoordenacao,
            ],
            'totais' => [
                'total' => count($filtradas),
                'com_nota' => $comNota,
                'sem_nota' => $semNota,
                'transferidos' => $transferidos,
            ],
        ];
    }

    /**
     * Grade aluno × matéria (estilo planilha): uma linha por aluno/turma, colunas por sigla.
     *
     * @param list<array<string,mixed>> $linhas
     * @return array{
     *   colunas: list<array{materia_id:int,nome:string,sigla:string}>,
     *   linhas: list<array{aluno_id:int,aluno_nome:string,turma_id:int,turma_nome:string,transferido:int,notas:array<int,array{nota:?float,updated_at:?string}>}>,
     *   media_minima: float
     * }
     */
    private function montarMatrizRelatorioNotas(array $linhas): array
    {
        $mediaMinima = 6.0;
        $materias = [];
        foreach ($linhas as $ln) {
            $mid = (int) ($ln['materia_id'] ?? 0);
            if ($mid <= 0 || isset($materias[$mid])) {
                continue;
            }
            $materias[$mid] = (string) ($ln['materia_nome'] ?? ('Matéria #' . $mid));
        }
        asort($materias, SORT_NATURAL | SORT_FLAG_CASE);
        $siglasDb = $this->siglasMateriasPorIds(array_keys($materias));
        $usadas = [];
        $colunas = [];
        foreach ($materias as $mid => $nome) {
            $base = trim((string) ($siglasDb[$mid] ?? ''));
            if ($base === '') {
                $base = $this->abreviarNomeMateria($nome);
            }
            $sigla = $base !== '' ? $base : ('M' . $mid);
            $n = 2;
            while (isset($usadas[mb_strtoupper($sigla)])) {
                $sigla = $base . $n;
                $n++;
            }
            $usadas[mb_strtoupper($sigla)] = true;
            $colunas[] = [
                'materia_id' => (int) $mid,
                'nome' => $nome,
                'sigla' => $sigla,
            ];
        }

        $porAluno = [];
        foreach ($linhas as $ln) {
            $aid = (int) ($ln['aluno_id'] ?? 0);
            $tid = (int) ($ln['turma_id'] ?? 0);
            $mid = (int) ($ln['materia_id'] ?? 0);
            if ($aid <= 0 || $mid <= 0) {
                continue;
            }
            $chave = $tid . '_' . $aid;
            if (!isset($porAluno[$chave])) {
                $porAluno[$chave] = [
                    'aluno_id' => $aid,
                    'aluno_nome' => (string) ($ln['aluno_nome'] ?? ''),
                    'turma_id' => $tid,
                    'turma_nome' => (string) ($ln['turma_nome'] ?? ''),
                    'transferido' => !empty($ln['transferido']) ? 1 : 0,
                    'notas' => [],
                ];
            }
            if (!empty($ln['transferido'])) {
                $porAluno[$chave]['transferido'] = 1;
            }
            $temNota = ($ln['nota'] !== null && $ln['nota'] !== '');
            $atual = $porAluno[$chave]['notas'][$mid] ?? null;
            $atualTem = is_array($atual) && ($atual['nota'] !== null && $atual['nota'] !== '');
            $trocar = false;
            if ($atual === null) {
                $trocar = true;
            } elseif ($temNota && !$atualTem) {
                $trocar = true;
            } elseif ($temNota && $atualTem) {
                $tsNovo = !empty($ln['updated_at']) ? strtotime((string) $ln['updated_at']) : 0;
                $tsAtual = !empty($atual['updated_at']) ? strtotime((string) $atual['updated_at']) : 0;
                if ($tsNovo >= $tsAtual) {
                    $trocar = true;
                }
            }
            if ($trocar) {
                $porAluno[$chave]['notas'][$mid] = [
                    'nota' => $temNota ? (float) $ln['nota'] : null,
                    'updated_at' => $ln['updated_at'] ?? null,
                ];
            }
        }

        $linhasMatriz = array_values($porAluno);
        usort($linhasMatriz, static function (array $a, array $b): int {
            $cmp = strcasecmp((string) ($a['turma_nome'] ?? ''), (string) ($b['turma_nome'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp(
                AlunoLancamentoNotaHelper::normalizarNome((string) ($a['aluno_nome'] ?? '')),
                AlunoLancamentoNotaHelper::normalizarNome((string) ($b['aluno_nome'] ?? ''))
            );
        });

        return [
            'colunas' => $colunas,
            'linhas' => $linhasMatriz,
            'media_minima' => $mediaMinima,
        ];
    }

    /**
     * Totais da grade (por aluno), para chips do relatório.
     *
     * @param list<array<string,mixed>> $linhasMatriz
     * @return array{total:int,com_nota:int,sem_nota:int,transferidos:int,abaixo_media:int}
     */
    private function totaisMatrizRelatorioNotas(array $linhasMatriz, float $mediaMinima): array
    {
        if ($mediaMinima <= 0) {
            $mediaMinima = 6.0;
        }
        $comNota = 0;
        $semNota = 0;
        $transferidos = 0;
        $abaixo = 0;
        foreach ($linhasMatriz as $ln) {
            if (!empty($ln['transferido'])) {
                $transferidos++;
            }
            $notas = is_array($ln['notas'] ?? null) ? $ln['notas'] : [];
            $temAlguma = false;
            $temAbaixo = false;
            foreach ($notas as $cel) {
                if (!is_array($cel)) {
                    continue;
                }
                if ($cel['nota'] === null || $cel['nota'] === '') {
                    continue;
                }
                $temAlguma = true;
                if ((float) $cel['nota'] < $mediaMinima) {
                    $temAbaixo = true;
                }
            }
            if ($temAlguma) {
                $comNota++;
            } else {
                $semNota++;
            }
            if ($temAbaixo) {
                $abaixo++;
            }
        }

        return [
            'total' => count($linhasMatriz),
            'com_nota' => $comNota,
            'sem_nota' => $semNota,
            'transferidos' => $transferidos,
            'abaixo_media' => $abaixo,
        ];
    }

    /**
     * Monta dados do dashboard de desempenho (com filtros GET).
     *
     * @param array<string,mixed> $bloco
     * @param array<string,mixed> $origem
     * @return array<string,mixed>
     */
    private function prepararDadosDesempenhoLancamento(array $bloco, array $origem): array
    {
        $filtroTurmaId = (int) ($origem['turma_id'] ?? 0);
        $filtroProfessorRaw = trim((string) ($origem['professor_id'] ?? ''));
        $filtroProfessorId = 0;
        $filtroCoordenacao = false;
        if ($filtroProfessorRaw === 'coordenacao') {
            $filtroCoordenacao = true;
        } elseif ($filtroProfessorRaw !== '' && ctype_digit($filtroProfessorRaw)) {
            $filtroProfessorId = (int) $filtroProfessorRaw;
        }

        $relatorioBase = $this->montarRelatorioLancamentoNotasAdmin($bloco, []);
        $linhasBase = is_array($relatorioBase['linhas'] ?? null) ? $relatorioBase['linhas'] : [];
        $opcoesFiltro = is_array($relatorioBase['opcoes'] ?? null) ? $relatorioBase['opcoes'] : [
            'professores' => [],
            'turmas' => [],
            'tem_coordenacao' => false,
        ];

        $linhas = $linhasBase;
        if ($filtroTurmaId > 0 || $filtroProfessorId > 0 || $filtroCoordenacao) {
            $linhas = array_values(array_filter($linhasBase, static function (array $ln) use ($filtroTurmaId, $filtroProfessorId, $filtroCoordenacao): bool {
                if ($filtroTurmaId > 0 && (int) ($ln['turma_id'] ?? 0) !== $filtroTurmaId) {
                    return false;
                }
                if ($filtroCoordenacao && (int) ($ln['professor_id'] ?? 0) !== 0) {
                    return false;
                }
                if ($filtroProfessorId > 0 && (int) ($ln['professor_id'] ?? 0) !== $filtroProfessorId) {
                    return false;
                }
                return true;
            }));
        }

        $matriz = $this->montarMatrizRelatorioNotas($linhas);
        $mediaMinima = (float) ($matriz['media_minima'] ?? 6.0);
        $desempenho = $this->montarDesempenhoLancamentoNotas($linhas, $matriz, $mediaMinima);

        $modoLinha = 'turmas';
        if ($filtroTurmaId > 0) {
            $modoLinha = 'materias';
        } elseif ($filtroProfessorId > 0 || $filtroCoordenacao) {
            $modoLinha = 'turmas';
        }
        $serieLinha = $this->montarSerieLinhaDesempenho($linhas, $modoLinha);
        $tituloLinha = $modoLinha === 'materias'
            ? 'Desempenho por disciplina'
            : 'Desempenho por turma';
        $legendaLinha = 'Média das notas lançadas'
            . ($filtroTurmaId > 0 || $filtroProfessorId > 0 || $filtroCoordenacao
                ? ' no recorte selecionado.'
                : ' no evento.');

        return [
            'desempenho' => $desempenho,
            'media_minima' => $mediaMinima,
            'filtros_desempenho' => [
                'turma_id' => $filtroTurmaId,
                'professor_id' => $filtroCoordenacao ? 'coordenacao' : ($filtroProfessorId > 0 ? (string) $filtroProfessorId : ''),
            ],
            'opcoes_filtro' => $opcoesFiltro,
            'serie_linha' => $serieLinha,
            'serie_linha_titulo' => $tituloLinha,
            'serie_linha_legenda' => $legendaLinha,
            'serie_linha_modo' => $modoLinha,
        ];
    }

    /**
     * Série para gráfico de linha (média por turma ou por matéria).
     *
     * @param list<array<string,mixed>> $linhas
     * @param 'turmas'|'materias' $modo
     * @return array{labels:list<string>,valores:list<?float>}
     */
    private function montarSerieLinhaDesempenho(array $linhas, string $modo): array
    {
        $modo = $modo === 'materias' ? 'materias' : 'turmas';
        $acc = [];
        foreach ($linhas as $ln) {
            if ($modo === 'materias') {
                $id = (int) ($ln['materia_id'] ?? 0);
                $nome = (string) ($ln['materia_nome'] ?? ($id > 0 ? ('Matéria #' . $id) : '—'));
                $chave = 'm' . $id;
            } else {
                $id = (int) ($ln['turma_id'] ?? 0);
                $nome = (string) ($ln['turma_nome'] ?? ($id > 0 ? ('Turma #' . $id) : '—'));
                $chave = 't' . $id;
            }
            if ($id <= 0 && $nome === '—') {
                continue;
            }
            if (!isset($acc[$chave])) {
                $acc[$chave] = ['nome' => $nome, 'soma' => 0.0, 'qtd' => 0];
            }
            if ($ln['nota'] === null || $ln['nota'] === '') {
                continue;
            }
            $acc[$chave]['soma'] += (float) $ln['nota'];
            $acc[$chave]['qtd']++;
        }

        uasort($acc, static function (array $a, array $b): int {
            return strcasecmp((string) $a['nome'], (string) $b['nome']);
        });

        $labels = [];
        $valores = [];
        foreach ($acc as $item) {
            $labels[] = (string) $item['nome'];
            $valores[] = $item['qtd'] > 0 ? round($item['soma'] / $item['qtd'], 2) : null;
        }

        return [
            'labels' => $labels,
            'valores' => $valores,
        ];
    }

    /**
     * KPIs do dashboard de desempenho (universo completo do evento).
     *
     * @param list<array<string,mixed>> $linhas Flat professor×matéria×aluno
     * @param array{colunas?:list,linhas?:list,media_minima?:float} $matriz
     * @return array<string,mixed>
     */
    private function montarDesempenhoLancamentoNotas(array $linhas, array $matriz, float $mediaMinima): array
    {
        if ($mediaMinima <= 0) {
            $mediaMinima = 6.0;
        }
        $colunas = is_array($matriz['colunas'] ?? null) ? $matriz['colunas'] : [];
        $linhasMatriz = is_array($matriz['linhas'] ?? null) ? $matriz['linhas'] : [];
        $totalAlunos = count($linhasMatriz);

        $alunosCompletos = 0;
        $somaMediasAluno = 0.0;
        $qtdMediasAluno = 0;
        $abaixoMedia = 0;
        $faixas = [
            '0_2_9' => ['rotulo' => '0 – 2,9', 'qtd' => 0],
            '3_4_9' => ['rotulo' => '3 – 4,9', 'qtd' => 0],
            '5_5_9' => ['rotulo' => '5 – 5,9', 'qtd' => 0],
            '6_7_9' => ['rotulo' => '6 – 7,9', 'qtd' => 0],
            '8_10' => ['rotulo' => '8 – 10', 'qtd' => 0],
        ];
        $porTurma = [];
        $emRisco = [];
        $destaques = [];
        $pendencias = [];

        foreach ($linhasMatriz as $ln) {
            $notas = is_array($ln['notas'] ?? null) ? $ln['notas'] : [];
            $valores = [];
            $abaixoDisc = 0;
            $faltando = 0;
            foreach ($notas as $cel) {
                if (!is_array($cel)) {
                    continue;
                }
                if ($cel['nota'] === null || $cel['nota'] === '') {
                    $faltando++;
                    continue;
                }
                $v = (float) $cel['nota'];
                $valores[] = $v;
                if ($v < $mediaMinima) {
                    $abaixoDisc++;
                }
            }
            // Matérias esperadas na grade do aluno: chaves presentes em notas.
            $esperadas = count($notas);
            $completo = $esperadas > 0 && $faltando === 0;
            if ($completo) {
                $alunosCompletos++;
            }
            $mediaAluno = $valores !== [] ? array_sum($valores) / count($valores) : null;
            if ($mediaAluno !== null) {
                $somaMediasAluno += $mediaAluno;
                $qtdMediasAluno++;
                if ($mediaAluno < $mediaMinima) {
                    $abaixoMedia++;
                }
                if ($mediaAluno < 3.0) {
                    $faixas['0_2_9']['qtd']++;
                } elseif ($mediaAluno < 5.0) {
                    $faixas['3_4_9']['qtd']++;
                } elseif ($mediaAluno < 6.0) {
                    $faixas['5_5_9']['qtd']++;
                } elseif ($mediaAluno < 8.0) {
                    $faixas['6_7_9']['qtd']++;
                } else {
                    $faixas['8_10']['qtd']++;
                }
            }

            $tid = (int) ($ln['turma_id'] ?? 0);
            $turmaNome = (string) ($ln['turma_nome'] ?? ('Turma #' . $tid));
            if (!isset($porTurma[$tid])) {
                $porTurma[$tid] = [
                    'turma_id' => $tid,
                    'turma_nome' => $turmaNome,
                    'alunos' => 0,
                    'soma_medias' => 0.0,
                    'qtd_medias' => 0,
                    'completos' => 0,
                ];
            }
            $porTurma[$tid]['alunos']++;
            if ($completo) {
                $porTurma[$tid]['completos']++;
            }
            if ($mediaAluno !== null) {
                $porTurma[$tid]['soma_medias'] += $mediaAluno;
                $porTurma[$tid]['qtd_medias']++;
            }

            $itemAluno = [
                'aluno_id' => (int) ($ln['aluno_id'] ?? 0),
                'aluno_nome' => (string) ($ln['aluno_nome'] ?? ''),
                'turma_nome' => $turmaNome,
                'media' => $mediaAluno,
                'disciplinas_abaixo' => $abaixoDisc,
                'faltando' => $faltando,
                'completo' => $completo,
                'transferido' => !empty($ln['transferido']) ? 1 : 0,
            ];
            if ($mediaAluno !== null && ($mediaAluno < $mediaMinima || $abaixoDisc >= 2)) {
                $emRisco[] = $itemAluno;
            }
            if ($completo && $mediaAluno !== null) {
                $destaques[] = $itemAluno;
            }
            if ($faltando > 0) {
                $pendencias[] = $itemAluno;
            }
        }

        usort($emRisco, static function (array $a, array $b): int {
            $ma = $a['media'] ?? 999.0;
            $mb = $b['media'] ?? 999.0;
            if ($ma === $mb) {
                return ($b['disciplinas_abaixo'] <=> $a['disciplinas_abaixo']);
            }
            return $ma <=> $mb;
        });
        usort($destaques, static function (array $a, array $b): int {
            return ($b['media'] ?? 0) <=> ($a['media'] ?? 0);
        });
        usort($pendencias, static function (array $a, array $b): int {
            $cmp = ($b['faltando'] <=> $a['faltando']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcasecmp((string) ($a['aluno_nome'] ?? ''), (string) ($b['aluno_nome'] ?? ''));
        });

        $turmas = [];
        $melhorTurma = null;
        foreach ($porTurma as $t) {
            $mediaT = $t['qtd_medias'] > 0 ? $t['soma_medias'] / $t['qtd_medias'] : null;
            $row = [
                'turma_id' => $t['turma_id'],
                'turma_nome' => $t['turma_nome'],
                'alunos' => $t['alunos'],
                'completos' => $t['completos'],
                'media' => $mediaT,
            ];
            $turmas[] = $row;
            if ($mediaT !== null && ($melhorTurma === null || $mediaT > (float) $melhorTurma['media'])) {
                $melhorTurma = $row;
            }
        }
        usort($turmas, static function (array $a, array $b): int {
            return ($b['media'] ?? -1) <=> ($a['media'] ?? -1);
        });

        // Por matéria (média das notas flat)
        $porMateria = [];
        foreach ($linhas as $ln) {
            $mid = (int) ($ln['materia_id'] ?? 0);
            if ($mid <= 0) {
                continue;
            }
            if (!isset($porMateria[$mid])) {
                $porMateria[$mid] = [
                    'materia_id' => $mid,
                    'materia_nome' => (string) ($ln['materia_nome'] ?? ('Matéria #' . $mid)),
                    'soma' => 0.0,
                    'qtd' => 0,
                    'lancadas' => 0,
                    'esperadas' => 0,
                    'abaixo' => 0,
                ];
            }
            $porMateria[$mid]['esperadas']++;
            if ($ln['nota'] === null || $ln['nota'] === '') {
                continue;
            }
            $v = (float) $ln['nota'];
            $porMateria[$mid]['soma'] += $v;
            $porMateria[$mid]['qtd']++;
            $porMateria[$mid]['lancadas']++;
            if ($v < $mediaMinima) {
                $porMateria[$mid]['abaixo']++;
            }
        }
        $materias = [];
        $materiasAbaixo = 0;
        foreach ($porMateria as $m) {
            $mediaM = $m['qtd'] > 0 ? $m['soma'] / $m['qtd'] : null;
            if ($mediaM !== null && $mediaM < $mediaMinima) {
                $materiasAbaixo++;
            }
            $materias[] = [
                'materia_id' => $m['materia_id'],
                'materia_nome' => $m['materia_nome'],
                'media' => $mediaM,
                'lancadas' => $m['lancadas'],
                'esperadas' => $m['esperadas'],
                'abaixo' => $m['abaixo'],
            ];
        }
        usort($materias, static function (array $a, array $b): int {
            return ($a['media'] ?? 999) <=> ($b['media'] ?? 999);
        });

        // Ranking professor (flat: professor × matéria × aluno)
        $porProf = [];
        foreach ($linhas as $ln) {
            $pid = (int) ($ln['professor_id'] ?? 0);
            $nome = trim((string) ($ln['professor_nome'] ?? ''));
            if ($nome === '' || $nome === '—' || strcasecmp($nome, 'Coordenação') === 0) {
                // Mantém o que veio; se vazio, rótulo genérico.
                if ($nome === '' || $nome === '—') {
                    $nome = $pid > 0 ? ('Professor #' . $pid) : 'Coordenação / grade';
                }
            }
            $chave = $pid . '|' . mb_strtolower($nome, 'UTF-8');
            if (!isset($porProf[$chave])) {
                $porProf[$chave] = [
                    'professor_id' => $pid,
                    'professor_nome' => $nome,
                    'soma' => 0.0,
                    'qtd' => 0,
                    'lancadas' => 0,
                    'esperadas' => 0,
                ];
            }
            $porProf[$chave]['esperadas']++;
            if ($ln['nota'] === null || $ln['nota'] === '') {
                continue;
            }
            $porProf[$chave]['soma'] += (float) $ln['nota'];
            $porProf[$chave]['qtd']++;
            $porProf[$chave]['lancadas']++;
        }
        $professores = [];
        foreach ($porProf as $p) {
            $professores[] = [
                'professor_id' => $p['professor_id'],
                'professor_nome' => $p['professor_nome'],
                'media' => $p['qtd'] > 0 ? $p['soma'] / $p['qtd'] : null,
                'lancadas' => $p['lancadas'],
                'esperadas' => $p['esperadas'],
                'pct_lancado' => $p['esperadas'] > 0
                    ? round(100 * $p['lancadas'] / $p['esperadas'], 1)
                    : 0.0,
            ];
        }
        usort($professores, static function (array $a, array $b): int {
            return ($b['media'] ?? -1) <=> ($a['media'] ?? -1);
        });

        $pctCompletos = $totalAlunos > 0
            ? round(100 * $alunosCompletos / $totalAlunos, 1)
            : 0.0;
        $mediaGeral = $qtdMediasAluno > 0 ? round($somaMediasAluno / $qtdMediasAluno, 2) : null;
        $pctAbaixo = $totalAlunos > 0
            ? round(100 * $abaixoMedia / $totalAlunos, 1)
            : 0.0;

        return [
            'geral' => [
                'alunos' => $totalAlunos,
                'completos' => $alunosCompletos,
                'pct_completos' => $pctCompletos,
                'media_geral' => $mediaGeral,
                'abaixo_media' => $abaixoMedia,
                'pct_abaixo' => $pctAbaixo,
                'disciplinas_abaixo' => $materiasAbaixo,
                'melhor_turma' => $melhorTurma,
            ],
            'turmas' => $turmas,
            'materias' => $materias,
            'professores' => $professores,
            'alunos_risco' => array_slice($emRisco, 0, 15),
            'alunos_destaque' => array_slice($destaques, 0, 10),
            'alunos_pendencia' => array_slice($pendencias, 0, 20),
            'faixas' => array_values($faixas),
            'colunas_sigla' => $colunas,
        ];
    }

    /**
     * Nome de exibição do evento (pai avaliativo quando existir).
     */
    private function nomeEventoHeaderDoBloco(array $bloco): string
    {
        $nome = trim((string) ($bloco['titulo'] ?? 'Evento'));
        $eventoAvaliativoId = (int) ($bloco['evento_avaliativo_id'] ?? 0);
        if ($eventoAvaliativoId > 0 && \App\Core\LayoutHelper::isModuleEnabled('eventos_avaliativos')) {
            try {
                $eventoPai = (new \App\Modulos\EventosAvaliativos\Models\EventoAvaliativo())->findById($eventoAvaliativoId);
                $nomePai = trim((string) ($eventoPai['nome'] ?? ''));
                if ($nomePai !== '') {
                    return $nomePai;
                }
            } catch (\Throwable $e) {
                // Mantém o título do bloco.
            }
        }

        return $nome !== '' ? $nome : 'Evento';
    }

    /**
     * Renderiza view em string (para Dompdf), sem layout admin.
     */
    private function capturarViewHtml(string $view, array $data): string
    {
        $viewFile = $this->resolveViewPath($view);
        if ($viewFile === null || !is_file($viewFile)) {
            throw new \RuntimeException('View não encontrada: ' . $view);
        }
        extract($data, EXTR_SKIP);
        ob_start();
        include $viewFile;
        return (string) ob_get_clean();
    }

    /**
     * Logo da escola como data URI local (sem fetch remoto no Dompdf).
     */
    private function logoEscolaDataUriParaPdf(): string
    {
        try {
            $url = trim((string) \App\Core\LayoutHelper::getDocumentLogoUrl());
            if ($url === '' || stripos($url, 'data:image/') === 0) {
                return $url;
            }

            $filePath = '';
            $parts = parse_url($url) ?: [];
            $query = [];
            if (!empty($parts['query'])) {
                parse_str((string) $parts['query'], $query);
            }
            $key = isset($query['key']) ? (string) $query['key'] : '';
            $type = isset($query['type']) ? (string) $query['type'] : 'layout';
            if ($key !== '') {
                try {
                    $media = new \App\Infra\Services\MediaStorageService(is_array($this->config ?? null) ? $this->config : []);
                    $localPath = $media->getLocalPath($type, $key);
                    if ($localPath !== null && is_file($localPath) && is_readable($localPath)) {
                        $filePath = $localPath;
                    }
                } catch (\Throwable $e) {
                    // Segue para fallback por path relativo.
                }
            }
            if ($filePath === '' && !empty($parts['path'])) {
                $relative = ltrim((string) $parts['path'], '/');
                $bases = [];
                if (defined('BASE_PATH')) {
                    $bases[] = rtrim((string) BASE_PATH, '/') . '/public/' . $relative;
                    $bases[] = rtrim((string) BASE_PATH, '/') . '/' . $relative;
                }
                $bases[] = dirname(__DIR__, 4) . '/public/' . $relative;
                $bases[] = dirname(__DIR__, 4) . '/' . $relative;
                foreach ($bases as $candidate) {
                    if (is_file($candidate) && is_readable($candidate)) {
                        $filePath = $candidate;
                        break;
                    }
                }
            }
            if ($filePath === '') {
                return '';
            }

            $tamanho = @filesize($filePath);
            if ($tamanho === false || $tamanho <= 0 || $tamanho > 2 * 1024 * 1024) {
                return '';
            }
            $mime = '';
            if (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo !== false) {
                    $mime = (string) finfo_file($finfo, $filePath);
                    finfo_close($finfo);
                }
            }
            $mimesOk = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
            if (!in_array($mime, $mimesOk, true)) {
                return '';
            }
            $bin = @file_get_contents($filePath);
            if (!is_string($bin) || $bin === '') {
                return '';
            }

            return 'data:' . $mime . ';base64,' . base64_encode($bin);
        } catch (\Throwable $e) {
            error_log('TeacherExamController logoEscolaDataUriParaPdf: ' . $e->getMessage());
            return '';
        }
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private function siglasMateriasPorIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $chave = 'id' . $i;
            $placeholders[] = ':' . $chave;
            $params[$chave] = $id;
        }
        try {
            $rows = $this->db->fetchAll(
                'SELECT id, sigla FROM materias WHERE id IN (' . implode(', ', $placeholders) . ')',
                $params
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $sigla = trim((string) ($row['sigla'] ?? ''));
            if ($sigla === '') {
                continue;
            }
            $out[(int) ($row['id'] ?? 0)] = $sigla;
        }

        return $out;
    }

    private function abreviarNomeMateria(string $nome): string
    {
        $mapa = [
            'arte' => 'ART',
            'artes' => 'ART',
            'biologia' => 'BIO',
            'ciencias' => 'CIE',
            'educacao fisica' => 'ED.FIS',
            'filosofia' => 'FIL',
            'fisica' => 'FIS',
            'geografia' => 'GEO',
            'historia' => 'HIS',
            'ingles' => 'ING',
            'lingua inglesa' => 'ING',
            'lingua portuguesa' => 'POR',
            'matematica' => 'MAT',
            'portugues' => 'POR',
            'quimica' => 'QUI',
            'sociologia' => 'SOC',
        ];
        $chave = mb_strtolower(trim($nome), 'UTF-8');
        $chave = preg_replace('/[áàãâä]/u', 'a', $chave) ?? $chave;
        $chave = preg_replace('/[éèêë]/u', 'e', $chave) ?? $chave;
        $chave = preg_replace('/[íìîï]/u', 'i', $chave) ?? $chave;
        $chave = preg_replace('/[óòõôö]/u', 'o', $chave) ?? $chave;
        $chave = preg_replace('/[úùûü]/u', 'u', $chave) ?? $chave;
        $chave = preg_replace('/ç/u', 'c', $chave) ?? $chave;
        $chave = preg_replace('/[^a-z0-9\s.]/u', '', $chave) ?? $chave;
        $chave = trim(preg_replace('/\s+/', ' ', $chave) ?? $chave);
        if ($chave === 'artes') {
            $chave = 'arte';
        }
        if (isset($mapa[$chave])) {
            return $mapa[$chave];
        }
        $partes = preg_split('/\s+/u', $chave) ?: [];
        $ignorar = ['de', 'da', 'do', 'das', 'dos', 'e', 'em', 'a', 'o'];
        $base = '';
        foreach ($partes as $parte) {
            if ($parte === '' || in_array($parte, $ignorar, true)) {
                continue;
            }
            $base .= mb_strtoupper(mb_substr($parte, 0, 1));
            if (mb_strlen($base) >= 3) {
                break;
            }
        }
        if (mb_strlen($base) < 2) {
            $limpo = preg_replace('/[^a-z]/', '', $chave) ?: '';
            $base = mb_strtoupper(mb_substr($limpo, 0, 3));
        }

        return $base;
    }

    /**
     * @return array<int, string>
     */
    private function materiasDoBlocoLancamento(array $bloco): array
    {
        $materias = [];
        foreach ($bloco['professores'] ?? [] as $pe) {
            $mid = (int) ($pe['materia_id'] ?? 0);
            if ($mid <= 0 || isset($materias[$mid])) {
                continue;
            }
            $materias[$mid] = (string) ($pe['materia_nome'] ?? ('Matéria #' . $mid));
        }
        asort($materias, SORT_NATURAL | SORT_FLAG_CASE);

        return $materias;
    }

    /**
     * @param array{aplicadas:int,preservadas:int} $resultado
     * @param array<string,mixed> $cruzamento
     */
    private function montarMensagemImportacaoNotas(
        array $resultado,
        array $cruzamento,
        string $rotulo,
        int $qtdArquivos
    ): string {
        $partes = [(int) $resultado['aplicadas'] . ' nota(s) ' . ($rotulo === 'ENAC' ? 'ENAC ' : '') . 'importada(s)'];
        if ($qtdArquivos > 1) {
            $partes[] = $qtdArquivos . ' arquivo(s) lido(s)';
        }
        if ((int) $resultado['preservadas'] > 0) {
            $partes[] = (int) $resultado['preservadas'] . ' nota(s) já lançada(s) foram mantidas';
        }
        if ((int) ($cruzamento['ignoradas'] ?? 0) > 0) {
            $partes[] = (int) $cruzamento['ignoradas'] . ' linha(s) ignoradas';
        }
        if ((int) ($cruzamento['nao_encontrados'] ?? 0) > 0) {
            $partes[] = (int) $cruzamento['nao_encontrados'] . ' aluno(s) do arquivo não estão neste evento';
        }
        $arquivosErro = is_array($cruzamento['arquivos_erro'] ?? null) ? $cruzamento['arquivos_erro'] : [];
        if ($arquivosErro !== []) {
            $det = [];
            foreach ($arquivosErro as $nomeArq => $qtd) {
                $det[] = $this->recortarFlashTexto((string) $nomeArq) . ' (' . (int) $qtd . ' pendência(s))';
            }
            $partes[] = 'Arquivos com pendência: ' . implode(', ', array_slice($det, 0, 5));
        }
        $mensagem = implode('. ', $partes) . '.';
        $erros = is_array($cruzamento['erros'] ?? null) ? $cruzamento['erros'] : [];
        if ($erros !== []) {
            $resto = 0;
            if (count($erros) > 6) {
                $resto = count($erros) - 6;
                $erros = array_slice($erros, 0, 6);
            }
            $mensagem .= ' ' . implode(' ', $erros);
            if ($resto > 0) {
                $mensagem .= ' E mais ' . $resto . ' aviso(s).';
            }
        }

        return $mensagem;
    }

    /**
     * @param array{aplicadas:int,preservadas?:int} $resultado
     * @param array<string,mixed> $cruzamento
     */
    private function tipoFlashImportacaoNotas(array $resultado, array $cruzamento): string
    {
        $temErro = !empty($cruzamento['erros'])
            || (int) ($cruzamento['nao_encontrados'] ?? 0) > 0
            || !empty($cruzamento['arquivos_erro']);
        if ((int) $resultado['aplicadas'] > 0 && $temErro) {
            return 'warning';
        }

        return ((int) $resultado['aplicadas'] > 0) ? 'success' : 'warning';
    }

    private function recortarFlashTexto(string $texto): string
    {
        $texto = trim($texto);
        if (mb_strlen($texto) > 40) {
            return mb_substr($texto, 0, 40) . '…';
        }

        return $texto;
    }

    /**
     * Aplica o resultado de cruzamento de importação (planilha genérica ou ENAC).
     *
     * @param array{aplicar:list<array<string,mixed>>,erros:list<string>,ignoradas:int} $cruzamento
     * @return array{aplicadas:int,preservadas:int}|null null se já redirecionou com erro
     */
    private function aplicarCruzamentoImportacaoNotas(
        int $blocoId,
        array $bloco,
        array $cruzamento,
        bool $substituir,
        string $urlVolta,
        string $origemLog
    ): ?array {
        $notasModel = new ExamBlockManualGrade();
        if (!$notasModel->tableExists()) {
            $this->setFlashMessage('Tabela de notas ainda não existe. Execute a migração SQL no banco.', 'error');
            $this->redirect($urlVolta);
            return null;
        }

        $index = $this->indexarNotasLancadasBloco(
            $notasModel->fetchTodasNotasBlocoAdmin($blocoId),
            $this->combosLancamentoNotaBloco($bloco)
        );
        $aplicar = [];
        $preservadas = 0;
        $alteraExistente = false;
        foreach ($cruzamento['aplicar'] as $item) {
            $pid = (int) $item['professor_id'];
            $mid = (int) $item['materia_id'];
            $tid = (int) $item['turma_id'];
            $aid = (int) $item['aluno_id'];
            $ant = $this->buscarNotaLancadaIndex($index, $pid, $mid, $tid, $aid, false);
            $notaAnt = null;
            if ($ant !== null && isset($ant['nota']) && $ant['nota'] !== null && $ant['nota'] !== '') {
                $notaAnt = (float) $ant['nota'];
            }
            $notaNova = (float) $item['nota'];
            if ($notaAnt !== null && abs($notaAnt - $notaNova) <= 0.0001) {
                continue;
            }
            if ($notaAnt !== null && !$substituir) {
                $preservadas++;
                continue;
            }
            if ($notaAnt !== null) {
                $alteraExistente = true;
            }
            $aplicar[] = [
                'professor_id' => $pid,
                'materia_id' => $mid,
                'turma_id' => $tid,
                'aluno_id' => $aid,
                'nota' => $notaNova,
                'observacao' => trim((string) ($ant['observacao'] ?? '')),
            ];
        }

        if ($alteraExistente && !$this->sessaoDesbloqueioLancamentoValida($blocoId)) {
            $this->setFlashMessage('Para substituir notas já lançadas, desbloqueie a edição com sua senha e importe de novo.', 'error');
            $this->redirect($urlVolta);
            return null;
        }

        $usuarioId = (int) (($this->authManager->getUser()['id'] ?? 0));
        if ($aplicar !== []) {
            $grupos = [];
            foreach ($aplicar as $item) {
                $chave = $item['professor_id'] . '_' . $item['materia_id'];
                $grupos[$chave][] = [
                    'turma_id' => $item['turma_id'],
                    'aluno_id' => $item['aluno_id'],
                    'nota' => $item['nota'],
                    'observacao' => $item['observacao'],
                ];
            }
            $this->db->beginTransaction();
            try {
                foreach ($grupos as $chave => $linhasGrupo) {
                    $partes = explode('_', (string) $chave, 2);
                    $notasModel->upsertLinhas(
                        $blocoId,
                        (int) ($partes[0] ?? 0),
                        (int) ($partes[1] ?? 0),
                        $linhasGrupo,
                        $usuarioId
                    );
                }
                $this->db->commit();
            } catch (\Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollback();
                }
                error_log('importarNotas(' . $origemLog . '): ' . $e->getMessage());
                $this->setFlashMessage(
                    str_contains($e->getMessage(), 'homologado')
                        ? $e->getMessage()
                        : 'Não foi possível importar as notas. Nenhuma alteração foi concluída.',
                    'error'
                );
                $this->redirect($urlVolta);
                return null;
            }
        }

        return [
            'aplicadas' => count($aplicar),
            'preservadas' => $preservadas,
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    private function exigirEventoLancamentoCoordenacao(int $blocoId): ?array
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'] ?? '', ['admin', 'admin_escola'], true)) {
            $this->redirectToCorrectDashboard($user['tipo'] ?? '');
            return null;
        }
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco || (($bloco['formato_evento'] ?? '') !== 'lancamento_nota')) {
            $this->setFlashMessage('Evento não encontrado ou não está em lançamento de notas.', 'error');
            $this->redirect('/admin/provas');
            return null;
        }
        if (($bloco['configuracao_nota'] ?? '') !== 'coordenacao_calcula') {
            $this->setFlashMessage('Este evento está configurado para lançamento pelo professor.', 'error');
            $this->redirect('/admin/provas/blocos/' . $blocoId . '/gerenciar');
            return null;
        }

        return $bloco;
    }

    /**
     * Alunos do evento, uma linha por vínculo de professor, matéria e turma.
     *
     * @return list<array<string,mixed>>
     */
    private function alunosPorComboLancamento(array $bloco, int $materiaIdFiltro = 0): array
    {
        $saida = [];
        $ano = (int) ($bloco['ano_letivo'] ?? 0);
        $blocoId = (int) ($bloco['id'] ?? 0);
        foreach ($this->combosLancamentoNotaBloco($bloco, $materiaIdFiltro) as $combo) {
            $alunos = $this->alunosAtivosPorTurmas(
                $combo['turma_ids'],
                $ano,
                $blocoId,
                (int) ($combo['materia_id'] ?? 0)
            );
            foreach ($alunos as $aluno) {
                $saida[] = [
                    'professor_id' => (int) ($combo['professor_id'] ?? 0),
                    'materia_id' => (int) ($combo['materia_id'] ?? 0),
                    'materia_nome' => (string) ($combo['materia_nome'] ?? ''),
                    'turma_id' => (int) ($aluno['turma_id'] ?? 0),
                    'turma_nome' => (string) ($aluno['turma_nome'] ?? ''),
                    'serie_nome' => (string) ($aluno['serie_nome'] ?? ''),
                    'aluno_id' => (int) ($aluno['id'] ?? 0),
                    'aluno_nome' => (string) ($aluno['nome'] ?? ''),
                    'codigo_aluno' => trim((string) ($aluno['codigo_aluno'] ?? '')),
                    'ra' => trim((string) ($aluno['ra'] ?? '')),
                    'transferido' => !empty($aluno['transferido']) ? 1 : 0,
                ];
            }
        }

        return $saida;
    }

    /**
     * @return list<array{professor_id:int,professor_nome:string,materia_id:int,materia_nome:string,turma_ids:array<int,int>}>
     */
    private function combosLancamentoNotaBloco(array $bloco, int $materiaIdFiltro = 0): array
    {
        $combos = [];
        foreach ($bloco['professores'] ?? [] as $pe) {
            $pid = (int) ($pe['professor_id'] ?? 0);
            $mid = (int) ($pe['materia_id'] ?? 0);
            if ($pid <= 0 || $mid <= 0) {
                continue;
            }
            if ($materiaIdFiltro > 0 && $mid !== $materiaIdFiltro) {
                continue;
            }
            $turmaIds = [];
            foreach ($pe['turmas'] ?? [] as $t) {
                $tid = is_array($t) ? (int) ($t['id'] ?? 0) : (int) $t;
                if ($tid > 0) {
                    $turmaIds[$tid] = $tid;
                }
            }
            if (empty($turmaIds)) {
                continue;
            }
            $combos[] = [
                'professor_id' => $pid,
                'professor_nome' => (string) ($pe['professor_nome'] ?? ''),
                'materia_id' => $mid,
                'materia_nome' => (string) ($pe['materia_nome'] ?? ''),
                'turma_ids' => array_values($turmaIds),
            ];
        }
        $chaves = [];
        foreach ($combos as $combo) {
            $chaves[(int) $combo['professor_id'] . '_' . (int) $combo['materia_id']] = true;
        }
        foreach ($bloco['professores'] ?? [] as $pe) {
            $mid = (int) ($pe['materia_id'] ?? 0);
            $pid = (int) ($pe['professor_id'] ?? 0);
            if ($mid <= 0 || $pid > 0) {
                continue;
            }
            if ($materiaIdFiltro > 0 && $mid !== $materiaIdFiltro) {
                continue;
            }
            $turmaIds = [];
            foreach ($pe['turmas'] ?? [] as $t) {
                $tid = is_array($t) ? (int) ($t['id'] ?? 0) : (int) $t;
                if ($tid > 0) {
                    $turmaIds[$tid] = $tid;
                }
            }
            if ($turmaIds === []) {
                continue;
            }
            $chave = '0_' . $mid;
            if (isset($chaves[$chave])) {
                foreach ($combos as $indice => $combo) {
                    if ((int) $combo['professor_id'] === 0 && (int) $combo['materia_id'] === $mid) {
                        $combos[$indice]['turma_ids'] = array_values(array_unique(array_merge(
                            $combo['turma_ids'],
                            array_values($turmaIds)
                        )));
                        break;
                    }
                }
                continue;
            }
            $chaves[$chave] = true;
            $nomeGrade = trim((string) ($pe['professor_nome'] ?? ''));
            if ($nomeGrade === '' || strcasecmp($nomeGrade, 'Coordenação') === 0) {
                $nomeGrade = $this->nomesProfessoresDaGrade($mid, array_values($turmaIds));
            }
            $combos[] = [
                'professor_id' => 0,
                'professor_nome' => $nomeGrade,
                'materia_id' => $mid,
                'materia_nome' => (string) ($pe['materia_nome'] ?? ''),
                'turma_ids' => array_values($turmaIds),
            ];
        }
        return $combos;
    }

    /**
     * Nomes dos professores da grade horária para a matéria nas turmas do evento.
     * Usado quando o vínculo é da coordenação (professor_id vazio) mas a disciplina tem docente na grade.
     *
     * @param list<int> $turmaIds
     */
    private function nomesProfessoresDaGrade(int $materiaId, array $turmaIds): string
    {
        $turmaIds = array_values(array_unique(array_filter(array_map('intval', $turmaIds), static function (int $id): bool {
            return $id > 0;
        })));
        if ($materiaId <= 0 || $turmaIds === []) {
            return '';
        }
        try {
            if (!$this->db->tableExists('grade_horaria')) {
                return '';
            }
        } catch (\Throwable $e) {
            return '';
        }

        $placeholders = [];
        $params = ['materia_id' => $materiaId];
        foreach ($turmaIds as $i => $tid) {
            $chave = 't' . $i;
            $placeholders[] = ':' . $chave;
            $params[$chave] = $tid;
        }

        try {
            $rows = $this->db->fetchAll(
                'SELECT DISTINCT p.nome
                   FROM grade_horaria g
                   INNER JOIN professores p ON p.id = g.professor_id AND p.ativo = 1
                  WHERE g.materia_id = :materia_id
                    AND g.turma_id IN (' . implode(', ', $placeholders) . ')
                    AND g.professor_id > 0
                  ORDER BY p.nome ASC',
                $params
            ) ?: [];
        } catch (\Throwable $e) {
            return '';
        }

        $nomes = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $nome = trim((string) ($row['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $nomes[$nome] = $nome;
        }

        return implode(', ', array_values($nomes));
    }

    /**
     * @param array<int, int> $turmaIds
     * @return list<array<string,mixed>>
     */
    private function alunosAtivosPorTurmas(array $turmaIds, int $anoLetivoEvento = 0, int $blocoId = 0, int $materiaId = 0): array
    {
        $turmaIds = array_values(array_filter(array_map('intval', $turmaIds), static function (int $id): bool {
            return $id > 0;
        }));
        if (empty($turmaIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($turmaIds), '?'));
        $params = $turmaIds;

        $temSexo = $this->alunosTemColuna('sexo');
        $sexoSelect = $temSexo ? 'a.sexo' : 'NULL AS sexo';

        $temChamada = $this->tabelaTenantExiste('alunos_turma_chamada');

        $chamadaSelect = 'NULL AS numero_chamada';
        $chamadaJoin = '';
        if ($temChamada) {
            $chamadaSelect = 'c.numero_chamada';
            $chamadaJoin = "LEFT JOIN alunos_turma_chamada c ON c.aluno_id = a.id AND c.turma_id = t.id
                   AND c.ano_letivo_id = COALESCE(
                     (SELECT al.id FROM ano_letivo al
                      WHERE al.ano = IF(? > 0, ?, t.ano_letivo)
                      ORDER BY al.id DESC LIMIT 1),
                     (SELECT al2.id FROM ano_letivo al2 ORDER BY al2.ano DESC LIMIT 1)
                   )";
            $params = array_merge([$anoLetivoEvento, $anoLetivoEvento], $turmaIds);
        }

        $temSerie = $this->tabelaTenantExiste('serie');
        $serieSelect = $temSerie ? 't.serie_id, s.nome AS serie_nome' : 'NULL AS serie_id, NULL AS serie_nome';
        $serieJoin = $temSerie ? 'LEFT JOIN serie s ON s.id = t.serie_id' : '';
        $raSelect = $this->alunosTemColuna('ra') ? 'a.ra' : 'NULL AS ra';
        $codigoSelect = $this->alunosTemColuna('codigo_aluno') ? 'a.codigo_aluno' : 'NULL AS codigo_aluno';
        $campos = "a.id, a.nome, a.ativo, {$raSelect}, {$codigoSelect}, t.id AS turma_id, t.nome AS turma_nome,
                    {$serieSelect}, {$sexoSelect}, {$chamadaSelect}";

        $temMatricula = $this->tabelaTenantExiste('matricula');
        $temStatusAluno = $this->alunosTemColuna('status');
        if ($temStatusAluno) {
            $campos .= ', a.status';
        }

        if ($temMatricula) {
            $camposComTransferido = $campos . ",
                    CASE
                        WHEN EXISTS (
                            SELECT 1 FROM matricula ma
                            WHERE ma.aluno_id = a.id
                              AND ma.turma_id = t.id
                              AND ma.status = 'ativa'
                              AND ma.data_saida IS NULL
                        ) THEN 0
                        WHEN EXISTS (
                            SELECT 1 FROM matricula mt
                            WHERE mt.aluno_id = a.id
                              AND mt.turma_id = t.id
                              AND mt.status = 'transferido'
                        ) THEN 1
                        ELSE 0
                    END AS transferido";
            $condVisivel = AlunoLancamentoNotaHelper::sqlCondicaoAlunoVisivel('a', 't', true);
            $rows = $this->db->fetchAll(
                "SELECT DISTINCT {$camposComTransferido}
                 FROM turmas t
                 INNER JOIN alunos a ON (
                     a.turma_id = t.id
                     OR EXISTS (
                         SELECT 1 FROM matricula m
                         WHERE m.aluno_id = a.id
                           AND m.turma_id = t.id
                           AND m.status IN ('ativa', 'transferido')
                           AND (m.status <> 'ativa' OR m.data_saida IS NULL)
                     )
                 )
                 {$serieJoin}
                 {$chamadaJoin}
                 WHERE t.id IN ($placeholders)
                   AND {$condVisivel}
                 ORDER BY t.nome ASC, a.nome ASC",
                $params
            );
            return $this->restringirAlunosConvocados(
                $this->travarPorDataDaAvaliacao($this->filtrarAlunosLancamentoNota(is_array($rows) ? $rows : []), $blocoId),
                $blocoId,
                $materiaId
            );
        }

        $rows = $this->db->fetchAll(
            "SELECT {$campos}, 0 AS transferido
             FROM alunos a
             INNER JOIN turmas t ON t.id = a.turma_id
             {$serieJoin}
             {$chamadaJoin}
             WHERE t.id IN ($placeholders)
               AND (a.ativo = 1 OR a.ativo IS NULL)
             ORDER BY t.nome ASC, a.nome ASC",
            $params
        );
        return $this->restringirAlunosConvocados(
            $this->filtrarAlunosLancamentoNota(is_array($rows) ? $rows : []),
            $blocoId,
            $materiaId
        );
    }

    /**
     * Evento de recuperação com alunos marcados: o lançamento só lista esses alunos na matéria.
     * Sem linhas no evento, a turma inteira continua valendo.
     *
     * @param list<array<string,mixed>> $alunos
     * @return list<array<string,mixed>>
     */
    private function restringirAlunosConvocados(array $alunos, int $blocoId, int $materiaId = 0): array
    {
        if ($blocoId <= 0 || $alunos === []) {
            return $alunos;
        }
        try {
            $convocados = (new \App\Modulos\EventosAvaliativos\Models\EventoAvaliativo())->convocadosDoBloco($blocoId, $materiaId);
        } catch (\Throwable $e) {
            return $alunos;
        }
        if (empty($convocados['restringe'])) {
            return $alunos;
        }
        $permitidos = array_fill_keys($convocados['alunos'] ?? [], true);
        return array_values(array_filter($alunos, static function ($aluno) use ($permitidos): bool {
            return is_array($aluno) && isset($permitidos[(int) ($aluno['id'] ?? 0)]);
        }));
    }

    /**
     * Indexa notas por chave completa e por matéria+turma+aluno.
     * O índice por matéria cobre notas gravadas com professor_id antigo/zerado após troca de vínculo.
     *
     * @param list<array<string,mixed>> $existentes
     * @return array{por_chave:array<string,array<string,mixed>>,por_materia_aluno:array<string,array<string,mixed>>}
     */
    private function indexarNotasLancadasBloco(array $existentes, array $combos): array
    {
        $docentes = [];
        foreach ($combos as $combo) {
            foreach ($combo['turma_ids'] as $tid) {
                $docentes[$combo['materia_id']][$tid][$combo['professor_id']] = true;
            }
        }
        $porChave = [];
        $porMateriaAluno = [];
        foreach ($existentes as $ln) {
            $pid = (int) ($ln['professor_id'] ?? 0);
            $mid = (int) ($ln['materia_id'] ?? 0);
            $tid = (int) ($ln['turma_id'] ?? 0);
            $aid = (int) ($ln['aluno_id'] ?? 0);
            if ($mid <= 0 || $tid <= 0 || $aid <= 0) {
                continue;
            }
            $k = $pid . '_' . $mid . '_' . $tid . '_' . $aid;
            $porChave[$k] = $ln;
            // Só reaproveita um lançamento antigo quando existe um único docente de destino.
            $vinculados = $docentes[$mid][$tid] ?? [];
            if (count($vinculados) !== 1 || isset($vinculados[$pid])) {
                continue;
            }
            $km = $mid . '_' . $tid . '_' . $aid;
            $temNota = (($ln['nota'] ?? null) !== null && ($ln['nota'] ?? '') !== '');
            if (!isset($porMateriaAluno[$km])) {
                $porMateriaAluno[$km] = $ln;
                continue;
            }
            $atualTem = (($porMateriaAluno[$km]['nota'] ?? null) !== null && ($porMateriaAluno[$km]['nota'] ?? '') !== '');
            if ($temNota && !$atualTem) {
                $porMateriaAluno[$km] = $ln;
            }
        }

        return [
            'por_chave' => $porChave,
            'por_materia_aluno' => $porMateriaAluno,
        ];
    }

    /**
     * Busca nota do vínculo; se não achar pela chave exata, usa matéria+turma+aluno.
     *
     * @param array{por_chave:array<string,array<string,mixed>>,por_materia_aluno:array<string,array<string,mixed>>} $index
     * @return array<string,mixed>|null
     */
    private function buscarNotaLancadaIndex(array &$index, int $pid, int $mid, int $tid, int $aid, bool $consumir = false): ?array
    {
        if ($mid <= 0 || $tid <= 0 || $aid <= 0) {
            return null;
        }
        $k = $pid . '_' . $mid . '_' . $tid . '_' . $aid;
        $ln = $index['por_chave'][$k] ?? null;
        if ($ln === null) {
            $km = $mid . '_' . $tid . '_' . $aid;
            $ln = $index['por_materia_aluno'][$km] ?? null;
        }
        if ($ln === null) {
            return null;
        }
        if ($consumir) {
            $pidReal = (int) ($ln['professor_id'] ?? 0);
            $midReal = (int) ($ln['materia_id'] ?? 0);
            $tidReal = (int) ($ln['turma_id'] ?? 0);
            $aidReal = (int) ($ln['aluno_id'] ?? 0);
            unset($index['por_chave'][$pidReal . '_' . $midReal . '_' . $tidReal . '_' . $aidReal]);
            $kmReal = $midReal . '_' . $tidReal . '_' . $aidReal;
            if (isset($index['por_materia_aluno'][$kmReal])) {
                $cur = $index['por_materia_aluno'][$kmReal];
                if ((int) ($cur['professor_id'] ?? 0) === $pidReal
                    && (int) ($cur['materia_id'] ?? 0) === $midReal
                    && (int) ($cur['turma_id'] ?? 0) === $tidReal
                    && (int) ($cur['aluno_id'] ?? 0) === $aidReal
                ) {
                    unset($index['por_materia_aluno'][$kmReal]);
                }
            }
        }

        return $ln;
    }

    /**
     * Completa as notas já lançadas com série, número de chamada e sexo para filtro e ordenação.
     *
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    private function enriquecerLinhasNotasLancadas(array $linhas, int $anoLetivoEvento): array
    {
        $turmaIds = [];
        foreach ($linhas as $ln) {
            $tid = (int) ($ln['turma_id'] ?? 0);
            if ($tid > 0) {
                $turmaIds[$tid] = $tid;
            }
        }
        $ids = array_values($turmaIds);
        $metaPorAluno = [];
        foreach ($this->alunosAtivosPorTurmas($ids, $anoLetivoEvento) as $al) {
            $k = (int) ($al['turma_id'] ?? 0) . '_' . (int) ($al['id'] ?? 0);
            $metaPorAluno[$k] = $al;
        }
        $seriePorTurma = $this->seriesPorTurma($ids);
        foreach ($linhas as &$ln) {
            $tid = (int) ($ln['turma_id'] ?? 0);
            $k = $tid . '_' . (int) ($ln['aluno_id'] ?? 0);
            $meta = $metaPorAluno[$k] ?? [];
            $serieTurma = $seriePorTurma[$tid] ?? ['serie_id' => 0, 'serie_nome' => ''];
            $serieId = (int) ($meta['serie_id'] ?? 0);
            $serieNome = (string) ($meta['serie_nome'] ?? '');
            if ($serieId <= 0) {
                $serieId = (int) ($serieTurma['serie_id'] ?? 0);
                $serieNome = (string) ($serieTurma['serie_nome'] ?? '');
            }
            $ln['serie_id'] = $serieId;
            $ln['serie_nome'] = $serieNome;
            $ln['numero_chamada'] = (int) ($meta['numero_chamada'] ?? 0);
            $ln['sexo'] = (string) ($meta['sexo'] ?? '');
        }
        unset($ln);

        return $linhas;
    }

    /**
     * Série de cada turma, para o filtro continuar valendo mesmo se o aluno saiu da lista de ativos.
     *
     * @param list<int> $turmaIds
     * @return array<int, array{serie_id:int,serie_nome:string}>
     */
    private function seriesPorTurma(array $turmaIds): array
    {
        $turmaIds = array_values(array_filter(array_map('intval', $turmaIds), static function (int $id): bool {
            return $id > 0;
        }));
        if ($turmaIds === [] || !$this->tabelaTenantExiste('serie')) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($turmaIds), '?'));
        $rows = $this->db->fetchAll(
            "SELECT t.id AS turma_id, t.serie_id, s.nome AS serie_nome
             FROM turmas t
             LEFT JOIN serie s ON s.id = t.serie_id
             WHERE t.id IN ($placeholders)",
            $turmaIds
        );
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $tid = (int) ($row['turma_id'] ?? 0);
            if ($tid <= 0) {
                continue;
            }
            $out[$tid] = [
                'serie_id' => (int) ($row['serie_id'] ?? 0),
                'serie_nome' => (string) ($row['serie_nome'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string,mixed>> $alunos
     * @return list<array<string,mixed>>
     */
    /**
     * Item 7 (decisão 13): a nota de quem saiu fica editável nas avaliações até a data da saída e
     * travada nas de depois. "transferido" continua sendo a marca de linha travada, lida pelas
     * telas e pelo salvamento; "rotulo_saida" leva a sigla do motivo e a data ("TR 15/05").
     *
     * @param list<array<string,mixed>> $alunos
     */
    private function travarPorDataDaAvaliacao(array $alunos, int $blocoId): array
    {
        if ($alunos === []) {
            return $alunos;
        }
        $dataProva = null;
        if ($blocoId > 0) {
            try {
                $b = $this->db->fetch('SELECT data_prova FROM provas_blocos WHERE id = :id', ['id' => $blocoId]);
                $dataProva = is_array($b) && trim((string) ($b['data_prova'] ?? '')) !== '' ? substr((string) $b['data_prova'], 0, 10) : null;
            } catch (\Throwable $e) {
                $dataProva = null;
            }
        }
        $situacao = new \App\Dominio\Pessoas\Services\SituacaoNaTurma($this->db);
        $porTurma = [];
        foreach ($alunos as $al) {
            $tid = (int) ($al['turma_id'] ?? 0);
            if ($tid > 0 && !isset($porTurma[$tid])) {
                $porTurma[$tid] = $situacao->daTurma($tid, (string) $dataProva);
            }
        }

        return self::travarPorData($alunos, $porTurma, $dataProva);
    }

    /**
     * @param list<array<string,mixed>> $alunos
     * @param array<int,array<int,array<string,mixed>>> $situacoesPorTurma turma → aluno → SituacaoNaTurma::linha
     * @return list<array<string,mixed>>
     */
    public static function travarPorData(array $alunos, array $situacoesPorTurma, ?string $dataProva): array
    {
        foreach ($alunos as $i => $al) {
            $l = $situacoesPorTurma[(int) ($al['turma_id'] ?? 0)][(int) ($al['id'] ?? 0)] ?? null;
            if ($l === null || empty($l['saiu'])) {
                continue;
            }
            $alunos[$i]['saiu'] = 1;
            $alunos[$i]['rotulo_saida'] = (string) $l['rotulo'];
            $alunos[$i]['data_saida'] = $l['data_saida'];
            // Sem data na avaliação, não há como saber se foi antes da saída: fica travada, como antes.
            $alunos[$i]['transferido'] = ($dataProva === null || $dataProva === '' || $l['travado']) ? 1 : 0;
        }

        return $alunos;
    }

    private function filtrarAlunosLancamentoNota(array $alunos): array
    {
        return AlunoLancamentoNotaHelper::filtrarAlunosExibicao($alunos, 'nome');
    }

    private function alunosTemColuna(string $coluna): bool
    {
        static $cache = [];
        if (array_key_exists($coluna, $cache)) {
            return $cache[$coluna];
        }
        try {
            $row = $this->db->fetch(
                'SELECT COUNT(*) AS n FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c',
                ['t' => 'alunos', 'c' => $coluna]
            );
            $cache[$coluna] = ((int) ($row['n'] ?? 0)) > 0;
        } catch (\Throwable $e) {
            $cache[$coluna] = false;
        }
        return $cache[$coluna];
    }

    private function tabelaTenantExiste(string $tabela): bool
    {
        static $cache = [];
        if (array_key_exists($tabela, $cache)) {
            return $cache[$tabela];
        }
        try {
            $row = $this->db->fetch(
                'SELECT COUNT(*) AS n FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t',
                ['t' => $tabela]
            );
            $cache[$tabela] = ((int) ($row['n'] ?? 0)) > 0;
        } catch (\Throwable $e) {
            $cache[$tabela] = false;
        }
        return $cache[$tabela];
    }

    /**
     * @param array<string, mixed> $origem
     * @return array{materia_id:int,professor_id:int,turma_id:int,serie_id:int,ordenar:string,pagina:int,por_pagina:int}
     */
    private function filtrosLancamentoNotasCoordenacao(array $origem): array
    {
        $materiaId = (int) ($origem['materia_id'] ?? $origem['materia_id_filtro'] ?? 0);
        $professorId = (int) ($origem['professor_id'] ?? $origem['professor_id_filtro'] ?? 0);
        $turmaId = (int) ($origem['turma_id'] ?? $origem['turma_id_filtro'] ?? 0);
        $serieId = (int) ($origem['serie_id'] ?? $origem['serie_id_filtro'] ?? 0);
        $aluno = trim((string) ($origem['aluno'] ?? $origem['aluno_filtro'] ?? ''));
        if (mb_strlen($aluno) > 120) {
            $aluno = mb_substr($aluno, 0, 120);
        }
        $ordenar = (string) ($origem['ordenar'] ?? $origem['ordenar_filtro'] ?? 'nome');
        $ordens = ['nome', 'nome_desc', 'chamada', 'chamada_desc', 'sexo'];
        if (!in_array($ordenar, $ordens, true)) {
            $ordenar = 'nome';
        }
        $pagina = max(1, (int) ($origem['pagina'] ?? $origem['page'] ?? 1));
        $porPagina = (int) ($origem['por_pagina'] ?? 40);
        if (!in_array($porPagina, [20, 40, 60, 100], true)) {
            $porPagina = 40;
        }
        return [
            'materia_id' => max(0, $materiaId),
            'professor_id' => max(0, $professorId),
            'turma_id' => max(0, $turmaId),
            'serie_id' => max(0, $serieId),
            'aluno' => $aluno,
            'ordenar' => $ordenar,
            'pagina' => $pagina,
            'por_pagina' => $porPagina,
        ];
    }

    /**
     * @param array{materia_id?:int,professor_id?:int,turma_id?:int,serie_id?:int,aluno?:string,ordenar?:string,pagina?:int,por_pagina?:int} $filtros
     */
    private function urlLancamentoNotasCoordenacao(int $blocoId, array $filtros = []): string
    {
        $qs = http_build_query(array_filter([
            'materia_id' => !empty($filtros['materia_id']) ? (int) $filtros['materia_id'] : null,
            'professor_id' => !empty($filtros['professor_id']) ? (int) $filtros['professor_id'] : null,
            'turma_id' => !empty($filtros['turma_id']) ? (int) $filtros['turma_id'] : null,
            'serie_id' => !empty($filtros['serie_id']) ? (int) $filtros['serie_id'] : null,
            'aluno' => trim((string) ($filtros['aluno'] ?? '')) !== '' ? trim((string) $filtros['aluno']) : null,
            'ordenar' => (($filtros['ordenar'] ?? 'nome') !== 'nome') ? (string) $filtros['ordenar'] : null,
            'pagina' => (!empty($filtros['pagina']) && (int) $filtros['pagina'] > 1) ? (int) $filtros['pagina'] : null,
            'por_pagina' => (!empty($filtros['por_pagina']) && (int) $filtros['por_pagina'] !== 40)
                ? (int) $filtros['por_pagina']
                : null,
        ], static function ($v) {
            return $v !== null && $v !== '';
        }));
        $path = '/admin/provas/blocos/' . $blocoId . '/lancar-notas-coordenacao';
        return $qs !== '' ? $path . '?' . $qs : $path;
    }

    private function sessaoDesbloqueioLancamentoValida(int $blocoId): bool
    {
        if ($blocoId <= 0) {
            return false;
        }
        $mapa = $_SESSION['lancamento_notas_desbloqueado'] ?? [];
        if (!is_array($mapa)) {
            return false;
        }
        $quando = (int) ($mapa[$blocoId] ?? 0);
        if ($quando <= 0) {
            return false;
        }
        // 30 minutos
        if ((time() - $quando) > 1800) {
            unset($_SESSION['lancamento_notas_desbloqueado'][$blocoId]);
            return false;
        }

        return true;
    }

    private function marcarSessaoDesbloqueioLancamento(int $blocoId): void
    {
        if (!isset($_SESSION['lancamento_notas_desbloqueado']) || !is_array($_SESSION['lancamento_notas_desbloqueado'])) {
            $_SESSION['lancamento_notas_desbloqueado'] = [];
        }
        $_SESSION['lancamento_notas_desbloqueado'][$blocoId] = time();
    }

    private function verificarSenhaUsuarioLogado(array $user, string $senha): bool
    {
        $senha = trim($senha);
        if ($senha === '') {
            return false;
        }
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) {
            return false;
        }
        $row = $this->db->fetch(
            'SELECT senha_hash FROM usuarios WHERE id = :id LIMIT 1',
            ['id' => $uid]
        );
        if (!$row || empty($row['senha_hash'])) {
            return false;
        }

        return password_verify($senha, (string) $row['senha_hash']);
    }

    /**
     * Coordenação: confirma senha e libera edição de notas já lançadas nesta sessão.
     */
    public function desbloquearLancamentoNotasCoordenacao($blocoId)
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'] ?? '', ['admin', 'admin_escola'], true)) {
            echo json_encode(['success' => false, 'error' => 'Não autorizado'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $input = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        $token = (string) ($input['_token'] ?? '');
        if (!$this->verifyCsrfToken($token)) {
            echo json_encode(['success' => false, 'error' => 'Token inválido. Recarregue a página.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $blocoId = (int) $blocoId;
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco
            || (($bloco['formato_evento'] ?? '') !== 'lancamento_nota')
            || (($bloco['configuracao_nota'] ?? '') !== 'coordenacao_calcula')
        ) {
            echo json_encode(['success' => false, 'error' => 'Evento inválido para desbloqueio.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $senha = (string) ($input['senha'] ?? '');
        if (!$this->verificarSenhaUsuarioLogado($user, $senha)) {
            echo json_encode(['success' => false, 'error' => 'Senha incorreta.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $this->marcarSessaoDesbloqueioLancamento($blocoId);
        echo json_encode([
            'success' => true,
            'message' => 'Edição desbloqueada por 30 minutos.',
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param list<array<string,mixed>> $linhas
     * @return list<array<string,mixed>>
     */
    private function ordenarLinhasLancamentoCoordenacao(array $linhas, string $ordenar, bool $notaUnica): array
    {
        $sexoOrdem = ['F' => 0, 'M' => 1, 'N' => 2];
        $descNome = ($ordenar === 'nome_desc');
        $descChamada = ($ordenar === 'chamada_desc');
        $modoChamada = ($ordenar === 'chamada' || $ordenar === 'chamada_desc');
        usort($linhas, static function (array $a, array $b) use ($ordenar, $notaUnica, $sexoOrdem, $descNome, $descChamada, $modoChamada): int {
            if (!$notaUnica) {
                $cmp = strcmp((string) ($a['materia_nome'] ?? ''), (string) ($b['materia_nome'] ?? ''));
                if ($cmp !== 0) {
                    return $cmp;
                }
                $cmp = strcmp((string) ($a['professor_nome'] ?? ''), (string) ($b['professor_nome'] ?? ''));
                if ($cmp !== 0) {
                    return $cmp;
                }
            }

            $cmpTurma = strcasecmp((string) ($a['turma_nome'] ?? ''), (string) ($b['turma_nome'] ?? ''));
            $cmpNome = strcmp(
                AlunoLancamentoNotaHelper::normalizarNome((string) ($a['aluno_nome'] ?? '')),
                AlunoLancamentoNotaHelper::normalizarNome((string) ($b['aluno_nome'] ?? ''))
            );
            if ($descNome) {
                $cmpNome = -$cmpNome;
            }

            if ($modoChamada) {
                if ($cmpTurma !== 0) {
                    return $cmpTurma;
                }
                $na = (int) ($a['numero_chamada'] ?? 0);
                $nb = (int) ($b['numero_chamada'] ?? 0);
                if ($na !== $nb) {
                    if ($na <= 0) {
                        return 1;
                    }
                    if ($nb <= 0) {
                        return -1;
                    }
                    $cmp = $na <=> $nb;
                    return $descChamada ? -$cmp : $cmp;
                }
                return $cmpNome;
            }

            if ($ordenar === 'sexo') {
                $oa = $sexoOrdem[strtoupper((string) ($a['sexo'] ?? ''))] ?? 9;
                $ob = $sexoOrdem[strtoupper((string) ($b['sexo'] ?? ''))] ?? 9;
                if ($oa !== $ob) {
                    return $oa <=> $ob;
                }
                if ($cmpTurma !== 0) {
                    return $cmpTurma;
                }
                return $cmpNome;
            }

            if ($cmpTurma !== 0) {
                return $cmpTurma;
            }
            return $cmpNome;
        });
        return $linhas;
    }

    /**
     * Monta dados da tela "Gerenciar" para evento em lançamento de notas (sem fluxo de prova/questões).
     *
     * @return array<string, mixed>
     */
    private function montarDadosGerenciarLancamentoNotas(int $blocoId, array $user, array $bloco): array
    {
        $notasModel = new ExamBlockManualGrade();
        $agregados = $notasModel->fetchAgregadosPorBloco($blocoId);
        $profRows = $this->blocoModel->getProfessores($blocoId);
        $anoLetivoEvento = (int) ($bloco['ano_letivo'] ?? 0);
        // Progresso usa matéria+aluno com fallback: notas podem ter professor_id antigo após troca de vínculo.
        $indexNotas = $this->indexarNotasLancadasBloco(
            $notasModel->fetchTodasNotasBlocoAdmin($blocoId),
            $this->combosLancamentoNotaBloco($bloco)
        );

        $lancamentoPorMateria = [];
        $cntNaoIniciado = 0;
        $cntEmAndamento = 0;
        $cntConcluido = 0;
        $totalAbaixoSeis = 0;
        $totalEsperadoNotas = 0;
        $totalComNota = 0;
        $totalDisciplinas = 0;

        foreach ($profRows as $pr) {
            $pid = (int) ($pr['professor_id'] ?? 0);
            $mid = (int) ($pr['materia_id'] ?? 0);
            if ($mid <= 0) {
                continue;
            }
            $turmaIds = array_values(array_filter(array_map(static function ($t) {
                return (int) ($t['id'] ?? 0);
            }, $pr['turmas'] ?? [])));

            $alunos = !empty($turmaIds) ? $this->alunosAtivosPorTurmas($turmaIds, $anoLetivoEvento, $blocoId, $mid) : [];
            $totalEsp = count($alunos);

            $com = 0;
            $abaixo = 0;
            $soma = 0.0;
            foreach ($alunos as $al) {
                $tid = (int) ($al['turma_id'] ?? 0);
                $aid = (int) ($al['id'] ?? 0);
                $ant = $this->buscarNotaLancadaIndex($indexNotas, $pid, $mid, $tid, $aid, false);
                if ($ant === null || ($ant['nota'] ?? null) === null || ($ant['nota'] ?? '') === '') {
                    continue;
                }
                $com++;
                $notaVal = (float) $ant['nota'];
                $soma += $notaVal;
                if ($notaVal < 6) {
                    $abaixo++;
                }
            }
            $agg = [
                'com_nota' => $com,
                'media_nota' => $com > 0 ? round($soma / $com, 2) : null,
                'abaixo_seis' => $abaixo,
            ];
            // Mantém agregados SQL como referência se o fallback não achar nada e o SQL tiver contagem
            // (ex.: notas órfãs fora da lista de alunos ativos).
            if ($com <= 0) {
                $key = $pid . '_' . $mid;
                $aggSql = $agregados[$key] ?? null;
                if ($aggSql && (int) ($aggSql['com_nota'] ?? 0) > 0) {
                    $agg = $aggSql;
                    $com = (int) $agg['com_nota'];
                }
            }

            $comLimitado = $totalEsp > 0 ? min($com, $totalEsp) : $com;
            $totalAbaixoSeis += (int) $agg['abaixo_seis'];
            $totalEsperadoNotas += $totalEsp;
            $totalComNota += $comLimitado;

            if ($totalEsp <= 0) {
                $status = 'sem_alunos';
            } elseif ($com <= 0) {
                $status = 'nao_iniciado';
                $cntNaoIniciado++;
                $totalDisciplinas++;
            } elseif ($com >= $totalEsp) {
                $status = 'concluido';
                $cntConcluido++;
                $totalDisciplinas++;
            } else {
                $status = 'em_andamento';
                $cntEmAndamento++;
                $totalDisciplinas++;
            }

            $matNome = $pr['materia_nome'] ?? 'Sem matéria';
            if (!isset($lancamentoPorMateria[$matNome])) {
                $lancamentoPorMateria[$matNome] = [];
            }
            $nomeProf = trim((string) ($pr['professor_nome'] ?? ''));
            if ($nomeProf === '' || strcasecmp($nomeProf, 'Coordenação') === 0) {
                $nomeProf = $this->nomesProfessoresDaGrade($mid, $turmaIds);
            }
            $lancamentoPorMateria[$matNome][] = [
                'professor_nome' => $nomeProf,
                'professor_id' => $pid,
                'materia_id' => $mid,
                'materia_nome' => $matNome,
                'total_esperado' => $totalEsp,
                'com_nota' => $com,
                'media_nota' => $agg['media_nota'],
                'abaixo_seis' => (int) $agg['abaixo_seis'],
                'status' => $status,
                'perc' => $totalEsp > 0 ? round(100 * min($com, $totalEsp) / $totalEsp, 1) : 0.0,
            ];
        }

        $faltamLancar = max(0, $totalEsperadoNotas - $totalComNota);
        $contagem = [
            'ln_faltam' => $faltamLancar,
            'ln_lancadas' => $totalComNota,
            'ln_esperadas' => $totalEsperadoNotas,
            'ln_disciplinas_concluidas' => $cntConcluido,
            'ln_disciplinas_total' => $totalDisciplinas,
            'ln_abaixo_seis' => $totalAbaixoSeis,
            // chaves antigas (compat)
            'ln_nao_iniciado' => $cntNaoIniciado,
            'ln_em_andamento' => $cntEmAndamento,
            'ln_concluido' => $cntConcluido,
            'em_andamento' => 0,
            'enviada' => 0,
            'nao_enviada' => 0,
            'aprovada' => 0,
            'reprovada' => 0,
            'retornada' => 0,
            'nao_avaliada' => 0,
            'aprovado' => 0,
            'concluido' => 0,
        ];

        $flash = $this->getFlashMessage();

        $blocoId = (int) ($bloco['id'] ?? $blocoId);
        $tipoId = (int) ($bloco['tipo_avaliacao_id'] ?? 0);
        if ($tipoId > 0 && empty($bloco['tipo_avaliacao_nome'])) {
            try {
                $tipoRow = $this->db->fetch(
                    'SELECT nome, chave_quadro FROM provas_tipos_avaliacao
                     WHERE id = :id AND deleted_at IS NULL LIMIT 1',
                    ['id' => $tipoId]
                );
                if (is_array($tipoRow)) {
                    $bloco['tipo_avaliacao_nome'] = (string) ($tipoRow['nome'] ?? '');
                    $bloco['tipo_avaliacao_chave'] = (string) ($tipoRow['chave_quadro'] ?? '');
                }
            } catch (\Throwable $e) {
                // Catálogo opcional em tenants antigos.
            }
        }

        $rotulosMap = $this->blocoModel->rotulosQuadroPorBlocoIds([$blocoId]);
        $destinosQuadro = $rotulosMap[$blocoId] ?? [];
        if ($destinosQuadro === []) {
            $semanaNum = (int) ($bloco['semana'] ?? 0);
            $nomeBlocoLegado = trim((string) ($bloco['bloco_modelo_nome'] ?? ''));
            if ($nomeBlocoLegado !== '' || ($semanaNum >= 1 && $semanaNum <= 20)) {
                $destinosQuadro = [[
                    'bloco' => $nomeBlocoLegado,
                    'semana' => ($semanaNum >= 1 && $semanaNum <= 20) ? ('S' . $semanaNum) : '',
                ]];
            }
        }

        $turmasNomes = [];
        foreach ((array) ($bloco['turmas'] ?? []) as $turma) {
            $nomeT = trim((string) ($turma['nome'] ?? ''));
            if ($nomeT !== '') {
                $turmasNomes[$nomeT] = $nomeT;
            }
        }
        if ($turmasNomes === []) {
            foreach ((array) ($bloco['professores'] ?? []) as $prof) {
                foreach ((array) ($prof['turmas'] ?? []) as $turma) {
                    $nomeT = trim((string) ($turma['nome'] ?? ''));
                    if ($nomeT !== '') {
                        $turmasNomes[$nomeT] = $nomeT;
                    }
                }
            }
        }
        $turmasNomes = array_values($turmasNomes);
        sort($turmasNomes, SORT_NATURAL | SORT_FLAG_CASE);

        $materiasNomes = [];
        foreach ((array) ($bloco['professores'] ?? []) as $prof) {
            $nomeM = trim((string) ($prof['materia_nome'] ?? ''));
            if ($nomeM !== '') {
                $materiasNomes[$nomeM] = $nomeM;
            }
        }
        $materiasNomes = array_values($materiasNomes);
        sort($materiasNomes, SORT_NATURAL | SORT_FLAG_CASE);

        if (!class_exists('PeriodoLetivo', false)) {
            $periodoPath = dirname(__DIR__, 3) . '/Core/PeriodoLetivo.php';
            if (is_file($periodoPath)) {
                require_once $periodoPath;
            }
        }
        $anoLetivo = (int) ($bloco['ano_letivo'] ?? 0);
        $bimestre = (int) ($bloco['bimestre'] ?? 0);
        $periodoTexto = $bimestre > 0
            ? (new \App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig())->rotuloVisivel($anoLetivo, $bimestre)
            : '';

        $configNota = (string) ($bloco['configuracao_nota'] ?? '');
        $quemLanca = $configNota === 'coordenacao_calcula' ? 'Coordenação' : 'Professor';
        $formato = (string) ($bloco['formato_evento'] ?? '');
        $formatoTexto = match ($formato) {
            'lancamento_nota' => 'Lançamento de notas (sem prova com questões)',
            'online_questoes' => 'Prova online com questões',
            default => ($formato !== '' ? $formato : 'Lançamento de notas'),
        };

        $eventoDescricao = [
            'ano_letivo' => $anoLetivo,
            'bimestre' => $bimestre,
            'periodo_texto' => $periodoTexto,
            'tipo_nota' => trim((string) ($bloco['tipo_avaliacao_nome'] ?? '')),
            'tipo_chave' => trim((string) ($bloco['tipo_avaliacao_chave'] ?? '')),
            'destinos_quadro' => $destinosQuadro,
            'quem_lanca' => $quemLanca,
            'formato' => $formatoTexto,
            'nota_unica' => !empty($bloco['nota_unica_todas_materias']),
            'turmas' => $turmasNomes,
            'materias' => $materiasNomes,
            'status' => (string) ($bloco['status'] ?? ''),
            'data_prova' => (string) ($bloco['data_prova'] ?? ''),
            'hora_inicio' => (string) ($bloco['hora_inicio'] ?? ''),
            'hora_fim' => (string) ($bloco['hora_fim'] ?? ''),
            'prazo_professor' => (string) ($bloco['prazo_entrega_professor'] ?? ''),
            'criado_por' => trim((string) ($bloco['criado_por_nome'] ?? '')),
        ];

        return [
            'title' => 'Gerenciar lançamento de notas — EducaTudo',
            'user' => $user,
            'bloco' => $bloco,
            'modo_lancamento_nota' => true,
            'lancamentoPorMateria' => $lancamentoPorMateria,
            'contagem' => $contagem,
            'provasPorMateria' => [],
            'provas' => [],
            'mostrarBotaoAprovacaoFinal' => false,
            'status_filtro' => '',
            'current_page' => 'provas_blocos',
            'evento_descricao' => $eventoDescricao,
            'flash_importacao_notas' => $flash,
        ];
    }

    /**
     * Coordenação: acertos e nota de uma prova online do bloco.
     */
    public function modificarNotasOnline($blocoId, $provaId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'] ?? '', ['admin', 'admin_escola'], true)) {
            $this->redirectToCorrectDashboard($user['tipo'] ?? '');
            return;
        }

        $blocoId = (int) $blocoId;
        $provaId = (int) $provaId;
        $bloco = $this->blocoModel->findById($blocoId);
        if (!$bloco) {
            $this->redirect('/admin/provas');
            return;
        }

        try {
            $dados = (new ModificarNotaProvaOnlineService($this->db))->montar($blocoId, $provaId);
        } catch (\Exception $e) {
            error_log('modificarNotasOnline: ' . $e->getMessage());
            $this->redirect('/admin/provas/blocos/' . $blocoId . '/gerenciar');
            return;
        }

        $flash = $_SESSION['flash_modificar_nota'] ?? null;
        unset($_SESSION['flash_modificar_nota']);

        $this->viewWithLayout('admin', 'admin/exams/blocks/modificar-notas', [
            'title' => 'Modificar notas - EducaTudo',
            'user' => $user,
            'bloco' => $bloco,
            'prova' => $dados['prova'],
            'questoes' => $dados['questoes'],
            'alunos' => $dados['alunos'],
            'historico' => $dados['historico'],
            'flash' => is_array($flash) ? $flash : null,
            'csrf_token' => $this->generateCsrfToken(),
            'current_page' => 'provas_blocos',
        ]);
    }

    /**
     * Grava acertos alterados depois de senha, motivo e ciência.
     */
    public function salvarModificarNotasOnline($blocoId, $provaId)
    {
        $user = $this->authManager->getUser();
        if (!in_array($user['tipo'] ?? '', ['admin', 'admin_escola'], true)) {
            $this->json(['error' => 'Não autorizado'], 403);
        }

        $input = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        if (!$this->verifyCsrfToken((string) ($input['_token'] ?? ''))) {
            $this->json(['error' => 'Token inválido. Recarregue a página.'], 400);
        }

        $ciente = $input['ciente'] ?? false;
        if ($ciente !== true && $ciente !== 1 && $ciente !== '1') {
            $this->json(['error' => 'Confirme que está ciente de que está alterando uma nota.'], 400);
        }
        $observacao = trim((string) ($input['observacao'] ?? ''));
        if (mb_strlen($observacao) < 10) {
            $this->json(['error' => 'Descreva o motivo da alteração (mínimo de 10 caracteres).'], 400);
        }
        if (!$this->verificarSenhaUsuarioLogado($user, (string) ($input['senha'] ?? ''))) {
            $this->json(['error' => 'Senha inválida.'], 400);
        }

        try {
            $resultado = (new ModificarNotaProvaOnlineService($this->db))->aplicar(
                (int) $blocoId,
                (int) $provaId,
                is_array($input['alteracoes'] ?? null) ? $input['alteracoes'] : [],
                $user,
                $observacao,
                (string) ($input['escopo'] ?? 'manual'),
                substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)
            );
        } catch (\InvalidArgumentException $e) {
            $this->json(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            error_log('salvarModificarNotasOnline: ' . $e->getMessage());
            $this->json(['error' => 'Não foi possível salvar a alteração.'], 500);
        }

        $_SESSION['flash_modificar_nota'] = [
            'type' => 'success',
            'message' => $resultado['mensagem'],
        ];
        $this->json(['success' => true, 'message' => $resultado['mensagem']]);
    }

    /**
     * Teto da nota lançada conforme escala_max do tipo do bloco/evento
     * (com fallback da regra quando o tipo ficou no DEFAULT 10).
     */
    private function escalaMaximaDoBloco(array $bloco): float
    {
        try {
            return (new \App\Modulos\EventosAvaliativos\Services\EventoAvaliativoService())
                ->escalaMaximaDoBlocoOuEvento($bloco, true);
        } catch (\Throwable $e) {
            $tipoId = (int) ($bloco['tipo_avaliacao_id'] ?? 0);
            if ($tipoId <= 0) {
                return 10.0;
            }
            $tipo = (new ExamEvaluationType())->findById($tipoId);
            $max = (float) ($tipo['escala_max'] ?? 10);
            if ($max <= 0) {
                return 10.0;
            }
            if ($max > 100) {
                return 100.0;
            }

            return $max;
        }
    }

    /**
     * A prova está nas mãos do professor: criada e não enviada (rascunho, pendente,
     * agendada), reprovada ou retornada com observação. Enviada e aprovada não.
     * Card "Aguardando professor" do bloco = estas + professor que nem criou a prova.
     */
    public static function provaEstaComProfessor(array $prova): bool
    {
        $status = (string) ($prova['status_original'] ?? $prova['status'] ?? '');
        if ($status === 'aprovada' || in_array($status, Exam::STATUS_ENVIADA, true)) {
            return false;
        }
        return true;
    }
}

if (!class_exists('TeacherExamController', false) && class_exists(__NAMESPACE__ . '\\TeacherExamController', false)) {
    class_alias(__NAMESPACE__ . '\\TeacherExamController', 'TeacherExamController');

}
