<?php
$title = $title ?? 'Grade Horária - EducaTudo';
$user = $user ?? null;
$current_page = $current_page ?? 'grade_horaria';
$itens = $itens ?? [];
$dias_semana = $dias_semana ?? [];
$turmas = $turmas ?? [];
$turmas_filtro = $turmas_filtro ?? $turmas;
$professores = $professores ?? [];
$materias = $materias ?? [];
$tipos_ensino = $tipos_ensino ?? [];
$series = $series ?? [];
$filtros = $filtros ?? [];
$csrf_token = $csrf_token ?? '';
$success_message = $_SESSION['success_message'] ?? null;
$error_message = $_SESSION['error_message'] ?? null;
unset($_SESSION['success_message'], $_SESSION['error_message']);
?>

<div class="grade-no-print">
<?php
$filtrosGrade = is_array($filtros ?? null) ? $filtros : [];
$filtrosGradeAtivos = 0;
foreach (['tipo_ensino', 'serie', 'periodo'] as $chaveFiltroGrade) {
    if (($filtrosGrade[$chaveFiltroGrade] ?? '') !== '') {
        $filtrosGradeAtivos++;
    }
}
foreach (['professor_id', 'materia_id'] as $chaveFiltroGrade) {
    if ((int) ($filtrosGrade[$chaveFiltroGrade] ?? 0) > 0) {
        $filtrosGradeAtivos++;
    }
}
ob_start();
?>
<button type="button" data-csp-click="openFilterDrawer"
        class="relative inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-filter mr-2 text-gray-500"></i>
    Filtros
    <?php if ($filtrosGradeAtivos > 0): ?>
    <span class="ml-2 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= $filtrosGradeAtivos ?></span>
    <?php endif; ?>
</button>
<div class="inline-flex" data-dropdown>
    <button type="button" data-dropdown-toggle
            class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
        <i class="fa-solid fa-file-import mr-2 text-gray-500"></i>
        Importar
        <i class="fa-solid fa-chevron-down ml-2 text-xs text-gray-400"></i>
    </button>
    <div data-dropdown-menu class="hidden fixed z-50 w-48 rounded-lg bg-white shadow-lg ring-1 ring-black/5 overflow-hidden">
        <div class="py-1">
            <button type="button" onclick="abrirImportacaoImagem(); this.closest('[data-dropdown-menu]').classList.add('hidden');"
                    class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                <i class="fa-regular fa-image text-gray-400 w-4 text-center"></i> Por imagem
            </button>
            <button type="button" onclick="abrirImportacaoExcel(); this.closest('[data-dropdown-menu]').classList.add('hidden');"
                    class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                <i class="fa-solid fa-file-excel text-gray-400 w-4 text-center"></i> Por Excel
            </button>
        </div>
    </div>
</div>
<?php if (($user['perfil_admin'] ?? '') === 'dev'): ?>
<?php
$ui_btn_variant = 'complementar';
$ui_btn_label = 'Log';
$ui_btn_icon = 'fa-solid fa-clock-rotate-left';
$ui_btn_onclick = 'abrirTrilhaGrade()';
include \App\Core\ViewPaths::adminPartial('ui/btn.php');
?>
<?php endif; ?>
<button type="button" data-csp-click="openAulaDrawer"
        class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
    <i class="fa-solid fa-plus mr-2"></i>
    Nova aula
</button>
<?php
$page_header_actions = ob_get_clean();
$page_header_title = 'Grade Horária de Aulas';
$page_header_subtitle = 'Organize as aulas da escola em uma visão semanal.';
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('/admin/grade-horaria', 'Grade Horária');
?>
<div class="mb-6">
    <?php include __DIR__ . '/../../../../../Views/layouts/components/trilha.php'; ?>
    <div class="mt-4 flex justify-between items-center gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary text-white">
                <i class="fa-regular fa-calendar-days text-lg" aria-hidden="true"></i>
            </span>
            <div class="min-w-0">
                <h2 class="text-xl font-bold text-gray-900"><?= htmlspecialchars($page_header_title) ?></h2>
                <p class="text-sm text-gray-500 mt-0.5"><?= htmlspecialchars($page_header_subtitle) ?></p>
            </div>
        </div>
        <?php if ($page_header_actions !== ''): ?>
        <div class="flex items-center justify-end gap-3 flex-shrink-0 ml-auto">
            <?= $page_header_actions ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($success_message): ?>
    <div class="mb-6 p-4 rounded-lg bg-green-100 text-green-800 border border-green-200"><?= htmlspecialchars($success_message) ?></div>
<?php endif; ?>
<?php if ($error_message): ?>
    <div class="mb-6 p-4 rounded-lg bg-red-100 text-red-800 border border-red-200"><?= htmlspecialchars($error_message) ?></div>
<?php endif; ?>
</div>

<?php include __DIR__ . '/_conteudo.php'; ?>

<!-- Criar/Editar aula em drawer lateral -->
<div id="aulaDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeAulaDrawer"></div>
<aside id="aulaDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-3xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <h2 id="aulaDrawerTitle" class="text-xl font-bold text-gray-900">Nova Aula</h2>
        <button type="button" data-csp-click="closeAulaDrawer" class="text-gray-400 hover:text-gray-600 p-1">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>

    <form id="aula-form" class="flex flex-col flex-1 overflow-hidden" data-mode="create">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <input type="hidden" id="aula_id" value="">

        <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-8">
            <div id="aula-form-erro" class="hidden text-sm rounded-lg p-3 bg-red-100 text-red-800"></div>

            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Dados da Aula</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <label for="aula_dia_semana" class="block text-sm font-medium text-gray-700 mb-1">Dia da Semana *</label>
                        <select id="aula_dia_semana" name="dia_semana" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione</option>
                            <?php foreach ($dias_semana as $num => $nome): ?>
                                <option value="<?= (int) $num ?>"><?= htmlspecialchars($nome) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="aula_periodo" class="block text-sm font-medium text-gray-700 mb-1">Período *</label>
                        <select id="aula_periodo" name="periodo" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="manha">Manhã</option>
                            <option value="tarde">Tarde</option>
                        </select>
                    </div>
                    <div>
                        <label for="aula_horario_de" class="block text-sm font-medium text-gray-700 mb-1">Horário de *</label>
                        <input type="time" id="aula_horario_de" name="horario_de" required value="07:00"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="aula_horario_ate" class="block text-sm font-medium text-gray-700 mb-1">Horário até *</label>
                        <input type="time" id="aula_horario_ate" name="horario_ate" required value="07:50"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="aula_turma_id" class="block text-sm font-medium text-gray-700 mb-1">Turma *</label>
                        <select id="aula_turma_id" name="turma_id" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione a turma</option>
                            <?php foreach ($turmas as $t): ?>
                                <option value="<?= (int) $t['id'] ?>" <?= (int) ($filtros['turma_id'] ?? 0) === (int) $t['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) ($t['nome'] ?? '')) ?><?= !empty($t['ano_letivo']) ? ' · ' . htmlspecialchars((string) $t['ano_letivo']) : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="aula_professor_id" class="block text-sm font-medium text-gray-700 mb-1">Professor *</label>
                        <select id="aula_professor_id" name="professor_id" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione o professor</option>
                            <?php foreach ($professores as $p): ?>
                                <option value="<?= (int) $p['id'] ?>"><?= htmlspecialchars($p['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="aula_materia_id" class="block text-sm font-medium text-gray-700 mb-1">Matéria *</label>
                        <select id="aula_materia_id" name="materia_id" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Selecione a matéria</option>
                            <?php foreach ($materias as $m): ?>
                                <option value="<?= (int) $m['id'] ?>"><?= htmlspecialchars($m['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </section>
        </div>

        <div class="px-6 sm:px-8 py-5 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
            <button type="button" data-csp-click="closeAulaDrawer"
                    class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                Cancelar
            </button>
            <button type="submit"
                    class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                <span id="aula-form-submit-label">Salvar</span>
            </button>
        </div>
    </form>
</aside>

<!-- Modal: Importar por imagem (IA) - passo 1: upload / passo 2: preview e salvar -->
<div id="modal-imagem-ia" class="hidden fixed inset-0 z-50 overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen px-4 py-6">
        <div class="fixed inset-0 bg-black/50" data-csp-click="fecharModalImportacao"></div>
        <div id="modal-imagem-ia-box" class="relative bg-white rounded-xl shadow-xl w-full max-w-6xl max-h-[95vh] flex flex-col">
            <!-- Overlay de loading (spinner) -->
            <div id="loading-ia-overlay" class="hidden absolute inset-0 z-10 flex flex-col items-center justify-center bg-white/90 rounded-xl">
                <style>.loading-spinner-ia{animation:loading-spin-ia .8s linear infinite;}@keyframes loading-spin-ia{to{transform:rotate(360deg);}}</style>
                <div class="loading-spinner-ia w-12 h-12 border-4 border-indigo-200 border-t-indigo-600 rounded-full"></div>
                <p id="loading-ia-text" class="mt-3 text-sm font-medium text-gray-700">Processando...</p>
            </div>
            <!-- Passo 1: Upload -->
            <div id="painel-upload-ia" class="p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-2">Importar grade por imagem (IA)</h3>
                <p class="text-sm text-gray-600 mb-4">Envie, arraste ou cole um print da grade horária. A IA extrairá os dados em segundo plano e você poderá conferir antes de salvar.</p>
                <form id="form-imagem-ia" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <div>
                        <label for="turma-imagem-ia" class="block text-sm font-medium text-gray-700 mb-1">Turma desta grade *</label>
                        <select id="turma-imagem-ia" name="turma_id" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <option value="">Selecione a turma de destino</option>
                            <?php foreach ($turmas as $t): ?>
                                <option value="<?= (int) $t['id'] ?>"><?= htmlspecialchars((string) ($t['nome'] ?? '')) ?><?= !empty($t['ano_letivo']) ? ' · ' . htmlspecialchars((string) $t['ano_letivo']) : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">As aulas entram nesta turma. A matéria precisa existir na matriz dela.</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Imagem (JPG, PNG, WEBP)</label>
                        <div id="dropzone-grade-ia" tabindex="0"
                             class="rounded-xl border-2 border-dashed border-blue-300 bg-blue-50/40 px-4 py-6 text-center transition-colors focus:outline-none focus:ring-2 focus:ring-blue-300">
                            <input id="input-imagem-ia" type="file" name="imagem" accept="image/jpeg,image/png,image/webp" required class="hidden">
                            <div id="estado-vazio-imagem-ia">
                                <svg class="mx-auto h-9 w-9 text-blue-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                    <path d="M17 8 12 3 7 8"></path>
                                    <path d="M12 3v12"></path>
                                </svg>
                                <p class="mt-3 text-sm font-semibold text-gray-900">Clique, arraste ou cole um print aqui</p>
                                <p class="mt-1 text-xs text-gray-500">Use Ctrl/Cmd+V para colar uma imagem copiada.</p>
                            </div>
                            <div id="preview-imagem-ia" class="hidden">
                                <img id="thumb-imagem-ia" src="" alt="Prévia da imagem enviada" class="mx-auto max-h-40 rounded-lg border border-gray-200 bg-white object-contain shadow-sm">
                                <div class="mt-3 flex items-center justify-center gap-3 text-sm">
                                    <span id="nome-imagem-ia" class="font-medium text-gray-700"></span>
                                    <button type="button" onclick="event.stopPropagation(); limparImagemIA()" class="text-red-600 hover:text-red-700">Remover</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div id="resultado-ia" class="hidden text-sm rounded-lg p-3"></div>
                    <div class="flex justify-end gap-2">
                        <button type="button" data-csp-click="fecharModalImportacao"
                                class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">Cancelar</button>
                        <button type="submit" id="btn-processar" class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700">Processar</button>
                    </div>
                </form>
            </div>

            <!-- Passo 2: Preview para conferir e salvar -->
            <div id="painel-preview-ia" class="hidden flex flex-col flex-1 min-h-0 p-6">
                <div class="flex items-start justify-between gap-3 mb-2">
                    <h3 class="text-lg font-semibold text-gray-900">Conferir antes de salvar</h3>
                    <button type="button" data-csp-click="fecharModalImportacao"
                            class="shrink-0 p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-800"
                            aria-label="Fechar">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <p class="text-sm text-gray-600 mb-4">Cada linha pode trocar turma, professor e matéria. A imagem fica ao lado para conferir.</p>
                <div id="divergencia-preview-ia" class="hidden mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"></div>
                <div class="flex flex-1 min-h-0 gap-4 mb-4">
                <img id="conferencia-imagem-ia" alt="Grade enviada" class="hidden w-72 shrink-0 max-h-full object-contain rounded-lg border border-gray-200 bg-gray-50">
                <div class="flex-1 overflow-auto border border-gray-200 rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 sticky top-0">
                            <tr>
                                <th class="px-3 py-2 text-left w-10"></th>
                                <th class="px-3 py-2 text-left font-medium text-gray-700">Dia</th>
                                <th class="px-3 py-2 text-left font-medium text-gray-700">Horário</th>
                                <th class="px-3 py-2 text-left font-medium text-gray-700">Turma</th>
                                <th class="px-3 py-2 text-left font-medium text-gray-700">Professor</th>
                                <th class="px-3 py-2 text-left font-medium text-gray-700">Matéria</th>
                                <th class="px-3 py-2 text-left font-medium text-gray-700">Período</th>
                                <th class="px-3 py-2 text-left font-medium text-gray-700">Status</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-preview-ia" class="divide-y divide-gray-200 bg-white">
                        </tbody>
                    </table>
                </div>
                </div>
                <div id="resumo-preview-ia" class="text-sm text-gray-600 mb-4"></div>
                <div id="resultado-salvar-ia" class="hidden text-sm rounded-lg p-3 mb-4"></div>
                <div class="flex justify-end gap-2 flex-shrink-0">
                    <button type="button" data-csp-click="fecharModalImportacao"
                            class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">Cancelar</button>
                    <button type="button" id="btn-voltar-importacao" data-csp-click="voltarUploadIA"
                            class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">Enviar outra imagem</button>
                    <button type="button" id="btn-salvar-importacao" data-csp-click="salvarImportacaoIA"
                            class="btn-primary-custom px-4 py-2 rounded-lg disabled:opacity-50 disabled:cursor-not-allowed hover:opacity-90">
                        Salvar <span id="contador-salvar-ia">0</span> aula(s)
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="modal-excel-grade" class="hidden fixed inset-0 z-50 overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen px-4 py-6">
        <div class="fixed inset-0 bg-black/50" data-csp-click="fecharImportacaoExcel"></div>
        <div class="relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-2">Importar grade por Excel</h3>
            <p class="text-sm text-gray-600 mb-4">Envie uma planilha .xlsx ou .csv com uma aula por linha. Você confere os dados antes de salvar.</p>
            <p class="text-sm mb-4">
                <a href="<?= URL ?>/admin/grade-horaria/modelo-planilha" class="text-blue-700 hover:text-blue-900 font-medium">Baixar modelo</a>
            </p>
            <form id="form-excel-grade" enctype="multipart/form-data" class="space-y-4">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <div>
                    <label for="input-planilha-grade" class="block text-sm font-medium text-gray-700 mb-1.5">Planilha (.xlsx ou .csv)</label>
                    <input id="input-planilha-grade" type="file" name="planilha" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required
                           class="w-full text-sm text-gray-700">
                </div>
                <div id="resultado-excel-grade" class="hidden text-sm rounded-lg p-3"></div>
                <div class="flex justify-end gap-2">
                    <button type="button" data-csp-click="fecharImportacaoExcel"
                            class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">Cancelar</button>
                    <button type="submit" id="btn-processar-excel" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Conferir planilha</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
var previewItensIA = [];
var diasSemanaIA = {};
var turmasIA = [];
var professoresIA = [];
var materiasIA = [];
var csrfTokenIA = '<?= htmlspecialchars($csrf_token) ?>';
var urlBase = '<?= URL ?>';
var pollingGradeIA = null;
var origemImportacao = 'imagem';
var turmaFiltroAtualGrade = <?= (int) ($filtros['turma_id'] ?? 0) ?>;
var professoresAula = <?= json_encode(array_map(static function ($professor) {
    return [
        'id' => (int) ($professor['id'] ?? 0),
        'nome' => (string) ($professor['nome'] ?? ''),
        'materias' => is_array($professor['materias'] ?? null) ? array_values($professor['materias']) : [],
    ];
}, $professores), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;
var materiasAula = <?= json_encode(array_map(static function ($materia) {
    return [
        'id' => (int) ($materia['id'] ?? 0),
        'nome' => (string) ($materia['nome'] ?? ''),
    ];
}, $materias), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;

// ---- Criar/Editar aula (drawer) ----
function showAulaDrawer() {
    document.getElementById('aulaDrawerBackdrop').classList.remove('hidden');
    var drawer = document.getElementById('aulaDrawer');
    drawer.classList.remove('translate-x-full');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}
function closeAulaDrawer() {
    document.getElementById('aulaDrawerBackdrop').classList.add('hidden');
    var drawer = document.getElementById('aulaDrawer');
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
}

function chaveNomeAula(nome) {
    return String(nome || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR').trim();
}

function professorEnsinaMateriaAula(professor, materia) {
    var lista = Array.isArray(professor.materias) ? professor.materias : [];
    var idAlvo = Number(materia.id);
    var nomeAlvo = chaveNomeAula(materia.nome);
    return lista.some(function (item) {
        if (item && typeof item === 'object') {
            var id = Number(item.id || item.materia_id || 0);
            if (id > 0 && id === idAlvo) {
                return true;
            }
            return chaveNomeAula(item.nome) === nomeAlvo;
        }
        if (typeof item === 'number' || /^\d+$/.test(String(item))) {
            return Number(item) === idAlvo;
        }
        return chaveNomeAula(item) === nomeAlvo;
    });
}

function acharPorId(lista, id) {
    var alvo = String(id || '');
    if (alvo === '') {
        return null;
    }
    for (var i = 0; i < lista.length; i++) {
        if (String(lista[i].id) === alvo) {
            return lista[i];
        }
    }
    return null;
}

function preencherSelectAula(select, lista, placeholder, valorAtual, manterForaDaLista) {
    var atual = valorAtual === null || valorAtual === undefined ? '' : String(valorAtual);
    var catalogo = select.id === 'aula_professor_id' ? professoresAula : materiasAula;
    select.innerHTML = '';
    var vazio = document.createElement('option');
    vazio.value = '';
    vazio.textContent = placeholder;
    select.appendChild(vazio);
    var achou = false;
    lista.forEach(function (item) {
        var option = document.createElement('option');
        option.value = String(item.id);
        option.textContent = item.nome || '';
        if (atual !== '' && option.value === atual) {
            option.selected = true;
            achou = true;
        }
        select.appendChild(option);
    });
    if (atual !== '' && !achou && manterForaDaLista) {
        var extra = acharPorId(catalogo, atual);
        if (extra) {
            var optionExtra = document.createElement('option');
            optionExtra.value = String(extra.id);
            optionExtra.textContent = extra.nome || '';
            optionExtra.selected = true;
            select.appendChild(optionExtra);
        }
    }
}

function aplicarFiltroAula(origem) {
    var profSel = document.getElementById('aula_professor_id');
    var matSel = document.getElementById('aula_materia_id');
    var professorId = origem === 'reset' ? '' : profSel.value;
    var materiaId = origem === 'reset' ? '' : matSel.value;
    var professor = acharPorId(professoresAula, professorId);
    var materia = acharPorId(materiasAula, materiaId);

    if (origem !== 'carregar' && professor && materia && !professorEnsinaMateriaAula(professor, materia)) {
        if (origem === 'materia') {
            professor = null;
            professorId = '';
        } else {
            materia = null;
            materiaId = '';
        }
    }

    var listaProf = materia
        ? professoresAula.filter(function (item) { return professorEnsinaMateriaAula(item, materia); })
        : professoresAula.slice();
    var listaMat = professor
        ? materiasAula.filter(function (item) { return professorEnsinaMateriaAula(professor, item); })
        : materiasAula.slice();
    var manter = origem === 'carregar';
    preencherSelectAula(profSel, listaProf, 'Selecione o professor', professorId, manter);
    preencherSelectAula(matSel, listaMat, 'Selecione a matéria', materiaId, manter);
}

function openAulaDrawer(id) {
    var form = document.getElementById('aula-form');
    form.reset();
    aplicarFiltroAula('reset');
    document.getElementById('aula_id').value = '';
    document.getElementById('aula-form-erro').classList.add('hidden');

    if (!id) {
        form.dataset.mode = 'create';
        document.getElementById('aulaDrawerTitle').textContent = 'Nova Aula';
        document.getElementById('aula-form-submit-label').textContent = 'Salvar';
        showAulaDrawer();
        return;
    }

    form.dataset.mode = 'edit';
    document.getElementById('aulaDrawerTitle').textContent = 'Editar Aula';
    document.getElementById('aula-form-submit-label').textContent = 'Salvar Alterações';
    showAulaDrawer();

    fetch(urlBase + '/admin/grade-horaria/' + id + '/dados')
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (!data.success) {
                alert('Erro: ' + (data.error || 'Não foi possível carregar a aula.'));
                closeAulaDrawer();
                return;
            }
            var item = data.item;
            document.getElementById('aula_id').value = item.id;
            document.getElementById('aula_dia_semana').value = item.dia_semana;
            document.getElementById('aula_periodo').value = item.periodo;
            document.getElementById('aula_horario_de').value = item.horario_de;
            document.getElementById('aula_horario_ate').value = item.horario_ate;
            document.getElementById('aula_turma_id').value = item.turma_id;
            document.getElementById('aula_professor_id').value = item.professor_id;
            document.getElementById('aula_materia_id').value = item.materia_id;
            aplicarFiltroAula('carregar');
        })
        .catch(function() {
            alert('Erro de conexão.');
            closeAulaDrawer();
        });
}

document.getElementById('aula_materia_id').addEventListener('change', function () {
    aplicarFiltroAula('materia');
});
document.getElementById('aula_professor_id').addEventListener('change', function () {
    aplicarFiltroAula('professor');
});

document.getElementById('aula-form').addEventListener('submit', function(e) {
    e.preventDefault();
    var mode = this.dataset.mode;
    var id = document.getElementById('aula_id').value;
    var url = mode === 'create' ? (urlBase + '/admin/grade-horaria') : (urlBase + '/admin/grade-horaria/' + id);
    var erroEl = document.getElementById('aula-form-erro');
    erroEl.classList.add('hidden');
    fetch(url, { method: 'POST', body: new FormData(this) })
        .then(function(r) { return r.json(); })
        .then(function(result) {
            if (result.success) {
                window.location.reload();
            } else {
                erroEl.textContent = result.error || 'Erro ao salvar.';
                erroEl.classList.remove('hidden');
            }
        })
        .catch(function() {
            erroEl.textContent = 'Erro de conexão. Tente novamente.';
            erroEl.classList.remove('hidden');
        });
});

document.addEventListener('keydown', function(e) {
    if (e.key !== 'Escape') {
        return;
    }
    var excel = document.getElementById('modal-excel-grade');
    if (excel && !excel.classList.contains('hidden')) {
        fecharImportacaoExcel();
        return;
    }
    var imagem = document.getElementById('modal-imagem-ia');
    if (imagem && !imagem.classList.contains('hidden')) {
        fecharModalImportacao();
        return;
    }
    var filtro = document.getElementById('filterDrawer');
    if (filtro && filtro.getAttribute('aria-hidden') === 'false') {
        closeFilterDrawer();
        return;
    }
    closeAulaDrawer();
});

function fecharModalImportacao() {
    if (pollingGradeIA) {
        clearTimeout(pollingGradeIA);
        pollingGradeIA = null;
    }
    esconderLoadingIA();
    document.getElementById('modal-imagem-ia').classList.add('hidden');
}

function abrirImportacaoImagem() {
    origemImportacao = 'imagem';
    document.getElementById('btn-voltar-importacao').textContent = 'Enviar outra imagem';
    document.getElementById('painel-preview-ia').classList.add('hidden');
    document.getElementById('painel-upload-ia').classList.remove('hidden');
    document.getElementById('modal-imagem-ia').classList.remove('hidden');
    var turmaSelect = document.getElementById('turma-imagem-ia');
    if (turmaSelect && turmaFiltroAtualGrade > 0) {
        turmaSelect.value = String(turmaFiltroAtualGrade);
    }
}
function abrirImportacaoExcel() {
    origemImportacao = 'excel';
    document.getElementById('resultado-excel-grade').classList.add('hidden');
    document.getElementById('modal-excel-grade').classList.remove('hidden');
}
function fecharImportacaoExcel() {
    document.getElementById('modal-excel-grade').classList.add('hidden');
}
function voltarUploadIA() {
    document.getElementById('painel-preview-ia').classList.add('hidden');
    document.getElementById('resultado-salvar-ia').classList.add('hidden');
    if (origemImportacao === 'excel') {
        document.getElementById('modal-imagem-ia').classList.add('hidden');
        document.getElementById('painel-upload-ia').classList.remove('hidden');
        abrirImportacaoExcel();
        return;
    }
    document.getElementById('painel-upload-ia').classList.remove('hidden');
    limparImagemIA();
}

function setArquivoImagemIA(file) {
    if (!file || !file.type || file.type.indexOf('image/') !== 0) {
        return;
    }
    var input = document.getElementById('input-imagem-ia');
    var dt = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
    document.getElementById('estado-vazio-imagem-ia').classList.add('hidden');
    document.getElementById('preview-imagem-ia').classList.remove('hidden');
    document.getElementById('nome-imagem-ia').textContent = file.name || 'imagem-colada.png';
    var reader = new FileReader();
    reader.onload = function(ev) {
        document.getElementById('thumb-imagem-ia').src = ev.target.result;
    };
    reader.readAsDataURL(file);
}

function limparImagemIA() {
    var input = document.getElementById('input-imagem-ia');
    input.value = '';
    document.getElementById('thumb-imagem-ia').src = '';
    document.getElementById('nome-imagem-ia').textContent = '';
    document.getElementById('preview-imagem-ia').classList.add('hidden');
    document.getElementById('estado-vazio-imagem-ia').classList.remove('hidden');
}

var materiasMatrizIA = [];

function optsSelect(lista, valorAtual, soIds) {
    var html = '<option value="">Selecione...</option>';
    var filtro = {};
    (soIds || []).forEach(function (id) { filtro[String(id)] = true; });
    var temFiltro = soIds && soIds.length;
    (lista || []).forEach(function(o) {
        var v = (o.id || o).toString();
        if (temFiltro && !filtro[v] && v !== String(valorAtual || '')) return;
        var rotulo = o.nome || o;
        if (o.ano_letivo) rotulo += ' · ' + o.ano_letivo;
        html += '<option value="' + escapeHtml(v) + '"' + (v === String(valorAtual) ? ' selected' : '') + '>' + escapeHtml(rotulo) + '</option>';
    });
    return html;
}

function renderPreview(itens, dias_semana, turmas, professores, materias, divergencias, materiasMatriz) {
    previewItensIA = itens;
    diasSemanaIA = dias_semana || {};
    turmasIA = turmas || [];
    professoresIA = professores || [];
    materiasIA = materias || [];
    materiasMatrizIA = materiasMatriz || [];
    var imgConf = document.getElementById('conferencia-imagem-ia');
    var thumb = document.getElementById('thumb-imagem-ia');
    if (imgConf) {
        if (thumb && thumb.getAttribute('src')) {
            imgConf.src = thumb.src;
            imgConf.classList.remove('hidden');
        } else {
            imgConf.classList.add('hidden');
        }
    }
    var avisoDiv = document.getElementById('divergencia-preview-ia');
    if (avisoDiv) {
        var listaDiv = divergencias || [];
        if (listaDiv.length) {
            avisoDiv.textContent = 'A matriz desta turma espera outra quantidade: ' + listaDiv.join('; ') + '.';
            avisoDiv.classList.remove('hidden');
        } else {
            avisoDiv.textContent = '';
            avisoDiv.classList.add('hidden');
        }
    }
    var tbody = document.getElementById('tbody-preview-ia');
    tbody.innerHTML = '';
    var podeInserirCount = 0;
    itens.forEach(function(item, idx) {
        var tr = document.createElement('tr');
        tr.className = item.pode_inserir ? 'hover:bg-gray-50' : 'bg-amber-50';
        tr.dataset.idx = idx;
        var check = '';
        if (item.pode_inserir) {
            podeInserirCount++;
            check = '<input type="checkbox" class="cb-preview-ia rounded border-gray-300" data-idx="' + idx + '" checked>';
        } else {
            check = '<input type="checkbox" class="cb-preview-ia cb-manual-ia rounded border-gray-300 hidden" data-idx="' + idx + '">';
        }
        var diaNome = diasSemanaIA[item.dia_semana] || item.dia_semana;
        var celTurma = '<select class="sel-turma-ia w-full text-xs border border-gray-300 rounded px-2 py-1" data-idx="' + idx + '">' + optsSelect(turmasIA, item.turma_id) + '</select>';
        var celProf = '<select class="sel-professor-ia w-full text-xs border border-gray-300 rounded px-2 py-1" data-idx="' + idx + '">' + optsSelect(professoresIA, item.professor_id) + '</select>';
        var celMat = '<select class="sel-materia-ia w-full text-xs border border-gray-300 rounded px-2 py-1" data-idx="' + idx + '">' + optsSelect(materiasIA, item.materia_id, materiasMatrizIA) + '</select>';
        var status = item.pode_inserir
            ? '<span class="text-green-700 font-medium" id="status-manual-' + idx + '">OK</span>'
            : '<span class="text-amber-700 text-xs" id="status-manual-' + idx + '">' + escapeHtml(item.motivo || 'Selecione turma, professor e matéria') + '</span>';
        tr.innerHTML =
            '<td class="px-3 py-2">' + check + '</td>' +
            '<td class="px-3 py-2">' + escapeHtml(diaNome) + '</td>' +
            '<td class="px-3 py-2">' + escapeHtml((item.horario_de || '').substring(0,5)) + ' – ' + escapeHtml((item.horario_ate || '').substring(0,5)) + '</td>' +
            '<td class="px-3 py-2">' + celTurma + '</td>' +
            '<td class="px-3 py-2">' + celProf + '</td>' +
            '<td class="px-3 py-2">' + celMat + '</td>' +
            '<td class="px-3 py-2">' + (item.periodo === 'tarde' ? 'Tarde' : 'Manhã') + '</td>' +
            '<td class="px-3 py-2">' + status + '</td>';
        tbody.appendChild(tr);
    });
    atualizarResumoContador();
}

function onSelectManuaisChange(ev) {
    var el = ev.target;
    if (!el.classList.contains('sel-turma-ia') && !el.classList.contains('sel-professor-ia') && !el.classList.contains('sel-materia-ia')) return;
    var idx = parseInt(el.dataset.idx, 10);
    var item = previewItensIA[idx];
    if (!item) return;
    var turmaEl = document.querySelector('.sel-turma-ia[data-idx="' + idx + '"]');
    var profEl = document.querySelector('.sel-professor-ia[data-idx="' + idx + '"]');
    var matEl = document.querySelector('.sel-materia-ia[data-idx="' + idx + '"]');
    item.turma_id = turmaEl && turmaEl.value ? parseInt(turmaEl.value, 10) : null;
    item.professor_id = profEl && profEl.value ? parseInt(profEl.value, 10) : null;
    item.materia_id = matEl && matEl.value ? parseInt(matEl.value, 10) : null;
    var completo = item.turma_id && item.professor_id && item.materia_id;
    var cb = document.querySelector('.cb-preview-ia[data-idx="' + idx + '"]');
    var statusEl = document.getElementById('status-manual-' + idx);
    if (cb) {
        if (completo) { cb.classList.remove('hidden'); cb.checked = true; if (statusEl) statusEl.innerHTML = '<span class="text-green-700 font-medium">Pronto</span>'; }
        else { cb.classList.add('hidden'); cb.checked = false; if (statusEl) statusEl.textContent = 'Selecione turma, professor e matéria'; }
    }
    atualizarResumoContador();
}

function atualizarResumoContador() {
    var totalCheckadas = 0;
    document.querySelectorAll('.cb-preview-ia:checked').forEach(function(cb) {
        var idx = parseInt(cb.dataset.idx, 10);
        var item = previewItensIA[idx];
        if (item && item.turma_id && item.professor_id && item.materia_id) {
            totalCheckadas++;
        }
    });
    var totalProntas = 0;
    var comChoque = 0;
    var semMatch = 0;
    previewItensIA.forEach(function(item) {
        var motivo = String(item.motivo || '');
        var eChoque = /choque|já tem aula/i.test(motivo);
        if (item.pode_inserir) {
            totalProntas++;
        } else if (eChoque) {
            comChoque++;
        } else if (!(item.turma_id && item.professor_id && item.materia_id)) {
            semMatch++;
        } else {
            comChoque++;
        }
    });
    document.getElementById('contador-salvar-ia').textContent = totalCheckadas;
    document.getElementById('btn-salvar-importacao').disabled = totalCheckadas === 0;
    var partes = [previewItensIA.length + ' aula(s) extraída(s).'];
    partes.push(totalProntas + ' pronta' + (comChoque > 0 ? ' · ' + comChoque + ' com choque' : '') + (semMatch > 0 ? ' · ' + semMatch + ' incompleta(s)' : '') + '.');
    if (semMatch > 0) {
        partes.push('Selecione turma/professor/matéria nos dropdowns quando faltar.');
    }
    document.getElementById('resumo-preview-ia').textContent = partes.join(' ');

    var avisoDiv = document.getElementById('divergencia-preview-ia');
    if (avisoDiv && comChoque > 0) {
        var base = avisoDiv.textContent || '';
        if (!/choque/i.test(base)) {
            var msgChoque = comChoque + ' aula(s) com choque de horário (mesmo professor/turma no mesmo ano letivo). Elas não entram no Salvar até resolver.';
            avisoDiv.textContent = base ? (base + ' ' + msgChoque) : msgChoque;
            avisoDiv.classList.remove('hidden');
        }
    }
}

function escapeHtml(s) {
    if (!s) return '';
    var div = document.createElement('div');
    div.textContent = s;
    return div.innerHTML;
}

function atualizarContadorSalvar() {
    atualizarResumoContador();
}

function salvarImportacaoIA() {
    var selecionados = [];
    document.querySelectorAll('.cb-preview-ia:checked').forEach(function(cb) {
        var idx = parseInt(cb.dataset.idx, 10);
        var item = previewItensIA[idx];
        if (item && item.turma_id && item.professor_id && item.materia_id) {
            selecionados.push({
                dia_semana: item.dia_semana,
                horario_de: item.horario_de,
                horario_ate: item.horario_ate,
                turma_id: item.turma_id,
                professor_id: item.professor_id,
                materia_id: item.materia_id,
                periodo: item.periodo
            });
        }
    });
    if (selecionados.length === 0) return;
    var btn = document.getElementById('btn-salvar-importacao');
    var resultado = document.getElementById('resultado-salvar-ia');
    resultado.classList.add('hidden');
    btn.disabled = true;
    btn.innerHTML = 'Salvando...';
    mostrarLoadingIA('Salvando aulas...');
    fetch(urlBase + '/admin/grade-horaria/salvar-importacao-ia', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ _token: csrfTokenIA, itens: selecionados })
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        resultado.classList.remove('hidden');
        if (data.success) {
            resultado.className = 'text-sm rounded-lg p-3 bg-green-100 text-green-800';
            resultado.textContent = data.message || data.inseridos + ' aula(s) adicionada(s).';
            esconderLoadingIA();
            setTimeout(function() { window.location.reload(); }, 1200);
        } else {
            esconderLoadingIA();
            resultado.className = 'text-sm rounded-lg p-3 bg-red-100 text-red-800';
            resultado.textContent = data.error || 'Erro ao salvar.';
            btn.disabled = false;
            btn.innerHTML = 'Salvar <span id="contador-salvar-ia">' + selecionados.length + '</span> aula(s)';
        }
    })
    .catch(function() {
        esconderLoadingIA();
        resultado.classList.remove('hidden');
        resultado.className = 'text-sm rounded-lg p-3 bg-red-100 text-red-800';
        resultado.textContent = 'Erro de conexão. Tente novamente.';
        btn.disabled = false;
        btn.innerHTML = 'Salvar <span id="contador-salvar-ia">' + selecionados.length + '</span> aula(s)';
    });
}

document.getElementById('painel-preview-ia').addEventListener('change', function(ev) {
    if (ev.target && ev.target.classList.contains('cb-preview-ia')) atualizarContadorSalvar();
    else onSelectManuaisChange(ev);
});
function mostrarLoadingIA(texto) {
    var el = document.getElementById('loading-ia-overlay');
    var txt = document.getElementById('loading-ia-text');
    if (txt) txt.textContent = texto || 'Processando...';
    if (el) el.classList.remove('hidden');
}
function esconderLoadingIA() {
    var el = document.getElementById('loading-ia-overlay');
    if (el) el.classList.add('hidden');
}

function finalizarProcessamentoGradeIA(data, btn, resultado) {
    esconderLoadingIA();
    btn.disabled = false;
    btn.textContent = 'Processar';
    if (data.success && data.itens && data.itens.length > 0) {
        document.getElementById('painel-upload-ia').classList.add('hidden');
        document.getElementById('painel-preview-ia').classList.remove('hidden');
        renderPreview(data.itens, data.dias_semana, data.turmas, data.professores, data.materias, data.divergencias, data.materias_matriz);
    } else if (data.success && (!data.itens || data.itens.length === 0)) {
        resultado.classList.remove('hidden');
        resultado.className = 'text-sm rounded-lg p-3 bg-amber-100 text-amber-800';
        resultado.textContent = 'Nenhuma aula extraída da imagem. Tente outra imagem.';
    } else {
        resultado.classList.remove('hidden');
        resultado.className = 'text-sm rounded-lg p-3 bg-red-100 text-red-800';
        resultado.textContent = data.error || 'Erro ao processar.';
    }
}

function consultarJobGradeIA(jobId, btn, resultado, tentativa) {
    tentativa = tentativa || 1;
    mostrarLoadingIA(tentativa < 4 ? 'A Tudinha está lendo sua grade…' : 'Estruturando grade e conferindo cadastros...');
    fetch(urlBase + '/admin/ai-job/' + jobId + '/status')
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.status === 'done') {
                finalizarProcessamentoGradeIA(data.result || {}, btn, resultado);
                return;
            }
            if (data.status === 'failed' || data.status === 'error' || data.status === 'not_found') {
                finalizarProcessamentoGradeIA({ success: false, error: data.error || 'Falha ao processar imagem.' }, btn, resultado);
                return;
            }
            pollingGradeIA = setTimeout(function() {
                consultarJobGradeIA(jobId, btn, resultado, tentativa + 1);
            }, 2000);
        })
        .catch(function() {
            pollingGradeIA = setTimeout(function() {
                consultarJobGradeIA(jobId, btn, resultado, tentativa + 1);
            }, 2500);
        });
}

var dropzoneGradeIA = document.getElementById('dropzone-grade-ia');
var inputImagemIA = document.getElementById('input-imagem-ia');
dropzoneGradeIA.addEventListener('click', function() { inputImagemIA.click(); });
dropzoneGradeIA.addEventListener('dragover', function(ev) {
    ev.preventDefault();
    dropzoneGradeIA.classList.add('border-blue-500', 'bg-blue-50');
});
dropzoneGradeIA.addEventListener('dragleave', function() {
    dropzoneGradeIA.classList.remove('border-blue-500', 'bg-blue-50');
});
dropzoneGradeIA.addEventListener('drop', function(ev) {
    ev.preventDefault();
    dropzoneGradeIA.classList.remove('border-blue-500', 'bg-blue-50');
    if (ev.dataTransfer.files && ev.dataTransfer.files[0]) {
        setArquivoImagemIA(ev.dataTransfer.files[0]);
    }
});
inputImagemIA.addEventListener('change', function() {
    if (inputImagemIA.files && inputImagemIA.files[0]) {
        setArquivoImagemIA(inputImagemIA.files[0]);
    }
});
document.addEventListener('paste', function(ev) {
    if (document.getElementById('modal-imagem-ia').classList.contains('hidden')) {
        return;
    }
    var items = ev.clipboardData && ev.clipboardData.items ? Array.from(ev.clipboardData.items) : [];
    for (var i = 0; i < items.length; i++) {
        if (items[i].type.indexOf('image/') === 0) {
            var file = items[i].getAsFile();
            if (file) {
                setArquivoImagemIA(new File([file], 'print-grade-horaria.png', { type: file.type || 'image/png' }));
                ev.preventDefault();
                break;
            }
        }
    }
});

document.getElementById('form-imagem-ia').addEventListener('submit', function(e) {
    e.preventDefault();
    var btn = document.getElementById('btn-processar');
    var resultado = document.getElementById('resultado-ia');
    resultado.classList.add('hidden');
    if (!inputImagemIA.files || !inputImagemIA.files[0]) {
        resultado.classList.remove('hidden');
        resultado.className = 'text-sm rounded-lg p-3 bg-amber-100 text-amber-800';
        resultado.textContent = 'Selecione, arraste ou cole uma imagem da grade horária.';
        return;
    }
    btn.disabled = true;
    btn.textContent = 'Processando...';
    mostrarLoadingIA('Processando imagem...');
    var formData = new FormData(this);
    fetch(urlBase + '/admin/grade-horaria/processar-imagem-ia', {
        method: 'POST',
        body: formData
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.success && data.job_id) {
            consultarJobGradeIA(data.job_id, btn, resultado, 1);
        } else {
            finalizarProcessamentoGradeIA(data, btn, resultado);
        }
    })
    .catch(function() {
        esconderLoadingIA();
        resultado.classList.remove('hidden');
        resultado.className = 'text-sm rounded-lg p-3 bg-red-100 text-red-800';
        resultado.textContent = 'Erro de conexão. Tente novamente.';
        btn.disabled = false;
        btn.textContent = 'Processar';
    });
});

document.getElementById('form-excel-grade').addEventListener('submit', function(e) {
    e.preventDefault();
    var btn = document.getElementById('btn-processar-excel');
    var resultado = document.getElementById('resultado-excel-grade');
    var input = document.getElementById('input-planilha-grade');
    resultado.classList.add('hidden');
    if (!input.files || !input.files[0]) {
        resultado.classList.remove('hidden');
        resultado.className = 'text-sm rounded-lg p-3 bg-amber-100 text-amber-800';
        resultado.textContent = 'Selecione a planilha .xlsx ou .csv.';
        return;
    }
    btn.disabled = true;
    btn.textContent = 'Lendo...';
    fetch(urlBase + '/admin/grade-horaria/processar-planilha', {
        method: 'POST',
        body: new FormData(this)
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        btn.disabled = false;
        btn.textContent = 'Conferir planilha';
        if (data.success && data.itens && data.itens.length > 0) {
            origemImportacao = 'excel';
            document.getElementById('btn-voltar-importacao').textContent = 'Enviar outra planilha';
            fecharImportacaoExcel();
            document.getElementById('painel-upload-ia').classList.add('hidden');
            document.getElementById('painel-preview-ia').classList.remove('hidden');
            document.getElementById('modal-imagem-ia').classList.remove('hidden');
            renderPreview(data.itens, data.dias_semana, data.turmas, data.professores, data.materias, data.divergencias, data.materias_matriz);
            return;
        }
        resultado.classList.remove('hidden');
        resultado.className = 'text-sm rounded-lg p-3 bg-red-100 text-red-800';
        resultado.textContent = data.error || 'Nenhuma aula encontrada na planilha.';
    })
    .catch(function() {
        btn.disabled = false;
        btn.textContent = 'Conferir planilha';
        resultado.classList.remove('hidden');
        resultado.className = 'text-sm rounded-lg p-3 bg-red-100 text-red-800';
        resultado.textContent = 'Não foi possível ler a planilha. Tente de novo.';
    });
});
</script>
<?php if (($user['perfil_admin'] ?? '') === 'dev'): ?>
<?php
$trilha_log_id = 'trilhaGrade';
$trilha_log_titulo = 'Log da grade horária';
$trilha_log_url = URL . '/admin/grade-horaria/logs';
$trilha_log_vazio = 'Nenhum cadastro, alteração ou exclusão de aula registrado.';
include \App\Core\ViewPaths::adminPartial('ui/trilha_log.php');
?>
<?php endif; ?>
