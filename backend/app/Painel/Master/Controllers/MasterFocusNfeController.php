<?php

namespace App\Painel\Master\Controllers;

use App\Core\BaseController;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Infra\FocusRevendaConfig;
use App\Modulos\EducaFiscal\Infra\TransporteCurlFocus;

/**
 * Master — token da conta de revenda da Focus NFe (Educa Fiscal).
 *
 * GET  /master/focus-nfe          tela
 * POST /master/focus-nfe/salvar   grava o token (cifrado); em branco mantém o atual
 * POST /master/focus-nfe/testar   lista empresas na Focus para conferir o token
 * POST /master/focus-nfe/remover  apaga o token
 */
class MasterFocusNfeController extends BaseController
{
    private const SESSION_MASTER_USER_ID = 'master_user_id';
    private const VOLTAR = '/master/focus-nfe';

    public function index(): void
    {
        $this->requireMaster();
        $estado = ['configurado' => false, 'tabela' => false];
        $erro = null;
        try {
            $estado = FocusRevendaConfig::estado(\Database::createMasterPdo());
        } catch (\Throwable) {
            $erro = 'Não foi possível abrir o banco master.';
        }
        if ($erro === null && !$estado['tabela']) {
            $erro = 'Execute a migration 2026_12_09_focus_nfe_master.sql no banco master.';
        }
        $this->viewWithLayout('master', 'master/focus-nfe/index', [
            'title' => 'Focus NFe — Master',
            'page_title' => 'Focus NFe (Educa Fiscal)',
            'current_page' => 'focus_nfe',
            'master_nome' => $_SESSION['master_user_nome'] ?? 'Admin',
            'estado' => $estado,
            'erro_tabela' => $erro,
            'flash' => $this->getFlashMessage(),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function salvar(): void
    {
        $this->postMaster();
        $token = trim((string) ($_POST['token_revenda'] ?? ''));
        if ($token === '') {
            $this->voltar('Nenhum token informado. O token atual foi mantido.', 'info');
        }
        try {
            $master = \Database::createMasterPdo();
            FocusRevendaConfig::salvar($master, $token);
            [$ok, $msg] = $this->testar($token);
            FocusRevendaConfig::registrarTeste($master, $ok, $msg);
        } catch (\InvalidArgumentException $e) {
            $this->voltar($e->getMessage(), 'error');
        } catch (\Throwable) {
            $this->voltar('Não foi possível gravar o token. A migration do banco master foi aplicada?', 'error');
        }
        $this->voltar('Token gravado. ' . $msg, $ok ? 'success' : 'error');
    }

    public function testarAcesso(): void
    {
        $this->postMaster();
        try {
            $master = \Database::createMasterPdo();
            $token = FocusRevendaConfig::token($master);
            if ($token === '') {
                $this->voltar('Nenhum token gravado para testar.', 'error');
            }
            [$ok, $msg] = $this->testar($token);
            FocusRevendaConfig::registrarTeste($master, $ok, $msg);
        } catch (\Throwable) {
            $this->voltar('Não foi possível abrir o banco master.', 'error');
        }
        $this->voltar($msg, $ok ? 'success' : 'error');
    }

    public function remover(): void
    {
        $this->postMaster();
        try {
            FocusRevendaConfig::remover(\Database::createMasterPdo());
        } catch (\Throwable) {
            $this->voltar('Não foi possível remover o token.', 'error');
        }
        $this->voltar('Token removido. As escolas não conseguem mais cadastrar empresa na Focus até um novo token ser gravado.', 'success');
    }

    /** @return array{0:bool,1:string} */
    private function testar(string $token): array
    {
        try {
            $empresas = (new ClienteFocus(new TransporteCurlFocus()))->listarEmpresas($token);
            return [true, 'A Focus aceitou o token de revenda (' . count($empresas) . ' empresa(s) na primeira página).'];
        } catch (FiscalException $e) {
            return [false, match ($e->codigo) {
                'nao_autorizado' => 'A Focus recusou o token. Confira se é o token de REVENDA (não o de uma empresa).',
                'falha_rede' => 'A Focus não respondeu. Tente de novo em instantes.',
                default => 'A Focus devolveu erro: ' . $e->getMessage(),
            }];
        }
    }

    private function requireMaster(): void
    {
        if (empty($_SESSION[self::SESSION_MASTER_USER_ID])) {
            header('Location: ' . URL . '/master');
            exit;
        }
    }

    private function postMaster(): void
    {
        $this->requireMaster();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->verifyCsrfToken((string) ($_POST['_token'] ?? ''))) {
            $this->voltar('Sessão expirada. Recarregue a página e tente novamente.', 'error');
        }
    }

    private function voltar(string $mensagem, string $tipo): never
    {
        $this->setFlashMessage($mensagem, $tipo);
        header('Location: ' . URL . self::VOLTAR);
        exit;
    }
}
