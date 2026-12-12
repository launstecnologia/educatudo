<?php

$profiles = [
    'aluno' => [
        'label' => 'Aluno',
        'manifest' => URL . '/manifest-aluno.json',
        'prefix' => 'pwa_aluno',
    ],
    'professor' => [
        'label' => 'Professor',
        'manifest' => URL . '/manifest-professor.json',
        'prefix' => 'pwa_professor',
    ],
    'admin' => [
        'label' => 'Admin',
        'manifest' => URL . '/manifest-admin.json',
        'prefix' => 'pwa_admin',
    ],
    'pais' => [
        'label' => 'Pais',
        'manifest' => URL . '/manifest-pais.json',
        'prefix' => 'pwa_pais',
    ],
];

$onesignalAppId = trim((string) \App\Core\LayoutHelper::get('onesignal_app_id', ''));
if ($onesignalAppId === '' && function_exists('env')) {
    $onesignalAppId = trim((string) env('ONESIGNAL_APP_ID', ''));
}
$notifAtivas = \App\Core\LayoutHelper::get('pwa_notificacoes_ativas', $onesignalAppId !== '' ? '1' : '0') === '1';
$notifPrompt = \App\Core\LayoutHelper::get('pwa_notificacoes_pedir_permissao', '0') === '1';

$subabasPwa = [
    ['id' => 'aluno', 'label' => 'App Aluno', 'icone' => 'fa-graduation-cap'],
    ['id' => 'professor', 'label' => 'App Professor', 'icone' => 'fa-chalkboard-user'],
    ['id' => 'admin', 'label' => 'App Admin', 'icone' => 'fa-gauge-high'],
    ['id' => 'pais', 'label' => 'App Pais', 'icone' => 'fa-people-roof'],
    ['id' => 'notificacoes', 'label' => 'Notificações', 'icone' => 'fa-bell'],
];
$idsSubaba = array_column($subabasPwa, 'id');
$appAtivo = strtolower(trim((string) ($_GET['app'] ?? 'aluno')));
if (!in_array($appAtivo, $idsSubaba, true)) {
    $appAtivo = 'aluno';
}
$mostrarNotif = $appAtivo === 'notificacoes';
?>

<?php $aba_aparencia = 'pwa'; include __DIR__ . '/_aparencia_abas.php'; ?>

<div class="mb-6" role="tablist" aria-label="Apps PWA">
    <div class="inline-flex flex-wrap p-1 rounded-xl bg-gray-100 gap-1">
        <?php foreach ($subabasPwa as $sub): ?>
            <?php
            $ativa = $appAtivo === $sub['id'];
            $href = URL . '/admin/dev/aparencia/pwa' . ($sub['id'] === 'aluno' ? '' : '?app=' . rawurlencode($sub['id']));
            ?>
            <a href="<?= htmlspecialchars($href) ?>"
               role="tab"
               aria-selected="<?= $ativa ? 'true' : 'false' ?>"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition-colors <?= $ativa ? 'bg-primary text-primary shadow-sm' : 'text-gray-600 hover:text-gray-900 hover:bg-white/70' ?>">
                <i class="fa-solid <?= htmlspecialchars($sub['icone']) ?> text-xs <?= $ativa ? '' : 'text-gray-400' ?>" aria-hidden="true"></i>
                <?= htmlspecialchars($sub['label']) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<style>
/* Layout próprio — evita dependência de xl:col-span-* (purge do Tailwind). */
.pwa-app-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.5rem;
    align-items: start;
}
@media (min-width: 1024px) {
    .pwa-app-layout {
        grid-template-columns: minmax(0, 1fr) 168px;
    }
}
.pwa-app-form { min-width: 0; }
.pwa-fields {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;
}
@media (min-width: 768px) {
    .pwa-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
.pwa-field label {
    display: block;
    font-size: 0.875rem;
    font-weight: 500;
    color: #374151;
    margin-bottom: 0.25rem;
}
.pwa-field input[type="text"],
.pwa-field input[type="number"],
.pwa-field input[type="color"] {
    width: 100%;
    border: 1px solid #d1d5db;
    border-radius: 0.5rem;
    padding: 0.5rem 0.75rem;
    font-size: 0.875rem;
    background: #fff;
    box-sizing: border-box;
}
.pwa-field input[type="color"] {
    height: 2.5rem;
    padding: 0.25rem 0.5rem;
    cursor: pointer;
}
.pwa-drops {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1rem;
    margin-top: 1rem;
}
@media (min-width: 768px) {
    .pwa-drops { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
.pwa-drop {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    min-height: 9rem;
    width: 100%;
    border: 2px dashed #d1d5db;
    border-radius: 0.875rem;
    background: #f9fafb;
    padding: 1rem;
    text-align: center;
    cursor: pointer;
    transition: border-color 0.15s, background 0.15s;
    box-sizing: border-box;
}
.pwa-drop:hover, .pwa-drop.is-drag {
    border-color: #818cf8;
    background: #eef2ff;
}
.pwa-drop img {
    max-width: 100%;
    max-height: 6.5rem;
    object-fit: contain;
    border-radius: 0.75rem;
    background: #fff;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
}
.pwa-drop .pwa-drop-hint { font-size: 0.75rem; color: #6b7280; line-height: 1.35; }
.pwa-drop .pwa-drop-title { font-size: 0.8125rem; font-weight: 600; color: #374151; }
.pwa-app-preview { min-width: 0; }
.pwa-phone {
    width: 140px;
    max-width: 100%;
    margin: 0 auto;
    border-radius: 1.25rem;
    border: 8px solid #1e293b;
    background: #1e293b;
    overflow: hidden;
    box-shadow: 0 12px 24px rgba(15, 23, 42, 0.2);
}
.pwa-phone-screen {
    aspect-ratio: 9 / 16;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    padding: 1rem 0.75rem;
    background: #fff;
}
.pwa-phone-screen img { width: 48%; max-width: 72px; border-radius: 0.75rem; }
.pwa-phone-screen .pwa-splash-name { font-size: 0.7rem; font-weight: 600; color: #111827; text-align: center; }
.pwa-splash-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    margin-top: 0.5rem;
}
.pwa-splash-meta label { font-size: 0.75rem; color: #6b7280; white-space: nowrap; }
.pwa-splash-meta input[type="number"] {
    width: 7rem;
    border: 1px solid #d1d5db;
    border-radius: 0.5rem;
    padding: 0.35rem 0.5rem;
    font-size: 0.875rem;
}
.pwa-toggle {
    display: inline-flex;
    align-items: center;
    gap: 0.55rem;
    font-size: 0.875rem;
    color: #374151;
    cursor: pointer;
    user-select: none;
}
.pwa-toggle input { position: absolute; opacity: 0; width: 0; height: 0; pointer-events: none; }
.pwa-toggle .sw {
    width: 2.25rem;
    height: 1.25rem;
    border-radius: 9999px;
    background: #d1d5db;
    position: relative;
    flex-shrink: 0;
    transition: background 0.15s;
}
.pwa-toggle .sw::after {
    content: '';
    position: absolute;
    top: 0.125rem;
    left: 0.125rem;
    width: 1rem;
    height: 1rem;
    border-radius: 9999px;
    background: #fff;
    box-shadow: 0 1px 2px rgba(15,23,42,.2);
    transition: transform 0.15s;
}
.pwa-toggle.is-on { color: var(--primary-color); }
.pwa-toggle.is-on .sw { background: var(--primary-color); }
.pwa-toggle.is-on .sw::after { transform: translateX(1rem); }
</style>

<form id="pwa-settings-form" method="post" action="<?= URL ?>/admin/dev/layout/save" class="space-y-6">
    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
    <input type="hidden" name="pwa_app_retorno" value="<?= htmlspecialchars($appAtivo) ?>">

    <div class="bg-white rounded-xl shadow-lg p-6 w-full <?= $mostrarNotif ? '' : 'hidden' ?>" data-pwa-panel="notificacoes">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
            <div>
                <h2 class="text-lg font-semibold text-gray-900">Notificações push</h2>
                <p class="text-sm text-gray-600 mt-1">OneSignal + service worker do EducaTudo. Sem App ID configurado, o push não dispara.</p>
            </div>
            <?php if ($onesignalAppId !== ''): ?>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 text-emerald-700 text-xs font-medium px-2.5 py-1 border border-emerald-100">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> OneSignal configurado
                </span>
            <?php else: ?>
                <a href="<?= URL ?>/admin/dev/integracoes" class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 text-amber-800 text-xs font-medium px-2.5 py-1 border border-amber-100 hover:bg-amber-100">
                    Configurar OneSignal →
                </a>
            <?php endif; ?>
        </div>
        <div class="flex flex-wrap gap-x-6 gap-y-3">
            <label class="pwa-toggle menu-link-flag <?= $notifAtivas ? 'is-on' : '' ?>">
                <input type="hidden" name="config[pwa_notificacoes_ativas]" value="0">
                <input type="checkbox" name="config[pwa_notificacoes_ativas]" value="1" class="pwa-toggle-input" <?= $notifAtivas ? 'checked' : '' ?>>
                <span class="sw" aria-hidden="true"></span>
                Ativar push no PWA
            </label>
            <label class="pwa-toggle menu-link-flag <?= $notifPrompt ? 'is-on' : '' ?>">
                <input type="hidden" name="config[pwa_notificacoes_pedir_permissao]" value="0">
                <input type="checkbox" name="config[pwa_notificacoes_pedir_permissao]" value="1" class="pwa-toggle-input" <?= $notifPrompt ? 'checked' : '' ?>>
                <span class="sw" aria-hidden="true"></span>
                Pedir permissão ao abrir o app
            </label>
        </div>
        <p class="text-xs text-gray-500 mt-3">No app instalado (standalone), a permissão é pedida depois do login. Envio de campanhas: <a class="text-indigo-600 hover:underline" href="<?= URL ?>/admin/push-notifications">Notificações Push</a>.</p>
    </div>

    <?php foreach ($profiles as $key => $profile): ?>
        <?php
        $prefix = $profile['prefix'];
        $name = \App\Core\LayoutHelper::get("{$prefix}_name", "EducaTudo {$profile['label']}");
        $shortName = \App\Core\LayoutHelper::get("{$prefix}_short_name", $profile['label']);
        $icon192 = \App\Core\LayoutHelper::get("{$prefix}_icon_192", \App\Core\LayoutHelper::getLogo1x1Url());
        $icon512 = \App\Core\LayoutHelper::get("{$prefix}_icon_512", \App\Core\LayoutHelper::getLogo1x1Url());
        $splash = \App\Core\LayoutHelper::get("{$prefix}_splash", '');
        $themeColor = \App\Core\LayoutHelper::get("{$prefix}_theme_color", \App\Core\LayoutHelper::get('primary_color', '#a855f7'));
        $backgroundColor = \App\Core\LayoutHelper::get("{$prefix}_background_color", '#ffffff');
        $splashMs = (int) \App\Core\LayoutHelper::get("{$prefix}_splash_ms", '1800');
        if ($splashMs < 500) {
            $splashMs = 500;
        }
        if ($splashMs > 8000) {
            $splashMs = 8000;
        }
        $previewIcon = $splash !== '' ? $splash : $icon512;
        $painelAtivo = !$mostrarNotif && $appAtivo === $key;
        ?>
        <div class="bg-white rounded-xl shadow-lg p-6 w-full <?= $painelAtivo ? '' : 'hidden' ?>" data-pwa-prefix="<?= htmlspecialchars($prefix) ?>" data-pwa-panel="<?= htmlspecialchars($key) ?>">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
                <div>
                    <h3 class="text-base font-semibold text-gray-900">App <?= htmlspecialchars($profile['label']) ?></h3>
                    <p class="text-sm text-gray-600 mt-1">Nome, ícone, tela de abertura e cores. Arraste a imagem ou clique para escolher.</p>
                    <p class="text-xs text-gray-500 mt-1">
                        Manifest:
                        <a class="text-indigo-600 hover:underline" href="<?= htmlspecialchars($profile['manifest']) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars($profile['manifest']) ?></a>
                    </p>
                </div>
            </div>

            <div class="pwa-app-layout">
                <div class="pwa-app-form">
                    <div class="pwa-fields">
                        <div class="pwa-field">
                            <label for="<?= $prefix ?>_name">Nome do app</label>
                            <input type="text" id="<?= $prefix ?>_name" name="config[<?= $prefix ?>_name]" value="<?= htmlspecialchars($name) ?>">
                        </div>
                        <div class="pwa-field">
                            <label for="<?= $prefix ?>_short_name">Nome curto</label>
                            <input type="text" id="<?= $prefix ?>_short_name" name="config[<?= $prefix ?>_short_name]" value="<?= htmlspecialchars($shortName) ?>" class="pwa-short-name">
                        </div>
                        <div class="pwa-field">
                            <label for="<?= $prefix ?>_theme_color">Cor do tema</label>
                            <input type="color" id="<?= $prefix ?>_theme_color" name="config[<?= $prefix ?>_theme_color]" value="<?= htmlspecialchars($themeColor) ?>" class="pwa-theme-color">
                        </div>
                        <div class="pwa-field">
                            <label for="<?= $prefix ?>_background_color">Cor de fundo / splash</label>
                            <input type="color" id="<?= $prefix ?>_background_color" name="config[<?= $prefix ?>_background_color]" value="<?= htmlspecialchars($backgroundColor) ?>" class="pwa-bg-color">
                        </div>
                    </div>

                    <div class="pwa-drops">
                        <div class="pwa-field">
                            <label>Ícone do app</label>
                            <input type="hidden" id="<?= $prefix ?>_icon_192" name="config[<?= $prefix ?>_icon_192]" value="<?= htmlspecialchars($icon192) ?>" class="pwa-icon-192">
                            <input type="hidden" id="<?= $prefix ?>_icon_512" name="config[<?= $prefix ?>_icon_512]" value="<?= htmlspecialchars($icon512) ?>" class="pwa-icon-512">
                            <div class="pwa-drop pwa-drop-icon" data-kind="icon" tabindex="0" role="button" aria-label="Enviar ícone">
                                <?php if ($icon512 !== ''): ?>
                                    <img src="<?= htmlspecialchars($icon512) ?>" alt="Ícone" class="pwa-drop-preview">
                                <?php else: ?>
                                    <i class="fa-solid fa-image text-2xl text-gray-300" aria-hidden="true"></i>
                                <?php endif; ?>
                                <span class="pwa-drop-title">Arraste o ícone aqui</span>
                                <span class="pwa-drop-hint">PNG/JPG/WebP quadrado · usado em 192 e 512</span>
                            </div>
                            <input type="file" class="pwa-file-icon hidden" accept="image/png,image/jpeg,image/jpg,image/gif,image/webp">
                        </div>
                        <div class="pwa-field">
                            <label>Tela de abertura</label>
                            <input type="hidden" id="<?= $prefix ?>_splash" name="config[<?= $prefix ?>_splash]" value="<?= htmlspecialchars($splash) ?>" class="pwa-splash-url">
                            <div class="pwa-drop pwa-drop-splash" data-kind="splash" tabindex="0" role="button" aria-label="Enviar splash">
                                <?php if ($splash !== ''): ?>
                                    <img src="<?= htmlspecialchars($splash) ?>" alt="Splash" class="pwa-drop-preview">
                                <?php else: ?>
                                    <i class="fa-solid fa-mobile-screen text-2xl text-gray-300" aria-hidden="true"></i>
                                <?php endif; ?>
                                <span class="pwa-drop-title">Arraste a tela de abertura</span>
                                <span class="pwa-drop-hint">Opcional · sem imagem, o app abre direto, sem tela de abertura</span>
                            </div>
                            <input type="file" class="pwa-file-splash hidden" accept="image/png,image/jpeg,image/jpg,image/gif,image/webp">
                            <div class="pwa-splash-meta">
                                <label for="<?= $prefix ?>_splash_ms">Duração (ms)</label>
                                <input type="number" id="<?= $prefix ?>_splash_ms" min="500" max="8000" step="100" name="config[<?= $prefix ?>_splash_ms]" value="<?= $splashMs ?>">
                                <?php if ($splash !== ''): ?>
                                    <button type="button" class="pwa-clear-splash text-xs text-red-600 hover:underline">Remover splash</button>
                                <?php else: ?>
                                    <button type="button" class="pwa-clear-splash text-xs text-red-600 hover:underline hidden">Remover splash</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pwa-app-preview">
                    <p class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-2 text-center">Prévia da abertura</p>
                    <div class="pwa-phone">
                        <div class="pwa-phone-screen pwa-splash-preview" style="background: <?= htmlspecialchars($backgroundColor) ?>">
                            <img src="<?= htmlspecialchars($previewIcon !== '' ? $previewIcon : \App\Core\LayoutHelper::getLogo1x1Url()) ?>" alt="" class="pwa-splash-img">
                            <div class="pwa-splash-name"><?= htmlspecialchars($shortName) ?></div>
                        </div>
                    </div>
                    <p class="text-[11px] text-gray-400 text-center mt-2">Como aparece ao abrir o app instalado.</p>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="flex justify-end">
        <button type="submit" class="btn-primary-custom px-5 py-2.5 rounded-lg font-medium hover:opacity-90">Salvar PWA</button>
    </div>
</form>

<script>
(function () {
    var csrfToken = document.querySelector('#pwa-settings-form input[name="_token"]')?.value || '';
    var uploadUrl = <?= json_encode(URL . '/admin/dev/layout/upload') ?>;

    function toast(msg, type) {
        if (typeof showNotification === 'function') showNotification(msg, type || 'success');
        else alert(msg);
    }

    document.querySelectorAll('.pwa-toggle').forEach(function (el) {
        var input = el.querySelector('.pwa-toggle-input');
        if (!input) return;
        var sync = function () { el.classList.toggle('is-on', !!input.checked); };
        input.addEventListener('change', sync);
        sync();
    });

    function uploadImage(file, type) {
        if (!file) return Promise.reject(new Error('Arquivo vazio'));
        if (!/^image\/(png|jpeg|jpg|gif|webp)$/.test(file.type)) {
            return Promise.reject(new Error('Use PNG, JPG, GIF ou WebP.'));
        }
        var fd = new FormData();
        fd.append('image', file);
        fd.append('type', type);
        fd.append('_token', csrfToken);
        return fetch(uploadUrl, { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data || !data.success || !data.url) throw new Error((data && data.error) || 'Falha no upload');
            return data.url;
        });
    }

    function updateSplashPreview(card) {
        var bg = (card.querySelector('.pwa-bg-color') || {}).value || '#ffffff';
        var splashUrl = (card.querySelector('.pwa-splash-url') || {}).value || '';
        var iconUrl = (card.querySelector('.pwa-icon-512') || {}).value || '';
        var name = (card.querySelector('input[name$="_short_name"]') || {}).value || '';
        var screen = card.querySelector('.pwa-splash-preview');
        var img = card.querySelector('.pwa-splash-img');
        var nameEl = card.querySelector('.pwa-splash-name');
        if (screen) screen.style.background = bg;
        if (img) img.src = splashUrl || iconUrl || img.src;
        if (nameEl) nameEl.textContent = name;
    }

    function setDropPreview(drop, url) {
        if (!drop) return;
        var img = drop.querySelector('.pwa-drop-preview');
        if (!img) {
            img = document.createElement('img');
            img.className = 'pwa-drop-preview';
            img.alt = '';
            var icon = drop.querySelector('i');
            if (icon) icon.remove();
            drop.insertBefore(img, drop.firstChild);
        }
        img.src = url;
    }

    function bindCard(card) {
        var prefix = card.getAttribute('data-pwa-prefix');
        if (!prefix) return;

        var dropIcon = card.querySelector('.pwa-drop-icon');
        var dropSplash = card.querySelector('.pwa-drop-splash');
        var fileIcon = card.querySelector('.pwa-file-icon');
        var fileSplash = card.querySelector('.pwa-file-splash');
        var icon192 = card.querySelector('.pwa-icon-192');
        var icon512 = card.querySelector('.pwa-icon-512');
        var splashUrl = card.querySelector('.pwa-splash-url');
        var clearSplash = card.querySelector('.pwa-clear-splash');

        function bindDrop(drop, fileInput, onFile) {
            if (!drop || !fileInput) return;
            drop.addEventListener('click', function () { fileInput.click(); });
            drop.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInput.click(); }
            });
            ['dragenter', 'dragover'].forEach(function (ev) {
                drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-drag'); });
            });
            ['dragleave', 'drop'].forEach(function (ev) {
                drop.addEventListener(ev, function (e) {
                    e.preventDefault();
                    drop.classList.remove('is-drag');
                });
            });
            drop.addEventListener('drop', function (e) {
                var file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
                if (file) onFile(file);
            });
            fileInput.addEventListener('change', function () {
                var file = fileInput.files && fileInput.files[0];
                fileInput.value = '';
                if (file) onFile(file);
            });
        }

        bindDrop(dropIcon, fileIcon, function (file) {
            uploadImage(file, 'pwa_icon').then(function (url) {
                if (icon192) icon192.value = url;
                if (icon512) icon512.value = url;
                setDropPreview(dropIcon, url);
                updateSplashPreview(card);
                toast('Ícone enviado. Clique em Salvar PWA.', 'success');
            }).catch(function (err) { toast(err.message || 'Erro no upload', 'error'); });
        });

        bindDrop(dropSplash, fileSplash, function (file) {
            uploadImage(file, 'pwa_splash').then(function (url) {
                if (splashUrl) splashUrl.value = url;
                setDropPreview(dropSplash, url);
                if (clearSplash) clearSplash.classList.remove('hidden');
                updateSplashPreview(card);
                toast('Tela de abertura enviada. Clique em Salvar PWA.', 'success');
            }).catch(function (err) { toast(err.message || 'Erro no upload', 'error'); });
        });

        if (clearSplash) {
            clearSplash.addEventListener('click', function () {
                if (splashUrl) splashUrl.value = '';
                var img = dropSplash && dropSplash.querySelector('.pwa-drop-preview');
                if (img) {
                    img.remove();
                    var ic = document.createElement('i');
                    ic.className = 'fa-solid fa-mobile-screen text-2xl text-gray-300';
                    ic.setAttribute('aria-hidden', 'true');
                    dropSplash.insertBefore(ic, dropSplash.firstChild);
                }
                clearSplash.classList.add('hidden');
                updateSplashPreview(card);
            });
        }

        card.querySelectorAll('.pwa-theme-color, .pwa-bg-color, input[name$="_short_name"]').forEach(function (el) {
            el.addEventListener('input', function () { updateSplashPreview(card); });
            el.addEventListener('change', function () { updateSplashPreview(card); });
        });
    }

    document.querySelectorAll('[data-pwa-prefix]').forEach(bindCard);

    document.getElementById('pwa-settings-form')?.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var form = ev.target;
        var fd = new FormData(form);
        // checkboxes desmarcados: hidden 0 + checkbox ausente → FormData pode mandar só 0; se marcado manda 0 e 1 — normalizar
        ['pwa_notificacoes_ativas', 'pwa_notificacoes_pedir_permissao'].forEach(function (key) {
            var vals = fd.getAll('config[' + key + ']');
            fd.delete('config[' + key + ']');
            fd.append('config[' + key + ']', vals.indexOf('1') >= 0 ? '1' : '0');
        });
        fetch(form.action, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: fd })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.success) toast(data.message || 'PWA salvo.', 'success');
                else toast((data && (data.error || data.message)) || 'Erro ao salvar.', 'error');
            })
            .catch(function () { toast('Erro de conexão.', 'error'); });
    });
})();
</script>
