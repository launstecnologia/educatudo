<?php

namespace App\Modulos\EducaConnect\Services;

use App\Core\Database;
use PDO;
use RuntimeException;

/**
 * Canal WhatsApp Web via Omni Z-API (tipo Z_API_WHATSAPP).
 *
 * Credenciais do workspace: Public Key (SDK) + Secret Key / Chave de API (Bearer).
 * @see https://developer.omni.z-api.io/authentication
 * @see https://developer.omni.z-api.io/connect/whatsapp-web
 * @see https://developer.omni.z-api.io/en/z-api/introduction
 */
final class CanalQrTesteService implements EnvioMetaInterface
{
    private const OMNI = 'https://api.omni.z-api.io';
    private const COMPAT = 'https://zapi.omni.z-api.io';
    private const TIPO = 'zapi';

    private function __construct(
        private int $escolaId,
        private string $canalId,
        private string $tokenCanal,
        private string $chavePublica,
        private string $chaveSecreta,
        private string $webhookSegredo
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
        if (!preg_match('/^[a-zA-Z0-9_-]{8,64}$/D', $instancia)) {
            return null;
        }
        $consulta = Database::createMasterPdo()->prepare(
            "SELECT identificador,credencial_cifrada,escola_id FROM ec_ativos WHERE tipo=:tipo AND identificador=:id AND ativo=1 LIMIT 1"
        );
        $consulta->execute(['tipo' => self::TIPO, 'id' => $instancia]);
        $row = $consulta->fetch(PDO::FETCH_ASSOC);
        return $row ? self::deLinha($row) : null;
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
        $publica = (string) ($json['public_key'] ?? '');
        $secreta = (string) ($json['secret_key'] ?? $json['api_key'] ?? $json['client_token'] ?? '');
        $webhook = (string) ($json['webhook_secret'] ?? '');
        $canalId = (string) $row['identificador'];
        if (!preg_match('/^[a-zA-Z0-9_-]{8,64}$/D', $canalId)
            || $token === '' || strpbrk($token, "\r\n") !== false
            || $secreta === '' || strpbrk($secreta, "\r\n") !== false
            || strlen($webhook) < 32) {
            return null;
        }
        return new self((int) $row['escola_id'], $canalId, $token, $publica, $secreta, $webhook);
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
             WHERE a.tipo='zapi' AND a.ativo=1"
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
     * Cadastro Omni: Public Key + Chave de API + canal WhatsApp Web.
     * Sem role ENTERPRISE, o canal deve ser criado no painel e informado aqui.
     *
     * @param string $canalId ID do canal no Omni (painel → Canais)
     * @param string $tokenCanal Token do canal (visível no painel do canal)
     */
    public static function salvar(
        int $escola,
        string $chavePublica,
        string $chaveApi,
        string $canalId = '',
        string $tokenCanal = ''
    ): self {
        if ($escola < 1) {
            throw new RuntimeException('Escola inválida.');
        }
        $chavePublica = trim($chavePublica);
        $chaveApi = trim($chaveApi);
        $canalId = trim($canalId);
        $tokenCanal = trim($tokenCanal);
        if (!self::chavePublicaValida($chavePublica)) {
            throw new RuntimeException('Informe a Public Key do Omni (começa com pk_live_ ou pk_).');
        }
        if (!self::chaveSecretaValida($chaveApi)) {
            throw new RuntimeException('Informe a Chave de API / Secret Key do Omni (começa com sk_live_ ou sk_).');
        }

        if ($canalId !== '' || $tokenCanal !== '') {
            if (!preg_match('/^[a-zA-Z0-9_-]{8,64}$/D', $canalId)
                || $tokenCanal === '' || strpbrk($tokenCanal, "\r\n") !== false) {
                throw new RuntimeException(
                    'Informe o ID e o token do canal WhatsApp Web (painel Omni) ou deixe ambos vazios para criar via API.'
                );
            }
        } else {
            // POST /v1/channels — cria canal WhatsApp Web e devolve id+token (Secret Key).
            // @see https://developer.omni.z-api.io/channels/create-channel
            $canalOmni = self::criarCanalWhatsappWeb($chaveApi, $escola);
            $canalId = (string) ($canalOmni['id'] ?? '');
            $tokenCanal = (string) ($canalOmni['token'] ?? '');
            if ($canalId === '' || $tokenCanal === '') {
                throw new RuntimeException(
                    'O Omni criou o canal sem devolver o token. Use uma Chave de API com permissão channel_tokens:read '
                    . 'ou informe o ID e o token do canal manualmente.'
                );
            }
        }

        $pdo = Database::createMasterPdo();
        $pdo->beginTransaction();
        try {
            $ocupada = $pdo->prepare(
                "SELECT escola_id FROM ec_ativos WHERE tipo=:tipo AND identificador=:id AND ativo=1 FOR UPDATE"
            );
            $ocupada->execute(['tipo' => self::TIPO, 'id' => $canalId]);
            $dono = $ocupada->fetch(PDO::FETCH_ASSOC);
            if ($dono && (int) $dono['escola_id'] !== $escola) {
                throw new RuntimeException('Este canal Omni já está vinculado a outra escola.');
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
                } catch (\Throwable $e) {
                    // gera novo segredo
                }
                if ((string) $existente['identificador'] !== $canalId) {
                    $pdo->prepare("UPDATE ec_ativos SET ativo=0, credencial_cifrada=NULL WHERE tipo=:tipo AND identificador=:id AND escola_id=:escola")
                        ->execute(['tipo' => self::TIPO, 'id' => $existente['identificador'], 'escola' => $escola]);
                }
            }

            $cifra = IntegracaoMetaService::cifrar(json_encode([
                'token' => $tokenCanal,
                'public_key' => $chavePublica,
                'secret_key' => $chaveApi,
                'webhook_secret' => $webhook,
            ], JSON_THROW_ON_ERROR));

            $pdo->prepare(
                "INSERT INTO ec_ativos (tipo, identificador, escola_id, conta_mensagens, credencial_cifrada, ativo)
                 VALUES (:tipo,:id,:escola,:conta,:cred,1)
                 ON DUPLICATE KEY UPDATE escola_id=VALUES(escola_id), conta_mensagens=VALUES(conta_mensagens),
                   credencial_cifrada=VALUES(credencial_cifrada), ativo=1"
            )->execute([
                'tipo' => self::TIPO,
                'id' => $canalId,
                'escola' => $escola,
                'conta' => $canalId,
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
            throw new RuntimeException('Não foi possível carregar o canal após salvar.');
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
        return $this->canalId;
    }

    public function chavePublica(): string
    {
        return $this->chavePublica;
    }

    public function identificador(): string
    {
        return 'qr:' . $this->canalId;
    }

    public function webhookUrl(): string
    {
        return self::basePublicaDaEscola($this->escolaId) . '/api/webhooks/educaconnect-zapi?token=' . rawurlencode($this->webhookSegredo);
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

    /**
     * @return array{ok:bool,url:string,mensagem:string}
     */
    public function configurarWebhook(): array
    {
        $url = $this->webhookUrl();
        if (!str_starts_with($url, 'https://')) {
            return [
                'ok' => false,
                'url' => $url,
                'mensagem' => 'O Omni só entrega webhook em URL pública. Use o domínio HTTPS da escola.',
            ];
        }
        // Formato Z_API mantém o payload que já parseamos; Bearer usa nosso segredo.
        $this->omni('POST', '/v1/channels/' . rawurlencode($this->canalId) . '/webhooks', [
            'url' => $url,
            'description' => 'EducaConnect escola ' . $this->escolaId,
            'events' => ['MESSAGE_RECEIVED'],
            'payloadFormat' => 'Z_API',
            'auth' => [
                'type' => 'BEARER',
                'token' => $this->webhookSegredo,
            ],
        ], [201, 200]);
        return [
            'ok' => true,
            'url' => $url,
            'mensagem' => 'Webhook de recebimento registrado no Omni Z-API.',
        ];
    }

    public function autorizarWebhook(?string $tokenQuery, ?string $headerTeste, ?string $authorization = null): bool
    {
        if (is_string($tokenQuery) && $tokenQuery !== '' && hash_equals($this->webhookSegredo, $tokenQuery)) {
            return true;
        }
        if (is_string($headerTeste) && $headerTeste !== '' && hash_equals($this->webhookSegredo, $headerTeste)) {
            return true;
        }
        if (is_string($authorization) && preg_match('/^Bearer\s+(\S+)/i', $authorization, $m)
            && hash_equals($this->webhookSegredo, $m[1])) {
            return true;
        }
        return false;
    }

    public function parear(): array
    {
        try {
            $webhook = $this->configurarWebhook();
        } catch (RuntimeException $erro) {
            $webhook = ['ok' => false, 'url' => $this->webhookUrl(), 'mensagem' => $erro->getMessage()];
        }

        // QR Code Omni — Secret Key só no backend.
        $qr = $this->omni('GET', '/v1/channels/' . rawurlencode($this->canalId) . '/zapi/qr-code/image');
        if (!empty($qr['connected'])) {
            return ['conectado' => true, 'webhook' => $webhook];
        }
        if (!empty($qr['challenge'])) {
            throw new RuntimeException('A Z-API pediu Passkey neste aparelho. Conclua no painel Omni e tente de novo.');
        }
        return ['conectado' => false, 'imagem' => self::imagemQr($qr), 'webhook' => $webhook];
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
            throw new RuntimeException('QR indisponível. Ative a assinatura do canal no Omni e atualize o pareamento.');
        }
        return $imagem;
    }

    public function mensagemRecebida(array $evento): ?array
    {
        if (($evento['type'] ?? '') !== 'ReceivedCallback' || !empty($evento['fromMe']) || !empty($evento['isGroup'])) {
            return null;
        }
        $origem = (string) ($evento['instanceId'] ?? $evento['channelId'] ?? '');
        if ($origem !== '' && $origem !== $this->canalId) {
            return null;
        }
        $telefone = preg_replace('/\D+/', '', (string) ($evento['phone'] ?? '')) ?? '';
        if ($telefone === '') {
            return null;
        }
        $texto = null;
        if (is_array($evento['text'] ?? null)) {
            $texto = $evento['text']['message'] ?? null;
        } elseif (is_string($evento['text'] ?? null)) {
            $texto = $evento['text'];
        }
        $id = $evento['messageId'] ?? null;
        $momento = filter_var($evento['momment'] ?? $evento['moment'] ?? null, FILTER_VALIDATE_INT);
        if (!is_string($texto) || trim($texto) === '' || !is_string($id) || $id === '' || strlen($id) > 255 || !$momento) {
            return null;
        }
        if ($momento > 9999999999) {
            $momento = (int) floor($momento / 1000);
        }
        if ($momento > time() + 60) {
            return null;
        }
        return ['id' => $id, 'from' => $telefone, 'timestamp' => $momento, 'type' => 'text', 'text' => ['body' => $texto]];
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
            $resposta = $this->compat('POST', 'send-text', [
                'phone' => $destino,
                'message' => $texto,
            ]);
        } catch (RuntimeException $erro) {
            return ['estado' => 'unknown', 'id' => null];
        }
        $id = $resposta['messageId'] ?? $resposta['id'] ?? null;
        return ['estado' => is_string($id) && $id !== '' ? 'accepted' : 'unknown', 'id' => $id];
    }

    private static function chavePublicaValida(string $valor): bool
    {
        return (bool) preg_match('/^pk_[a-z0-9_]{8,200}$/D', $valor);
    }

    private static function chaveSecretaValida(string $valor): bool
    {
        return (bool) preg_match('/^sk_[a-z0-9_]{8,200}$/D', $valor);
    }

    /**
     * Cria canal Z_API_WHATSAPP via POST /v1/channels (não depende de listagem ENTERPRISE).
     * @return array{id:string,token:string}
     */
    private static function criarCanalWhatsappWeb(string $chaveApi, int $escola): array
    {
        $nome = 'EducaTudo escola ' . $escola;
        try {
            $criado = self::omniComChave($chaveApi, 'POST', '/v1/channels', [
                'name' => $nome,
                'type' => 'Z_API_WHATSAPP',
            ], [201, 200]);
        } catch (RuntimeException $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'channel_name_in_use')) {
                $criado = self::omniComChave($chaveApi, 'POST', '/v1/channels', [
                    'name' => $nome . ' ' . substr(bin2hex(random_bytes(3)), 0, 6),
                    'type' => 'Z_API_WHATSAPP',
                ], [201, 200]);
            } elseif (str_contains($msg, 'channel_type_not_enabled')) {
                throw new RuntimeException(
                    'WhatsApp Web não está habilitado neste workspace Omni. Peça ao suporte do Omni para habilitar Z_API_WHATSAPP.',
                    0,
                    $e
                );
            } else {
                throw $e;
            }
        }

        return [
            'id' => (string) ($criado['id'] ?? ''),
            'token' => (string) ($criado['token'] ?? ''),
        ];
    }

    /** @param list<int>|null $ok */
    private function omni(string $metodo, string $caminho, ?array $corpo = null, ?array $ok = null): array
    {
        return self::omniComChave($this->chaveSecreta, $metodo, $caminho, $corpo, $ok);
    }

    /** @param list<int>|null $ok */
    private static function omniComChave(string $chaveApi, string $metodo, string $caminho, ?array $corpo = null, ?array $ok = null): array
    {
        $ok ??= [200];
        $url = self::OMNI . $caminho;
        $http = curl_init($url);
        $opcoes = [
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $chaveApi,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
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
        if (!in_array($status, $ok, true) || !is_array($json)) {
            $erro = is_array($json) ? (string) ($json['error'] ?? $json['message'] ?? '') : '';
            if (is_array($json['error'] ?? null)) {
                $erro = (string) ($json['error']['errors'][0]['name'] ?? $json['error']['errors'][0]['description'] ?? $erro);
            }
            if ($status === 403 && (str_contains($erro, 'plan_required') || str_contains((string) $resposta, 'plan_required'))) {
                throw new RuntimeException(
                    'A Omni recusou esta operação (plan_required). Informe o ID e o token do canal no formulário, '
                    . 'ou peça ao suporte Omni a liberação necessária para a Chave de API.'
                );
            }
            if ($erro === 'NEED_SIGN_ZAPI' || str_contains((string) $resposta, 'NEED_SIGN_ZAPI')) {
                throw new RuntimeException(
                    'O canal WhatsApp Web precisa de assinatura ativa no Omni antes do QR Code. Ative em app.omni.z-api.io.'
                );
            }
            throw new RuntimeException(
                $erro !== ''
                    ? ('Omni Z-API: ' . $erro)
                    : 'A Omni Z-API não respondeu. Confira a Chave de API (Secret Key) e as permissões.'
            );
        }
        return $json;
    }

    private function compat(string $metodo, string $acao, ?array $dados = null): array
    {
        $url = self::COMPAT . '/channels/' . rawurlencode($this->canalId)
            . '/token/' . rawurlencode($this->tokenCanal) . '/' . ltrim($acao, '/');
        $http = curl_init($url);
        $opcoes = [
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->chaveSecreta,
                'Content-Type: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_CUSTOMREQUEST => $metodo,
        ];
        if ($dados !== null) {
            $opcoes[CURLOPT_POSTFIELDS] = json_encode($dados, JSON_THROW_ON_ERROR);
        }
        curl_setopt_array($http, $opcoes);
        $corpo = curl_exec($http);
        $status = (int) curl_getinfo($http, CURLINFO_RESPONSE_CODE);
        curl_close($http);
        $json = is_string($corpo) ? json_decode($corpo, true) : null;
        if ($status < 200 || $status >= 300 || !is_array($json)) {
            throw new RuntimeException('A Omni Z-API não respondeu no envio. Confira canal, token e Chave de API.');
        }
        return $json;
    }
}
