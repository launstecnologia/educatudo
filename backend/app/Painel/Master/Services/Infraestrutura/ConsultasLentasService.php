<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Consultas mais pesadas do MySQL, a partir de performance_schema.events_statements_summary_by_digest.
 *
 * O MySQL agrupa cada consulta pela forma (valores trocados por "?"), então nada de dado de aluno aparece.
 * Os números são acumulados desde que o servidor começou a medir (reinício ou limpeza da tabela).
 *
 * Cada consulta é marcada pela origem, para o ranking mostrar o que dá para otimizar no código:
 *  - app:           consultas da plataforma
 *  - backup:        mysqldump do backup noturno (SELECT SQL_NO_CACHE * FROM tabela)
 *  - monitoramento: leituras de status feitas pela OCI / ferramentas (performance_schema, SHOW …)
 */
final class ConsultasLentasService
{
    public const ORDENS = [
        'total' => 'SUM_TIMER_WAIT',   // o que mais ocupa o banco no total
        'media' => 'AVG_TIMER_WAIT',   // a mais lenta por execução
        'vezes' => 'COUNT_STAR',       // a mais frequente
        'linhas' => 'SUM_ROWS_EXAMINED', // a que mais lê linhas
    ];

    /**
     * @return array{desde:?string,consultas:list<array<string,mixed>>,ignoradas:array<string,array{qtd:int,total_s:float}>,tabela_cheia:bool,ordem:string}
     */
    public static function listar(\PDO $pdo, string $ordem = 'total', int $limite = 25, bool $incluirTodas = false): array
    {
        $ordem = isset(self::ORDENS[$ordem]) ? $ordem : 'total';
        $coluna = self::ORDENS[$ordem];
        $minimo = $ordem === 'media' ? 'AND COUNT_STAR >= 3' : '';

        $linhas = $pdo->query(
            "SELECT SCHEMA_NAME, DIGEST, DIGEST_TEXT, COUNT_STAR, SUM_TIMER_WAIT, AVG_TIMER_WAIT, MAX_TIMER_WAIT,
                    SUM_ROWS_EXAMINED, SUM_ROWS_SENT, SUM_ROWS_AFFECTED, SUM_NO_INDEX_USED, SUM_NO_GOOD_INDEX_USED,
                    SUM_CREATED_TMP_DISK_TABLES, SUM_SORT_MERGE_PASSES, FIRST_SEEN, LAST_SEEN
             FROM performance_schema.events_statements_summary_by_digest
             WHERE DIGEST_TEXT IS NOT NULL {$minimo}
             ORDER BY {$coluna} DESC
             LIMIT 400"
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $consultas = [];
        $ignoradas = ['backup' => ['qtd' => 0, 'total_s' => 0.0], 'monitoramento' => ['qtd' => 0, 'total_s' => 0.0]];
        foreach ($linhas as $l) {
            $item = self::item($l);
            if ($item['origem'] !== 'app') {
                $ignoradas[$item['origem']]['qtd']++;
                $ignoradas[$item['origem']]['total_s'] += $item['total_s'];
                if (!$incluirTodas) {
                    continue;
                }
            }
            if (count($consultas) < $limite) {
                $consultas[] = $item;
            }
        }

        $meta = $pdo->query(
            "SELECT MIN(FIRST_SEEN) AS desde, COUNT(*) AS qtd,
                    (SELECT @@performance_schema_digests_size) AS limite
             FROM performance_schema.events_statements_summary_by_digest"
        )->fetch(\PDO::FETCH_ASSOC) ?: [];

        foreach ($ignoradas as &$g) {
            $g['total_s'] = round($g['total_s'], 1);
        }

        return [
            'ordem' => $ordem,
            'desde' => $meta['desde'] ?? null,
            'tabela_cheia' => isset($meta['qtd'], $meta['limite']) && (int) $meta['limite'] > 0 && (int) $meta['qtd'] >= (int) $meta['limite'],
            'consultas' => $consultas,
            'ignoradas' => $ignoradas,
        ];
    }

    /**
     * Uma linha do performance_schema já convertida (tempos em picossegundos → ms/s) e com dicas.
     *
     * @param array<string,mixed> $l
     * @return array<string,mixed>
     */
    public static function item(array $l): array
    {
        $vezes = max(1, (int) $l['COUNT_STAR']);
        $sql = trim(preg_replace('/\s+/', ' ', (string) $l['DIGEST_TEXT']));
        $schema = (string) ($l['SCHEMA_NAME'] ?? '');
        $lidas = (int) $l['SUM_ROWS_EXAMINED'] / $vezes;
        $devolvidas = ((int) $l['SUM_ROWS_SENT'] + (int) ($l['SUM_ROWS_AFFECTED'] ?? 0)) / $vezes;
        $semIndice = (int) $l['SUM_NO_INDEX_USED'] + (int) ($l['SUM_NO_GOOD_INDEX_USED'] ?? 0);
        $mediaMs = (float) $l['AVG_TIMER_WAIT'] / 1e9;

        $item = [
            'digest' => (string) $l['DIGEST'],
            'escola' => $schema,
            'origem' => self::origem($sql, $schema),
            'sql' => mb_substr($sql, 0, 3000),
            'vezes' => (int) $l['COUNT_STAR'],
            'total_s' => round((float) $l['SUM_TIMER_WAIT'] / 1e12, 1),
            'media_ms' => round($mediaMs, 1),
            'max_ms' => round((float) $l['MAX_TIMER_WAIT'] / 1e9),
            'lidas' => (int) round($lidas),
            'devolvidas' => (int) round($devolvidas),
            'sem_indice_pct' => (int) round(100 * $semIndice / $vezes),
            'tmp_disco' => (int) $l['SUM_CREATED_TMP_DISK_TABLES'],
            'ultima' => $l['LAST_SEEN'] ?? null,
        ];
        $item['dicas'] = self::dicas($item);
        return $item;
    }

    public static function origem(string $sql, string $schema): string
    {
        if (preg_match('/^SELECT SQL_NO_CACHE \* FROM `[^`]+`$/i', $sql)) {
            return 'backup';
        }
        $leituraDeSistema = preg_match('/`?(performance_schema|mysql|mysql_option|sys)`?\s*\./i', $sql)
            || preg_match('/^(SHOW|SET|SELECT @@|SELECT `?@@)/i', $sql);
        if ($schema === '' && $leituraDeSistema) {
            return 'monitoramento';
        }
        if (preg_match('/^SHOW (VARIABLES|GLOBAL|STATUS|SLAVE|REPLICA|ENGINE|BINARY)/i', $sql)) {
            return 'monitoramento';
        }
        return 'app';
    }

    /**
     * Pistas do que ajustar, em linguagem direta.
     *
     * @param array<string,mixed> $c
     * @return list<string>
     */
    public static function dicas(array $c): array
    {
        $d = [];
        if ($c['sem_indice_pct'] >= 50 && $c['lidas'] >= 1000) {
            $d[] = 'lê ' . ResultadoColeta::numero($c['lidas']) . ' linhas sem índice: falta índice nas colunas do WHERE/JOIN';
        } elseif ($c['lidas'] >= 1000 && $c['lidas'] > 50 * max(1, $c['devolvidas'])) {
            $d[] = 'lê ' . ResultadoColeta::numero($c['lidas']) . ' linhas para devolver ' . ResultadoColeta::numero($c['devolvidas']) . ': índice fraco ou filtro aplicado tarde';
        }
        if ($c['tmp_disco'] > 0) {
            $d[] = 'cria tabela temporária em disco (' . ResultadoColeta::numero($c['tmp_disco']) . '×): ORDER BY/GROUP BY sem índice ou com colunas TEXT';
        }
        if (preg_match('/\(\s*SELECT COUNT\s*\(/i', $c['sql'])) {
            $d[] = 'subconsulta COUNT por linha: troque por LEFT JOIN + GROUP BY ou um contador';
        }
        if (stripos($c['sql'], 'SELECT *') !== false || preg_match('/SELECT `\w+` \. \*/', $c['sql'])) {
            $d[] = 'traz todas as colunas (*): selecione só o que a tela usa';
        }
        if (preg_match('/LIKE \? /i', $c['sql'] . ' ') && $c['lidas'] >= 1000) {
            $d[] = 'LIKE com % no começo não usa índice';
        }
        if ($c['vezes'] >= 50000 && $c['media_ms'] < 5 && preg_match('/^(SELECT|SHOW)/i', $c['sql'])) {
            $d[] = 'rápida, mas roda ' . ResultadoColeta::numero($c['vezes']) . ' vezes: vale guardar em cache (Redis) ou rodar menos';
        }
        if (preg_match('/^DELETE /i', $c['sql']) && $c['vezes'] >= 1000) {
            $d[] = 'limpeza rodando ' . ResultadoColeta::numero($c['vezes']) . ' vezes: faça uma vez por dia e com índice na coluna de data';
        }
        return $d;
    }
}
