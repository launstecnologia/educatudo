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

    /**
     * Rotas que a própria plataforma chama em laço (abas abertas no painel). Elas não são visitantes:
     * a vigia desconta esse volume do tráfego da origem para não confundir "aba fechada" com queda do site.
     */
    public const POLLING_CAMINHO = '%/educaconnect/sincronizar%';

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
            query ($zona: string!, $desde: Time!, $ate: Time!, $polling: string!) {
              viewer { zones(filter: {zoneTag: $zona}) {
                serie: httpRequestsAdaptiveGroups(limit: 100, filter: {datetime_geq: $desde, datetime_lt: $ate}, orderBy: [datetimeMinute_ASC]) {
                  count
                  dimensions { datetimeMinute }
                }
                erros5xx: httpRequestsAdaptiveGroups(limit: 200, filter: {datetime_geq: $desde, datetime_lt: $ate, edgeResponseStatus_geq: 500}, orderBy: [datetimeMinute_ASC]) {
                  count
                  dimensions { datetimeMinute edgeResponseStatus }
                }
                polling: httpRequestsAdaptiveGroups(limit: 100, filter: {datetime_geq: $desde, datetime_lt: $ate, clientRequestPath_like: $polling}, orderBy: [datetimeMinute_ASC]) {
                  count
                  dimensions { datetimeMinute }
                }
              } }
            }', ['zona' => $zona, 'desde' => $fmt($agora->modify('-20 minutes')), 'ate' => $fmt($agora), 'polling' => self::POLLING_CAMINHO], $erros);

        $hora = $this->consultarBloqueios($token, $zona, $fmt($agora->modify('-1 hour')), $fmt($agora), $erros);
        $dia = $this->consultarBloqueios($token, $zona, $fmt($meiaNoite), $fmt($agora), $erros);

        ['valores' => $valores, 'pedidos' => $pedidosMin, 'polling' => $pollingMin] = self::minutoFechado($serie['serie'] ?? [], $serie['polling'] ?? []);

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
        if ($pollingMin !== null) {
            $linhas[] = ['Polling do painel (EducaConnect)', ResultadoColeta::numero($pollingMin) . ' pedidos/min'];
        }
        if ($falhas) {
            $linhas[] = ['Avisos da API', implode(' | ', array_unique($falhas))];
        }

        return ResultadoColeta::montar(
            $falhas ? ResultadoColeta::ALERTA : ResultadoColeta::OK,
            ($pedidosMin === null ? '—' : ResultadoColeta::numero($pedidosMin)) . ' pedidos/min',
            [
                // Sem isto o aviso chegava como "41 pedidos/min", sem dizer que o problema era a API.
                'mensagem' => $falhas ? self::mensagemFalha($falhas) : '',
                'linhas' => $linhas,
                'metricas' => [
                    'pedidos_min' => $pedidosMin,
                    'polling_min' => $pollingMin,
                    'erros_5xx_10min' => self::erros5xx($serie['erros5xx'] ?? [], $serie['serie'] ?? []),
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
    /**
     * Pedidos e polling do último minuto fechado (o último da série ainda está chegando).
     *
     * @param list<array{count:int|string,dimensions:array{datetimeMinute:string}}> $serie
     * @param list<array{count:int|string,dimensions:array{datetimeMinute:string}}> $polling
     * @return array{valores:list<int>,pedidos:?int,polling:?int}
     */
    public static function minutoFechado(array $serie, array $polling): array
    {
        $porMinuto = [];
        foreach ($serie as $ponto) {
            $porMinuto[(string) $ponto['dimensions']['datetimeMinute']] = (int) $ponto['count'];
        }
        ksort($porMinuto);
        $minutos = array_keys($porMinuto);
        $valores = array_values($porMinuto);
        $i = count($valores) >= 2 ? count($valores) - 2 : (count($valores) === 1 ? 0 : null);
        if ($i === null) {
            return ['valores' => [], 'pedidos' => null, 'polling' => null];
        }
        $pollingMin = 0;
        foreach ($polling as $ponto) {
            if ((string) $ponto['dimensions']['datetimeMinute'] === $minutos[$i]) {
                $pollingMin = (int) $ponto['count'];
            }
        }
        return ['valores' => $valores, 'pedidos' => $valores[$i], 'polling' => min($pollingMin, $valores[$i])];
    }

    /**
     * Respostas 5xx por código nos últimos 10 minutos fechados (o minuto corrente ainda está chegando).
     *
     * @param list<array{count:int|string,dimensions:array{datetimeMinute:string,edgeResponseStatus:int|string}}> $erros
     * @param list<array{count:int|string,dimensions:array{datetimeMinute:string}}> $serie
     * @return array<string,int>
     */
    public static function erros5xx(array $erros, array $serie): array
    {
        $minutos = array_unique(array_merge(
            array_map(static fn ($p) => (string) $p['dimensions']['datetimeMinute'], $serie),
            array_map(static fn ($p) => (string) $p['dimensions']['datetimeMinute'], $erros)
        ));
        sort($minutos);
        $fechados = array_slice($minutos, -11, 10); // descarta o último (aberto), pega os 10 anteriores
        $porCodigo = [];
        foreach ($erros as $p) {
            if (in_array((string) $p['dimensions']['datetimeMinute'], $fechados, true)) {
                $c = (string) $p['dimensions']['edgeResponseStatus'];
                $porCodigo[$c] = ($porCodigo[$c] ?? 0) + (int) $p['count'];
            }
        }
        return $porCodigo;
    }

    /** @param list<string> $falhas */
    public static function mensagemFalha(array $falhas): string
    {
        $lista = array_values(array_unique($falhas));
        $tempo = (bool) array_filter($lista, static fn (string $f): bool => (bool) preg_match('/timed? ?out|timeout/i', $f));
        return 'A API da Cloudflare falhou' . ($tempo ? ' (demorou demais para responder)' : '') . ': ' . implode(' | ', $lista)
            . '. O site não depende dessa API; só os números do painel ficam incompletos.';
    }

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
