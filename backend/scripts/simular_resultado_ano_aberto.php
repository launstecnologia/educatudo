<?php

/**
 * Lista, sem gravar, quem mudaria no ano aberto se a nota final, a situação
 * ou a frequência passassem a sair da regra.
 *
 * Só leitura. O Lucas roda numa cópia do banco de produção e revisa antes do deploy.
 * A escola de slug colag (boletim-colag) é pulada: é outro tipo de avaliação.
 *
 * Uso, a partir de backend/:
 *   php scripts/simular_resultado_ano_aberto.php 2020
 */

require_once __DIR__ . '/../app/Core/cron_multi_tenant_helper.php';

$ano = (int) ($argv[1] ?? 0);
if ($ano < 2000) {
    fwrite(STDERR, "Informe o ano letivo. Ex.: php scripts/simular_resultado_ano_aberto.php 2020\n");
    exit(1);
}

fwrite(STDOUT, "escola\tslug\tturma_id\tturma\tano\tgrupo\taluno_id\taluno\tcomponente\tcampo\tde\tpara\n");

// O .env de produção no CLI não marca MULTI_TENANT. O segundo argumento
// percorre cada escola ativa e não consulta turma no banco master.
CronMultiTenantHelper::run(function (?int $escolaId) use ($ano): void {
    $nome = 'escola';
    $slug = '';
    if ($escolaId !== null && $escolaId > 0) {
        try {
            $st = \App\Core\Database::createMasterPdo()->prepare('SELECT nome, slug FROM escolas WHERE id = :id');
            $st->execute(['id' => $escolaId]);
            $escola = $st->fetch(\PDO::FETCH_ASSOC) ?: [];
            $nome = (string) ($escola['nome'] ?? $nome);
            $slug = strtolower(trim((string) ($escola['slug'] ?? '')));
        } catch (\Throwable $e) {
            fwrite(STDERR, "Escola {$escolaId}: " . $e->getMessage() . "\n");
            return;
        }
    }
    if ($slug === 'colag' || str_contains($slug, 'colag')) {
        fwrite(STDOUT, "{$nome}\t{$slug}\t\t\t{$ano}\tpulada\t\t\t\t\tboletim-colag\n");
        return;
    }
    try {
        $db = \App\Core\Database::getInstance();
        $turmas = $db->fetchAll(
            'SELECT DISTINCT t.id, t.nome
               FROM turmas t
               INNER JOIN matricula m ON m.turma_id = t.id
               INNER JOIN ano_letivo al ON al.id = m.ano_letivo_id
              WHERE al.ano = :ano',
            ['ano' => $ano]
        ) ?: [];
        $svc = new \App\Modulos\Fechamento\Services\ResultadoHomologacaoService();
        foreach ($turmas as $turma) {
            $turmaId = (int) ($turma['id'] ?? 0);
            if ($turmaId <= 0) {
                continue;
            }
            $diff = $svc->simularAnoAberto($turmaId, $ano);
            foreach (['abertas' => 'aberta', 'homologadas' => 'homologada'] as $chave => $grupo) {
                foreach ($diff[$chave] ?? [] as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $linha = [
                        $nome,
                        $slug,
                        (string) $turmaId,
                        (string) ($turma['nome'] ?? ''),
                        (string) $ano,
                        $grupo,
                        (string) ($item['aluno_id'] ?? ''),
                        (string) ($item['aluno'] ?? ''),
                        (string) ($item['componente'] ?? ''),
                        (string) ($item['campo'] ?? ''),
                        (string) ($item['de'] ?? ''),
                        (string) ($item['para'] ?? ''),
                    ];
                    fwrite(STDOUT, implode("\t", array_map(static fn ($v) => str_replace(["\t", "\n"], ' ', $v), $linha)) . "\n");
                }
            }
        }
    } catch (\Throwable $e) {
        fwrite(STDERR, "{$nome}: " . $e->getMessage() . "\n");
    }
}, true);
