<?php

namespace App\Painel\Master\Controllers;

use App\Core\BaseController;
use App\Infra\Services\CronJobService;

/**
 * Painel Master — agendamento dos crons (expressão, ligar/desligar, executar agora).
 */
class MasterCronController extends BaseController
{
    private const SESSION_MASTER_USER_ID = 'master_user_id';

    private function requireMaster(): void
    {
        if (empty($_SESSION[self::SESSION_MASTER_USER_ID])) {
            header('Location: ' . URL . '/master');
            exit;
        }
    }

    private function voltar(): void
    {
        header('Location: ' . URL . '/master/crons');
        exit;
    }

    public function index()
    {
        $this->requireMaster();

        $this->viewWithLayout('master', 'master/cron/index', [
            'title' => 'Crons - Painel Master',
            'page_title' => 'Crons',
            'current_page' => 'crons',
            'master_nome' => $_SESSION['master_user_nome'] ?? 'Admin',
            'tabela_ok' => CronJobService::disponivel(),
            'jobs' => CronJobService::listar(),
            'scripts_disponiveis' => CronJobService::scriptsDisponiveis(),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function logs($id)
    {
        $this->requireMaster();

        $job = CronJobService::buscar((int) $id);
        if ($job === null) {
            $_SESSION['flash_error'] = 'Cron não encontrado.';
            $this->voltar();
        }

        $this->viewWithLayout('master', 'master/cron/logs', [
            'title' => 'Logs do cron - Painel Master',
            'page_title' => 'Logs do cron',
            'current_page' => 'crons',
            'master_nome' => $_SESSION['master_user_nome'] ?? 'Admin',
            'job' => $job,
            'historico' => CronJobService::historico((int) $id),
            'log' => CronJobService::lerLog((string) $job['script']),
        ]);
    }

    public function adicionar()
    {
        $this->requireMaster();

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Sessão expirada, tente novamente.';
            $this->voltar();
        }

        $erro = CronJobService::adicionar(
            (string) ($_POST['script'] ?? ''),
            (string) ($_POST['nome'] ?? ''),
            (string) ($_POST['descricao'] ?? ''),
            (string) ($_POST['expressao'] ?? ''),
            (int) ($_POST['timeout_min'] ?? 30),
            !empty($_POST['ligar'])
        );
        if ($erro !== null) {
            $_SESSION['flash_error'] = $erro;
        } else {
            $_SESSION['flash_success'] = 'Cron cadastrado.' . (!empty($_POST['ligar']) ? '' : ' Ele está desligado: ligue quando quiser que rode.');
        }
        $this->voltar();
    }

    public function excluir($id)
    {
        $this->requireMaster();

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Sessão expirada, tente novamente.';
            $this->voltar();
        }

        $erro = CronJobService::excluir((int) $id);
        if ($erro !== null) {
            $_SESSION['flash_error'] = $erro;
        } else {
            $_SESSION['flash_success'] = 'Agendamento excluído. O arquivo do script continua no servidor.';
        }
        $this->voltar();
    }

    public function salvar($id)
    {
        $this->requireMaster();

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Sessão expirada, tente novamente.';
            $this->voltar();
        }

        $erro = CronJobService::salvar(
            (int) $id,
            (string) ($_POST['expressao'] ?? ''),
            (int) ($_POST['timeout_min'] ?? 30)
        );
        if ($erro !== null) {
            $_SESSION['flash_error'] = $erro;
        } else {
            $_SESSION['flash_success'] = 'Agendamento salvo. Vale a partir do próximo minuto.';
        }
        $this->voltar();
    }

    public function alternar($id)
    {
        $this->requireMaster();

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Sessão expirada, tente novamente.';
            $this->voltar();
        }

        if (CronJobService::alternarAtivo((int) $id)) {
            $_SESSION['flash_success'] = 'Estado do cron alterado.';
        } else {
            $_SESSION['flash_error'] = 'Não foi possível alterar o cron.';
        }
        $this->voltar();
    }

    public function executar($id)
    {
        $this->requireMaster();

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $_SESSION['flash_error'] = 'Sessão expirada, tente novamente.';
            $this->voltar();
        }

        if (CronJobService::solicitarExecucao((int) $id)) {
            $_SESSION['flash_success'] = 'Execução pedida. Roda no próximo minuto, se o cron estiver ligado.';
        } else {
            $_SESSION['flash_error'] = 'Cron desligado ou não encontrado. Ligue o cron antes de executar.';
        }
        $this->voltar();
    }
}
