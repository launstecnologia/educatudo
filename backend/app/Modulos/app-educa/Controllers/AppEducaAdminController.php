<?php

namespace App\Modulos\AppEduca\Controllers;

use App\Core\AuthManager;
use App\Core\BaseController;
use App\Modulos\AppEduca\Models\AppEducaConfigModel;
use App\Modulos\AppEduca\Models\AppEducaLgpdModel;
use App\Modulos\AppEduca\Models\AppEducaMasterModel;
use App\Modulos\AppEduca\Services\AppEducaConfigService;
use App\Modulos\AppEduca\Services\AppEducaConviteService;
use App\Modulos\AppEduca\Services\AppEducaExcecao;
use App\Modulos\AppEduca\Services\AppEducaFeaturesService;
use App\Modulos\AppEduca\Services\AppEducaVinculoService;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Admin da escola: habilitar o App Educa, identidade visual, funcionalidades, código/QR, convites e vínculos.
 *
 * A escola é SEMPRE a do tenant atual (TENANT_ID). A configuração mora no banco MASTER;
 * o controller só orquestra e renderiza (regras em Services).
 */
class AppEducaAdminController extends BaseController
{
    private const BASE = '/admin/configuracoes/aplicativos/app-educa';

    private AuthManager $authManager;
    private int $escolaId = 0;
    private ?int $usuarioId = null;

    public function __construct()
    {
        parent::__construct();
        $this->authManager = new AuthManager();
        if (!$this->authManager->isLoggedIn()) {
            $this->redirect('/');
        }
        $user = $this->authManager->getUser();
        $tipo = $user['tipo'] ?? '';
        if ($tipo !== 'admin' && $tipo !== 'admin_escola') {
            $this->redirect('/');
        }
        $this->usuarioId = isset($user['id']) ? (int) $user['id'] : null;
        $this->escolaId = defined('TENANT_ID') ? (int) TENANT_ID : 0;
        if ($this->escolaId <= 0) {
            http_response_code(403);
            exit('App Educa só está disponível dentro de uma escola.');
        }
    }

    // ------------------------------------------------------------------ páginas

    /** Visão geral: status, habilitar/desabilitar, código da escola e contagens. */
    public function index(): void
    {
        $dados = $this->dadosBase('App Educa');
        $config = $dados['config'];
        $codigo = $config['codigo_escola'] ?? null;
        $dados['qr_codigo'] = ($codigo !== null && $dados['status']['disponivel'])
            ? self::qrSvg('educa://vincular/escola/' . $codigo)
            : null;
        $dados['deep_link_codigo'] = $codigo !== null ? 'educa://vincular/escola/' . $codigo : null;
        $this->renderizar('index', $dados);
    }

    public function habilitar(): void
    {
        $habilita = ($_POST['habilita'] ?? '') === '1';
        try {
            (new AppEducaConfigService())->habilitarPelaEscola($this->escolaId, $habilita, $this->usuarioId);
            $this->setFlashMessage($habilita ? 'App Educa habilitado para a escola.' : 'App Educa desabilitado. Os responsáveis perdem o acesso até você habilitar de novo.', 'success');
        } catch (AppEducaExcecao $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            $this->falha('habilitar', $e);
        }
        $this->redirect(self::BASE);
    }

    public function identidade(): void
    {
        $this->renderizar('identidade', $this->dadosBase('App Educa — Identidade'));
    }

    public function salvarIdentidade(): void
    {
        if (!$this->exigirAutorizadoPeloMaster(self::BASE . '/identidade')) {
            return;
        }
        try {
            (new AppEducaConfigService())->salvarIdentidade($this->escolaId, $_POST, $this->usuarioId);
            $this->setFlashMessage('Identidade do App Educa salva.', 'success');
        } catch (AppEducaExcecao $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            $this->falha('salvarIdentidade', $e);
        }
        $this->redirect(self::BASE . '/identidade');
    }

    public function funcionalidades(): void
    {
        $dados = $this->dadosBase('App Educa — Funcionalidades');
        $features = new AppEducaFeaturesService();
        $config = $dados['config'];
        $dados['catalogo'] = AppEducaFeaturesService::catalogo();
        $dados['liberadas_master'] = $config !== null ? $features->liberadasPeloMaster($config) : [];
        $escola = is_array($config['features_escola'] ?? null) ? $config['features_escola'] : [];
        $dados['ligadas_escola'] = $escola;
        $this->renderizar('funcionalidades', $dados);
    }

    public function salvarFuncionalidades(): void
    {
        if (!$this->exigirAutorizadoPeloMaster(self::BASE . '/funcionalidades')) {
            return;
        }
        try {
            $entrada = is_array($_POST['features'] ?? null) ? $_POST['features'] : [];
            (new AppEducaConfigService())->salvarFeaturesEscola($this->escolaId, $entrada, $this->usuarioId);
            $this->setFlashMessage('Funcionalidades do App Educa salvas.', 'success');
        } catch (AppEducaExcecao $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            $this->falha('salvarFuncionalidades', $e);
        }
        $this->redirect(self::BASE . '/funcionalidades');
    }

    /** Gera um novo código. O anterior deixa de funcionar na hora. */
    public function gerarCodigo(): void
    {
        if (!$this->exigirAutorizadoPeloMaster(self::BASE)) {
            return;
        }
        try {
            (new AppEducaConfigService())->gerarCodigoEscola($this->escolaId, $this->usuarioId);
            $this->setFlashMessage('Novo código gerado. O código anterior não funciona mais.', 'success');
        } catch (\Throwable $e) {
            $this->falha('gerarCodigo', $e);
        }
        $this->redirect(self::BASE);
    }

    public function convites(): void
    {
        $dados = $this->dadosBase('App Educa — Convites');
        $dados['convites'] = [];
        if ($dados['tabelas_prontas']) {
            try {
                $dados['convites'] = (new AppEducaConviteService())->listar($this->escolaId);
            } catch (\Throwable $e) {
                $this->falha('convites', $e, false);
            }
        }
        // O convite recém-criado é mostrado uma única vez (o token não é gravado em claro).
        $novo = $_SESSION['app_educa_convite_novo'] ?? null;
        unset($_SESSION['app_educa_convite_novo']);
        $dados['convite_novo'] = is_array($novo) ? $novo : null;
        if ($dados['convite_novo'] !== null) {
            $codigo = $dados['config']['codigo_escola'] ?? null;
            $link = 'educa://vincular/convite/' . $dados['convite_novo']['token'] . ($codigo ? '?code=' . rawurlencode((string) $codigo) : '');
            $dados['convite_novo']['deep_link'] = $link;
            $dados['convite_novo']['qr'] = self::qrSvg($link);
        }
        $this->renderizar('convites', $dados);
    }

    public function criarConvite(): void
    {
        if (!$this->exigirDisponivel(self::BASE . '/convites')) {
            return;
        }
        try {
            $convite = (new AppEducaConviteService())->criar(
                $this->escolaId,
                (int) ($_POST['responsavel_id'] ?? 0),
                isset($_POST['descricao']) ? (string) $_POST['descricao'] : null,
                $this->usuarioId,
                (int) ($_POST['dias_validade'] ?? 7),
                1
            );
            $_SESSION['app_educa_convite_novo'] = [
                'token' => $convite['token'],
                'link' => $convite['link'],
                'expira_em' => $convite['expira_em'],
                'responsavel_nome' => $convite['responsavel']['nome'],
            ];
            $this->setFlashMessage('Convite criado. Copie o link ou mostre o QR agora: ele não aparece de novo.', 'success');
        } catch (AppEducaExcecao $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            $this->falha('criarConvite', $e);
        }
        $this->redirect(self::BASE . '/convites');
    }

    public function revogarConvite($id): void
    {
        try {
            $ok = (new AppEducaConviteService())->revogar($this->escolaId, (int) $id, $this->usuarioId);
            $this->setFlashMessage($ok ? 'Convite revogado.' : 'Convite não encontrado ou já encerrado.', $ok ? 'success' : 'error');
        } catch (\Throwable $e) {
            $this->falha('revogarConvite', $e);
        }
        $this->redirect(self::BASE . '/convites');
    }

    /** GET JSON: busca de responsáveis da escola para o formulário de convite. */
    public function buscarResponsaveis(): void
    {
        try {
            $lista = (new AppEducaConviteService())->buscarResponsaveis($this->escolaId, (string) ($_GET['q'] ?? ''));
            $this->json(['data' => $lista]);
        } catch (\Throwable $e) {
            $this->falha('buscarResponsaveis', $e, false);
            $this->json(['error' => ['code' => 'internal_error', 'message' => 'Falha na busca.']], 500);
        }
    }

    public function vinculos(): void
    {
        $dados = $this->dadosBase('App Educa — Vínculos');
        $dados['vinculos'] = [];
        if ($dados['tabelas_prontas']) {
            try {
                $dados['vinculos'] = (new AppEducaVinculoService())->listarDaEscola($this->escolaId);
            } catch (\Throwable $e) {
                $this->falha('vinculos', $e, false);
            }
        }
        $this->renderizar('vinculos', $dados);
    }

    public function revogarVinculo($id): void
    {
        $this->acaoVinculo((int) $id, 'revogar');
    }

    public function bloquearVinculo($id): void
    {
        $this->acaoVinculo((int) $id, 'bloquear');
    }

    public function desbloquearVinculo($id): void
    {
        $this->acaoVinculo((int) $id, 'desbloquear');
    }

    // ------------------------------------------------------------------ internos

    private function acaoVinculo(int $vinculoId, string $acao): void
    {
        try {
            $servico = new AppEducaVinculoService();
            if ($acao === 'desbloquear') {
                $ok = $servico->desbloquearPelaEscola($this->escolaId, $vinculoId, $this->usuarioId);
            } else {
                $ok = $servico->revogarPelaEscola($this->escolaId, $vinculoId, $this->usuarioId, $acao === 'bloquear');
            }
            $this->setFlashMessage($ok ? 'Vínculo atualizado.' : 'Vínculo não encontrado.', $ok ? 'success' : 'error');
        } catch (\Throwable $e) {
            $this->falha('acaoVinculo', $e);
        }
        $this->redirect(self::BASE . '/vinculos');
    }

    /** @return array<string, mixed> */
    private function dadosBase(string $titulo): array
    {
        $dados = [
            'title' => $titulo,
            'page_title' => $titulo,
            'user' => $this->authManager->getUser(),
            'current_page' => 'app-educa',
            'base_url' => URL . self::BASE,
            'csrf_token' => $this->generateCsrfToken(),
            'tabelas_prontas' => false,
            'config' => null,
            'status' => ['master_autoriza' => false, 'escola_habilita' => false, 'disponivel' => false, 'motivo' => 'App Educa ainda não configurado pelo master.'],
            'contagem' => ['ativo' => 0, 'pendente' => 0, 'revogado' => 0, 'bloqueado' => 0],
            'identidade' => [],
            'auditoria' => [],
        ];
        try {
            $pdo = AppEducaMasterModel::masterPdo();
            $st = $pdo->query("SHOW TABLES LIKE 'app_educa_escolas_config'");
            $dados['tabelas_prontas'] = $st !== false && $st->fetchColumn() !== false;
        } catch (\Throwable $e) {
            $this->falha('dadosBase', $e, false);
        }
        if (!$dados['tabelas_prontas']) {
            return $dados;
        }
        try {
            $model = new AppEducaConfigModel();
            $servico = new AppEducaConfigService($model);
            $config = $model->buscarEscola($this->escolaId);
            $dados['config'] = $config;
            $dados['status'] = $servico->status($config);
            if ($config !== null) {
                $dados['identidade'] = $servico->identidadePublica($config);
            }
            $dados['contagem'] = (new AppEducaVinculoService())->contagem($this->escolaId);
            $dados['auditoria'] = (new AppEducaLgpdModel())->auditoriaDaEscola($this->escolaId, 10);
        } catch (\Throwable $e) {
            $this->falha('dadosBase', $e, false);
        }
        return $dados;
    }

    /** @param array<string, mixed> $dados */
    private function renderizar(string $view, array $dados): void
    {
        $this->viewWithLayout('admin', 'admin/app-educa/' . $view, $dados);
    }

    /** Bloqueia ações de configuração enquanto o master não autorizou a escola. */
    private function exigirAutorizadoPeloMaster(string $voltar): bool
    {
        $config = (new AppEducaConfigModel())->buscarEscola($this->escolaId);
        if ($config === null || (int) $config['master_autoriza'] !== 1) {
            $this->setFlashMessage('O App Educa ainda não foi autorizado para esta escola. Fale com o suporte EducaTudo.', 'error');
            $this->redirect($voltar);
            return false;
        }
        return true;
    }

    /** Ações operacionais (convites) só com o app autorizado E habilitado. */
    private function exigirDisponivel(string $voltar): bool
    {
        if (!(new AppEducaConfigService())->escolaDisponivel($this->escolaId)) {
            $this->setFlashMessage('Habilite o App Educa na visão geral antes de criar convites.', 'error');
            $this->redirect($voltar);
            return false;
        }
        return true;
    }

    private function falha(string $contexto, \Throwable $e, bool $comFlash = true): void
    {
        error_log('[AppEduca][admin] ' . $contexto . ': ' . $e->getMessage());
        if ($comFlash) {
            $this->setFlashMessage('Não foi possível concluir a ação. Tente novamente.', 'error');
        }
    }

    private static function qrSvg(string $texto): ?string
    {
        try {
            $opcoes = new QROptions([
                'outputType' => QRCode::OUTPUT_MARKUP_SVG,
                'imageBase64' => true,
                'eccLevel' => QRCode::ECC_M,
                'addQuietzone' => true,
                'quietzoneSize' => 2,
            ]);
            $saida = (new QRCode($opcoes))->render($texto);
            return is_string($saida) && $saida !== '' ? $saida : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
