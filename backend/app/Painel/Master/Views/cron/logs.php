<?php
$job = $job ?? [];
$historico = $historico ?? null; // null = tabela de histórico ainda não existe
$log = $log ?? ['existe' => false, 'linhas' => [], 'caminho' => null];

$e = static fn ($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');

$fmtDt = static function ($dt): string {
    $dt = trim((string) $dt);
    if ($dt === '') {
        return '—';
    }
    $ts = strtotime($dt);
    return $ts ? date('d/m/Y H:i:s', $ts) : $dt;
};

$duracao = static function (?string $inicio, ?string $fim): string {
    if (empty($inicio) || empty($fim)) {
        return '—';
    }
    $seg = strtotime($fim) - strtotime($inicio);
    if ($seg < 0) {
        return '—';
    }
    if ($seg < 60) {
        return $seg . 's';
    }
    return (int) floor($seg / 60) . 'min ' . ($seg % 60) . 's';
};

$badgeStatus = static function (?string $status): string {
    $map = [
        'rodando' => 'bg-blue-100 text-blue-800',
        'ok' => 'bg-emerald-100 text-emerald-800',
        'erro' => 'bg-red-100 text-red-800',
        'timeout' => 'bg-orange-100 text-orange-800',
    ];
    if ($status === null || $status === '') {
        return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600">nunca rodou</span>';
    }
    $cls = $map[$status] ?? 'bg-slate-100 text-slate-700';
    return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ' . $cls . '">'
        . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . '</span>';
};

$badgeMotivo = static function (?string $motivo): string {
    $manual = $motivo === 'manual';
    $cls = $manual ? 'bg-violet-100 text-violet-800' : 'bg-slate-100 text-slate-700';
    return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ' . $cls . '">'
        . ($manual ? 'manual' : 'agendado') . '</span>';
};
?>

<div class="mb-4">
    <a href="<?= URL ?>/master/crons" class="text-sm text-blue-700 hover:underline">← Voltar para Crons</a>
</div>

<div class="mb-6">
    <h1 class="text-2xl font-bold text-slate-900"><?= $e($job['nome'] ?? '') ?></h1>
    <p class="text-sm font-mono text-slate-500 mt-1"><?= $e($job['script'] ?? '') ?></p>
    <p class="text-sm text-slate-600 mt-2">
        Último status: <?= $badgeStatus($job['ultimo_status'] ?? null) ?>
        <?php if (!empty($job['expressao'])): ?>
            <span class="ml-2 font-mono text-xs text-slate-500"><?= $e($job['expressao']) ?></span>
        <?php endif; ?>
    </p>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 mb-6">
    <div class="px-5 py-4 border-b border-slate-200">
        <h2 class="text-base font-semibold text-slate-900">Execuções</h2>
        <p class="text-xs text-slate-500 mt-1">Uma linha por disparo: quando começou, quando terminou e como acabou. Mostra as últimas 30.</p>
    </div>

    <?php if ($historico === null): ?>
        <div class="px-5 py-8 text-sm text-amber-900">
            O histórico ainda não existe no master. Rode a migration <code class="bg-amber-100 px-1 rounded">2026_12_06_cron_jobs_execucoes_master.sql</code> em Migrations.
        </div>
    <?php elseif ($historico === []): ?>
        <div class="px-5 py-8 text-center text-sm text-slate-500">
            Nenhuma execução registrada ainda. Use "Executar agora" ou espere o próximo horário.
        </div>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50">
                <tr class="text-left text-xs font-medium text-slate-500 uppercase tracking-wide">
                    <th class="px-4 py-3">Início</th>
                    <th class="px-4 py-3">Fim</th>
                    <th class="px-4 py-3">Duração</th>
                    <th class="px-4 py-3">Disparo</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Código</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
            <?php foreach ($historico as $execucao): ?>
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 whitespace-nowrap text-slate-900"><?= $e($fmtDt($execucao['inicio'])) ?></td>
                    <td class="px-4 py-3 whitespace-nowrap text-slate-600"><?= $e($fmtDt($execucao['fim'])) ?></td>
                    <td class="px-4 py-3 whitespace-nowrap text-slate-600"><?= $e($duracao($execucao['inicio'], $execucao['fim'])) ?></td>
                    <td class="px-4 py-3"><?= $badgeMotivo($execucao['motivo'] ?? null) ?></td>
                    <td class="px-4 py-3"><?= $badgeStatus($execucao['status'] ?? null) ?></td>
                    <td class="px-4 py-3 font-mono text-xs text-slate-600"><?= $execucao['codigo_saida'] !== null ? (int) $execucao['codigo_saida'] : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200">
    <div class="px-5 py-4 border-b border-slate-200">
        <h2 class="text-base font-semibold text-slate-900">Saída do script</h2>
        <p class="text-xs text-slate-500 mt-1">
            Últimas 200 linhas de
            <code class="bg-slate-100 px-1 rounded">storage/logs/<?= $e(basename((string) ($log['caminho'] ?? '')) ?: 'cron_<nome>.log') ?></code>.
            Tudo que o script imprime (echo, erros) cai aqui. O histórico acima diz se terminou bem.
        </p>
    </div>
    <?php if (!$log['existe']): ?>
        <div class="px-5 py-8 text-center text-sm text-slate-500">
            Nenhum log ainda. O arquivo é criado na primeira execução do script.
        </div>
    <?php elseif ($log['linhas'] === []): ?>
        <div class="px-5 py-8 text-center text-sm text-slate-500">O log existe, mas está vazio.</div>
    <?php else: ?>
        <div class="p-4">
            <pre class="bg-slate-900 text-white text-xs rounded-lg p-4 overflow-auto max-h-96 whitespace-pre-wrap break-words"><?= $e(implode("\n", $log['linhas'])) ?></pre>
        </div>
    <?php endif; ?>
</div>
