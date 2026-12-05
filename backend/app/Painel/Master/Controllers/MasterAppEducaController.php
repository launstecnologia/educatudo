<?php

namespace App\Painel\Master\Controllers;

use App\Core\BaseController;
use App\Modulos\AppEduca\Models\AppEducaConfigModel;
use App\Modulos\AppEduca\Models\AppEducaMasterModel;
use App\Modulos\AppEduca\Models\AppEducaVinculoModel;
use App\Modulos\AppEduca\Services\AppEducaConfigService;
use App\Modulos\AppEduca\Services\AppEducaExcecao;
use App\Modulos\AppEduca\Services\AppEducaFeaturesService;

/**
 * Painel MASTER do App Educa: liga/desliga global, autoriza cada escola e define as
 * funcionalidades que o master libera. Padrão de toda escola: NÃO autorizada.
 */
final class MasterAppEducaController extends BaseController
{
    private const SESSION_MASTER_USER_ID = 'master_user_id';
    private const AVISO_MIGRATION = 'Rode as migrations 2026_12_05_app_educa_*_master.sql em /master/migrations.';

    private function requireMaster(): void
    {
        if (empty($_SESSION[self::SESSION_MASTER_USER_ID]) || (defined('TENANT_ID') && TENANT_ID)) {
            header('Location: ' . URL . '/master');
            exit;
        }
    }

    private function masterUserId(): ?int
    {
        $id = (int) ($_SESSION[self::SESSION_MASTER_USER_ID] ?? 0);
        return $id > 0 ? $id : null;
    }

    private function exigirCsrf(string $voltar): void
    {
        if ($this->verifyCsrfToken($_POST['_token'] ?? '')) {
            return;
        }
        $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
        header('Location: ' . URL . $voltar);
        exit;
    }

    private function tabelasProntas(): bool
    {
        try {
            $st = AppEducaMasterModel::masterPdo()->query("SHOW TABLES LIKE 'app_educa_escolas_config'");
            return $st !== false && $st->fetchColumn() !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** @return array<string, mixed>|null */
    private function escola(int $escolaId): ?array
    {
        $st = AppEducaMasterModel::masterPdo()->prepare('SELECT id, nome, slug, dominio, ativo FROM escolas WHERE id = :id LIMIT 1');
        $st->bindValue(':id', $escolaId, \PDO::PARAM_INT);
        $st->execute();
        $linha = $st->fetch(\PDO::FETCH_ASSOC);
        return is_array($linha) ? $linha : null;
    }

    /** GET /master/app-educa */
    public function index(): void
    {
        $this->requireMaster();
        $pronto = $this->tabelasProntas();
        $config = new AppEducaConfigModel();
        $dados = [
            'title' => 'App Educa',
            'page_title' => 'App Educa',
            'current_page' => 'app_educa',
            'master_nome' => $_SESSION['master_user_nome'] ?? 'Master',
            'flash' => $this->getFlashMessage(),
            'csrf_token' => $this->generateCsrfToken(),
            'tabelas_prontas' => $pronto,
            'aviso_migration' => self::AVISO_MIGRATION,
            'catalogo' => AppEducaFeaturesService::catalogo(),
            'escolas' => [],
            'global' => [],
        ];
        if ($pronto) {
            $servicoFeatures = new AppEducaFeaturesService($config);
            $dados['escolas'] = $config->listarEscolas();
            $dados['global'] = [
                'app_ativo' => $config->obterGlobal('app_ativo', '1') === '1',
                'cadastro_aberto' => $config->obterGlobal('cadastro_aberto', '1') === '1',
                'features' => $servicoFeatures->globaisMaster(),
                'termos_versao' => $config->obterGlobal('termos_versao', '1.0'),
                'privacidade_versao' => $config->obterGlobal('privacidade_versao', '1.0'),
            ];
        }
        $this->viewWithLayout('master', 'master/app-educa/index', $dados);
    }

    /** POST /master/app-educa */
    public function salvarGlobal(): void
    {
        $this->requireMaster();
        $this->exigirCsrf('/master/app-educa');
        if (!$this->tabelasProntas()) {
            $this->setFlashMessage(self::AVISO_MIGRATION, 'error');
            header('Location: ' . URL . '/master/app-educa');
            exit;
        }
        try {
            (new AppEducaConfigService())->salvarGlobais($_POST, $this->masterUserId());
            $this->setFlashMessage('Configuração global do App Educa salva.', 'success');
        } catch (AppEducaExcecao $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        header('Location: ' . URL . '/master/app-educa');
        exit;
    }

    /** POST /master/app-educa/escolas/{id}/autorizar — atalho da listagem global */
    public function autorizarEscola($id): void
    {
        $this->requireMaster();
        $this->exigirCsrf('/master/app-educa');
        $escolaId = (int) $id;
        if ($this->escola($escolaId) === null) {
            $this->setFlashMessage('Escola não encontrada.', 'error');
        } elseif (!$this->tabelasProntas()) {
            $this->setFlashMessage(self::AVISO_MIGRATION, 'error');
        } else {
            $autoriza = ($_POST['autoriza'] ?? '') === '1';
            (new AppEducaConfigService())->autorizarPeloMaster($escolaId, $autoriza, $this->masterUserId());
            $this->setFlashMessage($autoriza ? 'App Educa autorizado para a escola.' : 'Autorização do App Educa removida.', 'success');
        }
        header('Location: ' . URL . '/master/app-educa');
        exit;
    }

    /** GET /master/escolas/{id}/aplicativos — seção do hub da escola */
    public function escolaDetalhe($id): void
    {
        $this->requireMaster();
        $escolaId = (int) $id;
        $escola = $this->escola($escolaId);
        if ($escola === null) {
            $this->setFlashMessage('Escola não encontrada.', 'error');
            header('Location: ' . URL . '/master/escolas');
            exit;
        }

        $pronto = $this->tabelasProntas();
        $configEscola = null;
        $contagem = ['ativo' => 0, 'pendente' => 0, 'revogado' => 0, 'bloqueado' => 0];
        $globais = [];
        $status = ['master_autoriza' => false, 'escola_habilita' => false, 'disponivel' => false, 'motivo' => null];
        if ($pronto) {
            $config = new AppEducaConfigModel();
            $servico = new AppEducaConfigService($config);
            $configEscola = $config->buscarEscola($escolaId);
            $status = $servico->status($configEscola);
            $contagem = (new AppEducaVinculoModel())->contarPorEscola($escolaId);
            $globais = (new AppEducaFeaturesService($config))->globaisMaster();
        }

        $dados = [
            'title' => $escola['nome'] . ' - App Educa',
            'page_title' => $escola['nome'],
            'current_page' => 'escolas',
            'current_section' => 'aplicativos',
            'section_view' => 'aplicativos',
            'master_nome' => $_SESSION['master_user_nome'] ?? 'Admin',
            'escola' => $escola,
            'escola_id' => $escolaId,
            'layout_config' => [],
            'flash' => $this->getFlashMessage(),
            'csrf_token' => $this->generateCsrfToken(),
            'tabelas_prontas' => $pronto,
            'aviso_migration' => self::AVISO_MIGRATION,
            'catalogo' => AppEducaFeaturesService::catalogo(),
            'config_escola' => $configEscola,
            'status_app' => $status,
            'contagem_vinculos' => $contagem,
            'features_globais' => $globais,
        ];

        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fragment') {
            header('Cache-Control: no-store');
            $this->view('master/escolas/detail/aplicativos', $dados);
            return;
        }
        $this->viewWithLayout('master', 'master/escolas/detail-layout', $dados);
    }

    /** POST /master/escolas/{id}/aplicativos — autorização + funcionalidades liberadas */
    public function escolaSalvar($id): void
    {
        $this->requireMaster();
        $escolaId = (int) $id;
        $voltar = '/master/escolas/' . $escolaId . '/aplicativos';
        $this->exigirCsrf($voltar);
        if ($this->escola($escolaId) === null) {
            $this->setFlashMessage('Escola não encontrada.', 'error');
            header('Location: ' . URL . '/master/escolas');
            exit;
        }
        if (!$this->tabelasProntas()) {
            $this->setFlashMessage(self::AVISO_MIGRATION, 'error');
            header('Location: ' . URL . $voltar);
            exit;
        }
        $servico = new AppEducaConfigService();
        $masterId = $this->masterUserId();
        $servico->autorizarPeloMaster($escolaId, ($_POST['master_autoriza'] ?? '') === '1', $masterId);
        $features = is_array($_POST['features'] ?? null) ? $_POST['features'] : [];
        $servico->salvarFeaturesMaster($escolaId, $features, $masterId);
        $this->setFlashMessage('Configuração do App Educa salva para a escola.', 'success');
        header('Location: ' . URL . $voltar);
        exit;
    }
}
