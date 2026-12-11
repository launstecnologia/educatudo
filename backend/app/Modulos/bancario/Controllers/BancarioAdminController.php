<?php

namespace App\Modulos\Bancario\Controllers;

use App\Dominio\Escola\Services\BeneficiarioUnidadeService;
use App\Modulos\Bancario\Catalogo\CatalogoInstituicoes;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Repositorios\ConfiguracaoPdo;
use App\Modulos\Bancario\Seguranca\CofreBancario;
use App\Modulos\Bancario\Servicos\ServicoConfiguracaoBancaria;
use App\Modulos\Bancario\Servicos\TesteSandboxService;

if (!class_exists(__NAMESPACE__ . '\\BancarioAdminController', false)) {
class BancarioAdminController extends \App\Controllers\Admin\AdminBaseController
{
    public function index(): void
    {
        if (!$this->pronto()) {
            return;
        }
        $servico = $this->servico();
        $unidadeFiltro = (int) ($_GET['unidade_id'] ?? 0);
        $unidadeFiltro = $unidadeFiltro > 0 ? $unidadeFiltro : null;
        $instituicao = ServicoConfiguracaoBancaria::codigoDaEscolha((string) ($_GET['instituicao'] ?? ''));
        $contas = $servico->listar();
        $cards = $servico->central($contas, $unidadeFiltro, $this->carteirasCnab($unidadeFiltro));
        $card = null;
        foreach ($cards as $item) {
            if ($item['codigo'] === $instituicao) {
                $card = $item;
            }
        }
        $visiveis = array_values(array_filter(
            $contas,
            static fn (array $c): bool => ($card === null || $c['provedor_codigo'] === $card['codigo'])
                && ($unidadeFiltro === null || (int) ($c['unidade_id'] ?? 0) === $unidadeFiltro)
        ));
        $this->tela('admin/bancario/index', $card === null ? 'Central de Integrações Bancárias' : $card['nome'], [
            'cards' => $cards,
            'instituicao' => $card,
            'grupos' => $servico->agruparPorUnidade($visiveis),
            'unidades' => $servico->unidades(),
            'unidade_filtro' => $unidadeFiltro,
            'migracao_pendente' => !$servico->suportaUnidade(),
            'cofre_pronto' => $this->cofrePronto(),
        ]);
    }

    public function vincularUnidade(): void
    {
        if (!$this->pronto() || !$this->postValido()) {
            return;
        }
        try {
            $this->servico()->vincularUnidade(
                (int) ($_POST['id'] ?? 0),
                (int) ($_POST['unidade_id'] ?? 0),
                ($_POST['confirmar_divergencia'] ?? '') === '1',
                $this->atorId()
            );
            $this->setFlashMessage('Conta vinculada à unidade. Cobranças já emitidas não foram alteradas.', 'success');
        } catch (BancarioException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/bancario');
    }

    public function nova(): void
    {
        if (!$this->pronto()) {
            return;
        }
        $servico = $this->servico();
        $id = (int) ($_GET['id'] ?? 0);
        $formulario = $id > 0 ? $servico->formulario($id) : null;
        if ($id > 0 && $formulario === null) {
            $this->setFlashMessage('Integração não encontrada.', 'error');
            $this->redirect('/admin/finance/bancario');
        }
        $this->exibirFormulario($formulario, $id > 0 ? 'Editar integração' : 'Nova integração');
    }

    public function salvar(): void
    {
        if (!$this->pronto() || !$this->postValido()) {
            return;
        }
        try {
            $resultado = $this->servico()->gravar($_POST, CofreBancario::doAmbiente(), CofreBancario::referenciaTenant(), $this->atorId());
            $this->setFlashMessage('Integração gravada. Os segredos não são exibidos novamente.', 'success');
            $this->redirect('/admin/finance/bancario/nova?id=' . $resultado['id']);
        } catch (BancarioException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $id = (int) ($_POST['id'] ?? 0);
            $formulario = $id > 0 ? $this->servico()->formulario($id) : null;
            $this->exibirFormulario(
                $formulario,
                $id > 0 ? 'Editar integração' : 'Nova integração',
                $this->rascunho($_POST)
            );
        }
    }

    public function testar(): void
    {
        if (!$this->pronto() || !$this->postValido()) {
            return;
        }
        try {
            $resultado = $this->servico()->testar((int) ($_POST['id'] ?? 0), CofreBancario::doAmbiente(), CofreBancario::referenciaTenant(), $this->atorId());
            $this->setFlashMessage($resultado['mensagem'], $resultado['ok'] ? 'success' : 'error');
        } catch (BancarioException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/bancario');
    }

    public function ativar(): void
    {
        if (!$this->pronto() || !$this->postValido()) {
            return;
        }
        try {
            $this->servico()->ativar((int) ($_POST['id'] ?? 0), ($_POST['confirmar_producao'] ?? '') === '1', $this->atorId());
            $this->setFlashMessage('Integração ativada. Nenhuma cobrança foi emitida.', 'success');
        } catch (BancarioException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/bancario');
    }

    public function suspender(): void
    {
        if (!$this->pronto() || !$this->postValido()) {
            return;
        }
        try {
            $this->servico()->suspender((int) ($_POST['id'] ?? 0), $this->atorId());
            $this->setFlashMessage('Integração suspensa.', 'success');
        } catch (BancarioException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/bancario');
    }

    public function rotas(): void
    {
        if (!$this->pronto()) {
            return;
        }
        $servico = $this->servico();
        $this->tela('admin/bancario/rotas', 'Rotas de recebimento', [
            'rotas' => $servico->rotas(),
            'integracoes' => $servico->listar(),
            'unidades' => $servico->unidades(),
        ]);
    }

    public function salvarRota(): void
    {
        if (!$this->pronto() || !$this->postValido()) {
            return;
        }
        try {
            $this->servico()->salvarRota($_POST, $this->atorId());
            $this->setFlashMessage('Rota gravada. O checkout atual não muda enquanto esta rota não for usada na emissão.', 'success');
        } catch (BancarioException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/bancario/rotas');
    }

    public function definirRotaAtiva(int $id): void
    {
        if (!$this->pronto() || !$this->postValido()) {
            return;
        }
        $ativo = (string) ($_POST['ativo'] ?? '') === '1';
        try {
            $this->servico()->definirRotaAtiva($id, $ativo, $this->atorId());
            $this->setFlashMessage($ativo ? 'Rota reativada.' : 'Rota desativada. Boletos já emitidos não mudam.', 'success');
        } catch (BancarioException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/bancario/rotas');
    }

    /** Boletos do mês pela API: parcelas em aberto, sem boleto ativo no CNAB nem na API, do mês escolhido. */
    public function emissao(): void
    {
        if (!$this->pronto()) {
            return;
        }
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['mes'] ?? '')) ? (string) $_GET['mes'] : date('Y-m');
        $candidatas = [];
        $erro = null;
        try {
            $todas = (new \App\Modulos\Cnab\Bb\Services\CnabTituloService())->listarCandidatos([
                'vencimento_de' => $mes . '-01',
                'vencimento_ate' => date('Y-m-t', strtotime($mes . '-01')),
            ]);
            $candidatas = array_values(array_filter($todas, static fn (array $p): bool => empty($p['titulo_existente_id']) && empty($p['titulo_api_id'])));
        } catch (\Throwable $e) {
            $erro = $e->getMessage();
        }
        $emissao = new \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria($this->db->getPdo(), \App\Modulos\Bancario\Seguranca\CofreBancario::referenciaTenant());
        $this->tela('admin/bancario/emissao', 'Boletos do mês', [
            'mes' => $mes,
            'candidatas' => $candidatas,
            'erro' => $erro,
            'ambiente' => $emissao->ambienteDisponivel(),
            'lote' => \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria::LOTE_MAXIMO,
        ]);
    }

    /** Emite um bloco de parcelas (a tela manda em blocos e mostra o andamento). Responde JSON. */
    public function emissaoLote(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            http_response_code(419);
            echo json_encode(['erro' => 'Sessão expirada. Recarregue a página.']);
            exit;
        }
        $ids = array_map('intval', (array) ($_POST['parcelas'] ?? []));
        $emissao = new \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria($this->db->getPdo(), \App\Modulos\Bancario\Seguranca\CofreBancario::referenciaTenant());
        echo json_encode(['resultados' => $emissao->emitirLote($ids)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function perfis(): void
    {
        if (!$this->pronto()) {
            return;
        }
        $this->tela('admin/bancario/perfis', 'Perfis de cobrança', [
            'perfis' => $this->servico()->perfis(),
        ]);
    }

    public function salvarPerfil(): void
    {
        if (!$this->pronto() || !$this->postValido()) {
            return;
        }
        try {
            $this->servico()->salvarPerfil($_POST, $this->atorId());
            $this->setFlashMessage('Perfil de cobrança gravado.', 'success');
        } catch (BancarioException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/bancario/perfis');
    }

    public function logs(): void
    {
        if (!$this->pronto()) {
            return;
        }
        $this->tela('admin/bancario/logs', 'Logs da integração', [
            'logs' => $this->servico()->logs(),
        ]);
    }

    public function sandbox(): void
    {
        if (!$this->pronto()) {
            return;
        }
        $tituloId = (int) ($_GET['titulo'] ?? 0);
        $titulo = $tituloId > 0 ? (new TesteSandboxService())->tituloSandbox($tituloId, $this->db->getPdo()) : null;
        $this->tela('admin/bancario/sandbox', 'Teste de sandbox', [
            'integracoes' => $this->integracoesSandbox(),
            'titulo' => $titulo,
            'cofre_pronto' => $this->cofrePronto(),
        ]);
    }

    public function emitirSandbox(): void
    {
        if (!$this->pronto() || !$this->postValido()) {
            return;
        }
        try {
            $retorno = (new TesteSandboxService())->emitir($_POST, $this->db->getPdo(), CofreBancario::referenciaTenant());
            $mensagem = match ($retorno['situacao']) {
                'reutilizado' => 'Este teste já estava registrado no sandbox. Nenhuma cobrança nova foi emitida.',
                'emitido' => 'Boleto de sandbox registrado. Nenhuma mensalidade foi quitada.',
                'desconhecido' => 'O sandbox não confirmou o registro. Consulte este título antes de emitir de novo. Nenhuma mensalidade foi quitada.',
                default => 'O sandbox não registrou o boleto. Nenhuma mensalidade foi quitada.',
            };
            if (!empty($retorno['motivo'])) {
                $mensagem .= ' Motivo: ' . $retorno['motivo'];
            }
            $this->setFlashMessage($mensagem, in_array($retorno['situacao'], ['emitido', 'reutilizado'], true) ? 'success' : 'error');
            $this->redirect('/admin/finance/bancario/sandbox?titulo=' . (int) $retorno['titulo']['id']);
        } catch (BancarioException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
            $this->redirect('/admin/finance/bancario/sandbox');
        }
    }

    public function consultarSandbox(): void
    {
        if (!$this->pronto() || !$this->postValido()) {
            return;
        }
        $tituloId = (int) ($_POST['titulo_id'] ?? 0);
        try {
            $titulo = (new TesteSandboxService())->consultar($tituloId, $this->db->getPdo(), CofreBancario::referenciaTenant());
            $this->setFlashMessage(
                \App\Modulos\Bancario\Servicos\EmissaoParcelaBancaria::mensagemAtualizacao($titulo),
                ($titulo['situacao_atualizacao'] ?? '') === 'sem_resposta' ? 'error' : 'success'
            );
        } catch (BancarioException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/finance/bancario/sandbox?titulo=' . $tituloId);
    }

    /** @return list<array<string,mixed>> */
    private function integracoesSandbox(): array
    {
        $lista = [];
        foreach ($this->servico()->listar() as $linha) {
            if ($linha['provedor_codigo'] === 'banco_do_brasil' && $linha['ambiente'] === 'sandbox' && $linha['status'] !== 'suspenso') {
                $lista[] = $linha;
            }
        }
        return $lista;
    }

    private function servico(): ServicoConfiguracaoBancaria
    {
        $pdo = $this->db->getPdo();
        return new ServicoConfiguracaoBancaria(
            new ConfiguracaoPdo($pdo),
            CatalogoInstituicoes::registro(),
            $this->pdoMaster(),
            null,
            new BeneficiarioUnidadeService($pdo)
        );
    }

    /** @return array<string,int> */
    private function carteirasCnab(?int $unidadeId): array
    {
        if (!$this->db->fetch("SHOW TABLES LIKE 'cnab_carteiras'")) {
            return [];
        }
        $temUnidade = (bool) $this->db->fetch("SHOW COLUMNS FROM cnab_carteiras LIKE 'unidade_id'");
        if ($unidadeId !== null && $temUnidade) {
            $row = $this->db->fetch(
                'SELECT COUNT(*) AS total FROM cnab_carteiras WHERE ativo = 1 AND unidade_id = :u',
                ['u' => $unidadeId]
            );
        } else {
            $row = $this->db->fetch('SELECT COUNT(*) AS total FROM cnab_carteiras WHERE ativo = 1');
        }
        return ['banco_do_brasil' => (int) ($row['total'] ?? 0)];
    }

    private function podeEditarUnidade(): bool
    {
        $permissoes = \App\Core\AdminPermissionMatrix::effectivePermissionsForUser($this->db, $this->auth->getUser() ?? []);
        return \App\Core\AdminPermissionMatrix::can($permissoes, 'unidades', 'alterar');
    }

    private function pdoMaster(): ?\PDO
    {
        $master = $GLOBALS['_educatudo_master_pdo'] ?? null;
        if ($master instanceof \PDO) {
            return $master;
        }
        try {
            $master = \App\Core\Database::createMasterPdo();
            $GLOBALS['_educatudo_master_pdo'] = $master;
            return $master;
        } catch (\Throwable $e) {
            error_log('[bancario] falha ao abrir catálogo master: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * @param array<string,mixed>|null $formulario
     * @param array<string,string> $rascunho
     */
    private function exibirFormulario(?array $formulario, string $titulo, array $rascunho = []): void
    {
        $escolha = ServicoConfiguracaoBancaria::codigoDaEscolha((string) ($rascunho['provedor_codigo'] ?? ($_GET['instituicao'] ?? '')));
        if (!in_array($escolha, ServicoConfiguracaoBancaria::PROVEDORES_ESCOLA, true)) {
            $escolha = '';
        }
        $servico = $this->servico();
        $this->tela('admin/bancario/formulario', $titulo, [
            'formulario' => $formulario,
            'unidades' => $servico->unidades(),
            'unidade_sugerida' => (int) ($_GET['unidade_id'] ?? 0),
            'pode_editar_unidade' => $this->podeEditarUnidade(),
            'migracao_pendente' => !$servico->suportaUnidade(),
            'instituicoes' => $servico->instituicoesNaTela(),
            'cofre_pronto' => $this->cofrePronto(),
            'escolha' => $escolha,
            'rascunho' => $rascunho,
        ]);
    }

    /** @param array<string,mixed> $post @return array<string,string> */
    private function rascunho(array $post): array
    {
        unset($post['_token']);
        foreach (['client_id', 'client_secret', 'gw-dev-app-key', 'api_key'] as $segredo) {
            unset($post[$segredo]);
        }
        $limpo = [];
        foreach ($post as $chave => $valor) {
            if (!is_string($chave) || !is_scalar($valor)) {
                continue;
            }
            $limpo[$chave] = substr((string) $valor, 0, 2000);
        }
        return $limpo;
    }

    private function pronto(): bool
    {
        $tabela = $this->db->fetch("SHOW TABLES LIKE 'bancario_integracoes'");
        if (!$tabela) {
            $this->viewWithLayout('admin', 'admin/bancario/pendente', [
                'title' => 'Integração bancária — EducaTudo',
                'page_title' => 'Integração bancária',
                'user' => $this->auth->getUser(),
                'current_page' => 'finance_bancario',
                'csrf_token' => $this->generateCsrfToken(),
            ]);
            return false;
        }
        return true;
    }

    private function postValido(): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            $this->redirect('/admin/finance/bancario');
            return false;
        }
        return true;
    }

    /** @param array<string,mixed> $dados */
    private function tela(string $view, string $titulo, array $dados): void
    {
        $this->viewWithLayout('admin', $view, $dados + [
            'title' => $titulo . ' — EducaTudo',
            'page_title' => $titulo,
            'user' => $this->auth->getUser(),
            'current_page' => 'finance_bancario',
            'csrf_token' => $this->generateCsrfToken(),
            'flash' => $this->getFlashMessage(),
        ]);
    }

    private function cofrePronto(): bool
    {
        try {
            CofreBancario::doAmbiente();
            return true;
        } catch (BancarioException $e) {
            return false;
        }
    }

    private function atorId(): ?int
    {
        $user = $this->auth->getUser();
        $id = (int) ($user['id'] ?? 0);
        return $id > 0 ? $id : null;
    }
}
}
