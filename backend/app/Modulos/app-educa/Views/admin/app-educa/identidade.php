<?php
$aba = 'identidade';
$titulo_pagina = 'Identidade no aplicativo';
$subtitulo_pagina = 'Nome, cor, logo e mensagem que o responsável vê ao vincular a escola.';
include __DIR__ . '/_menu.php';
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$config = $config ?? null;
$autorizado = !empty($status['master_autoriza']);
$cor = (string) ($config['cor_primaria'] ?? '');
$permiteCodigo = (int) ($config['permite_codigo'] ?? 1) === 1;
$permiteConvite = (int) ($config['permite_convite'] ?? 1) === 1;
$input = 'w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent';
?>
<?php if (!empty($tabelas_prontas)): ?>
<div class="bg-white rounded-xl shadow-lg p-6 w-full">
    <?php if (!$autorizado): ?>
        <p class="mb-6 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">Disponível depois que o EducaTudo autorizar o App Educa para a escola.</p>
    <?php endif; ?>
    <form method="POST" action="<?= $e($base_url) ?>/identidade">
        <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2" for="nome_exibicao">Nome no aplicativo</label>
                <input id="nome_exibicao" name="nome_exibicao" maxlength="160" value="<?= $e($config['nome_exibicao'] ?? '') ?>" placeholder="<?= $e($config['escola_nome'] ?? '') ?>" class="<?= $input ?>">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2" for="cor_primaria">Cor principal</label>
                <div class="flex items-center gap-3">
                    <input id="cor_picker" type="color" value="<?= $e($cor !== '' ? $cor : '#7c3aed') ?>" class="h-10 w-14 rounded border border-gray-300" aria-label="Selecionar cor">
                    <input id="cor_primaria" name="cor_primaria" maxlength="7" value="<?= $e($cor) ?>" placeholder="#7C3AED" class="<?= $input ?>">
                </div>
            </div>
        </div>
        <div class="mb-6">
            <label class="block text-sm font-medium text-gray-700 mb-2" for="logo_url">URL da logo (https)</label>
            <input id="logo_url" name="logo_url" maxlength="500" value="<?= $e($config['logo_url'] ?? '') ?>" class="<?= $input ?>">
        </div>
        <div class="mb-6">
            <label class="block text-sm font-medium text-gray-700 mb-2" for="mensagem_boas_vindas">Mensagem de boas-vindas</label>
            <textarea id="mensagem_boas_vindas" name="mensagem_boas_vindas" rows="3" maxlength="500" class="<?= $input ?>"><?= $e($config['mensagem_boas_vindas'] ?? '') ?></textarea>
        </div>
        <fieldset class="mb-6">
            <legend class="block text-sm font-medium text-gray-700 mb-2">Como o responsável pode vincular</legend>
            <label class="flex items-center gap-2 text-sm text-gray-700 mb-2">
                <input type="checkbox" name="permite_codigo" value="1" class="rounded border-gray-300" <?= $permiteCodigo ? 'checked' : '' ?>>
                Código da escola + CPF e senha do portal
            </label>
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="permite_convite" value="1" class="rounded border-gray-300" <?= $permiteConvite ? 'checked' : '' ?>>
                Convite individual (link ou QR)
            </label>
        </fieldset>
        <div class="flex justify-end space-x-4">
            <button type="submit" class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 <?= $autorizado ? '' : 'opacity-50 cursor-not-allowed' ?>" <?= $autorizado ? '' : 'disabled' ?>>Salvar identidade</button>
        </div>
    </form>
</div>
<script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
(function () {
    var picker = document.getElementById('cor_picker');
    var campo = document.getElementById('cor_primaria');
    if (!picker || !campo) { return; }
    picker.addEventListener('input', function () { campo.value = picker.value.toUpperCase(); });
})();
</script>
<?php endif; ?>
