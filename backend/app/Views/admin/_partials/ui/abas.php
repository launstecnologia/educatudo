<?php
/**
 * Abas de seção (controle segmentado) — padrão de telas com várias seções.
 * Especificação: especificacoes/admin_ui_sistema/outros-padroes.md §10.
 *
 * Variáveis:
 * - $ui_abas (array): [['id' => 'resumo', 'label' => 'Resumo', 'icone' => 'fa-chart-pie'], ...]
 *      'icone' é opcional (classe Font Awesome). 'id' é também o id do painel.
 * - $ui_abas_grupo (string): nome do grupo. Cada painel é um elemento com
 *      id="<id da aba>" e data-aba-grupo-painel="<grupo>" (use o helper abreCard ou equivalente).
 * - $ui_abas_ativa (string, opcional): aba aberta por padrão (default: primeira).
 *
 * Comportamento: mostra um painel por vez. Troca de aba atualiza o hash da URL (#id),
 * então link `href="#id"` dentro da página e redirect com âncora também abrem a aba certa.
 */
$ui_abas = is_array($ui_abas ?? null) ? $ui_abas : [];
$ui_abas_grupo = preg_replace('/[^a-z0-9_-]/i', '', (string) ($ui_abas_grupo ?? 'abas')) ?: 'abas';
$ui_abas_ids = array_column($ui_abas, 'id');
$ui_abas_ativa = (string) ($ui_abas_ativa ?? ($ui_abas_ids[0] ?? ''));
if (!in_array($ui_abas_ativa, $ui_abas_ids, true)) {
    $ui_abas_ativa = (string) ($ui_abas_ids[0] ?? '');
}
?>
<div class="mb-4 overflow-x-auto">
    <style>
.ui-abas-nav [data-aba-alvo]:not([aria-selected="true"]):hover { color: #111827; background-color: rgba(255, 255, 255, 0.6); }
</style>
<nav class="ui-abas-nav inline-flex min-w-max p-1 rounded-xl bg-gray-100 gap-1" role="tablist"
         aria-label="Seções" data-abas-nav="<?= htmlspecialchars($ui_abas_grupo) ?>">
        <?php foreach ($ui_abas as $ui_aba): ?>
            <?php
            $ui_aba_id = (string) $ui_aba['id'];
            $ui_aba_on = $ui_aba_id === $ui_abas_ativa;
            ?>
            <button type="button" role="tab"
                    id="aba-<?= htmlspecialchars($ui_abas_grupo . '-' . $ui_aba_id) ?>"
                    aria-controls="<?= htmlspecialchars($ui_aba_id) ?>"
                    aria-selected="<?= $ui_aba_on ? 'true' : 'false' ?>"
                    data-aba-alvo="<?= htmlspecialchars($ui_aba_id) ?>"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-colors <?= $ui_aba_on ? 'bg-white text-gray-900 shadow-sm ring-1 ring-gray-200' : 'text-gray-600' ?>">
                <?php if (!empty($ui_aba['icone'])): ?>
                <i class="fa-solid <?= htmlspecialchars((string) $ui_aba['icone']) ?> text-xs <?= $ui_aba_on ? 'text-blue-600' : 'text-gray-400' ?>" aria-hidden="true"></i>
                <?php endif; ?>
                <?= htmlspecialchars((string) $ui_aba['label']) ?>
            </button>
        <?php endforeach; ?>
    </nav>
</div>
<script <?= \App\Core\CspPolitica::attrNonce() ?>>
(function() {
    var grupo = <?= json_encode($ui_abas_grupo) ?>;
    var padrao = <?= json_encode($ui_abas_ativa) ?>;
    var ATIVO = ['bg-white', 'text-gray-900', 'shadow-sm', 'ring-1', 'ring-gray-200'];
    var INATIVO = ['text-gray-600'];

    function iniciar() {
        var nav = document.querySelector('[data-abas-nav="' + grupo + '"]');
        if (!nav) return;
        var botoes = nav.querySelectorAll('[data-aba-alvo]');
        var paineis = document.querySelectorAll('[data-aba-grupo-painel="' + grupo + '"]');

        function temPainel(id) {
            for (var i = 0; i < paineis.length; i++) {
                if (paineis[i].id === id) return true;
            }
            return false;
        }
        function ativar(id, atualizarHash) {
            if (!temPainel(id)) return false;
            botoes.forEach(function(b) {
                var on = b.getAttribute('data-aba-alvo') === id;
                b.setAttribute('aria-selected', on ? 'true' : 'false');
                ATIVO.forEach(function(c) { b.classList.toggle(c, on); });
                INATIVO.forEach(function(c) { b.classList.toggle(c, !on); });
                var icone = b.querySelector('i');
                if (icone) {
                    icone.classList.toggle('text-blue-600', on);
                    icone.classList.toggle('text-gray-400', !on);
                }
            });
            paineis.forEach(function(p) { p.classList.toggle('hidden', p.id !== id); });
            if (atualizarHash && window.history && window.history.replaceState) {
                window.history.replaceState(null, '', '#' + id);
            }
            return true;
        }
        function idDoHash() {
            var h = decodeURIComponent(window.location.hash.replace('#', ''));
            return h && temPainel(h) ? h : null;
        }

        ativar(idDoHash() || padrao, false);

        botoes.forEach(function(b) {
            b.addEventListener('click', function() { ativar(b.getAttribute('data-aba-alvo'), true); });
        });
        // Link interno (#id) abre a aba em vez de rolar para um painel escondido.
        document.addEventListener('click', function(e) {
            var a = e.target.closest ? e.target.closest('a[href^="#"]') : null;
            if (!a) return;
            var id = a.getAttribute('href').slice(1);
            if (!ativar(id, true)) return;
            e.preventDefault();
            nav.scrollIntoView({ block: 'start' });
        });
        window.addEventListener('hashchange', function() {
            var id = idDoHash();
            if (id) ativar(id, false);
        });
    }

    // O script vem antes dos painéis no HTML: espera o DOM terminar de carregar.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
</script>
<?php
unset($ui_abas, $ui_abas_grupo, $ui_abas_ids, $ui_abas_ativa, $ui_aba, $ui_aba_id, $ui_aba_on);
