<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Backup noturno do MySQL para o S3 (/opt/educatudo-backup/backup.sh no crontab do host, 05:00 UTC).
 *
 * Lê o cron.log do script, montado só leitura no container do PHP (INFRA_BACKUP_LOG).
 * Enquanto o backup roda, o mapa mostra o banco atual e o progresso; depois, o resultado
 * da última execução. Linhas do log: "AAAA-MM-DD HH:MM:SS UTC | EVENTO: detalhe".
 */
final class ColetorBackupBanco implements ColetorInfraestrutura
{
    public const LOG_PADRAO = '/var/log/educatudo-backup/cron.log';

    /** Backup diário: sem sucesso há mais disso, o mapa acusa atraso. */
    private const ATRASO_SEGUNDOS = 26 * 3600;

    /** Rodando sem nenhuma linha nova há mais disso: provavelmente travou. */
    private const PARADO_SEGUNDOS = 20 * 60;

    /** Bytes finais do log lidos a cada coleta (uma execução ocupa ~3 KB). */
    private const LEITURA_BYTES = 65536;

    public function chave(): string
    {
        return 'backup_banco';
    }

    public function intervaloSegundos(): int
    {
        return 5;
    }

    public function coletar(?array $anterior): array
    {
        $arquivo = SuporteInfraestrutura::env('INFRA_BACKUP_LOG', self::LOG_PADRAO);
        if (!is_file($arquivo) || !is_readable($arquivo)) {
            return ResultadoColeta::semDados(
                'O log do backup não está visível no container do PHP. Monte /opt/educatudo-backup/logs/cron.log em '
                . self::LOG_PADRAO . ' (só leitura) no docker-compose do servidor.',
                'todo dia 02:00 · sem leitura'
            );
        }

        $tamanho = (int) filesize($arquivo);
        $fp = fopen($arquivo, 'rb');
        if ($fp === false) {
            return ResultadoColeta::semDados('Não foi possível abrir ' . $arquivo . '.');
        }
        if ($tamanho > self::LEITURA_BYTES) {
            fseek($fp, -self::LEITURA_BYTES, SEEK_END);
        }
        $texto = (string) stream_get_contents($fp);
        fclose($fp);

        return self::interpretar($texto, time());
    }

    /**
     * Monta o resultado a partir do trecho final do log. Público e puro para os testes.
     *
     * @return array<string,mixed>
     */
    public static function interpretar(string $texto, int $agora): array
    {
        $eventos = [];
        foreach (preg_split('/\R/', $texto) ?: [] as $linha) {
            if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}) UTC \| ([A-ZÇÃÕÉÍ ]+?): ?(.*)$/u', trim($linha), $m)) {
                $t = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $m[1], new \DateTimeZone('UTC'));
                if ($t !== false) {
                    $eventos[] = ['t' => $t->getTimestamp(), 'tipo' => trim($m[2]), 'texto' => trim($m[3])];
                }
            }
        }

        $proximo = self::proximaExecucao($agora);
        $linhaProximo = ['Próxima execução', self::hora($proximo, true) . ' (em ' . ResultadoColeta::duracao(max(60, $proximo - $agora)) . ')'];

        // Última execução = do último "INICIO" até o fim do trecho.
        $inicio = null;
        foreach ($eventos as $i => $e) {
            if ($e['tipo'] === 'INICIO') {
                $inicio = $i;
            }
        }
        if ($inicio === null) {
            $erro = self::ultimoErro($eventos);
            return ResultadoColeta::montar($erro ? ResultadoColeta::ALERTA : ResultadoColeta::SEM_DADOS, $erro ? 'falhou ao iniciar' : 'nenhuma execução no log', [
                'mensagem' => $erro ? 'O backup não chegou a começar: ' . $erro : 'O log ainda não tem nenhuma execução do backup.',
                'linhas' => [$linhaProximo],
                'metricas' => ['rodando' => false],
            ]);
        }

        $execucao = array_slice($eventos, $inicio);
        $comeco = $execucao[0]['t'];
        $ultimoEvento = end($execucao)['t'];
        $total = null;
        $destino = '';
        $feitos = [];
        $falhas = [];
        $atual = null;
        $bytes = 0;
        $maior = null;
        $final = null;
        foreach ($execucao as $e) {
            switch ($e['tipo']) {
                case 'DESTINO':
                    $destino = $e['texto'];
                    break;
                case 'TOTAL DE BANCOS':
                    $total = (int) $e['texto'];
                    break;
                case 'INICIANDO':
                    $atual = ['banco' => $e['texto'], 'desde' => $e['t'], 'etapa' => 'exportando'];
                    break;
                case 'UPLOAD CONCLUIDO':
                    if ($atual) {
                        $atual['etapa'] = 'validando';
                    }
                    break;
                case 'VALIDADO':
                    $partes = explode('|', $e['texto']);
                    $banco = trim($partes[0]);
                    $tam = preg_match('/Bytes:\s*(\d+)/', $e['texto'], $b) ? (int) $b[1] : 0;
                    $feitos[] = $banco;
                    $bytes += $tam;
                    if ($maior === null || $tam > $maior[1]) {
                        $maior = [$banco, $tam];
                    }
                    $atual = null;
                    break;
                case 'STATUS FINAL':
                    $final = $e['texto'];
                    break;
                default:
                    if (str_starts_with($e['tipo'], 'FALHA') || $e['tipo'] === 'ERRO') {
                        $falhas[] = $e['tipo'] . ($e['texto'] !== '' ? ': ' . $e['texto'] : '');
                        $atual = null;
                    }
            }
        }

        $qtd = count($feitos);
        $deTotal = $total ? $qtd . '/' . $total : (string) $qtd;
        $linhas = [];
        $barras = [];
        $metricas = ['rodando' => $final === null, 'feitos' => $qtd, 'total' => $total, 'bytes' => $bytes, 'inicio' => $comeco];

        if ($final === null) {
            // Rodando agora.
            $parado = ($agora - $ultimoEvento) > self::PARADO_SEGUNDOS;
            $linhas[] = ['Situação', $parado ? 'sem avanço desde ' . self::hora($ultimoEvento) : 'rodando agora'];
            $linhas[] = ['Começou', self::hora($comeco) . ' (há ' . ResultadoColeta::duracao(max(60, $agora - $comeco)) . ')'];
            if ($atual) {
                $linhas[] = ['Banco atual', $atual['banco'] . ' · ' . $atual['etapa'] . ' há ' . ResultadoColeta::duracao(max(60, $agora - $atual['desde']))];
            }
            $linhas[] = ['Concluídos', $deTotal . ' · ' . ResultadoColeta::bytes($bytes)];
            if ($falhas) {
                $linhas[] = ['Falhas até agora', implode(' | ', $falhas)];
            }
            if ($total) {
                $barras[] = ['Progresso', $qtd, $total, ''];
            }
            $status = $parado || $falhas ? ResultadoColeta::ALERTA : ResultadoColeta::OK;
            $resumo = 'rodando · ' . $deTotal . ($atual ? ' · ' . $atual['banco'] : '');
            $metricas['banco_atual'] = $atual['banco'] ?? null;
            return ResultadoColeta::montar($status, $resumo, [
                'linhas' => array_merge($linhas, [['Destino', $destino ?: '—']]),
                'barras' => $barras,
                'metricas' => $metricas,
                'mensagem' => $parado ? 'O backup está aberto há ' . ResultadoColeta::duracao($agora - $comeco) . ' sem escrever nada no log. Confira o processo na VM.' : null,
            ]);
        }

        // Terminou.
        $sucesso = stripos($final, 'SUCESSO') !== false && !$falhas;
        $idade = $agora - $ultimoEvento;
        $atrasado = $idade > self::ATRASO_SEGUNDOS;
        $status = !$sucesso ? ResultadoColeta::CRITICO : ($atrasado ? ResultadoColeta::CRITICO : ResultadoColeta::OK);
        $linhas[] = ['Último backup', self::hora($comeco) . ' · ' . ($sucesso ? 'sucesso' : strtolower($final))];
        $linhas[] = ['Duração', ResultadoColeta::duracao(max(60, $ultimoEvento - $comeco))];
        $linhas[] = ['Bancos copiados', $deTotal];
        $linhas[] = ['Tamanho total', ResultadoColeta::bytes($bytes)];
        if ($maior) {
            $linhas[] = ['Maior banco', $maior[0] . ' · ' . ResultadoColeta::bytes($maior[1])];
        }
        foreach ($falhas as $f) {
            $linhas[] = ['Falha', $f];
        }
        $linhas[] = $linhaProximo;
        $linhas[] = ['Destino', $destino ?: '—'];

        $mensagem = null;
        if (!$sucesso) {
            $mensagem = 'O último backup terminou como "' . $final . '"' . ($falhas ? ': ' . implode(' | ', $falhas) : '') . '.';
        } elseif ($atrasado) {
            $mensagem = 'O último backup com sucesso foi há ' . ResultadoColeta::duracao($idade) . '. O de hoje não rodou.';
        }

        return ResultadoColeta::montar($status, ($sucesso ? 'ok' : 'falhou') . ' há ' . ResultadoColeta::duracao(max(60, $idade)) . ' · ' . $deTotal . ' bancos', [
            'linhas' => $linhas,
            'metricas' => $metricas,
            'mensagem' => $mensagem,
        ]);
    }

    /** @param list<array{t:int,tipo:string,texto:string}> $eventos */
    private static function ultimoErro(array $eventos): ?string
    {
        for ($i = count($eventos) - 1; $i >= 0; $i--) {
            if ($eventos[$i]['tipo'] === 'ERRO') {
                return $eventos[$i]['texto'];
            }
        }
        return null;
    }

    /** O crontab do host dispara às 05:00 UTC (02:00 em Brasília). */
    public static function proximaExecucao(int $agora): int
    {
        $hoje = (new \DateTimeImmutable('@' . $agora))->setTimezone(new \DateTimeZone('UTC'))->setTime(5, 0);
        $t = $hoje->getTimestamp();
        return $t > $agora ? $t : $t + 86400;
    }

    private static function hora(int $t, bool $comDia = true): string
    {
        $d = (new \DateTimeImmutable('@' . $t))->setTimezone(new \DateTimeZone('America/Sao_Paulo'));
        return $d->format($comDia ? 'd/m H:i' : 'H:i');
    }
}
