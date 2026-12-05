<?php
$escola_id = (int) ($escola_id ?? 0);
$csrf = htmlspecialchars((string) ($csrf_token ?? ''));
$tabelas_prontas = !empty($tabelas_prontas);
$catalogo = $catalogo ?? [];
$cfg = is_array($config_escola ?? null) ? $config_escola : null;
$status = $status_app ?? ['master_autoriza' => false, 'escola_habilita' => false, 'disponivel' => false, 'motivo' => null];
$contagem = $contagem_vinculos ?? ['ativo' => 0, 'pendente' => 0, 'revogado' => 0, 'bloqueado' => 0];
$featuresGlobais = $features_globais ?? [];
$featuresMaster = is_array($cfg['features_master'] ?? null) ? $cfg['features_master'] : [];
?>
<div class="space-y-6">
    <div>
        <h3 class="text-lg font-semibold text-slate-800">App Educa</h3>
        <p class="text-sm text-slate-600 mt-1">Aplicativo multi-escola dos responsáveis. A escola só aparece no app depois que o master autoriza aqui e a escola habilita no próprio painel.</p>
    </div>

    <?php if (!$tabelas_prontas): ?>
        <div class="px-4 py-3 rounded-lg border border-amber-200 bg-amber-50 text-amber-800 text-sm"><?= htmlspecialchars((string) ($aviso_migration ?? '')) ?></div>
    <?php else: ?>
        <div class="grid grid-cols-2 gap-3 text-sm">
            <div class="rounded-lg border border-slate-200 p-3">
                <div class="text-xs text-slate-500">Master</div>
                <div class="font-semibold <?= $status['master_autoriza'] ? 'text-green-700' : 'text-slate-700' ?>"><?= $status['master_autoriza'] ? 'Autorizado' : 'Não autorizado' ?></div>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <div class="text-xs text-slate-500">Escola</div>
                <div class="font-semibold <?= $status['escola_habilita'] ? 'text-green-700' : 'text-slate-700' ?>"><?= $status['escola_habilita'] ? 'Habilitado' : 'Desabilitado' ?></div>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <div class="text-xs text-slate-500">Código da escola</div>
                <div class="font-mono font-semibold text-slate-800"><?= htmlspecialchars((string) ($cfg['codigo_escola'] ?? '—')) ?></div>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <div class="text-xs text-slate-500">Vínculos ativos</div>
                <div class="font-semibold text-slate-800"><?= (int) $contagem['ativo'] ?></div>
            </div>
        </div>
        <?php if (!empty($status['motivo'])): ?>
            <p class="text-sm text-amber-700"><?= htmlspecialchars((string) $status['motivo']) ?></p>
        <?php endif; ?>

        <form method="post" action="<?= URL ?>/master/escolas/<?= $escola_id ?>/aplicativos" class="space-y-4">
            <input type="hidden" name="_token" value="<?= $csrf ?>">
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="master_autoriza" value="1" class="rounded border-slate-300" <?= $status['master_autoriza'] ? 'checked' : '' ?>>
                Autorizar o App Educa nesta escola
            </label>
            <div>
                <h4 class="text-sm font-semibold text-slate-800 mb-2">Funcionalidades liberadas pelo master</h4>
                <p class="text-xs text-slate-500 mb-3">A escola só consegue ligar o que estiver marcado aqui. Itens bloqueados globalmente aparecem desabilitados.</p>
                <div class="space-y-2">
                    <?php foreach ($catalogo as $chave => $info): ?>
                        <?php
                        $bloqueadaGlobal = array_key_exists($chave, $featuresGlobais) && !$featuresGlobais[$chave];
                        $marcada = !array_key_exists($chave, $featuresMaster) || !empty($featuresMaster[$chave]);
                        ?>
                        <label class="flex items-start gap-2 text-sm <?= $bloqueadaGlobal ? 'text-slate-400' : 'text-slate-700' ?>">
                            <input type="checkbox" name="features[<?= htmlspecialchars($chave) ?>]" value="1" class="mt-0.5 rounded border-slate-300" <?= $marcada ? 'checked' : '' ?> <?= $bloqueadaGlobal ? 'disabled' : '' ?>>
                            <span><?= htmlspecialchars($info['label']) ?><?= $bloqueadaGlobal ? ' (bloqueada globalmente)' : '' ?><span class="block text-xs text-slate-500"><?= htmlspecialchars($info['descricao']) ?></span></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <button type="submit" class="px-5 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 text-sm font-medium">Salvar</button>
        </form>
    <?php endif; ?>
</div>
