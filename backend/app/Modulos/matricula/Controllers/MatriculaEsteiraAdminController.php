<?php

namespace App\Modulos\Matricula\Controllers;

use App\Modulos\Matricula\Models\MatriculaAssinatura;
use App\Modulos\Matricula\Models\MatriculaInteracao;
use App\Modulos\Matricula\Services\MatriculaAgendaVisitaService;
use App\Modulos\Matricula\Services\MatriculaAprovacaoService;
use App\Modulos\Matricula\Services\MatriculaAssinaturaService;
use App\Modulos\Matricula\Services\MatriculaEfetivacaoService;
use App\Modulos\Matricula\Services\MatriculaEsteiraEstados;
use App\Modulos\Matricula\Services\MatriculaEsteiraService;
use App\Modulos\Matricula\Services\MatriculaEsteiraTelasService;
use App\Modulos\Matricula\Services\MatriculaFichaFamiliaService;
use App\Modulos\Matricula\Services\MatriculaReservaService;

/**
 * Admin — Esteira de Matrícula (Kanban, visita, aprovações, análise, contrato, efetivação).
 * Ações POST respondem JSON quando o pedido é AJAX/JSON; senão redirecionam com mensagem.
 */
if (!class_exists(__NAMESPACE__ . '\\MatriculaEsteiraAdminController', false)) {
class MatriculaEsteiraAdminController extends \App\Core\BaseController
{
    private const BASE = '/admin/matricula/esteira';

    private $auth;
    private $db;
    private MatriculaEsteiraService $esteira;

    public function __construct()
    {
        parent::__construct();
        $this->auth = new \App\Core\AuthManager();
        $this->db = \App\Core\Database::getInstance();
        $this->esteira = new MatriculaEsteiraService($this->db);

        $user = $this->auth->getUser();
        if (!$user || !in_array($user['tipo'], ['admin', 'admin_escola'], true)) {
            $this->redirect('/admin');
        }
    }

    // ── Telas ───────────────────────────────────────────────────────────────

    public function kanban(): void
    {
        if (!$this->schemaOk()) {
            return;
        }
        $filtros = MatriculaEsteiraTelasService::filtrosDaRequisicao($_GET);
        $this->viewWithLayout('admin', 'admin/matricula/esteira/kanban', $this->telas()->kanban($filtros) + [
            'title' => 'Esteira de Matrícula — EducaTudo',
            'current_page' => 'matricula_esteira',
            'user' => $this->auth->getUser(),
            'csrf_token' => $this->generateCsrfToken(),
            'status_message' => $_GET['msg'] ?? '',
            'status_type' => $_GET['status_type'] ?? '',
        ]);
    }

    public function cards(): void
    {
        if (!$this->esteira->schemaReady()) {
            $this->json(['erro' => 'Esteira não instalada. Rode a migration 2026_12_01_matricula_esteira.'], 503);
        }
        $filtros = MatriculaEsteiraTelasService::filtrosDaRequisicao($_GET);
        if (empty($filtros['encerrados'])) {
            $this->esteira->liberarFichasProntas($this->auth->getUser());
            $this->esteira->promoverFichasParaContrato($this->auth->getUser());
            $this->esteira->ocuparVagasDasMatriculas();
        }
        $this->json($this->esteira->listarCardsKanban($filtros, !empty($filtros['encerrados'])));
    }

    public function agendaListar(): void
    {
        try {
            $inicio = trim((string) ($_GET['inicio'] ?? ''));
            $ts = strtotime($inicio);
            if ($ts === false) {
                $ts = strtotime('monday this week');
            }
            $de = date('Y-m-d 00:00:00', (int) $ts);
            $ate = date('Y-m-d 00:00:00', strtotime($de . ' +7 days'));
            $agenda = new MatriculaAgendaVisitaService($this->db);
            $this->json([
                'ok' => true,
                'inicio' => $de,
                'slots' => $agenda->listar($de, $ate),
                'livres' => $agenda->listarLivres(),
            ]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        }
    }

    public function agendaAlternar(): void
    {
        $entrada = $this->entrada();
        if (!$this->csrfValido($entrada)) {
            $this->json(['ok' => false, 'erro' => 'Token de segurança inválido. Recarregue a página.'], 403);
            return;
        }
        try {
            $r = (new MatriculaAgendaVisitaService($this->db))->alternar((string) ($entrada['inicio'] ?? ''), $this->auth->getUser());
            $this->json(['ok' => true] + $r);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            error_log('[MatriculaEsteiraAdmin::agenda] ' . $e->getMessage());
            $this->json(['ok' => false, 'erro' => 'Não foi possível atualizar o horário.'], 500);
        }
    }

    public function leadStore(): void
    {
        $entrada = $this->entrada();
        if (!$this->csrfValido($entrada)) {
            $this->json(['ok' => false, 'erro' => 'Token de segurança inválido. Recarregue a página.'], 403);
            return;
        }
        try {
            $r = (new MatriculaAgendaVisitaService($this->db))->criarLead($entrada, $this->auth->getUser());
            $this->json(['ok' => true] + $r);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            error_log('[MatriculaEsteiraAdmin::lead] ' . $e->getMessage());
            $this->json(['ok' => false, 'erro' => 'Não foi possível registrar o lead.'], 500);
        }
    }

    public function leadAgendar(int $id): void
    {
        $entrada = $this->entrada();
        if (!$this->csrfValido($entrada)) {
            $this->json(['ok' => false, 'erro' => 'Token de segurança inválido. Recarregue a página.'], 403);
            return;
        }
        try {
            (new MatriculaAgendaVisitaService($this->db))->agendar((int) $id, (int) ($entrada['agenda_id'] ?? 0), $this->auth->getUser());
            $this->json(['ok' => true, 'mensagem' => 'Visita marcada. O card foi para a coluna Visita.']);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            error_log('[MatriculaEsteiraAdmin::agendar] ' . $e->getMessage());
            $this->json(['ok' => false, 'erro' => 'Não foi possível marcar a visita.'], 500);
        }
    }

    public function visitaForm(): void
    {
        // Cadastro de visita fica no offcanvas da esteira.
        $this->redirect(self::BASE . '?nova_visita=1');
    }

    public function aprovacoes(): void
    {
        if (!$this->schemaOk()) {
            return;
        }
        $this->viewWithLayout('admin', 'admin/matricula/esteira/aprovacoes', $this->telas()->aprovacoes() + [
            'title' => 'Aprovações — Esteira de Matrícula',
            'current_page' => 'matricula_esteira',
            'user' => $this->auth->getUser(),
            'csrf_token' => $this->generateCsrfToken(),
            'status_message' => $_GET['msg'] ?? '',
            'status_type' => $_GET['status_type'] ?? '',
        ]);
    }

    public function analise(int $id): void
    {
        if (!$this->schemaOk()) {
            return;
        }
        try {
            $dados = $this->telas()->analise((int) $id);
        } catch (\InvalidArgumentException $e) {
            $this->redirectComMsg(self::BASE, $e->getMessage(), 'error');
            return;
        }
        $this->viewWithLayout('admin', 'admin/matricula/esteira/analise', $dados + [
            'title' => 'Análise #' . (int) $id . ' — Esteira de Matrícula',
            'current_page' => 'matricula_esteira',
            'user' => $this->auth->getUser(),
            'csrf_token' => $this->generateCsrfToken(),
            'status_message' => $_GET['msg'] ?? '',
            'status_type' => $_GET['status_type'] ?? '',
        ]);
    }

    /** JSON com os dados completos do processo (ficha, documentos, assinaturas, aprovações, ações). */
    public function dados(int $id): void
    {
        try {
            $this->json($this->esteira->dadosAnalise((int) $id));
        } catch (\InvalidArgumentException $e) {
            $this->json(['erro' => $e->getMessage()], 404);
        }
    }

    /** JSON leve para o offcanvas do Kanban (PIX, termo e WhatsApp). */
    public function resumo(int $id): void
    {
        try {
            $this->json(['ok' => true, 'resumo' => $this->telas()->resumoOffcanvas((int) $id)]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            error_log('[MatriculaEsteiraAdmin::resumo] ' . $e->getMessage());
            $this->json(['ok' => false, 'erro' => 'Não foi possível carregar o resumo.'], 500);
        }
    }

    // ── JSON / ações ────────────────────────────────────────────────────────

    public function mover(int $id): void
    {
        $entrada = $this->entrada();
        if (!$this->csrfValido($entrada)) {
            $this->json(['ok' => false, 'erro' => 'Token de segurança inválido. Recarregue a página.'], 403);
        }
        $coluna = (string) ($entrada['coluna_destino'] ?? '');
        $status = isset($entrada['status_destino']) ? (string) $entrada['status_destino'] : null;
        try {
            $this->json($this->esteira->mover((int) $id, $coluna, $status, $this->auth->getUser()));
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            $this->json(['ok' => false, 'erro' => $e->getMessage()], 500);
        } catch (\Throwable $e) {
            error_log('[MatriculaEsteiraAdmin::mover] ' . $e->getMessage());
            $this->json(['ok' => false, 'erro' => 'Não foi possível mover o card.'], 500);
        }
    }

    public function visitaStore(): void
    {
        $entrada = $this->entrada();
        if (!$this->csrfValido($entrada)) {
            $this->falhar('Token de segurança inválido. Recarregue a página.', 403, self::BASE . '?nova_visita=1');
            return;
        }
        try {
            $r = $this->esteira->criarVisita($entrada, $this->auth->getUser());
        } catch (\InvalidArgumentException $e) {
            if ($this->querJson()) {
                $this->json(['ok' => false, 'erro' => $e->getMessage()], 422);
            }
            $this->falhar($e->getMessage(), 422, self::BASE . '?nova_visita=1');
            return;
        }
        $ids = $r['ids'] ?? [];
        $this->concluir(
            (string) ($r['mensagem'] ?? 'Visita registrada.'),
            self::BASE,
            ['id' => $ids[0] ?? null, 'ids' => $ids]
        );
    }

    public function visitaDados(int $id): void
    {
        try {
            $this->json(['ok' => true, 'visita' => $this->esteira->dadosVisita((int) $id)]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'erro' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            error_log('[MatriculaEsteiraAdmin::visitaDados] ' . $e->getMessage());
            $this->json(['ok' => false, 'erro' => 'Não foi possível carregar a visita.'], 500);
        }
    }

    public function visitaUpdate(int $id): void
    {
        $entrada = $this->entrada();
        $voltar = self::BASE;
        if (!$this->csrfValido($entrada)) {
            $this->falhar('Token de segurança inválido. Recarregue a página.', 403, $voltar);
            return;
        }
        try {
            $r = $this->esteira->atualizarVisita((int) $id, $entrada, $this->auth->getUser());
            if (($entrada['acao'] ?? '') === 'reservar') {
                $termo = (new \App\Modulos\Matricula\Services\MatriculaAssinaturaService($this->db))->enviarTermo((int) $id, $this->auth->getUser());
                $this->concluir(
                    (string) ($termo['mensagem'] ?? 'Vaga reservada.'),
                    self::BASE . '?abrir=' . (int) $id,
                    ['id' => (int) $id, 'status' => 'termo_enviado']
                );
                return;
            }
            $this->concluir((string) ($r['mensagem'] ?? 'Visita atualizada.'), $voltar, ['id' => (int) $id]);
        } catch (\Throwable $e) {
            $this->tratarErro($e, $voltar);
        }
    }

    /** Fila de aprovações: a URL leva o id do processo; decide o pedido pendente dele. */
    public function aprovarDesconto(int $id): void
    {
        $this->decidirPedidoDoProcesso((int) $id, 'aprovar');
    }

    public function recusarDesconto(int $id): void
    {
        $this->decidirPedidoDoProcesso((int) $id, 'rejeitar');
    }

    public function pendenciaAnalise(int $id): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id): string {
            $chaves = is_array($e['itens'] ?? null) ? $e['itens'] : [];
            return $this->esteira->abrirPendenciasDaAnalise((int) $id, $chaves, (string) ($e['mensagem'] ?? ''), $u)['mensagem'];
        });
    }

    /** Arquivo enviado pela família; o documento precisa ser do processo da URL. */
    public function baixarDocumento(int $id, int $documentoId): void
    {
        $doc = null;
        foreach ($this->esteira->getProcessoService()->getModel()->listarDocumentos((int) $id) as $d) {
            if ((int) $d['id'] === (int) $documentoId) {
                $doc = $d;
                break;
            }
        }
        $raiz = realpath(dirname(__DIR__, 4) . '/storage/enrollments');
        $abs = $doc ? realpath(dirname(__DIR__, 4) . '/' . ltrim((string) $doc['path'], '/')) : false;
        if (!$doc || $raiz === false || $abs === false || !str_starts_with($abs, $raiz . DIRECTORY_SEPARATOR) || !is_file($abs)) {
            $this->redirectComMsg(self::BASE . '/' . (int) $id . '/analise', 'Arquivo não encontrado.', 'error');
            return;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($abs) ?: 'application/octet-stream';
        if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) {
            $mime = 'application/octet-stream';
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="' . preg_replace('/[^a-z0-9_.-]/i', '_', (string) $doc['nome_original']) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($abs);
        exit;
    }

    public function solicitarAprovacao(int $id): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id): string {
            return (new MatriculaAprovacaoService($this->db))->solicitar(
                (int) $id,
                (string) ($e['motivo'] ?? ''),
                (string) ($e['descricao'] ?? ''),
                $u
            )['mensagem'];
        });
    }

    public function decidirAprovacao(int $aprovacaoId): void
    {
        $entrada = $this->entrada();
        $voltar = self::BASE . '/aprovacoes';
        if (!$this->csrfValido($entrada)) {
            $this->falhar('Token de segurança inválido. Recarregue a página.', 403, $voltar);
            return;
        }
        try {
            $r = (new MatriculaAprovacaoService($this->db))->decidir(
                (int) $aprovacaoId,
                (string) ($entrada['decisao'] ?? ''),
                isset($entrada['observacao']) ? (string) $entrada['observacao'] : null,
                !empty($entrada['enviar_termo']),
                !empty($entrada['encerrar']),
                $this->auth->getUser()
            );
            $this->concluir($r['mensagem'], $voltar, ['processo_id' => $r['processo_id'], 'status' => $r['status']]);
        } catch (\Throwable $e) {
            $this->tratarErro($e, $voltar);
        }
    }

    public function enviarTermo(int $id): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id): string {
            $r = (new MatriculaAssinaturaService($this->db))->enviarTermo((int) $id, $u);
            if (!empty($r['whatsapp_url'])) {
                $_SESSION['esteira_whatsapp_url'] = (string) $r['whatsapp_url'];
                $_SESSION['esteira_whatsapp_processo_id'] = (int) $id;
            }
            return (string) ($r['mensagem'] ?? 'Termo enviado.');
        });
    }

    public function marcarEntradaPaga(int $id): void
    {
        $this->acao($id, fn (array $e, ?array $u): string => (new MatriculaReservaService($this->db))->marcarEntradaPaga((int) $id, $u)['mensagem']);
    }

    public function definirFormaEntrada(int $id): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id): string {
            $canal = strtolower(trim((string) ($e['canal'] ?? '')));
            $r = (new MatriculaReservaService($this->db))->definirFormaEntrada(
                (int) $id,
                (string) ($e['forma'] ?? ''),
                $u,
                in_array($canal, ['link', 'maquininha'], true) ? $canal : null
            );
            return (string) ($r['mensagem'] ?? 'Forma de pagamento atualizada.');
        });
    }

    public function gerarPixEntrada(int $id): void
    {
        $this->acao($id, fn (array $e, ?array $u): string => (new MatriculaReservaService($this->db))->gerarPixEntrada((int) $id, $u)['mensagem']);
    }

    public function liberarFicha(int $id): void
    {
        $this->acao($id, fn (array $e, ?array $u): string => (new MatriculaFichaFamiliaService($this->db))->liberarFicha((int) $id, $u)['mensagem']);
    }

    public function abrirPendencias(int $id): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id): string {
            $itens = $e['pendencias'] ?? [];
            if (!is_array($itens)) {
                $itens = [];
            }
            if (isset($e['descricao']) && trim((string) $e['descricao']) !== '') {
                $itens[] = ['descricao' => (string) $e['descricao'], 'documento_tipo' => (string) ($e['documento_tipo'] ?? '')];
            }
            return (new MatriculaFichaFamiliaService($this->db))->abrirPendencias((int) $id, $itens, $u)['mensagem'];
        });
    }

    public function resolverPendencia(int $id, int $pendenciaId): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id, $pendenciaId): string {
            (new MatriculaFichaFamiliaService($this->db))->resolverPendencia((int) $id, (int) $pendenciaId, $u);
            return 'Pendência resolvida.';
        });
    }

    /** Análise aprovada (obrigatórios conferidos): gera o contrato e leva para contrato_em_revisao. */
    public function aprovarAnalise(int $id): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id): string {
            $conferidos = is_array($e['documentos_conferidos'] ?? null) ? $e['documentos_conferidos'] : [];
            return $this->esteira->aprovarAnalise((int) $id, $conferidos, $u)['mensagem'];
        }, self::BASE . '/' . (int) $id . '/analise');
    }

    public function gerarContrato(int $id): void
    {
        $this->acao($id, fn (array $e, ?array $u): string => $this->esteira->gerarContrato((int) $id, $u)['mensagem']);
    }

    public function enviarContrato(int $id): void
    {
        $this->acao($id, fn (array $e, ?array $u): string => (new MatriculaAssinaturaService($this->db))->enviarContrato((int) $id, $u)['mensagem']);
    }

    public function confirmarContrato(int $id): void
    {
        $this->acao($id, fn (array $e, ?array $u): string => $this->esteira->confirmarContrato((int) $id, $u));
    }

    /** Em assinado_familia, efetivar também confirma a assinatura da escola. */
    public function efetivar(int $id): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id): string {
            $proc = $this->esteira->obterProcesso((int) $id);
            if (($proc['status'] ?? '') === MatriculaEsteiraEstados::ASSINADO_FAMILIA) {
                $this->esteira->confirmarContrato((int) $id, $u);
            }
            return (new MatriculaEfetivacaoService($this->db))->efetivar((int) $id, $u)['mensagem'];
        });
    }

    public function transicionar(int $id): void
    {
        $this->acao($id, fn (array $e, ?array $u): string => $this->esteira->transicionar((int) $id, (string) ($e['status_destino'] ?? ''), $u));
    }

    public function excluir(int $id): void
    {
        $entrada = $this->entrada();
        $voltar = self::BASE;
        if (!$this->csrfValido($entrada)) {
            $this->falhar('Token de segurança inválido. Recarregue a página.', 403, $voltar);
            return;
        }
        $senha = (string) ($entrada['senha_confirmacao'] ?? '');
        unset($entrada['senha_confirmacao']);
        if ($senha === '') {
            $this->falhar('Informe sua senha para confirmar a exclusão.', 422, $voltar);
            return;
        }
        if (!$this->senhaConfereUsuarioLogado($senha)) {
            $this->falhar('Senha incorreta.', 422, $voltar);
            return;
        }
        try {
            $mensagem = $this->esteira->excluir((int) $id, $this->auth->getUser());
            $this->concluir($mensagem, $voltar, ['id' => (int) $id]);
        } catch (\Throwable $e) {
            $this->tratarErro($e, $voltar);
        }
    }

    public function encerrar(int $id): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id): string {
            $statusFinal = (string) ($e['status_final'] ?? ($e['status_destino'] ?? ''));
            $motivo = trim((string) ($e['motivo'] ?? ($e['observacao'] ?? '')));
            if ($motivo === '' && in_array($statusFinal, MatriculaEsteiraEstados::ENCERRAMENTOS_MANUAIS, true)) {
                $motivo = MatriculaEsteiraEstados::rotulo($statusFinal);
            }
            $this->esteira->encerrar((int) $id, $statusFinal, $motivo, $u);
            return 'Processo encerrado.';
        });
    }

    public function reabrir(int $id): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id): string {
            $this->esteira->reabrir((int) $id, $u);
            return 'Processo reaberto na etapa de visita.';
        });
    }

    public function atribuirResponsavel(int $id): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id): string {
            $this->esteira->atribuirResponsavel((int) $id, (int) ($e['responsavel_usuario_id'] ?? 0), $u);
            return 'Responsável atualizado.';
        });
    }

    public function interacoes(int $id): void
    {
        try {
            $this->json(['interacoes' => $this->esteira->listarInteracoes((int) $id)]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['erro' => $e->getMessage()], 404);
        }
    }

    public function registrarInteracao(int $id): void
    {
        $this->acao($id, function (array $e, ?array $u) use ($id): string {
            $this->esteira->registrarInteracao((int) $id, (string) ($e['tipo'] ?? 'nota'), (string) ($e['texto'] ?? ''), $u);
            return 'Interação registrada.';
        });
    }

    /** PDF do documento assinado ou do manifesto; a assinatura precisa ser do processo da URL. */
    public function baixarAssinatura(int $id, int $assinaturaId, string $qual): void
    {
        $model = new MatriculaAssinatura($this->db);
        $a = $model->findById((int) $assinaturaId);
        if (!$a || (int) $a['processo_id'] !== (int) $id || !in_array($qual, ['documento', 'manifesto'], true)) {
            $this->redirectComMsg(self::BASE . '/' . (int) $id . '/analise', 'Arquivo não encontrado.', 'error');
            return;
        }
        $abs = (new MatriculaAssinaturaService($this->db))->arquivoDaAssinatura($a, $qual);
        if ($abs === null) {
            $this->redirectComMsg(self::BASE . '/' . (int) $id . '/analise', 'Arquivo não encontrado.', 'error');
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $qual . '_' . (int) $assinaturaId . '.pdf"');
        header('X-Content-Type-Options: nosniff');
        readfile($abs);
        exit;
    }

    // ── Infra do controller ─────────────────────────────────────────────────

    private function telas(): MatriculaEsteiraTelasService
    {
        return new MatriculaEsteiraTelasService($this->db);
    }

    private function renderVisitaForm(array $dados, array $erros): void
    {
        $this->viewWithLayout('admin', 'admin/matricula/esteira/visita_form', $this->telas()->visitaForm($dados, $erros) + [
            'title' => 'Nova visita — Esteira de Matrícula',
            'current_page' => 'matricula_esteira',
            'user' => $this->auth->getUser(),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    private function decidirPedidoDoProcesso(int $processoId, string $decisao): void
    {
        $entrada = $this->entrada();
        $voltar = self::BASE . '/aprovacoes';
        if (!$this->csrfValido($entrada)) {
            $this->falhar('Token de segurança inválido. Recarregue a página.', 403, $voltar);
            return;
        }
        try {
            $pedido = (new \App\Modulos\Matricula\Models\MatriculaAprovacao($this->db))->pendenteDoProcesso($processoId);
            if (!$pedido) {
                throw new \InvalidArgumentException('Não há pedido de aprovação pendente para este processo.');
            }
            $r = (new MatriculaAprovacaoService($this->db))->decidir(
                (int) $pedido['id'],
                $decisao,
                (string) ($entrada['comentario'] ?? ($entrada['observacao'] ?? '')),
                !empty($entrada['enviar_termo']),
                !empty($entrada['encerrar']),
                $this->auth->getUser()
            );
            $this->concluir($r['mensagem'], $voltar, ['processo_id' => $r['processo_id'], 'status' => $r['status']]);
        } catch (\Throwable $e) {
            $this->tratarErro($e, $voltar);
        }
    }

    /** POST padrão: CSRF → ação → JSON ou redirect para a página de origem (ou a análise). */
    private function acao(int $id, callable $fn, ?string $voltarPadrao = null): void
    {
        $entrada = $this->entrada();
        $voltar = $this->urlVoltar($entrada, $voltarPadrao ?? self::BASE . '/' . (int) $id . '/analise');
        if (!$this->csrfValido($entrada)) {
            $this->falhar('Token de segurança inválido. Recarregue a página.', 403, $voltar);
            return;
        }
        try {
            $mensagem = $fn($entrada, $this->auth->getUser());
            $this->concluir($mensagem, $voltar, ['id' => (int) $id]);
        } catch (\Throwable $e) {
            $this->tratarErro($e, $voltar);
        }
    }

    private function tratarErro(\Throwable $e, string $voltar): void
    {
        if ($e instanceof \InvalidArgumentException) {
            $this->falhar($e->getMessage(), 422, $voltar);
            return;
        }
        if ($e instanceof \RuntimeException) {
            $this->falhar($e->getMessage(), 500, $voltar);
            return;
        }
        error_log('[MatriculaEsteiraAdmin] ' . get_class($e) . ': ' . $e->getMessage());
        $this->falhar('Não foi possível concluir a ação. Tente novamente.', 500, $voltar);
    }

    private function concluir(string $mensagem, string $voltar, array $extra = []): void
    {
        if ($this->querJson()) {
            $this->json(['ok' => true, 'mensagem' => $mensagem] + $extra);
        }
        $this->redirectComMsg($voltar, $mensagem, 'success');
    }

    private function falhar(string $mensagem, int $status, string $voltar): void
    {
        if ($this->querJson()) {
            $this->json(['ok' => false, 'erro' => $mensagem], $status);
        }
        $this->redirectComMsg($voltar, $mensagem, 'error');
    }

    /** $_POST ou corpo JSON (Kanban React). */
    private function entrada(): array
    {
        $tipo = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($tipo, 'application/json')) {
            $corpo = json_decode((string) file_get_contents('php://input'), true);
            return is_array($corpo) ? $corpo : [];
        }
        return $_POST;
    }

    private function csrfValido(array $entrada): bool
    {
        $token = (string) ($entrada['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        return $token !== '' && $this->verifyCsrfToken($token);
    }

    private function senhaConfereUsuarioLogado(string $senha): bool
    {
        $user = $this->auth->getUser();
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0 || $senha === '') {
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

    private function querJson(): bool
    {
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        $tipo = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        $xhr = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        return str_contains($accept, 'application/json') || str_contains($tipo, 'application/json') || $xhr === 'xmlhttprequest';
    }

    /** Campo `voltar` ou a página de origem, só dentro de /admin/matricula (evita open redirect). */
    private function urlVoltar(array $entrada, string $padrao): string
    {
        $candidatos = [(string) ($entrada['voltar'] ?? '')];
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $base = defined('URL') ? rtrim((string) URL, '/') : '';
        if ($referer !== '' && $base !== '' && str_starts_with($referer, $base . '/')) {
            $candidatos[] = (string) parse_url(substr($referer, strlen($base)), PHP_URL_PATH);
        }
        foreach ($candidatos as $voltar) {
            if ($voltar !== '' && preg_match('#^/admin/matricula(/[A-Za-z0-9_/-]*)?$#', $voltar)) {
                return $voltar;
            }
        }
        return $padrao;
    }

    private function redirectComMsg(string $url, string $msg, string $tipo): void
    {
        $sep = str_contains($url, '?') ? '&' : '?';
        $this->redirect($url . $sep . 'msg=' . rawurlencode($msg) . '&status_type=' . $tipo);
    }

    private function schemaOk(): bool
    {
        if ($this->esteira->schemaReady()) {
            return true;
        }
        $this->viewWithLayout('admin', 'admin/matricula/not_ready', [
            'title' => 'Esteira de Matrícula',
            'current_page' => 'matricula_esteira',
            'user' => $this->auth->getUser(),
        ]);
        return false;
    }
}
}

if (!class_exists('MatriculaEsteiraAdminController', false) && class_exists(__NAMESPACE__ . '\\MatriculaEsteiraAdminController', false)) {
    class_alias(__NAMESPACE__ . '\\MatriculaEsteiraAdminController', 'MatriculaEsteiraAdminController');
}
