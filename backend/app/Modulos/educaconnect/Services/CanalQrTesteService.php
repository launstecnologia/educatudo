<?php

namespace App\Modulos\EducaConnect\Services;

use App\Core\Database;
use PDO;
use RuntimeException;

/**
 * Canal WhatsApp Web via Z-API — uma instância por escola (cadastro no master).
 * @see https://developer.z-api.io/api-reference/introduction
 */
final class CanalQrTesteService implements EnvioMetaInterface
{
    private const BASE = 'https://api.z-api.io';
    private const TIPO = 'zapi';

    private function __construct(
        private int $escolaId,
        private string $instancia,
        private string $token,
        private string $clientToken,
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
        $client = (string) ($json['client_token'] ?? '');
        $webhook = (string) ($json['webhook_secret'] ?? '');
        $instancia = (string) $row['identificador'];
        if (!preg_match('/^[a-zA-Z0-9_-]{8,64}$/D', $instancia)
            || $token === '' || strpbrk($token, "\r\n") !== false
            || $client === '' || strpbrk($client, "\r\n") !== false
            || strlen($webhook) < 32) {
            return null;
        }
        return new self((int) $row['escola_id'], $instancia, $token, $client, $webhook);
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

    public static function salvar(int $escola, string $instancia, string $token, string $clientToken = ''): self
    {
        if ($escola < 1) {
            throw new RuntimeException('Escola inválida.');
        }
        $instancia = trim($instancia);
        $token = trim($token);
        $clientToken = trim($clientToken);
        if (!preg_match('/^[a-zA-Z0-9_-]{8,64}$/D', $instancia)
            || $token === '' || strpbrk($token, "\r\n") !== false
            || ($clientToken !== '' && strpbrk($clientToken, "\r\n") !== false)) {
            throw new RuntimeException('Informe ID da instância e token válidos da Z-API.');
        }
        if ($clientToken === '') {
            throw new RuntimeException('Informe o Client-Token da conta Z-API desta escola.');
        }

        $pdo = Database::createMasterPdo();
        $pdo->beginTransaction();
        try {
            $ocupada = $pdo->prepare(
                "SELECT escola_id FROM ec_ativos WHERE tipo=:tipo AND identificador=:id AND ativo=1 FOR UPDATE"
            );
            $ocupada->execute(['tipo' => self::TIPO, 'id' => $instancia]);
            $dono = $ocupada->fetch(PDO::FETCH_ASSOC);
            if ($dono && (int) $dono['escola_id'] !== $escola) {
                throw new RuntimeException('Esta instância Z-API já está vinculada a outra escola.');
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
                if ((string) $existente['identificador'] !== $instancia) {
                    $pdo->prepare("UPDATE ec_ativos SET ativo=0, credencial_cifrada=NULL WHERE tipo=:tipo AND identificador=:id AND escola_id=:escola")
                        ->execute(['tipo' => self::TIPO, 'id' => $existente['identificador'], 'escola' => $escola]);
                }
            }

            $cifra = IntegracaoMetaService::cifrar(json_encode([
                'token' => $token,
                'client_token' => $clientToken,
                'webhook_secret' => $webhook,
            ], JSON_THROW_ON_ERROR));

            $pdo->prepare(
                "INSERT INTO ec_ativos (tipo, identificador, escola_id, conta_mensagens, credencial_cifrada, ativo)
                 VALUES (:tipo,:id,:escola,:conta,:cred,1)
                 ON DUPLICATE KEY UPDATE escola_id=VALUES(escola_id), conta_mensagens=VALUES(conta_mensagens),
                   credencial_cifrada=VALUES(credencial_cifrada), ativo=1"
            )->execute([
                'tipo' => self::TIPO,
                'id' => $instancia,
                'escola' => $escola,
                'conta' => $instancia,
                'cred' => $cifra,
            ]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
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
        return $this->instancia;
    }

    public function identificador(): string
    {
        return 'qr:' . $this->instancia;
    }

    public function webhookUrl(): string
    {
        return self::basePublicaDaEscola($this->escolaId) . '/api/webhooks/educaconnect-zapi?token=' . rawurlencode($this->webhookSegredo);
    }

    /** URL-base do webhook (sem token) — útil na tela de configuração antes de salvar. */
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
                'mensagem' => 'A Z-API só aceita webhook HTTPS. Use o domínio HTTPS da escola (não .localhost).',
            ];
        }
        $this->requisitar('PUT', 'update-webhook-received', ['value' => $url]);
        return [
            'ok' => true,
            'url' => $url,
            'mensagem' => 'Webhook de recebimento enviado para a Z-API.',
        ];
    }

    public function autorizarWebhook(?string $tokenQuery, ?string $headerTeste): bool
    {
        if (is_string($tokenQuery) && $tokenQuery !== '' && hash_equals($this->webhookSegredo, $tokenQuery)) {
            return true;
        }
        if (is_string($headerTeste) && $headerTeste !== '' && hash_equals($this->webhookSegredo, $headerTeste)) {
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
        $situacao = $this->requisitar('GET', 'status');
        if (!empty($situacao['connected'])) {
            return ['conectado' => true, 'webhook' => $webhook];
        }
        $qr = $this->requisitar('GET', 'qr-code/image');
        if (!empty($qr['challenge'])) {
            throw new RuntimeException('A Z-API pediu Passkey neste aparelho. Conclua a autenticação no painel da Z-API e tente de novo.');
        }
        return ['conectado' => false, 'imagem' => self::imagemQr($qr), 'webhook' => $webhook];
    }

    public static function imagemQr(array $resultado): string
    {
        $imagem = (string) ($resultado['value'] ?? $resultado['base64'] ?? '');
        if (!str_starts_with($imagem, 'data:image/png;base64,')) {
            if (preg_match('/^[A-Za-z0-9+\/=]+$/', $imagem) && strlen($imagem) > 32) {
                $imagem = 'data:image/png;base64,' . $imagem;
            }
        }
        $bytes = base64_decode(substr($imagem, strlen('data:image/png;base64,')), true);
        if (!str_starts_with($imagem, 'data:image/png;base64,') || !is_string($bytes)
            || strlen($bytes) > 250000 || !str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            throw new RuntimeException('QR indisponível. Atualize o pareamento em instantes.');
        }
        return $imagem;
    }

    public function mensagemRecebida(array $evento): ?array
    {
        if (($evento['type'] ?? '') !== 'ReceivedCallback' || !empty($evento['fromMe']) || !empty($evento['isGroup'])) {
            return null;
        }
        if ((string) ($evento['instanceId'] ?? '') !== '' && (string) $evento['instanceId'] !== $this->instancia) {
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
            $resposta = $this->requisitar('POST', 'send-text', [
                'phone' => $destino,
                'message' => $texto,
            ]);
        } catch (RuntimeException $erro) {
            return ['estado' => 'unknown', 'id' => null];
        }
        $id = $resposta['messageId'] ?? $resposta['id'] ?? null;
        return ['estado' => is_string($id) && $id !== '' ? 'accepted' : 'unknown', 'id' => $id];
    }

    private function requisitar(string $metodo, string $acao, ?array $dados = null): array
    {
        $url = self::BASE . '/instances/' . rawurlencode($this->instancia)
            . '/token/' . rawurlencode($this->token) . '/' . ltrim($acao, '/');
        $http = curl_init($url);
        $opcoes = [
            CURLOPT_HTTPHEADER => [
                'Client-Token: ' . $this->clientToken,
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
            throw new RuntimeException('A Z-API não respondeu. Confira instância, token e Client-Token.');
        }
        return $json;
    }
}
