<?php

namespace App\Painel\Master\Controllers;

use App\Core\BaseController;
use App\Core\Database;

if (!class_exists(__NAMESPACE__ . '\\MasterBancarioController', false)) {
class MasterBancarioController extends BaseController
{
    private const SESSION_MASTER_USER_ID = 'master_user_id';

    public function index(): void
    {
        $this->exigirMaster();
        $db = Database::getInstance();
        $provedores = [];
        $mapa = [];
        $erro = null;
        try {
            $provedores = $db->fetchAll(
                'SELECT codigo, nome, adaptador, versao_contrato, habilitado
                 FROM bancario_provedores
                 ORDER BY nome'
            ) ?: [];
            $mapa = $db->fetchAll(
                'SELECT m.uuid, m.escola_id, m.ambiente, m.provedor_codigo, m.status_saude, m.certificado_expira_em
                 FROM bancario_mapa_integracoes m
                 ORDER BY m.id DESC
                 LIMIT 100'
            ) ?: [];
        } catch (\Throwable $e) {
            $erro = 'Execute as migrations bancárias do master pelo painel de migrations. Esta tela não grava segredo.';
        }

        $this->viewWithLayout('master', 'master/bancario/index', [
            'title' => 'Integração bancária — Master',
            'page_title' => 'Catálogo bancário',
            'current_page' => 'bancario',
            'master_nome' => $_SESSION['master_user_nome'] ?? 'Admin',
            'provedores' => $provedores,
            'mapa' => $mapa,
            'erro_tabela' => $erro,
            'flash' => $this->getFlashMessage(),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    public function habilitar(): void
    {
        $this->exigirMaster();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            $this->redirect('/master/bancario');
        }
        $codigo = (string) ($_POST['codigo'] ?? '');
        if (!in_array($codigo, ['banco_do_brasil', 'asaas', 'simulado'], true)) {
            $this->setFlashMessage('Instituição desconhecida.', 'error');
            $this->redirect('/master/bancario');
        }
        $habilitado = ($_POST['habilitado'] ?? '') === '1' ? 1 : 0;
        try {
            Database::getInstance()->update(
                'UPDATE bancario_provedores SET habilitado = :habilitado WHERE codigo = :codigo',
                ['habilitado' => $habilitado, 'codigo' => $codigo]
            );
            $this->setFlashMessage('Catálogo atualizado. Nenhuma credencial foi alterada.', 'success');
        } catch (\Throwable $e) {
            $this->setFlashMessage('Não foi possível atualizar o catálogo.', 'error');
        }
        $this->redirect('/master/bancario');
    }

    private function exigirMaster(): void
    {
        if (empty($_SESSION[self::SESSION_MASTER_USER_ID])) {
            $this->redirect('/master');
        }
    }
}
}
