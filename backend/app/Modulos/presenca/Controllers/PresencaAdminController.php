<?php

namespace App\Modulos\Presenca\Controllers;


use App\Modulos\Presenca\Services\PresencaAplicacaoService;
use App\Modulos\Presenca\Services\PresencaGuiaPdfService;
use App\Modulos\Presenca\Models\PresencaConfig;
use App\Modulos\Presenca\Models\PresencaEvento;
use App\Modulos\Presenca\Services\PresencaEventoService;
use App\Modulos\Presenca\Models\PresencaIdentificador;
use App\Modulos\Presenca\Models\PresencaIntegracao;

if (!class_exists(__NAMESPACE__ . '\\PresencaAdminController', false)) {
class PresencaAdminController extends \App\Controllers\Admin\AdminBaseController
{
    /** @var PresencaConfig */
    private $configModel;
    /** @var PresencaEvento */
    private $eventos;
    /** @var PresencaIntegracao */
    private $integracoes;
    /** @var PresencaIdentificador */
    private $identificadores;
    /** @var PresencaEventoService */
    private $service;
    /** @var PresencaAplicacaoService */
    private $aplicacao;

    public function __construct()
    {
        parent::__construct();
        $this->configModel = new PresencaConfig();
        $this->eventos = new PresencaEvento();
        $this->integracoes = new PresencaIntegracao();
        $this->identificadores = new PresencaIdentificador();
        $this->service = new PresencaEventoService();
        $this->aplicacao = new PresencaAplicacaoService();
    }

    public function index(): void
    {
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
        if (preg_match('#/admin/presenca/?$#', $path)) {
            $this->redirect('/admin/frequencia?' . http_build_query(array_merge($_GET, ['modo' => 'presenca'])), 301);
            return;
        }
        if (!$this->enforceAdminPermissionKey('presenca', 'visualizar', false)) {
            return;
        }
        $data = $this->dataValida((string) ($_GET['data'] ?? date('Y-m-d')));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $lista = $this->eventos->listar($data, $page, 10);
        $flash = $this->getFlashMessage();
        $total = (int) ($lista['total'] ?? 0);
        $this->viewWithLayout('admin', 'admin/presenca/index', [
            'title' => 'Frequência — Presença — EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'frequencia',
            'frequencia_modo' => 'presenca',
            'flash_message' => $flash['message'] ?? '',
            'flash_type' => $flash['type'] ?? '',
            'flash_status' => ($flash['type'] ?? '') === 'error' ? 'error' : (($flash['message'] ?? '') !== '' ? 'success' : ''),
            'schema_pronto' => $this->eventos->tabelasProntas(),
            'csrf_token' => $this->generateCsrfToken(),
            'data_filtro' => $data,
            'eventos' => $lista['rows'],
            'total' => $total,
            'page' => $page,
            'per_page' => 10,
            'total_pages' => max(1, (int) ceil($total / 10)),
            'token_gerado' => $_SESSION['presenca_token_gerado'] ?? null,
            'provedor_gerado' => $_SESSION['presenca_provedor_gerado'] ?? '',
            'nome_gerado' => $_SESSION['presenca_nome_gerado'] ?? '',
            'integracao_gerada' => (int) ($_SESSION['presenca_integracao_gerada'] ?? 0),
            'webhook_url' => rtrim((string) (defined('URL') ? URL : ''), '/') . '/api/webhooks/presenca',
        ]);
        unset(
            $_SESSION['presenca_token_gerado'],
            $_SESSION['presenca_provedor_gerado'],
            $_SESSION['presenca_nome_gerado'],
            $_SESSION['presenca_integracao_gerada']
        );
    }

    public function registrar(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'alterar', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect('/admin/presenca');
            return;
        }
        $alunoId = (int) ($_POST['aluno_id'] ?? 0);
        $tipo = (string) ($_POST['tipo'] ?? '');
        $quando = trim((string) ($_POST['ocorrido_em'] ?? ''));
        $dataRedirect = $this->dataValida(substr($quando, 0, 10) ?: date('Y-m-d'));
        $ok = false;
        try {
            if ($alunoId <= 0) {
                throw new \InvalidArgumentException('Selecione o aluno.');
            }
            if (!in_array($tipo, ['entrada', 'saida'], true)) {
                throw new \InvalidArgumentException('Informe entrada ou saída.');
            }
            try {
                $dt = $quando !== '' ? new \DateTimeImmutable($quando) : new \DateTimeImmutable('now');
            } catch (\Throwable $e) {
                throw new \InvalidArgumentException('Data e horário inválidos.');
            }
            $user = $this->auth->getUser();
            $this->service->registrar([
                'aluno_id' => $alunoId,
                'tipo' => $tipo,
                'ocorrido_em' => $dt->format('Y-m-d H:i:s'),
                'origem' => 'manual_secretaria',
                'id_externo' => 'manual:' . bin2hex(random_bytes(8)),
                'registrado_por' => isset($user['id']) ? (int) $user['id'] : null,
            ]);
            $this->setFlashMessage('Registro de ' . ($tipo === 'entrada' ? 'entrada' : 'saída') . ' aplicado nas aulas do dia.', 'success');
            $ok = true;
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            error_log('PresencaAdminController::registrar: ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível registrar a entrada/saída.', 'error');
        }
        $qs = 'data=' . urlencode($dataRedirect);
        if (!$ok) {
            $qs .= '&novo=1';
        }
        $this->redirect('/admin/presenca?' . $qs);
    }

    public function buscarAlunos(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'visualizar', true)) {
            return;
        }
        $q = (string) ($_GET['q'] ?? '');
        $this->json(['success' => true, 'alunos' => $this->service->buscarAlunos($q)]);
    }

    public function linhaDoTempo(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'visualizar', true)) {
            return;
        }
        $alunoId = (int) ($_GET['aluno_id'] ?? 0);
        $data = $this->dataValida((string) ($_GET['data'] ?? date('Y-m-d')));
        $eventos = $alunoId > 0 ? $this->eventos->doAlunoNoDia($alunoId, $data) : [];
        $aulas = $alunoId > 0 ? $this->aplicacao->aulasDoAlunoNoDia($alunoId, $data) : [];
        $this->json(['success' => true, 'eventos' => $eventos, 'aulas' => $aulas]);
    }

    public function config(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'visualizar', false)) {
            return;
        }
        $flash = $this->getFlashMessage();
        $this->viewWithLayout('admin', 'admin/presenca/config', [
            'title' => 'Configurar Presença — EducaTudo',
            'user' => $this->auth->getUser(),
            'current_page' => 'presenca',
            'flash_message' => $flash['message'] ?? '',
            'flash_type' => $flash['type'] ?? '',
            'schema_pronto' => $this->configModel->tabelasProntas(),
            'csrf_token' => $this->generateCsrfToken(),
            'config' => $this->configModel->obter(),
            'integracoes' => $this->integracoes->listar(),
            'identificadores' => $this->identificadores->listar(200),
            'token_gerado' => $_SESSION['presenca_token_gerado'] ?? null,
            'provedor_gerado' => $_SESSION['presenca_provedor_gerado'] ?? '',
            'nome_gerado' => $_SESSION['presenca_nome_gerado'] ?? '',
            'integracao_gerada' => (int) ($_SESSION['presenca_integracao_gerada'] ?? 0),
            'webhook_url' => rtrim((string) (defined('URL') ? URL : ''), '/') . '/api/webhooks/presenca',
        ]);
        unset(
            $_SESSION['presenca_token_gerado'],
            $_SESSION['presenca_provedor_gerado'],
            $_SESSION['presenca_nome_gerado'],
            $_SESSION['presenca_integracao_gerada']
        );
    }

    public function salvarConfig(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'alterar', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect('/admin/presenca/config');
            return;
        }
        try {
            $this->configModel->salvar($_POST);
            $this->setFlashMessage('Configuração salva.', 'success');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            error_log('PresencaAdminController::salvarConfig: ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível salvar a configuração.', 'error');
        }
        $this->redirect('/admin/presenca/config');
    }

    public function criarIntegracao(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'alterar', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect('/admin/presenca/config');
            return;
        }
        try {
            $criada = $this->integracoes->criar($_POST);
            $_SESSION['presenca_token_gerado'] = $criada['token'];
            $_SESSION['presenca_provedor_gerado'] = (string) ($criada['provedor'] ?? '');
            $_SESSION['presenca_nome_gerado'] = trim((string) ($_POST['nome'] ?? ''));
            $_SESSION['presenca_integracao_gerada'] = (int) ($criada['id'] ?? 0);
            $this->setFlashMessage('Integração criada. Copie o token no quadro Endpoints e credencial — ele não será exibido de novo.', 'success');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            error_log('PresencaAdminController::criarIntegracao: ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível criar a integração.', 'error');
        }
        $this->redirect('/admin/presenca/config');
    }

    public function renovarToken(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'alterar', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect('/admin/presenca/config');
            return;
        }
        try {
            $nova = $this->integracoes->renovarToken((int) ($_POST['id'] ?? 0));
            $_SESSION['presenca_token_gerado'] = $nova['token'];
            $_SESSION['presenca_provedor_gerado'] = $nova['provedor'];
            $_SESSION['presenca_nome_gerado'] = $nova['nome'];
            $_SESSION['presenca_integracao_gerada'] = (int) $nova['id'];
            $this->setFlashMessage('Token novo. Copie no quadro Endpoints e credencial — o anterior deixa de valer.', 'success');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            error_log('PresencaAdminController::renovarToken: ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível gerar um novo token.', 'error');
        }
        $this->redirect('/admin/presenca/config');
    }

    public function toggleIntegracao(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'alterar', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect('/admin/presenca/config');
            return;
        }
        $id = (int) ($_POST['id'] ?? 0);
        $ativo = (string) ($_POST['ativo'] ?? '0') === '1';
        $this->integracoes->setAtivo($id, $ativo);
        $this->setFlashMessage($ativo ? 'Integração ativada.' : 'Integração desativada.', 'success');
        $this->redirect('/admin/presenca/config');
    }

    public function criarIdentificador(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'alterar', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect('/admin/presenca/config');
            return;
        }
        try {
            $this->identificadores->criar(
                (int) ($_POST['aluno_id'] ?? 0),
                (string) ($_POST['tipo'] ?? 'cartao'),
                (string) ($_POST['valor'] ?? '')
            );
            $this->setFlashMessage('Identificador vinculado ao aluno.', 'success');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            error_log('PresencaAdminController::criarIdentificador: ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível vincular o identificador.', 'error');
        }
        $this->redirect('/admin/presenca/config');
    }

    public function excluirIdentificador(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'excluir', false)) {
            return;
        }
        if (!$this->validateCsrf((string) ($_POST['csrf_token'] ?? ''))) {
            $this->setFlashMessage('Sessão expirada. Tente novamente.', 'error');
            $this->redirect('/admin/presenca/config');
            return;
        }
        $this->identificadores->excluir((int) ($_POST['id'] ?? 0));
        $this->setFlashMessage('Identificador removido.', 'success');
        $this->redirect('/admin/presenca/config');
    }

    public function baixarPostman(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'visualizar', false)) {
            return;
        }
        $base = rtrim((string) (defined('URL') ? URL : ''), '/');
        if ($base === '') {
            $base = 'https://escola.educatudo.com.br';
        }
        $tipo = (string) (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            ? ($_POST['tipo'] ?? '')
            : ($_GET['tipo'] ?? 'collection'));
        if (!in_array($tipo, ['collection', 'ambiente', 'hml', 'hml-ambiente'], true)) {
            $tipo = 'collection';
        }
        $tokenHml = '';
        if ($tipo === 'hml' || $tipo === 'hml-ambiente') {
            if (!$this->enforceAdminPermissionKey('presenca', 'alterar', false)) {
                return;
            }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !$this->validateCsrf((string) ($_POST['csrf_token'] ?? ''))) {
                $this->setFlashMessage('Baixe a collection HML pelo botão da tela para o arquivo já vir com o token.', 'error');
                $this->redirect('/admin/presenca/config');
                return;
            }
            try {
                $tokenHml = $this->tokenHomologacao();
            } catch (\InvalidArgumentException | \RuntimeException $e) {
                $this->setFlashMessage($e->getMessage(), 'error');
                $this->redirect('/admin/presenca/config');
                return;
            } catch (\Throwable $e) {
                error_log('PresencaAdminController::baixarPostman: ' . $e->getMessage());
                $this->setFlashMessage('Não foi possível preparar o token de homologação.', 'error');
                $this->redirect('/admin/presenca/config');
                return;
            }
        }
        if ($tipo === 'ambiente' || $tipo === 'hml-ambiente') {
            $json = json_encode([
                'name' => $tipo === 'hml-ambiente' ? 'EducaTudo — Catraca HML' : 'EducaTudo — Catraca (escola)',
                'values' => $tipo === 'hml-ambiente'
                    ? [
                        ['key' => 'token', 'value' => $tokenHml, 'type' => 'secret', 'enabled' => true],
                    ]
                    : [
                        ['key' => 'base_url', 'value' => $base, 'type' => 'default', 'enabled' => true],
                        ['key' => 'token', 'value' => '', 'type' => 'secret', 'enabled' => true],
                    ],
                '_postman_variable_scope' => 'environment',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $nome = $tipo === 'hml-ambiente'
                ? 'EducaTudo-Catraca-InfoKings-HML.postman_environment.json'
                : 'EducaTudo-Catraca-InfoKings.postman_environment.json';
        } else {
            $arquivo = $tipo === 'hml'
                ? 'catraca-infokings-hml.postman_collection.json'
                : 'catraca-infokings.postman_collection.json';
            $caminho = dirname(__DIR__) . '/Resources/' . $arquivo;
            $json = is_file($caminho) ? file_get_contents($caminho) : false;
            if ($json === false) {
                $this->setFlashMessage('Collection do Postman não encontrada.', 'error');
                $this->redirect('/admin/presenca/config');
                return;
            }
            $json = str_replace(
                ['https://escola.educatudo.com.br', 'http://colag.localhost', 'http://educa.localhost'],
                $base,
                $json
            );
            if ($tipo === 'hml') {
                try {
                    $json = $this->aplicarTokenHml($json, $tokenHml);
                } catch (\RuntimeException $e) {
                    $this->setFlashMessage($e->getMessage(), 'error');
                    $this->redirect('/admin/presenca/config');
                    return;
                }
            }
            $nome = $tipo === 'hml'
                ? 'EducaTudo-Catraca-InfoKings-HML.postman_collection.json'
                : 'EducaTudo-Catraca-InfoKings.postman_collection.json';
        }
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nome . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        echo $json;
        exit;
    }

    private function tokenHomologacao(): string
    {
        $existente = $this->integracoes->buscarHomologacao();
        $sessao = (string) ($_SESSION['presenca_hml_token'] ?? '');
        $sessaoId = (int) ($_SESSION['presenca_hml_id'] ?? 0);
        if (
            $existente
            && $sessao !== ''
            && $sessaoId === (int) ($existente['id'] ?? 0)
            && hash_equals((string) ($existente['token_hash'] ?? ''), hash('sha256', $sessao))
        ) {
            if ((int) ($existente['ativo'] ?? 0) !== 1) {
                $this->integracoes->setAtivo($sessaoId, true);
            }
            $this->integracoes->setMapeamento($sessaoId, 'codigo_aluno');
            return $sessao;
        }
        if ($existente) {
            $gerada = $this->integracoes->renovarToken((int) $existente['id']);
            $this->integracoes->setAtivo((int) $existente['id'], true);
        } else {
            $gerada = $this->integracoes->criar([
                'nome' => \App\Modulos\Presenca\Models\PresencaIntegracao::NOME_HML,
                'provedor' => 'infokings',
                'modo' => 'webhook',
                'mapeamento_identificador' => 'codigo_aluno',
            ]);
        }
        $hmlId = (int) ($existente['id'] ?? $gerada['id'] ?? 0);
        if ($hmlId > 0) {
            $this->integracoes->setMapeamento($hmlId, 'codigo_aluno');
        }
        $_SESSION['presenca_hml_token'] = $gerada['token'];
        $_SESSION['presenca_hml_id'] = (int) $gerada['id'];
        return $gerada['token'];
    }

    private function aplicarTokenHml(string $json, string $token): string
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new \RuntimeException('Collection HML inválida.');
        }
        if (isset($data['variable']) && is_array($data['variable'])) {
            foreach ($data['variable'] as $i => $var) {
                if (is_array($var) && ($var['key'] ?? '') === 'token') {
                    $data['variable'][$i]['value'] = $token;
                }
            }
        }
        if (isset($data['auth']['bearer']) && is_array($data['auth']['bearer'])) {
            foreach ($data['auth']['bearer'] as $i => $item) {
                if (is_array($item) && ($item['key'] ?? '') === 'token') {
                    $data['auth']['bearer'][$i]['value'] = $token;
                }
            }
        }
        $saida = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($saida === false) {
            throw new \RuntimeException('Não foi possível montar a collection HML.');
        }
        return $saida;
    }

    public function baixarGuia(): void
    {
        if (!$this->enforceAdminPermissionKey('presenca', 'visualizar', false)) {
            return;
        }
        $base = rtrim((string) (defined('URL') ? URL : ''), '/');
        if ($base === '') {
            $base = 'https://escola.educatudo.com.br';
        }
        try {
            $pdf = (new PresencaGuiaPdfService())->gerar($base);
        } catch (\Throwable $e) {
            error_log('PresencaAdminController::baixarGuia: ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível gerar o PDF do guia.', 'error');
            $this->redirect('/admin/presenca/config');
            return;
        }
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="EducaTudo-Catraca-InfoKings.pdf"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        echo $pdf;
        exit;
    }

    private function dataValida(string $data): string
    {
        $dt = \DateTime::createFromFormat('Y-m-d', $data);
        return ($dt && $dt->format('Y-m-d') === $data) ? $data : date('Y-m-d');
    }
}
}

if (!class_exists('PresencaAdminController', false) && class_exists(__NAMESPACE__ . '\\PresencaAdminController', false)) {
    class_alias(__NAMESPACE__ . '\\PresencaAdminController', 'PresencaAdminController');
}
