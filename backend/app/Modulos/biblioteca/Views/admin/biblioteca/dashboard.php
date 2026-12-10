<?php
require_once dirname(__DIR__, 2) . '/compartilhado/_ui.php';
$base = defined('URL') ? URL : '';
$indicadores = is_array($indicadores ?? null) ? $indicadores : [];
$movimentacao = is_array($movimentacao ?? null) ? $movimentacao : [];
$movimentos = is_array($movimentos ?? null) ? $movimentos : [];
$obras = (int) ($indicadores['obras'] ?? 0);
$exemplares = (int) ($indicadores['exemplares'] ?? 0);
$disponiveis = (int) ($indicadores['disponiveis'] ?? 0);
$ativos = (int) ($indicadores['emprestimos_ativos'] ?? 0);
$vencidos = (int) ($indicadores['vencidos'] ?? 0);
$devolucoesHoje = (int) ($indicadores['devolucoes_hoje'] ?? 0);
$aDevolverHoje = (int) ($indicadores['a_devolver_hoje'] ?? 0);
$reservas = (int) ($indicadores['reservas'] ?? 0);
$manutencao = (int) ($indicadores['manutencao'] ?? 0);
$percentual = $exemplares > 0 ? number_format($disponiveis * 100 / $exemplares, 1, ',', '.') : '0';
$pico = 1;
foreach ($movimentacao as $dia) {
    $pico = max($pico, (int) ($dia['emprestimos'] ?? 0), (int) ($dia['devolucoes'] ?? 0));
}
$rotulosMovimento = [
    'emprestimo' => ['Empréstimo', 'bg-blue-100 text-blue-700'],
    'devolucao' => ['Devolução', 'bg-green-100 text-green-700'],
    'reserva' => ['Reserva', 'bg-amber-100 text-amber-700'],
];
require __DIR__ . '/_nav.php';
$trilha = biblioteca_trilha('Biblioteca');
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('', '', $trilha);
?>
<div class="mb-4">
    <?php include \App\Core\ViewPaths::layoutComponent('trilha.php'); ?>
</div>
<?php require __DIR__ . '/_menu.php'; ?>


<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/acervo') ?>" class="block transition-shadow hover:shadow-md focus-visible:ring-2 rounded-2xl border border-blue-200 bg-blue-50 p-5 shadow-sm">
        <div class="flex items-start justify-between">
            <p class="text-sm font-semibold text-blue-900">Obras cadastradas</p>
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-600 text-white shadow-sm"><i class="fa-solid fa-book" aria-hidden="true"></i></span>
        </div>
        <p class="mt-3 text-3xl font-bold text-blue-950"><?= number_format($obras, 0, ',', '.') ?></p>
        <p class="mt-1 text-sm font-medium text-blue-800"><?= number_format($exemplares, 0, ',', '.') ?> exemplares</p>
    </a>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/exemplares?status=disponivel') ?>" class="block transition-shadow hover:shadow-md focus-visible:ring-2 rounded-2xl border border-green-200 bg-green-50 p-5 shadow-sm">
        <div class="flex items-start justify-between">
            <p class="text-sm font-semibold text-green-900">Disponíveis</p>
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-green-600 text-white shadow-sm"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
        </div>
        <p class="mt-3 text-3xl font-bold text-green-800"><?= number_format($disponiveis, 0, ',', '.') ?></p>
        <p class="mt-1 text-sm font-medium text-green-800"><?= biblioteca_h($percentual) ?>% do acervo</p>
    </a>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/emprestimos?situacao=ativo') ?>" class="block transition-shadow hover:shadow-md focus-visible:ring-2 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex items-start justify-between">
            <p class="text-sm font-semibold text-slate-800">Empréstimos ativos</p>
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-700 text-white shadow-sm"><i class="fa-solid fa-right-left" aria-hidden="true"></i></span>
        </div>
        <p class="mt-3 text-3xl font-bold text-slate-900"><?= number_format($ativos, 0, ',', '.') ?></p>
        <p class="mt-1 text-sm font-medium text-slate-600"><?= $devolucoesHoje === 1 ? '1 devolução hoje' : $devolucoesHoje . ' devoluções hoje' ?></p>
    </a>
    <a href="<?= biblioteca_h($base . '/admin/biblioteca/emprestimos?situacao=atrasado') ?>" class="block transition-shadow hover:shadow-md focus-visible:ring-2 rounded-2xl border border-red-200 bg-red-50 p-5 shadow-sm">
        <div class="flex items-start justify-between">
            <p class="text-sm font-semibold text-red-900">Em atraso</p>
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-red-600 text-white shadow-sm"><i class="fa-solid fa-clock" aria-hidden="true"></i></span>
        </div>
        <p class="mt-3 text-3xl font-bold text-red-700"><?= number_format($vencidos, 0, ',', '.') ?></p>
        <p class="mt-1 text-sm font-medium text-red-800">Necessitam atenção</p>
    </a>
</div>

<div class="mb-6">
    <h3 class="mb-3 text-sm font-semibold text-gray-800">Acesso rápido</h3>
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <?php
        $atalhos = [
            ['fa-book-open', 'Cadastrar obra', 'Adicionar novo título ao acervo', '/admin/biblioteca/acervo/nova'],
            ['fa-barcode', 'Realizar empréstimo', 'Registrar saída de exemplar', '/admin/biblioteca/emprestimos'],
            ['fa-arrow-rotate-left', 'Registrar devolução', 'Concluir empréstimo', '/admin/biblioteca/devolucoes'],
            ['fa-magnifying-glass', 'Consultar acervo', 'Buscar obras e exemplares', '/admin/biblioteca/acervo'],
        ];
        foreach ($atalhos as $atalho):
        ?>
        <a href="<?= biblioteca_h($base . $atalho[3]) ?>" class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-4 shadow-sm hover:border-gray-400 hover:shadow-md">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-slate-800 text-white">
                <i class="fa-solid <?= biblioteca_h($atalho[0]) ?>" aria-hidden="true"></i>
            </span>
            <span>
                <span class="block text-sm font-semibold text-slate-900"><?= biblioteca_h($atalho[1]) ?></span>
                <span class="block text-xs font-medium text-slate-600"><?= biblioteca_h($atalho[2]) ?></span>
            </span>
        </a>
        <?php endforeach; ?>
    </div>
</div>

<div class="mb-6 grid grid-cols-1 gap-4 xl:grid-cols-3">
    <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm xl:col-span-2">
        <h3 class="font-semibold text-gray-900">Movimentação do acervo</h3>
        <p class="text-sm text-gray-500">Empréstimos e devoluções nos últimos 7 dias</p>
        <div class="mt-6 flex h-44 items-end gap-3">
            <?php foreach ($movimentacao as $dia):
                $altura = static function (int $valor) use ($pico): int {
                    return $valor > 0 ? max(8, (int) round($valor / $pico * 128)) : 0;
                };
            ?>
            <div class="flex flex-1 flex-col items-center gap-2">
                <div class="flex w-full items-end justify-center gap-1" style="height:9rem">
                    <span class="inline-block w-3 rounded-t bg-slate-700" style="height: <?= $altura((int) $dia['emprestimos']) ?>px" title="<?= (int) $dia['emprestimos'] ?> empréstimos"></span>
                    <span class="inline-block w-3 rounded-t bg-slate-400" style="height: <?= $altura((int) $dia['devolucoes']) ?>px" title="<?= (int) $dia['devolucoes'] ?> devoluções"></span>
                </div>
                <span class="text-xs text-gray-500"><?= biblioteca_h($dia['rotulo']) ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="mt-4 flex gap-4 text-xs text-gray-500">
            <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded bg-slate-800"></span> Empréstimos</span>
            <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded bg-slate-400"></span> Devoluções</span>
        </div>
    </div>
    <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="mb-4 flex items-center gap-2">
            <i class="fa-solid fa-bell text-gray-400" aria-hidden="true"></i>
            <h3 class="font-semibold text-gray-900">Pendências</h3>
        </div>
        <ul class="space-y-3 text-sm">
            <li class="flex items-center justify-between"><span class="inline-flex items-center gap-2 text-gray-700"><span class="h-2.5 w-2.5 rounded-full bg-red-500"></span> Empréstimos vencidos</span><span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-600"><?= $vencidos ?></span></li>
            <li class="flex items-center justify-between"><span class="inline-flex items-center gap-2 text-gray-700"><span class="h-2.5 w-2.5 rounded-full bg-amber-400"></span> Devoluções hoje</span><span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700"><?= $aDevolverHoje ?></span></li>
            <li class="flex items-center justify-between"><span class="inline-flex items-center gap-2 text-gray-700"><span class="h-2.5 w-2.5 rounded-full bg-blue-500"></span> Reservas aguardando</span><span class="rounded-full bg-blue-50 px-2 py-0.5 text-xs font-semibold text-blue-700"><?= $reservas ?></span></li>
            <li class="flex items-center justify-between"><span class="inline-flex items-center gap-2 text-gray-700"><span class="h-2.5 w-2.5 rounded-full bg-orange-500"></span> Exemplares em manutenção</span><span class="rounded-full bg-orange-50 px-2 py-0.5 text-xs font-semibold text-orange-700"><?= $manutencao ?></span></li>
        </ul>
        <a href="<?= biblioteca_h($base . '/admin/biblioteca/pendencias') ?>" class="mt-5 inline-flex text-sm font-medium text-accent">Ver todas as pendências →</a>
    </div>
</div>

<div class="rounded-2xl border border-gray-200 bg-white shadow-sm">
    <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
        <h3 class="font-semibold text-gray-900"><i class="fa-regular fa-clock mr-2 text-gray-400" aria-hidden="true"></i>Últimas movimentações</h3>
        <a href="<?= biblioteca_h($base . '/admin/biblioteca/emprestimos') ?>" class="text-sm font-medium text-accent">Ver todas</a>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="text-left text-xs uppercase tracking-wide text-gray-400">
                <tr>
                    <th class="px-5 py-3 font-medium">Leitor</th>
                    <th class="px-5 py-3 font-medium">Obra</th>
                    <th class="px-5 py-3 font-medium">Movimentação</th>
                    <th class="px-5 py-3 font-medium">Data</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($movimentos === []): ?>
                <tr><td colspan="4" class="px-5 py-8 text-center text-gray-500">Nenhuma movimentação ainda.</td></tr>
            <?php else: foreach ($movimentos as $linha):
                $nome = trim((string) ($linha['nome'] ?? ''));
                $inicial = mb_strtoupper(mb_substr($nome !== '' ? $nome : '?', 0, 1));
                $tipo = (string) ($linha['tipo'] ?? '');
                $selo = $rotulosMovimento[$tipo] ?? ['Movimento', 'bg-gray-100 text-gray-700'];
                $quando = strtotime((string) ($linha['quando'] ?? ''));
            ?>
                <tr class="border-t border-gray-100">
                    <td class="px-5 py-3">
                        <span class="inline-flex items-center gap-2">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-slate-100 text-xs font-semibold text-slate-600"><?= biblioteca_h($inicial) ?></span>
                            <?= biblioteca_h($nome) ?>
                        </span>
                    </td>
                    <td class="px-5 py-3 text-gray-800"><?= biblioteca_h($linha['titulo'] ?? '') ?></td>
                    <td class="px-5 py-3"><span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium <?= biblioteca_h($selo[1]) ?>"><?= biblioteca_h($selo[0]) ?></span>
                    <?php if (!empty($linha['reserva_id'])): ?>
                        <a class="inline-block btn-primary-custom rounded-lg px-3 py-2 text-sm" href="<?= biblioteca_h($base . '/admin/biblioteca/retirada?reserva=' . (int) $linha['reserva_id']) ?>">Liberar retirada</a>
                    <?php endif; ?></td>
                    <td class="px-5 py-3 text-gray-500"><?= $quando ? date('d/m/Y · H:i', $quando) : '—' ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
