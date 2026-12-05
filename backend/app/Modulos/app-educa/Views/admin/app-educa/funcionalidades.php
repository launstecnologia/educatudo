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
$cspNonce = $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce();
?>
<?php if (!empty($tabelas_prontas)): ?>
<style>
.lx-flag { display: inline-flex; align-items: center; gap: 0.55rem; color: #4b5563; font-size: 0.8125rem; font-weight: 500; cursor: pointer; user-select: none; }
.lx-flag input { position: absolute; opacity: 0; pointer-events: none; width: 0; height: 0; }
.lx-flag .lx-switch { position: relative; width: 2.25rem; height: 1.25rem; border-radius: 9999px; background: #d1d5db; flex-shrink: 0; transition: background 0.15s ease; }
.lx-flag .lx-switch::after { content: ''; position: absolute; top: 0.125rem; left: 0.125rem; width: 1rem; height: 1rem; border-radius: 9999px; background: #fff; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.2); transition: transform 0.15s ease; }
.lx-flag.is-on { color: var(--primary-color); }
.lx-flag.is-on .lx-switch { background: var(--primary-color); }
.lx-flag.is-on .lx-switch::after { transform: translateX(1rem); }
.lx-flag.is-disabled { opacity: 0.55; cursor: not-allowed; }
.lx-flag.is-disabled.is-on { color: #9ca3af; }
.lx-flag.is-disabled.is-on .lx-switch { background: #d1d5db; }
</style>

<div class="space-y-6 w-full">
    <?php if (!$autorizado): ?>
        <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">Disponível depois que o EducaTudo autorizar o App Educa para a escola.</p>
    <?php endif; ?>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">O que o responsável vê no app</p>
                    <p class="text-sm text-gray-500 mt-0.5">Ligue só o que a escola quer liberar. Itens bloqueados pelo EducaTudo ficam desligados.</p>
                </div>
            </div>
        </div>
        <div class="p-5">
            <form id="form-appeduca-funcionalidades" method="POST" action="<?= $e($base_url) ?>/funcionalidades" class="space-y-6">
                <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($catalogo as $chave => $info):
                        $rotulo = is_array($info) ? (string) ($info['label'] ?? $info['rotulo'] ?? $chave) : (string) $info;
                        $descricao = is_array($info) ? trim((string) ($info['descricao'] ?? '')) : '';
                        $liberada = !empty($liberadas[$chave]);
                        // Chave ausente na escola = ligada (padrão do serviço).
                        $ligada = $liberada && (!array_key_exists($chave, $ligadas) || !empty($ligadas[$chave]));
                        $podeEditar = $autorizado && $liberada;
                        ?>
                    <div class="flex items-start justify-between gap-4 rounded-xl border border-gray-200 px-4 py-3 <?= $liberada ? 'bg-white' : 'bg-gray-50' ?>">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900"><?= $e($rotulo) ?></p>
                            <?php if ($descricao !== ''): ?>
                                <p class="text-xs text-gray-500 mt-0.5"><?= $e($descricao) ?></p>
                            <?php endif; ?>
                            <?php if (!$liberada): ?>
                                <p class="text-[11px] text-amber-700 mt-1">Bloqueado pelo EducaTudo</p>
                            <?php endif; ?>
                        </div>
                        <label class="lx-flag shrink-0 <?= $ligada ? 'is-on' : '' ?> <?= $podeEditar ? '' : 'is-disabled' ?>">
                            <input type="checkbox"
                                   name="features[<?= $e($chave) ?>]"
                                   value="1"
                                   <?= $ligada ? 'checked' : '' ?>
                                   <?= $podeEditar ? '' : 'disabled' ?>>
                            <span class="lx-switch" aria-hidden="true"></span>
                            <span class="sr-only"><?= $e($rotulo) ?></span>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 <?= $autorizado ? '' : 'opacity-50 cursor-not-allowed' ?>" <?= $autorizado ? '' : 'disabled' ?>>Salvar funcionalidades</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script <?= $cspNonce ?>>
(function () {
    function syncFlag(label) {
        var input = label.querySelector('input');
        if (!input) return;
        label.classList.toggle('is-on', !!input.checked);
    }
    document.querySelectorAll('#form-appeduca-funcionalidades .lx-flag').forEach(function (label) {
        var input = label.querySelector('input');
        if (!input || input.disabled) return;
        input.addEventListener('change', function () { syncFlag(label); });
        syncFlag(label);
    });
})();
</script>
<?php endif; ?>
