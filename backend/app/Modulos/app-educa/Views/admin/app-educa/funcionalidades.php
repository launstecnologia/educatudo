<?php
$aba = 'funcionalidades';
$titulo_pagina = 'Funcionalidades do aplicativo';
$subtitulo_pagina = 'Escolha o que os responsáveis veem. Itens bloqueados pelo EducaTudo não podem ser ligados.';
include __DIR__ . '/_menu.php';
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$autorizado = !empty($status['master_autoriza']);
$catalogo = $catalogo ?? [];
$liberadas = $liberadas_master ?? [];
$ligadas = $ligadas_escola ?? [];
?>
<?php if (!empty($tabelas_prontas)): ?>
<div class="bg-white rounded-xl shadow-lg p-6 w-full">
    <?php if (!$autorizado): ?>
        <p class="mb-6 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">Disponível depois que o EducaTudo autorizar o App Educa para a escola.</p>
    <?php endif; ?>
    <form method="POST" action="<?= $e($base_url) ?>/funcionalidades">
        <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
            <?php foreach ($catalogo as $chave => $info):
                $rotulo = is_array($info) ? (string) ($info['label'] ?? $info['rotulo'] ?? $chave) : (string) $info;
                $liberada = !empty($liberadas[$chave]);
                // Chave ausente na escola = ligada (padrão do serviço).
                $ligada = $liberada && (!array_key_exists($chave, $ligadas) || !empty($ligadas[$chave]));
            ?>
                <label class="flex items-center gap-3 rounded-lg border border-gray-200 px-4 py-3 text-sm <?= $liberada ? 'text-gray-800' : 'text-gray-400 bg-gray-50' ?>">
                    <input type="checkbox" name="features[<?= $e($chave) ?>]" value="1" class="rounded border-gray-300" <?= $ligada ? 'checked' : '' ?> <?= $liberada ? '' : 'disabled' ?>>
                    <span><span class="font-medium"><?= $e($rotulo) ?></span><?php if (is_array($info) && !empty($info['descricao'])): ?><span class="block text-xs text-gray-500"><?= $e($info['descricao']) ?></span><?php endif; ?></span>
                    <?php if (!$liberada): ?><span class="ml-auto text-xs">bloqueado pelo EducaTudo</span><?php endif; ?>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="flex justify-end space-x-4">
            <button type="submit" class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 <?= $autorizado ? '' : 'opacity-50 cursor-not-allowed' ?>" <?= $autorizado ? '' : 'disabled' ?>>Salvar funcionalidades</button>
        </div>
    </form>
</div>
<?php endif; ?>
