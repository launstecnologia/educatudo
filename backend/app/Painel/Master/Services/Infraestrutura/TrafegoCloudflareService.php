<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Quem está batendo na borda da Cloudflare: IPs, caminhos, status, países e navegadores.
 *
 * Usa httpRequestsAdaptiveGroups da GraphQL Analytics API (o mesmo token só leitura do mapa).
 * No plano Free não vêm ASN, referer nem query string, e os eventos do firewall (quem foi
 * barrado) ficam indisponíveis. Os números são amostrados pela Cloudflare: são estimativas.
 *
 * Cada IP recebe uma classificação para destacar o que merece atenção:
 *  - suspeito:   procura arquivos sensíveis (.env, wp-admin…), muitos erros ou sem navegador fora do Brasil
 *  - robo:       robô declarado no user-agent ou nenhum user-agent
 *  - buscador:   Google, Bing e afins
 *  - integracao: serviços conhecidos da plataforma (monitor, webhooks)
 *  - normal:     navegador comum
 */
final class TrafegoCloudflareService
{
    private const URL = 'https://api.cloudflare.com/client/v4/graphql';

    /** Período → segundos. */
    public const PERIODOS = ['1h' => 3600, '24h' => 86400, '7d' => 604800];

    /** Caminhos que só quem varre o site procura. */
    private const VARREDURA = '~(^/\.(env|git|aws|ssh|svn|hg|DS_Store|htpasswd|htaccess)'
        . '|/wp-(admin|login|content|includes|config)|xmlrpc\.php|phpmyadmin|/pma/|/cgi-bin/|/vendor/phpunit'
        . '|\.(sql|bak|old|swp|zip|tar|gz|rar|7z)$|/actuator|/server-status|/boaform|/HNAP1|/owa/|/autodiscover'
        . '|/console/|/solr/|/jenkins|/telescope|/_ignition|/debug/|/config\.(json|yml|php)|/\.vscode|/sftp-config)~i';

    private const BUSCADORES = '~(googlebot|bingbot|applebot|yandex|duckduckbot|baiduspider|google-inspectiontool|adsbot-google|facebookexternalhit|whatsapp|telegrambot)~i';

    private const ROBOS = '~(bot\b|bot/|crawl|spider|slurp|curl/|wget|python|go-http|httpclient|java/|okhttp|scrapy|masscan|zgrab|nmap|nikto|sqlmap|nuclei|headless|libwww|axios/|node-fetch|undici|postman|insomnia)~i';

    /** Ferramentas de varredura/ataque: quem usa isso está testando o site atrás de falhas. */
    private const FERRAMENTAS = '~(fuzz faster u fool|ffuf|nuclei|sqlmap|nikto|gobuster|dirbuster|dirb/|wfuzz|feroxbuster|masscan|zgrab|nmap|wpscan|acunetix|nessus|openvas|burp|httpx|katana|jaeles|whatweb|commix|hydra)~i';

    /** Faixas da própria Cloudflare (Workers/WARP): bloquear o IP não resolve. https://www.cloudflare.com/ips */
    private const FAIXAS_CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '104.28.0.0/16', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /** Integrações conhecidas da plataforma (user-agent contém). */
    private const INTEGRACOES = ['EducaTudo-Monitor' => 'monitor da plataforma', 'uazapiGO' => 'webhook do WhatsApp (Z-API)', 'SupabaseEdgeRuntime' => 'Supabase'];

    /**
     * @param callable|null $http fn(string $query, array $variaveis): array resposta decodificada (para testes)
     */
    public static function listar(string $periodo, ?callable $http = null): array
    {
        $periodo = isset(self::PERIODOS[$periodo]) ? $periodo : '1h';
        $token = SuporteInfraestrutura::env('CLOUDFLARE_API_TOKEN');
        $zona = SuporteInfraestrutura::env('CLOUDFLARE_ZONE_ID');
        if ($http === null && ($token === '' || $zona === '')) {
            return ['erro' => 'Defina CLOUDFLARE_API_TOKEN e CLOUDFLARE_ZONE_ID no .env para ver o tráfego da Cloudflare.'];
        }

        $agora = time();
        $variaveis = [
            'zona' => $zona,
            'desde' => gmdate('Y-m-d\TH:i:s\Z', $agora - self::PERIODOS[$periodo]),
            'ate' => gmdate('Y-m-d\TH:i:s\Z', $agora),
        ];
        $f = 'filter: {datetime_geq: $desde, datetime_lt: $ate}';
        $fErro = 'filter: {datetime_geq: $desde, datetime_lt: $ate, edgeResponseStatus_geq: 400}';
        $grupo = static fn (string $alias, int $limite, string $filtro, string $dims): string =>
            "$alias: httpRequestsAdaptiveGroups(limit: $limite, $filtro, orderBy: [count_DESC]) { count dimensions { $dims } }";
        $query = 'query ($zona: string!, $desde: Time!, $ate: Time!) { viewer { zones(filter: {zoneTag: $zona}) { '
            . implode(' ', [
                $grupo('ips', 40, $f, 'clientIP clientCountryName'),
                $grupo('ipCaminhos', 600, $f, 'clientIP clientRequestHTTPHost clientRequestPath'),
                $grupo('ipNavegadores', 300, $f, 'clientIP userAgent'),
                $grupo('ipStatus', 400, $f, 'clientIP edgeResponseStatus'),
                $grupo('caminhos', 30, $f, 'clientRequestHTTPHost clientRequestPath'),
                $grupo('erros', 25, $fErro, 'clientRequestHTTPHost clientRequestPath edgeResponseStatus'),
                $grupo('status', 60, $f, 'edgeResponseStatus'),
                $grupo('paises', 20, $f, 'clientCountryName'),
                $grupo('navegadores', 20, $f, 'userAgent'),
                $grupo('dispositivos', 10, $f, 'clientDeviceType'),
            ])
            . ' } } }';

        if ($http === null) {
            $http = static function (string $q, array $v) use ($token): array {
                $r = SuporteInfraestrutura::http('POST', self::URL, [
                    'Authorization: Bearer ' . $token,
                    'Content-Type: application/json',
                ], (string) json_encode(['query' => $q, 'variables' => $v]), 20);
                if ($r['erro'] !== null && $r['erro'] !== '') {
                    return ['errors' => [['message' => (string) $r['erro']]]];
                }
                return (array) json_decode((string) $r['corpo'], true);
            };
        }
        $resp = $http($query, $variaveis);
        if (!empty($resp['errors'])) {
            $msg = (string) ($resp['errors'][0]['message'] ?? 'erro desconhecido');
            $msg = preg_replace('/zone \'[0-9a-f]+\'/i', 'a zona', $msg);
            return ['erro' => 'A API da Cloudflare recusou a consulta: ' . mb_substr($msg, 0, 200)];
        }
        $dados = $resp['data']['viewer']['zones'][0] ?? null;
        if (!is_array($dados)) {
            return ['erro' => 'O token não enxerga a zona configurada em CLOUDFLARE_ZONE_ID.'];
        }

        $resultado = self::montar($dados);
        $resultado['periodo'] = $periodo;
        $resultado['desde'] = $variaveis['desde'];
        $resultado['ate'] = $variaveis['ate'];
        return $resultado;
    }

    /** Junta os agrupamentos da API num retrato por IP. Função pura (testável). */
    public static function montar(array $d): array
    {
        $linhas = static fn (string $k): array => is_array($d[$k] ?? null) ? $d[$k] : [];
        $dim = static fn (array $l, string $c): string => (string) ($l['dimensions'][$c] ?? '');

        $status = [];
        $total = 0;
        foreach ($linhas('status') as $l) {
            $s = (int) $dim($l, 'edgeResponseStatus');
            $status[$s] = ($status[$s] ?? 0) + (int) $l['count'];
            $total += (int) $l['count'];
        }
        krsort($status);
        $faixa = static function (array $porStatus, int $de, int $ate): int {
            $n = 0;
            foreach ($porStatus as $s => $c) {
                if ($s >= $de && $s <= $ate) {
                    $n += $c;
                }
            }
            return $n;
        };

        $porIp = [];
        foreach ($linhas('ipCaminhos') as $l) {
            $porIp[$dim($l, 'clientIP')]['caminhos'][] = [
                'host' => $dim($l, 'clientRequestHTTPHost'),
                'caminho' => $dim($l, 'clientRequestPath'),
                'pedidos' => (int) $l['count'],
            ];
        }
        foreach ($linhas('ipNavegadores') as $l) {
            $porIp[$dim($l, 'clientIP')]['navegadores'][] = ['ua' => $dim($l, 'userAgent'), 'pedidos' => (int) $l['count']];
        }
        foreach ($linhas('ipStatus') as $l) {
            $ip = $dim($l, 'clientIP');
            $s = (int) $dim($l, 'edgeResponseStatus');
            $porIp[$ip]['status'][$s] = ($porIp[$ip]['status'][$s] ?? 0) + (int) $l['count'];
        }

        $ips = [];
        foreach ($linhas('ips') as $l) {
            $ip = $dim($l, 'clientIP');
            $extra = $porIp[$ip] ?? [];
            $st = $extra['status'] ?? [];
            krsort($st);
            $item = [
                'ip' => $ip,
                'pais' => $dim($l, 'clientCountryName'),
                'pedidos' => (int) $l['count'],
                'parcela_pct' => $total > 0 ? round(100 * (int) $l['count'] / $total, 1) : 0,
                'caminhos' => array_slice($extra['caminhos'] ?? [], 0, 8),
                'navegadores' => array_slice($extra['navegadores'] ?? [], 0, 3),
                'status' => array_map(static fn ($s, $c) => ['status' => $s, 'pedidos' => $c], array_keys($st), array_values($st)),
                'erros_4xx' => $faixa($st, 400, 499),
                'erros_5xx' => $faixa($st, 500, 599),
            ];
            $item += self::classificar($item);
            $ips[] = $item;
        }

        $contagem = ['suspeito' => 0, 'robo' => 0, 'buscador' => 0, 'integracao' => 0, 'normal' => 0];
        foreach ($ips as $i) {
            $contagem[$i['tipo']]++;
        }

        $lista = static function (array $ls, array $campos) use ($dim): array {
            $out = [];
            foreach ($ls as $l) {
                $item = ['pedidos' => (int) $l['count']];
                foreach ($campos as $nome => $campo) {
                    $item[$nome] = $nome === 'status' ? (int) $dim($l, $campo) : $dim($l, $campo);
                }
                $out[] = $item;
            }
            return $out;
        };

        return [
            'total' => $total,
            'resumo' => [
                '2xx_3xx' => $faixa($status, 100, 399),
                '4xx' => $faixa($status, 400, 499),
                '5xx' => $faixa($status, 500, 599),
            ],
            'tipos' => $contagem,
            'ips' => $ips,
            'caminhos' => $lista($linhas('caminhos'), ['host' => 'clientRequestHTTPHost', 'caminho' => 'clientRequestPath']),
            'erros' => $lista($linhas('erros'), ['host' => 'clientRequestHTTPHost', 'caminho' => 'clientRequestPath', 'status' => 'edgeResponseStatus']),
            'status' => array_map(static fn ($s, $c) => ['status' => $s, 'pedidos' => $c], array_keys($status), array_values($status)),
            'paises' => $lista($linhas('paises'), ['pais' => 'clientCountryName']),
            'navegadores' => $lista($linhas('navegadores'), ['ua' => 'userAgent']),
            'dispositivos' => $lista($linhas('dispositivos'), ['tipo' => 'clientDeviceType']),
        ];
    }

    /**
     * @param array{pais:string,pedidos:int,caminhos:array,navegadores:array,erros_4xx:int} $ip
     * @return array{tipo:string,motivos:list<string>}
     */
    public static function classificar(array $ip): array
    {
        $motivos = [];
        $uas = array_column($ip['navegadores'] ?? [], 'ua');
        $semUa = $uas === [] || in_array('', $uas, true);
        $pedidos = max(1, (int) ($ip['pedidos'] ?? 0));
        $foraBr = ($ip['pais'] ?? '') !== '' && $ip['pais'] !== 'BR';

        $varridos = [];
        foreach ($ip['caminhos'] ?? [] as $c) {
            if (preg_match(self::VARREDURA, (string) $c['caminho'])) {
                $varridos[] = $c['caminho'];
            }
        }
        if ($varridos) {
            $motivos[] = 'procura arquivos sensíveis (' . implode(', ', array_map(static fn ($c) => mb_strimwidth((string) $c, 0, 40, '…'), array_slice(array_unique($varridos), 0, 3))) . ')';
        }
        $pctErro = 100 * (int) ($ip['erros_4xx'] ?? 0) / $pedidos;
        if ($pedidos >= 20 && $pctErro >= 50) {
            $motivos[] = round($pctErro) . '% das respostas foram erro 4xx (página inexistente ou acesso negado)';
        }

        $integracao = null;
        $buscador = false;
        $robo = false;
        $ferramentas = [];
        foreach ($uas as $ua) {
            if (preg_match(self::FERRAMENTAS, $ua, $m)) {
                $ferramentas[] = $m[1];
            }
            foreach (self::INTEGRACOES as $marca => $nome) {
                if (stripos($ua, $marca) !== false) {
                    $integracao = $nome;
                }
            }
            $buscador = $buscador || preg_match(self::BUSCADORES, $ua) === 1;
            $robo = $robo || (preg_match(self::ROBOS, $ua) === 1 && preg_match(self::BUSCADORES, $ua) !== 1);
        }
        if ($ferramentas) {
            array_unshift($motivos, 'ferramenta de varredura (' . implode(', ', array_unique($ferramentas)) . ')');
        }
        if (self::daCloudflare((string) ($ip['ip'] ?? ''))) {
            $motivos[] = 'sai da rede da própria Cloudflare (Worker/WARP): bloquear o IP não adianta, use regra por caminho ou user-agent';
        }
        if ($semUa) {
            $motivos[] = 'não diz qual navegador usa';
        }
        if ($robo) {
            $motivos[] = 'user-agent de robô/script';
        }
        if ($foraBr) {
            $motivos[] = 'fora do Brasil (' . $ip['pais'] . ')';
        }

        if ($ferramentas || $varridos || ($pedidos >= 20 && $pctErro >= 50) || ($semUa && $foraBr && $integracao === null)) {
            $tipo = 'suspeito';
        } elseif ($integracao !== null) {
            $tipo = 'integracao';
            $motivos = array_merge([$integracao], array_values(array_filter($motivos, static fn ($m) => !str_starts_with($m, 'não diz'))));
        } elseif ($buscador) {
            $tipo = 'buscador';
        } elseif ($robo || $semUa) {
            $tipo = 'robo';
        } else {
            $tipo = 'normal';
        }

        return ['tipo' => $tipo, 'motivos' => $motivos];
    }

    public static function daCloudflare(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach (self::FAIXAS_CLOUDFLARE as $faixa) {
            [$rede, $bits] = explode('/', $faixa);
            $redeBin = inet_pton($rede);
            if (strlen($redeBin) !== strlen($bin)) {
                continue;
            }
            $bytes = intdiv((int) $bits, 8);
            $resto = (int) $bits % 8;
            if (strncmp($bin, $redeBin, $bytes) !== 0) {
                continue;
            }
            if ($resto === 0) {
                return true;
            }
            $mascara = chr((0xFF << (8 - $resto)) & 0xFF);
            if ((($bin[$bytes] & $mascara) === ($redeBin[$bytes] & $mascara))) {
                return true;
            }
        }
        return false;
    }
}
