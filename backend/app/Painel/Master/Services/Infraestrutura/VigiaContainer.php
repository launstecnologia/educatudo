<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Decide, no host, se a falha do "docker exec" do vigia é queda de verdade ou só um deploy
 * recriando o container. Regras:
 *  - uma falha sozinha nunca avisa (o deploy derruba o exec por alguns segundos);
 *  - 2 falhas seguidas avisam, exceto se o container acabou de subir (deploy em andamento);
 *  - 5 falhas seguidas avisam sempre (container reiniciando em loop);
 *  - no máximo um aviso a cada 30 min; quando volta depois de um aviso, manda "voltou".
 */
final class VigiaContainer
{
    public const FALHAS_PARA_AVISAR = 2;
    public const FALHAS_SEMPRE = 5;
    public const RECEM_INICIADO = 180;
    public const INTERVALO_AVISO = 1800;

    /**
     * @param array<string,mixed> $estado estado anterior (infra_vigia_host.json)
     * @param int|null $iniciadoHa segundos desde que o container subiu (null = parado/desconhecido)
     * @return array{estado: array<string,mixed>, mensagem: ?string, log: ?string}
     */
    public static function decidir(array $estado, bool $ok, int $codigo, ?int $iniciadoHa, string $container, int $agora): array
    {
        $falhas = (int) ($estado['falhas'] ?? 0);
        $desde = (int) ($estado['falha_desde'] ?? 0);

        if ($ok) {
            if ($falhas === 0) {
                return ['estado' => $estado, 'mensagem' => null, 'log' => null];
            }
            $avisou = !empty($estado['avisou_queda']);
            $novo = ['avisado_em' => (int) ($estado['avisado_em'] ?? 0)];
            $min = max(1, (int) round(($agora - $desde) / 60));
            return [
                'estado' => $novo,
                'mensagem' => $avisou ? "✅ EducaTudo · infraestrutura\n\n✅ Resolvido: o container do PHP ({$container}) voltou a responder ao vigia (ficou cerca de {$min} min fora)." : null,
                'log' => 'container voltou a responder após ' . $falhas . ' falha(s)' . ($avisou ? '; aviso de volta enviado' : ' (provável deploy; sem aviso)'),
            ];
        }

        $falhas++;
        $desde = $desde ?: $agora;
        $estado['falhas'] = $falhas;
        $estado['falha_desde'] = $desde;

        $recem = $iniciadoHa !== null && $iniciadoHa < self::RECEM_INICIADO;
        $deveAvisar = $falhas >= self::FALHAS_SEMPRE || ($falhas >= self::FALHAS_PARA_AVISAR && !$recem);
        $podeAvisar = $agora - (int) ($estado['avisado_em'] ?? 0) >= self::INTERVALO_AVISO;

        if (!$deveAvisar || !$podeAvisar) {
            $motivo = !$deveAvisar ? ($recem ? 'container recém-iniciado, provável deploy' : 'aguardando confirmar') : 'já avisado há pouco';
            return ['estado' => $estado, 'mensagem' => null, 'log' => "container sem resposta (código {$codigo}, falha {$falhas}); sem aviso: {$motivo}"];
        }

        $min = max(1, (int) round(($agora - $desde) / 60));
        $situacao = $iniciadoHa === null ? 'está parado' : ($recem ? 'está reiniciando sem parar' : 'está de pé mas não responde');
        $estado['avisado_em'] = $agora;
        $estado['avisou_queda'] = true;
        return [
            'estado' => $estado,
            'mensagem' => "🔴 EducaTudo · infraestrutura\n\n🔴 Problema: o container do PHP ({$container}) não responde ao vigia há cerca de {$min} min ({$falhas} tentativas, código {$codigo}); ele {$situacao}.\n   O site pode estar fora do ar. Verifique na VM: docker ps",
            'log' => "container sem resposta (código {$codigo}, falha {$falhas})",
        ];
    }

    /** Segundos desde que o container subiu, pelo "docker inspect"; null se parado ou ilegível. */
    public static function iniciadoHa(string $saidaInspect, int $agora): ?int
    {
        $partes = preg_split('/\s+/', trim($saidaInspect));
        if (count($partes) < 2 || $partes[0] !== 'true') {
            return null;
        }
        $t = strtotime(preg_replace('/\.\d+/', '', $partes[1]));
        return $t ? max(0, $agora - $t) : null;
    }
}
