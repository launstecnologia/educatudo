<?php
/**
 * Esteira de Matrícula — fila de aprovação de descontos (status aguardando_aprovacao).
 *
 * Variáveis:
 * - $pendentes  list de ['id', 'aluno_nome', 'resp_nome', 'serie_turma', 'desconto_descricao',
 *               'desconto_percentual'?, 'desconto_valor'?, 'justificativa'?, 'solicitado_por'?,
 *               'solicitado_em'?, 'url'?]
 * - $decididos  últimas decisões (opcional): ['aluno_nome','desconto_descricao','decisao' (aprovado|recusado),'decidido_por','decidido_em']
 * - $csrf_token, $status_message, $status_type
 * POST: /admin/matricula/esteira/{id}/desconto/aprovar e .../recusar (campo `comentario`)
 */
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$fmtDt = fn($d) => $d ? date('d/m/Y H:i', strtotime((string) $d)) : '—';
$pendentes = $pendentes ?? [];
$decididos = $decididos ?? [];
$base = URL . '/admin/matricula/esteira';

$page_header_title    = 'Aprovações de desconto';
$page_header_subtitle = 'Processos da esteira aguardando decisão sobre desconto.';
$page_header_icon     = 'fa-solid fa-percent';
ob_start(); ?>
<a href="<?= $esc($base) ?>" class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-table-columns mr-2 text-gray-500"></i>
    Voltar à esteira
</a>
<?php $page_header_actions = ob_get_clean();
include __DIR__ . '/../../../../../Views/admin/_partials/page_header_list.php'; ?>

<?php if (!empty($status_message)): ?>
<div class="mb-4 p-3 rounded-xl text-sm <?= ($status_type ?? '') === 'error' ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-green-50 text-green-700 border border-green-200' ?>">
    <?= $esc($status_message) ?>
</div>
<?php endif; ?>

<?php if ($pendentes === []): ?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200 p-10 text-center text-gray-400">
    <i class="fa-regular fa-circle-check text-3xl mb-3 block"></i>
    Nenhum desconto aguardando aprovação.
</div>
<?php else: ?>
<div class="space-y-4">
    <?php foreach ($pendentes as $p):
        $id = (int) ($p['id'] ?? 0);
        $urlProcesso = (string) ($p['url'] ?? (URL . '/admin/matricula/' . $id));
        $percentual = isset($p['desconto_percentual']) && $p['desconto_percentual'] !== '' ? (float) $p['desconto_percentual'] : null;
        $valor = isset($p['desconto_valor']) && $p['desconto_valor'] !== '' ? (float) $p['desconto_valor'] : null;
    ?>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="flex flex-wrap items-start justify-between gap-4 p-5">
            <div class="min-w-0">
                <a href="<?= $esc($urlProcesso) ?>" class="text-base font-semibold text-gray-900 hover:underline"><?= $esc($p['aluno_nome'] ?? '') ?></a>
                <p class="text-sm text-gray-500 mt-0.5">
                    <?= $esc($p['serie_turma'] ?? '') ?>
                    <?php if (!empty($p['resp_nome'])): ?> · Responsável: <?= $esc($p['resp_nome']) ?><?php endif; ?>
                </p>
                <p class="text-xs text-gray-400 mt-1">
                    Solicitado<?= !empty($p['solicitado_por']) ? ' por ' . $esc($p['solicitado_por']) : '' ?> em <?= $esc($fmtDt($p['solicitado_em'] ?? null)) ?>
                </p>
            </div>
            <div class="text-right">
                <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-yellow-100 text-yellow-800 text-xs font-medium">Aguardando aprovação</span>
                <p class="text-lg font-bold text-gray-900 mt-2">
                    <?php if ($percentual !== null): ?>
                        <?= $esc(rtrim(rtrim(number_format($percentual, 2, ',', '.'), '0'), ',')) ?>%
                    <?php elseif ($valor !== null): ?>
                        R$ <?= $esc(number_format($valor, 2, ',', '.')) ?>
                    <?php endif; ?>
                </p>
                <p class="text-sm text-gray-600"><?= $esc($p['desconto_descricao'] ?? '') ?></p>
            </div>
        </div>
        <?php if (!empty($p['justificativa'])): ?>
        <div class="px-5 pb-4">
            <div class="rounded-lg bg-gray-50 border border-gray-100 p-3 text-sm text-gray-700">
                <span class="block text-xs font-medium text-gray-500 mb-1">Justificativa</span>
                <?= nl2br($esc($p['justificativa'])) ?>
            </div>
        </div>
        <?php endif; ?>
        <div class="border-t border-gray-100 bg-gray-50 px-5 py-4">
            <form method="POST" class="flex flex-col md:flex-row md:items-end gap-3">
                <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
                <div class="flex-1">
                    <label for="comentario-<?= $id ?>" class="block text-xs font-medium text-gray-600 mb-1">Comentário (obrigatório para recusar)</label>
                    <input id="comentario-<?= $id ?>" type="text" name="comentario" maxlength="500"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                </div>
                <div class="flex gap-2">
                    <button type="submit" formaction="<?= $esc($base . '/' . $id . '/desconto/recusar') ?>"
                            class="inline-flex items-center px-4 py-2 border border-red-200 rounded-lg text-sm font-medium text-red-700 bg-white hover:bg-red-50 transition-colors">
                        <i class="fa-solid fa-xmark mr-2"></i>
                        Recusar
                    </button>
                    <button type="submit" formaction="<?= $esc($base . '/' . $id . '/desconto/aprovar') ?>"
                            class="inline-flex items-center px-4 py-2 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors">
                        <i class="fa-solid fa-check mr-2"></i>
                        Aprovar
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($decididos !== []): ?>
<div class="mt-8 bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-200 bg-gray-50">
        <p class="text-sm font-semibold text-gray-900">Decisões recentes</p>
    </div>
    <table class="w-full text-sm">
        <thead class="border-b border-gray-200">
            <tr>
                <th class="px-4 py-3 text-left text-gray-500 font-medium">Aluno</th>
                <th class="px-4 py-3 text-left text-gray-500 font-medium">Desconto</th>
                <th class="px-4 py-3 text-left text-gray-500 font-medium">Decisão</th>
                <th class="px-4 py-3 text-left text-gray-500 font-medium">Por</th>
                <th class="px-4 py-3 text-left text-gray-500 font-medium">Em</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            <?php foreach ($decididos as $d): $aprovado = ($d['decisao'] ?? '') === 'aprovado'; ?>
            <tr>
                <td class="px-4 py-3 text-gray-800"><?= $esc($d['aluno_nome'] ?? '') ?></td>
                <td class="px-4 py-3 text-gray-600"><?= $esc($d['desconto_descricao'] ?? '') ?></td>
                <td class="px-4 py-3">
                    <span class="text-xs px-2 py-0.5 rounded-full <?= $aprovado ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
                        <?= $aprovado ? 'Aprovado' : 'Recusado' ?>
                    </span>
                </td>
                <td class="px-4 py-3 text-gray-600"><?= $esc($d['decidido_por'] ?? '—') ?></td>
                <td class="px-4 py-3 text-gray-400 text-xs"><?= $esc($fmtDt($d['decidido_em'] ?? null)) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
