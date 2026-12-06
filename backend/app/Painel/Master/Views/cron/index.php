<?php
use App\Infra\Services\CronExpressao;

$jobs = $jobs ?? [];
$tabelaOk = !empty($tabela_ok);
$scriptsDisponiveis = $scripts_disponiveis ?? [];
$csrf_token = $csrf_token ?? ($_SESSION['csrf_token'] ?? '');

$e = static fn ($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');

$fmtDt = static function ($dt): string {
    $dt = trim((string) $dt);
    if ($dt === '') {
        return '—';
    }
    $ts = strtotime($dt);
    return $ts ? date('d/m H:i', $ts) : $dt;
};

$duracao = static function (?string $inicio, ?string $fim): string {
    if (empty($inicio) || empty($fim)) {
        return '';
    }
    $seg = strtotime($fim) - strtotime($inicio);
    if ($seg < 0) {
        return '';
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

// Resumo do topo
$totalJobs = count($jobs);
$totalLigados = count(array_filter($jobs, static fn ($j) => !empty($j['ativo'])));
$totalComErro = count(array_filter($jobs, static fn ($j) => in_array($j['ultimo_status'] ?? '', ['erro', 'timeout'], true)));
$totalRodando = count(array_filter($jobs, static fn ($j) => ($j['ultimo_status'] ?? '') === 'rodando'));
?>

<div class="flex flex-wrap items-start justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Crons</h1>
        <p class="text-sm text-slate-600 mt-1">Horários, estado e execução dos scripts de cron da plataforma.</p>
    </div>
</div>

<?php if (!empty($_SESSION['flash_success'])): ?>
<div class="mb-4 px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900 text-sm">
    <?= $e($_SESSION['flash_success']) ?>
</div>
<?php unset($_SESSION['flash_success']); endif; ?>

<?php if (!empty($_SESSION['flash_error'])): ?>
<div class="mb-4 px-4 py-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm">
    <?= $e($_SESSION['flash_error']) ?>
</div>
<?php unset($_SESSION['flash_error']); endif; ?>

<?php if (!$tabelaOk): ?>
<div class="mb-4 px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-950 text-sm">
    A tabela <code class="bg-amber-100 px-1 rounded">cron_jobs</code> ainda não existe no master. Rode a migration <code class="bg-amber-100 px-1 rounded">2026_12_06_cron_jobs_master.sql</code> em Migrations.
</div>
<?php endif; ?>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-sm text-slate-500">Crons</p>
        <p class="text-2xl font-bold text-slate-900 mt-1"><?= $totalJobs ?></p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-sm text-slate-500">Ligados</p>
        <p class="text-2xl font-bold text-emerald-600 mt-1"><?= $totalLigados ?></p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-sm text-slate-500">Com erro na última execução</p>
        <p class="text-2xl font-bold mt-1 <?= $totalComErro > 0 ? 'text-red-600' : 'text-slate-900' ?>"><?= $totalComErro ?></p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-sm text-slate-500">Rodando agora</p>
        <p class="text-2xl font-bold text-blue-600 mt-1"><?= $totalRodando ?></p>
    </div>
</div>

<details class="mb-6 bg-white rounded-xl border border-slate-200 shadow-sm">
    <summary class="cursor-pointer px-5 py-4 text-sm font-semibold text-slate-900">Como funciona</summary>
    <div class="px-5 pb-5 text-sm text-slate-700">
        <p>O servidor tem <strong>um único cron</strong>, que roda a cada minuto e dispara os scripts ligados que estão no horário, ou que foram pedidos em "Executar agora".</p>
        <pre class="mt-3 bg-slate-900 text-white text-xs rounded-lg p-3 overflow-x-auto">* * * * * /usr/bin/php /caminho/projeto/backend/cron/executar_agendados.php &gt;&gt; /caminho/projeto/backend/storage/logs/executar_agendados.log 2&gt;&amp;1</pre>
        <p class="mt-3 text-xs text-slate-500">Expressão com 5 campos (minuto hora dia mês dia-da-semana), fuso America/Sao_Paulo. Ex.: <code class="bg-slate-100 px-1 rounded">0 9 * * *</code> = todo dia às 09:00. Sem expressão, o script só roda por "Executar agora".</p>
    </div>
</details>

<details class="mb-6 bg-white rounded-xl border border-slate-200 shadow-sm">
    <summary class="cursor-pointer px-5 py-4 text-sm font-semibold text-slate-900">+ Adicionar cron</summary>
    <div class="px-5 pb-5">
        <?php if (empty($scriptsDisponiveis)): ?>
            <p class="text-sm text-slate-600">Todos os scripts de cron já estão cadastrados.</p>
        <?php else: ?>
        <p class="text-xs text-slate-500 mb-4">Lista os scripts de <code class="bg-slate-100 px-1 rounded">backend/cron</code> que ainda não têm agendamento. O cadastro novo fica desligado, a menos que você marque "Ligar ao cadastrar".</p>
        <form method="post" action="<?= URL ?>/master/crons/adicionar" class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <input type="hidden" name="_token" value="<?= $e($csrf_token) ?>">
            <label class="text-xs font-medium text-slate-700">Script
                <select name="script" required class="mt-1 w-full font-mono text-xs border border-slate-300 rounded-lg px-2 py-2">
                    <?php foreach ($scriptsDisponiveis as $arquivo): ?>
                    <option value="<?= $e($arquivo) ?>"><?= $e($arquivo) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="text-xs font-medium text-slate-700">Nome
                <input type="text" name="nome" required maxlength="120" class="mt-1 w-full text-sm border border-slate-300 rounded-lg px-2 py-2">
            </label>
            <label class="text-xs font-medium text-slate-700 md:col-span-2">Descrição
                <input type="text" name="descricao" maxlength="255" class="mt-1 w-full text-sm border border-slate-300 rounded-lg px-2 py-2">
            </label>
            <label class="text-xs font-medium text-slate-700">Expressão
                <input type="text" name="expressao" maxlength="60" placeholder="ex.: 0 9 * * * (vazio = só manual)"
                       class="mt-1 w-full font-mono text-xs border border-slate-300 rounded-lg px-2 py-2">
            </label>
            <label class="text-xs font-medium text-slate-700">Timeout (min)
                <input type="number" name="timeout_min" min="1" max="1440" value="30"
                       class="mt-1 w-full text-sm border border-slate-300 rounded-lg px-2 py-2">
            </label>
            <div class="md:col-span-2 flex flex-wrap items-center justify-between gap-3">
                <label class="text-xs text-slate-700 flex items-center gap-2">
                    <input type="checkbox" name="ligar" value="1" class="rounded border-slate-300">
                    Ligar ao cadastrar
                </label>
                <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium hover:bg-blue-700">Adicionar cron</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</details>

<?php if (empty($jobs)): ?>
<div class="bg-white rounded-xl border border-slate-200 shadow-sm px-5 py-10 text-center text-sm text-slate-500">
    Nenhum cron cadastrado.
</div>
<?php else: ?>
<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50">
            <tr class="text-left text-xs font-medium text-slate-500 uppercase tracking-wide">
                <th class="px-4 py-3">Cron</th>
                <th class="px-4 py-3">Agendamento</th>
                <th class="px-4 py-3">Última execução</th>
                <th class="px-4 py-3">Estado</th>
                <th class="px-4 py-3">Ações</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($jobs as $job): ?>
            <?php
            $id = (int) $job['id'];
            $ativo = !empty($job['ativo']);
            $expressao = (string) ($job['expressao'] ?? '');
            $descricaoAgenda = $expressao !== '' ? CronExpressao::descrever($expressao) : null;
            $status = $job['ultimo_status'] ?? null;
            ?>
            <tr class="align-top hover:bg-slate-50">
                <td class="px-4 py-4 min-w-[220px]">
                    <p class="font-semibold text-slate-900"><?= $e($job['nome']) ?></p>
                    <p class="text-xs font-mono text-slate-500 mt-0.5"><?= $e($job['script']) ?></p>
                    <?php if (!empty($job['descricao'])): ?>
                    <p class="text-xs text-slate-500 mt-1"><?= $e($job['descricao']) ?></p>
                    <?php endif; ?>
                </td>

                <td class="px-4 py-4 w-72">
                    <form method="post" action="<?= URL ?>/master/crons/<?= $id ?>/salvar" class="flex flex-col gap-2">
                        <input type="hidden" name="_token" value="<?= $e($csrf_token) ?>">
                        <label class="block text-xs text-slate-500">Expressão
                            <input type="text" name="expressao" value="<?= $e($expressao) ?>"
                                   placeholder="sem agendamento" maxlength="60"
                                   class="mt-1 block w-full font-mono text-xs border border-slate-300 rounded-lg px-2 py-1.5">
                        </label>
                        <div class="flex items-end gap-2">
                            <label class="block flex-1 text-xs text-slate-500">Timeout (min)
                                <input type="number" name="timeout_min" min="1" max="1440" value="<?= (int) $job['timeout_min'] ?>"
                                       class="mt-1 block w-full text-xs border border-slate-300 rounded-lg px-2 py-1.5">
                            </label>
                            <button type="submit" class="px-4 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-medium hover:bg-blue-700">Salvar</button>
                        </div>
                    </form>

                    <?php if (!empty($job['expressao_erro'])): ?>
                    <p class="text-xs text-red-700 mt-2"><?= $e($job['expressao_erro']) ?></p>
                    <?php elseif ($expressao === ''): ?>
                    <p class="text-xs text-slate-500 mt-2">Sem agendamento: roda só por "Executar agora".</p>
                    <?php else: ?>
                    <p class="text-xs text-slate-700 mt-2">
                        <?= $e($descricaoAgenda ?? 'Expressão personalizada') ?>
                        <?php if ($ativo && !empty($job['proxima'])): ?>
                            <span class="text-slate-500">· próxima <strong class="text-slate-700"><?= $e($fmtDt($job['proxima'])) ?></strong></span>
                        <?php elseif (!$ativo): ?>
                            <span class="text-slate-500">· desligado, não roda</span>
                        <?php endif; ?>
                    </p>
                    <?php endif; ?>
                </td>

                <td class="px-4 py-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <?= $badgeStatus($status) ?>
                        <?php if (!empty($job['rodando_ha_muito'])): ?>
                        <span class="text-xs text-orange-700">parece interrompido</span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($job['ultimo_inicio'])): ?>
                    <p class="text-xs text-slate-600 mt-2">
                        <?= $e($fmtDt($job['ultimo_inicio'])) ?>
                        <?php if (!empty($job['ultimo_fim'])): ?>
                            · <?= $e($duracao($job['ultimo_inicio'], $job['ultimo_fim'])) ?>
                        <?php endif; ?>
                    </p>
                    <?php endif; ?>
                    <?php if ($status === 'erro' && $job['ultimo_codigo_saida'] !== null): ?>
                    <p class="text-xs text-red-700 mt-1">código de saída <?= (int) $job['ultimo_codigo_saida'] ?>, veja o log do script</p>
                    <?php endif; ?>
                    <?php if (!empty($job['solicitado_em'])): ?>
                    <p class="text-xs text-blue-700 mt-1">execução pedida às <?= $e($fmtDt($job['solicitado_em'])) ?></p>
                    <?php if (($job['pedido_pendente_min'] ?? 0) >= 3): ?>
                    <p class="text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-2 py-1.5 mt-2">
                        Pendente há <?= (int) $job['pedido_pendente_min'] ?> min e ainda não rodou. Confira se o <code class="bg-amber-100 px-1 rounded">executar_agendados.php</code> está no crontab do servidor (roda a cada minuto).
                    </p>
                    <?php endif; ?>
                    <?php endif; ?>
                </td>

                <td class="px-4 py-4 whitespace-nowrap">
                    <form method="post" action="<?= URL ?>/master/crons/<?= $id ?>/alternar">
                        <input type="hidden" name="_token" value="<?= $e($csrf_token) ?>">
                        <?php if ($ativo): ?>
                        <button type="submit" title="Clique para desligar"
                                class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-medium hover:bg-emerald-100">
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span> Ligado
                        </button>
                        <?php else: ?>
                        <button type="submit" title="Clique para ligar"
                                class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-slate-100 border border-slate-300 text-slate-600 text-xs font-medium hover:bg-slate-200">
                            <span class="h-2 w-2 rounded-full bg-slate-400"></span> Desligado
                        </button>
                        <?php endif; ?>
                    </form>
                </td>

                <td class="px-4 py-4 w-36">
                    <div class="flex flex-col gap-2">
                        <form method="post" action="<?= URL ?>/master/crons/<?= $id ?>/executar">
                            <input type="hidden" name="_token" value="<?= $e($csrf_token) ?>">
                            <button type="submit" <?= $ativo ? '' : 'disabled' ?>
                                    class="block w-full text-center px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 text-xs font-medium <?= $ativo ? 'hover:bg-slate-50' : 'opacity-50 cursor-not-allowed' ?>">
                                Executar agora
                            </button>
                        </form>
                        <a href="<?= URL ?>/master/crons/<?= $id ?>/logs"
                           class="block w-full text-center px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 text-blue-700 text-xs font-medium hover:bg-blue-100">Ver logs</a>
                        <form method="post" action="<?= URL ?>/master/crons/<?= $id ?>/excluir"
                              onsubmit="return confirm(<?= $e(json_encode("Excluir o agendamento de " . $job['nome'] . "?\n\nO arquivo " . $job['script'] . " continua no servidor e pode ser cadastrado de novo. O histórico de execuções dele também será apagado.", JSON_UNESCAPED_UNICODE)) ?>);">
                            <input type="hidden" name="_token" value="<?= $e($csrf_token) ?>">
                            <button type="submit"
                                    class="block w-full text-center px-3 py-1.5 rounded-lg border border-red-200 bg-white text-red-700 text-xs font-medium hover:bg-red-50">Excluir</button>
                        </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
