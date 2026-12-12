<?php

$anoLetivo = (int) ($ano_letivo ?? date('Y'));
$periodos = is_array($periodos ?? null) ? $periodos : [];
$excecoes = is_array($excecoes ?? null) ? $excecoes : [];
$turmas = is_array($turmas ?? null) ? $turmas : [];
$materiasPorTurma = is_array($materias_por_turma ?? null) ? $materias_por_turma : [];
$hoje = (string) ($hoje ?? date('Y-m-d'));
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$br = static fn (?string $d): string => $d ? date('d/m/Y', strtotime($d)) : '—';

$page_header_title = 'Prazos de lançamento';
$page_header_subtitle = 'Até o prazo (inclusive o dia), notas, chamada e faltas do período são aceitas. Depois dele, só com uma exceção da turma e matéria, com motivo. O "Desbloquear edição" não libera depois do prazo. O prazo de cada período fica no cadastro do Ano Letivo (vazio = término + 7 dias).';
ob_start();
?>
<a href="<?= URL ?>/admin/fechamento?ano_letivo=<?= $anoLetivo ?>" class="text-gray-600 hover:text-gray-900 text-sm">← Fechamento</a>
<?php
$page_header_actions = ob_get_clean();
include __DIR__ . '/../../../../Views/admin/_partials/page_header_list.php';
?>

<?php if (!empty($flash['message'] ?? null)): ?>
<div class="mb-4 rounded-lg px-4 py-3 text-sm <?= ($flash['type'] ?? '') === 'error' ? 'bg-red-50 text-red-700' : 'bg-green-50 text-green-700' ?>"><?= $e($flash['message']) ?></div>
<?php endif; ?>

<form method="GET" action="<?= URL ?>/admin/fechamento/prazos" class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-6 flex items-end gap-4">
    <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Ano letivo</label>
        <select name="ano_letivo" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white" onchange="this.form.submit()">
            <?php foreach (($anos ?? []) as $ano): ?>
            <option value="<?= (int) $ano ?>" <?= (int) $ano === $anoLetivo ? 'selected' : '' ?>><?= (int) $ano ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</form>

<div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-6 overflow-hidden">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
            <tr><th class="px-4 py-2 text-left">Período</th><th class="px-4 py-2 text-left">Término</th><th class="px-4 py-2 text-left">Prazo de lançamento</th><th class="px-4 py-2 text-left">Situação</th></tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
        <?php foreach ($periodos as $n => $p): ?>
            <tr>
                <td class="px-4 py-2"><?= $e($p['rotulo']) ?></td>
                <td class="px-4 py-2"><?= $e($br($p['fim'] ?? null)) ?></td>
                <td class="px-4 py-2">
                    <?php if (($p['origem'] ?? '') === 'sem_corte'): ?>
                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800">Sem corte</span>
                    <span class="text-xs text-gray-500">período anterior à data de corte</span>
                    <?php else: ?>
                    <?= $e($br($p['data'] ?? null)) ?>
                    <span class="text-xs text-gray-500"><?= ($p['origem'] ?? '') === 'escola' ? '(gravado no Ano Letivo)' : '(término + 7 dias)' ?></span>
                    <?php endif; ?>
                </td>
                <td class="px-4 py-2">
                    <?php if (($p['data'] ?? null) === null): ?>
                    <span class="text-gray-600">Aceita lançamento</span>
                    <?php elseif ($hoje <= (string) $p['data']): ?>
                    <span class="text-green-700">Aberto</span>
                    <?php else: ?>
                    <span class="text-red-700">Encerrado (só com exceção)</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if (!empty($pode_alterar)): ?>
<form method="POST" action="<?= URL ?>/admin/fechamento/prazos/excecao" class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-6 grid grid-cols-1 md:grid-cols-6 gap-4 items-end">
    <input type="hidden" name="csrf_token" value="<?= $e($csrf_token ?? '') ?>">
    <input type="hidden" name="ano_letivo" value="<?= $anoLetivo ?>">
    <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Turma</label>
        <select name="turma_id" id="prazo-excecao-turma" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
            <option value="">Escolha</option>
            <?php foreach ($turmas as $t): ?>
            <option value="<?= (int) $t['id'] ?>"><?= $e(($t['nome'] ?? '') . ' (' . $anoLetivo . ')') ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Matéria</label>
        <select name="materia_id" id="prazo-excecao-materia" required disabled class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white"
                data-materias-por-turma="<?= $e(json_encode($materiasPorTurma, JSON_UNESCAPED_UNICODE)) ?>">
            <option value="">Escolha a turma primeiro</option>
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Período</label>
        <select name="periodo_numero" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
            <?php foreach ($periodos as $n => $p): ?>
            <option value="<?= (int) $n ?>"><?= $e($p['rotulo']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Libera até</label>
        <input type="date" name="ate" required min="<?= $e($hoje) ?>" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
    </div>
    <div class="md:col-span-2">
        <label class="block text-xs font-medium text-gray-500 mb-1">Motivo (obrigatório)</label>
        <input type="text" name="motivo" required maxlength="500" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
    </div>
    <div class="md:col-span-6"><button type="submit" class="px-4 py-2 rounded-lg bg-green-600 text-white text-sm">Gravar exceção</button></div>
</form>
<script>
(function () {
    // Ajuste 2: só as matérias da matriz da turma escolhida, sem repetição (lista do servidor).
    // Ajuste 5: com as filhas de cada matéria-mãe logo abaixo dela.
    var turma = document.getElementById('prazo-excecao-turma');
    var materia = document.getElementById('prazo-excecao-materia');
    if (!turma || !materia) { return; }
    var porTurma = {};
    try { porTurma = JSON.parse(materia.getAttribute('data-materias-por-turma') || '{}'); } catch (e) { porTurma = {}; }
    turma.addEventListener('change', function () {
        var lista = porTurma[turma.value] || [];
        materia.innerHTML = '';
        var vazio = document.createElement('option');
        vazio.value = '';
        vazio.textContent = turma.value === '' ? 'Escolha a turma primeiro' : (lista.length ? 'Escolha' : 'Turma sem matérias na matriz');
        materia.appendChild(vazio);
        // Ajuste 5: as filhas vêm recuadas abaixo da mãe; a exceção na mãe vale para todas elas.
        lista.forEach(function (m, i) {
            var op = document.createElement('option');
            op.value = String(m.id);
            var temFilhas = !m.mae_id && lista[i + 1] && Number(lista[i + 1].mae_id) === Number(m.id);
            op.textContent = m.mae_id ? '\u00A0\u00A0\u00A0\u21B3 ' + m.nome : (temFilhas ? m.nome + ' (vale também para as de baixo)' : m.nome);
            materia.appendChild(op);
        });
        materia.disabled = lista.length === 0;
    });
})();
</script>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
    <div class="px-4 py-3 text-sm font-medium text-gray-800 border-b border-gray-100">Exceções de <?= $anoLetivo ?> (ficam no registro, inclusive as revogadas)</div>
    <?php if ($excecoes === []): ?>
    <p class="px-4 py-4 text-sm text-gray-500">Nenhuma exceção neste ano.</p>
    <?php else: ?>
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
            <tr><th class="px-4 py-2 text-left">Turma</th><th class="px-4 py-2 text-left">Matéria</th><th class="px-4 py-2 text-left">Período</th><th class="px-4 py-2 text-left">Até</th><th class="px-4 py-2 text-left">Motivo</th><th class="px-4 py-2 text-left">Gravada em</th><th class="px-4 py-2"></th></tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
        <?php foreach ($excecoes as $x): ?>
            <tr class="<?= !empty($x['revogado_em']) ? 'text-gray-400' : '' ?>">
                <td class="px-4 py-2"><?= $e(($x['turma_nome'] ?? '') . ' (' . (int) $x['ano_letivo'] . ')') ?></td>
                <td class="px-4 py-2"><?= $e($x['materia_nome'] ?? '') ?></td>
                <td class="px-4 py-2"><?= $e($periodos[(int) $x['periodo_numero']]['rotulo'] ?? (int) $x['periodo_numero']) ?></td>
                <td class="px-4 py-2"><?= $e($br($x['ate'] ?? null)) ?></td>
                <td class="px-4 py-2"><?= $e($x['motivo'] ?? '') ?></td>
                <td class="px-4 py-2"><?= $e(date('d/m/Y H:i', strtotime((string) $x['criado_em']))) ?><?= !empty($x['revogado_em']) ? ' · revogada' : '' ?></td>
                <td class="px-4 py-2 text-right">
                    <?php if (!empty($pode_alterar) && empty($x['revogado_em'])): ?>
                    <form method="POST" action="<?= URL ?>/admin/fechamento/prazos/excecao/revogar">
                        <input type="hidden" name="csrf_token" value="<?= $e($csrf_token ?? '') ?>">
                        <input type="hidden" name="ano_letivo" value="<?= $anoLetivo ?>">
                        <input type="hidden" name="id" value="<?= (int) $x['id'] ?>">
                        <button type="submit" class="text-xs text-red-700 underline">Revogar</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
