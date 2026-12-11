<?php

use App\Modulos\Fechamento\Services\RiscoAcademicoService;

$alunos = is_array($alunos ?? null) ? $alunos : [];
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<div class="p-6">
    <h1 class="text-xl font-semibold text-gray-900">Alunos em risco · <?= (int) ($ano_letivo ?? date('Y')) ?></h1>
    <p class="mt-1 text-sm text-gray-600">Alunos das suas turmas com frequência perto do mínimo ou média parcial abaixo da mínima nas suas matérias. É um aviso: não muda nota nem situação e não vai à família.</p>
    <div class="mt-4 bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <?php if ($alunos === []): ?>
        <p class="p-6 text-sm text-gray-500">Nenhum aluno em risco nas suas turmas e matérias.</p>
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
                    <td class="px-4 py-3 text-gray-900"><?= $e($a['nome']) ?></td>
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
</div>
