<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$provedores = $provedores ?? [];
$mapa = $mapa ?? [];
$flash = $flash ?? null;
$erro_tabela = $erro_tabela ?? null;
$csrf_token = $csrf_token ?? '';
?>
<div class="w-full space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900"><?= $esc($page_title ?? 'Catálogo bancário') ?></h1>
        <p class="text-slate-600 mt-1 text-sm">Instituições que a escola pode escolher. O Asaas desta lista é a conta da escola. O faturamento da plataforma continua em Asaas de créditos.</p>
    </div>

    <?php if (!empty($flash['message'])): ?>
    <div class="rounded-lg px-4 py-3 text-sm <?= ($flash['type'] ?? '') === 'error' ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-green-50 text-green-800 border border-green-200' ?>">
        <?= $esc($flash['message']) ?>
    </div>
    <?php endif; ?>

    <?php if ($erro_tabela): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-900 text-sm rounded-lg p-4"><?= $esc($erro_tabela) ?></div>
    <?php else: ?>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 w-full overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase">Instituição</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase">Contrato</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase">Disponível</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-slate-500 uppercase">Ação</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 text-sm text-slate-700">
            <?php foreach ($provedores as $item): ?>
                <tr>
                    <td class="px-6 py-4">
                        <div class="font-medium text-slate-900"><?= $esc($item['nome']) ?></div>
                        <div class="text-slate-500"><?= $esc($item['codigo']) ?></div>
                    </td>
                    <td class="px-6 py-4"><?= $esc($item['versao_contrato']) ?></td>
                    <td class="px-6 py-4"><?= (int) $item['habilitado'] === 1 ? 'Sim' : 'Não' ?></td>
                    <td class="px-6 py-4 text-right">
                        <form method="post" action="<?= URL ?>/master/bancario/habilitar" class="inline">
                            <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
                            <input type="hidden" name="codigo" value="<?= $esc($item['codigo']) ?>">
                            <input type="hidden" name="habilitado" value="<?= (int) $item['habilitado'] === 1 ? '0' : '1' ?>">
                            <button type="submit" class="px-3 py-1.5 rounded-lg border border-slate-300 text-sm bg-white hover:bg-slate-50">
                                <?= (int) $item['habilitado'] === 1 ? 'Desligar' : 'Ligar' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="text-xs text-slate-500">Disponível Sim libera a escola. O botão Desligar tira o banco da tela da escola. O provedor simulado não aparece lá. Ligá-lo não emite cobrança.</p>

    <div class="bg-white rounded-xl shadow-sm border border-slate-200 w-full overflow-x-auto">
        <div class="px-6 py-4 border-b border-slate-200">
            <p class="text-sm font-semibold text-slate-900">Mapa das escolas</p>
            <p class="text-sm text-slate-500">Identificador da integração e saúde. Sem chave, certificado ou payload.</p>
        </div>
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase">Escola</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase">Instituição</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase">Ambiente</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase">Saúde</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 text-slate-700">
            <?php if ($mapa === []): ?>
                <tr><td colspan="4" class="px-6 py-8 text-slate-500">Nenhuma escola gravou integração ainda.</td></tr>
            <?php endif; ?>
            <?php foreach ($mapa as $linha): ?>
                <tr>
                    <td class="px-6 py-4"><?= (int) $linha['escola_id'] ?></td>
                    <td class="px-6 py-4"><?= $esc($linha['provedor_codigo']) ?></td>
                    <td class="px-6 py-4"><?= $esc($linha['ambiente']) ?></td>
                    <td class="px-6 py-4"><?= $esc($linha['status_saude'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
