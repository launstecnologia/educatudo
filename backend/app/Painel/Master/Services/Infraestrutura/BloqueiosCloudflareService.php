<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Bloqueio de IP na borda da Cloudflare (IP Access Rules da zona), a partir do mapa.
 *
 * Exige no token a permissão Zone → Firewall Services → Edit. A regra vale para todos os
 * subdomínios da zona e some ao desbloquear. Só mexe nas regras de IP com modo "block".
 *
 * Proteções: recusa IP inválido, privado/reservado, da própria Cloudflare (bloquear não
 * adianta e pode derrubar quem usa WARP), o IP do servidor de origem e o IP de quem está
 * pedindo o bloqueio (para o master não se trancar fora).
 */
final class BloqueiosCloudflareService
{
    private const API = 'https://api.cloudflare.com/client/v4';
    public const PREFIXO_NOTA = 'Mapa infra';

    /** @var callable(string,string,?string):array{status:int,json:array} */
    private $http;

    public function __construct(private string $token, private string $zona, ?callable $http = null)
    {
        $this->http = $http ?? function (string $metodo, string $caminho, ?string $corpo): array {
            $r = SuporteInfraestrutura::http($metodo, self::API . $caminho, [
                'Authorization: Bearer ' . $this->token,
                'Content-Type: application/json',
            ], $corpo, 15);
            return ['status' => (int) $r['status'], 'json' => (array) json_decode((string) $r['corpo'], true)];
        };
    }

    public static function padrao(): ?self
    {
        $token = SuporteInfraestrutura::env('CLOUDFLARE_API_TOKEN');
        $zona = SuporteInfraestrutura::env('CLOUDFLARE_ZONE_ID');
        return $token === '' || $zona === '' ? null : new self($token, $zona);
    }

    /** @return array{bloqueios?:list<array{id:string,ip:string,nota:string,criado_em:string}>,erro?:string} */
    public function listar(): array
    {
        $r = ($this->http)('GET', '/zones/' . $this->zona . '/firewall/access_rules/rules?mode=block&configuration.target=ip&per_page=100&order=created_on&direction=desc', null);
        if (empty($r['json']['success'])) {
            return ['erro' => $this->erro($r, 'listar os bloqueios')];
        }
        $lista = [];
        foreach ((array) ($r['json']['result'] ?? []) as $regra) {
            $lista[] = [
                'id' => (string) ($regra['id'] ?? ''),
                'ip' => (string) ($regra['configuration']['value'] ?? ''),
                'nota' => (string) ($regra['notes'] ?? ''),
                'criado_em' => (string) ($regra['created_on'] ?? ''),
            ];
        }
        return ['bloqueios' => $lista];
    }

    /**
     * @param list<string> $protegidos IPs que nunca podem ser bloqueados (quem pede, servidor de origem)
     * @return array{ok:bool,id?:string,erro?:string}
     */
    public function bloquear(string $ip, string $motivo, string $quem, array $protegidos = []): array
    {
        $ip = trim($ip);
        $recusa = self::motivoRecusa($ip, $protegidos);
        if ($recusa !== null) {
            return ['ok' => false, 'erro' => $recusa];
        }
        $nota = mb_substr(self::PREFIXO_NOTA . ' (' . $quem . ' em ' . gmdate('d/m/Y H:i') . ' UTC): ' . trim($motivo), 0, 500);
        $r = ($this->http)('POST', '/zones/' . $this->zona . '/firewall/access_rules/rules', (string) json_encode([
            'mode' => 'block',
            'configuration' => ['target' => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 'ip6' : 'ip', 'value' => $ip],
            'notes' => $nota,
        ], JSON_UNESCAPED_UNICODE));
        if (empty($r['json']['success'])) {
            $msgs = implode(' ', array_column((array) ($r['json']['errors'] ?? []), 'message'));
            if (stripos($msgs, 'duplicate') !== false || stripos($msgs, 'already exists') !== false) {
                return ['ok' => true, 'id' => '', 'erro' => 'Este IP já estava bloqueado.'];
            }
            return ['ok' => false, 'erro' => $this->erro($r, 'bloquear')];
        }
        return ['ok' => true, 'id' => (string) ($r['json']['result']['id'] ?? '')];
    }

    /** @return array{ok:bool,erro?:string} */
    public function desbloquear(string $id): array
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $id)) {
            return ['ok' => false, 'erro' => 'Regra inválida.'];
        }
        $r = ($this->http)('DELETE', '/zones/' . $this->zona . '/firewall/access_rules/rules/' . $id, null);
        if (empty($r['json']['success'])) {
            return ['ok' => false, 'erro' => $this->erro($r, 'desbloquear')];
        }
        return ['ok' => true];
    }

    /** Por que este IP não pode ser bloqueado (ou null se pode). Função pura. */
    public static function motivoRecusa(string $ip, array $protegidos = []): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return 'IP inválido.';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return 'IP privado ou reservado: não passa pela Cloudflare.';
        }
        if (TrafegoCloudflareService::daCloudflare($ip)) {
            return 'IP da própria rede da Cloudflare (Worker/WARP): bloquear derruba gente legítima. Use uma regra por caminho ou user-agent.';
        }
        foreach ($protegidos as $p) {
            if ($p !== '' && @inet_pton($p) !== false && inet_pton($p) === @inet_pton($ip)) {
                return 'Este IP é o seu ou o do servidor da plataforma: bloquear tiraria o acesso.';
            }
        }
        return null;
    }

    private function erro(array $r, string $acao): string
    {
        $msgs = array_column((array) ($r['json']['errors'] ?? []), 'message');
        $texto = $msgs ? implode(' | ', $msgs) : 'HTTP ' . ($r['status'] ?? 0);
        $texto = (string) preg_replace('/[0-9a-f]{32}/i', '…', $texto);
        if (($r['status'] ?? 0) === 403 || stripos($texto, 'auth') !== false) {
            return 'A Cloudflare não deixou ' . $acao . ': o token precisa da permissão Zone → Firewall Services → Edit.';
        }
        return 'A Cloudflare recusou ' . $acao . ': ' . mb_substr($texto, 0, 200);
    }
}
