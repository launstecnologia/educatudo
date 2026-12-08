<?php

namespace App\Painel\Master\Services\Infraestrutura;

use App\Core\Database;
use App\Core\MasterTenantConnection;
use App\Infra\Services\CronExecucaoService;

/**
 * MySQL gerenciado da OCI, visto pelo próprio MySQL (SHOW GLOBAL STATUS).
 *
 * Agrupa os bancos por servidor: o do master (DB_HOST) e cada host distinto de
 * config_escolas_banco. Para um host que não é o do master, lê o status pela
 * conexão da primeira escola ativa daquele host. Nenhuma consulta toca dado de escola.
 */
final class ColetorMysql implements ColetorInfraestrutura
{
    private const VARIAVEIS = [
        'Questions', 'Threads_connected', 'Threads_running', 'Max_used_connections',
        'Slow_queries', 'Uptime', 'Aborted_connects', 'Innodb_row_lock_current_waits',
    ];

    /** @var array<string,\PDO> conexões reaproveitadas entre ticks do mesmo fluxo SSE */
    private static array $conexoes = [];

    public function chave(): string
    {
        return 'mysql';
    }

    public function intervaloSegundos(): int
    {
        return 5;
    }

    public function coletar(?array $anterior): array
    {
        $master = CronExecucaoService::masterPdo();
        if (!$master) {
            return ResultadoColeta::montar(ResultadoColeta::CRITICO, 'banco master sem conexão', [
                'mensagem' => 'Não foi possível abrir o banco master com DB_HOST/DB_NAME do .env.',
            ]);
        }

        $agora = microtime(true);
        $cfg = Database::getConfigFromEnv();
        $hostMaster = $this->chaveHost((string) ($cfg['host'] ?? ''), (int) ($cfg['port'] ?? 3306));

        $grupos = [$hostMaster => ['host' => (string) ($cfg['host'] ?? ''), 'escolas' => 0, 'escola_ref' => null, 'master' => true]];
        $linhas = $master->query(
            'SELECT b.host, b.porta, COUNT(*) AS escolas, MIN(e.id) AS escola_ref
             FROM config_escolas_banco b
             INNER JOIN escolas e ON e.id = b.escola_id
             WHERE e.ativo = 1
             GROUP BY b.host, b.porta'
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        foreach ($linhas as $l) {
            $chave = $this->chaveHost((string) $l['host'], (int) ($l['porta'] ?: 3306));
            $grupos[$chave] ??= ['host' => (string) $l['host'], 'escolas' => 0, 'escola_ref' => (int) $l['escola_ref'], 'master' => false];
            $grupos[$chave]['escolas'] += (int) $l['escolas'];
        }

        $servidores = [];
        $bruto = ['_t' => $agora];
        $qpsTotal = 0.0;
        $statusGeral = ResultadoColeta::OK;
        $i = 0;
        foreach ($grupos as $chave => $g) {
            $i++;
            $pdo = $g['master'] ? $master : $this->conexaoEscola($chave, (int) $g['escola_ref']);
            $id = 'mysql_' . substr(md5($chave), 0, 8);
            $rotulo = $g['master'] ? 'MySQL principal' : 'MySQL ' . $i;
            if (!$pdo) {
                $servidores[] = [
                    'id' => $id, 'titulo' => $rotulo, 'status' => ResultadoColeta::CRITICO,
                    'resumo' => 'sem conexão', 'linhas' => [['Host', $g['host']], ['Escolas', (string) $g['escolas']]],
                    'barras' => [], 'metricas' => ['qps' => 0],
                ];
                $statusGeral = ResultadoColeta::CRITICO;
                continue;
            }
            $s = $this->statusServidor($pdo);
            $questions = (float) ($s['Questions'] ?? 0);
            $bruto['q_' . $id] = $questions;
            $qps = $anterior && isset($anterior['bruto']['q_' . $id], $anterior['bruto']['_t'])
                ? max(0, ($questions - (float) $anterior['bruto']['q_' . $id]) / max(0.5, $agora - (float) $anterior['bruto']['_t']))
                : null;
            $qpsTotal += $qps ?? 0;
            $conectadas = (int) ($s['Threads_connected'] ?? 0);
            $max = (int) ($s['max_connections'] ?? 0);
            $usoConexoes = $max > 0 ? 100 * $conectadas / $max : null;
            $status = ResultadoColeta::pior(
                ResultadoColeta::OK,
                ResultadoColeta::nivel($usoConexoes, 70, 90),
                ResultadoColeta::nivel((float) ($s['Threads_running'] ?? 0), 20, 50)
            );
            $statusGeral = ResultadoColeta::pior($statusGeral, $status);

            $servidores[] = [
                'id' => $id,
                'titulo' => $rotulo,
                'status' => $status,
                'resumo' => sprintf('%d %s · %s queries/s · %d conexões', $g['escolas'], $g['escolas'] === 1 ? 'escola' : 'escolas', $qps === null ? '…' : ResultadoColeta::numero($qps), $conectadas),
                // Capacidade planejada: cada servidor MySQL recebe até INFRA_ESCOLAS_POR_BANCO escolas (padrão 10).
                'barras' => array_merge(
                    [['Escolas', $g['escolas'], max(1, (int) SuporteInfraestrutura::env('INFRA_ESCOLAS_POR_BANCO', '10')), '']],
                    $max > 0 ? [['Conexões', $conectadas, $max, '']] : []
                ),
                'linhas' => [
                    ['Host', $g['host']],
                    ['Versão', trim(($s['version'] ?? '') . ' ' . ($s['version_comment'] ?? ''))],
                    ['Bancos de escola neste servidor', (string) $g['escolas'] . ($g['master'] ? ' + master' : '')],
                    ['Queries/s', $qps === null ? 'calculando…' : ResultadoColeta::numero($qps, 1)],
                    ['Conexões', $conectadas . ' de ' . ($max ?: '—') . ' (pico ' . ($s['Max_used_connections'] ?? '—') . ')'],
                    ['Executando agora', (string) ($s['Threads_running'] ?? '—')],
                    ['Queries lentas desde o início', ResultadoColeta::numero((float) ($s['Slow_queries'] ?? 0))],
                    ['Conexões abortadas', ResultadoColeta::numero((float) ($s['Aborted_connects'] ?? 0))],
                    ['Esperando lock de linha', (string) ($s['Innodb_row_lock_current_waits'] ?? '0')],
                    ['Ligado há', ResultadoColeta::duracao((int) ($s['Uptime'] ?? 0))],
                ],
                'metricas' => ['qps' => $qps ?? 0, 'conexoes' => $conectadas, 'max_conexoes' => $max],
            ];
        }

        return ResultadoColeta::montar($statusGeral, ResultadoColeta::numero($qpsTotal) . ' queries/s', [
            'servidores' => $servidores,
            'metricas' => ['qps' => $qpsTotal, 'servidores' => count($servidores)],
            'bruto' => $bruto,
        ]);
    }

    /** @return array<string,string> */
    private function statusServidor(\PDO $pdo): array
    {
        $lista = "'" . implode("','", self::VARIAVEIS) . "'"; // constantes da classe, sem entrada externa
        $saida = [];
        foreach ($pdo->query("SHOW GLOBAL STATUS WHERE Variable_name IN ($lista)")->fetchAll(\PDO::FETCH_NUM) as [$nome, $valor]) {
            $saida[$nome] = (string) $valor;
        }
        $v = $pdo->query('SELECT @@max_connections AS max_connections, @@version AS version, @@version_comment AS version_comment')->fetch(\PDO::FETCH_ASSOC) ?: [];
        return $saida + array_map('strval', $v);
    }

    private function conexaoEscola(string $chave, int $escolaId): ?\PDO
    {
        if (isset(self::$conexoes[$chave])) {
            return self::$conexoes[$chave];
        }
        $conn = $escolaId > 0 ? MasterTenantConnection::getPdoAndEscola($escolaId) : null;
        if ($conn === null) {
            return null;
        }
        return self::$conexoes[$chave] = $conn['pdo'];
    }

    private function chaveHost(string $host, int $porta): string
    {
        $host = strtolower(trim($host));
        if (in_array($host, ['localhost', '127.0.0.1'], true)) {
            $host = 'localhost';
        }
        return $host . ':' . ($porta ?: 3306);
    }
}
