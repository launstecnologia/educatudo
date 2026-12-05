<?php
$aba = 'identidade';
$titulo_pagina = 'Identidade no aplicativo';
$subtitulo_pagina = 'A logo e a cor da escola já entram no app. Só altere se quiser algo diferente só no App Educa.';
include __DIR__ . '/_menu.php';
$e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$config = $config ?? null;
$autorizado = !empty($status['master_autoriza']);
$permiteCodigo = (int) ($config['permite_codigo'] ?? 1) === 1;
$permiteConvite = (int) ($config['permite_convite'] ?? 1) === 1;
$input = 'w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent';

$corSalva = trim((string) ($config['cor_primaria'] ?? ''));
$logoSalva = trim((string) ($config['logo_url'] ?? ''));
$nomeSalvo = trim((string) ($config['nome_exibicao'] ?? ''));

// Aparência já cadastrada da escola (mesma lógica do menu/login — não prioriza logo_1x1,
// que em algumas escolas é só o ícone EducaTudo).
$aparenciaCor = '';
$aparenciaLogo = '';
try {
    $aparenciaCor = trim((string) \App\Core\LayoutHelper::get('button_primary_color', ''));
    if ($aparenciaCor === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $aparenciaCor)) {
        $aparenciaCor = trim((string) \App\Core\LayoutHelper::get('primary_color', ''));
    }
    if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $aparenciaCor)) {
        $aparenciaCor = '';
    } else {
        $aparenciaCor = strtoupper($aparenciaCor);
    }
    foreach ([
        \App\Core\LayoutHelper::getNavbarLogoUrl(),
        \App\Core\LayoutHelper::getLoginLogoUrl(),
        \App\Core\LayoutHelper::getDocumentLogoUrl(),
        \App\Core\LayoutHelper::getLogoHorizontalUrl(),
        \App\Core\LayoutHelper::getLogoUrl(),
        \App\Core\LayoutHelper::getLogo1x1Url(),
    ] as $candidato) {
        $candidato = trim((string) $candidato);
        if ($candidato !== '') {
            $aparenciaLogo = $candidato;
            break;
        }
    }
} catch (\Throwable $ignore) {
    $aparenciaCor = '';
    $aparenciaLogo = '';
}

// Se a logo salva for só a 1x1 (ícone EducaTudo em algumas escolas) e existir brasão/navbar, preferir o brasão.
$logo1x1 = '';
try {
    $logo1x1 = trim((string) \App\Core\LayoutHelper::getLogo1x1Url());
} catch (\Throwable $ignore) {
    $logo1x1 = '';
}
$logoSalvaEhSoIcone = $logoSalva !== '' && $logo1x1 !== '' && $logoSalva === $logo1x1
    && $aparenciaLogo !== '' && $aparenciaLogo !== $logo1x1;

// Campos já vêm preenchidos com a aparência da escola quando o App Educa ainda não sobrescreveu.
$cor = $corSalva !== '' ? $corSalva : $aparenciaCor;
$logo = ($logoSalva !== '' && !$logoSalvaEhSoIcone) ? $logoSalva : $aparenciaLogo;
$nome = $nomeSalvo !== '' ? $nomeSalvo : (string) ($config['escola_nome'] ?? '');
$usandoAparencia = ($corSalva === '' && ($logoSalva === '' || $logoSalvaEhSoIcone));

$baseUrlPublica = rtrim((string) (defined('URL') ? URL : ''), '/');
$urlLogoExibir = static function (string $path) use ($baseUrlPublica): string {
    $path = trim($path);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }
    if (str_starts_with($path, '/') && $baseUrlPublica !== '') {
        return $baseUrlPublica . $path;
    }
    return $path;
};
// Logos já cadastradas na aparência (para o seletor visual).
$logosDisponiveis = [];
$vistos = [];
$definirLogoOpcao = static function (string $chave, string $rotulo, string $url, bool $fundoEscuro = false) use (&$logosDisponiveis, &$vistos): void {
    $url = trim($url);
    if ($url === '' || isset($vistos[$url])) {
        return;
    }
    $vistos[$url] = true;
    $logosDisponiveis[] = [
        'chave' => $chave,
        'rotulo' => $rotulo,
        'url' => $url,
        'fundo_escuro' => $fundoEscuro,
    ];
};
try {
    // Preferir variantes coloridas no app (fundo claro); brancas por último.
    $definirLogoOpcao('padrao', 'Padrão (documentos)', (string) \App\Core\LayoutHelper::get('logo_url', ''), false);
    $definirLogoOpcao('login', 'Tela de login', (string) \App\Core\LayoutHelper::get('logo_login_url', ''), false);
    $definirLogoOpcao('horizontal', 'Horizontal', (string) \App\Core\LayoutHelper::getLogoHorizontalUrl(), false);
    $definirLogoOpcao('1x1', 'Quadrada (1x1)', (string) \App\Core\LayoutHelper::getLogo1x1Url(), false);
    $definirLogoOpcao('navbar', 'Menu / navbar', (string) \App\Core\LayoutHelper::get('logo_navbar_url', ''), true);
    $definirLogoOpcao('branca', 'Branca', (string) \App\Core\LayoutHelper::getLogoWhiteUrl(), true);
    $definirLogoOpcao('horizontal_branca', 'Horizontal branca', (string) \App\Core\LayoutHelper::getLogoHorizontalWhiteUrl(), true);
    // Fallback resolvido do menu, se ainda não estiver na lista.
    $definirLogoOpcao('menu_resolvido', 'Usada no menu', (string) \App\Core\LayoutHelper::getNavbarLogoUrl(), true);
} catch (\Throwable $ignore) {
    $logosDisponiveis = [];
}

$logoSrc = $urlLogoExibir($logo);
$corPreview = $cor !== '' ? $cor : '#082B55';
$temLogo = $logoSrc !== '';
$logoEhClara = false;
foreach ($logosDisponiveis as $opcaoLogo) {
    if ($opcaoLogo['url'] === $logo && !empty($opcaoLogo['fundo_escuro'])) {
        $logoEhClara = true;
        break;
    }
}
if (!$logoEhClara && (str_contains($logo, 'logo-navbar') || str_contains($logo, 'logo_navbar') || str_contains($logo, 'logo_white') || str_contains($logo, 'logo-white'))) {
    $logoEhClara = true;
}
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
                    <p class="text-sm font-semibold text-gray-900">O que o responsável vê</p>
                    <p class="text-sm text-gray-500 mt-0.5">
                        <?= $usandoAparencia
                            ? 'Usando a logo e a cor já cadastradas na aparência da escola.'
                            : 'Usando a identidade salva no App Educa.' ?>
                    </p>
                </div>
            </div>
        </div>
        <div class="p-5">
            <div class="flex flex-col sm:flex-row items-center gap-6">
                <div id="preview-logo-box" class="<?= $logoEhClara ? 'bg-slate-800' : 'bg-white' ?> border border-gray-200 rounded-2xl p-4 shadow-sm">
                    <?php if ($temLogo): ?>
                        <img id="preview-logo" src="<?= $e($logoSrc) ?>" alt="Logo da escola" class="h-28 w-28 object-contain" onerror="this.classList.add('hidden');document.getElementById('preview-fallback').classList.remove('hidden');">
                        <div id="preview-fallback" class="hidden h-28 w-28 rounded-xl flex items-center justify-center font-bold text-3xl" style="color:<?= $e($corPreview) ?>;background:<?= $e($corPreview) ?>18"><?= $e(mb_strtoupper(mb_substr($nome !== '' ? $nome : 'E', 0, 1))) ?></div>
                    <?php else: ?>
                        <div id="preview-fallback" class="h-28 w-28 rounded-xl flex items-center justify-center font-bold text-3xl" style="color:<?= $e($corPreview) ?>;background:<?= $e($corPreview) ?>18"><?= $e(mb_strtoupper(mb_substr($nome !== '' ? $nome : 'E', 0, 1))) ?></div>
                        <img id="preview-logo" src="" alt="" class="hidden h-28 w-28 object-contain">
                    <?php endif; ?>
                </div>
                <div class="text-sm text-gray-600 space-y-2">
                    <p><span class="font-medium text-gray-900">Nome:</span> <?= $e($nome !== '' ? $nome : 'Escola') ?></p>
                    <p class="flex items-center gap-2">
                        <span class="font-medium text-gray-900">Cor:</span>
                        <span class="inline-block h-5 w-5 rounded border border-gray-300" style="background:<?= $e($corPreview) ?>"></span>
                        <code class="text-xs"><?= $e($corPreview) ?></code>
                    </p>
                    <p><span class="font-medium text-gray-900">Código:</span> <?= $e($config['codigo_escola'] ?? '—') ?></p>
                    <?php if (!$temLogo): ?>
                        <p class="text-amber-700 text-xs">Nenhuma logo encontrada na aparência da escola. Cadastre em Z Configurações → Aparência ou informe uma URL abaixo.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">2</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Ajustar (opcional)</p>
                    <p class="text-sm text-gray-500 mt-0.5">Já vem com a aparência da escola. Troque só se precisar.</p>
                </div>
            </div>
            <?php if ($aparenciaCor !== '' || $aparenciaLogo !== ''): ?>
            <button type="button" id="btn-importar-aparencia" class="text-sm font-medium text-teal-700 hover:text-teal-900 px-3 py-1.5 rounded-lg border border-teal-200 bg-teal-50">
                Restaurar aparência da escola
            </button>
            <?php endif; ?>
        </div>
        <div class="p-5">
            <form method="POST" action="<?= $e($base_url) ?>/identidade" class="space-y-6">
                <input type="hidden" name="_token" value="<?= $e($csrf_token ?? '') ?>">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2" for="nome_exibicao">Nome no aplicativo</label>
                        <input id="nome_exibicao" name="nome_exibicao" maxlength="160" value="<?= $e($nome) ?>" class="<?= $input ?>">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2" for="cor_primaria">Cor principal</label>
                        <div class="flex items-center gap-3">
                            <input id="cor_picker" type="color" value="<?= $e($cor !== '' ? $cor : '#082B55') ?>" class="h-10 w-14 rounded border border-gray-300" aria-label="Selecionar cor">
                            <input id="cor_primaria" name="cor_primaria" maxlength="7" value="<?= $e($cor) ?>" placeholder="#082B55" class="<?= $input ?>">
                        </div>
                    </div>
                </div>
                <div>
                    <p class="block text-sm font-medium text-gray-700 mb-2">Logo da escola</p>
                    <?php if ($logosDisponiveis !== []): ?>
                    <div id="seletor-logos" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 mb-4" role="listbox" aria-label="Logos cadastradas">
                        <?php foreach ($logosDisponiveis as $opcao):
                            $selecionada = $logo !== '' && $logo === $opcao['url'];
                            $srcOpcao = $urlLogoExibir($opcao['url']);
                            $fundo = !empty($opcao['fundo_escuro']) ? 'bg-slate-800' : 'bg-white';
                            ?>
                        <button type="button"
                                role="option"
                                aria-selected="<?= $selecionada ? 'true' : 'false' ?>"
                                data-logo-url="<?= $e($opcao['url']) ?>"
                                data-fundo-escuro="<?= !empty($opcao['fundo_escuro']) ? '1' : '0' ?>"
                                class="logo-opcao text-left rounded-xl border-2 p-3 transition-colors <?= $selecionada ? 'border-teal-600 ring-2 ring-teal-100' : 'border-gray-200 hover:border-teal-300' ?>">
                            <div class="<?= $fundo ?> rounded-lg border border-gray-200 h-20 flex items-center justify-center overflow-hidden mb-2">
                                <img src="<?= $e($srcOpcao) ?>" alt="<?= $e($opcao['rotulo']) ?>" class="max-h-16 max-w-full object-contain">
                            </div>
                            <span class="block text-xs font-medium text-gray-800"><?= $e($opcao['rotulo']) ?></span>
                        </button>
                        <?php endforeach; ?>
                    </div>
                    <p class="text-xs text-gray-500 mb-3">Escolha uma das logos já cadastradas em Z Configurações → Aparência.</p>
                    <?php else: ?>
                    <p class="text-xs text-amber-700 mb-3">Nenhuma logo cadastrada na aparência. Cadastre em Z Configurações → Aparência ou informe uma URL abaixo.</p>
                    <?php endif; ?>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="logo_url">Ou informe outra URL / caminho</label>
                    <input id="logo_url" name="logo_url" maxlength="500" value="<?= $e($logo) ?>" class="<?= $input ?>">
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
    var previewLogo = document.getElementById('preview-logo');
    var previewFallback = document.getElementById('preview-fallback');
    var previewBox = document.getElementById('preview-logo-box');
    var baseUrl = <?= json_encode($baseUrlPublica, JSON_UNESCAPED_UNICODE) ?>;
    var aparenciaCor = <?= json_encode($aparenciaCor, JSON_UNESCAPED_UNICODE) ?>;
    var aparenciaLogo = <?= json_encode($aparenciaLogo, JSON_UNESCAPED_UNICODE) ?>;

    function absolutizar(path) {
        path = (path || '').trim();
        if (!path) return '';
        if (/^https?:\/\//i.test(path)) return path;
        if (path.charAt(0) === '/' && baseUrl) return baseUrl + path;
        return path;
    }

    function marcarOpcaoSelecionada(url) {
        document.querySelectorAll('.logo-opcao').forEach(function (btn) {
            var ativa = btn.getAttribute('data-logo-url') === url;
            btn.setAttribute('aria-selected', ativa ? 'true' : 'false');
            btn.classList.toggle('border-teal-600', ativa);
            btn.classList.toggle('ring-2', ativa);
            btn.classList.toggle('ring-teal-100', ativa);
            btn.classList.toggle('border-gray-200', !ativa);
        });
    }

    function fundoEscuroPara(url) {
        var encontrada = null;
        document.querySelectorAll('.logo-opcao').forEach(function (btn) {
            if (btn.getAttribute('data-logo-url') === url) encontrada = btn;
        });
        if (encontrada) return encontrada.getAttribute('data-fundo-escuro') === '1';
        return /logo[_-]?(navbar|white)/i.test(url || '');
    }

    function atualizarPreview() {
        var cor = (campo && campo.value.trim()) || aparenciaCor || '#082B55';
        if (previewFallback) {
            previewFallback.style.color = cor;
            previewFallback.style.background = cor + '18';
        }
        if (!previewLogo) return;
        var path = (logoCampo && logoCampo.value) || '';
        var url = absolutizar(path);
        if (previewBox) {
            var escuro = fundoEscuroPara(path);
            previewBox.classList.toggle('bg-slate-800', escuro);
            previewBox.classList.toggle('bg-white', !escuro);
        }
        marcarOpcaoSelecionada(path);
        if (!url) {
            previewLogo.classList.add('hidden');
            if (previewFallback) previewFallback.classList.remove('hidden');
            return;
        }
        previewLogo.onload = function () {
            previewLogo.classList.remove('hidden');
            if (previewFallback) previewFallback.classList.add('hidden');
        };
        previewLogo.onerror = function () {
            previewLogo.classList.add('hidden');
            if (previewFallback) previewFallback.classList.remove('hidden');
        };
        if (previewLogo.src !== url) previewLogo.src = url;
    }

    if (picker && campo) {
        picker.addEventListener('input', function () {
            campo.value = picker.value.toUpperCase();
            atualizarPreview();
        });
        campo.addEventListener('input', atualizarPreview);
    }
    if (logoCampo) logoCampo.addEventListener('input', atualizarPreview);

    document.querySelectorAll('.logo-opcao').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!logoCampo) return;
            logoCampo.value = btn.getAttribute('data-logo-url') || '';
            atualizarPreview();
        });
    });

    var btn = document.getElementById('btn-importar-aparencia');
    if (btn) {
        btn.addEventListener('click', function () {
            if (aparenciaCor && campo) {
                campo.value = aparenciaCor;
                if (picker) picker.value = aparenciaCor;
            }
            if (aparenciaLogo && logoCampo) logoCampo.value = aparenciaLogo;
            atualizarPreview();
        });
    }
})();
</script>
<?php endif; ?>
