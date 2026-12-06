<?php
$jobs = $jobs ?? [];
$tabelaOk = !empty($tabela_ok);
$csrf_token = $csrf_token ?? ($_SESSION['csrf_token'] ?? '');

$fmtDt = static function ($dt): string {
    $dt = trim((string) $dt);
    if ($dt === '') {
        return '—';
    }
    $ts = strtotime($dt);
    return $ts ? date('d/m/Y H:i', $ts) : $dt;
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

$badge = static function (?string $status): string {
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
        . htmlspecialchars($status) . '</span>';
};
?>

<div class="mb-6">
    <h1 class="text-2xl font-bold text-slate-900">Crons</h1>
    <p class="text-sm text-slate-600 mt-1">Agendamento, estado e execução manual dos scripts de cron da plataforma.</p>
</div>

<?php if (!empty($_SESSION['flash_success'])): ?>
<div class="mb-4 px-4 py-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900 text-sm">
    <?= htmlspecialchars((string) $_SESSION['flash_success']) ?>
</div>
<?php unset($_SESSION['flash_success']); endif; ?>

<?php if (!empty($_SESSION['flash_error'])): ?>
<div class="mb-4 px-4 py-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm">
    <?= htmlspecialchars((string) $_SESSION['flash_error']) ?>
</div>
<?php unset($_SESSION['flash_error']); endif; ?>

<?php if (!$tabelaOk): ?>
<div class="mb-4 px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-950 text-sm">
    A tabela <code class="bg-amber-100 px-1 rounded">cron_jobs</code> ainda não existe no master. Rode a migration <code class="bg-amber-100 px-1 rounded">2026_12_06_cron_jobs_master.sql</code> em Migrations.
</div>
<?php endif; ?>

<div class="mb-6 px-4 py-3 rounded-lg bg-white border border-slate-200 shadow-sm text-sm text-slate-700">
    <p class="font-medium text-slate-900 mb-1">Como funciona</p>
    <p class="mb-2">O servidor tem <strong>um único cron</strong>, que roda a cada minuto e dispara os scripts ligados que estão no horário, ou que foram pedidos em "Executar agora". Os horários e o liga/desliga são definidos nesta tela.</p>
    <pre class="bg-slate-900 text-white text-xs rounded-lg p-3 overflow-x-auto">* * * * * /usr/bin/php /caminho/projeto/backend/cron/executar_agendados.php &gt;&gt; /caminho/projeto/backend/storage/logs/executar_agendados.log 2&gt;&amp;1</pre>
    <p class="mt-2 text-xs text-slate-500">Expressão com 5 campos (minuto hora dia mês dia-da-semana), fuso America/Sao_Paulo. Ex.: <code class="bg-slate-100 px-1 rounded">0 9 * * *</code> = todo dia às 09:00. Sem expressão, o script só roda por "Executar agora".</p>
</div>

<?php $scriptsDisponiveis = $scripts_disponiveis ?? []; ?>
<div class="mb-6 bg-white rounded-xl shadow-sm border border-slate-200 p-5">
    <h2 class="text-base font-semibold text-slate-900">Adicionar cron</h2>
    <p class="text-xs text-slate-500 mt-1 mb-4">Lista os scripts de <code class="bg-slate-100 px-1 rounded">backend/cron</code> que ainda não têm agendamento. O cadastro novo fica desligado, a menos que você marque "Ligar ao cadastrar".</p>

    <?php if (empty($scriptsDisponiveis)): ?>
        <p class="text-sm text-slate-600">Todos os scripts de cron já estão cadastrados.</p>
    <?php else: ?>
    <form method="post" action="<?= URL ?>/master/crons/adicionar" class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <label class="text-xs font-medium text-slate-700">Script
            <select name="script" required class="mt-1 w-full font-mono text-xs border border-slate-300 rounded-lg px-2 py-2">
                <?php foreach ($scriptsDisponiveis as $arquivo): ?>
                <option value="<?= htmlspecialchars($arquivo) ?>"><?= htmlspecialchars($arquivo) ?></option>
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
        <?php if (empty($jobs)): ?>
            <tr>
                <td colspan="5" class="px-4 py-8 text-center text-slate-500">Nenhum cron cadastrado.</td>
            </tr>
        <?php endif; ?>
        <?php foreach ($jobs as $job): ?>
            <?php
            $id = (int) $job['id'];
            $ativo = !empty($job['ativo']);
            $expressao = (string) ($job['expressao'] ?? '');
            ?>
            <tr class="align-top">
                <td class="px-4 py-3">
                    <p class="font-semibold text-slate-900"><?= htmlspecialchars((string) $job['nome']) ?></p>
                    <p class="text-xs font-mono text-slate-500 mt-0.5"><?= htmlspecialchars((string) $job['script']) ?></p>
                    <?php if (!empty($job['descricao'])): ?>
                    <p class="text-xs text-slate-500 mt-1"><?= htmlspecialchars((string) $job['descricao']) ?></p>
                    <?php endif; ?>
                </td>

                <td class="px-4 py-3">
                    <form method="post" action="<?= URL ?>/master/crons/<?= $id ?>/salvar" class="flex flex-wrap items-center gap-2">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="text" name="expressao" value="<?= htmlspecialchars($expressao) ?>"
                               placeholder="sem agendamento" maxlength="60"
                               class="font-mono text-xs border border-slate-300 rounded-lg px-2 py-1.5 w-40">
                        <label class="text-xs text-slate-500 flex items-center gap-1">
                            timeout
                            <input type="number" name="timeout_min" min="1" max="1440" value="<?= (int) $job['timeout_min'] ?>"
                                   class="text-xs border border-slate-300 rounded-lg px-2 py-1.5 w-20">
                            min
                        </label>
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-medium hover:bg-blue-700">Salvar</button>
                    </form>
                    <?php if (!empty($job['expressao_erro'])): ?>
                    <p class="text-xs text-red-700 mt-1"><?= htmlspecialchars((string) $job['expressao_erro']) ?></p>
                    <?php endif; ?>
                    <p class="text-xs text-slate-500 mt-1">
                        <?php if ($expressao === ''): ?>
                            Sem agendamento automático (só por "Executar agora").
                        <?php elseif (!$ativo): ?>
                            Desligado: não roda enquanto estiver assim.
                        <?php elseif (!empty($job['proxima'])): ?>
                            Próxima: <strong class="text-slate-700"><?= htmlspecialchars($fmtDt($job['proxima'])) ?></strong>
                        <?php endif; ?>
                    </p>
                </td>

                <td class="px-4 py-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <?= $badge($job['ultimo_status'] ?? null) ?>
                        <?php if (!empty($job['rodando_ha_muito'])): ?>
                        <span class="text-xs text-orange-700">parece interrompido</span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($job['ultimo_inicio'])): ?>
                    <p class="text-xs text-slate-600 mt-1"><?= htmlspecialchars($fmtDt($job['ultimo_inicio'])) ?>
                        <?php if (!empty($job['ultimo_fim'])): ?>
                            · <?= htmlspecialchars($duracao($job['ultimo_inicio'], $job['ultimo_fim'])) ?>
                        <?php endif; ?>
                    </p>
                    <?php endif; ?>
                    <?php if (($job['ultimo_status'] ?? '') === 'erro' && $job['ultimo_codigo_saida'] !== null): ?>
                    <p class="text-xs text-red-700 mt-0.5">código de saída <?= (int) $job['ultimo_codigo_saida'] ?> · ver log do script</p>
                    <?php endif; ?>
                    <?php if (!empty($job['solicitado_em'])): ?>
                    <p class="text-xs text-blue-700 mt-0.5">execução pedida em <?= htmlspecialchars($fmtDt($job['solicitado_em'])) ?></p>
                    <?php endif; ?>
                </td>

                <td class="px-4 py-3">
                    <form method="post" action="<?= URL ?>/master/crons/<?= $id ?>/alternar">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <?php if ($ativo): ?>
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-800 text-xs font-medium hover:bg-emerald-200">Ligado · desligar</button>
                        <?php else: ?>
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-xs font-medium border border-slate-300 hover:bg-slate-50">Desligado · ligar</button>
                        <?php endif; ?>
                    </form>
                </td>

                <td class="px-4 py-3">
                    <form method="post" action="<?= URL ?>/master/crons/<?= $id ?>/executar">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <button type="submit" <?= $ativo ? '' : 'disabled' ?>
                                class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 text-xs font-medium <?= $ativo ? 'hover:bg-slate-50' : 'opacity-50 cursor-not-allowed' ?>">
                            Executar agora
                        </button>
                    </form>
                    <form method="post" action="<?= URL ?>/master/crons/<?= $id ?>/excluir" class="mt-2"
                          onsubmit="return confirm(<?= htmlspecialchars(json_encode("Excluir o agendamento de " . $job['nome'] . "?\n\nO arquivo " . $job['script'] . " continua no servidor e pode ser cadastrado de novo.", JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>);">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <button type="submit" class="px-3 py-1.5 rounded-lg border border-red-300 text-red-700 text-xs font-medium hover:bg-red-50">Excluir</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
