<?php
$flash = $flash ?? ['message' => null, 'type' => 'info'];
$tabelas_prontas = !empty($tabelas_prontas);
$catalogo = $catalogo ?? [];
$escolas = $escolas ?? [];
$global = $global ?? [];
$featuresGlobais = is_array($global['features'] ?? null) ? $global['features'] : [];
$csrf = htmlspecialchars((string) ($csrf_token ?? ''));
?>
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">App Educa</h1>
        <p class="text-sm text-slate-600 mt-1">Aplicativo multi-escola dos responsáveis. Nenhuma escola usa o App Educa até o master autorizar e a escola habilitar.</p>
    </div>

    <?php if (!empty($flash['message'])): ?>
        <div class="px-4 py-3 rounded-lg border <?= ($flash['type'] ?? '') === 'error' ? 'bg-red-50 border-red-200 text-red-800' : 'bg-green-50 border-green-200 text-green-800' ?>"><?= htmlspecialchars($flash['message']) ?></div>
    <?php endif; ?>

    <?php if (!$tabelas_prontas): ?>
        <div class="px-4 py-3 rounded-lg border border-amber-200 bg-amber-50 text-amber-800 text-sm"><?= htmlspecialchars((string) ($aviso_migration ?? '')) ?></div>
    <?php else: ?>
    <form method="post" action="<?= URL ?>/master/app-educa" class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 w-full space-y-5">
        <input type="hidden" name="_token" value="<?= $csrf ?>">
        <h2 class="text-lg font-semibold text-slate-900">Configuração global</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="app_ativo" value="1" class="rounded border-slate-300" <?= !empty($global['app_ativo']) ? 'checked' : '' ?>>
                App Educa ativo (desligar bloqueia a API inteira)
            </label>
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="cadastro_aberto" value="1" class="rounded border-slate-300" <?= !empty($global['cadastro_aberto']) ? 'checked' : '' ?>>
                Cadastro de novas contas aberto
            </label>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1" for="termos_versao">Versão dos termos de uso</label>
                <input id="termos_versao" name="termos_versao" value="<?= htmlspecialchars((string) ($global['termos_versao'] ?? '1.0')) ?>" maxlength="20" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1" for="privacidade_versao">Versão da política de privacidade</label>
                <input id="privacidade_versao" name="privacidade_versao" value="<?= htmlspecialchars((string) ($global['privacidade_versao'] ?? '1.0')) ?>" maxlength="20" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm">
            </div>
        </div>
        <div>
            <h3 class="text-sm font-semibold text-slate-800 mb-2">Funcionalidades liberadas globalmente</h3>
            <p class="text-xs text-slate-500 mb-3">Uma funcionalidade desmarcada aqui some em todas as escolas, mesmo que o master a libere por escola.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                <?php foreach ($catalogo as $chave => $info): ?>
                    <label class="flex items-start gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="features[<?= htmlspecialchars($chave) ?>]" value="1" class="mt-0.5 rounded border-slate-300" <?= ($featuresGlobais[$chave] ?? true) ? 'checked' : '' ?>>
                        <span><?= htmlspecialchars($info['label']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <button type="submit" class="px-5 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 text-sm font-medium">Salvar configuração global</button>
    </form>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm w-full overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200">
            <h2 class="text-lg font-semibold text-slate-900">Escolas</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-6 py-3">Escola</th>
                        <th class="px-6 py-3">Master</th>
                        <th class="px-6 py-3">Escola</th>
                        <th class="px-6 py-3">Código</th>
                        <th class="px-6 py-3">Vínculos</th>
                        <th class="px-6 py-3 text-right">Ações</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                <?php foreach ($escolas as $e): ?>
                    <?php $autorizada = (int) $e['master_autoriza'] === 1; ?>
                    <tr>
                        <td class="px-6 py-3 font-medium text-slate-900">
                            <?= htmlspecialchars((string) $e['escola_nome']) ?>
                            <?php if ((int) $e['escola_ativa'] !== 1): ?><span class="ml-2 text-xs text-red-600">inativa</span><?php endif; ?>
                        </td>
                        <td class="px-6 py-3">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium <?= $autorizada ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-slate-100 text-slate-600' ?>"><?= $autorizada ? 'Autorizado' : 'Não autorizado' ?></span>
                        </td>
                        <td class="px-6 py-3">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium <?= (int) $e['escola_habilita'] === 1 ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-slate-100 text-slate-600' ?>"><?= (int) $e['escola_habilita'] === 1 ? 'Habilitado' : 'Desabilitado' ?></span>
                        </td>
                        <td class="px-6 py-3 font-mono text-xs text-slate-600"><?= htmlspecialchars((string) ($e['codigo_escola'] ?? '—')) ?></td>
                        <td class="px-6 py-3 text-slate-600"><?= (int) $e['vinculos_ativos'] ?></td>
                        <td class="px-6 py-3 text-right whitespace-nowrap">
                            <form method="post" action="<?= URL ?>/master/app-educa/escolas/<?= (int) $e['escola_id'] ?>/autorizar" class="inline">
                                <input type="hidden" name="_token" value="<?= $csrf ?>">
                                <input type="hidden" name="autoriza" value="<?= $autorizada ? '0' : '1' ?>">
                                <button type="submit" class="px-3 py-1.5 text-xs font-medium rounded-lg border <?= $autorizada ? 'border-red-200 text-red-700 hover:bg-red-50' : 'border-blue-200 text-blue-700 hover:bg-blue-50' ?>"><?= $autorizada ? 'Revogar' : 'Autorizar' ?></button>
                            </form>
                            <a href="<?= URL ?>/master/escolas/<?= (int) $e['escola_id'] ?>/aplicativos" class="ml-2 px-3 py-1.5 text-xs font-medium rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50">Configurar</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($escolas === []): ?>
                    <tr><td colspan="6" class="px-6 py-6 text-center text-slate-500">Nenhuma escola cadastrada.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
