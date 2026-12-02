<?php
$esc = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$tipoBadge = static fn($t) => match ($t) {
    'bolsa' => 'bg-blue-100 text-blue-800',
    'irmaos' => 'bg-green-100 text-green-800',
    'convenio' => 'bg-indigo-100 text-indigo-800',
    'funcionario' => 'bg-amber-100 text-amber-800',
    default => 'bg-slate-100 text-slate-700',
};

$tipoLabel = static fn($t) => match ($t) {
    'bolsa' => 'Bolsa',
    'irmaos' => 'Irmãos',
    'convenio' => 'Convênio',
    'funcionario' => 'Funcionário',
    default => 'Manual',
};

$page_header_title = 'Descontos';
$page_header_subtitle = 'Gerencie as regras de desconto disponíveis para contratos.';
$page_header_icon = 'fa-solid fa-percent';
ob_start();
?>
<button type="button" data-csp-click="openDiscountDrawer"
        class="btn-primary-custom inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
    <i class="fa-solid fa-plus mr-2"></i>
    Nova Regra
</button>
<?php
$page_header_actions = ob_get_clean();
include \App\Core\ViewPaths::adminPartial('page_header_list.php');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nome</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tipo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cálculo</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Valor</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Acumulável</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Aprovação</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php if (empty($rules)): ?>
                <tr>
                    <td colspan="8" class="px-6 py-12 text-center text-gray-500">
                        <i class="fa-solid fa-tags text-4xl text-gray-300 mb-4 block"></i>
                        <p>Nenhuma regra cadastrada.</p>
                        <button type="button" data-csp-click="openDiscountDrawer"
                                class="btn-primary-custom mt-4 inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
                            <i class="fa-solid fa-plus mr-2"></i> Nova Regra
                        </button>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($rules as $r): ?>
                <tr class="hover:bg-gray-50 <?= empty($r['ativo']) ? 'opacity-60' : '' ?>">
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $esc($r['nome']) ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $tipoBadge($r['tipo']) ?>">
                            <?= $esc($tipoLabel($r['tipo'])) ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                        <?= ($r['calculo'] ?? '') === 'percentual' ? 'Percentual' : 'Valor fixo' ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-semibold text-gray-900">
                        <?= ($r['calculo'] ?? '') === 'percentual'
                            ? $esc($r['valor']) . '%'
                            : 'R$ ' . number_format((float) $r['valor'], 2, ',', '.') ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-center text-gray-500">
                        <?= !empty($r['acumulavel']) ? '<i class="fa-solid fa-check text-green-600"></i>' : '<span class="text-gray-300">—</span>' ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-center">
                        <?php if (!empty($r['requer_aprovacao'])): ?>
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-amber-100 text-amber-800">Requer</span>
                        <?php else: ?>
                        <span class="text-gray-400 text-xs">Automática</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-center">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= !empty($r['ativo']) ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-700' ?>">
                            <?= !empty($r['ativo']) ? 'Ativa' : 'Inativa' ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-right">
                        <?php ob_start(); ?>
                        <button type="button" data-csp-click="openDiscountDrawer" data-csp-arg="<?= (int) $r['id'] ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-pen text-gray-400 w-4 text-center"></i> Editar
                        </button>
                        <form method="POST" action="<?= URL ?>/admin/finance/discount-rules/<?= (int) $r['id'] ?>/toggle">
                            <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
                            <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i class="fa-solid <?= !empty($r['ativo']) ? 'fa-toggle-off' : 'fa-toggle-on' ?> text-gray-400 w-4 text-center"></i>
                                <?= !empty($r['ativo']) ? 'Desativar' : 'Ativar' ?>
                            </button>
                        </form>
                        <?php
                        $row_actions_dropdown_items = ob_get_clean();
                        $row_actions_dropdown_id = 'row-actions-discount-' . (int) $r['id'];
                        include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php');
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="discountDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeDiscountDrawer"></div>
<aside id="discountDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-3xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <h2 id="discountDrawerTitle" class="text-xl font-bold text-gray-900">Nova Regra de Desconto</h2>
        <button type="button" data-csp-click="closeDiscountDrawer" class="text-gray-400 hover:text-gray-600 p-1">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>

    <form id="discount-form" class="flex flex-col flex-1 overflow-hidden" data-mode="create">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token) ?>">
        <input type="hidden" id="discount_id" value="">

        <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-8">
            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Dados da regra</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div class="sm:col-span-2">
                        <label for="discount_nome" class="block text-sm font-medium text-gray-700 mb-1">
                            Nome <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="discount_nome" name="nome" required placeholder="Ex: Bolsa Social 50%"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="discount_tipo" class="block text-sm font-medium text-gray-700 mb-1">Tipo</label>
                        <select id="discount_tipo" name="tipo"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="bolsa">Bolsa</option>
                            <option value="irmaos">Irmãos</option>
                            <option value="convenio">Convênio</option>
                            <option value="funcionario">Funcionário</option>
                            <option value="manual">Manual</option>
                        </select>
                    </div>
                    <div>
                        <label for="discount_calculo" class="block text-sm font-medium text-gray-700 mb-1">Cálculo</label>
                        <select id="discount_calculo" name="calculo"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="percentual">Percentual (%)</option>
                            <option value="fixo">Valor fixo (R$)</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="discount_valor" class="block text-sm font-medium text-gray-700 mb-1">
                            <span id="discount_valor_label">Percentual</span> <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="discount_valor" name="valor" required placeholder="Ex: 30" inputmode="decimal"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500 font-mono">
                        <p id="discount_valor_hint" class="text-xs text-gray-500 mt-1">Percentual aplicado sobre o saldo (em cascata, se acumulável).</p>
                    </div>
                    <div class="sm:col-span-2 space-y-3">
                        <label class="flex items-start gap-2 text-sm text-gray-700 cursor-pointer">
                            <input type="checkbox" id="discount_acumulavel" name="acumulavel" value="1"
                                   class="mt-0.5 rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                            <span>
                                <span class="font-medium">Acumulável (em cascata)</span>
                                <span class="block text-xs text-gray-500 mt-0.5">
                                    Entra sobre o valor que sobrou. Ex.: 30% e depois 10% de irmão ⇒ o 10% incide nos 70% restantes, não no valor original.
                                </span>
                            </span>
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                            <input type="checkbox" id="discount_requer_aprovacao" name="requer_aprovacao" value="1"
                                   class="rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                            Requer aprovação
                        </label>
                    </div>
                </div>
            </section>
        </div>

        <div class="px-6 sm:px-8 py-5 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
            <button type="button" data-csp-click="closeDiscountDrawer"
                    class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                Cancelar
            </button>
            <button type="submit"
                    class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                <span id="discount-form-submit-label">Criar Regra</span>
            </button>
        </div>
    </form>
</aside>

<script>
(function () {
    var URL_BASE = <?= json_encode(rtrim(URL, '/'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    function syncValorFieldByCalculo() {
        var isPct = document.getElementById('discount_calculo').value === 'percentual';
        var label = document.getElementById('discount_valor_label');
        var input = document.getElementById('discount_valor');
        var hint = document.getElementById('discount_valor_hint');
        if (isPct) {
            label.textContent = 'Percentual';
            input.placeholder = 'Ex: 30';
            hint.textContent = 'Informe só o número (ex.: 30 = 30%). Em cascata, incide sobre o que sobrou.';
        } else {
            label.textContent = 'Valor';
            input.placeholder = '0,00';
            hint.textContent = 'Valor fixo em reais abatido do saldo do contrato.';
        }
    }

    function showDiscountDrawer() {
        document.getElementById('discountDrawerBackdrop').classList.remove('hidden');
        var drawer = document.getElementById('discountDrawer');
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }
    function closeDiscountDrawer() {
        document.getElementById('discountDrawerBackdrop').classList.add('hidden');
        var drawer = document.getElementById('discountDrawer');
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }
    function openDiscountDrawer(id) {
        var form = document.getElementById('discount-form');
        form.reset();
        document.getElementById('discount_id').value = '';
        document.getElementById('discount_acumulavel').checked = false;
        document.getElementById('discount_requer_aprovacao').checked = false;
        syncValorFieldByCalculo();

        if (!id) {
            form.dataset.mode = 'create';
            document.getElementById('discountDrawerTitle').textContent = 'Nova Regra de Desconto';
            document.getElementById('discount-form-submit-label').textContent = 'Criar Regra';
            showDiscountDrawer();
            return;
        }

        form.dataset.mode = 'edit';
        document.getElementById('discountDrawerTitle').textContent = 'Editar Regra de Desconto';
        document.getElementById('discount-form-submit-label').textContent = 'Salvar Alterações';
        showDiscountDrawer();

        fetch(URL_BASE + '/admin/finance/discount-rules/' + id + '/dados')
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success) {
                    alert('Erro: ' + (data.error || 'Não foi possível carregar a regra'));
                    closeDiscountDrawer();
                    return;
                }
                var item = data.item;
                document.getElementById('discount_id').value = item.id;
                document.getElementById('discount_nome').value = item.nome || '';
                document.getElementById('discount_tipo').value = item.tipo || 'manual';
                document.getElementById('discount_calculo').value = item.calculo || 'percentual';
                document.getElementById('discount_valor').value = String(item.valor ?? '').replace('.', ',');
                document.getElementById('discount_acumulavel').checked = !!parseInt(item.acumulavel, 10);
                document.getElementById('discount_requer_aprovacao').checked = !!parseInt(item.requer_aprovacao, 10);
                syncValorFieldByCalculo();
            })
            .catch(function () {
                alert('Erro de conexão ao carregar a regra.');
                closeDiscountDrawer();
            });
    }

    document.getElementById('discount_calculo').addEventListener('change', syncValorFieldByCalculo);

    window.openDiscountDrawer = openDiscountDrawer;
    window.closeDiscountDrawer = closeDiscountDrawer;

    document.getElementById('discount-form').addEventListener('submit', function (e) {
        e.preventDefault();
        var mode = this.dataset.mode;
        var id = document.getElementById('discount_id').value;
        var submitBtn = this.querySelector('button[type="submit"]');
        var submitLabel = document.getElementById('discount-form-submit-label');
        var originalText = submitLabel.textContent;
        submitBtn.disabled = true;
        submitLabel.textContent = 'Salvando...';

        var url = mode === 'create'
            ? (URL_BASE + '/admin/finance/discount-rules')
            : (URL_BASE + '/admin/finance/discount-rules/' + id + '/update');

        fetch(url, {
            method: 'POST',
            body: new FormData(this),
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Erro: ' + (data.error || 'Erro ao salvar'));
                }
            })
            .catch(function () { alert('Erro de conexão. Tente novamente.'); })
            .finally(function () {
                submitBtn.disabled = false;
                submitLabel.textContent = originalText;
            });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeDiscountDrawer();
    });
})();
</script>
