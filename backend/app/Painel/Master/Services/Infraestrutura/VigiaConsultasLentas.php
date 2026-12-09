<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Vigia de consultas lentas por escola.
 *
 * O performance_schema só guarda totais acumulados por formato de consulta (digest). A cada leitura
 * (de 10 em 10 min) o vigia compara com a leitura anterior e calcula a média do intervalo:
 * se uma consulta do sistema ficou com média ≥ 2 s nesse intervalo, avisa com o nome da escola.
 *
 * - Só entram digests que já tiveram alguma execução ≥ 2 s (MAX_TIMER_WAIT): uma média ≥ 2 s
 *   no intervalo exige isso, então o filtro não perde nada e mantém o estado pequeno.
 * - Backup (mysqldump) e leituras de monitoramento ficam de fora.
 * - A mesma consulta da mesma escola só avisa de novo depois de 6 h.
 * - Nada de dado de aluno: o MySQL já troca os valores por "?".
 */
final class VigiaConsultasLentas
{
    public const INTERVALO_SEGUNDOS = 600;
    public const LIMITE_MEDIA_MS = 2000;
    public const REPETIR_APOS = 21600;
    public const MAX_EVENTOS = 3;

    /**
     * Digests candidatos (com alguma execução ≥ 2 s), já com os totais acumulados.
     *
     * @return list<array<string,mixed>>
     */
    public static function ler(\PDO $pdo): array
    {
        $limitePs = self::LIMITE_MEDIA_MS * 1e9;
        $st = $pdo->query(
            "SELECT SCHEMA_NAME, DIGEST, DIGEST_TEXT, COUNT_STAR, SUM_TIMER_WAIT, SUM_ROWS_EXAMINED, SUM_ROWS_SENT,
                    SUM_ROWS_AFFECTED, SUM_NO_INDEX_USED, SUM_NO_GOOD_INDEX_USED, SUM_CREATED_TMP_DISK_TABLES
             FROM performance_schema.events_statements_summary_by_digest
             WHERE SCHEMA_NAME IS NOT NULL AND MAX_TIMER_WAIT >= {$limitePs}
             ORDER BY SUM_TIMER_WAIT DESC
             LIMIT 500"
        );
        return $st ? ($st->fetchAll(\PDO::FETCH_ASSOC) ?: []) : [];
    }

    /**
     * nome do banco => nome da escola (só leitura no master).
     *
     * @return array<string,string>
     */
    public static function escolas(\PDO $master): array
    {
        $st = $master->query('SELECT b.nome_banco, e.nome FROM config_escolas_banco b INNER JOIN escolas e ON e.id = b.escola_id');
        $mapa = [];
        foreach ($st ? $st->fetchAll(\PDO::FETCH_ASSOC) : [] as $l) {
            $mapa[(string) $l['nome_banco']] = (string) $l['nome'];
        }
        return $mapa;
    }

    /**
     * @param list<array<string,mixed>> $linhas  resultado de ler()
     * @param array<string,mixed>       $estado  estado salvo na leitura anterior ([] na primeira)
     * @param array<string,string>      $escolas nome do banco => nome da escola
     * @return array{estado:array<string,mixed>,eventos:list<array<string,mixed>>}
     */
    public static function avaliar(array $linhas, array $estado, int $agora, array $escolas): array
    {
        $anteriores = $estado['digests'] ?? [];
        $primeira = !isset($estado['lido_em']);
        $avisado = array_filter($estado['avisado'] ?? [], static fn ($t) => $agora - (int) $t < self::REPETIR_APOS);

        $novos = [];
        $lentas = [];
        foreach ($linhas as $l) {
            $schema = (string) ($l['SCHEMA_NAME'] ?? '');
            $sql = trim((string) preg_replace('/\s+/', ' ', (string) ($l['DIGEST_TEXT'] ?? '')));
            if ($schema === '' || ConsultasLentasService::origem($sql, $schema) !== 'app') {
                continue;
            }
            $chave = $schema . '|' . $l['DIGEST'];
            $atual = [
                'n' => (int) $l['COUNT_STAR'],
                'ps' => (float) $l['SUM_TIMER_WAIT'],
                'lidas' => (int) $l['SUM_ROWS_EXAMINED'],
                'devolvidas' => (int) $l['SUM_ROWS_SENT'] + (int) ($l['SUM_ROWS_AFFECTED'] ?? 0),
                'sem_indice' => (int) $l['SUM_NO_INDEX_USED'] + (int) ($l['SUM_NO_GOOD_INDEX_USED'] ?? 0),
                'tmp' => (int) $l['SUM_CREATED_TMP_DISK_TABLES'],
            ];
            $novos[$chave] = $atual;

            $antes = $anteriores[$chave] ?? null;
            if ($primeira) {
                continue;
            }
            // Fora da leitura anterior (consulta nova, ou que acabou de passar de 2 s): usa o acumulado.
            $antes ??= ['n' => 0, 'ps' => 0, 'lidas' => 0, 'devolvidas' => 0, 'sem_indice' => 0, 'tmp' => 0];
            $vezes = $atual['n'] - $antes['n'];
            if ($vezes <= 0) {
                continue; // não rodou no intervalo (ou a tabela foi zerada: vira a nova base)
            }
            $mediaMs = ($atual['ps'] - $antes['ps']) / $vezes / 1e9;
            if ($mediaMs < self::LIMITE_MEDIA_MS || isset($avisado[$chave])) {
                continue;
            }
            $lentas[] = [
                'chave' => $chave,
                'schema' => $schema,
                'sql' => $sql,
                'vezes' => $vezes,
                'media_ms' => $mediaMs,
                'lidas' => (int) round(($atual['lidas'] - $antes['lidas']) / $vezes),
                'devolvidas' => (int) round(($atual['devolvidas'] - $antes['devolvidas']) / $vezes),
                'sem_indice_pct' => (int) round(100 * ($atual['sem_indice'] - $antes['sem_indice']) / $vezes),
                'tmp_disco' => $atual['tmp'] - $antes['tmp'],
            ];
        }

        usort($lentas, static fn ($a, $b) => $b['media_ms'] * $b['vezes'] <=> $a['media_ms'] * $a['vezes']);
        $eventos = [];
        foreach (array_slice($lentas, 0, self::MAX_EVENTOS) as $c) {
            $avisado[$c['chave']] = $agora;
            $eventos[] = self::evento($c, $escolas);
        }
        if (count($lentas) > self::MAX_EVENTOS) {
            $resto = array_slice($lentas, self::MAX_EVENTOS);
            foreach ($resto as $c) {
                $avisado[$c['chave']] = $agora;
            }
            $eventos[] = ['tipo' => 'problema', 'id' => 'consulta_lenta', 'titulo' => 'Mais consultas lentas', 'status' => ResultadoColeta::ALERTA,
                'texto' => '+' . count($resto) . ' outra(s) com média ≥ 2 s: veja "Consultas lentas" no MySQL do mapa.'];
        }

        return ['estado' => ['lido_em' => $agora, 'digests' => $novos, 'avisado' => $avisado], 'eventos' => $eventos];
    }

    /** @param array<string,mixed> $c */
    private static function evento(array $c, array $escolas): array
    {
        $escola = $escolas[$c['schema']] ?? ($c['schema'] === 'educa_master' ? 'Master' : $c['schema']);
        $n = static fn (float $v): string => ResultadoColeta::numero($v);
        $media = $c['media_ms'] >= 10000 ? $n($c['media_ms'] / 1000) . ' s' : ResultadoColeta::numero($c['media_ms'] / 1000, 1) . ' s';
        $linhas = [
            $media . ' em média · ' . $n($c['vezes']) . ($c['vezes'] === 1 ? ' vez' : ' vezes') . ' nos últimos 10 min · lê ' . $n($c['lidas']) . ' linhas por vez',
            'Banco: ' . $c['schema'],
            'Consulta: ' . mb_substr($c['sql'], 0, 280) . (mb_strlen($c['sql']) > 280 ? '…' : ''),
        ];
        foreach (array_slice(ConsultasLentasService::dicas($c), 0, 2) as $d) {
            $linhas[] = 'Dica: ' . $d;
        }
        return ['tipo' => 'problema', 'id' => 'consulta_lenta', 'titulo' => 'Consulta lenta · ' . $escola, 'status' => ResultadoColeta::ALERTA,
            'texto' => implode("\n", $linhas)];
    }
}
