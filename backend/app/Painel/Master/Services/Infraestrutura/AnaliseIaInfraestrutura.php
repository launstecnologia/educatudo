<?php

namespace App\Painel\Master\Services\Infraestrutura;

use App\Agentes\ModeloIA;

/**
 * Explica em poucas linhas o que o vigia detectou (causa provável e o que olhar primeiro).
 *
 * Só é chamada quando há problema novo ou piora, então o custo fica baixo.
 * Qualquer falha devolve null: o aviso sai mesmo sem análise.
 *
 * .env: INFRA_VIGIA_IA=false desliga; INFRA_VIGIA_MODELO troca o modelo (padrão gpt-5.6-luna).
 */
final class AnaliseIaInfraestrutura
{
    private const URL = 'https://api.openai.com/v1/chat/completions';

    /**
     * @param list<array<string,mixed>> $eventos
     * @param array<string,mixed> $snap
     */
    public static function analisar(array $eventos, array $snap): ?string
    {
        if (strtolower(SuporteInfraestrutura::env('INFRA_VIGIA_IA', 'true')) === 'false') {
            return null;
        }
        try {
            $chave = (new \App\Infra\Services\OpenAIService())->getOpenAIApiKey();
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_string($chave) || $chave === '' || $chave === 'sk-test-key-not-configured') {
            return null;
        }

        $modelo = SuporteInfraestrutura::env('INFRA_VIGIA_MODELO', 'gpt-5.6-luna');
        $corpo = [
            'model' => $modelo,
            'messages' => [
                ['role' => 'system', 'content' => 'Você é o SRE de plantão da plataforma EducaTudo (PHP-FPM + Nginx numa VM da Oracle Cloud, '
                    . 'MySQL HeatWave gerenciado, Redis, Cloudflare na frente, arquivos e backup no AWS S3). '
                    . 'Recebe os eventos detectados e o retrato atual da infraestrutura. Responda em português do Brasil, '
                    . 'texto puro sem markdown, no máximo 4 frases curtas: o que provavelmente está acontecendo, '
                    . 'se há relação entre os eventos e o primeiro passo para verificar. Não invente números que não estão nos dados.'],
                ['role' => 'user', 'content' => self::contexto($eventos, $snap)],
            ],
        ];
        $tokens = ModeloIA::orcamentoTokens($modelo, 400);
        if (ModeloIA::exigeMaxCompletionTokens($modelo)) {
            $corpo['max_completion_tokens'] = $tokens;
        } else {
            $corpo['max_tokens'] = $tokens;
            $corpo['temperature'] = 0.2;
        }

        $r = SuporteInfraestrutura::http('POST', self::URL, [
            'Authorization: Bearer ' . $chave,
            'Content-Type: application/json',
        ], (string) json_encode($corpo, JSON_UNESCAPED_UNICODE), 45);
        if ($r['erro'] !== null || $r['status'] !== 200) {
            error_log('[VigiaInfraestrutura] análise da IA falhou: ' . ($r['erro'] ?? ('HTTP ' . $r['status'])));
            return null;
        }
        $texto = json_decode($r['corpo'], true)['choices'][0]['message']['content'] ?? null;
        if (!is_string($texto) || trim($texto) === '') {
            return null;
        }
        return mb_substr(trim($texto), 0, 900);
    }

    /**
     * Só o necessário: peças com problema em detalhe, as demais em uma linha, e a série recente.
     *
     * @param list<array<string,mixed>> $eventos
     * @param array<string,mixed> $snap
     */
    private static function contexto(array $eventos, array $snap): string
    {
        $linhas = ['EVENTOS:'];
        foreach ($eventos as $e) {
            $linhas[] = '- ' . $e['tipo'] . ' · ' . $e['titulo'] . ' · ' . $e['status'] . ' · ' . ($e['texto'] ?? '');
        }
        $linhas[] = '';
        $linhas[] = 'COMPONENTES AGORA:';
        $comProblema = array_column($eventos, 'id');
        foreach ($snap['nos'] ?? [] as $id => $n) {
            $linhas[] = '- ' . ($n['titulo'] ?? $id) . ': ' . ($n['status'] ?? '?') . ' · ' . ($n['resumo'] ?? '');
            if (in_array($id, $comProblema, true)) {
                if (!empty($n['mensagem'])) {
                    $linhas[] = '    mensagem: ' . $n['mensagem'];
                }
                foreach (array_slice($n['linhas'] ?? [], 0, 14) as $l) {
                    $linhas[] = '    ' . ($l[0] ?? '') . ': ' . ($l[1] ?? '');
                }
            }
        }
        $hist = array_slice($snap['historico'] ?? [], -30);
        if ($hist) {
            $linhas[] = '';
            $linhas[] = 'SÉRIE RECENTE (pedidos/min na origem · queries/s, pontos a cada 5 s):';
            $linhas[] = implode(' ', array_map(static fn ($h) => ($h['origem'] ?? '-') . '·' . ($h['qps'] ?? '-'), $hist));
        }
        return implode("\n", $linhas);
    }
}
