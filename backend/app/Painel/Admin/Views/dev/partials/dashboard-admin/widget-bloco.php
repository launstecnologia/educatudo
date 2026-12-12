<?php
/** Prévia visual dos blocos da Visão da Escola (editor de montagem). */
$chave = (string) ($widget_chave ?? '');
$card = 'bg-white rounded-2xl border border-slate-200/80 shadow-sm p-4 min-w-0';

$previews = [
    'kpis' => static function () use ($card): void { ?>
        <div class="grid grid-cols-2 gap-2">
            <?php
            $itens = [
                ['Alunos matriculados', '90', 'fa-user-graduate', 'text-emerald-600', 'bg-emerald-50'],
                ['Turmas ativas', '24', 'fa-chalkboard', 'text-violet-600', 'bg-violet-50'],
                ['Frequência geral', '—', 'fa-calendar-check', 'text-sky-600', 'bg-sky-50'],
                ['Média de notas', '6,8', 'fa-chart-line', 'text-teal-600', 'bg-teal-50'],
            ];
            foreach ($itens as [$label, $valor, $icone, $cor, $bg]): ?>
            <div class="<?= $card ?> !p-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-[10px] font-medium text-slate-500 uppercase tracking-wide"><?= htmlspecialchars($label) ?></p>
                        <p class="text-xl font-bold text-slate-900 mt-1"><?= htmlspecialchars($valor) ?></p>
                    </div>
                    <span class="w-8 h-8 rounded-lg <?= $bg ?> flex items-center justify-center"><i class="fa-solid <?= $icone ?> <?= $cor ?> text-xs"></i></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php },
    'evolucao' => static function () use ($card): void { ?>
        <div class="<?= $card ?> min-h-[160px]">
            <p class="text-sm font-semibold text-slate-900 mb-3">Evolução das notas</p>
            <svg viewBox="0 0 240 80" class="w-full h-24 text-indigo-500" aria-hidden="true">
                <polyline fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"
                          points="8,28 60,22 120,40 180,48 232,58"></polyline>
                <circle cx="180" cy="48" r="4" fill="currentColor"></circle>
            </svg>
            <p class="text-[10px] text-slate-400 mt-1">1º · 2º · 3º · 4º período</p>
        </div>
    <?php },
    'desempenho' => static function () use ($card): void { ?>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
            <div class="<?= $card ?> min-h-[120px]">
                <p class="text-xs font-semibold text-slate-900 mb-2">Por disciplina</p>
                <div class="space-y-2">
                    <div class="h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full w-[68%] bg-emerald-500 rounded-full"></div></div>
                    <div class="h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full w-[55%] bg-sky-500 rounded-full"></div></div>
                    <div class="h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full w-[40%] bg-violet-500 rounded-full"></div></div>
                </div>
            </div>
            <div class="<?= $card ?> min-h-[120px]">
                <p class="text-xs font-semibold text-slate-900 mb-2">Distribuição</p>
                <div class="flex items-end gap-1 h-16">
                    <div class="flex-1 bg-rose-300 rounded-t" style="height:90%"></div>
                    <div class="flex-1 bg-amber-300 rounded-t" style="height:40%"></div>
                    <div class="flex-1 bg-emerald-300 rounded-t" style="height:25%"></div>
                </div>
            </div>
            <div class="<?= $card ?> min-h-[120px] flex flex-col items-center justify-center">
                <p class="text-xs font-semibold text-slate-900 mb-2 self-start">Situação</p>
                <div class="w-16 h-16 rounded-full border-8 border-amber-400 border-r-emerald-400"></div>
                <p class="text-[10px] text-slate-500 mt-2">90 alunos</p>
            </div>
        </div>
    <?php },
    'frequencia_hoje' => static function () use ($card): void { ?>
        <div class="<?= $card ?> min-h-[120px]">
            <p class="text-sm font-semibold text-slate-900 mb-2">Frequência por turma</p>
            <p class="text-xs text-slate-500">Nenhuma chamada neste período</p>
            <div class="mt-3 space-y-2">
                <div class="h-2 rounded bg-slate-100"></div>
                <div class="h-2 rounded bg-slate-100 w-4/5"></div>
            </div>
        </div>
    <?php },
    'atencao_pedagogica' => static function () use ($card): void { ?>
        <div class="<?= $card ?> min-h-[140px]">
            <div class="flex items-center justify-between mb-3">
                <p class="text-sm font-semibold text-slate-900">Atenção pedagógica</p>
                <span class="text-[10px] text-indigo-600 font-medium">Ver todos</span>
            </div>
            <div class="space-y-2">
                <?php foreach (['Cecília Farias', 'Elisa Hoffmann', 'João Pedro'] as $nome): ?>
                <div class="flex items-center gap-2 text-xs">
                    <span class="w-7 h-7 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center font-semibold"><?= htmlspecialchars(mb_substr($nome, 0, 1)) ?></span>
                    <span class="flex-1 text-slate-700 truncate"><?= htmlspecialchars($nome) ?></span>
                    <span class="inline-flex items-center gap-1 text-amber-700"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>Abaixo da média</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php },
    'calendario' => static function () use ($card): void { ?>
        <div class="<?= $card ?>">
            <p class="text-sm font-semibold text-slate-900 mb-2">Próximos eventos</p>
            <p class="text-xs text-slate-500">Nenhum evento próximo</p>
            <p class="text-[10px] text-indigo-600 font-medium mt-3">Ver calendário</p>
        </div>
    <?php },
    'ocorrencias' => static function () use ($card): void { ?>
        <div class="<?= $card ?>">
            <p class="text-sm font-semibold text-slate-900 mb-2">Ocorrências (14 dias)</p>
            <p class="text-xs text-slate-500">Nenhuma ocorrência no período</p>
            <p class="text-[10px] text-indigo-600 font-medium mt-3">Ver todas</p>
        </div>
    <?php },
    'pendencias' => static function () use ($card): void { ?>
        <div>
            <p class="text-xs font-semibold text-slate-900 mb-1">Para fazer</p>
            <div class="grid grid-cols-3 gap-2">
                <?php foreach ([['Diários em atraso', '0', 'fa-book'], ['Notas a lançar', '17', 'fa-pen-to-square'], ['Ocorrências abertas', '0', 'fa-clock']] as [$t, $n, $i]): ?>
                <div class="<?= $card ?> !p-3">
                    <div class="flex items-center justify-between">
                        <p class="text-[10px] text-slate-500 leading-tight"><?= htmlspecialchars($t) ?></p>
                        <i class="fa-solid <?= $i ?> text-slate-400 text-xs"></i>
                    </div>
                    <p class="text-xl font-bold text-slate-900 mt-1"><?= htmlspecialchars($n) ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php },
    'avaliacoes' => static function () use ($card): void { ?>
        <div class="<?= $card ?>">
            <p class="text-sm font-semibold text-slate-900 mb-2">Avaliações</p>
            <dl class="space-y-1 text-xs text-slate-600">
                <div class="flex justify-between"><dt>Hoje</dt><dd class="font-semibold text-slate-900">0</dd></div>
                <div class="flex justify-between"><dt>Na semana</dt><dd class="font-semibold text-slate-900">1</dd></div>
                <div class="flex justify-between"><dt>Aguardando correção</dt><dd class="font-semibold text-slate-900">17</dd></div>
            </dl>
        </div>
    <?php },
    'conselho' => static function () use ($card): void { ?>
        <div class="<?= $card ?>">
            <p class="text-sm font-semibold text-slate-900 mb-2">Conselho de Classe</p>
            <dl class="space-y-1 text-xs text-slate-600">
                <div class="flex justify-between"><dt>Turmas prontas</dt><dd class="font-semibold text-slate-900">0</dd></div>
                <div class="flex justify-between"><dt>Com pendências</dt><dd class="font-semibold text-slate-900">24</dd></div>
            </dl>
        </div>
    <?php },
    'matriculas' => static function () use ($card): void { ?>
        <div class="<?= $card ?>">
            <p class="text-sm font-semibold text-slate-900 mb-2">Matrículas</p>
            <dl class="space-y-1 text-xs text-slate-600">
                <div class="flex justify-between"><dt>Ativas</dt><dd class="font-semibold text-slate-900">90</dd></div>
                <div class="flex justify-between"><dt>Novas no período</dt><dd class="font-semibold text-slate-900">90</dd></div>
            </dl>
        </div>
    <?php },
    'avisos' => static function () use ($card): void { ?>
        <div class="grid grid-cols-2 gap-2">
            <div class="<?= $card ?> !p-3 border-l-4 border-emerald-400">
                <p class="text-[10px] text-slate-500 uppercase">Alunos online</p>
                <p class="text-xl font-bold text-slate-900 mt-1">12</p>
            </div>
            <div class="<?= $card ?> !p-3 border-l-4 border-amber-400">
                <p class="text-[10px] text-slate-500 uppercase">Alertas sensíveis</p>
                <p class="text-xl font-bold text-slate-900 mt-1">2</p>
            </div>
        </div>
    <?php },
    'aulas_online' => static function () use ($card): void { ?>
        <div class="<?= $card ?>">
            <p class="text-sm font-semibold text-slate-900 mb-2">Aulas online</p>
            <div class="flex items-center gap-3 text-xs text-slate-600">
                <span class="w-2 h-2 rounded-full bg-red-500 animate-pulse"></span>
                Matemática · 9º A · ao vivo
            </div>
        </div>
    <?php },
];

if (isset($previews[$chave]) && is_callable($previews[$chave])) {
    $previews[$chave]();
    return;
}

$item = \App\Dominio\Escola\Services\MontagemDashboardService::itemCatalogo('admin', $chave);
?>
<div class="<?= $card ?>">
    <p class="text-sm font-semibold text-slate-900"><?= htmlspecialchars((string) ($item['nome'] ?? $chave)) ?></p>
    <p class="text-xs text-slate-500 mt-1"><?= htmlspecialchars((string) ($item['descricao'] ?? 'Widget da Visão da Escola')) ?></p>
</div>
