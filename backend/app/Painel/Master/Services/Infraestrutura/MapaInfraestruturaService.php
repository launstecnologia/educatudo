<?php

namespace App\Painel\Master\Services\Infraestrutura;

use App\Core\RedisCache;

/**
 * Mapa de infraestrutura em tempo real (/master/infraestrutura).
 *
 * Coleta sob demanda: só coleta enquanto há alguém com o mapa aberto. Cada fonte tem
 * intervalo próprio; o resultado fica no Redis e é compartilhado entre os masters
 * conectados, com trava SET NX para não duplicar chamada à Cloudflare/OCI.
 * Sem Redis, cai num cache estático do processo (o fluxo SSE é uma requisição longa).
 */
final class MapaInfraestruturaService
{
    private const PREFIXO = 'infra_mapa_';
    private const PONTOS_HISTORICO = 120;

    /** @var array<string,array<string,mixed>> */
    private static array $cacheLocal = [];

    /** @var array<int,array<string,mixed>> */
    private static array $historicoLocal = [];

    private bool $redisOk;

    /** @param list<ColetorInfraestrutura> $coletores */
    public function __construct(private array $coletores)
    {
        $this->redisOk = RedisCache::set(self::PREFIXO . 'ping', '1', 30);
    }

    /** @param array<string,mixed> $config config/app.php */
    public static function padrao(array $config): self
    {
        return new self([
            new ColetorServidor(dirname(__DIR__, 5)),
            new ColetorNginx(),
            new ColetorPhpFpm(),
            new ColetorRedis(),
            new ColetorMysql(),
            new ColetorS3($config),
            new ColetorCrons(),
            new ColetorFilaIa(),
            new ColetorCloudflare(),
            new ColetorOci(),
            new ColetorBackupBanco(),
        ]);
    }

    /** @return array<string,mixed> estado completo para o navegador */
    public function snapshot(): array
    {
        $fontes = [];
        foreach ($this->coletores as $coletor) {
            $fontes[$coletor->chave()] = $this->fonte($coletor);
        }
        $mapa = $this->montar($fontes);
        $mapa['historico'] = $this->registrarHistorico($mapa['cards']);
        return $mapa;
    }

    /** @return array<string,mixed> */
    private function fonte(ColetorInfraestrutura $coletor): array
    {
        $chave = $coletor->chave();
        $agora = microtime(true);
        $cache = $this->lerCache($chave);
        if ($cache !== null && ($agora - (float) ($cache['coletado_em'] ?? 0)) < $coletor->intervaloSegundos()) {
            return $cache;
        }

        if ($this->redisOk && !RedisCache::gravarSeAusente(self::PREFIXO . 'trava_' . $chave, '1', max(10, $coletor->intervaloSegundos()))) {
            // Outro processo está coletando esta fonte agora: usa o último valor.
            return $cache ?? ResultadoColeta::semDados('Primeira leitura em andamento…', 'coletando…');
        }

        $inicio = microtime(true);
        try {
            $resultado = $coletor->coletar($cache);
        } catch (\Throwable $e) {
            error_log('[MapaInfraestrutura] ' . $chave . ': ' . $e->getMessage());
            $resultado = ResultadoColeta::montar(ResultadoColeta::ALERTA, 'falha na leitura', [
                'mensagem' => 'A leitura deste componente falhou: ' . mb_substr($e->getMessage(), 0, 200),
            ]);
        }
        $resultado['coletado_em'] = $agora;
        $resultado['duracao_ms'] = round((microtime(true) - $inicio) * 1000);

        self::$cacheLocal[$chave] = $resultado;
        if ($this->redisOk) {
            RedisCache::set(self::PREFIXO . 'fonte_' . $chave, (string) json_encode($resultado, JSON_INVALID_UTF8_SUBSTITUTE), 900);
            RedisCache::delete(self::PREFIXO . 'trava_' . $chave);
        }
        return $resultado;
    }

    /** @return array<string,mixed>|null */
    private function lerCache(string $chave): ?array
    {
        if ($this->redisOk) {
            $json = RedisCache::get(self::PREFIXO . 'fonte_' . $chave);
            $dados = $json !== null ? json_decode($json, true) : null;
            if (is_array($dados)) {
                return $dados;
            }
        }
        return self::$cacheLocal[$chave] ?? null;
    }

    /**
     * @param array<string,array<string,mixed>> $f fontes
     * @return array<string,mixed>
     */
    private function montar(array $f): array
    {
        $no = static function (string $id, string $titulo, array $fonte, array $extra = []): array {
            return array_merge([
                'id' => $id,
                'titulo' => $fonte['titulo'] ?? $titulo,
                'status' => $fonte['status'] ?? ResultadoColeta::SEM_DADOS,
                'resumo' => $fonte['resumo'] ?? '',
                'linhas' => $fonte['linhas'] ?? [],
                'barras' => $fonte['barras'] ?? [],
                'mensagem' => $fonte['mensagem'] ?? null,
                'coletado_em' => isset($fonte['coletado_em']) ? (int) $fonte['coletado_em'] : null,
            ], $extra);
        };

        $nos = [
            'cloudflare' => $no('cloudflare', 'Cloudflare', $f['cloudflare'], ['bloqueios' => $f['cloudflare']['bloqueios'] ?? []]),
            'vm' => $no('vm', 'VM', $f['vm']),
            'nginx' => $no('nginx', 'Nginx', $f['nginx']),
            'php' => $no('php', 'PHP-FPM', $f['php']),
            'redis' => $no('redis', 'Redis', $f['redis']),
            'crons' => $no('crons', 'Crons', $f['crons']),
            'fila_ia' => $no('fila_ia', 'Fila de IA', $f['fila_ia']),
            's3' => $no('s3', 'Arquivos (S3)', $f['s3']),
            'oci' => $no('oci', 'OCI Monitoring', $f['oci']),
            'backup_banco' => $no('backup_banco', 'Backup do banco', $f['backup_banco'], ['rodando' => !empty($f['backup_banco']['metricas']['rodando'])]),
        ];

        // Métricas da OCI entram também no detalhe da VM e do MySQL (o que a Oracle mede por fora).
        $ociVm = $f['oci']['metricas']['vm'] ?? [];
        $ociMysql = $f['oci']['metricas']['mysql'] ?? [];
        if (count($ociVm) === 1) {
            $m = reset($ociVm);
            $nos['vm']['linhas'][] = ['OCI: CPU · memória', $this->pct($m['cpu'] ?? null) . ' · ' . $this->pct($m['memoria'] ?? null)];
        }

        $servidores = $f['mysql']['servidores'] ?? [];
        if (!$servidores) {
            $servidores[] = ['id' => 'mysql_principal', 'titulo' => 'MySQL principal', 'status' => $f['mysql']['status'] ?? ResultadoColeta::SEM_DADOS,
                'resumo' => $f['mysql']['resumo'] ?? '', 'linhas' => [], 'barras' => [], 'mensagem' => $f['mysql']['mensagem'] ?? null];
        }
        $idsMysql = [];
        foreach ($servidores as $i => $s) {
            if ($i === 0 && count($ociMysql) >= 1 && count($servidores) === 1) {
                $m = reset($ociMysql);
                $s['linhas'][] = ['OCI: CPU · memória · disco', $this->pct($m['cpu'] ?? null) . ' · ' . $this->pct($m['memoria'] ?? null) . ' · ' . $this->pct($m['disco'] ?? null)];
                if (isset($m['disco'])) {
                    $s['barras'][] = ['Disco', $m['disco'], 100, '%'];
                    $s['status'] = ResultadoColeta::pior($s['status'], ResultadoColeta::nivel($m['disco'], 80, 90));
                }
            }
            $s['coletado_em'] = isset($f['mysql']['coletado_em']) ? (int) $f['mysql']['coletado_em'] : null;
            $s['grupo'] = 'banco';
            $nos[$s['id']] = $s;
            $idsMysql[] = $s['id'];
        }

        $cfMin = $f['cloudflare']['metricas']['pedidos_min'] ?? null;
        $origemMin = $f['nginx']['metricas']['pedidos_min'] ?? null;
        // Origem sem o polling do painel (aba aberta em laço): é o que a vigia usa para pico/queda.
        $pollingMin = $f['cloudflare']['metricas']['polling_min'] ?? null;
        $origemRealMin = $origemMin !== null && $pollingMin !== null ? max(0, (float) $origemMin - (float) $pollingMin) : $origemMin;
        $phpMin = $f['php']['metricas']['pedidos_min'] ?? null;
        $qps = $f['mysql']['metricas']['qps'] ?? null;

        $arestas = [
            ['de' => 'visitantes', 'para' => 'cloudflare', 'fluxo' => $cfMin, 'rotulo' => 'https'],
            ['de' => 'cloudflare', 'para' => 'nginx', 'fluxo' => $origemMin, 'rotulo' => 'origem'],
            ['de' => 'cloudflare', 'para' => 'presenca', 'fluxo' => null, 'rotulo' => 'wss'],
            ['de' => 'nginx', 'para' => 'php', 'fluxo' => $phpMin, 'rotulo' => 'fastcgi'],
            ['de' => 'php', 'para' => 'redis', 'fluxo' => isset($f['redis']['metricas']['ops']) ? $f['redis']['metricas']['ops'] * 60 : null, 'rotulo' => 'cache'],
            ['de' => 'php', 'para' => 's3', 'fluxo' => null, 'rotulo' => 'arquivos'],
        ];
        foreach ($servidores as $s) {
            $arestas[] = ['de' => 'php', 'para' => $s['id'], 'fluxo' => ($s['metricas']['qps'] ?? 0) * 60, 'rotulo' => 'sql'];
        }
        $arestas[] = ['de' => 'crons', 'para' => $idsMysql[0], 'fluxo' => null, 'rotulo' => 'cron'];
        $arestas[] = ['de' => 'fila_ia', 'para' => $idsMysql[0], 'fluxo' => null, 'rotulo' => 'ai_jobs'];
        $bk = $f['backup_banco']['metricas'] ?? [];
        $arestas[] = [
            'de' => $idsMysql[0], 'para' => 'backup_banco', 'fluxo' => !empty($bk['rodando']) ? 600 : null,
            'parada' => empty($bk['rodando']),
            'rotulo' => !empty($bk['rodando']) ? 'backup ' . ($bk['feitos'] ?? 0) . '/' . ($bk['total'] ?? '?') : 'backup 02h',
        ];

        $contagem = [ResultadoColeta::OK => 0, ResultadoColeta::ALERTA => 0, ResultadoColeta::CRITICO => 0, ResultadoColeta::SEM_DADOS => 0];
        $alertas = [];
        foreach ($nos as $n) {
            $contagem[$n['status']] = ($contagem[$n['status']] ?? 0) + 1;
            if (in_array($n['status'], [ResultadoColeta::ALERTA, ResultadoColeta::CRITICO], true)) {
                $alertas[] = ['id' => $n['id'], 'titulo' => $n['titulo'], 'status' => $n['status'], 'texto' => $n['mensagem'] ?: $n['resumo']];
            }
        }

        return [
            'gerado_em' => time(),
            'redis_ok' => $this->redisOk,
            'cards' => [
                'cloudflare_min' => $cfMin,
                'cloudflare_serie' => $f['cloudflare']['metricas']['serie'] ?? [],
                'cloudflare_status' => $f['cloudflare']['status'] ?? ResultadoColeta::SEM_DADOS,
                'origem_min' => $origemMin,
                'origem_real_min' => $origemRealMin,
                'polling_min' => $pollingMin,
                'erros_5xx_10min' => $f['cloudflare']['metricas']['erros_5xx_10min'] ?? [],
                'qps' => $qps,
                'cpu' => $f['vm']['metricas']['cpu'] ?? null,
                'pecas' => $contagem,
                'barrados_hora' => $f['cloudflare']['metricas']['barrados_hora'] ?? null,
                'barrados_dia' => $f['cloudflare']['metricas']['barrados_dia'] ?? null,
                'escolas' => $f['fila_ia']['metricas']['escolas'] ?? null,
            ],
            'nos' => $nos,
            'arestas' => $arestas,
            'alertas' => $alertas,
            'vigia' => $this->vigia(),
        ];
    }

    /**
     * Últimos avisos do vigia (cron/vigia_infraestrutura.php) para o painel "Atenção agora".
     *
     * @return array{rodou_em:?int,avisos:list<array<string,mixed>>,telegram:bool}
     */
    private function vigia(): array
    {
        $arquivo = dirname(__DIR__, 5) . '/storage/cache/infra_vigia.json';
        $estado = is_readable($arquivo) ? (json_decode((string) @file_get_contents($arquivo), true) ?: []) : [];
        return [
            'rodou_em' => isset($estado['rodou_em']) ? (int) $estado['rodou_em'] : null,
            'avisos' => array_reverse(array_slice($estado['avisos'] ?? [], -8)),
            'telegram' => TelegramInfraestrutura::configurado(),
        ];
    }

    /**
     * Guarda um ponto a cada 5 s (no máximo) para as minissérie dos cards.
     *
     * @param array<string,mixed> $cards
     * @return list<array<string,mixed>>
     */
    private function registrarHistorico(array $cards): array
    {
        $chave = self::PREFIXO . 'historico';
        $historico = self::$historicoLocal;
        if ($this->redisOk) {
            $json = RedisCache::get($chave);
            $historico = is_string($json) ? (json_decode($json, true) ?: []) : [];
        }

        $ultimo = end($historico);
        $agora = time();
        if (!$ultimo || $agora - (int) $ultimo['t'] >= 5) {
            $deveGravar = !$this->redisOk || RedisCache::gravarSeAusente(self::PREFIXO . 'historico_trava', '1', 4);
            if ($deveGravar) {
                $historico[] = [
                    't' => $agora,
                    'origem' => $cards['origem_min'] !== null ? round((float) $cards['origem_min']) : null,
                    'qps' => $cards['qps'] !== null ? round((float) $cards['qps'], 1) : null,
                    'cpu' => $cards['cpu'] !== null ? round((float) $cards['cpu'], 1) : null,
                ];
                $historico = array_slice($historico, -self::PONTOS_HISTORICO);
                self::$historicoLocal = $historico;
                if ($this->redisOk) {
                    RedisCache::set($chave, (string) json_encode($historico), 3600);
                }
            }
        }
        return array_values($historico);
    }

    private function pct(?float $v): string
    {
        return $v === null ? '—' : ResultadoColeta::numero($v) . '%';
    }
}
