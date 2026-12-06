<?php

namespace App\Painel\Master\Controllers;

use App\Core\BaseController;
use App\Core\Database;
use App\Core\Logger;
use App\Modulos\EducaMail\Services\AuditoriaService;
use App\Modulos\EducaMail\Services\ConfiguracaoMasterService;
use App\Modulos\EducaMail\Services\ControleEscolaService;
use App\Modulos\EducaMail\Services\DominioService;
use App\Modulos\EducaMail\Services\EnvioInstitucionalService;
use App\Modulos\EducaMail\Services\MonitoramentoMasterService;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use PDO;

/** Master › Configuração › Integrações › EducaMail: provedor OCI, credenciais, domínios, escolas, consumo e auditoria. */
final class MasterEducaMailController extends BaseController
{
    private const BASE = '/master/integracoes/educamail';
    private const POR_PAGINA = 10;
    private const ABAS = ['provedor', 'dominios', 'escolas', 'monitoramento', 'supressoes', 'auditoria'];

    private ?PDO $pdo = null;

    public function index(): void
    {
        if (!$this->autorizado()) {
            return;
        }
        $aba = in_array($_GET['aba'] ?? '', self::ABAS, true) ? $_GET['aba'] : 'provedor';
        $pagina = max(1, (int) ($_GET['page'] ?? 1));
        $master = $this->master();
        $cfg = new ConfiguracaoMasterService($master);
        $monitor = new MonitoramentoMasterService($master);
        $dados = ['aba' => $aba, 'provedor' => []];
        try {
            $dados['provedor'] = $cfg->provedor();
            switch ($aba) {
                case 'provedor':
                    $dados['credenciais'] = $cfg->credenciaisAtivas();
                    $dados['institucionais'] = $monitor->institucionais(10);
                    break;
                case 'dominios':
                    $dados['dominios'] = $monitor->dominios($pagina, self::POR_PAGINA);
                    $dados['pagination'] = $this->paginacao($monitor->contarDominios(), $pagina);
                    break;
                case 'escolas':
                    $busca = trim((string) ($_GET['busca'] ?? ''));
                    $controle = new ControleEscolaService($master);
                    $dados['busca'] = $busca;
                    $dados['escolas'] = $controle->listar($busca, $pagina, self::POR_PAGINA);
                    $dados['pagination'] = $this->paginacao($controle->contar($busca), $pagina);
                    break;
                case 'monitoramento':
                    $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['dia'] ?? '')) ? $_GET['dia'] : date('Y-m-d');
                    $filtros = array_intersect_key($_GET, array_flip(['acao', 'escola', 'conciliado']));
                    $dados['dia'] = $dia;
                    $dados['filtros'] = $filtros;
                    $dados['consumo'] = $monitor->consumo($dia);
                    $dados['filas'] = $monitor->filas();
                    $dados['checkpoints'] = $monitor->checkpoints();
                    $dados['eventos'] = $monitor->eventos($filtros, $pagina, self::POR_PAGINA);
                    $dados['pagination'] = $this->paginacao($monitor->contarEventos($filtros), $pagina);
                    break;
                case 'supressoes':
                    $busca = trim((string) ($_GET['email'] ?? ''));
                    $dados['busca'] = $busca;
                    $dados['supressoes'] = $monitor->supressoesGlobais($busca, $pagina, self::POR_PAGINA);
                    $dados['pagination'] = $this->paginacao($monitor->contarSupressoesGlobais($busca), $pagina);
                    break;
                case 'auditoria':
                    $dados['registros'] = AuditoriaService::listarMaster($master, $pagina, self::POR_PAGINA);
                    $dados['pagination'] = $this->paginacao(AuditoriaService::contar($master, 'master'), $pagina);
                    break;
            }
        } catch (\PDOException $e) {
            $dados['erro_tabela'] = 'Tabelas do EducaMail não encontradas no banco master. Aplique a migration 2026_12_06_educamail_master.sql em /master/migrations.';
        }
        $flash = $_SESSION['educamail_master_flash'] ?? null;
        unset($_SESSION['educamail_master_flash']);
        $this->viewWithLayout('master', 'master/educamail/index', $dados + [
            'title' => 'EducaMail — Master',
            'page_title' => 'Integrações › EducaMail',
            'current_page' => 'educamail',
            'master_nome' => $_SESSION['master_user_nome'] ?? 'Master',
            'csrf_token' => $this->generateCsrfToken(),
            'flash' => $flash,
        ]);
    }

    public function dominio($id): void
    {
        if (!$this->autorizado()) {
            return;
        }
        $master = $this->master();
        $servico = DominioService::criar($master);
        $dominio = $servico->porId((int) $id);
        if (!$dominio) {
            $this->voltar('error', 'Domínio não encontrado.', 'dominios');
            return;
        }
        $flash = $_SESSION['educamail_master_flash'] ?? null;
        unset($_SESSION['educamail_master_flash']);
        $this->viewWithLayout('master', 'master/educamail/dominio', [
            'title' => 'Domínio ' . $dominio['dominio'] . ' — EducaMail',
            'page_title' => 'Domínio ' . $dominio['dominio'],
            'current_page' => 'educamail',
            'master_nome' => $_SESSION['master_user_nome'] ?? 'Master',
            'csrf_token' => $this->generateCsrfToken(),
            'flash' => $flash,
            'dominio' => $dominio,
            'registros' => $servico->registrosDns((int) $id),
            'remetentes' => (new MonitoramentoMasterService($master))->remetentesDoDominio((int) $id),
            'escola' => $dominio['escola_id'] ? (new ControleEscolaService($master))->nomeEscola((int) $dominio['escola_id']) : null,
        ]);
    }

    public function salvarProvedor(): void
    {
        $this->acao(fn() => (new ConfiguracaoMasterService($this->master()))->salvarProvedor($_POST, $this->ator()), 'Configuração do provedor salva.', 'provedor');
    }

    public function salvarCredencial(): void
    {
        $tipo = (string) ($_POST['tipo'] ?? '');
        $this->acao(fn() => (new ConfiguracaoMasterService($this->master()))->salvarCredencial($tipo, (string) ($_POST['valor'] ?? ''), $this->ator()), 'Credencial cifrada e salva. Versões anteriores foram revogadas.', 'provedor');
    }

    public function revogarCredencial(): void
    {
        $this->acao(fn() => (new ConfiguracaoMasterService($this->master()))->revogarCredencial((string) ($_POST['tipo'] ?? ''), $this->ator()), 'Credencial revogada.', 'provedor');
    }

    public function testarApi(): void
    {
        $this->acao(fn() => (new ConfiguracaoMasterService($this->master()))->testarApi($this->ator()), '', 'provedor');
    }

    public function testarSmtp(): void
    {
        $this->acao(fn() => (new ConfiguracaoMasterService($this->master()))->testarSmtp($this->ator()), '', 'provedor');
    }

    public function testarEnvio(): void
    {
        $this->acao(fn() => (new EnvioInstitucionalService($this->master()))->testar((string) ($_POST['destino'] ?? ''), $this->ator()), '', 'provedor');
    }

    public function registrarDominio(): void
    {
        $this->acao(function () {
            $master = $this->master();
            $finalidade = ($_POST['finalidade'] ?? '') === 'marketing' ? 'marketing' : 'transacional';
            $servico = DominioService::criar($master);
            $id = $servico->registrar((string) ($_POST['dominio'] ?? ''), null, 'plataforma', $finalidade);
            AuditoriaService::master($master, $this->ator(), 'dominio_registrado', null, (string) ($_POST['dominio'] ?? ''));
            return $servico->provisionar($id);
        }, '', 'dominios');
    }

    public function provisionarDominio($id): void
    {
        $this->acao(function () use ($id) {
            AuditoriaService::master($this->master(), $this->ator(), 'dominio_provisionado', null, '#' . (int) $id);
            return DominioService::criar($this->master())->provisionar((int) $id);
        }, '', 'dominio', (int) $id);
    }

    public function verificarDominio($id): void
    {
        $this->acao(function () use ($id) {
            $r = DominioService::criar($this->master())->verificar((int) $id);
            return ['ok' => $r['pronto'], 'mensagem' => $r['pronto'] ? 'DNS e OCI verificados.' : 'Pendente: ' . implode(', ', array_keys(array_filter(['SPF' => !$r['spf']['ok'], 'DKIM' => !$r['dkim'], 'OCI ativo' => !$r['oci']]))) . '.'];
        }, '', 'dominio', (int) $id);
    }

    public function ativarDominio($id): void
    {
        $this->acao(function () use ($id) {
            $servico = DominioService::criar($this->master());
            $d = $servico->porId((int) $id) ?? throw new \InvalidArgumentException('Domínio não encontrado.');
            if ($d['escola_id'] !== null) {
                throw new \InvalidArgumentException('Domínios de escola são ativados pela própria escola após o teste.');
            }
            if ($d['estado'] !== 'pronto_teste') {
                throw new \InvalidArgumentException('Verifique o DNS antes de ativar.');
            }
            $servico->marcarAtivo((int) $id);
            AuditoriaService::master($this->master(), $this->ator(), 'dominio_ativado', null, $d['dominio']);
        }, 'Domínio da plataforma ativado.', 'dominio', (int) $id);
    }

    public function remetente($id): void
    {
        $this->acao(function () use ($id) {
            $r = DominioService::criar($this->master())->garantirRemetente((string) ($_POST['email'] ?? ''), (int) $id, null);
            AuditoriaService::master($this->master(), $this->ator(), 'remetente_aprovado', null, (string) ($_POST['email'] ?? ''));
            return $r;
        }, '', 'dominio', (int) $id);
    }

    public function salvarEscola($id): void
    {
        $this->acao(fn() => (new ControleEscolaService($this->master()))->salvar((int) $id, $_POST, $this->ator()), 'Limites da escola salvos.', 'escolas');
    }

    public function suspenderEscola($id): void
    {
        $this->acao(fn() => (new ControleEscolaService($this->master()))->suspender((int) $id, (string) ($_POST['motivo'] ?? ''), $this->ator()), 'Escola suspensa no EducaMail.', 'escolas');
    }

    public function reativarEscola($id): void
    {
        $this->acao(fn() => (new ControleEscolaService($this->master()))->reativar((int) $id, $this->ator()), 'Escola reativada no EducaMail.', 'escolas');
    }

    public function removerSupressao($id): void
    {
        $this->acao(fn() => (new MonitoramentoMasterService($this->master()))->removerSupressaoGlobal((int) $id, $this->ator()), 'Supressão global removida.', 'supressoes');
    }

    private function acao(callable $executar, string $sucesso, string $aba, ?int $dominioId = null): void
    {
        if (!$this->autorizado()) {
            return;
        }
        if (!$this->verifyCsrfToken((string) ($_POST['_token'] ?? ''))) {
            $this->voltar('error', 'Sessão expirada. Recarregue a página e tente novamente.', $aba, $dominioId);
            return;
        }
        try {
            $r = $executar();
            if (is_array($r) && isset($r['ok'])) {
                $this->voltar($r['ok'] ? 'success' : 'error', (string) ($r['mensagem'] ?? $sucesso), $aba, $dominioId);
            } else {
                $this->voltar('success', $sucesso, $aba, $dominioId);
            }
        } catch (\InvalidArgumentException $e) {
            $this->voltar('error', $e->getMessage(), $aba, $dominioId);
        } catch (\Throwable $e) {
            Logger::error('EducaMail master: ' . Sanitizador::erro($e->getMessage()), [], 'general');
            $this->voltar('error', 'Falha inesperada: ' . Sanitizador::erro($e->getMessage(), 200), $aba, $dominioId);
        }
    }

    private function voltar(string $status, string $mensagem, string $aba, ?int $dominioId = null): void
    {
        $_SESSION['educamail_master_flash'] = ['status' => $status, 'mensagem' => $mensagem];
        $this->redirect($aba === 'dominio' && $dominioId ? self::BASE . '/dominios/' . $dominioId : self::BASE . '?aba=' . $aba);
    }

    private function autorizado(): bool
    {
        if (empty($_SESSION['master_user_id'])) {
            header('Location: ' . URL . '/master');
            exit;
        }
        if (defined('TENANT_ID') && TENANT_ID) {
            http_response_code(403);
            echo 'Acesso negado.';
            return false;
        }
        return true;
    }

    private function master(): PDO
    {
        return $this->pdo ??= Database::createMasterPdo();
    }

    private function ator(): string
    {
        return 'master#' . (int) $_SESSION['master_user_id'] . ' ' . (string) ($_SESSION['master_user_nome'] ?? '');
    }

    private function paginacao(int $total, int $pagina): array
    {
        return ['total' => $total, 'per_page' => self::POR_PAGINA, 'page' => $pagina, 'total_pages' => max(1, (int) ceil($total / self::POR_PAGINA))];
    }
}
