<?php

$contagem = is_array($contagem ?? null) ? $contagem : [];
$anoLetivo = (int) ($ano_letivo ?? date('Y'));
$novos = is_array($contagem['novos'] ?? null) ? $contagem['novos'] : [];
$erros = is_array($contagem['erros'] ?? null) ? $contagem['erros'] : [];
$turmasComNovos = [];
foreach ($novos as $n) {
    $turmasComNovos[(int) ($n['turma_id'] ?? 0)] = true;
}
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$page_header_title = 'Componente sem nota';
$page_header_subtitle = 'Só leitura. Quem passa a ter "Notas incompletas" quando todo componente ativo da matriz precisar de nota no ano. Nada é gravado.';
ob_start();
?>
<a href="<?= URL ?>/admin/fechamento" class="text-gray-600 hover:text-gray-900 text-sm">← Fechamento</a>
<?php
$page_header_actions = ob_get_clean();
include __DIR__ . '/../../../../Views/admin/_partials/page_header_list.php';
?>

<form method="GET" action="<?= URL ?>/admin/fechamento/notas-incompletas" class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-6 grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
    <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Ano letivo</label>
        <select name="ano_letivo" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
            <?php foreach (($anos ?? []) as $ano): ?>
                <option value="<?= (int) $ano ?>" <?= $anoLetivo === (int) $ano ? 'selected' : '' ?>><?= (int) $ano ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="inline-flex items-center justify-center px-4 py-2.5 rounded-lg text-sm font-medium border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Contar</button>
</form>

<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6" id="contagem-resumo">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <p class="text-xs font-medium text-gray-500 uppercase">Turmas abertas</p>
        <p class="text-2xl font-semibold text-gray-900" data-campo="turmas_abertas"><?= (int) ($contagem['turmas_abertas'] ?? 0) ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <p class="text-xs font-medium text-gray-500 uppercase">Alunos não homologados</p>
        <p class="text-2xl font-semibold text-gray-900" data-campo="alunos_abertos"><?= (int) ($contagem['alunos_abertos'] ?? 0) ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <p class="text-xs font-medium text-gray-500 uppercase">Passam a ter pendência</p>
        <p class="text-2xl font-semibold text-gray-900" data-campo="novos"><?= count($novos) ?></p>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <p class="text-xs font-medium text-gray-500 uppercase">Turmas afetadas</p>
        <p class="text-2xl font-semibold text-gray-900" data-campo="turmas_afetadas"><?= count($turmasComNovos) ?></p>
    </div>
</div>

<?php if ($erros !== []): ?>
<div class="mb-6 p-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm">
    <p class="font-medium mb-1">Turmas que não puderam ser lidas</p>
    <ul class="list-disc ml-5">
        <?php foreach ($erros as $er): ?>
            <li><?= $e($er['turma'] ?? '') ?>: <?= $e($er['erro'] ?? '') ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200" id="contagem-novos">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Turma</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Aluno</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Resultado hoje</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Componentes sem nota</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php if ($novos === []): ?>
                <tr><td colspan="4" class="px-6 py-6 text-sm text-gray-500">Ninguém passa a ter pendência neste ano letivo.</td></tr>
                <?php endif; ?>
                <?php foreach ($novos as $n): ?>
                <tr>
                    <td class="px-6 py-3 text-sm text-gray-900">
                        <a class="text-blue-600 hover:underline" href="<?= URL ?>/admin/fechamento/turma/<?= (int) $n['turma_id'] ?>?ano_letivo=<?= $anoLetivo ?>&periodo_tipo=ano&periodo_numero=0"><?= $e($n['turma']) ?></a>
                    </td>
                    <td class="px-6 py-3 text-sm text-gray-900"><?= $e($n['aluno']) ?></td>
                    <td class="px-6 py-3 text-sm text-gray-700"><?= $e($n['rotulo_hoje']) ?></td>
                    <td class="px-6 py-3 text-sm text-gray-700"><?= $e(implode(', ', (array) $n['componentes'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
