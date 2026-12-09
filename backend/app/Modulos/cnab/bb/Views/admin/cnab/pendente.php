<div class="w-full">
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-gray-900 mb-2">Remessa e Retorno</h2>
        <p class="text-gray-600">Banco do Brasil · CNAB 240</p>
    </div>
    <div class="bg-white rounded-xl shadow-lg p-6 border border-amber-100 space-y-2">
        <p class="text-sm text-gray-800">As migrations CNAB ainda não foram aplicadas neste tenant.</p>
        <p class="text-sm text-gray-600">Execute, nesta ordem, via Master:</p>
        <ol class="list-decimal pl-5 text-sm text-gray-700">
            <li><code class="bg-gray-100 px-1 rounded text-xs">2026_12_05_cnab_bb_carteiras.sql</code></li>
            <li><code class="bg-gray-100 px-1 rounded text-xs">2026_12_05_cnab_bb_operacao.sql</code></li>
            <li><code class="bg-gray-100 px-1 rounded text-xs">2026_12_09_cnab_bb_ajustes_homologacao.sql</code></li>
        </ol>
        <p class="text-xs text-gray-500">Nunca rode SQL direto no banco.</p>
    </div>
</div>
