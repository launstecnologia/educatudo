<?php

namespace App\Modulos\Financeiro\Controllers;

use App\Modulos\Financeiro\Models\EtapaReguaCobranca;
use App\Modulos\Financeiro\Models\FinanceConfig;
use App\Modulos\Financeiro\Models\ModeloMensagemCobranca;
use App\Modulos\Financeiro\Services\ConfiguracaoFinanceiraService;
use App\Modulos\Financeiro\Services\MensagemCobrancaService;
use App\Modulos\Financeiro\Services\ReguaCobrancaService;

/**
 * Financeiro > Configurações, em abas: Juros, Multa, Descontos, Mensagens, Régua de cobrança e Geral.
 * Cada aba salva só a sua parte.
 */
class ConfiguracaoFinanceiraController extends \App\Controllers\Admin\AdminBaseController
{
    private FinanceConfig $configFinanceira;
    private ModeloMensagemCobranca $modelos;
    private EtapaReguaCobranca $etapas;
    private bool $jaRenderizado = false;

    public function __construct()
    {
        parent::__construct();
        $this->configFinanceira = new FinanceConfig($this->db);
        $this->modelos = new ModeloMensagemCobranca($this->db);
        $this->etapas = new EtapaReguaCobranca($this->db);
    }

    public function index(): void
    {
        $this->renderizar(
            $this->abaDe($_GET['aba'] ?? ''),
            $this->canalDe($_GET['canal'] ?? ''),
            $this->tipoDe($_GET['tipo'] ?? '')
        );
    }

    public function salvar(): void
    {
        $aba = $this->abaDe($_POST['aba'] ?? '');
        $canal = $this->canalDe($_POST['canal'] ?? '');
        $tipo = $this->tipoDe($_POST['tipo'] ?? '');

        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Tente salvar de novo.', 'error');
            $this->redirecionar($aba, $canal, $tipo);
            return;
        }
        $usuario = $this->auth->getUser();
        if (!in_array($usuario['perfil_admin'] ?? '', ['coordenacao', 'direcao', 'dev'], true)) {
            $this->setFlashMessage('Sem permissão para alterar as configurações financeiras.', 'error');
            $this->redirecionar($aba, $canal, $tipo);
            return;
        }

        try {
            match ($aba) {
                'mensagens' => $this->salvarMensagem($canal, $tipo),
                'regua'     => $this->salvarRegua(),
                default     => $this->salvarAbaSimples($aba),
            };
        } catch (\Throwable $e) {
            error_log('ConfiguracaoFinanceiraController::salvar ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível salvar agora. Tente novamente.', 'error');
        }
        // Mensagem com erro de validação já re-renderizou a página (preserva o texto digitado).
        if (!$this->jaRenderizado) {
            $this->redirecionar($aba, $canal, $tipo);
        }
    }

    private function salvarAbaSimples(string $aba): void
    {
        $resultado = ConfiguracaoFinanceiraService::validarAba($aba, $_POST);
        if ($resultado['erros'] !== []) {
            $this->setFlashMessage(implode(' ', $resultado['erros']), 'error');
            return;
        }
        $this->configFinanceira->salvarParcial($resultado['campos']);
        $this->setFlashMessage('Configurações salvas.', 'success');
    }

    private function salvarRegua(): void
    {
        if (!$this->etapas->schemaPronto()) {
            $this->setFlashMessage('A régua ainda não está disponível: há uma migration pendente nesta escola.', 'error');
            return;
        }
        $resultado = ConfiguracaoFinanceiraService::validarEtapas($_POST['etapas'] ?? []);
        if ($resultado['erros'] !== []) {
            $this->setFlashMessage(implode(' ', $resultado['erros']), 'error');
            return;
        }
        $this->etapas->substituir($resultado['etapas']);
        $this->configFinanceira->salvarParcial(['regua_ativa' => !empty($_POST['regua_ativa']) ? 1 : 0]);
        $this->setFlashMessage('Régua de cobrança salva.', 'success');
    }

    private function salvarMensagem(string $canal, string $tipo): void
    {
        if (!$this->modelos->schemaPronto()) {
            $this->setFlashMessage('Os modelos de mensagem ainda não estão disponíveis: há uma migration pendente nesta escola.', 'error');
            return;
        }

        if (($_POST['acao'] ?? '') === 'restaurar') {
            $this->modelos->restaurarPadrao($tipo, $canal);
            $this->setFlashMessage('Texto padrão restaurado.', 'success');
            return;
        }

        $ativo = !empty($_POST['ativo']);
        $mensagem = MensagemCobrancaService::prepararParaSalvar($tipo, $canal, (string) ($_POST['assunto'] ?? ''), (string) ($_POST['corpo'] ?? ''));
        if ($mensagem['erros'] !== []) {
            $this->setFlashMessage(implode(' ', $mensagem['erros']), 'error');
            // Não redireciona: reabre a aba com o texto (já higienizado) que a pessoa digitou.
            $this->renderizar('mensagens', $canal, $tipo, ['assunto' => (string) $mensagem['assunto'], 'corpo' => $mensagem['corpo'], 'ativo' => $ativo]);
            return;
        }

        $this->modelos->salvar($tipo, $canal, $mensagem['assunto'], $mensagem['corpo'], $ativo);
        $this->setFlashMessage('Mensagem salva.', 'success');
    }

    /**
     * @param array{assunto:string,corpo:string,ativo:bool}|null $rascunho
     */
    private function renderizar(string $aba, string $canal, string $tipo, ?array $rascunho = null): void
    {
        $this->jaRenderizado = true;
        $modelos = $this->modelos->todos();
        $modeloAtual = $modelos[$tipo][$canal];
        if ($rascunho !== null) {
            $modeloAtual['assunto'] = $rascunho['assunto'];
            $modeloAtual['corpo'] = $rascunho['corpo'];
            $modeloAtual['ativo'] = $rascunho['ativo'];
        }

        $configuracao = $this->configFinanceira->get();
        $nomeEscola = trim((string) ($configuracao['nome_escola_boleto'] ?? ''));
        $exemplos = MensagemCobrancaService::exemplos(array_filter([
            'link_portal' => rtrim((string) URL, '/') . '/pais',
            'escola_nome' => $nomeEscola,
        ], static fn (string $v): bool => $v !== ''));

        $this->viewWithLayout('admin', 'admin/finance/settings', [
            'title'          => 'Configurações Financeiras',
            'page_title'     => 'Configurações',
            'user'           => $this->auth->getUser(),
            'current_page'   => 'finance_settings',
            'csrf_token'     => $this->generateCsrfToken(),
            'config'         => $configuracao,
            'aba'            => $aba,
            'abas'           => ConfiguracaoFinanceiraService::ABAS,
            'canal'          => $canal,
            'tipo'           => $tipo,
            'tipos'          => MensagemCobrancaService::tipos(),
            'canais'         => MensagemCobrancaService::canais(),
            'variaveis'      => MensagemCobrancaService::variaveis(),
            'exemplos'       => $exemplos,
            'modelos'        => $modelos,
            'modelo_atual'   => $modeloAtual,
            'mensagens_ok'   => $this->modelos->schemaPronto(),
            'regua_ok'       => $this->etapas->schemaPronto(),
            'etapas'         => $this->etapas->schemaPronto() ? $this->etapas->listar() : [],
            'canais_status'  => $aba === 'regua' ? $this->statusDosCanais() : [],
        ]);
    }

    /** @return array<string,array{pronto:bool,detalhe:string}> */
    private function statusDosCanais(): array
    {
        $status = ReguaCobrancaService::criar($this->db, defined('TENANT_ID') ? (int) TENANT_ID : 0)->statusCanais();
        $status['email'] = ['pronto' => true, 'detalhe' => 'E-mail pelo servidor de envio da plataforma.'];
        return $status;
    }

    private function redirecionar(string $aba, string $canal, string $tipo): void
    {
        $url = '/admin/finance/settings?aba=' . $aba;
        if ($aba === 'mensagens') {
            $url .= '&canal=' . $canal . '&tipo=' . $tipo;
        }
        $this->redirect($url);
    }

    private function abaDe(mixed $valor): string
    {
        $valor = (string) $valor;
        return in_array($valor, ConfiguracaoFinanceiraService::ABAS, true) ? $valor : 'juros';
    }

    private function canalDe(mixed $valor): string
    {
        $valor = (string) $valor;
        return in_array($valor, MensagemCobrancaService::CANAIS, true) ? $valor : 'whatsapp';
    }

    private function tipoDe(mixed $valor): string
    {
        $valor = (string) $valor;
        return in_array($valor, MensagemCobrancaService::TIPOS, true) ? $valor : 'lembrete';
    }
}
