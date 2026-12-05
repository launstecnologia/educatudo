<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
include __DIR__ . '/_topo.php';
$carteiras = $carteiras ?? [];
$carteira_id = (int) ($carteira_id ?? 0);
$candidatos = $candidatos ?? [];
$titulos = $titulos ?? [];
?>
<div class="w-full space-y-6">
    <form method="get" class="bg-white rounded-xl shadow-sm border p-4 grid grid-cols-1 md:grid-cols-4 gap-4">
        <div>
            <label class="text-sm text-gray-700">Carteira</label>
            <select name="carteira_id" class="w-full mt-1 border rounded-lg px-3 py-2 bg-white">
                <?php foreach ($carteiras as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $carteira_id === (int)$c['id'] ? 'selected' : '' ?>><?= $esc($c['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div><label class="text-sm text-gray-700">Venc. de</label><input type="date" name="vencimento_de" value="<?= $esc($_GET['vencimento_de'] ?? '') ?>" class="w-full mt-1 border rounded-lg px-3 py-2"></div>
        <div><label class="text-sm text-gray-700">Venc. até</label><input type="date" name="vencimento_ate" value="<?= $esc($_GET['vencimento_ate'] ?? '') ?>" class="w-full mt-1 border rounded-lg px-3 py-2"></div>
        <div class="flex items-end"><button class="btn-primary-custom px-4 py-2 rounded-lg text-sm">Filtrar</button></div>
    </form>

    <div class="bg-white rounded-xl shadow-sm border overflow-hidden">
        <div class="px-5 py-3 border-b bg-gray-50 font-semibold text-sm">Parcelas elegíveis (sem título ativo)</div>
        <form method="post" action="<?= URL ?>/admin/finance/cnab/titulos/criar">
            <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
            <input type="hidden" name="carteira_id" value="<?= $carteira_id ?>">
            <div class="overflow-x-auto max-h-80">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50"><tr>
                        <th class="px-3 py-2"></th><th class="px-3 py-2 text-left">Aluno</th><th class="px-3 py-2 text-left">Pagador</th><th class="px-3 py-2 text-left">Venc.</th><th class="px-3 py-2 text-right">Valor</th>
                    </tr></thead>
                    <tbody class="divide-y">
                    <?php foreach ($candidatos as $p): if (!empty($p['titulo_existente_id'])) continue; ?>
                        <tr>
                            <td class="px-3 py-2"><input type="checkbox" name="parcela_ids[]" value="<?= (int)$p['id'] ?>"></td>
                            <td class="px-3 py-2"><?= $esc($p['aluno_nome'] ?? '') ?></td>
                            <td class="px-3 py-2"><?= $esc($p['responsavel_nome'] ?? '') ?></td>
                            <td class="px-3 py-2"><?= $esc(date('d/m/Y', strtotime($p['data_vencimento']))) ?></td>
                            <td class="px-3 py-2 text-right"><?= number_format((float)$p['valor_cobrado'], 2, ',', '.') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t"><button class="btn-primary-custom px-4 py-2 rounded-lg text-sm">Gerar títulos selecionados</button></div>
        </form>
    </div>

    <form method="post" action="<?= URL ?>/admin/finance/cnab/titulos/boletos-lote" class="bg-white rounded-xl shadow-sm border overflow-hidden">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? '') ?>">
        <input type="hidden" name="carteira_id" value="<?= $carteira_id ?>">
        <div class="px-5 py-3 border-b bg-gray-50 flex flex-wrap items-center justify-between gap-3">
            <span class="font-semibold text-sm">Títulos da carteira</span>
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <select name="formato" class="border rounded-lg px-2 py-1.5 bg-white">
                    <option value="a4">Lote A4</option>
                    <option value="carne">Carnê</option>
                </select>
                <label class="inline-flex items-center gap-1 text-xs text-gray-600">
                    <input type="checkbox" name="teste" value="1"> Incluir testes (NÃO PAGÁVEL)
                </label>
                <button class="btn-primary-custom px-3 py-1.5 rounded-lg text-xs">Gerar PDFs selecionados</button>
            </div>
        </div>
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50"><tr>
                <th class="px-3 py-2"></th>
                <th class="px-3 py-2 text-left">Nosso Nº</th><th class="px-3 py-2 text-left">Pagador</th><th class="px-3 py-2 text-left">Venc.</th><th class="px-3 py-2 text-right">Valor</th><th class="px-3 py-2 text-left">Status</th><th class="px-3 py-2 text-right">Boleto</th>
            </tr></thead>
            <tbody class="divide-y">
            <?php if ($titulos === []): ?><tr><td colspan="7" class="px-3 py-6 text-gray-500">Nenhum título</td></tr><?php endif; ?>
            <?php foreach ($titulos as $t): ?>
                <tr>
                    <td class="px-3 py-2"><input type="checkbox" name="titulo_ids[]" value="<?= (int)$t['id'] ?>"></td>
                    <td class="px-3 py-2 font-mono"><?= $esc($t['nosso_numero']) ?></td>
                    <td class="px-3 py-2"><?= $esc($t['pagador_nome']) ?></td>
                    <td class="px-3 py-2"><?= $esc(date('d/m/Y', strtotime($t['data_vencimento']))) ?></td>
                    <td class="px-3 py-2 text-right"><?= number_format((float)$t['valor_nominal'], 2, ',', '.') ?></td>
                    <td class="px-3 py-2"><?= $esc($t['status_bancario']) ?> / <?= $esc($t['status_financeiro']) ?></td>
                    <td class="px-3 py-2 text-right space-x-2 whitespace-nowrap">
                        <?php if (!empty($t['pdf_liberado'])): ?>
                        <a class="text-primary hover:underline" href="<?= URL ?>/admin/finance/cnab/titulos/<?= (int)$t['id'] ?>/boleto.pdf" target="_blank">PDF</a>
                        <button type="button" class="text-gray-600 hover:underline"
                            onclick="fetch('<?= URL ?>/admin/finance/cnab/titulos/<?= (int)$t['id'] ?>/linha-digitavel').then(r=>r.json()).then(d=>{if(d.ok){navigator.clipboard.writeText(d.linha_digitavel);alert('Linha copiada');}else{alert(d.erro||'Erro');}})">Copiar linha</button>
                        <?php else: ?>
                        <a class="text-amber-700 hover:underline" href="<?= URL ?>/admin/finance/cnab/titulos/<?= (int)$t['id'] ?>/boleto-teste.pdf" target="_blank" title="Marca d'água NÃO PAGÁVEL">Teste</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </form>
</div>
