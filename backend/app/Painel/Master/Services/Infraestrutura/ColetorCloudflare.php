<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Borda da Cloudflare via GraphQL Analytics API (token só leitura: Zone → Analytics:Read).
 *
 * - Pedidos/min: httpRequestsAdaptiveGroups por minuto nos últimos 20 min. A Cloudflare
 *   publica com 1–3 min de atraso, então o valor exibido é o último minuto fechado.
 * - Barrados: firewallEventsAdaptiveGroups na última hora e desde a meia-noite (America/Sao_Paulo),
 *   agrupados por origem da regra. Cada consulta vai separada: se o plano não tiver um
 *   dataset, as outras continuam.
 */
final class ColetorCloudflare implements ColetorInfraestrutura
{
    private const URL = 'https://api.cloudflare.com/client/v4/graphql';

    /** Origem da regra (campo "source") → categoria exibida no mapa. */
    private const CATEGORIAS = [
        'ataque' => ['waf', 'firewallManaged', 'validation', 'dlp', 'apiShield', 'apiShieldSchemaValidation', 'apiShieldTokenValidation', 'apiShieldSequenceMitigation'],
        'bots' => ['bic', 'botFight', 'botManagement', 'hot', 'uaBlock', 'securityLevel'],
        'excesso' => ['rateLimit', 'ratelimit', 'l7ddos'],
        'ip_pais' => ['asn', 'country', 'ip', 'ipRange', 'zoneLockdown'],
        'regras' => ['firewallRules', 'firewallCustom'],
    ];

    public const ROTULOS = [
        'ataque' => 'Tentativa de ataque',
        'bots' => 'Robôs / bots',
        'excesso' => 'Excesso / DDoS',
        'ip_pais' => 'IP / país bloqueado',
        'regras' => 'Regras próprias',
        'outras' => 'Outras regras',
    ];

    public function chave(): string
    {
        return 'cloudflare';
    }

    public function intervaloSegundos(): int
    {
        return 60;
    }

    public function coletar(?array $anterior): array
    {
        $token = SuporteInfraestrutura::env('CLOUDFLARE_API_TOKEN');
        $zona = SuporteInfraestrutura::env('CLOUDFLARE_ZONE_ID');
        if ($token === '' || $zona === '') {
            return ResultadoColeta::semDados(
                'Defina CLOUDFLARE_API_TOKEN (Zone → Analytics: Read) e CLOUDFLARE_ZONE_ID no .env para ver tráfego e bloqueios da borda.',
                'não configurada'
            );
        }

        $agora = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $meiaNoite = (new \DateTimeImmutable('today', new \DateTimeZone('America/Sao_Paulo')))->setTimezone(new \DateTimeZone('UTC'));
        $fmt = static fn (\DateTimeImmutable $d): string => $d->format('Y-m-d\TH:i:s\Z');
        $erros = [];

        $serie = $this->consultar($token, '
            query ($zona: string!, $desde: Time!, $ate: Time!) {
              viewer { zones(filter: {zoneTag: $zona}) {
                serie: httpRequestsAdaptiveGroups(limit: 100, filter: {datetime_geq: $desde, datetime_lt: $ate}, orderBy: [datetimeMinute_ASC]) {
                  count
                  dimensions { datetimeMinute }
                }
              } }
            }', ['zona' => $zona, 'desde' => $fmt($agora->modify('-20 minutes')), 'ate' => $fmt($agora)], $erros);

        $hora = $this->consultarBloqueios($token, $zona, $fmt($agora->modify('-1 hour')), $fmt($agora), $erros);
        $dia = $this->consultarBloqueios($token, $zona, $fmt($meiaNoite), $fmt($agora), $erros);

        $porMinuto = [];
        foreach ($serie['serie'] ?? [] as $ponto) {
            $porMinuto[(string) $ponto['dimensions']['datetimeMinute']] = (int) $ponto['count'];
        }
        ksort($porMinuto);
        // O último minuto ainda está chegando: usa o penúltimo como "pedidos/min".
        $valores = array_values($porMinuto);
        $pedidosMin = count($valores) >= 2 ? $valores[count($valores) - 2] : ($valores[0] ?? null);

        if ($serie === null && $hora === null) {
            return ResultadoColeta::montar(ResultadoColeta::ALERTA, 'API sem resposta', [
                'mensagem' => $erros
                    ? 'A API da Cloudflare recusou as consultas: ' . implode(' | ', array_unique($erros))
                    : 'O token não enxerga a zona CLOUDFLARE_ZONE_ID. Confira o ID da zona e o escopo do token.',
            ]);
        }

        // Dataset fora do plano da zona (ex.: firewallEventsAdaptiveGroups no Free) não é falha:
        // a caixa segue verde e só os "Barrados" ficam indisponíveis.
        [$limitacoes, $falhas] = self::separarLimitacoesDoPlano($erros);
        $indisponivel = $limitacoes ? 'indisponível no plano da zona' : 'indisponível';

        $linhas = [
            ['Pedidos/min (último minuto fechado)', $pedidosMin === null ? '—' : ResultadoColeta::numero($pedidosMin)],
            ['Barrados na última hora', $hora === null ? $indisponivel : ResultadoColeta::numero($hora['total'])],
            ['Barrados hoje', $dia === null ? $indisponivel : ResultadoColeta::numero($dia['total'])],
        ];
        if ($falhas) {
            $linhas[] = ['Avisos da API', implode(' | ', array_unique($falhas))];
        }

        return ResultadoColeta::montar(
            $falhas ? ResultadoColeta::ALERTA : ResultadoColeta::OK,
            ($pedidosMin === null ? '—' : ResultadoColeta::numero($pedidosMin)) . ' pedidos/min',
            [
                'linhas' => $linhas,
                'metricas' => [
                    'pedidos_min' => $pedidosMin,
                    'serie' => array_slice($valores, 0, max(0, count($valores) - 1)),
                    'barrados_hora' => $hora['total'] ?? null,
                    'barrados_dia' => $dia['total'] ?? null,
                ],
                'bloqueios' => $this->juntarCategorias($hora, $dia),
            ]
        );
    }

    /**
     * @param list<string> $erros
     * @return array{total:int,categorias:array<string,int>}|null
     */
    private function consultarBloqueios(string $token, string $zona, string $desde, string $ate, array &$erros): ?array
    {
        $dados = $this->consultar($token, '
            query ($zona: string!, $desde: Time!, $ate: Time!) {
              viewer { zones(filter: {zoneTag: $zona}) {
                eventos: firewallEventsAdaptiveGroups(limit: 200, filter: {datetime_geq: $desde, datetime_lt: $ate}, orderBy: [count_DESC]) {
                  count
                  dimensions { action source }
                }
              } }
            }', ['zona' => $zona, 'desde' => $desde, 'ate' => $ate], $erros);
        if ($dados === null) {
            return null;
        }

        $categorias = array_fill_keys(array_keys(self::ROTULOS), 0);
        $total = 0;
        foreach ($dados['eventos'] ?? [] as $ev) {
            $acao = (string) ($ev['dimensions']['action'] ?? '');
            if (!$this->acaoBarrou($acao)) {
                continue;
            }
            $categoria = $this->categoria((string) ($ev['dimensions']['source'] ?? ''));
            $categorias[$categoria] += (int) $ev['count'];
            $total += (int) $ev['count'];
        }
        return ['total' => $total, 'categorias' => $categorias];
    }

    /**
     * Separa "a zona não tem acesso a este dataset" (limitação do plano) das falhas reais
     * (rede, token, HTTP, erro de consulta).
     *
     * @param list<string> $erros
     * @return array{0:list<string>,1:list<string>} [limitações do plano, falhas]
     */
    public static function separarLimitacoesDoPlano(array $erros): array
    {
        $limitacoes = [];
        $falhas = [];
        foreach ($erros as $erro) {
            if (stripos($erro, 'does not have access to the path') !== false) {
                $limitacoes[] = $erro;
            } else {
                $falhas[] = $erro;
            }
        }
        return [$limitacoes, $falhas];
    }

    private function acaoBarrou(string $acao): bool
    {
        if (in_array($acao, ['log', 'allow', 'skip', 'bypass', 'unknown', ''], true)) {
            return false;
        }
        return !preg_match('/(_solved|_bypassed|_skipped)$/', $acao);
    }

    private function categoria(string $origem): string
    {
        foreach (self::CATEGORIAS as $categoria => $origens) {
            if (in_array($origem, $origens, true)) {
                return $categoria;
            }
        }
        return 'outras';
    }

    /**
     * @return list<array{chave:string,rotulo:string,hora:?int,dia:?int}>
     */
    private function juntarCategorias(?array $hora, ?array $dia): array
    {
        $saida = [];
        foreach (self::ROTULOS as $chave => $rotulo) {
            $saida[] = [
                'chave' => $chave,
                'rotulo' => $rotulo,
                'hora' => $hora['categorias'][$chave] ?? null,
                'dia' => $dia['categorias'][$chave] ?? null,
            ];
        }
        return $saida;
    }

    /**
     * Executa a consulta e devolve o objeto da zona, ou null com o erro em $erros.
     *
     * @param array<string,string> $variaveis
     * @param list<string> $erros
     * @return array<string,mixed>|null
     */
    private function consultar(string $token, string $consulta, array $variaveis, array &$erros): ?array
    {
        $r = SuporteInfraestrutura::http('POST', self::URL, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ], json_encode(['query' => $consulta, 'variables' => $variaveis]), 8);

        if ($r['erro'] !== null) {
            $erros[] = 'rede: ' . $r['erro'];
            return null;
        }
        $json = json_decode($r['corpo'], true);
        if (!empty($json['errors'])) {
            $erros[] = mb_substr((string) ($json['errors'][0]['message'] ?? 'erro'), 0, 160);
            return null;
        }
        if ($r['status'] !== 200) {
            $erros[] = 'HTTP ' . $r['status'];
            return null;
        }
        return $json['data']['viewer']['zones'][0] ?? null;
    }
}
