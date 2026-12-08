/**
 * SEC-02 — registro do Service Worker sem script inline.
 * Usar: <script src=".../csp-service-worker-register.js" data-sw-url="/service-worker.js" defer></script>
 *
 * Também limpa caches autenticados ao clicar em logout / Voltar ao admin
 * (evita servir /notas-boletins de outro aluno).
 */
(function () {
  if (!('serviceWorker' in navigator)) return;
  var script = document.currentScript;
  var url = (script && script.getAttribute('data-sw-url')) || '/service-worker.js';
  // Query string evita CDN/browser servir SW antigo (ex.: v6 no Cloudflare).
  if (url.indexOf('?') === -1) {
    url += '?v=8';
  }

  function limparCachesAuth() {
    return navigator.serviceWorker.getRegistrations().then(function (regs) {
      regs.forEach(function (reg) {
        if (reg.active) {
          reg.active.postMessage({ type: 'CLEAR_AUTH_CACHES' });
        }
      });
    }).catch(function () {});
  }

  navigator.serviceWorker.register(url).catch(function () {});

  document.addEventListener('click', function (ev) {
    var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
    if (!a) return;
    var href = a.getAttribute('href') || '';
    if (href.indexOf('/logout') === -1) return;
    // Dispara a limpeza antes da navegação; não bloqueia o clique.
    limparCachesAuth();
  }, true);
})();
