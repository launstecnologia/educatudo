<?php
$aba = 'index';
$titulo_pagina = 'App Educa';
include __DIR__ . '/_menu.php';
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$status = $status ?? [];
$contagem = $contagem ?? [];
$config = $config ?? null;
$autorizado = !empty($status['master_autoriza']);
$habilitado = !empty($status['escola_habilita']);
$disponivel = !empty($status['disponivel']);
$codigo = $config['codigo_escola'] ?? null;
?>
<?php if (!empty($tabelas_prontas)): ?>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 w-full">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full">
        <h3 class="text-lg font-semibold text-gray-900 mb-4">Situação</h3>
        <dl class="space-y-3 text-sm">
            <div class="flex justify-between"><dt class="text-gray-600">Autorizado pelo EducaTudo</dt>
                <dd><span class="px-2 py-1 rounded-full text-xs font-semibold <?= $autorizado ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700' ?>"><?= $autorizado ? 'Sim' : 'Aguardando' ?></span></dd></div>
            <div class="flex justify-between"><dt class="text-gray-600">Habilitado pela escola</dt>
                <dd><span class="px-2 py-1 rounded-full text-xs font-semibold <?= $habilitado ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700' ?>"><?= $habilitado ? 'Sim' : 'Não' ?></span></dd></div>
            <div class="flex justify-between"><dt class="text-gray-600">Disponível para os responsáveis</dt>
                <dd><span class="px-2 py-1 rounded-full text-xs font-semibold <?= $disponivel ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800' ?>"><?= $disponivel ? 'Sim' : 'Não' ?></span></dd></div>
        </dl>
        <?php if (!$disponivel && !empty($status['motivo'])): ?>
            <p class="mt-4 text-sm text-gray-600"><?= $e($status['motivo']) ?></p>
        <?php endif; ?>

        <form method="POST" action="<?= $e($base_url) ?>/habilitar" class="mt-6">
            <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
            <?php if ($habilitado): ?>
                <input type="hidden" name="habilita" value="0">
                <button type="submit" class="px-5 py-2.5 rounded-lg border border-red-300 text-red-700 font-semibold hover:bg-red-50"
                        onclick="return confirm('Desabilitar o App Educa? Os responsáveis perdem o acesso até você habilitar de novo.');">
                    Desabilitar para a escola
                </button>
            <?php else: ?>
                <input type="hidden" name="habilita" value="1">
                <button type="submit" class="btn-primary-custom px-5 py-2.5 rounded-lg font-semibold hover:opacity-90 <?= $autorizado ? '' : 'opacity-50 cursor-not-allowed' ?>" <?= $autorizado ? '' : 'disabled' ?>>
                    Habilitar para a escola
                </button>
                <?php if (!$autorizado): ?>
                    <p class="mt-2 text-xs text-gray-500">Só é possível habilitar depois que o EducaTudo autorizar a escola.</p>
                <?php endif; ?>
            <?php endif; ?>
        </form>
    </div>

    <div class="bg-white rounded-xl shadow-lg p-6 w-full">
        <h3 class="text-lg font-semibold text-gray-900 mb-4">Vínculos dos responsáveis</h3>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-center">
            <?php foreach (['ativo' => 'Ativos', 'pendente' => 'Pendentes', 'bloqueado' => 'Bloqueados', 'revogado' => 'Revogados'] as $k => $rotulo): ?>
                <div class="rounded-lg bg-gray-50 p-4">
                    <div class="text-2xl font-bold text-gray-900"><?= (int) ($contagem[$k] ?? 0) ?></div>
                    <div class="text-xs text-gray-600"><?= $e($rotulo) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <a href="<?= $e($base_url) ?>/vinculos" class="inline-block mt-4 text-sm text-gray-700 hover:text-gray-900 underline">Gerenciar vínculos</a>
    </div>
</div>

<div class="bg-white rounded-xl shadow-lg p-6 w-full mt-6">
    <h3 class="text-lg font-semibold text-gray-900 mb-1">Código da escola</h3>
    <p class="text-sm text-gray-600 mb-6">O responsável digita o código (ou lê o QR) no app e confirma com CPF e senha do portal. Para ver o código, a escola precisa estar habilitada.</p>
    <?php if ($codigo !== null && $disponivel): ?>
        <div class="flex flex-col md:flex-row md:items-center gap-8">
            <?php if (!empty($qr_codigo)): ?>
                <img src="<?= $e($qr_codigo) ?>" alt="QR Code do código da escola" class="w-48 h-48 border border-gray-200 rounded-lg p-2 bg-white">
            <?php endif; ?>
            <div>
                <div class="text-xs uppercase tracking-wide text-gray-500">Código</div>
                <div class="text-3xl font-mono font-bold tracking-widest text-gray-900 select-all"><?= $e($codigo) ?></div>
                <div class="mt-2 text-xs text-gray-500">Link do app: <span class="font-mono"><?= $e($deep_link_codigo ?? '') ?></span></div>
                <form method="POST" action="<?= $e($base_url) ?>/codigo/gerar" class="mt-4">
                    <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
                    <button type="submit" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50"
                            onclick="return confirm('Gerar um novo código? O atual deixa de funcionar imediatamente e QR codes já impressos param de valer.');">
                        Gerar novo código
                    </button>
                </form>
            </div>
        </div>
    <?php else: ?>
        <p class="text-sm text-gray-500">O código aparece aqui quando o App Educa estiver disponível para a escola.</p>
    <?php endif; ?>
</div>

<?php if (!empty($auditoria)): ?>
<div class="bg-white rounded-xl shadow-lg p-6 w-full mt-6">
    <h3 class="text-lg font-semibold text-gray-900 mb-4">Atividade recente</h3>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead><tr class="text-left text-gray-500 border-b"><th class="py-2 pr-4">Quando</th><th class="py-2 pr-4">Ação</th><th class="py-2">Origem</th></tr></thead>
            <tbody>
            <?php foreach ($auditoria as $a): ?>
                <tr class="border-b last:border-0">
                    <td class="py-2 pr-4 text-gray-600"><?= $e(date('d/m/Y H:i', strtotime((string) $a['criado_em']))) ?></td>
                    <td class="py-2 pr-4 text-gray-900"><?= $e(str_replace('_', ' ', (string) $a['acao'])) ?></td>
                    <td class="py-2 text-gray-600"><?= $e($a['ator']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
