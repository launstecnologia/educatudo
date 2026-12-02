<?php
/** @var array $plans @var array $anos_letivos @var array $ciclos @var int $ano_letivo_id @var string $csrf_token */

$page_header_title = 'Planos educacionais';
$page_header_subtitle = 'A anuidade de cada ano letivo fica no próprio plano.';
$page_header_icon = 'fa-solid fa-layer-group';
ob_start();
?>
<button type="button" data-csp-click="openFilterDrawer"
        class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-filter mr-2 text-gray-500"></i>
    Filtros
    <?php if ($ano_letivo_id > 0): ?>
    <span class="ml-2 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-primary text-white text-xs font-semibold">1</span>
    <?php endif; ?>
</button>
<button type="button" data-csp-click="openCloneDrawer"
        class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-copy mr-2 text-gray-500"></i>
    Clonar
</button>
<button type="button" data-csp-click="openPlanDrawer"
        class="btn-primary-custom inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
    <i class="fa-solid fa-plus mr-2"></i>
    Novo Plano
</button>
<?php
$page_header_actions = ob_get_clean();
include \App\Core\ViewPaths::adminPartial('page_header_list.php');

$flash_status = '';
$flash_message = '';
if (!empty($status_message)) {
    $flash_status = (($status_type ?? '') === 'error') ? 'error' : 'success';
    $flash_message = (string) $status_message;
}
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Plano</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ano letivo</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php if (empty($plans)): ?>
                <tr>
                    <td colspan="5" class="px-6 py-12 text-center text-gray-500">
                        <i class="fa-solid fa-layer-group text-4xl text-gray-300 mb-4"></i>
                        <p>Nenhum plano cadastrado</p>
                        <button type="button" data-csp-click="openPlanDrawer"
                                class="btn-primary-custom mt-4 inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
                            <i class="fa-solid fa-plus mr-2"></i> Criar primeiro plano
                        </button>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($plans as $plan): ?>
                <?php
                    $ativo = !empty($plan['ativo']);
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 whitespace-nowrap">
                        <button type="button" data-csp-click="openPlanDrawer" data-csp-arg="<?= (int) $plan['id'] ?>"
                                class="text-sm font-medium text-gray-900 hover:text-green-700 text-left">
                            <?= htmlspecialchars($plan['nome'] ?? '') ?>
                        </button>
                        <?php if (!empty($plan['ciclo_nome'])): ?>
                        <div class="text-xs text-gray-500 mt-0.5"><?= htmlspecialchars($plan['ciclo_nome']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                        <?= htmlspecialchars($plan['ano_letivo_nome'] ?? '—') ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-medium text-gray-900">
                        R$ <?= number_format((float) ($plan['total_plan'] ?? 0), 2, ',', '.') ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $ativo ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' ?>">
                            <?= $ativo ? 'Ativo' : 'Inativo' ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-right">
                        <?php ob_start(); ?>
                        <button type="button" data-csp-click="openPlanDrawer" data-csp-arg="<?= (int) $plan['id'] ?>"
                                class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-pen text-gray-400 w-4 text-center"></i> Editar
                        </button>
                        <form method="POST" action="<?= URL ?>/admin/finance/plans/<?= (int) $plan['id'] ?>/toggle">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i class="fa-solid <?= $ativo ? 'fa-toggle-off' : 'fa-toggle-on' ?> text-gray-400 w-4 text-center"></i>
                                <?= $ativo ? 'Desativar' : 'Ativar' ?>
                            </button>
                        </form>
                        <?php
                        $row_actions_dropdown_items = ob_get_clean();
                        $row_actions_dropdown_id = 'row-actions-plan-' . (int) $plan['id'];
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

<!-- Clonar planos -->
<div id="cloneDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeCloneDrawer"></div>
<aside id="cloneDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
        <h3 class="text-lg font-semibold text-gray-900">Clonar planos</h3>
        <button type="button" data-csp-click="closeCloneDrawer" class="text-gray-400 hover:text-gray-600 p-1">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <form method="POST" action="<?= URL ?>/admin/finance/plans/clonar" class="flex flex-col flex-1 overflow-hidden">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-5">
            <p class="text-sm text-gray-500">
                Não edite o plano do ano atual. Clone com o reajuste e use o mapa da campanha de rematrícula.
            </p>
            <div>
                <label for="clone_ano_origem_id" class="block text-sm font-medium text-gray-700 mb-1">
                    Ano origem <span class="text-red-500">*</span>
                </label>
                <select id="clone_ano_origem_id" name="ano_origem_id" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    <option value="">Selecione</option>
                    <?php foreach ($anos_letivos as $al): ?>
                    <option value="<?= (int)$al['id'] ?>" <?= $ano_letivo_id == $al['id'] ? 'selected' : '' ?>><?= htmlspecialchars($al['ano']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="clone_ano_destino_id" class="block text-sm font-medium text-gray-700 mb-1">
                    Ano destino <span class="text-red-500">*</span>
                </label>
                <select id="clone_ano_destino_id" name="ano_destino_id" required
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    <option value="">Selecione</option>
                    <?php foreach ($anos_letivos as $al): ?>
                    <option value="<?= (int)$al['id'] ?>"><?= htmlspecialchars($al['ano']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="clone_reajuste_pct" class="block text-sm font-medium text-gray-700 mb-1">Reajuste (%)</label>
                <input type="number" step="0.01" id="clone_reajuste_pct" name="reajuste_pct" value="0"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
            <button type="button" data-csp-click="closeCloneDrawer"
                    class="px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                Cancelar
            </button>
            <button type="submit" class="btn-primary-custom px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90">
                Clonar planos
            </button>
        </div>
    </form>
</aside>

<!-- Filtro -->
<div id="filterDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeFilterDrawer"></div>
<aside id="filterDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
        <h3 class="text-lg font-semibold text-gray-900">Filtrar planos</h3>
        <button type="button" data-csp-click="closeFilterDrawer" class="text-gray-400 hover:text-gray-600 p-1">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <form method="GET" action="<?= URL ?>/admin/finance/plans" class="flex flex-col flex-1 overflow-hidden">
        <div class="flex-1 overflow-y-auto px-6 py-5 space-y-5">
            <div>
                <label for="filtro_ano_letivo_id" class="block text-sm font-medium text-gray-700 mb-1">Ano letivo</label>
                <select id="filtro_ano_letivo_id" name="ano_letivo_id"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    <option value="">Todos os anos</option>
                    <?php foreach ($anos_letivos as $al): ?>
                    <option value="<?= (int)$al['id'] ?>" <?= $ano_letivo_id == $al['id'] ? 'selected' : '' ?>><?= htmlspecialchars($al['ano']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex items-center justify-between gap-3">
            <a href="<?= URL ?>/admin/finance/plans" class="px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">Limpar</a>
            <button type="submit" class="btn-primary-custom px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90">Aplicar filtros</button>
        </div>
    </form>
</aside>

<!-- Criar / editar plano -->
<div id="planDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closePlanDrawer"></div>
<aside id="planDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-4xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <h2 id="planDrawerTitle" class="text-xl font-bold text-gray-900">Novo Plano</h2>
        <button type="button" data-csp-click="closePlanDrawer" class="text-gray-400 hover:text-gray-600 p-1">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>

    <form id="plan-form" class="flex flex-col flex-1 overflow-hidden" data-mode="create">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <input type="hidden" id="plan_id" value="">
        <input type="hidden" id="pi_id" value="">

        <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-8">
            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Identificação</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div class="sm:col-span-2">
                        <label for="plan_nome" class="block text-sm font-medium text-gray-700 mb-1">
                            Nome do plano <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="plan_nome" name="nome" required placeholder="Ex: Plano Ensino Médio 2026"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="plan_ano_letivo_id" class="block text-sm font-medium text-gray-700 mb-1">
                            Ano letivo <span class="text-red-500">*</span>
                        </label>
                        <select id="plan_ano_letivo_id" name="ano_letivo_id" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione...</option>
                            <?php foreach ($anos_letivos as $al): ?>
                            <option value="<?= (int)$al['id'] ?>"><?= htmlspecialchars((string)$al['ano']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="plan_curso_id" class="block text-sm font-medium text-gray-700 mb-1">Ciclo (opcional)</label>
                        <select id="plan_curso_id" name="curso_id"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Todos / não vinculado</option>
                            <?php foreach (($ciclos ?? []) as $ciclo): ?>
                            <option value="<?= (int)$ciclo['id'] ?>"><?= htmlspecialchars((string)$ciclo['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </section>
            <?php include __DIR__ . '/_cobranca_campos.php'; ?>
        </div>

        <div class="px-6 sm:px-8 py-5 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
            <button type="button" data-csp-click="closePlanDrawer"
                    class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                Cancelar
            </button>
            <button type="submit"
                    class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                <span id="plan-form-submit-label">Criar Plano</span>
            </button>
        </div>
    </form>
</aside>

<?php include __DIR__ . '/_cobranca_script.php'; ?>
<script>
(function () {
    var URL_BASE = <?= json_encode(rtrim(URL, '/'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    function showPlanDrawer() {
        document.getElementById('planDrawerBackdrop').classList.remove('hidden');
        var drawer = document.getElementById('planDrawer');
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }
    function closePlanDrawer() {
        document.getElementById('planDrawerBackdrop').classList.add('hidden');
        var drawer = document.getElementById('planDrawer');
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }
    function openPlanDrawer(id) {
        var form = document.getElementById('plan-form');
        form.reset();
        document.getElementById('plan_id').value = '';

        if (!id) {
            form.dataset.mode = 'create';
            document.getElementById('planDrawerTitle').textContent = 'Novo Plano';
            document.getElementById('plan-form-submit-label').textContent = 'Criar Plano';
            if (window.prepararCobrancaPlano) window.prepararCobrancaPlano();
            showPlanDrawer();
            return;
        }

        form.dataset.mode = 'edit';
        document.getElementById('planDrawerTitle').textContent = 'Editar Plano';
        document.getElementById('plan-form-submit-label').textContent = 'Salvar Alterações';
        showPlanDrawer();

        fetch(URL_BASE + '/admin/finance/plans/' + id + '/dados')
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success) {
                    alert('Erro: ' + (data.error || 'Não foi possível carregar o plano'));
                    closePlanDrawer();
                    return;
                }
                var item = data.item;
                document.getElementById('plan_id').value = item.id;
                document.getElementById('plan_nome').value = item.nome || '';
                document.getElementById('plan_ano_letivo_id').value = item.ano_letivo_id || '';
                document.getElementById('plan_curso_id').value = item.curso_id || '';
                if (data.cobranca && window.aplicarCobrancaPlano) {
                    window.aplicarCobrancaPlano(data.cobranca);
                } else if (window.prepararCobrancaPlano) {
                    window.prepararCobrancaPlano();
                    var desc = document.getElementById('pi_descricao');
                    if (desc) desc.value = item.nome || '';
                }
            })
            .catch(function () {
                alert('Erro de conexão ao carregar o plano.');
                closePlanDrawer();
            });
    }

    function openFilterDrawer() {
        document.getElementById('filterDrawerBackdrop').classList.remove('hidden');
        var drawer = document.getElementById('filterDrawer');
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }
    function closeFilterDrawer() {
        var drawer = document.getElementById('filterDrawer');
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
        setTimeout(function () {
            document.getElementById('filterDrawerBackdrop').classList.add('hidden');
            document.body.style.overflow = '';
        }, 300);
    }

    function openCloneDrawer() {
        document.getElementById('cloneDrawerBackdrop').classList.remove('hidden');
        var drawer = document.getElementById('cloneDrawer');
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }
    function closeCloneDrawer() {
        var drawer = document.getElementById('cloneDrawer');
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
        setTimeout(function () {
            document.getElementById('cloneDrawerBackdrop').classList.add('hidden');
            document.body.style.overflow = '';
        }, 300);
    }

    window.openPlanDrawer = openPlanDrawer;
    window.closePlanDrawer = closePlanDrawer;
    window.openFilterDrawer = openFilterDrawer;
    window.closeFilterDrawer = closeFilterDrawer;
    window.openCloneDrawer = openCloneDrawer;
    window.closeCloneDrawer = closeCloneDrawer;

    document.getElementById('plan-form').addEventListener('submit', function (e) {
        e.preventDefault();
        var mode = this.dataset.mode;
        var id = document.getElementById('plan_id').value;
        var submitBtn = this.querySelector('button[type="submit"]');
        var submitLabel = document.getElementById('plan-form-submit-label');
        var originalText = submitLabel.textContent;
        if (window.normalizarCobrancaParaEnvio) window.normalizarCobrancaParaEnvio();
        submitBtn.disabled = true;
        submitLabel.textContent = 'Salvando...';

        var url = mode === 'create'
            ? (URL_BASE + '/admin/finance/plans')
            : (URL_BASE + '/admin/finance/plans/' + id + '/update');

        fetch(url, {
            method: 'POST',
            body: new FormData(this),
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success) {
                    window.location.href = data.redirect || (URL_BASE + '/admin/finance/plans');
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
        if (e.key === 'Escape') {
            closePlanDrawer();
            closeFilterDrawer();
            closeCloneDrawer();
        }
    });

    <?php if (!empty($editar_id)): ?>
    openPlanDrawer(<?= (int) $editar_id ?>);
    <?php elseif (!empty($abrir_novo)): ?>
    openPlanDrawer();
    <?php endif; ?>
})();
</script>
