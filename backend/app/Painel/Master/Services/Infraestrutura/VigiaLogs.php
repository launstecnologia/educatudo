<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Vigia de logs anormais: lê só o trecho novo do app.log e do php-error.log a cada rodada.
 *
 * Cada erro vira uma "assinatura" (mensagem sem números, por escola). Avisa quando:
 *  - grave:     erro CRITICAL/ALERT/EMERGENCY do app ou Fatal/Parse error do PHP;
 *  - disparada: ≥ 30 do mesmo erro em 10 min e ≥ 3× o normal dele;
 *  - novo:      um erro que não apareceu nos últimos 7 dias.
 * A mesma assinatura só avisa de novo depois de 6 h. Ruído conhecido (CSRF de página velha,
 * rota inexistente de robô, relatório de CSP, scripts rodados à mão) fica de fora.
 *
 * Os logs do Nginx não chegam ao container do PHP; o "site devolvendo 5xx" vem da Cloudflare.
 */
final class VigiaLogs
{
    public const JANELA = 600;
    public const DISPARADA_MIN = 30;
    public const DISPARADA_FATOR = 3;
    public const REPETIR_APOS = 21600;
    public const DIAS_HISTORICO = 7;
    public const MAX_EVENTOS = 3;
    public const MAX_ASSINATURAS = 400;
    public const MAX_BYTES_RODADA = 4 * 1024 * 1024;
    public const MAX_BYTES_INICIO = 32 * 1024 * 1024;
    public const LIMITE_5XX = 20;
    public const CRITICO_5XX = 100;
    public const REPETIR_5XX = 3600;

    /** Stack trace de script rodado à mão (php -r, php < arquivo): diagnóstico, não a plataforma. */
    private const SCRIPT_MANUAL = '/^#\d+ (Standard input code|Command line code)\(\d+\)/m';
    private const IGNORAR = '/CSRF|Rota não encontrada|CSP violation|Standard input code|Command line code/i';
    private const SEPARADOR_APP = "\n" . '--------------------------------------------------------------------------------' . "\n";

    // ------------------------------------------------------------------ leitura dos arquivos

    /**
     * Lê o que foi escrito desde a última rodada. Na primeira vez (sem posição salva) lê o arquivo
     * inteiro (até 32 MB) só para aprender o normal, sem avisar.
     *
     * @param array<string,string>                $arquivos fonte ('app'|'php') => caminho
     * @param array<string,array{ino:int,pos:int}> $posicoes
     * @return array{entradas:list<array<string,mixed>>,posicoes:array<string,array{ino:int,pos:int}>,inicio:bool}
     */
    public static function lerNovos(array $arquivos, array $posicoes): array
    {
        $entradas = [];
        $inicio = $posicoes === [];
        foreach ($arquivos as $fonte => $caminho) {
            if (!is_file($caminho) || !is_readable($caminho)) {
                continue;
            }
            clearstatcache(true, $caminho);
            $ino = (int) @fileinode($caminho);
            $tam = (int) @filesize($caminho);
            $p = $posicoes[$fonte] ?? null;
            if ($p === null) {
                $de = $inicio ? max(0, $tam - self::MAX_BYTES_INICIO) : $tam; // fonte nova numa rodada normal: começa do fim
            } elseif ($p['ino'] !== $ino || $tam < $p['pos']) {
                $de = 0; // arquivo girou (app.log → app.1.log) ou foi limpo
            } else {
                $de = $p['pos'];
            }
            $ate = min($tam, $de + ($inicio ? self::MAX_BYTES_INICIO : self::MAX_BYTES_RODADA));
            $texto = $ate > $de ? (string) @file_get_contents($caminho, false, null, $de, $ate - $de) : '';

            // Só processa até o fim da última entrada completa; o resto fica para a próxima rodada.
            $corte = $fonte === 'app' ? strrpos($texto, self::SEPARADOR_APP) : strrpos($texto, "\n");
            $usado = $corte === false ? 0 : $corte + ($fonte === 'app' ? strlen(self::SEPARADOR_APP) : 1);
            if ($usado === 0 && $ate - $de >= self::MAX_BYTES_RODADA) {
                $usado = $ate - $de; // bloco enorme sem separador: pula para não travar
            }
            $pedaco = substr($texto, 0, $usado);
            foreach ($fonte === 'app' ? self::parseApp($pedaco) : self::parsePhp($pedaco) as $e) {
                $entradas[] = $e;
            }
            $posicoes[$fonte] = ['ino' => $ino, 'pos' => $de + $usado];
        }
        return ['entradas' => $entradas, 'posicoes' => $posicoes, 'inicio' => $inicio];
    }

    /**
     * Entradas do Logger da aplicação ("ERROR [2026-12-09 12:04:39] [database]" + "Message: …").
     *
     * @return list<array<string,mixed>>
     */
    public static function parseApp(string $texto): array
    {
        $saida = [];
        preg_match_all('/^(ERROR|CRITICAL|ALERT|EMERGENCY) \[(\d{4}-\d{2}-\d{2}) [\d:]+\] \[([^\]]*)\]\s*\nMessage: ([^\n]*)((?:\n(?!(?:DEBUG|INFO|NOTICE|WARNING|ERROR|CRITICAL|ALERT|EMERGENCY) \[)[^\n]*)*)/m', $texto, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            if (preg_match(self::SCRIPT_MANUAL, $x[5])) {
                continue; // script rodado à mão (php -r / stdin), não é a plataforma
            }
            $uri = preg_match('/^Request URI: (\S+)/m', $x[5], $u) ? (string) strtok($u[1], '?') : '';
            $saida[] = ['fonte' => 'app', 'nivel' => $x[1] === 'ERROR' ? 'ERROR' : 'GRAVE', 'dia' => str_replace('-', '', $x[2]),
                'canal' => $x[3], 'msg' => trim($x[4]), 'uri' => $uri];
        }
        return $saida;
    }

    /**
     * Linhas do php-error.log: Fatal/Parse error são graves; avisos (PHP Warning) e mensagens
     * informativas ficam de fora; error_log() com cara de erro conta como ERROR.
     *
     * @return list<array<string,mixed>>
     */
    public static function parsePhp(string $texto): array
    {
        $saida = [];
        $linhas = explode("\n", $texto);
        foreach ($linhas as $i => $linha) {
            if (!preg_match('/^\[(\d{2})-([A-Za-z]{3})-(\d{4}) [^\]]*\] (.+)$/', $linha, $x)) {
                continue;
            }
            if (self::veioDeScriptManual($linhas, $i)) {
                continue;
            }
            $msg = trim($x[4]);
            $mes = (int) date('m', (int) strtotime('1 ' . $x[2] . ' 2000'));
            $dia = $x[3] . sprintf('%02d', $mes) . $x[1];
            if (preg_match('/^PHP (Fatal|Parse) error:\s*(.+)$/', $msg, $f)) {
                $saida[] = ['fonte' => 'php', 'nivel' => 'GRAVE', 'dia' => $dia, 'canal' => 'php', 'msg' => 'PHP ' . $f[1] . ' error: ' . $f[2], 'uri' => ''];
            } elseif (!str_starts_with($msg, 'PHP ') && preg_match('/\b(erro|error|exception|falhou|falha)\b/iu', $msg)) {
                $saida[] = ['fonte' => 'php', 'nivel' => 'ERROR', 'dia' => $dia, 'canal' => 'php', 'msg' => $msg, 'uri' => ''];
            }
        }
        return $saida;
    }

    /** O stack trace logo abaixo da linha $i (até a próxima entrada com data) passa por script manual? */
    private static function veioDeScriptManual(array $linhas, int $i): bool
    {
        for ($j = $i + 1, $fim = min(count($linhas), $i + 60); $j < $fim; $j++) {
            if (str_starts_with($linhas[$j], '[')) {
                return false;
            }
            if (preg_match(self::SCRIPT_MANUAL, $linhas[$j])) {
                return true;
            }
        }
        return false;
    }

    // ------------------------------------------------------------------ regras

    /** Banco da escola citado na mensagem (ex.: "Table 'educa_002_colag.x' doesn't exist"). */
    public static function banco(string $msg): string
    {
        return preg_match('/\b(educa_\d+_[a-z0-9_]+?|educa_master)\./i', $msg, $m) || preg_match('/\b(educa_\d+_[a-z0-9]+)\b/i', $msg, $m) ? $m[1] : '';
    }

    /** Assinatura estável: mesma mensagem com números/ids trocados por N, separada por escola. */
    public static function assinatura(array $e): string
    {
        $msg = (string) preg_replace(
            ['/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '/[\w.+-]+@[\w-]+\.[\w.]+/', '/\b0x[0-9a-f]+\b/i', '/\d+/'],
            ['U', 'E', 'H', 'N'],
            (string) $e['msg']
        );
        return $e['fonte'] . '|' . $e['nivel'] . '|' . self::banco((string) $e['msg']) . '|' . mb_substr($msg, 0, 160);
    }

    /**
     * @param list<array<string,mixed>> $entradas
     * @param array<string,mixed>       $estado   estado['logs'] da rodada anterior
     * @param array<string,string>      $escolas  nome do banco => nome da escola
     * @return array{estado:array<string,mixed>,eventos:list<array<string,mixed>>}
     */
    public static function avaliar(array $entradas, array $estado, int $agora, array $escolas, bool $inicio = false): array
    {
        $hoje = date('Ymd', $agora);
        $minuto = intdiv($agora, 60) * 60;
        $sigs = $estado['sig'] ?? [];
        $antes = [];
        $vistas = [];

        foreach ($entradas as $e) {
            if (preg_match(self::IGNORAR, (string) $e['msg'])) {
                continue;
            }
            $k = self::assinatura($e);
            if (!isset($antes[$k])) {
                $antes[$k] = $sigs[$k] ?? null;
            }
            $s = $sigs[$k] ?? ['d' => [], 'm' => [], 'av' => 0, 'ex' => '', 'bd' => '', 'uri' => '', 'nv' => $e['nivel']];
            $dia = $inicio ? (string) $e['dia'] : $hoje;
            $s['d'][$dia] = ($s['d'][$dia] ?? 0) + 1;
            if (!$inicio) {
                $s['m'][$minuto] = ($s['m'][$minuto] ?? 0) + 1;
            }
            $s['ex'] = mb_substr((string) $e['msg'], 0, 300);
            $s['bd'] = self::banco((string) $e['msg']);
            $s['uri'] = (string) ($e['uri'] ?: $s['uri']);
            $sigs[$k] = $s;
            $vistas[$k] = true;
        }

        $candidatos = [];
        foreach (array_keys($vistas) as $k) {
            $s = &$sigs[$k];
            $s['m'] = array_filter($s['m'], static fn ($n, $t) => $t > $agora - 3600, ARRAY_FILTER_USE_BOTH);
            if ($inicio || ($s['av'] && $agora - (int) $s['av'] < self::REPETIR_APOS)) {
                unset($s);
                continue;
            }
            $janela = array_sum(array_filter($s['m'], static fn ($n, $t) => $t > $agora - self::JANELA, ARRAY_FILTER_USE_BOTH));
            $historico = 0;
            foreach ($s['d'] as $d => $n) {
                if ($d !== $hoje && self::diasEntre((string) $d, $hoje) <= self::DIAS_HISTORICO) {
                    $historico += $n;
                }
            }
            $normal = $historico / self::DIAS_HISTORICO / 144; // média por janela de 10 min
            $anterior = $antes[$k];
            $jaVisto = $anterior !== null && array_sum(array_filter($anterior['d'], static fn ($n, $d) => self::diasEntre((string) $d, $hoje) <= self::DIAS_HISTORICO, ARRAY_FILTER_USE_BOTH)) > 0;

            $tipo = null;
            if ($s['nv'] === 'GRAVE') {
                $tipo = 'grave';
            } elseif ($janela >= self::DISPARADA_MIN && $janela >= self::DISPARADA_FATOR * $normal) {
                $tipo = 'disparada';
            } elseif (!$jaVisto) {
                $tipo = 'novo';
            }
            if ($tipo !== null) {
                $s['av'] = $agora;
                $candidatos[] = ['tipo' => $tipo, 'sig' => $s, 'janela' => $janela, 'normal' => $normal];
            }
            unset($s);
        }

        $ordem = ['grave' => 0, 'disparada' => 1, 'novo' => 2];
        usort($candidatos, static fn ($a, $b) => [$ordem[$a['tipo']], -$a['janela']] <=> [$ordem[$b['tipo']], -$b['janela']]);
        $eventos = array_map(static fn ($c) => self::evento($c, $escolas), array_slice($candidatos, 0, self::MAX_EVENTOS));
        if (count($candidatos) > self::MAX_EVENTOS) {
            $eventos[] = ['tipo' => 'problema', 'id' => 'log', 'titulo' => 'Mais erros nos logs', 'status' => ResultadoColeta::ALERTA,
                'texto' => '+' . (count($candidatos) - self::MAX_EVENTOS) . ' outro(s): veja Logs da aplicação no Master.'];
        }

        // Limpeza: só os últimos 8 dias e no máximo 400 assinaturas (as mais recentes).
        foreach ($sigs as $k => $s) {
            $sigs[$k]['d'] = array_filter($s['d'], static fn ($n, $d) => self::diasEntre((string) $d, $hoje) <= self::DIAS_HISTORICO, ARRAY_FILTER_USE_BOTH);
            if (!$sigs[$k]['d']) {
                unset($sigs[$k]);
            }
        }
        if (count($sigs) > self::MAX_ASSINATURAS) {
            uasort($sigs, static fn ($a, $b) => max(array_keys($b['d'])) <=> max(array_keys($a['d'])));
            $sigs = array_slice($sigs, 0, self::MAX_ASSINATURAS, true);
        }

        $estado['sig'] = $sigs;
        return ['estado' => $estado, 'eventos' => $eventos];
    }

    /**
     * Site devolvendo 5xx (visto pela Cloudflare): soma dos últimos 10 minutos fechados.
     *
     * @param array<string,int> $porStatus código => quantidade nos últimos 10 min
     * @param array<string,mixed> $estado
     * @return array{estado:array<string,mixed>,eventos:list<array<string,mixed>>}
     */
    public static function avaliar5xx(array $porStatus, array $estado, int $agora): array
    {
        $total = array_sum($porStatus);
        if ($total < self::LIMITE_5XX || (isset($estado['av5xx']) && $agora - (int) $estado['av5xx'] < self::REPETIR_5XX)) {
            return ['estado' => $estado, 'eventos' => []];
        }
        $estado['av5xx'] = $agora;
        arsort($porStatus);
        $partes = [];
        foreach ($porStatus as $codigo => $n) {
            $partes[] = $codigo . ': ' . ResultadoColeta::numero($n);
        }
        $gateway = array_intersect_key($porStatus, array_flip(['502', '503', '504', 502, 503, 504]));
        return ['estado' => $estado, 'eventos' => [[
            'tipo' => 'problema', 'id' => 'erros_5xx', 'titulo' => 'Site devolvendo erro 5xx',
            'status' => $total >= self::CRITICO_5XX ? ResultadoColeta::CRITICO : ResultadoColeta::ALERTA,
            'texto' => ResultadoColeta::numero($total) . ' respostas de erro nos últimos 10 min (' . implode(' · ', $partes) . ')'
                . ($gateway ? "\nCom 502/504 o Nginx não está conseguindo falar com o PHP: veja o PHP-FPM no mapa." : ''),
        ]]];
    }

    /** Linha para o resumo diário: erros de ontem e os 3 mais comuns. */
    public static function resumo(array $estado, int $agora, array $escolas): ?string
    {
        $ontem = date('Ymd', $agora - 86400);
        $porSig = [];
        foreach ($estado['sig'] ?? [] as $s) {
            if (!empty($s['d'][$ontem])) {
                $porSig[] = [$s['d'][$ontem], $s];
            }
        }
        if (!$porSig) {
            return 'Erros ontem: nenhum';
        }
        usort($porSig, static fn ($a, $b) => $b[0] <=> $a[0]);
        $linhas = ['Erros ontem: ' . ResultadoColeta::numero(array_sum(array_column($porSig, 0))) . ' · mais comuns:'];
        foreach (array_slice($porSig, 0, 3) as [$n, $s]) {
            $linhas[] = '  ' . ResultadoColeta::numero($n) . '× ' . self::nomeEscola((string) $s['bd'], $escolas) . ' · ' . self::curta((string) $s['ex'], 110);
        }
        return implode("\n", $linhas);
    }

    // ------------------------------------------------------------------ apoio

    private static function evento(array $c, array $escolas): array
    {
        $s = $c['sig'];
        $escola = self::nomeEscola((string) $s['bd'], $escolas);
        $n = static fn (float $v): string => ResultadoColeta::numero($v);
        $titulo = ['grave' => 'Erro grave', 'disparada' => 'Erro disparando', 'novo' => 'Erro novo'][$c['tipo']] . ' · ' . $escola;
        $linhas = [];
        $onde = $s['uri'] !== '' ? ' · tela ' . $s['uri'] : '';
        if ($c['tipo'] === 'disparada') {
            $linhas[] = $n($c['janela']) . ' vezes nos últimos 10 min (normal: ~' . $n(max(1, round($c['normal']))) . ')' . $onde;
        } else {
            $linhas[] = $n(max(1, $c['janela'])) . ($c['janela'] > 1 ? ' vezes' : ' vez') . ' nos últimos 10 min' . $onde;
        }
        $linhas[] = self::curta((string) $s['ex'], 260);
        return ['tipo' => 'problema', 'id' => 'log', 'titulo' => $titulo,
            'status' => $c['tipo'] === 'grave' ? ResultadoColeta::CRITICO : ResultadoColeta::ALERTA, 'texto' => implode("\n", $linhas)];
    }

    private static function nomeEscola(string $banco, array $escolas): string
    {
        if ($banco === '') {
            return 'sistema';
        }
        return $escolas[$banco] ?? ($banco === 'educa_master' ? 'Master' : $banco);
    }

    /** Mensagens comuns em português direto (o texto original continua no log). */
    public static function legivel(string $msg): string
    {
        if (preg_match("/Table '([a-z0-9_]+)\\.([a-z0-9_]+)' doesn't exist/i", $msg, $m)) {
            return 'tabela ' . $m[2] . ' não existe no banco ' . $m[1] . ' (migration pendente?)';
        }
        if (preg_match("/Unknown column '([^']+)'/i", $msg, $m)) {
            return 'coluna ' . $m[1] . ' não existe (migration pendente?) · ' . $msg;
        }
        return $msg;
    }

    private static function curta(string $texto, int $max): string
    {
        $texto = trim((string) preg_replace('/\s+/', ' ', self::legivel($texto)));
        return mb_strlen($texto) > $max ? mb_substr($texto, 0, $max - 1) . '…' : $texto;
    }

    private static function diasEntre(string $de, string $ate): int
    {
        $a = \DateTimeImmutable::createFromFormat('!Ymd', $de);
        $b = \DateTimeImmutable::createFromFormat('!Ymd', $ate);
        return $a && $b ? (int) $a->diff($b)->format('%r%a') : PHP_INT_MAX;
    }
}
