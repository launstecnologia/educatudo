<?php
/**
 * Tela de abertura do PWA (standalone / source=pwa).
 * Definir $pwa_splash_perfil = aluno|professor|admin|pais antes de incluir.
 */
$perfilSplash = (string) ($pwa_splash_perfil ?? 'aluno');
$prefixos = [
    'aluno' => 'pwa_aluno',
    'professor' => 'pwa_professor',
    'admin' => 'pwa_admin',
    'pais' => 'pwa_pais',
];
$prefixSplash = $prefixos[$perfilSplash] ?? 'pwa_aluno';
$splashImg = trim((string) \App\Core\LayoutHelper::get($prefixSplash . '_splash', ''));
$splashBg = trim((string) \App\Core\LayoutHelper::get($prefixSplash . '_background_color', '#ffffff'));
$splashName = trim((string) \App\Core\LayoutHelper::get($prefixSplash . '_short_name', 'EducaTudo'));
$splashMs = (int) \App\Core\LayoutHelper::get($prefixSplash . '_splash_ms', '1800');
if ($splashMs < 500) {
    $splashMs = 500;
}
if ($splashMs > 8000) {
    $splashMs = 8000;
}
// Tela de abertura só aparece quando a escola sobe uma imagem própria (padrão de hoje: sem tela).
if ($splashImg === '') {
    return;
}
$splashMedia = $splashImg;
if (!preg_match('/^#[0-9A-Fa-f]{3,8}$/', $splashBg)) {
    $splashBg = '#ffffff';
}
?>
<div id="pwa-splash" hidden
     style="position:fixed;inset:0;z-index:99999;display:none;align-items:center;justify-content:center;flex-direction:column;gap:1rem;background:<?= htmlspecialchars($splashBg, ENT_QUOTES, 'UTF-8') ?>;transition:opacity .35s ease">
    <img src="<?= htmlspecialchars($splashMedia, ENT_QUOTES, 'UTF-8') ?>" alt=""
         style="width:min(42vw,7.5rem);height:auto;border-radius:1.25rem;box-shadow:0 8px 24px rgba(15,23,42,.12)">
    <p style="margin:0;font:600 0.95rem/1.3 system-ui,sans-serif;color:#111827"><?= htmlspecialchars($splashName, ENT_QUOTES, 'UTF-8') ?></p>
</div>
<script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
(function () {
  try {
    var el = document.getElementById('pwa-splash');
    if (!el) return;
    var params = new URLSearchParams(window.location.search || '');
    var standalone = window.matchMedia('(display-mode: standalone)').matches
      || window.navigator.standalone === true
      || params.get('source') === 'pwa';
    if (!standalone) return;
    var key = 'pwa_splash_seen_<?= htmlspecialchars($prefixSplash, ENT_QUOTES, 'UTF-8') ?>';
    if (sessionStorage.getItem(key) === '1') return;
    sessionStorage.setItem(key, '1');
    el.hidden = false;
    el.style.display = 'flex';
    setTimeout(function () {
      el.style.opacity = '0';
      setTimeout(function () {
        el.remove();
      }, 380);
    }, <?= (int) $splashMs ?>);
  } catch (e) {}
})();
</script>
