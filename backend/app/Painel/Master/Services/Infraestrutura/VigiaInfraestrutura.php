<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Vigia da infraestrutura: compara o retrato do mapa com o estado anterior e decide o que avisar.
 *
 * A regra detecta; a IA (AnaliseIaInfraestrutura) só explica quando há problema.
 * Tudo aqui é puro (sem rede, banco ou relógio) para ser testável:
 *  - peça entrou em alerta/crítico, piorou, melhorou ou voltou ao normal
 *    (só depois de CONFIRMACOES leituras seguidas, para não avisar por oscilação);
 *  - lembrete de hora em hora enquanto algo continua crítico;
 *  - pico ou queda forte de pedidos/min na origem em relação à média recente;
 *  - resumo diário em hora fixa.
 */
final class VigiaInfraestrutura
{
    public const CONFIRMACOES = 2;
    public const LEMBRETE_SEGUNDOS = 3600;
    public const MAX_AVISOS_GUARDADOS = 30;

    private const PESO = [ResultadoColeta::OK => 0, ResultadoColeta::ALERTA => 1, ResultadoColeta::CRITICO => 2];

    /** Peças que existem só para dar contexto no mapa (não geram aviso). */
    private const IGNORADAS = ['vm'];

    /**
     * @param array<string,mixed> $snap   MapaInfraestruturaService::snapshot()
     * @param array<string,mixed> $estado estado salvo na execução anterior ([] na primeira)
     * @param array{resumo_hora?:?int,fuso?:string} $opcoes
     * @return array{estado:array<string,mixed>,eventos:list<array<string,mixed>>}
     */
    public static function avaliar(array $snap, array $estado, int $agora, array $opcoes = []): array
    {
        $eventos = [];
        $estado['nos'] ??= [];

        foreach ($snap['nos'] ?? [] as $id => $no) {
            if (in_array($id, self::IGNORADAS, true) || !is_array($no)) {
                continue;
            }
            $atual = (string) ($no['status'] ?? ResultadoColeta::SEM_DADOS);
            $e = $estado['nos'][$id] ?? ['notificado' => ResultadoColeta::OK, 'visto' => null, 'seguidas' => 0, 'desde' => null, 'avisado_em' => null];
            $e['titulo'] = (string) ($no['titulo'] ?? $id);

            // Sem leitura não é problema nem cura: mantém o que já foi avisado.
            if ($atual === ResultadoColeta::SEM_DADOS || !isset(self::PESO[$atual])) {
                $estado['nos'][$id] = $e;
                continue;
            }

            $e['seguidas'] = $e['visto'] === $atual ? $e['seguidas'] + 1 : 1;
            $e['visto'] = $atual;
            $notificado = (string) $e['notificado'];
            $grave = self::PESO[$atual] > 0;
            $base = ['id' => $id, 'titulo' => $e['titulo'], 'status' => $atual, 'texto' => (string) (($no['mensagem'] ?? '') ?: ($no['resumo'] ?? ''))];

            if ($grave && $atual !== $notificado && $e['seguidas'] >= self::CONFIRMACOES) {
                $tipo = self::PESO[$notificado] === 0 ? 'problema' : (self::PESO[$atual] > self::PESO[$notificado] ? 'piorou' : 'melhorou');
                $e['desde'] ??= $agora;
                $e['notificado'] = $atual;
                $e['avisado_em'] = $agora;
                $eventos[] = $base + ['tipo' => $tipo];
            } elseif (!$grave && self::PESO[$notificado] > 0 && $e['seguidas'] >= self::CONFIRMACOES) {
                $eventos[] = $base + ['tipo' => 'resolvido', 'duracao' => $e['desde'] ? $agora - (int) $e['desde'] : null];
                $e['notificado'] = ResultadoColeta::OK;
                $e['desde'] = null;
                $e['avisado_em'] = $agora;
            } elseif ($atual === ResultadoColeta::CRITICO && $notificado === ResultadoColeta::CRITICO
                && $e['avisado_em'] && $agora - (int) $e['avisado_em'] >= self::LEMBRETE_SEGUNDOS) {
                $e['avisado_em'] = $agora;
                $eventos[] = $base + ['tipo' => 'lembrete', 'duracao' => $e['desde'] ? $agora - (int) $e['desde'] : null];
            }
            $estado['nos'][$id] = $e;
        }

        // Sem o polling do painel: fechar uma aba do EducaConnect não pode parecer queda do site.
        $origem = $snap['cards']['origem_real_min'] ?? $snap['cards']['origem_min'] ?? null;
        [$estado['trafego'], $evTrafego] = self::trafego($estado['trafego'] ?? [], $origem);
        if ($evTrafego) {
            $eventos[] = $evTrafego;
        }

        $hora = $opcoes['resumo_hora'] ?? 8;
        if ($hora !== null) {
            $local = (new \DateTimeImmutable('@' . $agora))->setTimezone(new \DateTimeZone($opcoes['fuso'] ?? 'America/Sao_Paulo'));
            $hoje = $local->format('Y-m-d');
            if ((int) $local->format('G') >= $hora && ($estado['resumo_dia'] ?? null) !== $hoje) {
                $estado['resumo_dia'] = $hoje;
                $eventos[] = ['tipo' => 'resumo', 'id' => 'resumo', 'titulo' => 'Resumo do dia', 'status' => ResultadoColeta::OK, 'texto' => self::resumoDoDia($snap)];
            }
        }

        return ['estado' => $estado, 'eventos' => $eventos];
    }

    /**
     * Pico: mais que 3× a média (e +150) com pelo menos 200 pedidos/min. Queda: menos de 10% de uma média ≥ 30.
     * Precisa de 2 leituras seguidas para avisar e 3 normais para dar como resolvido.
     *
     * @param array<string,mixed> $t
     * @return array{0:array<string,mixed>,1:?array<string,mixed>}
     */
    private static function trafego(array $t, $valor): array
    {
        if ($valor === null || !is_numeric($valor)) {
            return [$t, null];
        }
        $v = (float) $valor;
        $media = isset($t['media']) ? (float) $t['media'] : $v;
        $pico = $v >= 200 && $v > max(3 * $media, $media + 150);
        $queda = $media >= 30 && $v < 0.1 * $media;
        $t['pico'] = $pico ? ($t['pico'] ?? 0) + 1 : 0;
        $t['queda'] = $queda ? ($t['queda'] ?? 0) + 1 : 0;
        $t['normal'] = (!$pico && !$queda) ? ($t['normal'] ?? 0) + 1 : 0;
        $avisado = $t['avisado'] ?? null;
        $evento = null;
        $fmt = static fn (float $n): string => ResultadoColeta::numero($n);

        if ($t['pico'] >= 2 && $avisado !== 'pico') {
            $t['avisado'] = 'pico';
            $evento = ['tipo' => 'problema', 'id' => 'trafego', 'titulo' => 'Tráfego na origem', 'status' => ResultadoColeta::ALERTA,
                'texto' => 'pico de ' . $fmt($v) . ' pedidos/min (média recente ' . $fmt($media) . ')'];
        } elseif ($t['queda'] >= 2 && $avisado !== 'queda') {
            $t['avisado'] = 'queda';
            $evento = ['tipo' => 'problema', 'id' => 'trafego', 'titulo' => 'Tráfego na origem', 'status' => ResultadoColeta::ALERTA,
                'texto' => 'queda para ' . $fmt($v) . ' pedidos/min (média recente ' . $fmt($media) . ')'];
        } elseif ($avisado && $t['normal'] >= 3) {
            $t['avisado'] = null;
            $evento = ['tipo' => 'resolvido', 'id' => 'trafego', 'titulo' => 'Tráfego na origem', 'status' => ResultadoColeta::OK,
                'texto' => 'voltou ao normal: ' . $fmt($v) . ' pedidos/min'];
        }

        // A média só aprende com minutos normais (um ataque não vira o "novo normal").
        if (!$pico && !$queda) {
            $media += ($v - $media) / 30;
        }
        $t['media'] = round($media, 2);
        return [$t, $evento];
    }

    /** @param array<string,mixed> $snap */
    private static function resumoDoDia(array $snap): string
    {
        $c = $snap['cards']['pecas'] ?? [];
        $partes = [($c['ok'] ?? 0) . ' componentes ok'];
        if (!empty($c['alerta'])) {
            $partes[] = $c['alerta'] . ' em alerta';
        }
        if (!empty($c['critico'])) {
            $partes[] = $c['critico'] . ' críticos';
        }
        $linhas = [implode(' · ', $partes)];
        if (isset($snap['nos']['backup_banco']['resumo'])) {
            $linhas[] = 'Backup: ' . $snap['nos']['backup_banco']['resumo'];
        }
        if (isset($snap['cards']['origem_min'])) {
            $linhas[] = 'Agora: ' . ResultadoColeta::numero((float) $snap['cards']['origem_min']) . ' pedidos/min na origem';
        }
        return implode("\n", $linhas);
    }

    /**
     * Texto final para o Telegram (texto puro, sem formatação).
     *
     * @param list<array<string,mixed>> $eventos
     */
    public static function mensagem(array $eventos, ?string $analise, string $link): string
    {
        $icone = ['problema' => '⚠️', 'piorou' => '🔴', 'melhorou' => '🟡', 'resolvido' => '✅', 'lembrete' => '⏰', 'resumo' => '📋'];
        $rotulo = ['problema' => 'Problema', 'piorou' => 'Piorou', 'melhorou' => 'Melhorou', 'resolvido' => 'Resolvido', 'lembrete' => 'Ainda crítico', 'resumo' => 'Resumo'];
        $temCritico = (bool) array_filter($eventos, static fn ($e) => ($e['status'] ?? '') === ResultadoColeta::CRITICO && $e['tipo'] !== 'resolvido');
        $soResolvido = !array_filter($eventos, static fn ($e) => !in_array($e['tipo'], ['resolvido', 'resumo'], true));

        $linhas = [($temCritico ? '🔴' : ($soResolvido ? '🟢' : '🟠')) . ' EducaTudo · infraestrutura', ''];
        foreach ($eventos as $e) {
            $extra = '';
            if (!empty($e['duracao'])) {
                $extra = ' (' . ($e['tipo'] === 'resolvido' ? 'ficou ' : 'há ') . ResultadoColeta::duracao(max(60, (int) $e['duracao'])) . ')';
            }
            $nivel = $e['tipo'] === 'resolvido' || $e['tipo'] === 'resumo' ? '' : ' [' . ($e['status'] === ResultadoColeta::CRITICO ? 'crítico' : 'alerta') . ']';
            $linhas[] = ($icone[$e['tipo']] ?? '•') . ' ' . ($rotulo[$e['tipo']] ?? $e['tipo']) . ': ' . $e['titulo'] . $nivel . $extra;
            if (trim((string) ($e['texto'] ?? '')) !== '') {
                $linhas[] = '   ' . str_replace("\n", "\n   ", trim((string) $e['texto']));
            }
        }
        if ($analise) {
            $linhas[] = '';
            $linhas[] = '🤖 Análise: ' . trim($analise);
        }
        $linhas[] = '';
        $linhas[] = $link;
        return implode("\n", $linhas);
    }

    /** Eventos que merecem a análise da IA. */
    public static function pedeAnalise(array $eventos): bool
    {
        // Consulta lenta e erro de log já chegam explicados (e não mandamos texto de log para a IA).
        return (bool) array_filter($eventos, static fn ($e) => in_array($e['tipo'], ['problema', 'piorou'], true)
            && !in_array($e['id'] ?? '', ['consulta_lenta', 'log'], true));
    }
}
