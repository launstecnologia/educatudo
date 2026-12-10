<?php

namespace App\Modulos\EducaConnect\Controllers;

use App\Painel\Admin\Controllers\AdminBaseController;
use App\Core\Database;
use App\Modulos\EducaConnect\Services\CanalQrTesteService;
use App\Modulos\EducaConnect\Services\ConversaAcaoService;
use App\Modulos\EducaConnect\Services\ConversaListaService;
use App\Modulos\EducaConnect\Services\MensagemService;
use App\Modulos\EducaConnect\Services\VinculoService;
use App\Modulos\EducaConnect\Services\RespostaService;
use App\Core\AdminPermissionMatrix;
use App\Core\FeatureGate;
use App\Modulos\EducaConnect\Services\IntegracaoMetaService as Meta;

final class AtendimentoController extends AdminBaseController
{
    private function autorizado(string $permissao): bool
    {
        if (!defined('TENANT_ID') || (int) TENANT_ID < 1 || !FeatureGate::isModuleEnabled('educaconnect')) {
            http_response_code(403);
            return false;
        }
        return $this->enforceAdminPermissionKey('educaconnect_' . $permissao);
    }

    public function index(): void
    {
        if (!$this->autorizado('visualizar')) {
            return;
        }
        $usuarioId = (int) $this->auth->getUser()['id'];
        $this->garantirEquipePadrao($usuarioId);
        $aba = ConversaListaService::abaValida((string) ($_GET['aba'] ?? ConversaListaService::ABA_TODOS));
        $filtros = ConversaListaService::filtrosDe($_GET);
        $antesConversa = max(0, (int) ($_GET['antes_conversa'] ?? 0));
        $listaSvc = new ConversaListaService($this->db->getPdo());
        $conversas = $listaSvc->listar($usuarioId, $aba, $antesConversa, 40, $filtros);
        $contadores = $listaSvc->contadores($usuarioId);
        $selecionada = (int) ($_GET['conversa'] ?? 0);
        $antes = max(0, (int) ($_GET['antes'] ?? 0));
        $mensagens = $this->db->fetchAll(
            'SELECT m.id,m.tipo,m.direcao,m.conteudo,m.estado,m.criada_em,m.id_meta
             FROM ec_mensagens m
             JOIN ec_conversas c ON c.id=m.conversa_id
             JOIN ec_equipe e ON e.departamento_id=c.departamento_id
             WHERE c.id=:conversa AND e.usuario_id=:usuario AND (:primeira=1 OR m.id<:antes)
             ORDER BY m.id DESC LIMIT 101',
            ['primeira' => (int) ($antes === 0), 'antes' => $antes, 'conversa' => $selecionada, 'usuario' => $usuarioId]
        );
        $atendimento = $selecionada ? $this->db->fetch(
            'SELECT c.id,c.departamento_id,c.versao,c.estado,c.atendente_id,c.numero_meta,c.contato,
                    d.nome AS departamento,ct.nome,ct.mercado,ct.usuario_vinculado,u.nome AS atendente_nome
             FROM ec_conversas c
             JOIN ec_departamentos d ON d.id=c.departamento_id
             LEFT JOIN ec_contatos ct ON ct.telefone=c.contato
             LEFT JOIN usuarios u ON u.id=c.atendente_id
             JOIN ec_equipe e ON e.departamento_id=c.departamento_id
             WHERE c.id=? AND e.usuario_id=?',
            [$selecionada, $usuarioId]
        ) : null;
        if ($atendimento) {
            $extras = $this->db->fetch('SELECT * FROM ec_conversas WHERE id=?', [$selecionada]) ?: [];
            $atendimento['protocolo'] = (string) ($extras['protocolo'] ?? '');
            $atendimento['nao_lidas'] = (int) ($extras['nao_lidas'] ?? 0);
            $atendimento['prioridade'] = (string) ($extras['prioridade'] ?? 'normal');
        }
        if ($atendimento) {
            (new MensagemService($this->db->getPdo()))->garantirProtocolo((int) $atendimento['id']);
            if (empty($atendimento['protocolo'])) {
                $atendimento['protocolo'] = 'EC' . str_pad((string) $selecionada, 10, '0', STR_PAD_LEFT);
            }
        }
        $destinos = $atendimento
            ? $this->db->fetchAll('SELECT id,nome FROM ec_departamentos WHERE id<>? ORDER BY nome', [$atendimento['departamento_id']])
            : [];
        $canal = CanalQrTesteService::daEscola((int) TENANT_ID);
        $listaConversas = array_slice($conversas, 0, 40);
        $telefones = array_column($listaConversas, 'contato');
        if ($atendimento && !empty($atendimento['contato'])) {
            $telefones[] = (string) $atendimento['contato'];
        }
        $contatosMapa = $this->mapaContatosWhatsapp($telefones, $canal);
        if ($atendimento) {
            $tel = (string) ($atendimento['contato'] ?? '');
            if ($tel !== '' && empty($atendimento['nome']) && !empty($contatosMapa[$tel]['nome'])) {
                $atendimento['nome'] = $contatosMapa[$tel]['nome'];
            }
            if ($tel !== '' && !empty($contatosMapa[$tel]['foto'])) {
                $atendimento['foto_url'] = $contatosMapa[$tel]['foto'];
            }
        }
        $totalConversas = (int) ($this->db->fetch('SELECT COUNT(*) AS total FROM ec_conversas')['total'] ?? 0);
        $perms = AdminPermissionMatrix::effectivePermissionsForUser($this->db, $this->auth->getUser() ?? []);
        $dadosTela = [
            'atendimento' => $atendimento,
            'destinos' => $destinos,
            'maisConversas' => count($conversas) > 40,
            'conversas' => $listaConversas,
            'selecionada' => $selecionada,
            'maisAntigas' => count($mensagens) > 100,
            'mensagens' => array_reverse(array_slice($mensagens, 0, 100)),
            'ec_canal_ok' => $canal !== null,
            'ec_total_conversas' => $totalConversas,
            'ec_contatos' => $contatosMapa,
            'ec_aba' => $aba,
            'ec_contadores' => $contadores,
            'ec_pode_assumir' => AdminPermissionMatrix::can($perms, 'educaconnect_assumir', 'alterar'),
            'ec_pode_enviar' => AdminPermissionMatrix::can($perms, 'educaconnect_enviar', 'alterar'),
            'ec_pode_transferir' => AdminPermissionMatrix::can($perms, 'educaconnect_transferir', 'alterar'),
            'ec_filtros' => $filtros,
            'ec_etiquetas' => $this->opcional(fn () => $this->db->fetchAll('SELECT id,nome,cor FROM ec_etiquetas ORDER BY nome')),
            'ec_motivos' => $this->opcional(fn () => $this->db->fetchAll('SELECT id,nome FROM ec_motivos_encerramento WHERE ativo=1 ORDER BY nome')),
            'ec_etiquetas_conversa' => $atendimento
                ? $this->opcional(fn () => (new \App\Modulos\EducaConnect\Services\OperacaoService($this->db->getPdo()))->etiquetasDaConversa($selecionada))
                : [],
            'ec_nav' => 'atendimentos',
        ];
        if (($_GET['parcial'] ?? '') === '1') {
            $this->responderParcial($dadosTela);
            return;
        }
        $this->tela('index', $dadosTela);
    }

    /** @param array<string,mixed> $dados */
    private function responderParcial(array $dados): void
    {
        $dados['user'] = $this->auth->getUser();
        $dados['csrf_token'] = $this->generateCsrfToken();
        $pacote = (static function (array $dados) {
            extract($dados, EXTR_SKIP);
            return include __DIR__ . '/../Views/admin/educaconnect/_pacote.php';
        })($dados);
        $this->json(is_array($pacote) ? $pacote : []);
    }

    private function querJson(): bool
    {
        return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || strcasecmp((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0;
    }

    public function tempoReal(): void
    {
        if (!$this->autorizado('visualizar')) return;
        header('Cache-Control: no-store');
        $this->json(\App\Modulos\EducaConnect\Services\TempoRealService::acesso($this->db->getPdo(),(int) TENANT_ID,(int) $this->auth->getUser()['id']));
    }

    /** Feed leve para atualizar lista + chat sem recarregar a página. */
    public function sincronizar(): void
    {
        if (!$this->autorizado('visualizar')) {
            return;
        }
        header('Cache-Control: no-store');
        $usuarioId = (int) $this->auth->getUser()['id'];
        $conversaId = max(0, (int) ($_GET['conversa'] ?? 0));
        $depoisId = max(0, (int) ($_GET['depois'] ?? 0));
        $aba = ConversaListaService::abaValida((string) ($_GET['aba'] ?? ConversaListaService::ABA_TODOS));
        $listaSvc = new ConversaListaService($this->db->getPdo());
        $conversas = [];
        $contadores = ['meus' => 0, 'fila' => 0, 'todos' => 0];
        try {
            $rows = $listaSvc->listarSync($usuarioId, $aba, 40, ConversaListaService::filtrosDe($_GET));
            $mapa = $this->mapaContatosWhatsapp(array_column($rows, 'contato'), null);
            foreach ($rows as $c) {
                $tel = (string) $c['contato'];
                $conversas[] = [
                    'id' => (int) $c['id'],
                    'protocolo' => (string) ($c['protocolo'] ?? ''),
                    'contato' => $tel,
                    'nome' => (string) (($mapa[$tel]['nome'] ?? '') !== '' ? $mapa[$tel]['nome'] : $tel),
                    'foto' => (string) ($mapa[$tel]['foto'] ?? ''),
                    'estado' => (string) $c['estado'],
                    'departamento' => (string) $c['departamento'],
                    'atendente_nome' => trim((string) ($c['atendente_nome'] ?? '')),
                    'resumo' => (string) ($c['ultima_mensagem_resumo'] ?? ''),
                    'hora' => $this->formatarHoraLista($c['ultima_mensagem_em'] ?? null),
                    'nao_lidas' => (int) ($c['nao_lidas'] ?? 0),
                    'numero_meta' => (string) ($c['numero_meta'] ?? ''),
                ];
            }
            $contadores = $listaSvc->contadores($usuarioId);
        } catch (\Throwable $e) {
            $conversas = [];
        }
        $payload = [
            'aba' => $aba,
            'contadores' => $contadores,
            'conversas' => $conversas,
            'mensagens' => [],
            'estados' => [],
            'atendimento' => null,
        ];

        if ($conversaId > 0) {
            $atendimento = $this->db->fetch(
                'SELECT c.id,c.versao,c.estado,c.atendente_id
                 FROM ec_conversas c
                 JOIN ec_equipe e ON e.departamento_id=c.departamento_id
                 WHERE c.id=? AND e.usuario_id=?',
                [$conversaId, $usuarioId]
            );
            if ($atendimento) {
                $payload['atendimento'] = [
                    'id' => (int) $atendimento['id'],
                    'versao' => (int) $atendimento['versao'],
                    'estado' => (string) $atendimento['estado'],
                    'atendente_id' => (int) ($atendimento['atendente_id'] ?? 0),
                ];
                $novas = $this->db->fetchAll(
                    'SELECT m.id,m.tipo,m.direcao,m.conteudo,m.estado,m.criada_em,m.id_meta
                     FROM ec_mensagens m
                     JOIN ec_conversas c ON c.id=m.conversa_id
                     JOIN ec_equipe e ON e.departamento_id=c.departamento_id
                     WHERE c.id=:conversa AND e.usuario_id=:usuario AND m.id>:depois
                     ORDER BY m.id ASC LIMIT 100',
                    ['conversa' => $conversaId, 'usuario' => $usuarioId, 'depois' => $depoisId]
                );
                foreach ($novas as $m) {
                    $payload['mensagens'][] = MensagemService::serializar($m);
                }
                $estados = $this->db->fetchAll(
                    "SELECT m.id,m.estado FROM ec_mensagens m
                     JOIN ec_conversas c ON c.id=m.conversa_id
                     JOIN ec_equipe e ON e.departamento_id=c.departamento_id
                     WHERE c.id=? AND e.usuario_id=? AND m.direcao='saida'
                     ORDER BY m.id DESC LIMIT 40",
                    [$conversaId, $usuarioId]
                );
                foreach ($estados as $e) {
                    $payload['estados'][] = [
                        'id' => (int) $e['id'],
                        'estado' => (string) $e['estado'],
                    ];
                }
            }
        }

        $this->anexarEntradas($payload, $usuarioId, max(0, (int) ($_GET['desde_entrada'] ?? 0)), ($_GET['iniciar_entrada'] ?? '') === '1');
        $this->json($payload);
    }

    /** Só as mensagens novas para o sino do admin (sem montar a lista de conversas). */
    public function avisos(): void
    {
        if (!$this->autorizado('visualizar')) {
            return;
        }
        header('Cache-Control: no-store');
        $payload = [];
        $this->anexarEntradas($payload, (int) $this->auth->getUser()['id'], max(0, (int) ($_GET['desde_entrada'] ?? 0)), ($_GET['iniciar_entrada'] ?? '') === '1');
        $this->json($payload);
    }

    /** @param array<string,mixed> $payload */
    private function anexarEntradas(array &$payload, int $usuarioId, int $desde, bool $iniciar): void
    {
        $payload['entradas'] = [];
        $payload['cursor_entrada'] = $desde;
        try {
            $max = $this->db->fetch(
                "SELECT COALESCE(MAX(m.id),0) AS id
                 FROM ec_mensagens m
                 JOIN ec_conversas c ON c.id=m.conversa_id
                 JOIN ec_equipe e ON e.departamento_id=c.departamento_id
                 WHERE e.usuario_id=? AND m.direcao='entrada'",
                [$usuarioId]
            );
            $teto = (int) ($max['id'] ?? 0);
            $filtroRecente = '';
            $params = [$usuarioId];
            if ($iniciar) {
                $filtroRecente = ' AND m.criada_em>=UTC_TIMESTAMP()-INTERVAL 30 MINUTE';
                $payload['cursor_entrada'] = $teto;
            } else {
                $filtroRecente = ' AND m.id>?';
                $params[] = $desde;
            }
            $linhas = $this->db->fetchAll(
                "SELECT m.id,m.conversa_id,m.tipo,m.conteudo,m.criada_em,c.contato
                 FROM ec_mensagens m
                 JOIN ec_conversas c ON c.id=m.conversa_id
                 JOIN ec_equipe e ON e.departamento_id=c.departamento_id
                 WHERE e.usuario_id=? AND m.direcao='entrada'" . $filtroRecente . '
                 ORDER BY m.id ASC LIMIT 15',
                $params
            );
            $cursor = $iniciar ? $teto : $desde;
            foreach ($linhas as $linha) {
                $cursor = max($cursor, (int) $linha['id']);
                $dados = json_decode((string) ($linha['conteudo'] ?? ''), true);
                if (!is_array($dados)) {
                    $dados = [];
                }
                $payload['entradas'][] = [
                    'id' => (int) $linha['id'],
                    'conversa' => (int) $linha['conversa_id'],
                    'nome' => (string) $linha['contato'],
                    'texto' => MensagemService::resumoDeMensagem((string) ($linha['tipo'] ?? 'text'), $dados, 'entrada'),
                    'hora' => $this->formatarHoraLista($linha['criada_em'] ?? null),
                ];
            }
            $payload['cursor_entrada'] = $cursor;
        } catch (\Throwable $e) {
            $payload['entradas'] = [];
        }
    }

    public function nota(): void
    {
        if (!$this->mutacao('enviar')) {
            return;
        }
        $id = (int) ($_POST['conversa'] ?? 0);
        $usuarioId = (int) $this->auth->getUser()['id'];
        $msg = (new MensagemService($this->db->getPdo()))->registrarNotaInterna(
            $id,
            $usuarioId,
            trim((string) ($_POST['texto'] ?? ''))
        );
        if (!$msg) {
            $this->json(['erro' => 'Não foi possível registrar a nota interna.'], 422);
            return;
        }
        $this->json(['ok' => true, 'conversa' => $id, 'mensagem' => $msg]);
    }

    public function ler(): void
    {
        if (!$this->mutacao('visualizar')) {
            return;
        }
        $id = (int) ($_POST['conversa'] ?? 0);
        $ok = (new MensagemService($this->db->getPdo()))->marcarLidas($id, (int) $this->auth->getUser()['id']);
        $this->json(['ok' => $ok, 'conversa' => $id]);
    }

    private function formatarHoraLista(?string $valor): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }
        $ts = strtotime($valor . ' UTC');
        if ($ts === false) {
            return '';
        }
        if (gmdate('Y-m-d', $ts) === gmdate('Y-m-d')) {
            return date('H:i', $ts);
        }
        return date('d/m', $ts);
    }

    public function configuracao(): void
    {
        $this->exibirConfiguracao();
    }

    private function exibirConfiguracao(?array $pareamento = null): void
    {
        if (!$this->autorizado('configurar')) {
            return;
        }
        $consulta = Database::createMasterPdo()->prepare("SELECT identificador,conta_mensagens FROM ec_ativos WHERE escola_id=:escola AND tipo='numero' AND ativo=1");
        $consulta->execute(['escola' => TENANT_ID]);
        $cadastro = [];
        $app = Meta::variavel('EDUCACONNECT_APP_ID');
        $config = Meta::variavel('EDUCACONNECT_SIGNUP_CONFIG_ID');
        if (ctype_digit($app) && ctype_digit($config) && Meta::variavel('EDUCACONNECT_APP_SECRET') !== '') {
            $estado = bin2hex(random_bytes(32));
            $_SESSION['educaconnect_cadastro'] = ['estado' => $estado, 'escola' => (int) TENANT_ID,
                'usuario' => (int) $this->auth->getUser()['id'], 'expira' => time()+600];
            $cadastro = ['app' => $app, 'config' => $config, 'estado' => $estado,
                'versao' => Meta::variavel('EDUCACONNECT_GRAPH_VERSAO') ?: 'v27.0'];
        }
        $escolaId = (int) TENANT_ID;
        $canalQr = CanalQrTesteService::daEscola($escolaId);
        $webhookUrl = '';
        $webhookHttps = false;
        $webhookPronto = false;
        try {
            if ($canalQr) {
                $webhookUrl = $canalQr->webhookUrl();
                $webhookHttps = $canalQr->webhookEhHttps();
                $webhookPronto = true;
            } else {
                $webhookUrl = CanalQrTesteService::webhookBaseDaEscola($escolaId) . '?escola=' . $escolaId . '&token=(gerado ao salvar)';
                $webhookHttps = str_starts_with(CanalQrTesteService::basePublicaDaEscola($escolaId), 'https://');
            }
        } catch (\RuntimeException $e) {
            $webhookUrl = $e->getMessage();
        }
        $this->tela('configuracao', [
            'cadastro' => $cadastro,
            'numeros' => $consulta->fetchAll(\PDO::FETCH_ASSOC),
            'qrDisponivel' => $canalQr !== null,
            'pareamento' => $pareamento,
            'uazapi_instancia_id' => $canalQr?->instanciaId() ?? '',
            'uazapi_base_url' => $canalQr?->baseUrl() ?? '',
            'uazapi_tem_admin' => $canalQr?->temTokenAdmin() ?? false,
            'zapi_webhook_url' => $webhookUrl,
            'zapi_webhook_https' => $webhookHttps,
            'zapi_webhook_pronto' => $webhookPronto,
            'prefixo_atendente' => RespostaService::prefixoAtendenteAtivo($this->db->getPdo()),
        ]);
    }

    public function salvarPreferencias(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        RespostaService::salvarPrefixoAtendente(
            $this->db->getPdo(),
            !empty($_POST['prefixo_atendente'])
        );
        $this->setFlashMessage('Preferências de atendimento salvas.', 'success');
        $this->redirect('/admin/educaconnect/configuracao');
    }

    public function salvarZapi(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        try {
            CanalQrTesteService::salvar(
                (int) TENANT_ID,
                (string) ($_POST['url_servidor'] ?? ''),
                (string) ($_POST['token_instancia'] ?? ''),
                (string) ($_POST['token_admin'] ?? '')
            );
            $this->garantirEquipePadrao((int) $this->auth->getUser()['id']);
            $this->setFlashMessage('Instância uazapi vinculada a esta escola.', 'success');
        } catch (\RuntimeException $erro) {
            $this->setFlashMessage($erro->getMessage(), 'error');
        }
        $this->redirect('/admin/educaconnect/configuracao');
    }

    public function desativarZapi(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        CanalQrTesteService::desativar((int) TENANT_ID);
        $this->setFlashMessage('Canal uazapi desvinculado desta escola.', 'success');
        $this->redirect('/admin/educaconnect/configuracao');
    }

    public function concluirCadastro(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $sessao = $_SESSION['educaconnect_cadastro'] ?? [];
        unset($_SESSION['educaconnect_cadastro']);
        if (empty($sessao['estado']) || $sessao['escola'] !== (int) TENANT_ID ||
            $sessao['usuario'] !== (int) $this->auth->getUser()['id'] || $sessao['expira'] < time() ||
            !hash_equals($sessao['estado'], (string) ($_POST['estado'] ?? ''))) {
            $this->json(['erro' => 'Cadastro expirado. Reabra a configuração.'], 403);
            return;
        }
        $conta = (string) ($_POST['conta'] ?? '');
        $numero = (string) ($_POST['numero'] ?? '');
        $meta = new Meta();
        try {
            $token = $meta->trocarCodigo((string) ($_POST['codigo'] ?? ''));
            if (!ctype_digit($numero) || !in_array($numero, $meta->consultarNumeros($conta, $token), true)) {
                throw new \RuntimeException('Número não confirmado pela Meta.');
            }
            if (!(new VinculoService(Database::createMasterPdo()))->vincular((int) TENANT_ID, $conta, $numero, $token)) {
                throw new \RuntimeException('Ativo já vinculado a outra escola.');
            }
            $meta->assinarConta($conta, $token);
        } catch (\PDOException $e) {
            $this->json(['erro' => 'Não foi possível gravar a integração.'], 503);
            return;
        } catch (\RuntimeException $e) {
            $this->json(['erro' => $e->getMessage()], 422);
            return;
        }
        $this->json(['conectado' => true]);
    }

    public function parearTeste(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $canal = CanalQrTesteService::daEscola((int) TENANT_ID);
        if (!$canal) {
            http_response_code(404);
            return;
        }
        header('Cache-Control: private, no-store');
        try {
            $this->exibirConfiguracao($canal->parear());
        } catch (\RuntimeException $erro) {
            $this->setFlashMessage($erro->getMessage(), 'error');
            $this->redirect('/admin/educaconnect/configuracao');
        }
    }

    public function vincular(): void
    {
        if (!$this->autorizado('configurar')) {
            return;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            http_response_code(403);
            return;
        }
        $conta = trim((string) ($_POST['conta'] ?? ''));
        $numero = trim((string) ($_POST['numero'] ?? ''));
        $token = trim((string) ($_POST['access_token'] ?? ''));
        try {
            $numeros = (new Meta())->consultarNumeros($conta, $token);
        } catch (\RuntimeException $e) {
            $this->json(['erro' => $e->getMessage()], 422);
            return;
        }
        if (!ctype_digit($numero) || !in_array($numero, $numeros, true)) {
            $this->json(['erro' => 'Número não confirmado na conta informada.'], 422);
            return;
        }
        $vinculos = new VinculoService(Database::createMasterPdo());
        if (!$vinculos->vincular((int) TENANT_ID, $conta, $numero, $token)) {
            $this->json(['erro' => 'Ativo já vinculado.'], 409);
            return;
        }
        $this->redirect('/admin/educaconnect/configuracao');
    }

    private function mutacao(string $permissao): bool
    {
        if (!$this->autorizado($permissao)) {
            return false;
        }
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            http_response_code(403);
            return false;
        }
        return true;
    }

    public function assumir(): void
    {
        if (!$this->mutacao('assumir')) {
            return;
        }
        $id = (int) ($_POST['conversa'] ?? 0);
        $servico = new ConversaAcaoService($this->db->getPdo());
        if (!$servico->assumir($id, (int) $this->auth->getUser()['id'])) {
            $this->json(['erro' => 'Atendimento indisponível para atribuição.'], 409);
            return;
        }
        if ($this->querJson()) {
            $this->json(['ok' => true, 'conversa' => $id]);
            return;
        }
        $this->redirect('/admin/educaconnect?conversa=' . $id . '&aba=meus');
    }

    public function concluir(): void
    {
        if (!$this->mutacao('assumir')) {
            return;
        }
        $servico = new ConversaAcaoService($this->db->getPdo());
        $id = (int) ($_POST['conversa'] ?? 0);
        if (!$servico->concluir($id, (int) $this->auth->getUser()['id'], (int) ($_POST['versao'] ?? -1), (int) ($_POST['motivo'] ?? 0))) {
            $this->json(['erro' => 'O atendimento mudou. Atualize a conversa.'], 409);
            return;
        }
        if ($this->querJson()) {
            $this->json(['ok' => true, 'conversa' => $id]);
            return;
        }
        $this->redirect('/admin/educaconnect?aba=todos');
    }

    public function transferir(): void
    {
        if (!$this->mutacao('transferir')) {
            return;
        }
        $servico = new ConversaAcaoService($this->db->getPdo());
        if (!$servico->transferir((int) ($_POST['conversa'] ?? 0), (int) $this->auth->getUser()['id'],
            (int) ($_POST['destino'] ?? 0), (int) ($_POST['versao'] ?? -1), trim((string) ($_POST['motivo'] ?? '')))) {
            $this->json(['erro' => 'Transferência indisponível. Atualize o atendimento e confira o departamento.'], 409);
            return;
        }
        $idTransferida = (int) ($_POST['conversa'] ?? 0);
        if ($this->querJson()) {
            $this->json(['ok' => true, 'conversa' => $idTransferida]);
            return;
        }
        $this->redirect('/admin/educaconnect?aba=fila');
    }

    public function enviar(): void
    {
        if (!$this->mutacao('enviar')) {
            return;
        }
        $id = (int) ($_POST['conversa'] ?? 0);
        $chave = (string) ($_POST['chave'] ?? '');
        $servico = new RespostaService($this->db->getPdo());
        if (!$servico->enfileirar($id, (int) $this->auth->getUser()['id'], trim($_POST['texto'] ?? ''), $chave)) {
            $this->json(['erro' => 'Confira o atendimento atribuído, o texto e a janela de 24 horas.'], 422);
            return;
        }
        // Não espera a uazapi na request (evita freeze e reenvio). Despacha após responder.
        $this->agendarDespachoQrAposResposta();

        $querJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || strcasecmp((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0;
        if ($querJson) {
            $msg = $this->db->fetch(
                'SELECT id,tipo,direcao,conteudo,estado,criada_em FROM ec_mensagens WHERE conversa_id=? AND chave_cliente=? LIMIT 1',
                [$id, $chave]
            );
            $this->json([
                'ok' => true,
                'conversa' => $id,
                'mensagem' => $msg ? MensagemService::serializar($msg) : null,
            ]);
            return;
        }
        $this->redirect('/admin/educaconnect?conversa=' . $id);
    }

    public function editar(): void
    {
        if (!$this->mutacao('enviar')) {
            return;
        }
        $canal = CanalQrTesteService::daEscola((int) TENANT_ID);
        $servico = new RespostaService($this->db->getPdo(), is_array($this->config) ? $this->config : []);
        try {
            $mensagem = $servico->editarTexto(
                (int) ($_POST['mensagem'] ?? 0),
                (int) $this->auth->getUser()['id'],
                trim((string) ($_POST['texto'] ?? '')),
                $canal
            );
        } catch (\PDOException $erro) {
            $this->json(['erro' => 'Não foi possível editar esta mensagem.'], 422);
            return;
        } catch (\RuntimeException $erro) {
            $this->json(['erro' => $erro->getMessage()], 422);
            return;
        }
        if ($mensagem === null) {
            $this->json(['erro' => 'Não foi possível editar esta mensagem.'], 422);
            return;
        }
        $this->json(['ok' => true, 'mensagem' => $mensagem]);
    }

    /** Inicia conversa ativa: informa o telefone e envia a primeira mensagem pelo uazapi. */
    public function iniciar(): void
    {
        if (!$this->mutacao('enviar')) {
            return;
        }
        $canal = CanalQrTesteService::daEscola((int) TENANT_ID);
        if (!$canal) {
            $this->setFlashMessage('Configure o WhatsApp Web (uazapi) antes de iniciar uma conversa.', 'error');
            $this->redirect('/admin/educaconnect/configuracao');
            return;
        }
        $this->garantirEquipePadrao((int) $this->auth->getUser()['id']);
        $servico = new RespostaService($this->db->getPdo());
        $texto = trim((string) ($_POST['texto'] ?? ''));
        try {
            $id = $servico->iniciarSaidaQr(
                $canal->identificador(),
                (string) ($_POST['telefone'] ?? ''),
                (int) $this->auth->getUser()['id'],
                $texto,
                (string) ($_POST['chave'] ?? '')
            );
        } catch (\Throwable $erro) {
            if ($this->querJson()) {
                $this->json(['erro' => 'Não foi possível abrir a conversa. Confira o número e tente de novo.'], 422);
                return;
            }
            $this->setFlashMessage('Não foi possível abrir a conversa. Confira o número e tente de novo.', 'error');
            $this->redirect('/admin/educaconnect');
            return;
        }
        if (!$id) {
            if ($this->querJson()) {
                $this->json(['erro' => 'Informe o telefone com DDD, ex.: (11) 99999-9999.'], 422);
                return;
            }
            $this->setFlashMessage('Informe o telefone com DDD, ex.: (11) 99999-9999.', 'error');
            $this->redirect('/admin/educaconnect');
            return;
        }
        if ($texto !== '') {
            $this->agendarDespachoQrAposResposta();
        }
        if ($this->querJson()) {
            $this->json(['ok' => true, 'conversa' => $id]);
            return;
        }
        $this->setFlashMessage('Conversa aberta. A mensagem será enviada em instantes.', 'success');
        $this->redirect('/admin/educaconnect?conversa=' . $id);
    }

    /** Despacha a fila uazapi só depois de devolver a resposta HTTP (sem travar o navegador). */
    private function agendarDespachoQrAposResposta(): void
    {
        $escola = (int) TENANT_ID;
        $pdo = $this->db->getPdo();
        $config = is_array($this->config) ? $this->config : [];
        register_shutdown_function(static function () use ($escola, $pdo, $config): void {
            if ($escola < 1) {
                return;
            }
            try {
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                }
                $canal = CanalQrTesteService::daEscola($escola);
                if (!$canal) {
                    return;
                }
                $servico = new RespostaService($pdo, $config);
                for ($i = 0; $i < 5; ++$i) {
                    if (!$servico->despachar($canal->identificador(), '', $canal)) {
                        break;
                    }
                }
            } catch (\Throwable $erro) {
                // Cron educaconnect_enviar segue cobrindo falhas.
            }
        });
    }

    public function assinar(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $buscar = Database::createMasterPdo()->prepare("SELECT conta_mensagens,credencial_cifrada FROM ec_ativos WHERE escola_id=? AND tipo='numero' AND identificador=? AND ativo=1");
        $buscar->execute([TENANT_ID, (string) ($_POST['numero'] ?? '')]);
        $ativo = $buscar->fetch(\PDO::FETCH_ASSOC);
        if (!$ativo) {
            $this->json(['erro' => 'Número indisponível.'], 404);
            return;
        }
        try {
            (new Meta())->assinarConta($ativo['conta_mensagens'], Meta::decifrar($ativo['credencial_cifrada']));
            $this->setFlashMessage('A Meta confirmou a assinatura do aplicativo nesta conta.', 'success');
        } catch (\RuntimeException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        }
        $this->redirect('/admin/educaconnect/configuracao');
    }

    public function desconectar(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $numero = (string) ($_POST['numero'] ?? '');
        $desativar = Database::createMasterPdo()->prepare("UPDATE ec_ativos SET ativo=0, credencial_cifrada=NULL WHERE tipo='numero' AND identificador=:numero AND escola_id=:escola");
        $desativar->execute(['numero' => $numero, 'escola' => TENANT_ID]);
        $this->redirect('/admin/educaconnect/configuracao');
    }

    private function conversaAutorizada(int $id): ?array
    {
        $dados = $this->db->fetch('SELECT c.id,c.numero_meta,c.contato FROM ec_conversas c JOIN ec_equipe e ON e.departamento_id=c.departamento_id WHERE c.id=? AND e.usuario_id=?',[$id,$this->auth->getUser()['id']]);
        return $dados ?: null;
    }

    public function contato(): void
    {
        if (!$this->mutacao('configurar')) return;
        $id = (int) ($_POST['conversa'] ?? 0);
        $c = $this->conversaAutorizada($id);
        $mercado = strtoupper(trim((string) ($_POST['mercado'] ?? '')));
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $vinculo = (int) ($_POST['usuario_vinculado'] ?? 0);
        if (!$c || !$nome || mb_strlen($nome)>160 || !preg_match('/^[A-Z]{2}$/D',$mercado) ||
            ($vinculo && !$this->db->fetch('SELECT id FROM usuarios WHERE id=? AND ativo=1',[$vinculo]))) {
            $this->json(['erro'=>'Confira o contato e o vínculo escolar.'],422);
            return;
        }
        $this->db->getPdo()->prepare('INSERT INTO ec_contatos (telefone,nome,mercado,usuario_vinculado) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE nome=VALUES(nome),mercado=VALUES(mercado),usuario_vinculado=VALUES(usuario_vinculado)')->execute([$c['contato'],$nome,$mercado,$vinculo ?: null]);
        if ($this->querJson()) {
            $this->json(['ok' => true, 'conversa' => $id]);
            return;
        }
        $this->redirect('/admin/educaconnect?conversa='.$id);
    }

    public function modelos(): void
    {
        if (!$this->autorizado('enviar')) return;
        $gravar = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
        if ($gravar && !$this->mutacao('enviar')) return;
        $id = (int) (($gravar ? $_POST : $_GET)['conversa'] ?? 0);
        $c = $this->conversaAutorizada($id);
        if (!$c) { http_response_code(404); return; }
        $busca = Database::createMasterPdo()->prepare("SELECT conta_mensagens,credencial_cifrada FROM ec_ativos WHERE escola_id=? AND identificador=? AND tipo='numero' AND ativo=1");
        $busca->execute([TENANT_ID,$c['numero_meta']]);
        $ativo = $busca->fetch(\PDO::FETCH_ASSOC);
        if (!$ativo) { $this->json(['erro'=>'Número oficial desconectado.'],409); return; }
        try {
            $modelos = (new Meta())->modelos($ativo['conta_mensagens'],Meta::decifrar($ativo['credencial_cifrada']));
            if (!$gravar) {
                $this->tela('modelos',['modelos'=>$modelos,'conversa'=>$id]);
                return;
            }
            foreach ($modelos as $modelo) {
                if ($modelo['nome'] !== ($_POST['nome'] ?? '') || $modelo['idioma'] !== ($_POST['idioma'] ?? '')) continue;
                $resposta = new RespostaService($this->db->getPdo());
                if ($resposta->enfileirarModelo($id,(int) $this->auth->getUser()['id'],$modelo,(array) ($_POST['parametros'] ?? []),
                    (string) ($_POST['chave'] ?? ''),$ativo['conta_mensagens'])) {
                    $this->redirect('/admin/educaconnect?conversa='.$id);
                    return;
                }
            }
            $this->json(['erro'=>'Template, parâmetros ou atribuição indisponíveis.'],422);
        } catch (\DomainException $e) {
            $this->json(['erro'=>$e->getMessage()],422);
        } catch (\RuntimeException $e) {
            $this->json(['erro'=>'Não foi possível processar o template. Confira a integração e tente novamente.'],503);
        }
    }

    public function equipe(): void
    {
        if (!$this->mutacao('configurar')) {
            return;
        }
        $nome = trim($_POST['departamento'] ?? '');
        $usuario = (int) ($_POST['usuario'] ?? 0);
        if ($nome === '' || mb_strlen($nome) > 120 || !$this->db->fetch("SELECT id FROM usuarios WHERE id=:id AND tipo='admin_escola' AND ativo=1", ['id' => $usuario])) {
            $this->json(['erro' => 'Informe um departamento e administrador ativo da escola.'], 422);
            return;
        }
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO ec_departamentos (nome) VALUES (?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')->execute([$nome]);
            $id = $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO ec_equipe (departamento_id,usuario_id) VALUES (?,?) ON DUPLICATE KEY UPDATE usuario_id=usuario_id')->execute([$id, $usuario]);
            $pdo->exec('UPDATE ec_conversas SET departamento_id=(SELECT MIN(id) FROM ec_departamentos) WHERE departamento_id IS NULL');
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $this->redirect('/admin/educaconnect/configuracao');
    }

    /**
     * @param list<string> $telefones
     * @return array<string, array{nome:?string,foto:?string}>
     */
    private function mapaContatosWhatsapp(array $telefones, ?CanalQrTesteService $canal): array
    {
        $mapa = [];
        $limpos = [];
        foreach ($telefones as $telefone) {
            $digitos = preg_replace('/\D+/', '', (string) $telefone) ?? '';
            if (strlen($digitos) >= 10 && strlen($digitos) <= 15) {
                $limpos[$digitos] = true;
            }
        }
        $limpos = array_keys($limpos);
        if ($limpos === []) {
            return [];
        }

        $temFoto = $this->temColunaFotoContato();
        $pholders = implode(',', array_fill(0, count($limpos), '?'));
        $sql = $temFoto
            ? "SELECT telefone,nome,foto_url,foto_em FROM ec_contatos WHERE telefone IN ($pholders)"
            : "SELECT telefone,nome FROM ec_contatos WHERE telefone IN ($pholders)";
        $consulta = $this->db->getPdo()->prepare($sql);
        $consulta->execute($limpos);
        $fotoEm = [];
        foreach ($consulta->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $tel = (string) $row['telefone'];
            $mapa[$tel] = [
                'nome' => trim((string) ($row['nome'] ?? '')) ?: null,
                'foto' => $temFoto ? (trim((string) ($row['foto_url'] ?? '')) ?: null) : null,
            ];
            $fotoEm[$tel] = $temFoto ? (string) ($row['foto_em'] ?? '') : '';
        }

        // Sem coluna de cache (migration), não consulta a uazapi a cada polling.
        if (!$canal || !$temFoto) {
            return $mapa;
        }

        $agora = time();
        foreach ($limpos as $tel) {
            $atual = $mapa[$tel] ?? ['nome' => null, 'foto' => null];
            $ts = !empty($fotoEm[$tel]) ? strtotime($fotoEm[$tel] . ' UTC') : false;
            // Evita bater na uazapi a cada polling: só consulta de novo após 24h.
            if (is_int($ts) && ($agora - $ts) < 86400) {
                continue;
            }
            $detalhe = $canal->detalhesContato($tel);
            $nome = $detalhe['nome'] ?? $atual['nome'] ?? $tel;
            $foto = $detalhe['foto'] ?? $atual['foto'];
            $mapa[$tel] = ['nome' => $nome, 'foto' => $foto];
            $this->db->getPdo()->prepare(
                'INSERT INTO ec_contatos (telefone,nome,mercado,foto_url,foto_em) VALUES (?,?,?,?,UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE
                   nome=IF(nome=? OR nome=\'\', VALUES(nome), nome),
                   foto_url=VALUES(foto_url), foto_em=UTC_TIMESTAMP()'
            )->execute([$tel, $nome, 'BR', $foto, $tel]);
        }

        return $mapa;
    }

    private function temColunaFotoContato(): bool
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            $cache = (bool) $this->db->getPdo()->query("SHOW COLUMNS FROM ec_contatos LIKE 'foto_url'")->fetch(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            $cache = false;
        }
        return $cache;
    }

    /**
     * Garante departamento padrão e vínculo do admin logado na equipe,
     * senão a inbox fica vazia mesmo com WhatsApp já configurado.
     */
    private function garantirEquipePadrao(int $usuarioId): void
    {
        if ($usuarioId < 1) {
            return;
        }
        $pdo = $this->db->getPdo();
        $naEquipe = $pdo->prepare('SELECT 1 FROM ec_equipe WHERE usuario_id=:usuario LIMIT 1');
        $naEquipe->execute(['usuario' => $usuarioId]);
        if (!$naEquipe->fetchColumn()) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare("INSERT INTO ec_departamentos (nome) VALUES ('Atendimento') ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)")
                    ->execute();
                $departamentoId = (int) $pdo->lastInsertId();
                if ($departamentoId < 1) {
                    $departamentoId = (int) $pdo->query("SELECT id FROM ec_departamentos WHERE nome='Atendimento' LIMIT 1")->fetchColumn();
                }
                if ($departamentoId > 0) {
                    $pdo->prepare('INSERT INTO ec_equipe (departamento_id,usuario_id) VALUES (:dep,:usuario) ON DUPLICATE KEY UPDATE usuario_id=usuario_id')
                        ->execute(['dep' => $departamentoId, 'usuario' => $usuarioId]);
                }
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        }
        $pdo->exec('UPDATE ec_conversas SET departamento_id=(SELECT MIN(id) FROM ec_departamentos) WHERE departamento_id IS NULL');
    }

    /** @template T @param callable():T $consulta @return T|list<mixed> */
    private function opcional(callable $consulta): array
    {
        try {
            $resultado = $consulta();
            return is_array($resultado) ? $resultado : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private function tela(string $nome, array $dados): void
    {
        $this->viewWithLayout('admin', 'admin/educaconnect/' . $nome, $dados + [
            'title' => 'EducaConnect', 'page_title' => 'EducaConnect',
            'current_page' => 'educaconnect', 'user' => $this->auth->getUser(),
            'csrf_token' => $this->generateCsrfToken(), 'flash' => $this->getFlashMessage(),
        ]);
    }
}
