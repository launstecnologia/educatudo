<?php
$exibir = $somentePortal;
$relatorioPortal = $portalColag['relatorio'];
if (!empty($relatorioPortal['itinerario'])) {
    $exibir = 'boletim';
    $somentePortal = 'boletim';
}
$boletimAteBimestre = isset($portalColag['boletim_ate_bimestre']) && is_numeric($portalColag['boletim_ate_bimestre'])
    ? (int) $portalColag['boletim_ate_bimestre']
    : null;
if ($exibir === 'notas') {
    $relatorioPortal['demonstrativos'] = array_filter($relatorioPortal['demonstrativos'],
        static fn (array $demo): bool => in_array($demo['bimestre'], $portalColag['notas'], true));
}
if (!$relatorioPortal['demonstrativos'] || ($exibir === 'boletim' && !$portalColag['boletim'])) {
    echo '<p class="text-gray-600">Nenhuma publicação disponível nesta seção.</p>';
    return;
}
$painel = [
    'bimestres' => $exibir === 'notas' ? $portalColag['notas'] : [],
    'ano' => (int) ($portalColag['ano'] ?? 0),
];
if ($exibir === 'notas' && count($portalColag['notas']) > 1): ?>
<div class="mb-6 bg-white rounded-2xl shadow-md border border-gray-200 overflow-hidden">
    <div class="px-5 py-4" style="background:#1e3a8a">
        <p class="text-xs font-semibold uppercase tracking-wide" style="color:#bfdbfe">Período</p>
        <p class="text-lg font-bold text-white">Bimestres</p>
    </div>
    <div class="p-4 grid grid-cols-2 sm:grid-cols-4 gap-3" role="tablist" aria-label="Bimestres publicados">
        <?php foreach ($portalColag['notas'] as $indice => $numero): ?>
        <button type="button" data-periodo-colag="<?= (int) $numero ?>" aria-pressed="<?= $indice === 0 ? 'true' : 'false' ?>"
                class="periodo-colag-card">
            <span class="periodo-colag-kicker">Bimestre</span>
            <span class="periodo-colag-num"><?= (int) $numero ?>º</span>
        </button>
        <?php endforeach; ?>
    </div>
</div>
<style>
.periodo-colag-card {
    border: 2px solid #e5e7eb;
    background: #f8fafc;
    color: #1f2937;
    border-radius: 1rem;
    padding: 1rem 1.1rem;
    text-align: left;
    box-shadow: 0 1px 2px rgba(15, 23, 42, .06);
    transition: border-color .15s ease, background .15s ease, box-shadow .15s ease, transform .15s ease;
}
.periodo-colag-card:hover {
    border-color: #93c5fd;
    transform: translateY(-1px);
}
.periodo-colag-card[aria-pressed="true"] {
    border-color: #1e3a8a;
    background: #1e3a8a;
    color: #fff;
    box-shadow: 0 10px 22px rgba(30, 58, 138, .28);
}
.periodo-colag-kicker {
    display: block;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .06em;
    text-transform: uppercase;
    color: #6b7280;
}
.periodo-colag-card[aria-pressed="true"] .periodo-colag-kicker { color: #bfdbfe; }
.periodo-colag-num {
    display: block;
    margin-top: .2rem;
    font-size: 1.65rem;
    font-weight: 800;
    line-height: 1.1;
}
</style>
<script>
document.querySelectorAll('[data-periodo-colag]').forEach(function (botao) {
    botao.addEventListener('click', function () {
        var periodo = botao.dataset.periodoColag;
        var grade = botao.parentElement;
        if (grade) {
            grade.querySelectorAll('[data-periodo-colag]').forEach(function (item) {
                item.setAttribute('aria-pressed', item === botao ? 'true' : 'false');
            });
        }
        var secao = botao.closest('[data-painel-portal]');
        if (!secao) {
            return;
        }
        secao.querySelectorAll('[data-boletim-painel]').forEach(function (painel) {
            painel.classList.toggle('hidden', painel.dataset.boletimPainel !== periodo);
        });
    });
});
</script>
<?php endif;

$relatorios = [$relatorioPortal];
require __DIR__ . '/admin/_fragmento.php';
