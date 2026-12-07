<?php

namespace App\Modulos\EducaConnect\Services;

use App\Core\Database;
use PDO;
use RuntimeException;

/**
 * Canal WhatsApp Web via uazapi (uma instância por escola).
 *
 * @see https://docs.uazapi.com/docs/getting-started
 * @see https://docs.uazapi.com/docs/authentication
 * @see https://docs.uazapi.com/reference/webhooks/messages.md
 */
final class CanalQrTesteService implements EnvioMetaInterface
{
    private const TIPO = 'uazapi';

    private function __construct(
        private int $escolaId,
        private string $instanciaId,
        private string $tokenInstancia,
        private string $baseUrl,
        private string $webhookSegredo,
        private string $tokenAdmin = ''
    ) {
    }

    public static function daEscola(int $escola): ?self
    {
        if ($escola < 1) {
            return null;
        }
        $consulta = Database::createMasterPdo()->prepare(
            "SELECT identificador,credencial_cifrada,escola_id FROM ec_ativos WHERE tipo=:tipo AND escola_id=:escola AND ativo=1 LIMIT 1"
        );
        $consulta->execute(['tipo' => self::TIPO, 'escola' => $escola]);
        $row = $consulta->fetch(PDO::FETCH_ASSOC);
        return $row ? self::deLinha($row) : null;
    }

    public static function daInstancia(string $instancia): ?self
    {
        if ($instancia === '' || strlen($instancia) > 128) {
            return null;
        }
        $consulta = Database::createMasterPdo()->prepare(
            "SELECT identificador,credencial_cifrada,escola_id FROM ec_ativos WHERE tipo=:tipo AND identificador=:id AND ativo=1 LIMIT 1"
        );
        $consulta->execute(['tipo' => self::TIPO, 'id' => $instancia]);
        $row = $consulta->fetch(PDO::FETCH_ASSOC);
        return $row ? self::deLinha($row) : null;
    }

    /**
     * Localiza o canal pelo token da instância (campo `token` do envelope uazapi).
     * Usa hash em conta_mensagens para lookup O(1).
     */
    public static function daTokenInstancia(string $token): ?self
    {
        if (strlen($token) < 8 || strlen($token) > 200) {
            return null;
        }
        $consulta = Database::createMasterPdo()->prepare(
            "SELECT identificador,credencial_cifrada,escola_id FROM ec_ativos
             WHERE tipo=:tipo AND conta_mensagens=:hash AND ativo=1 LIMIT 1"
        );
        $consulta->execute(['tipo' => self::TIPO, 'hash' => self::hashToken($token)]);
        $row = $consulta->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $canal = self::deLinha($row);
        return ($canal && hash_equals($canal->tokenInstancia, $token)) ? $canal : null;
    }

    private static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @param array{identificador:string,credencial_cifrada:?string,escola_id:int|string} $row */
    private static function deLinha(array $row): ?self
    {
        if (empty($row['credencial_cifrada'])) {
            return null;
        }
        try {
            $json = json_decode(IntegracaoMetaService::decifrar((string) $row['credencial_cifrada']), true);
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_array($json)) {
            return null;
        }
        $token = (string) ($json['token'] ?? '');
        $base = rtrim((string) ($json['base_url'] ?? ''), '/');
        $webhook = (string) ($json['webhook_secret'] ?? '');
        $admin = (string) ($json['admin_token'] ?? '');
        $id = (string) $row['identificador'];
        if ($id === '' || $token === '' || strpbrk($token, "\r\n") !== false
            || $base === '' || !self::baseUrlValida($base) || strlen($webhook) < 32) {
            return null;
        }
        if ($admin !== '' && (strpbrk($admin, "\r\n") !== false || strlen($admin) > 200)) {
            $admin = '';
        }
        return new self((int) $row['escola_id'], $id, $token, $base, $webhook, $admin);
    }

    /**
     * @return list<self>
     */
    public static function todosAtivos(): array
    {
        $linhas = Database::createMasterPdo()->query(
            "SELECT a.identificador,a.credencial_cifrada,a.escola_id
             FROM ec_ativos a
             JOIN escolas e ON e.id=a.escola_id AND e.ativo=1
             WHERE a.tipo='uazapi' AND a.ativo=1"
        )->fetchAll(PDO::FETCH_ASSOC);
        $lista = [];
        foreach ($linhas as $row) {
            $canal = self::deLinha($row);
            if ($canal) {
                $lista[] = $canal;
            }
        }
        return $lista;
    }

    /**
     * Cadastro uazapi por escola (Server URL, admintoken e token da instância).
     * - Com token da instância: vincula/atualiza.
     * - Sem token da instância + admintoken: cria instância nesta escola.
     * Campos de senha vazios preservam o valor já salvo.
     *
     * @see https://docs.uazapi.com/endpoint/post/instance~create
     */
    public static function salvar(int $escola, string $baseUrl, string $tokenInstancia = '', string $tokenAdmin = ''): self
    {
        if ($escola < 1) {
            throw new RuntimeException('Escola inválida.');
        }
        $baseUrl = rtrim(trim($baseUrl), '/');
        if (!self::baseUrlValida($baseUrl)) {
            throw new RuntimeException('Informe a Server URL da uazapi desta escola (HTTPS), ex.: https://seu-servidor.uazapi.com');
        }

        $tokenInstancia = trim($tokenInstancia);
        $tokenAdmin = trim($tokenAdmin);
        if ($tokenAdmin !== '' && (strpbrk($tokenAdmin, "\r\n") !== false || strlen($tokenAdmin) < 8 || strlen($tokenAdmin) > 200)) {
            throw new RuntimeException('admintoken uazapi inválido.');
        }

        $atualCanal = self::daEscola($escola);
        if ($tokenInstancia === '' && $atualCanal) {
            $tokenInstancia = $atualCanal->tokenInstancia;
        }
        if ($tokenAdmin === '' && $atualCanal) {
            $tokenAdmin = $atualCanal->tokenAdmin;
        }

        $instanciaId = '';
        if ($tokenInstancia !== '') {
            if (strpbrk($tokenInstancia, "\r\n") !== false || strlen($tokenInstancia) < 8 || strlen($tokenInstancia) > 200) {
                throw new RuntimeException('Token da instância uazapi inválido.');
            }
            $status = self::requisitarUrl($baseUrl, 'GET', '/instance/status', $tokenInstancia);
            $instanciaId = (string) ($status['instance']['id'] ?? $status['instance']['ID'] ?? '');
            if ($instanciaId === '') {
                $instanciaId = 'tok_' . substr(self::hashToken($tokenInstancia), 0, 24);
            }
        } elseif ($tokenAdmin !== '') {
            if ($atualCanal) {
                throw new RuntimeException(
                    'Esta escola já tem instância. Informe o token da instância para atualizar, ou desvincule antes de criar outra.'
                );
            }
            $criada = self::requisitarUrl($baseUrl, 'POST', '/instance/create', null, [
                'name' => 'educatudo-escola-' . $escola,
                'systemName' => 'EducaTudo',
                'adminField01' => (string) $escola,
            ], $tokenAdmin);
            $tokenInstancia = (string) ($criada['token'] ?? $criada['instance']['token'] ?? '');
            $instanciaId = (string) ($criada['instance']['id'] ?? $criada['id'] ?? '');
            if ($tokenInstancia === '') {
                throw new RuntimeException('A uazapi criou a instância sem devolver o token.');
            }
            if ($instanciaId === '') {
                $instanciaId = 'tok_' . substr(self::hashToken($tokenInstancia), 0, 24);
            }
        } else {
            throw new RuntimeException(
                'Informe o token da instância desta escola, ou o admintoken para criar uma instância nova.'
            );
        }

        $pdo = Database::createMasterPdo();
        $pdo->beginTransaction();
        try {
            $ocupada = $pdo->prepare(
                "SELECT escola_id FROM ec_ativos WHERE tipo=:tipo AND identificador=:id AND ativo=1 FOR UPDATE"
            );
            $ocupada->execute(['tipo' => self::TIPO, 'id' => $instanciaId]);
            $dono = $ocupada->fetch(PDO::FETCH_ASSOC);
            if ($dono && (int) $dono['escola_id'] !== $escola) {
                throw new RuntimeException('Esta instância uazapi já está vinculada a outra escola.');
            }

            $atual = $pdo->prepare(
                "SELECT identificador,credencial_cifrada FROM ec_ativos WHERE tipo=:tipo AND escola_id=:escola AND ativo=1 FOR UPDATE"
            );
            $atual->execute(['tipo' => self::TIPO, 'escola' => $escola]);
            $existente = $atual->fetch(PDO::FETCH_ASSOC);
            $webhook = bin2hex(random_bytes(24));
            if ($existente && !empty($existente['credencial_cifrada'])) {
                try {
                    $antigo = json_decode(IntegracaoMetaService::decifrar((string) $existente['credencial_cifrada']), true);
                    if (!empty($antigo['webhook_secret']) && strlen((string) $antigo['webhook_secret']) >= 32) {
                        $webhook = (string) $antigo['webhook_secret'];
                    }
                    if ($tokenAdmin === '' && !empty($antigo['admin_token'])) {
                        $tokenAdmin = (string) $antigo['admin_token'];
                    }
                } catch (\Throwable $e) {
                    // novo segredo
                }
                if ((string) $existente['identificador'] !== $instanciaId) {
                    $pdo->prepare("UPDATE ec_ativos SET ativo=0, credencial_cifrada=NULL WHERE tipo=:tipo AND identificador=:id AND escola_id=:escola")
                        ->execute(['tipo' => self::TIPO, 'id' => $existente['identificador'], 'escola' => $escola]);
                }
            }

            // Desativa vínculo Omni/Z-API legado da mesma escola.
            $pdo->prepare("UPDATE ec_ativos SET ativo=0, credencial_cifrada=NULL WHERE tipo='zapi' AND escola_id=:escola AND ativo=1")
                ->execute(['escola' => $escola]);

            $payloadCred = [
                'token' => $tokenInstancia,
                'base_url' => $baseUrl,
                'webhook_secret' => $webhook,
            ];
            if ($tokenAdmin !== '') {
                $payloadCred['admin_token'] = $tokenAdmin;
            }
            $cifra = IntegracaoMetaService::cifrar(json_encode($payloadCred, JSON_THROW_ON_ERROR));

            $pdo->prepare(
                "INSERT INTO ec_ativos (tipo, identificador, escola_id, conta_mensagens, credencial_cifrada, ativo)
                 VALUES (:tipo,:id,:escola,:conta,:cred,1)
                 ON DUPLICATE KEY UPDATE escola_id=VALUES(escola_id), conta_mensagens=VALUES(conta_mensagens),
                   credencial_cifrada=VALUES(credencial_cifrada), ativo=1"
            )->execute([
                'tipo' => self::TIPO,
                'id' => $instanciaId,
                'escola' => $escola,
                'conta' => self::hashToken($tokenInstancia),
                'cred' => $cifra,
            ]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        }

        $canal = self::daEscola($escola);
        if (!$canal) {
            throw new RuntimeException('Não foi possível carregar a instância após salvar.');
        }
        return $canal;
    }

    public static function desativar(int $escola): void
    {
        Database::createMasterPdo()->prepare(
            "UPDATE ec_ativos SET ativo=0, credencial_cifrada=NULL WHERE tipo=:tipo AND escola_id=:escola AND ativo=1"
        )->execute(['tipo' => self::TIPO, 'escola' => $escola]);
    }

    public function escolaId(): int
    {
        return $this->escolaId;
    }

    public function instanciaId(): string
    {
        return $this->instanciaId;
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    public function temTokenAdmin(): bool
    {
        return $this->tokenAdmin !== '';
    }

    public function identificador(): string
    {
        return 'qr:' . $this->instanciaId;
    }

    public function webhookUrl(): string
    {
        return self::webhookBaseDaEscola($this->escolaId) . '?escola=' . $this->escolaId
            . '&token=' . rawurlencode($this->webhookSegredo);
    }

    public static function webhookBaseDaEscola(int $escolaId): string
    {
        return self::basePublicaDaEscola($escolaId) . '/api/webhooks/educaconnect-zapi';
    }

    public static function basePublicaDaEscola(int $escolaId): string
    {
        if ($escolaId < 1) {
            throw new RuntimeException('Escola inválida.');
        }
        $consulta = Database::createMasterPdo()->prepare('SELECT dominio, slug FROM escolas WHERE id = :id LIMIT 1');
        $consulta->execute(['id' => $escolaId]);
        $escola = $consulta->fetch(PDO::FETCH_ASSOC) ?: [];
        $dominio = strtolower(trim((string) ($escola['dominio'] ?? '')));
        $dominio = preg_replace('/:\d+$/', '', $dominio) ?? '';
        if ($dominio !== '' && !str_contains($dominio, '/') && !str_contains($dominio, ' ')) {
            $https = !str_ends_with($dominio, '.localhost') && $dominio !== 'localhost';
            return ($https ? 'https://' : 'http://') . $dominio;
        }
        if (defined('URL') && is_string(URL) && URL !== '') {
            return rtrim(URL, '/');
        }
        throw new RuntimeException('Cadastre o domínio da escola para montar a URL HTTPS do webhook.');
    }

    public function webhookEhHttps(): bool
    {
        return str_starts_with($this->webhookUrl(), 'https://');
    }

    public function autorizarWebhook(?string $tokenQuery, ?string $headerTeste, ?string $authorization = null, ?string $tokenPayload = null): bool
    {
        if (is_string($tokenQuery) && $tokenQuery !== '' && hash_equals($this->webhookSegredo, $tokenQuery)) {
            return true;
        }
        if (is_string($headerTeste) && $headerTeste !== '' && hash_equals($this->webhookSegredo, $headerTeste)) {
            return true;
        }
        if (is_string($tokenPayload) && $tokenPayload !== '' && hash_equals($this->tokenInstancia, $tokenPayload)) {
            return true;
        }
        return false;
    }

    public function parear(): array
    {
        $status = $this->requisitar('GET', '/instance/status');
        if (!empty($status['status']['connected']) || (($status['instance']['status'] ?? '') === 'connected')) {
            return ['conectado' => true];
        }

        // Inicia QR se ainda não estiver connecting com QR disponível.
        $qr = (string) ($status['instance']['qrcode'] ?? '');
        if ($qr === '') {
            $conexao = $this->requisitar('POST', '/instance/connect', new \stdClass());
            $qr = (string) ($conexao['instance']['qrcode'] ?? $conexao['qrcode'] ?? '');
            if (!empty($conexao['status']['connected']) || !empty($conexao['connected'])) {
                return ['conectado' => true];
            }
            // Atualiza status para pegar QR fresco.
            if ($qr === '') {
                $status = $this->requisitar('GET', '/instance/status');
                $qr = (string) ($status['instance']['qrcode'] ?? '');
                if (!empty($status['status']['connected'])) {
                    return ['conectado' => true];
                }
            }
        }

        return ['conectado' => false, 'imagem' => self::imagemQr(['qrcode' => $qr, 'value' => $qr])];
    }

    public static function imagemQr(array $resultado): string
    {
        $imagem = (string) ($resultado['qrcode'] ?? $resultado['value'] ?? $resultado['base64'] ?? '');
        if (!str_starts_with($imagem, 'data:image/png;base64,')) {
            if (preg_match('/^[A-Za-z0-9+\/=]+$/', $imagem) && strlen($imagem) > 32) {
                $imagem = 'data:image/png;base64,' . $imagem;
            }
        }
        $bytes = base64_decode(substr($imagem, strlen('data:image/png;base64,')), true);
        if (!str_starts_with($imagem, 'data:image/png;base64,') || !is_string($bytes)
            || strlen($bytes) > 250000 || !str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            throw new RuntimeException('QR indisponível. Clique em consultar conexão novamente em alguns segundos.');
        }
        return $imagem;
    }

    public function mensagemRecebida(array $evento): ?array
    {
        if (($evento['EventType'] ?? '') !== 'messages') {
            return null;
        }
        $msg = is_array($evento['message'] ?? null) ? $evento['message'] : null;
        if ($msg === null) {
            return null;
        }
        if (!empty($msg['fromMe']) || !empty($msg['isGroup']) || !empty($msg['wasSentByApi'])) {
            return null;
        }
        $texto = trim((string) ($msg['text'] ?? ''));
        if ($texto === '' && is_array($msg['content'] ?? null)) {
            $texto = trim((string) ($msg['content']['caption'] ?? ''));
        }
        $id = (string) ($msg['messageid'] ?? $msg['id'] ?? '');
        $chat = (string) ($msg['chatid'] ?? $msg['sender'] ?? '');
        $telefone = preg_replace('/\D+/', '', explode('@', $chat)[0] ?? '') ?? '';
        $momento = filter_var($msg['messageTimestamp'] ?? null, FILTER_VALIDATE_INT);
        $tipo = self::tipoMensagemRecebida((string) ($msg['messageType'] ?? ''), $texto);
        if ($tipo === null || $id === '' || strlen($id) > 255 || $telefone === '' || !$momento) {
            return null;
        }
        if ($tipo === 'text' && $texto === '') {
            return null;
        }
        if ($momento > 9999999999) {
            $momento = (int) floor($momento / 1000);
        }
        if ($momento > time() + 60) {
            return null;
        }
        if ($tipo === 'text') {
            return ['id' => $id, 'from' => $telefone, 'timestamp' => $momento, 'type' => 'text', 'text' => ['body' => $texto]];
        }
        $bloco = ['id' => $id, 'body' => mb_substr($texto, 0, 1024)];
        $mime = '';
        if (is_array($msg['content'] ?? null)) {
            $mime = strtolower(trim((string) ($msg['content']['mimetype'] ?? '')));
        }
        if ($mime !== '' && strlen($mime) <= 80) {
            $bloco['mime'] = $mime;
        }
        return ['id' => $id, 'from' => $telefone, 'timestamp' => $momento, 'type' => $tipo, $tipo => $bloco];
    }

    /** Converte o messageType da uazapi para o tipo gravado na conversa. */
    private static function tipoMensagemRecebida(string $bruto, string $texto): ?string
    {
        $nome = strtolower((string) preg_replace('/[^a-z]/i', '', $bruto));
        $mapa = [
            'conversation' => 'text',
            'extendedtextmessage' => 'text',
            'text' => 'text',
            'imagemessage' => 'image',
            'image' => 'image',
            'stickermessage' => 'image',
            'sticker' => 'image',
            'videomessage' => 'video',
            'video' => 'video',
            'audiomessage' => 'audio',
            'pttmessage' => 'audio',
            'audio' => 'audio',
            'ptt' => 'audio',
            'documentmessage' => 'document',
            'documentwithcaptionmessage' => 'document',
            'document' => 'document',
        ];
        if (isset($mapa[$nome])) {
            return $mapa[$nome];
        }
        if ($nome === '' && $texto !== '') {
            return 'text';
        }
        return null;
    }

    /**
     * Baixa a mídia de uma mensagem recebida para um arquivo temporário.
     *
     * @see https://docs.uazapi.com/endpoint/post/message~download
     */
    public function copiarMidia(string $idMensagem): string
    {
        if ($idMensagem === '' || strlen($idMensagem) > 255) {
            throw new RuntimeException('Mídia indisponível.');
        }
        $resposta = $this->requisitar('POST', '/message/download', [
            'id' => $idMensagem,
            'return_base64' => false,
            'generate_mp3' => false,
        ], 45);
        $url = (string) ($resposta['fileURL'] ?? '');
        if (!self::urlPublicaHttps($url)) {
            throw new RuntimeException('Mídia indisponível.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'ecin');
        if ($tmp === false) {
            throw new RuntimeException('Mídia indisponível.');
        }
        $arquivo = fopen($tmp, 'wb');
        if ($arquivo === false) {
            @unlink($tmp);
            throw new RuntimeException('Mídia indisponível.');
        }
        $limite = 16 * 1024 * 1024;
        $http = curl_init($url);
        $opcoes = [
            CURLOPT_FILE => $arquivo,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 40,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => static function ($transferencia, $totalBaixar, $baixado, $totalEnviar, $enviado) use ($limite): int {
                return $baixado > $limite ? 1 : 0;
            },
        ];
        if (defined('CURLPROTO_HTTPS')) {
            $opcoes[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
            $opcoes[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        curl_setopt_array($http, $opcoes);
        $ok = curl_exec($http);
        $status = (int) curl_getinfo($http, CURLINFO_RESPONSE_CODE);
        curl_close($http);
        fclose($arquivo);
        if ($ok !== true || $status < 200 || $status >= 300 || !is_file($tmp) || (int) filesize($tmp) < 1 || (int) filesize($tmp) > $limite) {
            @unlink($tmp);
            throw new RuntimeException('Mídia indisponível.');
        }
        return $tmp;
    }

    /**
     * Edita o texto de uma mensagem enviada por esta instância.
     *
     * @see https://docs.uazapi.com/reference/editMessage.md
     */
    public function editarMensagem(string $idMeta, string $texto): string
    {
        $idMeta = trim($idMeta);
        $texto = trim($texto);
        if ($idMeta === '' || strlen($idMeta) > 255 || $texto === '' || mb_strlen($texto) > 4096) {
            throw new RuntimeException('Não foi possível editar a mensagem.');
        }
        $resposta = $this->requisitar('POST', '/message/edit', [
            'id' => $idMeta,
            'text' => $texto,
        ]);
        $novo = trim((string) ($resposta['messageid'] ?? ''));
        if ($novo === '') {
            $completo = trim((string) ($resposta['id'] ?? ''));
            $novo = str_contains($completo, ':') ? (explode(':', $completo, 2)[1] ?? '') : $completo;
        }
        return $novo !== '' ? $novo : $idMeta;
    }

    private static function urlPublicaHttps(string $url): bool
    {
        $partes = parse_url($url);
        if (!is_array($partes) || ($partes['scheme'] ?? '') !== 'https' || empty($partes['host'])) {
            return false;
        }
        $host = strtolower((string) $partes['host']);
        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }
        return (bool) filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    }

    /**
     * Recibos de entrega/leitura (EventType messages_update).
     *
     * @return list<array{id:string,status:string}>
     * @see https://docs.uazapi.com/reference/webhooks/messages_update.md
     */
    public function atualizacoesStatus(array $evento): array
    {
        if (($evento['EventType'] ?? '') !== 'messages_update') {
            return [];
        }
        $bloco = is_array($evento['event'] ?? null) ? $evento['event'] : [];
        $ids = $bloco['MessageIDs'] ?? [];
        if (!is_array($ids) || $ids === []) {
            return [];
        }

        $estadoBruto = (string) ($evento['state'] ?? $bloco['Type'] ?? $bloco['state'] ?? '');
        if (($evento['type'] ?? '') === 'GroupReceipts' || ($bloco['Type'] ?? '') === 'GroupReceipts') {
            $estadoBruto = '';
            foreach (($bloco['Receipts'] ?? []) as $recibo) {
                if (!is_array($recibo)) {
                    continue;
                }
                $candidato = (string) ($recibo['state'] ?? '');
                if (self::normalizarEstadoRecibo($candidato) === 'read') {
                    $estadoBruto = 'Read';
                    break;
                }
                if (self::normalizarEstadoRecibo($candidato) === 'delivered' && $estadoBruto !== 'Read') {
                    $estadoBruto = 'Delivered';
                }
            }
        }

        $estado = self::normalizarEstadoRecibo($estadoBruto);
        if ($estado === null) {
            return [];
        }

        $lista = [];
        foreach ($ids as $id) {
            $id = (string) $id;
            if ($id === '' || strlen($id) > 255) {
                continue;
            }
            $lista[] = ['id' => $id, 'status' => $estado];
        }
        return $lista;
    }

    private static function normalizarEstadoRecibo(string $estado): ?string
    {
        return match (strtolower(trim($estado))) {
            'sent' => 'sent',
            'delivered' => 'delivered',
            'read', 'played' => 'read',
            'failed' => 'failed',
            default => null,
        };
    }

    public function enviarTexto(string $numero, string $token, string $destino, string $texto, string $referencia): array
    {
        if ($numero !== $this->identificador()) {
            return ['estado' => 'failed', 'id' => null];
        }
        $destino = preg_replace('/\D+/', '', $destino) ?? '';
        if ($destino === '') {
            return ['estado' => 'failed', 'id' => null];
        }
        try {
            $resposta = $this->requisitar('POST', '/send/text', [
                'number' => $destino,
                'text' => $texto,
            ]);
        } catch (RuntimeException $erro) {
            return ['estado' => 'unknown', 'id' => null];
        }
        $id = $resposta['messageid'] ?? $resposta['id'] ?? $resposta['message']['messageid'] ?? $resposta['message']['id'] ?? null;
        return ['estado' => is_string($id) && $id !== '' ? 'accepted' : 'unknown', 'id' => $id];
    }

    /**
     * Envia imagem/áudio/vídeo/documento já armazenados localmente (chave MidiaService).
     *
     * @param array<string,mixed> $dados
     * @param array<string,mixed> $config
     * @return array{estado:string,id:?string}
     * @see https://docs.uazapi.com/endpoint/post/send~media
     */
    public function enviarMidiaLocal(string $destino, array $dados, array $config = []): array
    {
        $destino = preg_replace('/\D+/', '', $destino) ?? '';
        $chave = (string) ($dados['chave'] ?? '');
        $mime = (string) ($dados['mime'] ?? '');
        $tipo = (string) ($dados['tipo'] ?? '');
        if ($destino === '' || $chave === '' || $mime === '' || $tipo === '') {
            return ['estado' => 'failed', 'id' => null];
        }
        $mimesOk = [
            'image/png' => 'image',
            'image/jpeg' => 'image',
            'application/pdf' => 'document',
            'audio/mpeg' => 'audio',
            'audio/ogg' => 'audio',
            'audio/webm' => 'audio',
            'audio/mp4' => 'audio',
            'audio/aac' => 'audio',
            'video/webm' => 'audio',
            'video/mp4' => 'video',
        ];
        if (($mimesOk[$mime] ?? null) !== $tipo) {
            return ['estado' => 'failed', 'id' => null];
        }
        try {
            $bytes = MidiaService::ler($config, $chave);
        } catch (RuntimeException $erro) {
            return ['estado' => 'failed', 'id' => null];
        }
        if ($bytes === '' || strlen($bytes) > MidiaService::LIMITE) {
            return ['estado' => 'failed', 'id' => null];
        }
        $tipoEnvio = $tipo;
        if (!empty($dados['ptt']) && $tipo === 'audio' && in_array($mime, ['audio/ogg', 'audio/webm', 'video/webm'], true)) {
            $tipoEnvio = 'ptt';
        }
        $corpo = [
            'number' => $destino,
            'type' => $tipoEnvio,
            'file' => 'data:' . $mime . ';base64,' . base64_encode($bytes),
        ];
        $nome = basename(trim((string) ($dados['nome_arquivo'] ?? '')));
        $nome = preg_replace('/[^\w.\- ()\[\]]+/u', '_', $nome) ?? '';
        if ($tipo === 'document' && $nome !== '') {
            $corpo['docName'] = mb_substr($nome, 0, 120);
        }
        try {
            $resposta = $this->requisitar('POST', '/send/media', $corpo, 90);
        } catch (RuntimeException $erro) {
            return ['estado' => 'unknown', 'id' => null];
        }
        $id = $resposta['messageid'] ?? $resposta['id'] ?? $resposta['message']['messageid'] ?? $resposta['message']['id'] ?? null;
        return ['estado' => is_string($id) && $id !== '' ? 'accepted' : 'unknown', 'id' => $id];
    }

    /**
     * Nome e foto do contato via uazapi.
     *
     * @return array{nome:?string,foto:?string}
     * @see https://docs.uazapi.com/endpoint/post/chat~details
     */
    public function detalhesContato(string $telefone): array
    {
        $telefone = preg_replace('/\D+/', '', $telefone) ?? '';
        if (strlen($telefone) < 10 || strlen($telefone) > 15) {
            return ['nome' => null, 'foto' => null];
        }
        try {
            $resposta = $this->requisitar('POST', '/chat/details', [
                'number' => $telefone,
                'preview' => true,
            ]);
        } catch (RuntimeException $erro) {
            return ['nome' => null, 'foto' => null];
        }
        $nome = trim((string) ($resposta['name'] ?? $resposta['wa_name'] ?? $resposta['wa_contactName'] ?? ''));
        $foto = trim((string) ($resposta['imagePreview'] ?? $resposta['image'] ?? ''));
        if ($foto !== '' && !preg_match('#^https://#i', $foto)) {
            $foto = '';
        }
        return [
            'nome' => $nome !== '' ? mb_substr($nome, 0, 160) : null,
            'foto' => $foto !== '' ? $foto : null,
        ];
    }

    private static function baseUrlValida(string $url): bool
    {
        if (!preg_match('#^https://[a-zA-Z0-9.-]+(?::\d+)?$#D', $url) && !preg_match('#^http://[a-zA-Z0-9.-]+(?::\d+)?$#D', $url)) {
            return false;
        }
        return !str_contains($url, ' ') && !str_contains($url, '\\');
    }

    private function requisitar(string $metodo, string $caminho, mixed $corpo = null, int $timeout = 25): array
    {
        return self::requisitarUrl($this->baseUrl, $metodo, $caminho, $this->tokenInstancia, $corpo, null, $timeout);
    }

    /**
     * @param mixed $corpo array|object|null
     */
    private static function requisitarUrl(
        string $base,
        string $metodo,
        string $caminho,
        ?string $tokenInstancia,
        mixed $corpo = null,
        ?string $adminToken = null,
        int $timeout = 25
    ): array {
        $url = rtrim($base, '/') . $caminho;
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        if ($adminToken !== null && $adminToken !== '') {
            $headers[] = 'admintoken: ' . $adminToken;
        } elseif ($tokenInstancia !== null && $tokenInstancia !== '') {
            $headers[] = 'token: ' . $tokenInstancia;
        }
        $http = curl_init($url);
        $opcoes = [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => max(5, min(120, $timeout)),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_CUSTOMREQUEST => $metodo,
        ];
        if ($corpo !== null) {
            $opcoes[CURLOPT_POSTFIELDS] = json_encode($corpo, JSON_THROW_ON_ERROR);
        }
        curl_setopt_array($http, $opcoes);
        $resposta = curl_exec($http);
        $status = (int) curl_getinfo($http, CURLINFO_RESPONSE_CODE);
        curl_close($http);
        $json = is_string($resposta) ? json_decode($resposta, true) : null;
        if ($status < 200 || $status >= 300 || !is_array($json)) {
            $erro = is_array($json) ? (string) ($json['error'] ?? $json['message'] ?? $json['response'] ?? '') : '';
            throw new RuntimeException(
                $erro !== ''
                    ? ('uazapi: ' . $erro)
                    : 'A uazapi não respondeu. Confira Server URL e token da instância.'
            );
        }
        return $json;
    }
}
