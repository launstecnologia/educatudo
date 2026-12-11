<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$flash = $flash ?? null;
$ativo = $ativo ?? '';
?>
<div class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-gray-900"><?= $esc($page_title ?? 'Integração bancária') ?></h1>
            <p class="text-sm text-gray-500 mt-1">A escola escolhe o banco que recebe. O Asaas da plataforma continua só no faturamento do EducaTudo.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="<?= URL ?>/admin/finance/bancario" class="px-3 py-2 rounded-lg text-sm border <?= $ativo === 'integracoes' ? 'btn-primary-custom' : 'border-gray-300 text-gray-700 bg-white' ?>">Integrações</a>
            <a href="<?= URL ?>/admin/finance/bancario/rotas" class="px-3 py-2 rounded-lg text-sm border <?= $ativo === 'rotas' ? 'btn-primary-custom' : 'border-gray-300 text-gray-700 bg-white' ?>">Rotas</a>
            <a href="<?= URL ?>/admin/finance/bancario/perfis" class="px-3 py-2 rounded-lg text-sm border <?= $ativo === 'perfis' ? 'btn-primary-custom' : 'border-gray-300 text-gray-700 bg-white' ?>">Perfis</a>
            <a href="<?= URL ?>/admin/finance/bancario/emissao" class="px-3 py-2 rounded-lg text-sm border <?= $ativo === 'emissao' ? 'btn-primary-custom' : 'border-gray-300 text-gray-700 bg-white' ?>">Boletos do mês</a>
            <a href="<?= URL ?>/admin/finance/bancario/logs" class="px-3 py-2 rounded-lg text-sm border <?= $ativo === 'logs' ? 'btn-primary-custom' : 'border-gray-300 text-gray-700 bg-white' ?>">Logs</a>
            <a href="<?= URL ?>/admin/finance/bancario/sandbox" class="px-3 py-2 rounded-lg text-sm border <?= $ativo === 'sandbox' ? 'btn-primary-custom' : 'border-gray-300 text-gray-700 bg-white' ?>">Sandbox</a>
        </div>
    </div>
    <?php if (!empty($flash['message'])): ?>
    <div class="rounded-lg px-4 py-3 text-sm <?= ($flash['type'] ?? '') === 'error' ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-green-50 text-green-800 border border-green-200' ?>">
        <?= $esc($flash['message']) ?>
    </div>
    <?php endif; ?>
</div>
