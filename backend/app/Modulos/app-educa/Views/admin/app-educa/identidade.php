<?php
$aba = 'identidade';
$titulo_pagina = 'Identidade no aplicativo';
$subtitulo_pagina = 'Nome, cor e logo que o responsável vê ao vincular a escola. Se vazio, o app usa a aparência já configurada em Z Configurações → Aparência.';
include __DIR__ . '/_menu.php';
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$config = $config ?? null;
$autorizado = !empty($status['master_autoriza']);
$cor = (string) ($config['cor_primaria'] ?? '');
$logo = (string) ($config['logo_url'] ?? '');
$permiteCodigo = (int) ($config['permite_codigo'] ?? 1) === 1;
$permiteConvite = (int) ($config['permite_convite'] ?? 1) === 1;
$input = 'w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent';

// Sugestão a partir da aparência da escola (tenant).
$sugestaoCor = '';
$sugestaoLogo = '';
try {
    if (class_exists(\App\Core\LayoutHelper::class, false) || true) {
        $sugestaoCor = trim((string) \App\Core\LayoutHelper::get('button_primary_color', ''));
        if ($sugestaoCor === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $sugestaoCor)) {
            $sugestaoCor = trim((string) \App\Core\LayoutHelper::get('primary_color', ''));
        }
        foreach (['logo_1x1_url', 'logo_login_url', 'logo_url', 'logo_navbar_url'] as $chaveLogo) {
            $candidato = trim((string) \App\Core\LayoutHelper::get($chaveLogo, ''));
            if ($candidato !== '') {
                $sugestaoLogo = $candidato;
                break;
            }
        }
    }
} catch (\Throwable $ignore) {
    $sugestaoCor = '';
    $sugestaoLogo = '';
}
$corPreview = $cor !== '' ? $cor : ($sugestaoCor !== '' ? $sugestaoCor : '#7c3aed');
$logoPreview = $logo !== '' ? $logo : $sugestaoLogo;
?>
<?php if (!empty($tabelas_prontas)): ?>
<div class="space-y-6 w-full">
    <?php if (!$autorizado): ?>
        <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">Disponível depois que o EducaTudo autorizar o App Educa para a escola.</p>
    <?php endif; ?>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Prévia no aplicativo</p>
                    <p class="text-sm text-gray-500 mt-0.5">Como o responsável vê a escola na tela de vínculo.</p>
                </div>
            </div>
        </div>
        <div class="p-5">
            <div id="preview-card" class="rounded-2xl p-5 text-white flex items-center gap-4 max-w-xl" style="background: linear-gradient(135deg, #1e1b4b, <?= $e($corPreview) ?>);">
                <div class="bg-white rounded-2xl p-2 shrink-0">
                    <?php if ($logoPreview !== ''): ?>
                        <img id="preview-logo" src="<?= $e($logoPreview) ?>" alt="Logo" class="h-14 w-14 object-contain rounded-xl" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                        <div class="h-14 w-14 rounded-xl items-center justify-center font-bold text-xl hidden" style="display:none;color:<?= $e($corPreview) ?>;background:<?= $e($corPreview) ?>22" id="preview-fallback">E</div>
                    <?php else: ?>
                        <div id="preview-fallback" class="h-14 w-14 rounded-xl flex items-center justify-center font-bold text-xl" style="color:<?= $e($corPreview) ?>;background:<?= $e($corPreview) ?>22">E</div>
                        <img id="preview-logo" src="" alt="" class="h-14 w-14 object-contain rounded-xl hidden">
                    <?php endif; ?>
                </div>
                <div class="min-w-0">
                    <p id="preview-nome" class="text-lg font-bold truncate"><?= $e(($config['nome_exibicao'] ?? '') !== '' ? $config['nome_exibicao'] : ($config['escola_nome'] ?? 'Escola')) ?></p>
                    <p class="text-sm text-white/80">Código <?= $e($config['codigo_escola'] ?? '————————') ?></p>
                </div>
            </div>
            <?php if ($cor === '' || $logo === ''): ?>
                <p class="mt-3 text-xs text-gray-500">
                    Campos vazios usam automaticamente a aparência da escola
                    <?php if ($sugestaoCor !== '' || $sugestaoLogo !== ''): ?>
                        (cor <?= $e($sugestaoCor !== '' ? $sugestaoCor : '—') ?><?= $sugestaoLogo !== '' ? ', logo já cadastrada' : '' ?>).
                    <?php else: ?>
                        (configure também em Aparência / logos).
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">2</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Configuração</p>
                    <p class="text-sm text-gray-500 mt-0.5">Opcional: sobrescreve a aparência só no App Educa.</p>
                </div>
            </div>
            <?php if ($sugestaoCor !== '' || $sugestaoLogo !== ''): ?>
            <button type="button" id="btn-importar-aparencia" class="text-sm font-medium text-teal-700 hover:text-teal-900 px-3 py-1.5 rounded-lg border border-teal-200 bg-teal-50">
                Usar aparência da escola
            </button>
            <?php endif; ?>
        </div>
        <div class="p-5">
            <form method="POST" action="<?= $e($base_url) ?>/identidade" class="space-y-6">
                <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2" for="nome_exibicao">Nome no aplicativo</label>
                        <input id="nome_exibicao" name="nome_exibicao" maxlength="160" value="<?= $e($config['nome_exibicao'] ?? '') ?>" placeholder="<?= $e($config['escola_nome'] ?? '') ?>" class="<?= $input ?>">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2" for="cor_primaria">Cor principal</label>
                        <div class="flex items-center gap-3">
                            <input id="cor_picker" type="color" value="<?= $e($cor !== '' ? $cor : ($sugestaoCor !== '' ? $sugestaoCor : '#7c3aed')) ?>" class="h-10 w-14 rounded border border-gray-300" aria-label="Selecionar cor">
                            <input id="cor_primaria" name="cor_primaria" maxlength="7" value="<?= $e($cor) ?>" placeholder="<?= $e($sugestaoCor !== '' ? $sugestaoCor : '#7C3AED') ?>" class="<?= $input ?>">
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="logo_url">URL da logo (https ou caminho /…)</label>
                    <input id="logo_url" name="logo_url" maxlength="500" value="<?= $e($logo) ?>" placeholder="<?= $e($sugestaoLogo) ?>" class="<?= $input ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="mensagem_boas_vindas">Mensagem de boas-vindas</label>
                    <textarea id="mensagem_boas_vindas" name="mensagem_boas_vindas" rows="3" maxlength="500" class="<?= $input ?>"><?= $e($config['mensagem_boas_vindas'] ?? '') ?></textarea>
                </div>
                <fieldset>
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
    </div>
</div>
<script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
(function () {
    var picker = document.getElementById('cor_picker');
    var campo = document.getElementById('cor_primaria');
    var logoCampo = document.getElementById('logo_url');
    var nomeCampo = document.getElementById('nome_exibicao');
    var card = document.getElementById('preview-card');
    var previewLogo = document.getElementById('preview-logo');
    var previewNome = document.getElementById('preview-nome');
    var sugestaoCor = <?= json_encode($sugestaoCor, JSON_UNESCAPED_UNICODE) ?>;
    var sugestaoLogo = <?= json_encode($sugestaoLogo, JSON_UNESCAPED_UNICODE) ?>;
    var nomePadrao = <?= json_encode((string) ($config['escola_nome'] ?? 'Escola'), JSON_UNESCAPED_UNICODE) ?>;

    function atualizarPreview() {
        var cor = (campo && campo.value.trim()) || sugestaoCor || '#7c3aed';
        if (card) card.style.background = 'linear-gradient(135deg, #1e1b4b, ' + cor + ')';
        if (previewNome && nomeCampo) {
            previewNome.textContent = nomeCampo.value.trim() || nomePadrao;
        }
        if (previewLogo) {
            var url = (logoCampo && logoCampo.value.trim()) || sugestaoLogo || '';
            if (url) {
                previewLogo.src = url;
                previewLogo.classList.remove('hidden');
                previewLogo.style.display = '';
            }
        }
    }

    if (picker && campo) {
        picker.addEventListener('input', function () {
            campo.value = picker.value.toUpperCase();
            atualizarPreview();
        });
        campo.addEventListener('input', atualizarPreview);
    }
    if (logoCampo) logoCampo.addEventListener('input', atualizarPreview);
    if (nomeCampo) nomeCampo.addEventListener('input', atualizarPreview);

    var btn = document.getElementById('btn-importar-aparencia');
    if (btn) {
        btn.addEventListener('click', function () {
            if (sugestaoCor && campo) {
                campo.value = sugestaoCor.toUpperCase();
                if (picker) picker.value = sugestaoCor;
            }
            if (sugestaoLogo && logoCampo) logoCampo.value = sugestaoLogo;
            atualizarPreview();
        });
    }
})();
</script>
<?php endif; ?>
