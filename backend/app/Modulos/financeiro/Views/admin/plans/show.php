<?php /** @var array $plan @var string $csrf_token */ ?>
<?php
$page_header_back_url = URL . '/admin/finance/plans';
$page_header_title = (string) ($plan['nome'] ?? 'Plano');
$page_header_icon = 'fa-solid fa-layer-group';
$page_header_subtitle_html = htmlspecialchars((string) ($plan['ano_letivo_nome'] ?? ''))
    . (!empty($plan['ciclo_nome']) ? ' · ' . htmlspecialchars((string) $plan['ciclo_nome']) : '')
    . ' <span class="ml-2 inline-flex px-2 py-0.5 rounded-full text-xs font-semibold '
    . (!empty($plan['ativo']) ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600')
    . '">' . (!empty($plan['ativo']) ? 'Ativo' : 'Inativo') . '</span>';
ob_start();
?>
<form method="POST" action="<?= URL ?>/admin/finance/plans/<?= (int)$plan['id'] ?>/toggle">
    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
    <button type="submit"
            class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
        <?= !empty($plan['ativo']) ? 'Desativar' : 'Ativar' ?>
    </button>
</form>
<button type="button" data-csp-click="openPlanItemDrawer"
        class="btn-primary-custom inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
    <i class="fa-solid fa-plus mr-2"></i>
    Novo item
</button>
<?php
$page_header_actions = ob_get_clean();
$trilha = [
    ['label' => 'Financeiro', 'url' => URL . '/admin/financeiro-escolar'],
    ['label' => 'Planos educacionais', 'url' => URL . '/admin/finance/plans'],
    ['label' => $page_header_title],
];
include \App\Core\ViewPaths::adminPartial('page_header_form.php');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
        <h3 class="text-lg font-semibold text-gray-900">Itens do Plano</h3>
        <span class="text-sm text-gray-500">Total: <strong class="text-gray-900">R$ <?= number_format($plan['total_plan'] ?? 0, 2, ',', '.') ?></strong></span>
    </div>

    <?php if (!empty($plan['items'])): ?>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Descrição</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Valor anual</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Parcelas</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Início–Fim</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Dia Venc.</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Instituição</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($plan['items'] as $item): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                        <?= htmlspecialchars((string)$item['descricao']) ?>
                        <?php if ($item['fornecedor_externo']): ?>
                            <span class="ml-1 inline-flex px-2 py-0.5 rounded text-xs bg-orange-50 text-orange-700">externo</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-medium text-gray-900">R$ <?= number_format($item['valor_base'], 2, ',', '.') ?></td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-center text-gray-600"><?= (int)$item['num_parcelas'] ?>x</td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-center text-gray-500">
                        <?= (int)$item['mes_inicio'] ?>/<?= (int)($item['mes_fim'] ?? $item['mes_inicio']) ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-center text-gray-500"><?= $item['dia_vencimento'] ?? '—' ?></td>
                    <td class="px-6 py-4 text-xs text-gray-500">
                        <?php
                        if (!empty($item['unidade_nome'])) {
                            echo '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-medium">'
                               . '<i class="fa-solid fa-building text-indigo-400"></i> '
                               . htmlspecialchars((string)$item['unidade_nome']) . '</span>';
                        } elseif (!empty($item['nome_instituicao'])) {
                            echo htmlspecialchars((string)$item['nome_instituicao']);
                        } else {
                            echo '<span class="text-gray-300">Escola principal</span>';
                        }
                        ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-right">
                        <?php ob_start(); ?>
                        <button type="button" data-csp-click="openPlanItemDrawer" data-csp-arg="<?= (int) $item['id'] ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-pen text-gray-400 w-4 text-center"></i> Editar
                        </button>
                        <div class="border-t border-gray-100 my-1"></div>
                        <form method="POST" action="<?= URL ?>/admin/finance/plans/<?= (int)$plan['id'] ?>/items/<?= (int)$item['id'] ?>/delete"
                              data-csp-confirm="Remover este item?">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                                <i class="fa-solid fa-trash-can text-red-400 w-4 text-center"></i> Remover
                            </button>
                        </form>
                        <?php
                        $row_actions_dropdown_items = ob_get_clean();
                        $row_actions_dropdown_id = 'row-actions-plan-item-' . (int) $item['id'];
                        include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php');
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="bg-gray-50">
                <tr>
                    <td colspan="2" class="px-6 py-3 text-sm font-semibold text-gray-700">Total do Plano</td>
                    <td class="px-6 py-3 text-sm text-right font-semibold text-gray-900">R$ <?= number_format($plan['total_plan'] ?? 0, 2, ',', '.') ?></td>
                    <td colspan="5"></td>
                </tr>
            </tfoot>
        </table>
    </div>
    <?php else: ?>
    <div class="px-6 py-12 text-center text-gray-500">
        <i class="fa-solid fa-list-ul text-4xl text-gray-300 mb-4 block"></i>
        <p>Nenhum item adicionado ainda.</p>
        <button type="button" data-csp-click="openPlanItemDrawer"
                class="btn-primary-custom mt-4 inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
            <i class="fa-solid fa-plus mr-2"></i> Novo item
        </button>
    </div>
    <?php endif; ?>
</div>

<div id="planItemDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closePlanItemDrawer"></div>
<aside id="planItemDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-4xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <h2 id="planItemDrawerTitle" class="text-xl font-bold text-gray-900">Novo item</h2>
        <button type="button" data-csp-click="closePlanItemDrawer" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>

    <form id="plan-item-form" method="POST" action="<?= URL ?>/admin/finance/plans/<?= (int)$plan['id'] ?>/items"
          class="flex flex-col flex-1 overflow-hidden" data-mode="create">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <input type="hidden" id="pi_id" value="">

        <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-8">
            <input type="hidden" id="pi_num_parcelas" name="num_parcelas" value="13">
            <input type="hidden" id="pi_mes_inicio" name="mes_inicio" value="1">
            <input type="hidden" id="pi_mes_fim" name="mes_fim" value="12">
            <input type="hidden" id="pi_ano_cobranca" name="ano_cobranca" value="ano_anterior">
            <input type="hidden" id="pi_entrada_mes_inicio" name="entrada_mes_inicio" value="">
            <input type="hidden" id="pi_entrada_mes_fim" name="entrada_mes_fim" value="">
            <input type="hidden" id="pi_entrada_meses_json" name="entrada_meses_json" value="">
            <input type="hidden" id="pi_categoria" name="categoria" value="mensalidade">

            <section>
                <h3 class="text-base font-semibold text-gray-900 mb-4">Dados do item</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <label for="pi_descricao" class="block text-sm font-medium text-gray-700 mb-1">
                            Descrição <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="pi_descricao" name="descricao" required placeholder="Ex: Mensalidade"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="pi_valor_base" class="block text-sm font-medium text-gray-700 mb-1">
                            <span id="pi_valor_base_label">Valor anual (R$)</span> <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="pi_valor_base" name="valor_base" required placeholder="0,00" inputmode="decimal"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="pi_unidade_id" class="block text-sm font-medium text-gray-700 mb-1">Empresa faturadora <span class="text-red-500">*</span></label>
                        <select id="pi_unidade_id" name="unidade_id"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Escola padrão</option>
                            <?php foreach ($unidades ?? [] as $u): ?>
                                <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars((string)$u['nome']) ?> — <?= htmlspecialchars((string)($u['razao_social'] ?? '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="flex items-start gap-3">
                            <input type="checkbox" name="fornecedor_externo" id="pi_fext" value="1"
                                   class="mt-0.5 rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                            <span>
                                <span class="block text-sm font-medium text-gray-700">Fornecedor externo</span>
                                <span class="block text-xs text-gray-500 mt-0.5">Marque se o pagamento é feito a terceiros (ex: editora, fornecedor de uniforme).</span>
                            </span>
                        </label>
                    </div>
                    <div id="pi-nome-instituicao-wrapper" class="sm:col-span-2 hidden">
                        <label for="pi_nome_instituicao" class="block text-sm font-medium text-gray-700 mb-1">Nome da Instituição</label>
                        <input type="text" id="pi_nome_instituicao" name="nome_instituicao" placeholder="Ex: Livraria XYZ"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                </div>
            </section>

            <section id="pi-pagamento" class="space-y-5">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="text-base font-semibold text-gray-900">Pagamento inicial</h3>
                    <label for="pi_entrada_habilitar" class="inline-flex items-center gap-2.5 cursor-pointer select-none">
                        <span class="text-sm font-medium text-gray-700">Habilitar</span>
                        <span class="relative inline-flex items-center">
                            <input type="checkbox" id="pi_entrada_habilitar" checked class="sr-only peer">
                            <span class="w-11 h-6 bg-gray-200 rounded-full peer-focus:ring-4 peer-focus:ring-blue-300 peer-checked:bg-blue-600 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></span>
                        </span>
                    </label>
                </div>
                <div id="pi-pagamento-corpo" class="space-y-5">
                    <div>
                        <label for="pi_entrada_nome" class="block text-sm font-medium text-gray-700 mb-1">Nome da cobrança</label>
                        <input type="text" id="pi_entrada_nome" value="Parcela inicial"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="pi_forma_calculo" class="block text-sm font-medium text-gray-700 mb-1">Forma de cálculo</label>
                        <select id="pi_forma_calculo"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="equivalente">Equivalente a uma mensalidade</option>
                            <option value="informado">Valor informado</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                        <div>
                            <label for="pi_valor_entrada" class="block text-sm font-medium text-gray-700 mb-1">Valor total da entrada</label>
                            <p id="pi_valor_entrada_vista" class="text-lg font-semibold text-gray-900 py-1">R$ 0,00</p>
                            <input type="text" id="pi_valor_entrada" name="valor_entrada" inputmode="decimal" placeholder="0,00"
                                   class="hidden w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                        </div>
                        <div>
                            <label for="pi_entrada_num_parcelas" class="block text-sm font-medium text-gray-700 mb-1">Parcelar entrada em</label>
                            <select id="pi_entrada_num_parcelas" name="entrada_num_parcelas"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                                <?php for ($n = 1; $n <= 6; $n++): ?>
                                    <option value="<?= $n ?>" <?= $n === 3 ? 'selected' : '' ?>><?= $n ?>x</option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="pi_primeiro_venc_entrada" class="block text-sm font-medium text-gray-700 mb-1">Primeiro vencimento</label>
                        <select id="pi_primeiro_venc_entrada"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="contratacao">Na contratação</option>
                        </select>
                    </div>
                    <div id="pi-entrada-meses-wrap" class="space-y-3">
                        <p class="text-sm font-medium text-gray-700">Vencimento das demais parcelas da entrada</p>
                        <div id="pi-entrada-meses-lista" class="space-y-3"></div>
                    </div>
                    <input type="hidden" name="permite_desconto" value="0">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="permite_desconto" id="pi_permite_desconto" value="1" checked
                               class="rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                        Permitir desconto no pagamento inicial
                    </label>
                </div>
            </section>

            <section id="pi-anuidade" class="space-y-5">
                <h3 class="text-base font-semibold text-gray-900">Parcelamento da anuidade</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <p class="text-sm font-medium text-gray-700 mb-1">Saldo a parcelar</p>
                        <p id="pi_saldo_vista" class="text-lg font-semibold text-gray-900">R$ 0,00</p>
                    </div>
                    <div>
                        <label for="pi_qtd_saldo" class="block text-sm font-medium text-gray-700 mb-1">Quantidade de parcelas do saldo</label>
                        <select id="pi_qtd_saldo"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <?php for ($n = 1; $n <= 12; $n++): ?>
                                <option value="<?= $n ?>" <?= $n === 12 ? 'selected' : '' ?>><?= $n ?>x</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label for="pi_mes_inicio_ui" class="block text-sm font-medium text-gray-700 mb-1"><span id="pi_mes_inicio_label">Primeiro vencimento</span></label>
                        <select id="pi_mes_inicio_ui"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?= $m ?>"><?= $m ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div id="pi-periodicidade">
                        <p class="block text-sm font-medium text-gray-700 mb-1">Periodicidade</p>
                        <p id="pi-periodicidade-valor" class="w-full px-3 py-2 border border-gray-200 rounded-lg bg-gray-50 text-gray-900">Mensal</p>
                    </div>
                    <div>
                        <label for="pi_dia_vencimento" class="block text-sm font-medium text-gray-700 mb-1">Dia de vencimento</label>
                        <input type="number" id="pi_dia_vencimento" name="dia_vencimento" min="1" max="31" placeholder="5"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" id="pi_desconto_anuidade" checked
                           class="rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                    Permitir desconto nas parcelas da anuidade
                </label>
            </section>

            <section id="pi-resumo" class="space-y-4">
                <h3 class="text-base font-semibold text-gray-900">Resumo financeiro</h3>
                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 space-y-4">
                    <div id="pi-resumo-entrada">
                        <p id="pi-resumo-nome" class="text-sm text-gray-600">Parcela inicial</p>
                        <p id="pi-resumo-entrada-valor" class="text-lg font-semibold text-gray-900">R$ 0,00</p>
                        <p id="pi-resumo-entrada-detalhe" class="text-sm text-gray-500"></p>
                    </div>
                    <div class="border-t border-gray-200 pt-4">
                        <p class="text-sm text-gray-600">Saldo da anuidade</p>
                        <p id="pi-resumo-saldo" class="text-lg font-semibold text-gray-900">R$ 0,00</p>
                        <p id="pi-resumo-saldo-detalhe" class="text-sm text-gray-500"></p>
                    </div>
                    <div class="border-t border-gray-200 pt-4 space-y-1">
                        <div class="flex items-center justify-between">
                            <p class="text-sm text-gray-600">Total de cobranças</p>
                            <p id="pi-resumo-qtd" class="text-base font-semibold text-gray-900">0</p>
                        </div>
                        <p class="text-sm text-gray-900"><span class="font-semibold">Valor total anual</span> <span id="pi-resumo-anual" class="font-semibold">R$ 0,00</span></p>
                    </div>
                </div>
                <button type="button" id="pi_conferir"
                        class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Conferir valores das parcelas
                </button>
                <div id="pi-conferir-lista" class="hidden rounded-xl border border-gray-200 divide-y divide-gray-100"></div>
            </section>
        </div>

        <div class="px-6 sm:px-8 py-5 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
            <button type="button" data-csp-click="closePlanItemDrawer"
                    class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                Cancelar
            </button>
            <button type="submit"
                    class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                <span id="plan-item-form-submit-label">Adicionar item</span>
            </button>
        </div>
    </form>
</aside>

<script>
(function () {
    var PLAN_ID = <?= (int) $plan['id'] ?>;
    var URL_BASE = <?= json_encode(URL, JSON_UNESCAPED_SLASHES) ?>;
    var ANO = <?= (int) (preg_replace('/\D+/', '', (string) ($plan['ano_letivo_nome'] ?? '')) ?: date('Y')) ?>;
    var form = document.getElementById('plan-item-form');
    var inputValor = document.getElementById('pi_valor_base');
    var inputEntrada = document.getElementById('pi_valor_entrada');
    var fext = document.getElementById('pi_fext');
    var wrapperInst = document.getElementById('pi-nome-instituicao-wrapper');
    var submitBtn = form.querySelector('button[type="submit"]');
    var submitLabel = document.getElementById('plan-item-form-submit-label');
    var entradaMesesEstado = [0, 11, 12];

    function el(id) { return document.getElementById(id); }
    function setSubmitEnabled(enabled) {
        if (!submitBtn) return;
        submitBtn.disabled = !enabled;
        submitBtn.classList.toggle('opacity-60', !enabled);
        submitBtn.classList.toggle('cursor-not-allowed', !enabled);
    }
    function maskBRL(val) {
        val = String(val || '').replace(/\D/g, '');
        if (!val) return '';
        val = (parseInt(val, 10) / 100).toFixed(2);
        return val.replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }
    function formatValorFromNumber(n) {
        var cents = Math.round(Number(n) * 100);
        if (!isFinite(cents) || cents < 0) cents = 0;
        return maskBRL(String(cents));
    }
    function parseValorCampo(node) {
        if (!node || !String(node.value || '').trim()) return 0;
        var n = parseFloat(String(node.value).replace(/\./g, '').replace(',', '.'));
        return isFinite(n) && n > 0 ? n : 0;
    }
    function textoBrl(n) {
        return (Number(n) || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function nomePeriodicidade(n) {
        var nomes = { 1: 'Único', 2: 'Semestral', 3: 'Quadrimestral', 4: 'Trimestral', 6: 'Bimestral', 12: 'Mensal' };
        if (nomes[n]) return nomes[n];
        return n > 1 ? 'Mensal' : 'Único';
    }
    function passoMeses(n) {
        return (n > 1 && 12 % n === 0) ? (12 / n) : 1;
    }
    function renderPeriodicidade(s) {
        var box = el('pi-periodicidade');
        var texto = el('pi-periodicidade-valor');
        var labelVenc = el('pi_mes_inicio_label');
        if (box) box.classList.toggle('hidden', s.nSaldo <= 1);
        if (texto) texto.textContent = nomePeriodicidade(s.nSaldo);
        if (labelVenc) labelVenc.textContent = s.nSaldo <= 1 ? 'Vencimento' : 'Primeiro vencimento';
    }
    function diaAtual() {
        var d = parseInt(el('pi_dia_vencimento').value, 10);
        return (d >= 1 && d <= 31) ? d : 5;
    }
    function dataLabel(mes, ano) {
        return pad(diaAtual()) + '/' + pad(mes) + '/' + String(ano).slice(-2);
    }
    function anoExibicao() {
        return el('pi_ano_cobranca').value === 'ano_letivo' ? ANO : (ANO - 1);
    }
    function dividirCentavos(total, n) {
        n = Math.max(1, n | 0);
        var cents = Math.round((Number(total) || 0) * 100);
        if (cents < 0) cents = 0;
        var base = Math.floor(cents / n);
        var resto = cents - (base * n);
        var out = [];
        for (var i = 0; i < n; i++) {
            out.push((base + (i >= n - resto ? 1 : 0)) / 100);
        }
        return out;
    }
    function garantirMeses(n) {
        if (n <= 0) { entradaMesesEstado = []; return; }
        if (!entradaMesesEstado || !entradaMesesEstado.length) entradaMesesEstado = [0];
        if (entradaMesesEstado[0] !== 0) entradaMesesEstado.unshift(0);
        entradaMesesEstado[0] = 0;
        var prefer = [11, 12, 10, 9, 8, 7, 6, 5, 4, 3, 2, 1];
        while (entradaMesesEstado.length < n) {
            var next = 1;
            for (var p = 0; p < prefer.length; p++) {
                if (entradaMesesEstado.indexOf(prefer[p]) < 0) { next = prefer[p]; break; }
            }
            entradaMesesEstado.push(next);
        }
        while (entradaMesesEstado.length > n) entradaMesesEstado.pop();
        var usados = {};
        for (var k = 1; k < entradaMesesEstado.length; k++) {
            var mes = entradaMesesEstado[k];
            if (mes < 1 || mes > 12 || usados[mes]) {
                for (var c = 1; c <= 12; c++) {
                    if (!usados[c]) { mes = c; break; }
                }
            }
            usados[mes] = true;
            entradaMesesEstado[k] = mes;
        }
    }
    function garantirOpcaoParcelas(qtd) {
        var sel = el('pi_entrada_num_parcelas');
        qtd = Math.max(1, Math.min(13, qtd || 1));
        if (!sel.querySelector('option[value="' + qtd + '"]')) {
            var opt = document.createElement('option');
            opt.value = String(qtd);
            opt.textContent = qtd + 'x';
            sel.appendChild(opt);
        }
        sel.value = String(qtd);
    }
    function syncFext() {
        if (wrapperInst) wrapperInst.classList.toggle('hidden', !(fext && fext.checked));
    }
    function ler() {
        var hab = !!(el('pi_entrada_habilitar') && el('pi_entrada_habilitar').checked);
        var nSaldo = Math.max(1, Math.min(12, parseInt(el('pi_qtd_saldo').value, 10) || 12));
        var nEnt = Math.max(1, Math.min(13, parseInt(el('pi_entrada_num_parcelas').value, 10) || 1));
        var forma = (el('pi_forma_calculo') && el('pi_forma_calculo').value) || 'equivalente';
        var anual = parseValorCampo(inputValor);
        var entrada = 0;
        if (hab && anual > 0) {
            if (forma === 'equivalente') {
                entrada = Math.round((anual / (nSaldo + 1)) * 100) / 100;
            } else {
                entrada = parseValorCampo(inputEntrada);
                if (entrada > anual) entrada = anual;
            }
        }
        var saldo = Math.round((anual - entrada) * 100) / 100;
        if (saldo < 0) saldo = 0;
        return { cat: 'mensalidade', mensal: true, hab: hab, nSaldo: nSaldo, nEnt: nEnt, forma: forma, anual: anual, entrada: entrada, saldo: saldo };
    }
    function syncOcultos(s) {
        var selEnt = el('pi_entrada_num_parcelas');
        var mesIni = Math.max(1, Math.min(12, parseInt(el('pi_mes_inicio_ui').value, 10) || 1));
        el('pi_num_parcelas').value = s.hab ? String(Math.min(13, s.nSaldo + 1)) : String(s.nSaldo);
        el('pi_mes_inicio').value = String(mesIni);
        var deslocFim = (s.nSaldo - 1) * passoMeses(s.nSaldo);
        el('pi_mes_fim').value = String(((mesIni - 1 + deslocFim) % 12) + 1);
        if (selEnt) selEnt.disabled = false;
        if (s.hab) {
            if (s.forma === 'equivalente') {
                inputEntrada.value = s.entrada > 0 ? formatValorFromNumber(s.entrada) : '';
            }
            garantirMeses(s.nEnt);
            var inicioAno = parseInt(el('pi_mes_inicio_ui').value, 10) || 1;
            var extras = (entradaMesesEstado || []).filter(function (m) { return m >= 1 && m <= 12; });
            var anterior = false;
            for (var a = 0; a < extras.length; a++) {
                if (extras[a] > inicioAno) { anterior = true; break; }
            }
            el('pi_ano_cobranca').value = anterior ? 'ano_anterior' : 'ano_letivo';
        } else {
            inputEntrada.value = '';
            entradaMesesEstado = [];
            if (s.mensal) el('pi_ano_cobranca').value = 'ano_letivo';
        }
        var jsonEl = el('pi_entrada_meses_json');
        var iniEl = el('pi_entrada_mes_inicio');
        var fimEl = el('pi_entrada_mes_fim');
        if (jsonEl) jsonEl.value = JSON.stringify(entradaMesesEstado || []);
        var cal = (entradaMesesEstado || []).filter(function (m) { return m >= 1 && m <= 12; });
        if (iniEl) iniEl.value = cal.length ? String(Math.min.apply(null, cal)) : '';
        if (fimEl) fimEl.value = cal.length ? String(Math.max.apply(null, cal)) : '';
    }
    function renderDatasAnuidade() {
        var sel = el('pi_mes_inicio_ui');
        if (!sel) return;
        var atual = sel.value;
        for (var i = 0; i < sel.options.length; i++) {
            sel.options[i].text = dataLabel(parseInt(sel.options[i].value, 10), ANO);
        }
        if (atual) sel.value = atual;
    }
    function renderParcelasEntrada(s) {
        var wrap = el('pi-entrada-meses-wrap');
        var lista = el('pi-entrada-meses-lista');
        if (!wrap || !lista) return;
        if (!s.hab || s.nEnt <= 1) {
            wrap.classList.add('hidden');
            lista.innerHTML = '';
            return;
        }
        wrap.classList.remove('hidden');
        var partes = dividirCentavos(s.entrada, s.nEnt);
        var ano = anoExibicao();
        lista.innerHTML = '';
        for (var idx = 1; idx < s.nEnt; idx++) {
            var mes = entradaMesesEstado[idx] || 11;
            var opts = '';
            for (var m = 1; m <= 12; m++) {
                opts += '<option value="' + m + '"' + (m === mes ? ' selected' : '') + '>' + dataLabel(m, ano) + '</option>';
            }
            var row = document.createElement('div');
            row.className = 'flex items-center gap-3';
            row.innerHTML = '<span class="w-24 shrink-0 text-sm text-gray-700">' + (idx + 1) + 'ª parcela</span>'
                + '<select data-entrada-mes-idx="' + idx + '" class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-green-500">' + opts + '</select>'
                + '<span class="w-28 shrink-0 text-right text-sm font-medium text-gray-900">' + textoBrl(partes[idx] || 0) + '</span>';
            lista.appendChild(row);
        }
    }
    function renderResumo(s) {
        var nome = ((el('pi_entrada_nome') && el('pi_entrada_nome').value) || 'Parcela inicial').trim() || 'Parcela inicial';
        el('pi-resumo-nome').textContent = nome;
        el('pi-resumo-entrada').classList.toggle('hidden', !s.hab);
        el('pi-resumo-entrada-valor').textContent = textoBrl(s.entrada);
        var partesEnt = s.hab ? dividirCentavos(s.entrada, s.nEnt) : [];
        el('pi-resumo-entrada-detalhe').textContent = s.hab
            ? (s.nEnt + 'x de aproximadamente ' + textoBrl(partesEnt[0] || 0))
            : '';
        el('pi_saldo_vista').textContent = textoBrl(s.saldo);
        el('pi_valor_entrada_vista').textContent = textoBrl(s.entrada);
        var nSaldo = s.mensal ? s.nSaldo : 0;
        var partesSaldo = nSaldo > 0 ? dividirCentavos(s.saldo, nSaldo) : [];
        el('pi-resumo-saldo').textContent = textoBrl(s.saldo);
        el('pi-resumo-saldo-detalhe').textContent = nSaldo
            ? (nSaldo + 'x de aproximadamente ' + textoBrl(partesSaldo[0] || 0))
            : '';
        el('pi-resumo-anual').textContent = textoBrl(s.anual);
        el('pi-resumo-qtd').textContent = String((s.hab ? s.nEnt : 0) + nSaldo);
        var vista = el('pi_valor_entrada_vista');
        if (s.forma === 'informado' && s.hab) {
            vista.classList.add('hidden');
            inputEntrada.classList.remove('hidden');
        } else {
            vista.classList.remove('hidden');
            inputEntrada.classList.add('hidden');
        }
    }
    function preencherConferir(s) {
        var lista = el('pi-conferir-lista');
        if (!lista) return;
        lista.innerHTML = '';
        function linha(esq, dir) {
            var row = document.createElement('div');
            row.className = 'flex items-center justify-between gap-3 px-4 py-2.5 text-sm';
            row.innerHTML = '<span class="text-gray-700">' + esq + '</span><span class="font-medium text-gray-900">' + dir + '</span>';
            lista.appendChild(row);
        }
        if (s.hab) {
            var partes = dividirCentavos(s.entrada, s.nEnt);
            var ano = anoExibicao();
            linha('Na contratação', textoBrl(partes[0] || 0));
            for (var i = 1; i < s.nEnt; i++) {
                linha(dataLabel(entradaMesesEstado[i] || 11, ano), textoBrl(partes[i] || 0));
            }
        }
        if (s.mensal && s.nSaldo > 0) {
            var mesIni = parseInt(el('pi_mes_inicio').value, 10) || 1;
            var passo = passoMeses(s.nSaldo);
            var partesS = dividirCentavos(s.saldo, s.nSaldo);
            for (var k = 0; k < s.nSaldo; k++) {
                var desloc = k * passo;
                var mes = ((mesIni - 1 + desloc) % 12) + 1;
                var anoM = ANO + Math.floor((mesIni - 1 + desloc) / 12);
                linha(dataLabel(mes, anoM), textoBrl(partesS[k] || 0));
            }
        }
    }
    function atualizar() {
        var s = ler();
        el('pi-pagamento-corpo').classList.toggle('hidden', !s.hab);
        syncOcultos(s);
        renderPeriodicidade(s);
        renderDatasAnuidade();
        renderParcelasEntrada(s);
        renderResumo(s);
        var lista = el('pi-conferir-lista');
        if (lista && !lista.classList.contains('hidden')) preencherConferir(s);
    }
    if (fext) fext.addEventListener('change', syncFext);
    ['pi_entrada_habilitar', 'pi_forma_calculo', 'pi_qtd_saldo', 'pi_mes_inicio_ui', 'pi_entrada_num_parcelas', 'pi_dia_vencimento'].forEach(function (id) {
        var node = el(id);
        if (!node) return;
        node.addEventListener('input', atualizar);
        node.addEventListener('change', atualizar);
    });
    if (el('pi_entrada_nome')) el('pi_entrada_nome').addEventListener('input', atualizar);
    document.addEventListener('change', function (ev) {
        var t = ev.target;
        if (!t || !t.getAttribute) return;
        var idx = t.getAttribute('data-entrada-mes-idx');
        if (idx == null) return;
        idx = parseInt(idx, 10);
        var mes = parseInt(t.value, 10) || 1;
        entradaMesesEstado[idx] = mes;
        for (var i = 1; i < entradaMesesEstado.length; i++) {
            if (i === idx) continue;
            if (entradaMesesEstado[i] === mes) {
                for (var c = 1; c <= 12; c++) {
                    if (entradaMesesEstado.indexOf(c) < 0) {
                        entradaMesesEstado[i] = c;
                        break;
                    }
                }
            }
        }
        atualizar();
    });
    if (inputValor) {
        inputValor.addEventListener('input', function () {
            this.value = maskBRL(this.value);
            atualizar();
        });
    }
    if (inputEntrada) {
        inputEntrada.addEventListener('input', function () {
            this.value = maskBRL(this.value);
            atualizar();
        });
    }
    if (el('pi_conferir')) {
        el('pi_conferir').addEventListener('click', function () {
            var lista = el('pi-conferir-lista');
            lista.classList.toggle('hidden');
            if (!lista.classList.contains('hidden')) preencherConferir(ler());
        });
    }
    form.addEventListener('submit', function (e) {
        if (form.dataset.mode === 'edit' && !el('pi_id').value) {
            e.preventDefault();
            return;
        }
        atualizar();
        [inputValor, inputEntrada].forEach(function (node) {
            if (node && node.value) node.value = node.value.replace(/\./g, '').replace(',', '.');
        });
    });

    function prepararNovo() {
        form.reset();
        el('pi_id').value = '';
        el('pi_entrada_nome').value = 'Parcela inicial';
        el('pi_entrada_habilitar').checked = true;
        el('pi_qtd_saldo').value = '12';
        el('pi_entrada_num_parcelas').value = '3';
        el('pi_forma_calculo').value = 'equivalente';
        el('pi_mes_inicio_ui').value = '1';
        el('pi_ano_cobranca').value = 'ano_anterior';
        el('pi_permite_desconto').checked = true;
        el('pi_desconto_anuidade').checked = true;
        el('pi_categoria').value = 'mensalidade';
        if (inputEntrada) inputEntrada.value = '';
        entradaMesesEstado = [0, 11, 12];
        var lista = el('pi-conferir-lista');
        if (lista) lista.classList.add('hidden');
        syncFext();
        atualizar();
    }
    function aplicarItem(item) {
        el('pi_id').value = item.id;
        el('pi_descricao').value = item.descricao || '';
        el('pi_categoria').value = 'mensalidade';
        el('pi_valor_base').value = formatValorFromNumber(item.valor_base);
        el('pi_dia_vencimento').value = item.dia_vencimento || '';
        el('pi_unidade_id').value = item.unidade_id || '';
        el('pi_fext').checked = !!parseInt(item.fornecedor_externo, 10);
        el('pi_nome_instituicao').value = item.nome_instituicao || '';
        el('pi_entrada_nome').value = 'Parcela inicial';
        var np = Math.max(1, parseInt(item.num_parcelas, 10) || 1);
        var nEnt = parseInt(item.entrada_num_parcelas, 10) || 0;
        var mesesGuardados = item.entrada_meses;
        if (typeof mesesGuardados === 'string' && mesesGuardados.trim() !== '') {
            try { mesesGuardados = JSON.parse(mesesGuardados); } catch (errMes) { mesesGuardados = []; }
        }
        if (Array.isArray(mesesGuardados) && mesesGuardados.length > nEnt) {
            nEnt = mesesGuardados.length;
        }
        var entradaVal = (item.valor_entrada != null && Number(item.valor_entrada) > 0) ? Number(item.valor_entrada) : 0;
        var tem = entradaVal > 0 || nEnt > 0 || np > 12;
        el('pi_entrada_habilitar').checked = tem;
        el('pi_mes_inicio_ui').value = String(item.mes_inicio || 1);
        el('pi_ano_cobranca').value = item.ano_cobranca || 'ano_letivo';
        var saldo = tem ? (np > 12 ? np - 1 : Math.min(12, np)) : Math.min(12, np);
        if (saldo < 1) saldo = 12;
        if (saldo > 12) saldo = 12;
        el('pi_qtd_saldo').value = String(saldo);
        var anual = Number(item.valor_base) || 0;
        var previsto = saldo > 0 ? Math.round((anual / (saldo + 1)) * 100) / 100 : 0;
        var forma = (!tem || entradaVal <= 0 || Math.abs(entradaVal - previsto) < 0.05) ? 'equivalente' : 'informado';
        el('pi_forma_calculo').value = forma;
        garantirOpcaoParcelas(nEnt > 0 ? nEnt : (tem ? 1 : 3));
        if (forma === 'informado' && entradaVal > 0) inputEntrada.value = formatValorFromNumber(entradaVal);
        var mesesRaw = item.entrada_meses;
        if (typeof mesesRaw === 'string' && mesesRaw.trim() !== '') {
            try { mesesRaw = JSON.parse(mesesRaw); } catch (err) { mesesRaw = []; }
        }
        entradaMesesEstado = [];
        if (Array.isArray(mesesRaw)) {
            mesesRaw.forEach(function (m) {
                var v = parseInt(m, 10);
                if (v === 0 || (v >= 1 && v <= 12)) entradaMesesEstado.push(v);
            });
        }
        if (tem && !entradaMesesEstado.length) entradaMesesEstado = [0, 11, 12];
        var permite = item.permite_desconto;
        el('pi_permite_desconto').checked = (permite === undefined || permite === null)
            ? true
            : !!(parseInt(permite, 10) || permite === true || permite === '1');
        syncFext();
        atualizar();
    }

    function showPlanItemDrawer() {
        el('planItemDrawerBackdrop').classList.remove('hidden');
        var drawer = el('planItemDrawer');
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }
    window.closePlanItemDrawer = function () {
        el('planItemDrawerBackdrop').classList.add('hidden');
        var drawer = el('planItemDrawer');
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };
    window.openPlanItemDrawer = function (id) {
        prepararNovo();
        form.action = URL_BASE + '/admin/finance/plans/' + PLAN_ID + '/items';
        form.dataset.mode = 'create';
        if (!id) {
            el('planItemDrawerTitle').textContent = 'Novo item';
            submitLabel.textContent = 'Adicionar item';
            setSubmitEnabled(true);
            showPlanItemDrawer();
            return;
        }
        form.dataset.mode = 'edit';
        el('planItemDrawerTitle').textContent = 'Editar item';
        submitLabel.textContent = 'Carregando...';
        setSubmitEnabled(false);
        form.action = URL_BASE + '/admin/finance/plans/' + PLAN_ID + '/items/' + id + '/update';
        showPlanItemDrawer();
        fetch(URL_BASE + '/admin/finance/plans/' + PLAN_ID + '/items/' + id + '/dados', {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data || !data.success || !data.item) {
                alert((data && data.error) ? data.error : 'Não foi possível carregar o item.');
                closePlanItemDrawer();
                return;
            }
            aplicarItem(data.item);
            submitLabel.textContent = 'Salvar alterações';
            setSubmitEnabled(true);
        }).catch(function () {
            alert('Erro de conexão ao carregar o item.');
            closePlanItemDrawer();
        });
    };
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closePlanItemDrawer();
    });
    atualizar();
})();
</script>

