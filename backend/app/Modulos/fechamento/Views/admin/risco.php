<?php

use App\Modulos\Fechamento\Services\RiscoAcademicoService;

$anoLetivo = (int) ($ano_letivo ?? date('Y'));
$alunos = is_array($alunos ?? null) ? $alunos : [];
$turmas = is_array($turmas ?? null) ? $turmas : [];
$turmaSel = (int) ($turma_id ?? 0);
$motivoSel = (string) ($motivo ?? '');
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$contagem = ['perigo' => 0, 'atencao' => 0];
foreach ($alunos as $a) {
    $contagem[$a['nivel']] = ($contagem[$a['nivel']] ?? 0) + 1;
}

$page_header_title = 'Alunos em risco';
$page_header_subtitle = \App\Core\PadraoEduca::ativo()
    ? 'Aviso durante o ano para quem tem a permissão "Ver alunos em risco" (padrão: coordenação e direção). Não muda nota, situação nem documento, e não vai à família. A média parcial usa só os períodos já encerrados; a frequência vem da chamada até hoje. Os limites estão na Regra de Aprovação.'
    : 'Aviso durante o ano para a coordenação e a direção. Não muda nota, situação nem documento, e não vai à família. A média parcial usa só os períodos já encerrados; a frequência vem da chamada até hoje. Os limites estão na Regra de Aprovação.';
ob_start();
?>
<a href="<?= URL ?>/admin/fechamento?ano_letivo=<?= $anoLetivo ?>" class="text-gray-600 hover:text-gray-900 text-sm">← Fechamento</a>
<?php
$page_header_actions = ob_get_clean();
include __DIR__ . '/../../../../Views/admin/_partials/page_header_list.php';
?>

<form method="GET" action="<?= URL ?>/admin/fechamento/risco" class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-6 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
    <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Ano letivo</label>
        <select name="ano_letivo" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
            <?php foreach (($anos ?? []) as $ano): ?>
                <option value="<?= (int) $ano ?>" <?= $anoLetivo === (int) $ano ? 'selected' : '' ?>><?= (int) $ano ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Turma</label>
        <select name="turma_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
            <option value="0">Todas</option>
            <?php foreach ($turmas as $t): ?>
                <option value="<?= (int) $t['id'] ?>" <?= $turmaSel === (int) $t['id'] ? 'selected' : '' ?>><?= $e($t['nome'] ?? '') ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Motivo</label>
        <select name="motivo" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
            <option value="">Todos</option>
            <?php foreach (RiscoAcademicoService::MOTIVOS as $valor => $rotulo): ?>
                <option value="<?= $e($valor) ?>" <?= $motivoSel === $valor ? 'selected' : '' ?>><?= $e($rotulo) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="inline-flex items-center justify-center px-4 py-2.5 rounded-lg text-sm font-medium border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Filtrar</button>
</form>

<?php
$encerradas = is_array($encerradas ?? null) ? $encerradas : [];
$nTurmas = $turmaSel > 0 ? 1 : count($turmas);
if ($encerradas !== []):
    $linkFechamento = URL . '/admin/fechamento' . ($turmaSel > 0 ? '/turma/' . $turmaSel : '') . '?ano_letivo=' . $anoLetivo;
?>
<div class="mb-6 rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm text-gray-700">
    <?php if (count($encerradas) >= $nTurmas): ?>
    <?= $turmaSel > 0 ? 'Ano encerrado para esta turma' : 'Ano encerrado para as turmas deste ano' ?>: o resultado está no <a class="underline" href="<?= $e($linkFechamento) ?>">Fechamento</a>.
    <?php else: ?>
    <?= count($encerradas) ?> turma(s) com o ano encerrado ficam fora do aviso: o resultado delas está no <a class="underline" href="<?= $e($linkFechamento) ?>">Fechamento</a>.
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="grid grid-cols-2 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-sm border border-red-200 p-4">
        <p class="text-xs font-medium text-red-700 uppercase"><?= $e(RiscoAcademicoService::NIVEIS['perigo']) ?></p>
        <p class="text-2xl font-semibold text-red-800"><?= (int) $contagem['perigo'] ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-amber-200 p-4">
        <p class="text-xs font-medium text-amber-700 uppercase"><?= $e(RiscoAcademicoService::NIVEIS['atencao']) ?></p>
        <p class="text-2xl font-semibold text-amber-800"><?= (int) $contagem['atencao'] ?></p>
    </div>
</div>

<div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
    <?php if ($alunos === []): ?>
    <p class="p-6 text-sm text-gray-500">Nenhum aluno em risco com este filtro.</p>
    <?php else: ?>
    <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50">
            <tr>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Aluno</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Turma</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nível</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Motivos</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            <?php foreach ($alunos as $a): $perigo = $a['nivel'] === 'perigo'; ?>
            <tr>
                <td class="px-4 py-3"><a href="<?= URL ?>/admin/students/<?= (int) $a['aluno_id'] ?>" class="text-purple-700 hover:underline"><?= $e($a['nome']) ?></a></td>
                <td class="px-4 py-3 text-gray-700"><?= $e($a['turma_nome']) ?></td>
                <td class="px-4 py-3"><span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold <?= $perigo ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800' ?>"><?= $e(RiscoAcademicoService::NIVEIS[$a['nivel']] ?? $a['nivel']) ?></span></td>
                <td class="px-4 py-3">
                    <ul class="space-y-1">
                        <?php foreach ($a['motivos'] as $m): ?>
                        <li class="<?= $m['nivel'] === 'perigo' ? 'text-red-800' : 'text-amber-800' ?>"><?= $e($m['texto']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php if (\App\Core\PadraoEduca::ativo()): // decisão 25: só com o padrão Educa ?>
<?php if (!empty($flash['message'] ?? null)): ?>
<p class="mt-4 text-sm <?= ($flash['type'] ?? '') === 'error' ? 'text-red-700' : 'text-green-700' ?>"><?= $e($flash['message']) ?></p>
<?php endif; ?>
<div class="mt-6 bg-white rounded-xl shadow-sm border border-gray-200 p-4 text-sm text-gray-700">
    <p class="font-medium text-gray-900">Professores</p>
    <?php if (!empty($pode_alterar)): ?>
    <form method="POST" action="<?= URL ?>/admin/fechamento/risco/professores" class="mt-2 flex items-center gap-3">
        <input type="hidden" name="csrf_token" value="<?= $e($csrf_token ?? '') ?>">
        <label class="inline-flex items-center gap-2"><input type="checkbox" name="professor_alunos_risco" value="1" <?= !empty($professor_liberado) ? 'checked' : '' ?>> Professores veem os alunos em risco das turmas e matérias deles</label>
        <button type="submit" class="px-3 py-1.5 rounded-lg border border-gray-300 bg-white hover:bg-gray-50">Salvar</button>
    </form>
    <?php else: ?>
    <p class="mt-1"><?= !empty($professor_liberado) ? 'Os professores veem os alunos em risco das turmas e matérias deles.' : 'Os professores não veem o aviso.' ?></p>
    <?php endif; ?>
</div>
<?php endif; ?>
