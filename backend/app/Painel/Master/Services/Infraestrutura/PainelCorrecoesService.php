<?php

namespace App\Painel\Master\Services\Infraestrutura;

/**
 * Painel "Telegram e correções" do mapa de infraestrutura.
 *
 * Junta duas fontes que já ficam no servidor, em storage/cache:
 *  - infra_vigia.json: avisos que o vigia mandou no Telegram (problema, resolvido, resumo…);
 *  - infra_correcoes.json: propostas da rotina de correções (publicadas pelo Mac do Lucas
 *    via ~/.educatudo-correcoes/publicar.sh), com status e histórico.
 * Só lê arquivos; nada de banco.
 */
final class PainelCorrecoesService
{
    public const MAX_AVISOS = 30;
    public const MAX_HISTORICO = 25;

    public const STATUS = [
        'pendente' => ['Aguardando seu ok', 'alerta'],
        'aprovada' => ['Subindo', 'info'],
        'no_ar' => ['No ar · conferindo', 'info'],
        'verificada' => ['Resolvida', 'ok'],
        'nao_melhorou' => ['Não melhorou', 'ruim'],
        'recusada' => ['Descartada', ''],
        'expirada' => ['Expirou', ''],
        'falhou' => ['Falhou', 'ruim'],
        'revertida' => ['Revertida', 'ruim'],
    ];

    public static function ler(string $basePath, int $agora): array
    {
        $vigia = self::json($basePath . '/storage/cache/infra_vigia.json');
        $correcoes = self::json($basePath . '/storage/cache/infra_correcoes.json');
        return self::montar($vigia, $correcoes, $agora);
    }

    /**
     * @param array<string,mixed> $vigia
     * @param array<string,mixed> $correcoes
     */
    public static function montar(array $vigia, array $correcoes, int $agora): array
    {
        $avisos = array_slice(array_reverse(array_values($vigia['avisos'] ?? [])), 0, self::MAX_AVISOS);
        $avisos = array_map(static fn ($a) => [
            't' => (int) ($a['t'] ?? 0),
            'tipo' => (string) ($a['tipo'] ?? ''),
            'titulo' => (string) ($a['titulo'] ?? ''),
            'status' => (string) ($a['status'] ?? ''),
            'texto' => mb_substr((string) ($a['texto'] ?? ''), 0, 200),
            'enviado' => !empty($a['enviado']),
        ], $avisos);

        $itens = [];
        $contagem = [];
        foreach ($correcoes['propostas'] ?? [] as $p) {
            $status = (string) ($p['status'] ?? '');
            [$rotulo, $classe] = self::STATUS[$status] ?? [$status, ''];
            $contagem[$status] = ($contagem[$status] ?? 0) + 1;
            $itens[] = [
                'id' => (int) ($p['id'] ?? 0),
                'tipo' => ($p['tipo'] ?? '') === 'migration' ? 'migration' : 'codigo',
                'titulo' => (string) ($p['titulo'] ?? ''),
                'escola' => (string) ($p['escola'] ?? ''),
                'status' => $status,
                'status_rotulo' => $rotulo,
                'status_classe' => $classe,
                'criado_em' => self::ts($p['criado_em'] ?? null),
                'deploy_em' => self::ts($p['deploy_em'] ?? null),
                'verificar_em' => self::ts($p['verificar_em'] ?? null),
                'resultado' => is_string($p['resultado'] ?? null) ? mb_substr($p['resultado'], 0, 200) : null,
                'commit' => preg_match('/^[0-9a-f]{7,40}$/', (string) ($p['commit'] ?? '')) ? substr((string) $p['commit'], 0, 8) : null,
            ];
        }
        usort($itens, static fn ($a, $b) => $b['id'] <=> $a['id']);

        $publicado = (int) ($correcoes['publicado_em'] ?? 0);
        return [
            'gerado_em' => $agora,
            'vigia' => [
                'rodou_em' => (int) ($vigia['rodou_em'] ?? 0) ?: null,
                'componentes' => count($vigia['nos'] ?? []),
            ],
            'avisos' => $avisos,
            'correcoes' => [
                'publicado_em' => $publicado ?: null,
                'atrasado' => $publicado > 0 && $agora - $publicado > 86400 * 2,
                'resumo' => [
                    'aguardando' => $contagem['pendente'] ?? 0,
                    'em_andamento' => ($contagem['aprovada'] ?? 0) + ($contagem['no_ar'] ?? 0),
                    'resolvidas' => $contagem['verificada'] ?? 0,
                    'problemas' => ($contagem['falhou'] ?? 0) + ($contagem['revertida'] ?? 0) + ($contagem['nao_melhorou'] ?? 0),
                ],
                'itens' => $itens,
                'historico' => array_slice(array_reverse(array_values(array_filter(
                    array_map('strval', $correcoes['historico'] ?? []),
                    static fn ($l) => trim($l) !== ''
                ))), 0, self::MAX_HISTORICO),
            ],
        ];
    }

    private static function ts($valor): ?int
    {
        if (!is_string($valor) || $valor === '') {
            return null;
        }
        $t = strtotime($valor);
        return $t ?: null;
    }

    /** @return array<string,mixed> */
    private static function json(string $arquivo): array
    {
        if (!is_file($arquivo)) {
            return [];
        }
        $d = json_decode((string) @file_get_contents($arquivo), true);
        return is_array($d) ? $d : [];
    }
}
