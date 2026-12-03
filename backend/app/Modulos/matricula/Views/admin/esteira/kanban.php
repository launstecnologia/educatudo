<?php
/**
 * Esteira de Matrícula — quadro Kanban (ilha React).
 *
 * Variáveis (todas opcionais):
 * - $cards, $colunas       dados iniciais no mesmo formato do GET de cards; sem eles a ilha busca via $url_cards
 * - $filtros               ['q', 'campanha_id', 'turma_id', 'atrasados', 'encerrados']
 * - $campanhas             [['id','nome']]
 * - $turmas                [['id','nome','serie_nome'?]]
 * - $encerrados            processos terminais, usados quando $filtros['encerrados'] = 1
 * - $aprovacoes_pendentes  int — contador do botão Aprovações
 * - $url_cards, $url_mover ($url_mover com placeholder {id}), $url_nova_visita, $url_aprovacoes, $url_lista
 * - $csrf_token, $status_message, $status_type
 */
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$base = URL . '/admin/matricula/esteira';
$filtros = is_array($filtros ?? null) ? $filtros : [];
$campanhas = $campanhas ?? [];
$turmas = $turmas ?? [];
$encerrados = $encerrados ?? [];
$mostrarEncerrados = !empty($filtros['encerrados']);
$aprovacoesPendentes = (int) ($aprovacoes_pendentes ?? 0);

$filtrosQuery = array_filter([
    'q'           => trim((string) ($filtros['q'] ?? '')),
    'campanha_id' => (int) ($filtros['campanha_id'] ?? 0) ?: null,
    'turma_id'    => (int) ($filtros['turma_id'] ?? 0) ?: null,
    'atrasados'   => !empty($filtros['atrasados']) ? 1 : null,
], static fn($v) => $v !== null && $v !== '');
$filtrosAtivos = count($filtrosQuery);
$qs = $filtrosQuery !== [] ? '?' . http_build_query($filtrosQuery) : '';

$urlCards = (string) ($url_cards ?? ($base . '/cards' . $qs));
$urlMover = (string) ($url_mover ?? ($base . '/{id}/mover'));
$urlNovaVisita = (string) ($url_nova_visita ?? ($base . '/visita/nova'));
$urlVisitaDados = (string) ($url_visita_dados ?? ($base . '/{id}/visita/dados'));
$urlVisitaAtualizar = (string) ($url_visita_atualizar ?? ($base . '/{id}/visita'));
$urlAprovacoes = (string) ($url_aprovacoes ?? ($base . '/aprovacoes'));
$urlLista = (string) ($url_lista ?? (URL . '/admin/matricula'));
$urlSalvarVisitaCreate = (string) ($url_salvar_visita ?? ($base . '/visita'));
$urlProcessoResumo = (string) ($url_resumo ?? ($base . '/{id}/resumo'));
$urlEntradaForma = (string) ($url_entrada_forma ?? ($base . '/{id}/entrada/forma'));
$urlEntradaPagar = (string) ($url_entrada_pagar ?? ($base . '/{id}/entrada/pagar'));
$csrfKanban = (string) ($csrf_token ?? ($_SESSION['csrf_token'] ?? ''));

$dadosIniciais = null;
if (isset($cards) && is_array($cards)) {
    $dadosIniciais = ['colunas' => $colunas ?? [], 'cards' => array_values($cards)];
}

$statusTerminalLabels = [
    'reserva_expirada' => 'Reserva expirada',
    'desistencia'      => 'Desistência',
    'nao_aprovada'     => 'Não aprovada',
    'cancelada'        => 'Cancelada',
];

$classeOutline = 'inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors';
$classeInput = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-purple-500 focus:border-transparent';

$page_header_title    = 'Esteira de Matrícula';
$page_header_subtitle = 'Do lead à matrícula efetivada, em um só quadro.';
$page_header_icon     = 'fa-solid fa-diagram-next';
ob_start(); ?>
<a href="<?= $esc($urlAprovacoes) ?>" class="relative <?= $classeOutline ?>">
    <i class="fa-solid fa-percent mr-2 text-gray-500"></i>
    Aprovações
    <?php if ($aprovacoesPendentes > 0): ?>
    <span class="ml-2 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= $aprovacoesPendentes ?></span>
    <?php endif; ?>
</a>
<button type="button" data-csp-click="openAgendaDrawer"
        class="<?= $classeOutline ?>">
    <i class="fa-regular fa-calendar mr-2 text-gray-500"></i>
    Agenda de visitas
</button>
<button type="button" data-csp-click="openLeadDrawer"
        class="<?= $classeOutline ?>">
    <i class="fa-solid fa-user-plus mr-2 text-gray-500"></i>
    Novo lead
</button>
<button type="button" data-csp-click="openVisitaDrawer"
        class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
    <i class="fa-solid fa-plus mr-2"></i>
    Nova visita
</button>
<?php $page_header_actions = ob_get_clean();
include __DIR__ . '/../../../../../Views/admin/_partials/page_header_list.php';

$urlSalvarVisita = $urlSalvarVisitaCreate;
$planosFinanceiros = $planos_financeiros ?? [];
$descontosVisita = $descontos ?? [];
$cursosVisita = $cursos ?? [];
$anosLetivos = $anos_letivos ?? [];
$parentescos = ['mae' => 'Mãe', 'pai' => 'Pai', 'avo' => 'Avó/Avô', 'tio' => 'Tia/Tio', 'responsavel_legal' => 'Responsável legal', 'outro' => 'Outro'];
$classeCampo = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500';
$classeLabel = 'block text-sm font-medium text-gray-700 mb-1';
$classeSelect = 'select-reset w-full px-3 py-2 pr-10 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500';
?>

<?php if (!empty($status_message)): ?>
<div class="mb-4 p-3 rounded-xl text-sm <?= ($status_type ?? '') === 'error' ? 'bg-red-50 text-red-700 border border-red-200' : 'bg-green-50 text-green-700 border border-green-200' ?>">
    <?= $esc($status_message) ?>
</div>
<?php endif; ?>

<form method="GET" action="<?= $esc($base) ?>" class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-5 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[14rem]">
        <label for="f-q" class="block text-xs font-medium text-gray-600 mb-1">Buscar</label>
        <input id="f-q" type="text" name="q" value="<?= $esc($filtros['q'] ?? '') ?>"
               placeholder="Aluno, responsável ou telefone" class="<?= $classeInput ?>">
    </div>
    <?php if ($campanhas !== []): ?>
    <div class="min-w-[12rem]">
        <label for="f-campanha" class="block text-xs font-medium text-gray-600 mb-1">Campanha</label>
        <select id="f-campanha" name="campanha_id" class="<?= $classeInput ?>">
            <option value="">Todas</option>
            <?php foreach ($campanhas as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= (int) ($filtros['campanha_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= $esc($c['nome'] ?? ('Campanha #' . (int) $c['id'])) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <?php if ($turmas !== []): ?>
    <div class="min-w-[12rem]">
        <label for="f-turma" class="block text-xs font-medium text-gray-600 mb-1">Turma</label>
        <select id="f-turma" name="turma_id" class="<?= $classeInput ?>">
            <option value="">Todas</option>
            <?php foreach ($turmas as $t): ?>
            <option value="<?= (int) $t['id'] ?>" <?= (int) ($filtros['turma_id'] ?? 0) === (int) $t['id'] ? 'selected' : '' ?>>
                <?= $esc(($t['nome'] ?? '') . (!empty($t['serie_nome']) ? ' — ' . $t['serie_nome'] : '')) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <label class="inline-flex items-center gap-2 text-sm text-gray-700 py-2">
        <input type="checkbox" name="atrasados" value="1" <?= !empty($filtros['atrasados']) ? 'checked' : '' ?> class="w-4 h-4 rounded border-gray-300">
        Só prazo vencido
    </label>
    <label class="inline-flex items-center gap-2 text-sm text-gray-700 py-2">
        <input type="checkbox" name="encerrados" value="1" <?= $mostrarEncerrados ? 'checked' : '' ?> class="w-4 h-4 rounded border-gray-300">
        Encerrados
    </label>
    <div class="flex gap-2">
        <button type="submit" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
            <i class="fa-solid fa-filter mr-2 text-gray-500"></i>
            Filtrar
            <?php if ($filtrosAtivos > 0): ?>
            <span class="ml-2 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= $filtrosAtivos ?></span>
            <?php endif; ?>
        </button>
        <?php if ($filtrosAtivos > 0 || $mostrarEncerrados): ?>
        <a href="<?= $esc($base) ?>" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">Limpar</a>
        <?php endif; ?>
    </div>
</form>

<?php if ($mostrarEncerrados): ?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
    <?php if ($encerrados === []): ?>
    <div class="p-10 text-center text-gray-400">
        <i class="fa-regular fa-folder-open text-3xl mb-3 block"></i>
        Nenhum processo encerrado com esses filtros.
    </div>
    <?php else: ?>
    <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
            <tr>
                <th class="px-4 py-3 text-left text-gray-500 font-medium">Aluno</th>
                <th class="px-4 py-3 text-left text-gray-500 font-medium">Responsável</th>
                <th class="px-4 py-3 text-left text-gray-500 font-medium">Turma</th>
                <th class="px-4 py-3 text-left text-gray-500 font-medium">Situação</th>
                <th class="px-4 py-3 text-left text-gray-500 font-medium">Encerrado em</th>
                <th class="px-4 py-3"></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            <?php foreach ($encerrados as $e): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-3 font-medium text-gray-800"><?= $esc($e['aluno_nome'] ?? '') ?></td>
                <td class="px-4 py-3 text-gray-600"><?= $esc($e['resp_nome'] ?? '') ?></td>
                <td class="px-4 py-3 text-gray-600 text-xs"><?= $esc($e['serie_turma'] ?? ($e['turma_nome'] ?? '—')) ?></td>
                <td class="px-4 py-3">
                    <span class="text-xs px-2 py-0.5 rounded-full bg-red-100 text-red-700">
                        <?= $esc($statusTerminalLabels[$e['status'] ?? ''] ?? ($e['status'] ?? '')) ?>
                    </span>
                </td>
                <td class="px-4 py-3 text-gray-400 text-xs">
                    <?= !empty($e['encerrado_em']) ? $esc(date('d/m/Y', strtotime((string) $e['encerrado_em']))) : '—' ?>
                </td>
                <td class="px-4 py-3 text-right">
                    <a href="<?= $esc($e['url'] ?? (URL . '/admin/matricula/' . (int) ($e['id'] ?? 0))) ?>"
                       class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 text-blue-700 text-sm font-medium hover:bg-blue-100 hover:border-blue-300 transition-colors">
                        <i class="fa-solid fa-circle-info text-blue-600"></i>
                        Detalhes
                    </a>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php else: ?>
<div id="esteira-kanban"
     data-url-cards="<?= $esc($urlCards) ?>"
     data-url-mover="<?= $esc($urlMover) ?>"
     data-url-lista="<?= $esc($urlLista) ?>"
     data-url-visita-dados="<?= $esc($urlVisitaDados) ?>"
     data-url-visita-atualizar="<?= $esc($urlVisitaAtualizar) ?>"
     data-csrf="<?= $esc($csrf_token ?? ($_SESSION['csrf_token'] ?? '')) ?>">
    <div class="p-10 text-center text-gray-400 bg-white rounded-xl shadow-sm border border-gray-200">
        <i class="fa-solid fa-spinner fa-spin text-2xl mb-3 block"></i>
        Carregando esteira…
    </div>
</div>
<?php if ($dadosIniciais !== null): ?>
<script type="application/json" id="esteira-kanban-dados"><?= json_encode($dadosIniciais, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>
<noscript>
    <div class="mt-4 p-4 rounded-xl text-sm bg-yellow-50 text-yellow-800 border border-yellow-200">
        O quadro precisa de JavaScript.
        <a href="<?= $esc($urlLista) ?>" class="font-semibold underline">Abrir a lista de matrículas</a>.
    </div>
</noscript>
<?= \App\Core\CspPolitica::tagScriptEstatico('js/esteira-matricula/kanban.js') ?>
<script>
(function () {
    var root = document.getElementById('esteira-kanban');
    if (!root) return;
    var url = root.getAttribute('data-url-cards');
    if (!url) return;
    var visto = '';
    function aberto(id) {
        var el = document.getElementById(id);
        return el && !el.classList.contains('translate-x-full');
    }
    function marca(data) {
        var cards = data && data.cards ? data.cards : [];
        return cards.map(function (c) { return String(c.id) + ':' + String(c.status) + ':' + String(c.coluna); }).sort().join('|');
    }
    function olhar() {
        if (aberto('visitaDrawer') || aberto('processoDrawer') || aberto('leadDrawer') || aberto('agendaDrawer')) return;
        fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data) return;
                var agora = marca(data);
                if (visto !== '' && agora !== visto) {
                    window.location.reload();
                    return;
                }
                visto = agora;
            })
            .catch(function () {});
    }
    setInterval(olhar, 12000);
})();
</script>
<?php endif; ?>

<!-- Nova visita — offcanvas -->
<div id="visitaDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeVisitaDrawer"></div>
<aside id="visitaDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-3xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <div>
            <h2 id="visitaDrawerTitle" class="text-xl font-bold text-gray-900">Nova visita</h2>
            <p class="text-sm text-gray-500 mt-0.5">O processo entra na coluna Visita da esteira.</p>
        </div>
        <button type="button" data-csp-click="closeVisitaDrawer" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>

    <form id="visita-form" method="POST" action="<?= $esc($urlSalvarVisita) ?>" class="flex flex-col flex-1 overflow-hidden" data-mode="create">
        <input type="hidden" name="_token" value="<?= $esc($csrf_token ?? ($_SESSION['csrf_token'] ?? '')) ?>">

        <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-8">
            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Responsável</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <label for="visita_resp_nome" class="<?= $classeLabel ?>">Nome do responsável <span class="text-red-500">*</span></label>
                        <input type="text" id="visita_resp_nome" name="resp_nome" required maxlength="150" class="<?= $classeCampo ?>">
                    </div>
                    <div>
                        <label for="visita_resp_parentesco" class="<?= $classeLabel ?>">Parentesco</label>
                        <div class="relative">
                            <select id="visita_resp_parentesco" name="resp_parentesco" class="<?= $classeSelect ?>">
                                <option value="">Selecione</option>
                                <?php foreach ($parentescos as $valor => $rotulo): ?>
                                <option value="<?= $esc($valor) ?>"><?= $esc($rotulo) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </div>
                    </div>
                    <div>
                        <label for="visita_resp_email" class="<?= $classeLabel ?>">E-mail <span class="text-red-500">*</span></label>
                        <input type="email" id="visita_resp_email" name="resp_email" required maxlength="150" class="<?= $classeCampo ?>">
                        <p class="text-xs text-gray-500 mt-1">Recebe o link da família e os códigos de assinatura.</p>
                    </div>
                    <div>
                        <label for="visita_resp_telefone" class="<?= $classeLabel ?>">Telefone / WhatsApp <span class="text-red-500">*</span></label>
                        <input type="tel" id="visita_resp_telefone" name="resp_telefone" required maxlength="15"
                               inputmode="tel" autocomplete="tel" placeholder="(00) 00000-0000"
                               data-mascara="telefone" class="<?= $classeCampo ?>">
                    </div>
                    <div>
                        <label for="visita_resp_cpf" class="<?= $classeLabel ?>">CPF</label>
                        <input type="text" id="visita_resp_cpf" name="resp_cpf" maxlength="14"
                               inputmode="numeric" autocomplete="off" placeholder="000.000.000-00"
                               data-mascara="cpf" class="<?= $classeCampo ?>">
                    </div>
                </div>
            </section>

            <section>
                <div class="flex items-center justify-between border-b border-gray-200 pb-2 mb-4 gap-3">
                    <h3 class="text-lg font-semibold text-gray-900">Filhos</h3>
                    <button type="button" data-csp-click="visitaAdicionarAluno"
                            class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                        <i class="fa-solid fa-plus mr-1.5 text-gray-500"></i>
                        Adicionar filho
                    </button>
                </div>
                <?php if ($anosLetivos !== []): ?>
                <div class="mb-4 max-w-xs">
                    <label for="visita_ano_letivo_id" class="<?= $classeLabel ?>">Ano letivo <span class="text-red-500">*</span></label>
                    <div class="relative">
                        <select id="visita_ano_letivo_id" name="ano_letivo_id" required class="<?= $classeSelect ?>">
                            <option value="">Selecione</option>
                            <?php foreach ($anosLetivos as $ano): ?>
                            <?php if (array_key_exists('ativo', $ano) && (int) $ano['ativo'] !== 1) { continue; } ?>
                            <option value="<?= (int) ($ano['id'] ?? 0) ?>"><?= $esc((string) ($ano['ano'] ?? '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">As turmas e os planos são deste ano. A matrícula entra nele.</p>
                </div>
                <?php endif; ?>
                <div id="visita-alunos" class="space-y-4"></div>
                <template id="visita-aluno-template">
                    <div class="visita-aluno-card rounded-xl border border-gray-200 bg-gray-50/50 p-4" data-aluno-card>
                        <div class="flex items-center justify-between mb-3">
                            <p class="text-sm font-semibold text-gray-800" data-aluno-titulo>Filho 1</p>
                            <button type="button" data-csp-click="visitaRemoverAluno" data-csp-pass="event"
                                    class="hidden text-sm text-red-600 hover:text-red-800" data-aluno-remover>
                                <i class="fa-solid fa-trash mr-1"></i> Remover
                            </button>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4">
                            <div>
                                <label class="<?= $classeLabel ?>">Nome do aluno <span class="text-red-500">*</span></label>
                                <input type="text" data-campo="nome" required maxlength="150" class="<?= $classeCampo ?>">
                            </div>
                            <div>
                                <label class="<?= $classeLabel ?>">Data de nascimento</label>
                                <input type="date" data-campo="data_nasc" class="<?= $classeCampo ?>">
                            </div>
                            <div>
                                <label class="<?= $classeLabel ?>">Curso <span class="text-red-500">*</span></label>
                                <div class="relative">
                                    <select data-campo="curso_id" data-filtro="curso" required class="<?= $classeSelect ?>">
                                        <option value="">Selecione</option>
                                    </select>
                                    <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </div>
                                <p class="text-xs text-gray-500 mt-1">Ex.: Ensino Fundamental, Ensino Médio.</p>
                            </div>
                            <div>
                                <label class="<?= $classeLabel ?>">Série / ano <span class="text-red-500">*</span></label>
                                <div class="relative">
                                    <select data-campo="serie_id" data-filtro="serie" required class="<?= $classeSelect ?>" disabled>
                                        <option value="">Selecione o curso</option>
                                    </select>
                                    <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </div>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="<?= $classeLabel ?>">Turma pretendida <span class="text-red-500">*</span></label>
                                <select data-campo="turma_id" required class="hidden" disabled>
                                    <option value="">Selecione a série</option>
                                </select>
                                <div data-vagas-lista class="space-y-2">
                                    <p class="text-sm text-gray-400">Selecione a série para ver as vagas.</p>
                                </div>
                            </div>
                            <div>
                                <label class="<?= $classeLabel ?>">Escola de origem</label>
                                <input type="text" data-campo="escola_origem" maxlength="150" class="<?= $classeCampo ?>">
                            </div>
                        </div>
                    </div>
                </template>
            </section>

            <section class="space-y-6">
                <?php if ($planosFinanceiros !== []): ?>
                <div id="visita-acordos" class="space-y-6"></div>
                <template id="visita-acordo-tpl">
                <div class="visita-acordo space-y-4" data-acordo>
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900" data-acordo-titulo>Plano financeiro</h3>
                        <p class="mt-1 text-sm text-gray-500">Marque um ou mais planos. O desconto de cada plano é separado: o material pode ficar sem desconto ou com outro.</p>
                    </div>
                <div class="space-y-3">
                    <?php foreach ($planosFinanceiros as $idx => $plano):
                        $total = (float) ($plano['total'] ?? 0);
                        $mensal = (float) ($plano['mensal'] ?? 0);
                        $numP = (int) ($plano['num_parcelas'] ?? 12);
                        $qtdMensal = (int) ($plano['qtd_mensal'] ?? $numP);
                        $temMensalidade = !empty($plano['tem_mensalidade']);
                        $itensJson = htmlspecialchars(
                            json_encode($plano['itens'] ?? [], JSON_UNESCAPED_UNICODE),
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        $temEntradaPlano = false;
                        foreach ($plano['itens'] ?? [] as $itPlano) {
                            if (($itPlano['categoria'] ?? '') === 'matricula'
                                || (float) ($itPlano['valor_entrada'] ?? 0) > 0
                                || (int) ($itPlano['entrada_num_parcelas'] ?? 0) > 0) {
                                $temEntradaPlano = true;
                                break;
                            }
                        }
                        $rotuloParcela = $temMensalidade ? 'parcela da mensalidade' : 'parcela';
                        $rotuloQtd = $temMensalidade ? ($qtdMensal . 'x mensalidade') : ($qtdMensal . 'x');
                    ?>
                    <div class="visita-plano-bloco rounded-xl border border-gray-200" data-plan-id="<?= (int) $plano['id'] ?>" data-ano-letivo-id="<?= (int) ($plano['ano_letivo_id'] ?? 0) ?>">
                    <label class="visita-plan-card block border-2 border-transparent rounded-xl p-4 cursor-pointer hover:border-green-400 transition border-gray-200"
                           data-total="<?= $total ?>"
                           data-mensal="<?= $mensal ?>"
                           data-num-parcelas="<?= $numP ?>"
                           data-qtd-mensal="<?= $qtdMensal ?>"
                           data-tem-entrada="<?= $temEntradaPlano ? '1' : '0' ?>"
                           data-plan-items='<?= $itensJson ?>'>
                        <input type="checkbox" value="<?= (int) $plano['id'] ?>" class="visita-plano-check sr-only">
                        <div class="font-semibold text-gray-800 text-sm mb-1"><?= $esc($plano['nome'] ?? ('Plano #' . (int) $plano['id'])) ?></div>
                        <?php if ($temMensalidade || $mensal > 0): ?>
                        <div class="text-xl font-bold text-gray-900">R$ <?= number_format($mensal, 2, ',', '.') ?></div>
                        <div class="text-xs text-gray-400"><?= $esc($rotuloParcela) ?></div>
                        <?php endif; ?>
                        <div class="mt-1 text-xs text-gray-500">Total anual: R$ <?= number_format($total, 2, ',', '.') ?></div>
                        <div class="text-xs text-gray-400"><?= $esc($rotuloQtd) ?></div>
                    </label>
                    <div class="visita-negociacao hidden border-t border-gray-100 p-4 space-y-4">
                        <div class="visita-plan-detail hidden bg-gray-50 rounded-xl p-4 text-sm border border-gray-200">
                            <h4 class="font-semibold text-gray-700 mb-2">Itens incluídos no plano</h4>
                            <div class="visita-plan-detail-items space-y-1"></div>
                            <div class="flex justify-between font-semibold text-gray-800 border-t border-gray-200 mt-2 pt-2">
                                <span>Total</span><span class="visita-plan-detail-total">—</span>
                            </div>
                        </div>
                        <div class="visita-entrada-box hidden rounded-xl border border-indigo-100 bg-indigo-50/40 p-4 space-y-3">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h4 class="font-semibold text-indigo-900">Pagamento da entrada</h4>
                                    <p class="text-xs text-indigo-800/80 mt-0.5">Só deste plano. Altere o total, as parcelas e a data de vencimento. Total zero não cobra entrada.</p>
                                </div>
                                <div class="flex items-end gap-2">
                                    <div>
                                        <span class="block text-xs font-medium text-indigo-900 mb-1">Total (R$)</span>
                                        <input type="text" inputmode="decimal" class="visita-entrada-total w-36 border border-indigo-200 rounded-lg px-3 py-1.5 text-sm font-semibold text-indigo-950 bg-white">
                                    </div>
                                    <div>
                                        <span class="block text-xs font-medium text-indigo-900 mb-1">Parcelas</span>
                                        <input type="number" min="1" max="13" value="1" class="visita-entrada-qtd w-20 border border-indigo-200 rounded-lg px-2 py-1.5 text-sm bg-white">
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" class="visita-entrada-json" value="">
                            <div class="overflow-x-auto">
                                <table class="min-w-full text-sm">
                                    <thead>
                                        <tr class="text-left text-xs text-gray-500">
                                            <th class="py-1 pr-2 font-medium">#</th>
                                            <th class="py-1 pr-2 font-medium w-20">%</th>
                                            <th class="py-1 pr-2 font-medium w-28">Valor</th>
                                            <th class="py-1 pr-2 font-medium w-40">Vencimento</th>
                                            <th class="py-1 pr-2 font-medium">Paga na reserva</th>
                                            <th class="py-1 font-medium"></th>
                                        </tr>
                                    </thead>
                                    <tbody class="visita-entrada-body"></tbody>
                                </table>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <button type="button" class="text-sm font-medium text-indigo-800 hover:text-indigo-950"
                                        data-csp-click="visitaEntradaAdicionarParcela" data-csp-pass="el">
                                    <i class="fa-solid fa-plus mr-1"></i>Adicionar parcela
                                </button>
                                <p class="visita-entrada-soma text-xs text-gray-600">Soma: 0% · R$ 0,00</p>
                            </div>
                        </div>
                        <div>
                            <h4 class="text-sm font-semibold text-gray-900">Descontos deste plano</h4>
                            <p class="mt-1 text-xs text-gray-500">Não marca nenhum se este plano não tem desconto. O próximo percentual incide no que sobrou.</p>
                        </div>
                        <?php if ($descontosVisita !== []): ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <?php foreach ($descontosVisita as $d):
                                if (($d['tipo'] ?? '') === 'irmaos') {
                                    continue;
                                }
                                $isPct = ($d['calculo'] ?? '') === 'percentual';
                                $valorLabel = $isPct
                                    ? rtrim(rtrim(number_format((float) ($d['valor'] ?? 0), 2, '.', ''), '0'), '.') . '%'
                                    : 'R$ ' . number_format((float) ($d['valor'] ?? 0), 2, ',', '.');
                            ?>
                            <label class="visita-discount-card h-full border-2 border-gray-200 rounded-xl p-4 cursor-pointer hover:border-green-400 transition">
                                <input type="checkbox" value="<?= (int) $d['id'] ?>"
                                       class="visita-desconto-check sr-only"
                                       data-nome="<?= $esc($d['nome'] ?? 'Desconto') ?>"
                                       data-calculo="<?= $esc($d['calculo'] ?? 'percentual') ?>"
                                       data-valor="<?= (float) ($d['valor'] ?? 0) ?>">
                                <div class="flex items-start justify-between gap-2 mb-1">
                                    <div class="font-semibold text-gray-800 text-sm"><?= $esc($d['nome'] ?? '') ?></div>
                                    <?php if (($d['tipo'] ?? '') === 'bolsa'): ?>
                                    <span class="inline-flex px-1.5 py-0.5 text-xs rounded bg-green-100 text-green-700 shrink-0">bolsa</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-xl font-bold text-gray-900"><?= $esc($valorLabel) ?></div>
                                <div class="text-xs text-gray-400 mt-0.5">
                                    <?= $isPct ? 'percentual em cascata' : 'valor fixo' ?>
                                    <?php if (!empty($d['requer_aprovacao'])): ?>
                                    · requer aprovação
                                    <?php endif; ?>
                                </div>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <p class="text-xs text-gray-400 italic">Nenhuma regra de desconto cadastrada.</p>
                        <?php endif; ?>
                    </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                </div>
                </template>
                <?php else: ?>
                <p class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">
                    Nenhum plano cadastrado.
                    <a href="<?= URL ?>/admin/finance/plans" class="font-medium underline">Criar planos</a>
                    antes de registrar a visita.
                </p>
                <input type="hidden" name="plan_id" value="0">
                <?php endif; ?>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <label for="visita_em" class="<?= $classeLabel ?>">Data da visita</label>
                        <input type="date" id="visita_em" name="visita_em" value="<?= $esc(date('Y-m-d')) ?>" class="<?= $classeCampo ?>">
                    </div>
                    <?php if ($campanhas !== []): ?>
                    <div>
                        <label for="visita_campanha_id" class="<?= $classeLabel ?>">Campanha</label>
                        <div class="relative">
                            <select id="visita_campanha_id" name="campanha_id" class="<?= $classeSelect ?>">
                                <option value="">Sem campanha</option>
                                <?php foreach ($campanhas as $c): ?>
                                <option value="<?= (int) $c['id'] ?>"><?= $esc($c['nome'] ?? ('Campanha #' . (int) $c['id'])) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="sm:col-span-2">
                        <label for="visita_observacoes" class="<?= $classeLabel ?>">Observações</label>
                        <textarea id="visita_observacoes" name="observacoes" rows="3" maxlength="2000"
                                  placeholder="Como conheceu a escola, interesses, combinados da visita…"
                                  class="<?= $classeCampo ?>"></textarea>
                    </div>
                </div>
            </section>
        </div>

        <div class="px-6 sm:px-8 py-4 border-t border-gray-200 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div id="visita-resumo-footer" class="min-w-0 text-sm text-gray-600">
                <span class="font-medium text-gray-900" id="visita-pv-liquido">R$ 0,00</span>
                <span class="text-gray-400 mx-1.5">·</span>
                <span id="visita-pv-parcelas">—</span>
                <span class="hidden sm:inline text-gray-400 mx-1.5">·</span>
                <span class="hidden sm:inline text-red-600" id="visita-pv-desconto-total">− R$ 0,00</span>
            </div>
            <div class="flex flex-col-reverse sm:flex-row justify-end gap-3 shrink-0">
                <button type="button" id="visita-excluir-btn" data-csp-click="abrirExcluirVisita"
                        class="hidden px-6 py-2.5 border border-red-300 text-red-700 rounded-lg hover:bg-red-50 transition-colors">
                    <i class="fa-solid fa-trash-can mr-2"></i>
                    Excluir
                </button>
                <button type="button" data-csp-click="closeVisitaDrawer"
                        class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                    Cancelar
                </button>
                <button type="submit" name="acao" value="salvar" id="visita-submit-btn" class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                    <i class="fa-solid fa-check mr-2"></i>
                    <span id="visita-submit-label">Registrar visita</span>
                </button>
                <button type="submit" name="acao" value="reservar" id="visita-reservar-btn"
                        class="hidden btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                    <i class="fa-solid fa-bookmark mr-2"></i>
                    Reservar vaga
                </button>
            </div>
        </div>
    </form>
</aside>

<div id="modalExcluirVisita" class="fixed inset-0 z-[60] hidden flex items-center justify-center" role="dialog" aria-modal="true" aria-labelledby="modalExcluirVisitaTitulo">
    <div class="absolute inset-0 bg-black/40" data-csp-click="fecharExcluirVisita"></div>
    <div class="relative bg-white rounded-xl shadow-lg border border-gray-200 p-6 w-full max-w-md mx-4">
        <h3 id="modalExcluirVisitaTitulo" class="text-lg font-bold text-gray-900">Excluir processo</h3>
        <p class="mt-2 text-sm text-gray-600">O processo sai da esteira. Esta ação pede a sua senha de acesso.</p>
        <div class="mt-4">
            <label for="excluirVisitaSenha" class="<?= $classeLabel ?>">Senha</label>
            <input type="password" id="excluirVisitaSenha" name="senha_confirmacao" autocomplete="current-password"
                   placeholder="Sua senha" class="<?= $classeCampo ?>">
        </div>
        <p id="excluirVisitaErro" class="hidden mt-2 text-sm text-red-600"></p>
        <div class="mt-6 flex flex-col-reverse sm:flex-row sm:justify-end gap-3">
            <button type="button" data-csp-click="fecharExcluirVisita"
                    class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                Cancelar
            </button>
            <button type="button" data-csp-click="confirmarExcluirVisita"
                    class="px-6 py-2.5 bg-red-600 text-white rounded-lg font-semibold hover:bg-red-700 transition-colors">
                Confirmar exclusão
            </button>
        </div>
    </div>
</div>

<!-- Resumo do processo (cards fora da Visita) -->
<div id="processoDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeProcessoDrawer"></div>
<aside id="processoDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-lg bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <div>
            <h2 id="processoDrawerTitle" class="text-xl font-bold text-gray-900">Processo</h2>
            <p id="processoDrawerSub" class="text-sm text-gray-500 mt-0.5"></p>
        </div>
        <button type="button" data-csp-click="closeProcessoDrawer" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-4">
        <div class="rounded-xl border border-gray-200 p-4 space-y-2 text-sm">
            <p><span class="text-gray-500">Aluno:</span> <span id="proc-aluno" class="font-medium text-gray-900">—</span></p>
            <p><span class="text-gray-500">Turma:</span> <span id="proc-turma" class="text-gray-800">—</span></p>
            <p><span class="text-gray-500">Responsável:</span> <span id="proc-resp" class="text-gray-800">—</span></p>
            <p><span class="text-gray-500">Telefone:</span> <span id="proc-tel" class="text-gray-800">—</span></p>
            <p><span class="text-gray-500">Status:</span> <span id="proc-status" class="text-gray-800">—</span></p>
            <p id="proc-proximo-wrap" class="pt-2 border-t border-gray-100">
                <span class="text-gray-500">Próximo passo:</span>
                <span id="proc-proximo" class="block mt-1 text-gray-900">—</span>
            </p>
        </div>
        <div id="proc-linha-tempo" class="hidden rounded-xl border border-gray-200 p-4">
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Andamento</p>
            <ol id="proc-linha-tempo-lista" class="mt-3 space-y-3"></ol>
        </div>
        <div id="proc-documentos" class="hidden rounded-xl border border-gray-200 p-4">
            <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Documentos da ficha</p>
            <ul id="proc-documentos-lista" class="mt-3 space-y-2"></ul>
        </div>
        <div id="proc-resumo-loading" class="hidden flex items-center gap-2 text-sm text-gray-500">
            <i class="fa-solid fa-spinner fa-spin text-gray-400"></i>
            Carregando PIX, termo e WhatsApp…
        </div>
        <p id="proc-resumo-erro" class="hidden text-sm text-red-600 rounded-lg border border-red-100 bg-red-50 px-3 py-2"></p>
        <div id="proc-reserva-acoes" class="hidden space-y-4">
            <div id="proc-pagamento-wrap" class="hidden rounded-xl border border-gray-200 bg-gray-50 p-4 space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Pagamento na reserva</p>
                        <p id="proc-pix-valor" class="text-xl font-bold text-gray-900 mt-1">—</p>
                        <p id="proc-entrada-total" class="hidden text-xs text-gray-500 mt-1"></p>
                        <span id="proc-pix-status" class="inline-flex mt-2 px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">—</span>
                    </div>
                    <button type="button" id="proc-confirmar-pagamento"
                            class="hidden inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-white bg-green-600 hover:bg-green-700 transition-colors shadow-sm"
                            data-csp-click="confirmarPagamentoOffcanvas">
                        <i class="fa-solid fa-check mr-2"></i>Confirmar pagamento
                    </button>
                </div>
                <div id="proc-entrada-cronograma" class="hidden rounded-lg border border-indigo-100 bg-white p-3 space-y-2">
                    <p class="text-xs font-medium text-indigo-900 uppercase tracking-wide">Cronograma da entrada/matrícula</p>
                    <ul id="proc-entrada-cronograma-lista" class="space-y-1.5 text-sm text-gray-700"></ul>
                </div>
                <div id="proc-forma-wrap">
                    <p class="text-xs font-medium text-gray-500 mb-2">Como vai pagar a parcela da reserva?</p>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2" id="proc-forma-opcoes" role="group" aria-label="Forma de pagamento">
                        <button type="button" data-forma="pix" data-csp-click="escolherFormaPagamentoOffcanvas" data-csp-arg="pix"
                                class="proc-forma-btn px-3 py-2.5 rounded-lg border text-sm font-medium border-gray-200 bg-white text-gray-700 hover:border-gray-300">
                            <i class="fa-brands fa-pix mr-1 text-teal-600"></i>PIX
                        </button>
                        <button type="button" data-forma="cartao" data-csp-click="escolherFormaPagamentoOffcanvas" data-csp-arg="cartao"
                                class="proc-forma-btn px-3 py-2.5 rounded-lg border text-sm font-medium border-gray-200 bg-white text-gray-700 hover:border-gray-300">
                            <i class="fa-regular fa-credit-card mr-1 text-gray-500"></i>Cartão
                        </button>
                        <button type="button" data-forma="boleto" data-csp-click="escolherFormaPagamentoOffcanvas" data-csp-arg="boleto"
                                class="proc-forma-btn px-3 py-2.5 rounded-lg border text-sm font-medium border-gray-200 bg-white text-gray-700 hover:border-gray-300">
                            <i class="fa-solid fa-barcode mr-1 text-gray-500"></i>Boleto
                        </button>
                        <button type="button" data-forma="dinheiro" data-csp-click="escolherFormaPagamentoOffcanvas" data-csp-arg="dinheiro"
                                class="proc-forma-btn px-3 py-2.5 rounded-lg border text-sm font-medium border-gray-200 bg-white text-gray-700 hover:border-gray-300">
                            <i class="fa-solid fa-money-bill-wave mr-1 text-gray-500"></i>Dinheiro
                        </button>
                    </div>
                    <div id="proc-cartao-canais" class="hidden grid grid-cols-2 gap-2 mt-2">
                        <button type="button" data-canal="maquininha" data-csp-click="escolherCanalCartaoOffcanvas" data-csp-arg="maquininha"
                                class="proc-cartao-canal px-3 py-2.5 rounded-lg border text-sm font-medium border-gray-200 bg-white text-gray-700 hover:border-gray-300">
                            Maquininha
                        </button>
                        <button type="button" data-canal="link" data-csp-click="escolherCanalCartaoOffcanvas" data-csp-arg="link"
                                class="proc-cartao-canal px-3 py-2.5 rounded-lg border text-sm font-medium border-gray-200 bg-white text-gray-700 hover:border-gray-300">
                            Link de pagamento
                        </button>
                    </div>
                    <p id="proc-forma-ajuda" class="hidden text-xs text-gray-500 mt-2"></p>
                </div>
                <div id="proc-pix-wrap" class="hidden pt-1">
                    <p id="proc-pix-aviso" class="hidden text-sm text-amber-700 mb-2">PIX ainda não gerado — escolha PIX acima para gerar.</p>
                    <div id="proc-pix-dados" class="hidden grid grid-cols-1 sm:grid-cols-[auto_1fr] gap-4 items-start">
                        <img id="proc-pix-qr" src="" alt="QR Code PIX" class="hidden w-36 h-36 rounded-lg border border-gray-200 bg-white p-2">
                        <div class="min-w-0">
                            <p class="text-xs font-medium text-gray-500 mb-1">PIX copia e cola</p>
                            <textarea readonly rows="3" id="proc-pix-copia"
                                      class="w-full text-xs font-mono border border-gray-200 rounded-lg px-3 py-2 bg-white text-gray-700"></textarea>
                            <button type="button"
                                    class="mt-2 text-sm font-medium text-gray-700 hover:text-gray-900"
                                    data-csp-click="copiarPixOffcanvas">
                                <i class="fa-regular fa-copy mr-1"></i>Copiar código
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div id="proc-termo-wrap" class="hidden rounded-xl border border-gray-200 bg-gray-50 p-4 space-y-3">
                <p class="text-xs font-medium text-gray-500 uppercase tracking-wide">Termo de reserva</p>
                <p class="text-sm text-gray-600">O responsável assina o termo neste link.</p>
                <input type="text" readonly id="proc-termo-link-texto"
                       class="w-full text-xs border border-gray-200 rounded-lg px-3 py-2 bg-white text-gray-700 truncate font-mono">
                <div class="flex flex-wrap gap-2">
                    <button type="button"
                            class="inline-flex items-center px-3 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors"
                            data-csp-click="copiarTermoOffcanvas">
                        <i class="fa-regular fa-copy mr-1.5"></i>Copiar link
                    </button>
                    <a id="proc-termo-abrir" href="#" target="_blank" rel="noopener"
                       class="inline-flex items-center px-3 py-2 rounded-lg text-sm font-semibold text-white bg-gray-800 hover:bg-gray-900 transition-colors shadow-sm">
                        <i class="fa-solid fa-arrow-up-right-from-square mr-1.5"></i>Abrir termo
                    </a>
                </div>
            </div>
            <a id="proc-whatsapp" href="#" target="_blank" rel="noopener"
               class="hidden inline-flex items-center justify-center w-full px-4 py-2.5 rounded-lg text-sm font-semibold text-white bg-emerald-600 hover:bg-emerald-700 transition-colors shadow-sm">
                <i class="fa-brands fa-whatsapp mr-2"></i>Enviar no WhatsApp
            </a>
        </div>
    </div>
    <div class="px-6 sm:px-8 py-5 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
        <button type="button" data-csp-click="closeProcessoDrawer"
                class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
            Fechar
        </button>
        <a id="proc-abrir-ficha" href="#"
           class="inline-flex items-center justify-center btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
            <i class="fa-solid fa-arrow-up-right-from-square mr-2"></i>
            Abrir ficha
        </a>
    </div>
</aside>

<div id="leadDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeLeadDrawer"></div>
<aside id="leadDrawer" class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 flex flex-col" aria-hidden="true">
    <div class="flex items-center justify-between px-6 py-5 border-b border-gray-200">
        <div>
            <h2 class="text-xl font-bold text-gray-900">Lead</h2>
            <p class="text-sm text-gray-500 mt-0.5">Nome, telefone e e-mail. Sem CPF. A visita entra num horário liberado.</p>
        </div>
        <button type="button" data-csp-click="closeLeadDrawer" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-6 space-y-4">
        <input type="hidden" id="lead-id" value="">
        <div>
            <label for="lead-nome" class="<?= $classeLabel ?>">Nome do responsável <span class="text-red-500">*</span></label>
            <input id="lead-nome" type="text" maxlength="150" class="<?= $classeCampo ?>">
        </div>
        <div>
            <label for="lead-tel" class="<?= $classeLabel ?>">Telefone</label>
            <input id="lead-tel" type="tel" maxlength="15" inputmode="tel" autocomplete="tel"
                   data-mascara="telefone" class="<?= $classeCampo ?>" placeholder="(00) 00000-0000">
        </div>
        <div>
            <label for="lead-email" class="<?= $classeLabel ?>">E-mail</label>
            <input id="lead-email" type="email" maxlength="150" class="<?= $classeCampo ?>">
        </div>
        <div>
            <p class="text-sm font-medium text-gray-700 mb-1">Horário da visita</p>
            <p class="text-xs text-gray-500 mb-2">Para passar o card para Visita, escolha um horário liberado.</p>
            <input type="hidden" id="lead-horario" value="">
            <div id="lead-horarios" class="space-y-3"></div>
        </div>
        <p id="lead-erro" class="hidden text-sm text-red-600"></p>
    </div>
    <div class="px-6 py-4 border-t border-gray-200 flex justify-end gap-3">
        <button type="button" data-csp-click="closeLeadDrawer" class="px-5 py-2.5 border border-gray-300 rounded-lg text-gray-700">Cancelar</button>
        <button type="button" id="lead-salvar" data-csp-click="salvarLead" class="btn-primary-custom px-5 py-2.5 rounded-lg font-semibold">Salvar lead</button>
    </div>
</aside>

<div id="agendaDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeAgendaDrawer"></div>
<aside id="agendaDrawer" class="fixed top-0 right-0 h-full w-full max-w-3xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 flex flex-col" aria-hidden="true">
    <div class="flex items-center justify-between px-6 py-5 border-b border-gray-200">
        <div>
            <h2 class="text-xl font-bold text-gray-900">Agenda de visitas</h2>
            <p class="text-sm text-gray-500 mt-0.5">Clique no horário: libera, trava de novo ou apaga. Horário com visita marcada não muda.</p>
        </div>
        <button type="button" data-csp-click="closeAgendaDrawer" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <div class="px-6 py-3 border-b border-gray-100 flex items-center justify-between">
        <button type="button" data-csp-click="agendaSemanaAnterior" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">Semana anterior</button>
        <p id="agenda-titulo" class="text-sm font-medium text-gray-800"></p>
        <button type="button" data-csp-click="agendaSemanaSeguinte" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">Próxima semana</button>
    </div>
    <div class="flex-1 overflow-auto px-4 py-4">
        <div id="agenda-grade" class="min-w-[40rem]"></div>
        <p class="mt-3 text-xs text-gray-500">Verde = liberado para a recepção. Vermelho = travado. Azul = visita já marcada.</p>
    </div>
</aside>

<script <?= \App\Core\CspPolitica::attrNonce() ?>>
var VISITA_CURSOS = <?= json_encode($cursosVisita, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var URL_VISITA_DADOS = <?= json_encode($urlVisitaDados, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var URL_VISITA_ATUALIZAR = <?= json_encode($urlVisitaAtualizar, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var URL_VISITA_CRIAR = <?= json_encode($urlSalvarVisitaCreate, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var URL_AGENDA = <?= json_encode($base . '/agenda', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var URL_LEAD = <?= json_encode($base . '/leads', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var URL_PROCESSO_RESUMO = <?= json_encode($urlProcessoResumo, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var URL_ENTRADA_FORMA = <?= json_encode($urlEntradaForma, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var URL_ENTRADA_PAGAR = <?= json_encode($urlEntradaPagar, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var URL_EXCLUIR_PROCESSO = <?= json_encode($base . '/{id}/excluir', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var CSRF_ESTEIRA = <?= json_encode($csrfKanban, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var PROCESSO_RESUMO_ID = null;
var ROTULOS_PAGAMENTO_ENTRADA = <?= json_encode([
    'nao_solicitado' => ['Não gerado', 'bg-gray-100 text-gray-600'],
    'aguardando'     => ['Aguardando pagamento', 'bg-yellow-100 text-yellow-800'],
    'pago'           => ['Pago', 'bg-green-100 text-green-700'],
    'dispensado'     => ['Dispensado', 'bg-gray-100 text-gray-600'],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var ROTULOS_FORMA_ENTRADA = <?= json_encode([
    'pix' => 'PIX',
    'cartao' => 'Cartão',
    'cartao_maquininha' => 'Cartão na maquininha',
    'cartao_link' => 'Link de pagamento',
    'boleto' => 'Boleto',
    'dinheiro' => 'Dinheiro',
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var ROTULOS_STATUS_ESTEIRA = <?= json_encode([
    'lead' => 'Lead',
    'visita_registrada' => 'Visita registrada',
    'aguardando_aprovacao' => 'Aguardando aprovação',
    'termo_enviado' => 'Termo enviado',
    'vaga_reservada' => 'Vaga reservada',
    'ficha_em_preenchimento' => 'Ficha em preenchimento',
    'pendencia_familia' => 'Pendência da família',
    'em_analise' => 'Em análise',
    'contrato_em_revisao' => 'Contrato em revisão',
    'contrato_enviado' => 'Contrato enviado',
    'assinado_familia' => 'Assinado pela família',
    'contrato_assinado' => 'Contrato assinado',
    'matricula_efetivada' => 'Matriculado',
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

function visitaSoDigitos(valor) {
    return String(valor || '').replace(/\D/g, '');
}
function visitaMascaraCpf(valor) {
    var d = visitaSoDigitos(valor).slice(0, 11);
    var out = d.slice(0, 3);
    if (d.length > 3) out += '.' + d.slice(3, 6);
    if (d.length > 6) out += '.' + d.slice(6, 9);
    if (d.length > 9) out += '-' + d.slice(9, 11);
    return out;
}
function visitaMascaraTelefone(valor) {
    var d = visitaSoDigitos(valor).slice(0, 11);
    if (!d) return '';
    if (d.length <= 2) return '(' + d;
    if (d.length <= 6) return '(' + d.slice(0, 2) + ') ' + d.slice(2);
    if (d.length <= 10) return '(' + d.slice(0, 2) + ') ' + d.slice(2, 6) + '-' + d.slice(6);
    return '(' + d.slice(0, 2) + ') ' + d.slice(2, 7) + '-' + d.slice(7);
}
function visitaAplicarMascaraCampo(input) {
    if (!input) return;
    var tipo = input.getAttribute('data-mascara') || '';
    var proximo = tipo === 'cpf' ? visitaMascaraCpf(input.value)
        : (tipo === 'telefone' ? visitaMascaraTelefone(input.value) : input.value);
    if (proximo !== input.value) input.value = proximo;
}
function visitaInitMascaras() {
    document.querySelectorAll('[data-mascara]').forEach(function (input) {
        if (input._visitaMascara) return;
        input._visitaMascara = true;
        input.addEventListener('input', function () { visitaAplicarMascaraCampo(input); });
        input.addEventListener('blur', function () { visitaAplicarMascaraCampo(input); });
        visitaAplicarMascaraCampo(input);
    });
}

function showVisitaDrawer() {
    document.getElementById('visitaDrawerBackdrop').classList.remove('hidden');
    var drawer = document.getElementById('visitaDrawer');
    drawer.classList.remove('translate-x-full');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    var primeiro = document.getElementById('visita_resp_nome');
    if (primeiro) setTimeout(function () { primeiro.focus(); }, 280);
}
function closeVisitaDrawer() {
    document.getElementById('visitaDrawerBackdrop').classList.add('hidden');
    var drawer = document.getElementById('visitaDrawer');
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
}
function visitaPreencherCursos(card) {
    var selCurso = card.querySelector('[data-filtro="curso"]');
    if (!selCurso) return;
    selCurso.innerHTML = '<option value="">Selecione</option>';
    (VISITA_CURSOS || []).forEach(function (curso) {
        var opt = document.createElement('option');
        opt.value = String(curso.id);
        opt.textContent = curso.nome;
        selCurso.appendChild(opt);
    });
    visitaLimparSerieTurma(card);
}
function visitaLimparSerieTurma(card) {
    var selSerie = card.querySelector('[data-filtro="serie"]');
    var selTurma = card.querySelector('[data-campo="turma_id"]');
    if (selSerie) {
        selSerie.innerHTML = '<option value="">Selecione o curso</option>';
        selSerie.disabled = true;
        selSerie.value = '';
    }
    if (selTurma) {
        selTurma.innerHTML = '<option value="">Selecione a série</option>';
        selTurma.disabled = true;
        selTurma.value = '';
    }
    visitaLimparBarrasVagas(card, visitaAnoId() ? 'Selecione o curso para ver as vagas.' : 'Selecione o ano letivo para ver as turmas.');
}
function visitaCursoDoCard(card) {
    var selCurso = card.querySelector('[data-filtro="curso"]');
    var cursoId = selCurso ? selCurso.value : '';
    for (var i = 0; i < (VISITA_CURSOS || []).length; i++) {
        if (String(VISITA_CURSOS[i].id) === String(cursoId)) return VISITA_CURSOS[i];
    }
    return null;
}
function visitaAnoId() {
    var el = document.getElementById('visita_ano_letivo_id');
    return el ? String(el.value || '') : '';
}
function visitaTurmaNoAno(turma) {
    var ano = visitaAnoId();
    if (!ano) return false;
    var tAno = turma && turma.ano_letivo_id != null ? String(turma.ano_letivo_id) : '';
    if (!tAno || tAno === '0') return true;
    return tAno === ano;
}
function visitaSeriesDoAno(curso) {
    var series = [];
    (curso && curso.series || []).forEach(function (serie) {
        var turmas = (serie.turmas || []).filter(visitaTurmaNoAno);
        if (!turmas.length) return;
        series.push({ id: serie.id, nome: serie.nome, turmas: turmas });
    });
    return series;
}
function visitaOnCursoChange(card) {
    var curso = visitaCursoDoCard(card);
    var selSerie = card.querySelector('[data-filtro="serie"]');
    var selTurma = card.querySelector('[data-campo="turma_id"]');
    if (!selSerie || !selTurma) return;
    selSerie.innerHTML = '<option value="">Selecione</option>';
    selTurma.innerHTML = '<option value="">Selecione a série</option>';
    selTurma.disabled = true;
    selTurma.value = '';
    if (!visitaAnoId()) {
        selSerie.disabled = true;
        visitaLimparBarrasVagas(card, 'Selecione o ano letivo para ver as turmas.');
        return;
    }
    visitaLimparBarrasVagas(card, 'Selecione a série para ver as vagas.');
    if (!curso) {
        selSerie.disabled = true;
        return;
    }
    var series = visitaSeriesDoAno(curso);
    if (!series.length) {
        selSerie.disabled = true;
        visitaLimparBarrasVagas(card, 'Nenhuma turma neste ano letivo.');
        return;
    }
    selSerie.disabled = false;
    series.forEach(function (serie) {
        var opt = document.createElement('option');
        opt.value = String(serie.id);
        opt.textContent = serie.nome;
        selSerie.appendChild(opt);
    });
}
function visitaOnSerieChange(card) {
    var curso = visitaCursoDoCard(card);
    var selSerie = card.querySelector('[data-filtro="serie"]');
    var selTurma = card.querySelector('[data-campo="turma_id"]');
    if (!selSerie || !selTurma) return;
    selTurma.innerHTML = '<option value="">Selecione</option>';
    selTurma.value = '';
    if (!visitaAnoId()) {
        selTurma.disabled = true;
        visitaLimparBarrasVagas(card, 'Selecione o ano letivo para ver as turmas.');
        return;
    }
    if (!curso || !selSerie.value) {
        selTurma.disabled = true;
        visitaLimparBarrasVagas(card, 'Selecione a série para ver as vagas.');
        return;
    }
    var serie = null;
    var seriesAno = visitaSeriesDoAno(curso);
    for (var i = 0; i < seriesAno.length; i++) {
        if (String(seriesAno[i].id) === String(selSerie.value)) {
            serie = seriesAno[i];
            break;
        }
    }
    if (!serie) {
        selTurma.disabled = true;
        visitaLimparBarrasVagas(card, 'Nenhuma turma nesta série.');
        return;
    }
    selTurma.disabled = false;
    (serie.turmas || []).forEach(function (turma) {
        var opt = document.createElement('option');
        opt.value = String(turma.id);
        opt.textContent = turma.nome;
        selTurma.appendChild(opt);
    });
    visitaMontarBarrasVagas(card, serie.turmas || []);
}
function visitaPct(parte, total) {
    var n = Number(parte);
    var t = Number(total);
    if (!isFinite(n) || !isFinite(t) || t <= 0) return 0;
    return Math.max(0, Math.min(100, Math.round((n / t) * 100)));
}
function visitaMontarBarrasVagas(card, turmas) {
    var lista = card.querySelector('[data-vagas-lista]');
    var sel = card.querySelector('[data-campo="turma_id"]');
    if (!lista) return;
    lista.innerHTML = '';
    if (!turmas.length) {
        lista.innerHTML = '<p class="text-sm text-gray-400">Nenhuma turma nesta série.</p>';
        return;
    }
    turmas.forEach(function (turma) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.setAttribute('data-turma-id', String(turma.id));
        btn.className = 'w-full text-left rounded-lg border border-gray-200 bg-white px-3 py-2 hover:border-gray-300';
        var total = Number(turma.total);
        var livres = Number(turma.restantes);
        var ocupadas = isFinite(total) && isFinite(livres) ? Math.max(0, total - livres) : Number(turma.ocupadas);
        var barra = '';
        var legenda = '';
        if (turma.ilimitado || !isFinite(total) || total <= 0) {
            barra = '<div style="display:flex;height:8px;border-radius:999px;overflow:hidden;background:#dcfce7"><div style="width:100%;background:#22c55e"></div></div>';
            legenda = 'Vagas livres';
        } else {
            var pctOcup = visitaPct(ocupadas, total);
            var pctLivre = Math.max(0, 100 - pctOcup);
            barra = '<div style="display:flex;height:8px;border-radius:999px;overflow:hidden;background:#e5e7eb">'
                + '<div style="width:' + pctOcup + '%;background:#ef4444"></div>'
                + '<div style="width:' + pctLivre + '%;background:#22c55e"></div>'
                + '</div>';
            legenda = ocupadas + ' ocupadas · ' + (isFinite(livres) ? livres : 0) + ' livres';
        }
        btn.innerHTML = '<div class="flex items-center justify-between gap-3 mb-1.5">'
            + '<span class="text-sm font-medium text-gray-800"></span>'
            + '<span class="text-xs text-gray-500 whitespace-nowrap"></span>'
            + '</div>' + barra;
        btn.querySelector('span').textContent = turma.nome || 'Turma';
        btn.querySelectorAll('span')[1].textContent = legenda;
        btn.addEventListener('click', function () {
            if (sel) sel.value = String(turma.id);
            visitaMarcarTurmaAtiva(card);
        });
        lista.appendChild(btn);
    });
    visitaMarcarTurmaAtiva(card);
}
function visitaMarcarTurmaAtiva(card) {
    var sel = card.querySelector('[data-campo="turma_id"]');
    var atual = sel ? String(sel.value || '') : '';
    card.querySelectorAll('[data-turma-id]').forEach(function (btn) {
        var ativo = atual !== '' && btn.getAttribute('data-turma-id') === atual;
        btn.classList.toggle('border-green-500', ativo);
        btn.classList.toggle('ring-1', ativo);
        btn.classList.toggle('ring-green-200', ativo);
        btn.classList.toggle('bg-green-50', ativo);
        btn.classList.toggle('border-gray-200', !ativo);
        btn.classList.toggle('bg-white', !ativo);
    });
}
function visitaTurmaSelecionada(card) {
    var curso = visitaCursoDoCard(card);
    var selSerie = card.querySelector('[data-filtro="serie"]');
    var selTurma = card.querySelector('[data-campo="turma_id"]');
    if (!curso || !selSerie || !selTurma || !selTurma.value) return null;
    var serie = null;
    var seriesAno = visitaSeriesDoAno(curso);
    for (var i = 0; i < seriesAno.length; i++) {
        if (String(seriesAno[i].id) === String(selSerie.value)) {
            serie = seriesAno[i];
            break;
        }
    }
    if (!serie) return null;
    for (var j = 0; j < (serie.turmas || []).length; j++) {
        if (String(serie.turmas[j].id) === String(selTurma.value)) return serie.turmas[j];
    }
    return null;
}
function visitaLimparBarrasVagas(card, texto) {
    var lista = card.querySelector('[data-vagas-lista]');
    if (!lista) return;
    lista.innerHTML = '<p class="text-sm text-gray-400"></p>';
    lista.querySelector('p').textContent = texto;
}
function visitaAtualizarAvisoVagas(card) {
    var aviso = card.querySelector('[data-vagas-aviso]');
    if (!aviso) return;
    var turma = visitaTurmaSelecionada(card);
    aviso.classList.remove('text-green-700', 'text-amber-700', 'text-red-700', 'text-gray-500');
    if (!turma) {
        aviso.textContent = '';
        aviso.classList.add('hidden');
        return;
    }
    var rotulo = visitaRotuloVagas(turma);
    if (!rotulo) {
        aviso.textContent = '';
        aviso.classList.add('hidden');
        return;
    }
    if (turma.ilimitado) {
        aviso.textContent = 'Vagas livres nesta turma.';
        aviso.classList.add('text-gray-500');
    } else if (turma.lotada || Number(turma.restantes) <= 0) {
        aviso.textContent = 'Sem vagas nesta turma.';
        aviso.classList.add('text-red-700');
    } else if (Number(turma.restantes) <= 3) {
        aviso.textContent = rotulo + ' disponíveis.';
        aviso.classList.add('text-amber-700');
    } else {
        aviso.textContent = rotulo + ' disponíveis.';
        aviso.classList.add('text-green-700');
    }
    aviso.classList.remove('hidden');
}
function visitaReindexAlunos() {
    var cards = document.querySelectorAll('#visita-alunos [data-aluno-card]');
    cards.forEach(function (card, idx) {
        card.querySelector('[data-aluno-titulo]').textContent = 'Filho ' + (idx + 1);
        var rem = card.querySelector('[data-aluno-remover]');
        if (rem) rem.classList.toggle('hidden', cards.length < 2);
        ['nome', 'data_nasc', 'turma_id', 'escola_origem', 'serie_id'].forEach(function (campo) {
            var el = card.querySelector('[data-campo="' + campo + '"]');
            if (el) el.name = 'alunos[' + idx + '][' + campo + ']';
        });
    });
    visitaSincronizarAcordos();
}
function visitaAdicionarAluno() {
    var tpl = document.getElementById('visita-aluno-template');
    var host = document.getElementById('visita-alunos');
    if (!tpl || !host) return;
    var node = tpl.content.cloneNode(true);
    var card = node.querySelector('[data-aluno-card]');
    host.appendChild(node);
    if (card) visitaPreencherCursos(card);
    visitaReindexAlunos();
}
function visitaRemoverAluno(ev) {
    var btn = ev && ev.target ? ev.target.closest('[data-aluno-remover]') : null;
    var card = btn ? btn.closest('[data-aluno-card]') : null;
    if (!card) return;
    var host = document.getElementById('visita-alunos');
    if (host && host.querySelectorAll('[data-aluno-card]').length <= 1) return;
    card.remove();
    visitaReindexAlunos();
}
function visitaBrl(v) {
    var n = Number(v || 0);
    return 'R$ ' + n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function visitaEscHtml(s) {
    return String(s == null ? '' : s)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}
var visitaResumoEstado = { bruto: 0, parcelas: 12 };
var visitaEntradaEstado = { total: 0, parcelas: [], ativo: false, item: null };
var visitaEntradaRaizAtual = null;
function visitaEntradaUsar(neg) {
    if (!neg) return visitaEntradaEstado;
    if (!neg._entrada) neg._entrada = { total: 0, parcelas: [], ativo: false, item: null };
    visitaEntradaEstado = neg._entrada;
    visitaEntradaRaizAtual = neg;
    return visitaEntradaEstado;
}
function visitaEntradaEl(sel) {
    return visitaEntradaRaizAtual ? visitaEntradaRaizAtual.querySelector(sel) : null;
}

function visitaEntradaMesNome(m) {
    if (m === 0 || m === '0') return 'Entrada';
    var nomes = ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
    return nomes[m] || String(m || '');
}
function visitaEntradaArred(n) {
    return Math.round((Number(n) || 0) * 100) / 100;
}
function visitaEntradaExtrairDoPlano(planItems) {
    var items = planItems || [];
    var mat = null;
    var menComEntrada = null;
    items.forEach(function (i) {
        if ((i.categoria || '') === 'matricula' && !mat) mat = i;
        if ((i.categoria || '') === 'mensalidade' && !menComEntrada) {
            var temValor = (Number(i.valor_entrada) || 0) > 0 || (Number(i.valor_cobrado_reserva) || 0) > 0;
            var temQtd = (parseInt(i.entrada_num_parcelas, 10) || 0) > 0;
            if (temValor || temQtd) menComEntrada = i;
        }
    });
    // 12x mensalidade sem valor/qtd de entrada no plano = sem 13ª/entrada na visita.
    var item = mat || menComEntrada;
    if (!item) return { total: 0, sugestao: null, origem: null };
    var total = 0;
    var n = 0;
    if (mat) {
        total = Number(item.valor_base) || Number(item.valor_cobrado_reserva) || Number(item.valor_entrada) || 0;
        n = parseInt(item.entrada_num_parcelas || item.num_parcelas || 0, 10) || 0;
    } else {
        total = Number(item.valor_entrada) || Number(item.valor_cobrado_reserva) || 0;
        n = parseInt(item.entrada_num_parcelas || 0, 10) || 0;
    }
    total = visitaEntradaArred(total);
    if (!(total > 0)) return { total: 0, sugestao: null, origem: null };
    var mesI = parseInt(item.entrada_mes_inicio || (mat ? item.mes_inicio : 0), 10) || 0;
    var mesF = parseInt(item.entrada_mes_fim || (mat ? item.mes_fim : mesI), 10) || mesI;
    var meses = Array.isArray(item.entrada_meses) ? item.entrada_meses.slice() : [];
    return {
        total: total,
        sugestao: { n: n > 0 ? n : 1, mesI: mesI || 11, mesF: mesF || 12, meses: meses, item: item },
        origem: mat ? 'matricula' : 'mensalidade_entrada'
    };
}
function visitaEntradaNormalizarData(raw) {
    var s = String(raw || '');
    return /^\d{4}-\d{2}-\d{2}$/.test(s) ? s : '';
}
function visitaEntradaDataDoMes(mes, item) {
    mes = parseInt(mes, 10);
    if (!(mes >= 1 && mes <= 12)) return '';
    var dia = parseInt(item && item.dia_vencimento, 10);
    if (!(dia >= 1 && dia <= 31)) dia = 5;
    var ano = parseInt(item && item.ano_letivo, 10);
    if (!(ano >= 2000 && ano <= 2100)) ano = new Date().getFullYear();
    if (item && item.ano_cobranca === 'ano_anterior') ano -= 1;
    var dt = new Date(ano, mes - 1, dia);
    if (dt.getMonth() !== mes - 1) dt = new Date(ano, mes, 0);
    var mm = String(dt.getMonth() + 1);
    var dd = String(dt.getDate());
    if (mm.length < 2) mm = '0' + mm;
    if (dd.length < 2) dd = '0' + dd;
    return dt.getFullYear() + '-' + mm + '-' + dd;
}
function visitaEntradaMesDaData(iso) {
    var s = visitaEntradaNormalizarData(iso);
    if (!s) return 0;
    var mes = parseInt(s.slice(5, 7), 10);
    return (mes >= 1 && mes <= 12) ? mes : 0;
}
function visitaEntradaMontarPadrao(total, sugestao) {
    total = visitaEntradaArred(total);
    if (total <= 0) return [];
    var n = sugestao && sugestao.n > 0 ? Math.min(13, sugestao.n) : 1;
    var item = sugestao && sugestao.item ? sugestao.item : null;
    var meses = (sugestao && Array.isArray(sugestao.meses) && sugestao.meses.length)
        ? sugestao.meses.slice(0, n)
        : null;
    if (!meses) {
        meses = [0];
        if (n >= 13) {
            for (var mi = 1; mi <= 12; mi++) meses.push(mi);
        } else if (n > 1) {
            var mesI = (sugestao && sugestao.mesI > 0) ? sugestao.mesI : 1;
            var mesF = (sugestao && sugestao.mesF > 0) ? sugestao.mesF : mesI;
            for (var i = 1; i < n; i++) {
                var span = Math.max(1, mesF - mesI);
                meses.push(Math.min(12, mesI + Math.round((i - 1) * (span / Math.max(1, n - 2 || 1)))));
            }
        }
    }
    while (meses.length < n) meses.push(meses.length === 0 ? 0 : Math.min(12, (meses[meses.length - 1] || 0) + 1));
    meses = meses.slice(0, n);

    function linha(pct, val, mesNum) {
        var m = parseInt(mesNum, 10) || 0;
        if (!(m >= 1 && m <= 12)) m = 0;
        return {
            percentual: pct,
            valor: val,
            mes: m,
            vencimento: visitaEntradaDataDoMes(m, item),
            na_reserva: m === 0
        };
    }
    if (n <= 1) {
        return [linha(100, total, meses[0])];
    }
    var pctBase = visitaEntradaArred(100 / n);
    var rows = [];
    var somaPct = 0;
    var somaVal = 0;
    for (var j = 0; j < n; j++) {
        var pct = (j === n - 1) ? visitaEntradaArred(100 - somaPct) : pctBase;
        var val = (j === n - 1) ? visitaEntradaArred(total - somaVal) : visitaEntradaArred(total * (pct / 100));
        somaPct = visitaEntradaArred(somaPct + pct);
        somaVal = visitaEntradaArred(somaVal + val);
        rows.push(linha(pct, val, meses[j]));
    }
    if (!rows.some(function (p) { return p.na_reserva; }) && rows[0] && !rows[0].vencimento) {
        rows[0].na_reserva = true;
    }
    return rows;
}
function visitaEntradaSyncHidden() {
    var el = visitaEntradaEl('.visita-entrada-json');
    if (!el) return;
    el.value = JSON.stringify({
        total: visitaEntradaEstado.total,
        parcelas: (visitaEntradaEstado.parcelas || []).map(function (p, idx) {
            return {
                ordem: idx + 1,
                percentual: visitaEntradaArred(p.percentual),
                valor: visitaEntradaArred(p.valor),
                mes: visitaEntradaMesDaData(p.vencimento) || (parseInt(p.mes, 10) || null),
                vencimento: visitaEntradaNormalizarData(p.vencimento) || null,
                na_reserva: !!p.na_reserva
            };
        })
    });
}
function visitaEntradaAtualizarSoma() {
    var somaPct = 0;
    var somaVal = 0;
    (visitaEntradaEstado.parcelas || []).forEach(function (p) {
        somaPct += Number(p.percentual) || 0;
        somaVal += Number(p.valor) || 0;
    });
    somaPct = visitaEntradaArred(somaPct);
    somaVal = visitaEntradaArred(somaVal);
    var el = visitaEntradaEl('.visita-entrada-soma');
    if (el) {
        var ok = Math.abs(somaPct - 100) < 0.05 || Math.abs(somaVal - visitaEntradaEstado.total) < 0.05;
        el.textContent = 'Soma: ' + somaPct.toLocaleString('pt-BR', { maximumFractionDigits: 2 }) + '% · ' + visitaBrl(somaVal);
        el.classList.toggle('text-red-600', !ok && visitaEntradaEstado.total > 0);
        el.classList.toggle('text-gray-600', ok || visitaEntradaEstado.total <= 0);
    }
    visitaEntradaSyncHidden();
}
function visitaEntradaFormatTotalInput(n) {
    return Number(n || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function visitaEntradaParseMoeda(raw) {
    var s = String(raw || '').replace(/\./g, '').replace(',', '.');
    return visitaEntradaArred(parseFloat(s) || 0);
}
function visitaEntradaRedistribuir(n) {
    n = Math.max(1, Math.min(13, parseInt(n, 10) || 1));
    var anteriores = (visitaEntradaEstado.parcelas || []).slice();
    var meses = anteriores.map(function (p) {
        return visitaEntradaMesDaData(p.vencimento) || (parseInt(p.mes, 10) || 0);
    });
    while (meses.length < n) {
        var ultimo = meses.length ? (parseInt(meses[meses.length - 1], 10) || 0) : 0;
        meses.push(ultimo >= 1 && ultimo < 12 ? ultimo + 1 : 0);
    }
    meses = meses.slice(0, n);
    var novas = visitaEntradaMontarPadrao(visitaEntradaEstado.total, {
        n: n,
        meses: meses,
        item: visitaEntradaEstado.item || null
    });
    novas.forEach(function (p, i) {
        if (!anteriores[i]) return;
        var venc = visitaEntradaNormalizarData(anteriores[i].vencimento);
        if (venc) {
            p.vencimento = venc;
            p.mes = visitaEntradaMesDaData(venc);
        }
        p.na_reserva = !!anteriores[i].na_reserva;
    });
    visitaEntradaEstado.parcelas = novas;
    visitaEntradaRender();
}
function visitaEntradaRender() {
    var box = visitaEntradaEl('.visita-entrada-box');
    var body = visitaEntradaEl('.visita-entrada-body');
    var totInp = visitaEntradaEl('.visita-entrada-total');
    var qtdInp = visitaEntradaEl('.visita-entrada-qtd');
    if (!box || !body) return;
    if (!(visitaEntradaEstado.ativo)) {
        box.classList.add('hidden');
        body.innerHTML = '';
        visitaEntradaSyncHidden();
        return;
    }
    box.classList.remove('hidden');
    if (totInp && document.activeElement !== totInp) {
        totInp.value = visitaEntradaEstado.total > 0 ? visitaEntradaFormatTotalInput(visitaEntradaEstado.total) : '';
    }
    if (qtdInp && document.activeElement !== qtdInp) {
        qtdInp.value = String(Math.max(1, (visitaEntradaEstado.parcelas || []).length || 1));
    }
    if (!(visitaEntradaEstado.parcelas || []).length) {
        visitaEntradaEstado.parcelas = [{ percentual: 0, valor: 0, mes: 0, vencimento: '', na_reserva: true }];
    }
    body.innerHTML = '';
    (visitaEntradaEstado.parcelas || []).forEach(function (p, idx) {
        var tr = document.createElement('tr');
        tr.className = 'border-t border-indigo-100/80';
        tr.innerHTML =
            '<td class="py-2 pr-2 text-gray-500">' + (idx + 1) + '</td>'
            + '<td class="py-2 pr-2"><input type="number" min="0" max="100" step="0.01" data-ent-campo="percentual" data-ent-idx="' + idx + '" value="' + (p.percentual || 0) + '" class="w-20 border border-gray-300 rounded-lg px-2 py-1 text-sm bg-white"></td>'
            + '<td class="py-2 pr-2"><input type="text" data-ent-campo="valor" data-ent-idx="' + idx + '" value="' + Number(p.valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '" class="w-28 border border-gray-300 rounded-lg px-2 py-1 text-sm bg-white"></td>'
            + '<td class="py-2 pr-2"><input type="date" data-ent-campo="vencimento" data-ent-idx="' + idx + '" value="' + visitaEntradaNormalizarData(p.vencimento) + '" class="border border-gray-300 rounded-lg px-2 py-1 text-sm bg-white"></td>'
            + '<td class="py-2 pr-2"><label class="inline-flex items-center gap-1.5 text-xs text-gray-700"><input type="radio" name="' + visitaEscHtml((visitaEntradaRaizAtual && visitaEntradaRaizAtual.getAttribute('data-radio')) || 'visita_entrada_na_reserva') + '" data-ent-campo="na_reserva" data-ent-idx="' + idx + '" ' + (p.na_reserva ? 'checked' : '') + '> Nesta visita</label></td>'
            + '<td class="py-2 text-right">' + (visitaEntradaEstado.parcelas.length > 1
                ? '<button type="button" class="text-red-600 hover:text-red-800 text-xs" data-csp-click="visitaEntradaRemoverParcela" data-csp-pass="el" data-csp-arg="' + idx + '">Remover</button>'
                : '') + '</td>';
        body.appendChild(tr);
    });
    visitaEntradaAtualizarSoma();
}
function visitaEntradaAplicarDoPlano(planItems, parcelasSalvas) {
    var info = visitaEntradaExtrairDoPlano(planItems);
    visitaEntradaEstado.item = info.sugestao && info.sugestao.item ? info.sugestao.item : null;
    var cardEntrada = visitaEntradaRaizAtual ? visitaEntradaRaizAtual.closest('.visita-plano-bloco') : null;
    var cardPlano = cardEntrada ? cardEntrada.querySelector('.visita-plan-card') : null;
    var permiteEntrada = !cardPlano || cardPlano.getAttribute('data-tem-entrada') !== '0';
    visitaEntradaEstado.ativo = permiteEntrada && !!(info.origem || (info.total > 0) || (parcelasSalvas && parcelasSalvas.length));
    if (!visitaEntradaEstado.ativo) {
        visitaEntradaEstado.total = 0;
        visitaEntradaEstado.parcelas = [];
        visitaEntradaRender();
        return;
    }
    if (parcelasSalvas && parcelasSalvas.length) {
        var somaSalva = 0;
        visitaEntradaEstado.parcelas = parcelasSalvas.map(function (p, idx) {
            var val = visitaEntradaArred(p.valor);
            somaSalva += val;
            var venc = visitaEntradaNormalizarData(p.vencimento);
            var mes = parseInt(p.mes, 10) || 0;
            if (!venc && mes >= 1 && mes <= 12) {
                venc = visitaEntradaDataDoMes(mes, info.sugestao && info.sugestao.item);
            }
            if (venc) mes = visitaEntradaMesDaData(venc);
            return {
                percentual: visitaEntradaArred(p.percentual),
                valor: val,
                mes: mes,
                vencimento: venc,
                na_reserva: p.na_reserva === true
            };
        });
        visitaEntradaEstado.total = info.total > 0 ? info.total : visitaEntradaArred(somaSalva);
    } else {
        visitaEntradaEstado.total = info.total;
        visitaEntradaEstado.parcelas = visitaEntradaMontarPadrao(info.total, info.sugestao);
    }
    visitaEntradaRender();
}
function visitaEntradaAdicionarParcela(el) {
    var neg = (el && el.closest) ? el.closest('.visita-negociacao') : visitaEntradaRaizAtual;
    if (neg) visitaEntradaUsar(neg);
    if (!visitaEntradaEstado.ativo) return;
    if ((visitaEntradaEstado.parcelas || []).length >= 13) return;
    visitaEntradaEstado.parcelas.push({
        percentual: 0,
        valor: 0,
        mes: 0,
        vencimento: '',
        na_reserva: false
    });
    visitaEntradaRender();
}
function visitaEntradaAplicarNovoTotal(novoTotal) {
    visitaEntradaEstado.total = visitaEntradaArred(novoTotal);
    var anteriores = visitaEntradaEstado.parcelas || [];
    var n = Math.max(1, anteriores.length || 1);
    var meses = anteriores.map(function (p) {
        return visitaEntradaMesDaData(p.vencimento) || (parseInt(p.mes, 10) || 0);
    });
    var novas = visitaEntradaMontarPadrao(visitaEntradaEstado.total, {
        n: n, meses: meses, mesI: 11, mesF: 12, item: visitaEntradaEstado.item || null
    });
    novas.forEach(function (p, i) {
        if (!anteriores[i]) return;
        var venc = visitaEntradaNormalizarData(anteriores[i].vencimento);
        if (venc) {
            p.vencimento = venc;
            p.mes = visitaEntradaMesDaData(venc);
        }
        p.na_reserva = !!anteriores[i].na_reserva;
    });
    visitaEntradaEstado.parcelas = novas;
    visitaEntradaRender();
}
document.addEventListener('change', function (ev) {
    var t = ev.target;
    if (!t || !t.classList) return;
    if (t.classList.contains('visita-entrada-total')) {
        var negTotal = t.closest('.visita-negociacao');
        if (negTotal) visitaEntradaUsar(negTotal);
        visitaEntradaAplicarNovoTotal(visitaEntradaParseMoeda(t.value));
        return;
    }
    if (t.classList.contains('visita-entrada-qtd')) {
        var negQtd = t.closest('.visita-negociacao');
        if (negQtd) visitaEntradaUsar(negQtd);
        visitaEntradaRedistribuir(t.value);
    }
});
document.addEventListener('blur', function (ev) {
    var t = ev.target;
    if (!t || !t.classList || !t.classList.contains('visita-entrada-total')) return;
    var negBlur = t.closest('.visita-negociacao');
    if (negBlur) visitaEntradaUsar(negBlur);
    visitaEntradaAplicarNovoTotal(visitaEntradaParseMoeda(t.value));
}, true);
function visitaEntradaRecalcularDemais(idxEditado) {
    var parcelas = visitaEntradaEstado.parcelas || [];
    var editada = parcelas[idxEditado];
    if (!editada || parcelas.length < 2) return;
    var total = visitaEntradaEstado.total || 0;
    var pctFixo = Math.max(0, Math.min(100, Number(editada.percentual) || 0));
    editada.percentual = visitaEntradaArred(pctFixo);
    editada.valor = total > 0 ? visitaEntradaArred(total * (editada.percentual / 100)) : 0;
    var outros = [];
    parcelas.forEach(function (_, i) { if (i !== idxEditado) outros.push(i); });
    var restoPct = visitaEntradaArred(100 - editada.percentual);
    var restoVal = visitaEntradaArred(total - editada.valor);
    var cada = outros.length ? visitaEntradaArred(restoPct / outros.length) : 0;
    var somaPct = 0;
    var somaVal = 0;
    outros.forEach(function (i, k) {
        var ultimo = k === outros.length - 1;
        var pct = ultimo ? visitaEntradaArred(restoPct - somaPct) : cada;
        var val = ultimo ? visitaEntradaArred(restoVal - somaVal) : visitaEntradaArred(total * (pct / 100));
        if (pct < 0) pct = 0;
        if (val < 0) val = 0;
        somaPct = visitaEntradaArred(somaPct + pct);
        somaVal = visitaEntradaArred(somaVal + val);
        parcelas[i].percentual = pct;
        parcelas[i].valor = val;
        var pctInput = document.querySelector('[data-ent-campo="percentual"][data-ent-idx="' + i + '"]');
        var valorInput = document.querySelector('[data-ent-campo="valor"][data-ent-idx="' + i + '"]');
        if (pctInput) pctInput.value = String(pct);
        if (valorInput) {
            valorInput.value = val.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
    });
    var valorEditado = document.querySelector('[data-ent-campo="valor"][data-ent-idx="' + idxEditado + '"]');
    if (valorEditado && document.activeElement !== valorEditado) {
        valorEditado.value = editada.valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    var pctEditado = document.querySelector('[data-ent-campo="percentual"][data-ent-idx="' + idxEditado + '"]');
    if (pctEditado && document.activeElement !== pctEditado) {
        pctEditado.value = String(editada.percentual);
    }
}
function visitaEntradaRemoverParcela(elOuIdx) {
    var idx;
    if (elOuIdx && elOuIdx.closest) {
        var negRem = elOuIdx.closest('.visita-negociacao');
        if (negRem) visitaEntradaUsar(negRem);
        idx = parseInt(elOuIdx.getAttribute('data-csp-arg'), 10);
    } else {
        idx = parseInt(elOuIdx, 10);
    }
    if (!visitaEntradaEstado.parcelas || visitaEntradaEstado.parcelas.length <= 1) return;
    visitaEntradaEstado.parcelas.splice(idx, 1);
    if (!visitaEntradaEstado.parcelas.some(function (p) { return p.na_reserva; })) {
        visitaEntradaEstado.parcelas[0].na_reserva = true;
    }
    visitaEntradaRender();
}
document.addEventListener('input', function (ev) {
    var t = ev.target;
    if (!t || !t.getAttribute) return;
    if (t.getAttribute('data-campo') === 'nome') {
        visitaSincronizarAcordos();
    }
    var negInput = t.closest ? t.closest('.visita-negociacao') : null;
    if (negInput) visitaEntradaUsar(negInput);
    var campo = t.getAttribute('data-ent-campo');
    if (!campo) return;
    var idx = parseInt(t.getAttribute('data-ent-idx'), 10);
    var p = visitaEntradaEstado.parcelas[idx];
    if (!p) return;
    var total = visitaEntradaEstado.total || 0;
    if (campo === 'percentual') {
        p.percentual = Math.max(0, Math.min(100, parseFloat(t.value) || 0));
        p.valor = visitaEntradaArred(total * (p.percentual / 100));
        visitaEntradaRecalcularDemais(idx);
    } else if (campo === 'valor') {
        var raw = String(t.value || '').replace(/\./g, '').replace(',', '.');
        p.valor = visitaEntradaArred(parseFloat(raw) || 0);
        p.percentual = total > 0 ? visitaEntradaArred((p.valor / total) * 100) : 0;
        visitaEntradaRecalcularDemais(idx);
    } else if (campo === 'vencimento') {
        p.vencimento = visitaEntradaNormalizarData(t.value);
        p.mes = visitaEntradaMesDaData(p.vencimento);
    }
    visitaEntradaAtualizarSoma();
});
document.addEventListener('change', function (ev) {
    var t = ev.target;
    if (!t || !t.getAttribute) return;
    var negChange = t.closest ? t.closest('.visita-negociacao') : null;
    if (negChange) visitaEntradaUsar(negChange);
    var campo = t.getAttribute('data-ent-campo');
    if (campo === 'vencimento') {
        var idxData = parseInt(t.getAttribute('data-ent-idx'), 10);
        var pData = visitaEntradaEstado.parcelas[idxData];
        if (pData) {
            pData.vencimento = visitaEntradaNormalizarData(t.value);
            pData.mes = visitaEntradaMesDaData(pData.vencimento);
            visitaEntradaSyncHidden();
        }
        return;
    }
    if (campo !== 'na_reserva') return;
    var idx = parseInt(t.getAttribute('data-ent-idx'), 10);
    (visitaEntradaEstado.parcelas || []).forEach(function (p, i) {
        p.na_reserva = i === idx;
    });
    visitaEntradaSyncHidden();
});

function visitaCollectDescontos() {
    var list = [];
    document.querySelectorAll('.visita-desconto-check:checked').forEach(function (el) {
        list.push({
            nome: el.getAttribute('data-nome') || 'Desconto',
            calculo: el.getAttribute('data-calculo') || 'percentual',
            valor: parseFloat(el.getAttribute('data-valor') || '0') || 0
        });
    });
    return list;
}
function visitaCalcCascata(bruto, descontos) {
    var saldo = Math.max(0, bruto);
    var totalDesc = 0;
    var linhas = [];
    descontos.forEach(function (d) {
        var aplicado = 0;
        if (d.calculo === 'percentual') {
            var pct = Math.max(0, Math.min(100, d.valor));
            aplicado = Math.round(saldo * (pct / 100) * 100) / 100;
        } else {
            aplicado = Math.round(Math.max(0, Math.min(d.valor, saldo)) * 100) / 100;
        }
        aplicado = Math.max(0, Math.min(aplicado, saldo));
        saldo = Math.max(0, Math.round((saldo - aplicado) * 100) / 100);
        totalDesc += aplicado;
        linhas.push({
            nome: d.nome,
            regra: d.calculo === 'percentual' ? (d.valor + '%') : visitaBrl(d.valor),
            aplicado: aplicado,
            saldo: saldo
        });
    });
    return { liquido: saldo, desconto: totalDesc, linhas: linhas };
}
function visitaAtualizarResumo() {
    var liquido = 0;
    var desc = 0;
    var planos = 0;
    document.querySelectorAll('#visita-acordos .visita-plano-bloco').forEach(function (bloco) {
        var chk = bloco.querySelector('.visita-plano-check');
        if (!chk || !chk.checked) return;
        var card = bloco.querySelector('.visita-plan-card');
        var total = parseFloat((card && card.dataset.total) || '0') || 0;
        var descontos = [];
        bloco.querySelectorAll('.visita-desconto-check:checked').forEach(function (el) {
            descontos.push({
                nome: el.getAttribute('data-nome') || 'Desconto',
                calculo: el.getAttribute('data-calculo') || 'percentual',
                valor: parseFloat(el.getAttribute('data-valor') || '0') || 0
            });
        });
        var tot = visitaCalcCascata(total, descontos);
        liquido += tot.liquido;
        desc += tot.desconto;
        planos += 1;
    });
    var nFilhos = document.querySelectorAll('#visita-acordos [data-acordo]').length;
    var elLiq = document.getElementById('visita-pv-liquido');
    var elParc = document.getElementById('visita-pv-parcelas');
    var elDescTot = document.getElementById('visita-pv-desconto-total');
    if (elLiq) elLiq.textContent = visitaBrl(liquido);
    if (elParc) {
        elParc.textContent = planos > 0
            ? (planos + (planos === 1 ? ' plano' : ' planos') + (nFilhos > 1 ? (' · ' + nFilhos + ' filhos') : ''))
            : '—';
    }
    if (elDescTot) {
        elDescTot.textContent = desc > 0 ? ('− ' + visitaBrl(desc)) : '';
        elDescTot.classList.toggle('hidden', !(desc > 0));
        var sep = elDescTot.previousElementSibling;
        if (sep && sep.classList.contains('text-gray-400')) {
            sep.classList.toggle('hidden', !(desc > 0));
        }
    }
}
function visitaSyncDiscountCard(card) {
    var chk = card ? card.querySelector('.visita-desconto-check') : null;
    if (!chk || !card) return;
    if (chk.checked) {
        card.classList.add('border-green-500', 'bg-green-50');
        card.classList.remove('border-gray-200');
    } else {
        card.classList.remove('border-green-500', 'bg-green-50');
        card.classList.add('border-gray-200');
    }
}
function visitaAplicarSelecaoPlano(bloco) {
    if (!bloco) return;
    var card = bloco.querySelector('.visita-plan-card');
    var chk = bloco.querySelector('.visita-plano-check');
    var neg = bloco.querySelector('.visita-negociacao');
    var on = !!(chk && chk.checked);
    if (card) {
        card.classList.toggle('border-green-500', on);
        card.classList.toggle('bg-green-50', on);
        card.classList.toggle('border-gray-200', !on);
    }
    if (neg) neg.classList.toggle('hidden', !on);
    if (!on || !neg || !card) {
        visitaAtualizarResumo();
        return;
    }
    visitaEntradaUsar(neg);
    if (neg.getAttribute('data-aplicado') === '1' && !bloco._entradaSalva) {
        visitaAtualizarResumo();
        return;
    }
    var detail = neg.querySelector('.visita-plan-detail');
    var itemsEl = neg.querySelector('.visita-plan-detail-items');
    var totalEl = neg.querySelector('.visita-plan-detail-total');
    var total = parseFloat(card.dataset.total || '0');
    var parcelas = parseInt(card.dataset.numParcelas || '12', 10) || 12;
    visitaResumoEstado.bruto = total;
    visitaResumoEstado.parcelas = parcelas;
    if (detail && itemsEl && card.dataset.planItems) {
        try {
            var planItems = JSON.parse(card.dataset.planItems);
            itemsEl.innerHTML = (planItems || []).map(function (i) {
                var label = i.descricao || i.categoria_label || i.categoria || 'Item';
                var parc = parseInt(i.num_parcelas || 1, 10);
                var extra = '';
                var entrada = (i.valor_entrada != null && Number(i.valor_entrada) > 0)
                    ? Number(i.valor_entrada)
                    : (i.valor_cobrado_reserva != null ? Number(i.valor_cobrado_reserva) : null);
                var temEntradaCfg = entrada != null && entrada > 0;
                if ((i.categoria || '') === 'matricula' || temEntradaCfg) {
                    var mesI = parseInt(i.entrada_mes_inicio || i.mes_inicio || 0, 10);
                    var mesF = parseInt(i.entrada_mes_fim || i.mes_fim || mesI, 10);
                    var parcEnt = parseInt(i.entrada_num_parcelas || ((i.categoria || '') === 'matricula' ? parc : 0), 10) || 0;
                    var anoTxt = (i.ano_cobranca === 'ano_anterior') ? 'ano anterior' : 'ano letivo';
                    var meses = mesI > 0
                        ? (' · meses ' + mesI + (mesF && mesF !== mesI ? '–' + mesF : '') + ' (' + anoTxt + ')')
                        : '';
                    extra = '<div class="text-xs text-gray-400 mt-0.5">'
                        + (temEntradaCfg ? ('entrada/matrícula ' + visitaBrl(entrada)) : '')
                        + (parcEnt > 0 ? ((temEntradaCfg ? ' · ' : '') + 'sugestão ' + parcEnt + 'x') : '')
                        + meses
                        + (i.permite_desconto === false ? ' · sem desconto na entrada' : '')
                        + '</div>';
                }
                return '<div class="flex justify-between text-gray-600 gap-3">'
                    + '<div class="min-w-0"><span>' + visitaEscHtml(label)
                    + ((i.categoria || '') === 'mensalidade' && parc > 1 ? ' (' + parc + 'x)' : '')
                    + '</span>' + extra + '</div>'
                    + '<span class="font-medium whitespace-nowrap">' + visitaBrl(i.valor_base) + '</span></div>';
            }).join('');
            if (totalEl) totalEl.textContent = visitaBrl(total);
            detail.classList.toggle('hidden', !(planItems && planItems.length));
            visitaEntradaAplicarDoPlano(planItems, bloco._entradaSalva || null);
            bloco._entradaSalva = null;
            neg.setAttribute('data-aplicado', '1');
        } catch (e) {
            detail.classList.add('hidden');
            visitaEntradaAplicarDoPlano([], null);
        }
    } else if (detail) {
        detail.classList.add('hidden');
        visitaEntradaAplicarDoPlano([], null);
        neg.setAttribute('data-aplicado', '1');
    }
    visitaAtualizarResumo();
}
function visitaAplicarPlano(card) {
    var bloco = card && card.closest ? card.closest('.visita-plano-bloco') : null;
    if (!bloco) return;
    var chk = bloco.querySelector('.visita-plano-check');
    if (chk) chk.checked = true;
    visitaAplicarSelecaoPlano(bloco);
}
function visitaGarantirAcordo(card) {
    if (card._acordo && card._acordo.isConnected !== false) return card._acordo;
    var tpl = document.getElementById('visita-acordo-tpl');
    if (!tpl) return null;
    var frag = tpl.content.cloneNode(true);
    var acordo = frag.querySelector('[data-acordo]');
    card._acordo = acordo;
    var primeiro = acordo.querySelector('.visita-plano-check');
    return acordo;
}
function visitaSincronizarAcordos() {
    var host = document.getElementById('visita-acordos');
    if (!host) return;
    var cards = Array.prototype.slice.call(document.querySelectorAll('#visita-alunos [data-aluno-card]'));
    var vivos = {};
    cards.forEach(function (card, idx) {
        var acordo = visitaGarantirAcordo(card);
        if (!acordo) return;
        host.appendChild(acordo);
        vivos[idx] = acordo;
        var nomeEl = card.querySelector('[data-campo="nome"]');
        var nome = nomeEl ? String(nomeEl.value || '').trim() : '';
        var titulo = acordo.querySelector('[data-acordo-titulo]');
        if (titulo) {
            titulo.textContent = cards.length > 1
                ? ('Acordo de ' + (nome || ('filho ' + (idx + 1))))
                : 'Plano financeiro';
        }
        acordo.querySelectorAll('.visita-plano-bloco').forEach(function (bloco, j) {
            var pid = bloco.getAttribute('data-plan-id') || '0';
            var chk = bloco.querySelector('.visita-plano-check');
            if (chk) chk.name = 'alunos[' + idx + '][plan_ids][]';
            bloco.querySelectorAll('.visita-desconto-check').forEach(function (d) {
                d.name = 'alunos[' + idx + '][descontos][' + pid + '][]';
            });
            var json = bloco.querySelector('.visita-entrada-json');
            if (json) json.name = 'alunos[' + idx + '][entrada_json][' + pid + ']';
            var neg = bloco.querySelector('.visita-negociacao');
            if (neg) {
                var radioNome = 'reserva_' + idx + '_' + j;
                neg.setAttribute('data-radio', radioNome);
                neg.querySelectorAll('[data-ent-campo="na_reserva"]').forEach(function (r) {
                    r.name = radioNome;
                });
            }
        });
        if (!acordo.dataset.pronto && !window._visitaSemPlanoPadrao) {
            var blocoPadrao = acordo.querySelector('.visita-plano-check:checked');
            if (blocoPadrao) visitaAplicarSelecaoPlano(blocoPadrao.closest('.visita-plano-bloco'));
            acordo.dataset.pronto = '1';
        }
    });
    Array.prototype.slice.call(host.querySelectorAll('[data-acordo]')).forEach(function (acordo) {
        var segue = cards.some(function (card) { return card._acordo === acordo; });
        if (!segue) acordo.remove();
    });
    visitaFiltrarPlanos();
    visitaMarcarPlanoPadraoDoAno();
}
function visitaFiltrarPlanos() {
    var ano = visitaAnoId();
    document.querySelectorAll('#visita-acordos .visita-plano-bloco').forEach(function (bloco) {
        var pAno = bloco.getAttribute('data-ano-letivo-id') || '';
        var ok = ano !== '' && (!pAno || pAno === '0' || pAno === ano);
        bloco.classList.toggle('hidden', !ok);
        if (!ok) {
            var chk = bloco.querySelector('.visita-plano-check');
            if (chk && chk.checked) {
                chk.checked = false;
                visitaAplicarSelecaoPlano(bloco);
            }
        }
    });
}
function visitaMarcarPlanoPadraoDoAno() {
    if (!visitaAnoId() || window._visitaSemPlanoPadrao) return;
    document.querySelectorAll('#visita-acordos [data-acordo]').forEach(function (acordo) {
        if (acordo.querySelector('.visita-plano-bloco:not(.hidden) .visita-plano-check:checked')) return;
        var visivel = acordo.querySelector('.visita-plano-bloco:not(.hidden) .visita-plano-check');
        if (!visivel) return;
        visivel.checked = true;
        visitaAplicarSelecaoPlano(visivel.closest('.visita-plano-bloco'));
    });
}
function visitaAoMudarAno() {
    document.querySelectorAll('#visita-alunos [data-aluno-card]').forEach(function (card) {
        var curso = card.querySelector('[data-filtro="curso"]');
        if (curso && curso.value) {
            visitaOnCursoChange(card);
            return;
        }
        var selSerie = card.querySelector('[data-filtro="serie"]');
        if (selSerie) {
            selSerie.innerHTML = '<option value="">' + (visitaAnoId() ? 'Selecione o curso' : 'Selecione o ano letivo') + '</option>';
            selSerie.disabled = true;
        }
        var selTurma = card.querySelector('[data-campo="turma_id"]');
        if (selTurma) {
            selTurma.innerHTML = '<option value="">Selecione a série</option>';
            selTurma.disabled = true;
            selTurma.value = '';
        }
        visitaLimparBarrasVagas(card, visitaAnoId() ? 'Selecione o curso para ver as vagas.' : 'Selecione o ano letivo para ver as turmas.');
    });
    visitaFiltrarPlanos();
    visitaMarcarPlanoPadraoDoAno();
}
function visitaAplicarAcordosSalvos(acordos) {
    var cards = document.querySelectorAll('#visita-alunos [data-aluno-card]');
    var card = cards[0];
    if (!card || !card._acordo) return;
    var acordo = card._acordo;
    var lista = Array.isArray(acordos) ? acordos : [];
    acordo.querySelectorAll('.visita-plano-check').forEach(function (chk) { chk.checked = false; });
    acordo.querySelectorAll('.visita-negociacao').forEach(function (neg) {
        neg.classList.add('hidden');
        neg.removeAttribute('data-aplicado');
    });
    lista.forEach(function (a) {
        var bloco = acordo.querySelector('.visita-plano-bloco[data-plan-id="' + String(a.plan_id) + '"]');
        if (!bloco) return;
        bloco._entradaSalva = a.entrada_parcelas && a.entrada_parcelas.length ? a.entrada_parcelas : null;
        var chk = bloco.querySelector('.visita-plano-check');
        if (chk) chk.checked = true;
        visitaAplicarSelecaoPlano(bloco);
        var ids = (a.desconto_rule_ids || []).map(String);
        bloco.querySelectorAll('.visita-desconto-check').forEach(function (d) {
            d.checked = ids.indexOf(String(d.value)) >= 0;
            visitaSyncDiscountCard(d.closest('.visita-discount-card'));
        });
    });
    acordo.dataset.pronto = '1';
    visitaAtualizarResumo();
}
function visitaInitComercial() {
    visitaAtualizarResumo();
}
function visitaUrlComId(tpl, id) {
    return String(tpl || '').replace('{id}', String(id));
}
function visitaSetModo(modo, id) {
    var form = document.getElementById('visita-form');
    var title = document.getElementById('visitaDrawerTitle');
    var sub = document.querySelector('#visitaDrawer p.text-sm');
    var label = document.getElementById('visita-submit-label');
    var btnAdd = document.querySelector('[data-csp-click="visitaAdicionarAluno"]');
    if (!form) return;
    form.setAttribute('data-mode', modo);
    form.setAttribute('data-processo-id', id ? String(id) : '');
    if (modo === 'edit' && id) {
        form.action = visitaUrlComId(URL_VISITA_ATUALIZAR, id);
        if (title) title.textContent = 'Editar visita';
        if (sub) sub.textContent = 'Atualize os dados do responsável e do aluno nesta etapa.';
        if (label) label.textContent = 'Salvar visita';
        if (btnAdd) btnAdd.classList.add('hidden');
        var submitBtn = document.getElementById('visita-submit-btn');
        if (submitBtn) submitBtn.className = 'px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors';
        var reservar = document.getElementById('visita-reservar-btn');
        if (reservar) reservar.classList.remove('hidden');
        var excluirBtn = document.getElementById('visita-excluir-btn');
        if (excluirBtn) excluirBtn.classList.remove('hidden');
    } else {
        form.action = URL_VISITA_CRIAR;
        if (title) title.textContent = 'Nova visita';
        if (sub) sub.textContent = 'O processo entra na coluna Visita da esteira.';
        if (label) label.textContent = 'Registrar visita';
        if (btnAdd) btnAdd.classList.remove('hidden');
        var submitNova = document.getElementById('visita-submit-btn');
        if (submitNova) submitNova.className = 'btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm';
        var reservarNova = document.getElementById('visita-reservar-btn');
        if (reservarNova) reservarNova.classList.add('hidden');
        var excluirBtnNova = document.getElementById('visita-excluir-btn');
        if (excluirBtnNova) excluirBtnNova.classList.add('hidden');
    }
}
function abrirExcluirVisita() {
    var form = document.getElementById('visita-form');
    if (!form || form.getAttribute('data-mode') !== 'edit') return;
    var id = form.getAttribute('data-processo-id');
    if (!id || !/^\d+$/.test(String(id))) return;
    var senha = document.getElementById('excluirVisitaSenha');
    var erro = document.getElementById('excluirVisitaErro');
    if (senha) senha.value = '';
    if (erro) {
        erro.textContent = '';
        erro.classList.add('hidden');
    }
    var modal = document.getElementById('modalExcluirVisita');
    if (modal) modal.classList.remove('hidden');
}
function fecharExcluirVisita() {
    var modal = document.getElementById('modalExcluirVisita');
    if (modal) modal.classList.add('hidden');
    var senha = document.getElementById('excluirVisitaSenha');
    if (senha) senha.value = '';
    var erro = document.getElementById('excluirVisitaErro');
    if (erro) {
        erro.textContent = '';
        erro.classList.add('hidden');
    }
}
function confirmarExcluirVisita() {
    var form = document.getElementById('visita-form');
    if (!form || form.getAttribute('data-mode') !== 'edit') return;
    var id = form.getAttribute('data-processo-id');
    if (!id || !/^\d+$/.test(String(id))) return;
    var senhaEl = document.getElementById('excluirVisitaSenha');
    var senha = senhaEl ? String(senhaEl.value || '').trim() : '';
    var erro = document.getElementById('excluirVisitaErro');
    if (!senha) {
        if (erro) {
            erro.textContent = 'Informe sua senha de acesso.';
            erro.classList.remove('hidden');
        }
        if (senhaEl) senhaEl.focus();
        return;
    }
    if (erro) {
        erro.textContent = '';
        erro.classList.add('hidden');
    }
    var postForm = document.createElement('form');
    postForm.method = 'POST';
    postForm.action = visitaUrlComId(URL_EXCLUIR_PROCESSO, id);
    var token = document.createElement('input');
    token.type = 'hidden';
    token.name = '_token';
    token.value = CSRF_ESTEIRA || '';
    postForm.appendChild(token);
    var senhaInput = document.createElement('input');
    senhaInput.type = 'hidden';
    senhaInput.name = 'senha_confirmacao';
    senhaInput.value = senha;
    postForm.appendChild(senhaInput);
    document.body.appendChild(postForm);
    postForm.submit();
}
function openVisitaDrawer() {
    visitaSetModo('create');
    var form = document.getElementById('visita-form');
    if (form) form.reset();
    var host = document.getElementById('visita-alunos');
    if (host) host.innerHTML = '';
    var hostAcordos = document.getElementById('visita-acordos');
    if (hostAcordos) hostAcordos.innerHTML = '';
    window._visitaSemPlanoPadrao = false;
    visitaAdicionarAluno();
    var data = document.getElementById('visita_em');
    if (data) data.value = new Date().toISOString().slice(0, 10);
    showVisitaDrawer();
}
function openVisitaEditar(id) {
    var url = visitaUrlComId(URL_VISITA_DADOS, id);
    fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
            if (!res.ok || !res.j || !res.j.visita) {
                alert((res.j && res.j.erro) || 'Não foi possível carregar a visita.');
                return;
            }
            var v = res.j.visita;
            visitaSetModo('edit', v.id);
            var form = document.getElementById('visita-form');
            if (form) form.reset();

            var setVal = function (sid, val) {
                var el = document.getElementById(sid);
                if (el) el.value = val == null ? '' : String(val);
            };
            setVal('visita_resp_nome', v.resp_nome);
            setVal('visita_resp_parentesco', v.resp_parentesco);
            setVal('visita_resp_email', v.resp_email);
            setVal('visita_resp_telefone', v.resp_telefone);
            setVal('visita_resp_cpf', v.resp_cpf);
            setVal('visita_em', v.visita_em || '');
            setVal('visita_observacoes', v.observacoes || '');
            if (document.getElementById('visita_campanha_id')) {
                setVal('visita_campanha_id', v.campanha_id || '');
            }
            if (document.getElementById('visita_ano_letivo_id')) {
                setVal('visita_ano_letivo_id', v.ano_letivo_id || '');
            }
            visitaAplicarMascaraCampo(document.getElementById('visita_resp_telefone'));
            visitaAplicarMascaraCampo(document.getElementById('visita_resp_cpf'));

            var host = document.getElementById('visita-alunos');
            if (host) host.innerHTML = '';
            var hostAcordosEdit = document.getElementById('visita-acordos');
            if (hostAcordosEdit) hostAcordosEdit.innerHTML = '';
            window._visitaSemPlanoPadrao = true;
            visitaAdicionarAluno();
            window._visitaSemPlanoPadrao = false;
            var cardAluno = document.querySelector('#visita-alunos [data-aluno-card]');
            if (cardAluno) {
                visitaPreencherCursos(cardAluno);
                var nome = cardAluno.querySelector('[data-campo="nome"]');
                var nasc = cardAluno.querySelector('[data-campo="data_nasc"]');
                if (nome) nome.value = v.aluno_nome || '';
                if (nasc) nasc.value = v.aluno_data_nasc || '';
                var selCurso = cardAluno.querySelector('[data-filtro="curso"]');
                var selSerie = cardAluno.querySelector('[data-filtro="serie"]');
                var selTurma = cardAluno.querySelector('[data-campo="turma_id"]');
                if (selCurso && v.curso_id) {
                    selCurso.value = String(v.curso_id);
                    visitaOnCursoChange(cardAluno);
                }
                if (selSerie && v.serie_id) {
                    selSerie.value = String(v.serie_id);
                    visitaOnSerieChange(cardAluno);
                }
                if (selTurma && v.turma_id) {
                    selTurma.value = String(v.turma_id);
                    visitaMarcarTurmaAtiva(cardAluno);
                }
            }
            visitaReindexAlunos();
            var acordosSalvos = Array.isArray(v.acordos) ? v.acordos : [];
            if (!acordosSalvos.length && v.plan_id) {
                acordosSalvos = [{
                    plan_id: v.plan_id,
                    desconto_rule_ids: v.discount_rule_ids || [],
                    entrada_parcelas: v.entrada_parcelas || []
                }];
            }
            visitaAplicarAcordosSalvos(acordosSalvos);
            showVisitaDrawer();
        })
        .catch(function () {
            alert('Falha de rede ao carregar a visita.');
        });
}
function showProcessoDrawer() {
    document.getElementById('processoDrawerBackdrop').classList.remove('hidden');
    var drawer = document.getElementById('processoDrawer');
    drawer.classList.remove('translate-x-full');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}
function closeProcessoDrawer() {
    document.getElementById('processoDrawerBackdrop').classList.add('hidden');
    var drawer = document.getElementById('processoDrawer');
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    if (document.getElementById('visitaDrawer').classList.contains('translate-x-full')) {
        document.body.style.overflow = '';
    }
}
function processoFormatarMoeda(valor) {
    var n = Number(valor);
    if (!isFinite(n)) return 'R$ 0,00';
    return 'R$ ' + n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function processoMesNomeCurto(m) {
    var nomes = ['', 'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    m = parseInt(m, 10) || 0;
    return nomes[m] || '';
}
function processoRenderCronogramaEntrada(entrada) {
    var wrap = document.getElementById('proc-entrada-cronograma');
    var lista = document.getElementById('proc-entrada-cronograma-lista');
    if (!wrap || !lista) return;
    var parcelas = entrada && Array.isArray(entrada.parcelas) ? entrada.parcelas : [];
    var temData = parcelas.some(function (p) { return /^\d{4}-\d{2}-\d{2}$/.test(String(p.vencimento || '')); });
    if (parcelas.length <= 1 && !temData) {
        wrap.classList.add('hidden');
        lista.innerHTML = '';
        return;
    }
    lista.innerHTML = parcelas.map(function (p, idx) {
        var pct = Number(p.percentual) || 0;
        var val = Number(p.valor) || 0;
        var iso = String(p.vencimento || '');
        var dataTxt = /^\d{4}-\d{2}-\d{2}$/.test(iso)
            ? iso.slice(8, 10) + '/' + iso.slice(5, 7) + '/' + iso.slice(0, 4)
            : '';
        var mesNum = parseInt(p.mes, 10);
        var mes = (mesNum === 0) ? 'Entrada' : processoMesNomeCurto(p.mes);
        var quando = dataTxt
            ? dataTxt
            : (p.na_reserva || mesNum === 0
                ? 'Entrada (reserva)'
                : (mes ? mes : ('Parcela ' + (idx + 1))));
        return '<li class="flex justify-between gap-3">'
            + '<span>' + quando
            + (pct > 0 ? ' · ' + pct.toLocaleString('pt-BR', { maximumFractionDigits: 2 }) + '%' : '')
            + (p.na_reserva ? ' <span class="text-xs text-indigo-700 font-medium">agora</span>' : '')
            + '</span>'
            + '<span class="font-medium whitespace-nowrap">' + processoFormatarMoeda(val) + '</span></li>';
    }).join('');
    wrap.classList.remove('hidden');
}
function processoCopiarTexto(texto, msgOk) {
    texto = String(texto || '');
    if (!texto) return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(texto).then(function () {
            alert(msgOk || 'Copiado.');
        }).catch(function () {
            var ta = document.createElement('textarea');
            ta.value = texto;
            ta.setAttribute('readonly', '');
            ta.style.position = 'absolute';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            alert(msgOk || 'Copiado.');
        });
        return;
    }
    var ta = document.createElement('textarea');
    ta.value = texto;
    ta.setAttribute('readonly', '');
    ta.style.position = 'absolute';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    document.body.removeChild(ta);
    alert(msgOk || 'Copiado.');
}
function copiarPixOffcanvas() {
    var el = document.getElementById('proc-pix-copia');
    if (!el) return;
    processoCopiarTexto(el.value || '', 'Código PIX copiado.');
}
function copiarTermoOffcanvas() {
    var el = document.getElementById('proc-termo-link-texto');
    if (!el) return;
    processoCopiarTexto(el.value || '', 'Link do termo copiado.');
}
function processoResumoLimparAcoes() {
    var idsHide = [
        'proc-reserva-acoes', 'proc-pagamento-wrap', 'proc-pix-wrap', 'proc-pix-dados', 'proc-pix-qr',
        'proc-pix-aviso', 'proc-confirmar-pagamento', 'proc-forma-ajuda', 'proc-termo-wrap',
        'proc-whatsapp', 'proc-resumo-erro', 'proc-entrada-cronograma', 'proc-entrada-total',
        'proc-linha-tempo', 'proc-documentos'
    ];
    idsHide.forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.classList.add('hidden');
    });
    var cronLista = document.getElementById('proc-entrada-cronograma-lista');
    if (cronLista) cronLista.innerHTML = '';
    var loading = document.getElementById('proc-resumo-loading');
    if (loading) loading.classList.add('hidden');
    var copia = document.getElementById('proc-pix-copia');
    if (copia) copia.value = '';
    var qr = document.getElementById('proc-pix-qr');
    if (qr) {
        qr.src = '';
        qr.classList.add('hidden');
    }
    var termoTxt = document.getElementById('proc-termo-link-texto');
    if (termoTxt) termoTxt.value = '';
    var termoAbrir = document.getElementById('proc-termo-abrir');
    if (termoAbrir) termoAbrir.href = '#';
    var wa = document.getElementById('proc-whatsapp');
    if (wa) wa.href = '#';
    var erro = document.getElementById('proc-resumo-erro');
    if (erro) erro.textContent = '';
    var ajuda = document.getElementById('proc-forma-ajuda');
    if (ajuda) ajuda.textContent = '';
    document.querySelectorAll('.proc-forma-btn').forEach(function (btn) {
        btn.classList.remove('border-green-500', 'bg-green-50', 'text-green-800', 'ring-1', 'ring-green-200');
        btn.classList.add('border-gray-200', 'bg-white', 'text-gray-700');
        btn.disabled = false;
    });
    PROCESSO_RESUMO_ID = null;
}
function processoMarcarFormaAtiva(forma) {
    document.querySelectorAll('.proc-forma-btn').forEach(function (btn) {
        var ativa = forma && btn.getAttribute('data-forma') === forma;
        btn.classList.toggle('border-green-500', !!ativa);
        btn.classList.toggle('bg-green-50', !!ativa);
        btn.classList.toggle('text-green-800', !!ativa);
        btn.classList.toggle('ring-1', !!ativa);
        btn.classList.toggle('ring-green-200', !!ativa);
        btn.classList.toggle('border-gray-200', !ativa);
        btn.classList.toggle('bg-white', !ativa);
        btn.classList.toggle('text-gray-700', !ativa);
    });
}
function processoPostJson(url, body) {
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': CSRF_ESTEIRA || ''
        },
        body: JSON.stringify(Object.assign({ _token: CSRF_ESTEIRA || '' }, body || {}))
    }).then(function (res) {
        return res.json().then(function (data) {
            return { ok: res.ok, status: res.status, body: data || {} };
        });
    });
}
function processoRecarregarResumo() {
    if (!PROCESSO_RESUMO_ID || !URL_PROCESSO_RESUMO) return;
    var urlResumo = URL_PROCESSO_RESUMO.replace(/\{id\}/g, String(PROCESSO_RESUMO_ID));
    var loading = document.getElementById('proc-resumo-loading');
    if (loading) loading.classList.remove('hidden');
    fetch(urlResumo, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (res) {
            return res.json().then(function (body) {
                return { ok: res.ok, body: body };
            });
        })
        .then(function (pack) {
            if (loading) loading.classList.add('hidden');
            if (!pack.ok || !pack.body || !pack.body.ok || !pack.body.resumo) return;
            processoPreencherResumoApi(pack.body.resumo, { id: PROCESSO_RESUMO_ID });
        })
        .catch(function () {
            if (loading) loading.classList.add('hidden');
        });
}
function escolherFormaPagamentoOffcanvas(forma) {
    forma = String(forma || '');
    if (!forma || !PROCESSO_RESUMO_ID || !URL_ENTRADA_FORMA) return;
    var canais = document.getElementById('proc-cartao-canais');
    if (forma === 'cartao') {
        if (canais) canais.classList.remove('hidden');
        processoMarcarFormaAtiva('cartao');
        var ajuda = document.getElementById('proc-forma-ajuda');
        if (ajuda) {
            ajuda.textContent = 'Cartão na maquininha confirma na hora. Link de pagamento segue para o responsável.';
            ajuda.classList.remove('hidden');
        }
        return;
    }
    if (canais) canais.classList.add('hidden');
    processoDefinirForma(forma, null);
}
function escolherCanalCartaoOffcanvas(canal) {
    processoDefinirForma('cartao', canal);
}
function processoDefinirForma(forma, canal) {
    if (!forma || !PROCESSO_RESUMO_ID || !URL_ENTRADA_FORMA) return;
    document.querySelectorAll('.proc-forma-btn, .proc-cartao-canal').forEach(function (b) { b.disabled = true; });
    var url = URL_ENTRADA_FORMA.replace(/\{id\}/g, String(PROCESSO_RESUMO_ID));
    var corpo = { forma: forma };
    if (canal) corpo.canal = canal;
    processoPostJson(url, corpo)
        .then(function (pack) {
            if (!pack.ok || !pack.body.ok) {
                alert((pack.body && pack.body.erro) || 'Não foi possível definir a forma de pagamento.');
                document.querySelectorAll('.proc-forma-btn, .proc-cartao-canal').forEach(function (b) { b.disabled = false; });
                return;
            }
            processoRecarregarResumo();
        })
        .catch(function () {
            alert('Falha de rede ao definir a forma de pagamento.');
            document.querySelectorAll('.proc-forma-btn, .proc-cartao-canal').forEach(function (b) { b.disabled = false; });
        });
}
function confirmarPagamentoOffcanvas() {
    if (!PROCESSO_RESUMO_ID || !URL_ENTRADA_PAGAR) return;
    if (!window.confirm('Confirmar que a entrada foi paga?')) return;
    var btn = document.getElementById('proc-confirmar-pagamento');
    if (btn) btn.disabled = true;
    var url = URL_ENTRADA_PAGAR.replace(/\{id\}/g, String(PROCESSO_RESUMO_ID));
    processoPostJson(url, {})
        .then(function (pack) {
            if (btn) btn.disabled = false;
            if (!pack.ok || !pack.body.ok) {
                alert((pack.body && pack.body.erro) || 'Não foi possível confirmar o pagamento.');
                return;
            }
            processoRecarregarResumo();
        })
        .catch(function () {
            if (btn) btn.disabled = false;
            alert('Falha de rede ao confirmar o pagamento.');
        });
}
function processoEhFaseReserva(coluna, status) {
    var col = String(coluna || '').toLowerCase();
    var st = String(status || '').toLowerCase();
    if (col === 'reserva') return true;
    return ['termo_enviado', 'vaga_reservada'].indexOf(st) >= 0;
}
function processoPreencherAndamento(r) {
    var tempo = document.getElementById('proc-linha-tempo');
    var lista = document.getElementById('proc-linha-tempo-lista');
    var docsBox = document.getElementById('proc-documentos');
    var docsLista = document.getElementById('proc-documentos-lista');
    if (lista) lista.innerHTML = '';
    if (docsLista) docsLista.innerHTML = '';
    var passos = Array.isArray(r.linha_tempo) ? r.linha_tempo : [];
    if (tempo && lista && passos.length) {
        tempo.classList.remove('hidden');
        passos.forEach(function (passo) {
            var li = document.createElement('li');
            li.className = 'flex items-start gap-3 text-sm';
            var icone = document.createElement('span');
            icone.className = 'mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-xs ' + (passo.feito ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-400');
            icone.textContent = passo.feito ? '✓' : '·';
            var texto = document.createElement('div');
            var titulo = document.createElement('p');
            titulo.className = 'font-medium text-gray-900';
            titulo.textContent = passo.rotulo || '';
            var quando = document.createElement('p');
            quando.className = 'text-xs text-gray-500';
            quando.textContent = passo.quando || 'Ainda não';
            if (passo.detalhe) quando.textContent += ' · ' + passo.detalhe;
            texto.appendChild(titulo);
            texto.appendChild(quando);
            li.appendChild(icone);
            li.appendChild(texto);
            lista.appendChild(li);
        });
    } else if (tempo) {
        tempo.classList.add('hidden');
    }
    var docs = Array.isArray(r.documentos) ? r.documentos : [];
    if (docsBox && docsLista && docs.length) {
        docsBox.classList.remove('hidden');
        docs.forEach(function (doc) {
            var li = document.createElement('li');
            li.className = 'flex items-center justify-between gap-3 text-sm';
            var nome = document.createElement('span');
            nome.className = 'text-gray-800';
            nome.textContent = doc.rotulo || 'Documento';
            var estado = document.createElement('span');
            estado.className = 'shrink-0 text-xs px-2 py-0.5 rounded-full ' + (doc.enviado ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600');
            estado.textContent = doc.enviado ? (doc.quando || 'Enviado') : 'Pendente';
            li.appendChild(nome);
            li.appendChild(estado);
            docsLista.appendChild(li);
        });
    } else if (docsBox) {
        docsBox.classList.add('hidden');
    }
}
function processoPreencherResumoApi(r, detail) {
    var entrada = r.entrada && typeof r.entrada === 'object' ? r.entrada : null;
    var linkTermo = (r.link_assinatura_termo && String(r.link_assinatura_termo).trim()) || '';
    var waUrl = (r.whatsapp_url && String(r.whatsapp_url).trim()) || '';
    var temEntrada = !!(entrada && entrada.tem_entrada);
            var forma = entrada && entrada.forma ? String(entrada.forma).toLowerCase() : '';
            var canal = entrada && entrada.canal ? String(entrada.canal).toLowerCase() : '';
            var formaRotulo = forma === 'cartao' && canal === 'link' ? 'cartao_link'
                : (forma === 'cartao' && canal === 'maquininha' ? 'cartao_maquininha' : forma);
    var temCopia = !!(entrada && entrada.copia_cola);
    var temTermo = linkTermo !== '';
    var temWa = waUrl !== '';
    var faseReserva = processoEhFaseReserva(r.coluna || detail.coluna, r.status || detail.status);
    var mostrarAcoes = temEntrada || temTermo || temWa || faseReserva;
    var acoes = document.getElementById('proc-reserva-acoes');
    if (acoes) {
        if (mostrarAcoes) acoes.classList.remove('hidden');
        else acoes.classList.add('hidden');
    }
    if (r.id) PROCESSO_RESUMO_ID = r.id;
    else if (detail && detail.id) PROCESSO_RESUMO_ID = detail.id;
    if (r.aluno_nome) document.getElementById('proc-aluno').textContent = r.aluno_nome;
    if (r.serie_turma) document.getElementById('proc-turma').textContent = r.serie_turma;
    if (r.resp_nome) document.getElementById('proc-resp').textContent = r.resp_nome;
    if (r.resp_telefone) document.getElementById('proc-tel').textContent = r.resp_telefone;
    if (r.status) {
        document.getElementById('proc-status').textContent = ROTULOS_STATUS_ESTEIRA[r.status] || r.status;
    }
    if (r.proximo_passo) document.getElementById('proc-proximo').textContent = r.proximo_passo;
    processoPreencherAndamento(r);
    var link = document.getElementById('proc-abrir-ficha');
    if (link && r.url) link.href = r.url;

    var pagWrap = document.getElementById('proc-pagamento-wrap');
    var pixWrap = document.getElementById('proc-pix-wrap');
    var confirmar = document.getElementById('proc-confirmar-pagamento');
    var ajuda = document.getElementById('proc-forma-ajuda');
    var formaWrap = document.getElementById('proc-forma-wrap');
    if (pagWrap) {
        if (temEntrada || faseReserva) {
            pagWrap.classList.remove('hidden');
            var valorEl = document.getElementById('proc-pix-valor');
            if (valorEl) {
                valorEl.textContent = temEntrada ? processoFormatarMoeda(entrada.valor) : '—';
            }
            var totalEl = document.getElementById('proc-entrada-total');
            if (totalEl) {
                var vTotal = entrada && entrada.valor_total != null ? Number(entrada.valor_total) : 0;
                var vAgora = entrada && entrada.valor != null ? Number(entrada.valor) : 0;
                if (temEntrada && vTotal > 0 && Math.abs(vTotal - vAgora) > 0.009) {
                    totalEl.textContent = 'Total da entrada/matrícula: ' + processoFormatarMoeda(vTotal);
                    totalEl.classList.remove('hidden');
                } else {
                    totalEl.textContent = '';
                    totalEl.classList.add('hidden');
                }
            }
            processoRenderCronogramaEntrada(entrada);
            var stPag = String((entrada && entrada.status) || 'nao_solicitado');
            var rotPag = ROTULOS_PAGAMENTO_ENTRADA[stPag] || [stPag, 'bg-gray-100 text-gray-600'];
            if (formaRotulo && ROTULOS_FORMA_ENTRADA[formaRotulo] && stPag === 'aguardando') {
                rotPag = ['Aguardando ' + ROTULOS_FORMA_ENTRADA[formaRotulo], rotPag[1]];
            } else if (formaRotulo && ROTULOS_FORMA_ENTRADA[formaRotulo] && stPag === 'pago') {
                rotPag = ['Pago (' + ROTULOS_FORMA_ENTRADA[formaRotulo] + ')', rotPag[1]];
            }
            var badge = document.getElementById('proc-pix-status');
            if (badge) {
                badge.textContent = rotPag[0];
                badge.className = 'inline-flex mt-2 px-2 py-0.5 rounded-full text-xs font-medium ' + rotPag[1];
            }
            processoMarcarFormaAtiva(forma || null);
            var pago = stPag === 'pago' || stPag === 'dispensado';
            if (formaWrap) {
                if (pago) formaWrap.classList.add('hidden');
                else formaWrap.classList.remove('hidden');
            }
            document.querySelectorAll('.proc-forma-btn').forEach(function (b) { b.disabled = !!pago; });

            var canaisCartao = document.getElementById('proc-cartao-canais');
            if (canaisCartao) {
                if (forma === 'cartao' && !pago) canaisCartao.classList.remove('hidden');
                else canaisCartao.classList.add('hidden');
                canaisCartao.querySelectorAll('.proc-cartao-canal').forEach(function (btn) {
                    var ativo = canal && btn.getAttribute('data-canal') === canal;
                    btn.classList.toggle('border-green-500', !!ativo);
                    btn.classList.toggle('bg-green-50', !!ativo);
                    btn.classList.toggle('text-green-800', !!ativo);
                    btn.disabled = !!pago;
                });
            }

            if (ajuda) {
                var textoAjuda = '';
                if (!forma && !pago) textoAjuda = 'Escolha PIX, cartão, boleto ou dinheiro.';
                else if (forma === 'cartao' && !canal && !pago) textoAjuda = 'Escolha maquininha ou link de pagamento. Na maquininha, confirme quando o cartão passar.';
                else if (forma === 'cartao' && canal === 'maquininha' && !pago) textoAjuda = 'Quando a maquininha aprovar, confirme o pagamento. O responsável só assina o termo.';
                else if (forma === 'cartao' && canal === 'link' && !pago) textoAjuda = 'Envie o link de pagamento. Confirme quando o pagamento for aprovado.';
                else if (forma === 'dinheiro' && !pago) textoAjuda = 'Confirme o dinheiro recebido agora. O responsável só recebe o link para assinar o termo.';
                else if (forma === 'boleto' && !pago) textoAjuda = 'Quando o boleto liquidar, confirme o pagamento.';
                else if (forma === 'pix' && !pago) textoAjuda = 'Mostre o QR ou envie o código ao responsável.';
                ajuda.textContent = textoAjuda;
                if (textoAjuda) ajuda.classList.remove('hidden');
                else ajuda.classList.add('hidden');
            }

            if (confirmar) {
                var podeConfirmar = !pago && (
                    forma === 'dinheiro'
                    || forma === 'boleto'
                    || forma === 'pix'
                    || forma === 'cartao'
                );
                if (podeConfirmar) confirmar.classList.remove('hidden');
                else confirmar.classList.add('hidden');
                confirmar.disabled = false;
                confirmar.innerHTML = forma === 'dinheiro'
                    ? '<i class="fa-solid fa-check mr-2"></i>Confirmar que pagou agora'
                    : (forma === 'cartao' && canal === 'maquininha'
                        ? '<i class="fa-solid fa-check mr-2"></i>Confirmar pagamento na maquininha'
                        : '<i class="fa-solid fa-check mr-2"></i>Confirmar pagamento');
            }

            if (pixWrap) {
                if (forma === 'pix' && !pago) {
                    pixWrap.classList.remove('hidden');
                    var aviso = document.getElementById('proc-pix-aviso');
                    var dados = document.getElementById('proc-pix-dados');
                    if (temCopia) {
                        if (aviso) aviso.classList.add('hidden');
                        if (dados) dados.classList.remove('hidden');
                        document.getElementById('proc-pix-copia').value = String(entrada.copia_cola);
                        var qr = document.getElementById('proc-pix-qr');
                        if (entrada.qr_data_uri) {
                            qr.src = entrada.qr_data_uri;
                            qr.classList.remove('hidden');
                        } else {
                            qr.src = '';
                            qr.classList.add('hidden');
                        }
                    } else {
                        if (aviso) aviso.classList.remove('hidden');
                        if (dados) dados.classList.add('hidden');
                    }
                } else {
                    pixWrap.classList.add('hidden');
                }
            }
        } else {
            pagWrap.classList.add('hidden');
        }
    }

    var termoWrap = document.getElementById('proc-termo-wrap');
    if (termoWrap) {
        if (temTermo) {
            termoWrap.classList.remove('hidden');
            document.getElementById('proc-termo-link-texto').value = linkTermo;
            var termoAbrir = document.getElementById('proc-termo-abrir');
            if (termoAbrir) termoAbrir.href = linkTermo;
        } else {
            termoWrap.classList.add('hidden');
        }
    }

    var wa = document.getElementById('proc-whatsapp');
    if (wa) {
        if (temWa) {
            wa.href = waUrl;
            wa.classList.remove('hidden');
        } else {
            wa.classList.add('hidden');
        }
    }
}
function openProcessoResumo(detail) {
    detail = detail || {};
    document.getElementById('proc-aluno').textContent = detail.aluno_nome || '—';
    document.getElementById('proc-turma').textContent = detail.serie_turma || '—';
    document.getElementById('proc-resp').textContent = detail.resp_nome || '—';
    document.getElementById('proc-tel').textContent = detail.resp_telefone || '—';
    document.getElementById('proc-status').textContent = ROTULOS_STATUS_ESTEIRA[detail.status] || detail.status || '—';
    document.getElementById('proc-proximo').textContent = detail.proximo_passo || '—';
    document.getElementById('processoDrawerTitle').textContent = detail.aluno_nome || ('Processo #' + detail.id);
    document.getElementById('processoDrawerSub').textContent = 'Etapa ' + (detail.coluna || '') + ' · ainda na esteira';
    var link = document.getElementById('proc-abrir-ficha');
    if (link) {
        link.href = detail.url || ('<?= $esc($urlLista) ?>/' + detail.id);
    }
    processoResumoLimparAcoes();
    PROCESSO_RESUMO_ID = detail.id || null;
    showProcessoDrawer();

    if (!detail.id || !URL_PROCESSO_RESUMO) return;
    var loading = document.getElementById('proc-resumo-loading');
    if (loading) loading.classList.remove('hidden');
    var urlResumo = URL_PROCESSO_RESUMO.replace(/\{id\}/g, String(detail.id));
    fetch(urlResumo, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (res) {
            return res.json().then(function (body) {
                return { ok: res.ok, body: body };
            });
        })
        .then(function (pack) {
            if (loading) loading.classList.add('hidden');
            var body = pack.body || {};
            if (!pack.ok || !body.ok || !body.resumo) {
                var erro = document.getElementById('proc-resumo-erro');
                if (erro) {
                    erro.textContent = 'Não foi possível carregar PIX e termo. Use «Abrir ficha» para ver tudo.';
                    erro.classList.remove('hidden');
                }
                return;
            }
            processoPreencherResumoApi(body.resumo, detail);
        })
        .catch(function () {
            if (loading) loading.classList.add('hidden');
            var erro = document.getElementById('proc-resumo-erro');
            if (erro) {
                erro.textContent = 'Falha de rede ao carregar o resumo. Tente novamente ou abra a ficha completa.';
                erro.classList.remove('hidden');
            }
        });
}
window.addEventListener('esteira:abrir-card', function (ev) {
    var d = (ev && ev.detail) || {};
    if (!d.id) return;
    if (d.coluna === 'lead' || d.status === 'lead') {
        openLeadDrawer(d);
        return;
    }
    if (d.coluna === 'visita' || d.status === 'visita_registrada' || d.status === 'aguardando_aprovacao') {
        openVisitaEditar(d.id);
        return;
    }
    openProcessoResumo(d);
});
function visitaEntradaValidarAntesSubmit() {
    var ok = true;
    document.querySelectorAll('#visita-acordos .visita-negociacao').forEach(function (neg) {
        if (!ok || neg.classList.contains('hidden')) return;
        visitaEntradaUsar(neg);
        if (!visitaEntradaEstado.ativo) return;
        if (!(visitaEntradaEstado.total > 0)) {
            visitaEntradaEstado.parcelas = [];
            visitaEntradaSyncHidden();
            return;
        }
        visitaEntradaSyncHidden();
        var somaPct = 0;
        var somaVal = 0;
        var temReserva = false;
        (visitaEntradaEstado.parcelas || []).forEach(function (p) {
            somaPct += Number(p.percentual) || 0;
            somaVal += Number(p.valor) || 0;
            if (p.na_reserva) temReserva = true;
        });
        somaPct = visitaEntradaArred(somaPct);
        somaVal = visitaEntradaArred(somaVal);
        if (!temReserva) {
            ok = false;
            alert('Marque qual parcela da entrada será cobrada nesta visita.');
            return;
        }
        var okPct = Math.abs(somaPct - 100) < 0.05;
        var okVal = Math.abs(somaVal - visitaEntradaEstado.total) < 0.05;
        if (!okPct && !okVal) {
            ok = false;
            alert('A soma das parcelas da entrada precisa fechar o total.');
        }
    });
    return ok;
}
document.addEventListener('DOMContentLoaded', function () {
    visitaInitMascaras();
    visitaInitComercial();
    var formVisita = document.getElementById('visita-form');
    if (formVisita) {
        formVisita.addEventListener('submit', function (ev) {
            if (!visitaEntradaValidarAntesSubmit()) {
                ev.preventDefault();
                return false;
            }
            var semPlano = false;
            document.querySelectorAll('#visita-acordos [data-acordo]').forEach(function (acordo) {
                if (!acordo.querySelector('.visita-plano-check:checked')) semPlano = true;
            });
            if (semPlano) {
                ev.preventDefault();
                alert('Marque ao menos um plano em cada acordo.');
                return false;
            }
            var reservar = ev.submitter && ev.submitter.id === 'visita-reservar-btn';
            if (reservar) {
                var turma = formVisita.querySelector('[data-campo="turma_id"]');
                var email = document.getElementById('visita_resp_email');
                if (!turma || !turma.value) {
                    ev.preventDefault();
                    alert('Escolha a turma pretendida para reservar a vaga.');
                    return false;
                }
                if (!email || !email.value || email.value.indexOf('@') < 0) {
                    ev.preventDefault();
                    alert('Informe o e-mail do responsável para enviar o termo da reserva.');
                    return false;
                }
            }
            if (formVisita.getAttribute('data-enviando') === '1') {
                ev.preventDefault();
                return false;
            }
            formVisita.setAttribute('data-enviando', '1');
            var textoLoading = reservar ? 'Reservando a vaga e enviando o termo…' : 'Salvando a visita…';
            var btns = formVisita.querySelectorAll('button[type="submit"]');
            btns.forEach(function (btn) {
                btn.disabled = true;
                if (ev.submitter && btn === ev.submitter) {
                    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin mr-2"></i>' + textoLoading;
                }
            });
            if (!document.getElementById('visita-loading-overlay')) {
                var overlay = document.createElement('div');
                overlay.id = 'visita-loading-overlay';
                overlay.className = 'fixed inset-0 z-[70] flex items-center justify-center bg-slate-900/40 px-4';
                overlay.setAttribute('role', 'status');
                overlay.setAttribute('aria-live', 'assertive');
                overlay.innerHTML = '<div class="w-full max-w-sm rounded-2xl bg-white p-6 text-center shadow-xl border border-gray-200">'
                    + '<i class="fa-solid fa-spinner fa-spin text-2xl text-gray-700 mb-3"></i>'
                    + '<p class="text-base font-semibold text-gray-900">' + textoLoading + '</p>'
                    + '<p class="text-sm text-gray-500 mt-2">Aguarde. Não feche esta página.</p>'
                    + '</div>';
                document.body.appendChild(overlay);
            }
        });
    }
});
document.addEventListener('change', function (ev) {
    if (!ev.target) return;
    var discCard = ev.target.closest ? ev.target.closest('.visita-discount-card') : null;
    if (discCard && ev.target.classList.contains('visita-desconto-check')) {
        visitaSyncDiscountCard(discCard);
        visitaAtualizarResumo();
    }
    if (ev.target.id === 'visita_ano_letivo_id') {
        visitaAoMudarAno();
    }
    if (ev.target.classList && ev.target.classList.contains('visita-plano-check')) {
        visitaAplicarSelecaoPlano(ev.target.closest('.visita-plano-bloco'));
    }
    var card = ev.target.closest ? ev.target.closest('[data-aluno-card]') : null;
    if (card && ev.target.getAttribute('data-filtro') === 'curso') {
        visitaOnCursoChange(card);
    }
    if (card && ev.target.getAttribute('data-filtro') === 'serie') {
        visitaOnSerieChange(card);
    }
    if (card && ev.target.getAttribute('data-campo') === 'turma_id') {
        visitaAtualizarAvisoVagas(card);
    }
});
document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape') return;
    if (!document.getElementById('visitaDrawer').classList.contains('translate-x-full')) {
        closeVisitaDrawer();
        return;
    }
    if (!document.getElementById('processoDrawer').classList.contains('translate-x-full')) {
        closeProcessoDrawer();
    }
});
var agendaInicio = null;
function leadAbrirPainel(id) {
    var el = document.getElementById(id);
    var fundo = document.getElementById(id + 'Backdrop');
    if (fundo) fundo.classList.remove('hidden');
    if (el) {
        el.classList.remove('translate-x-full');
        el.setAttribute('aria-hidden', 'false');
    }
}
function leadFecharPainel(id) {
    var el = document.getElementById(id);
    var fundo = document.getElementById(id + 'Backdrop');
    if (fundo) fundo.classList.add('hidden');
    if (el) {
        el.classList.add('translate-x-full');
        el.setAttribute('aria-hidden', 'true');
    }
}
function openLeadDrawer(detail) {
    detail = detail || {};
    var id = document.getElementById('lead-id');
    var nome = document.getElementById('lead-nome');
    var tel = document.getElementById('lead-tel');
    var email = document.getElementById('lead-email');
    var erro = document.getElementById('lead-erro');
    var edicao = !!detail.id;
    if (id) id.value = detail.id ? String(detail.id) : '';
    if (nome) { nome.value = detail.resp_nome || ''; nome.disabled = edicao; }
    if (tel) {
        tel.value = detail.resp_telefone || '';
        tel.disabled = edicao;
        visitaAplicarMascaraCampo(tel);
    }
    if (email) { email.value = ''; email.disabled = edicao; }
    if (erro) { erro.textContent = ''; erro.classList.add('hidden'); }
    var salvar = document.getElementById('lead-salvar');
    if (salvar) salvar.textContent = edicao ? 'Passar para visita' : 'Salvar lead';
    leadCarregarHorarios();
    leadAbrirPainel('leadDrawer');
}
function closeLeadDrawer() { leadFecharPainel('leadDrawer'); }
function leadMarcarHorario(id) {
    var hidden = document.getElementById('lead-horario');
    if (hidden) hidden.value = id ? String(id) : '';
    document.querySelectorAll('#lead-horarios [data-agenda-id]').forEach(function (btn) {
        var ativo = btn.getAttribute('data-agenda-id') === String(id || '');
        btn.classList.toggle('border-green-600', ativo);
        btn.classList.toggle('bg-green-600', ativo);
        btn.classList.toggle('text-white', ativo);
        btn.classList.toggle('border-green-200', !ativo);
        btn.classList.toggle('bg-green-50', !ativo);
        btn.classList.toggle('text-green-800', !ativo);
    });
    var salvar = document.getElementById('lead-salvar');
    var edicao = !!(document.getElementById('lead-id') && document.getElementById('lead-id').value);
    if (salvar) {
        if (edicao) salvar.textContent = 'Passar para visita';
        else salvar.textContent = id ? 'Salvar e marcar visita' : 'Salvar lead';
    }
}
function leadCarregarHorarios() {
    var box = document.getElementById('lead-horarios');
    var hidden = document.getElementById('lead-horario');
    if (!box) return;
    if (hidden) hidden.value = '';
    box.textContent = 'Carregando horários...';
    fetch(URL_AGENDA, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            var livres = data.livres || [];
            box.innerHTML = '';
            if (!livres.length) {
                var aviso = document.createElement('p');
                aviso.className = 'text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2';
                aviso.textContent = 'Nenhum horário liberado. Abra a agenda, clique no horário para deixar verde e volte aqui para marcar a visita.';
                box.appendChild(aviso);
                var abrir = document.createElement('button');
                abrir.type = 'button';
                abrir.className = 'mt-2 px-3 py-1.5 border border-gray-300 rounded-lg text-sm text-gray-700';
                abrir.textContent = 'Abrir agenda de visitas';
                abrir.addEventListener('click', openAgendaDrawer);
                box.appendChild(abrir);
                leadMarcarHorario('');
                return;
            }
            var grupos = {};
            livres.forEach(function (h) {
                var dia = String(h.rotulo || '').slice(0, 10);
                if (!grupos[dia]) grupos[dia] = [];
                grupos[dia].push(h);
            });
            Object.keys(grupos).forEach(function (dia) {
                var bloco = document.createElement('div');
                var titulo = document.createElement('p');
                titulo.className = 'text-xs font-medium text-gray-500 mb-1';
                titulo.textContent = dia;
                bloco.appendChild(titulo);
                var linha = document.createElement('div');
                linha.className = 'flex flex-wrap gap-2';
                grupos[dia].forEach(function (h) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.setAttribute('data-agenda-id', String(h.id));
                    btn.className = 'px-3 py-1.5 rounded-lg border border-green-200 bg-green-50 text-green-800 text-sm';
                    btn.textContent = String(h.rotulo || '').slice(11) || h.rotulo;
                    btn.addEventListener('click', function () { leadMarcarHorario(h.id); });
                    linha.appendChild(btn);
                });
                bloco.appendChild(linha);
                box.appendChild(bloco);
            });
        })
        .catch(function () {
            box.textContent = 'Não foi possível carregar os horários.';
        });
}
function salvarLead() {
    var id = (document.getElementById('lead-id').value || '').trim();
    var agendaId = document.getElementById('lead-horario').value;
    var erro = document.getElementById('lead-erro');
    function falha(msg) {
        if (!erro) return;
        erro.textContent = msg;
        erro.classList.remove('hidden');
    }
    var url = id ? (URL_LEAD.replace(/\/leads$/, '') + '/' + id + '/agendar') : URL_LEAD;
    var corpo = id
        ? { agenda_id: agendaId, _token: CSRF_ESTEIRA }
        : {
            resp_nome: document.getElementById('lead-nome').value,
            resp_telefone: document.getElementById('lead-tel').value,
            resp_email: document.getElementById('lead-email').value,
            agenda_id: agendaId,
            _token: CSRF_ESTEIRA
        };
    if (id && !agendaId) {
        falha('Escolha um horário liberado para marcar a visita.');
        return;
    }
    fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(corpo)
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (pack) {
          if (!pack.ok || !pack.j || !pack.j.ok) {
              falha((pack.j && pack.j.erro) || 'Não foi possível salvar.');
              return;
          }
          window.location.reload();
      })
      .catch(function () { falha('Falha de rede.'); });
}
function openAgendaDrawer() {
    if (!agendaInicio) {
        var hoje = new Date();
        var dia = hoje.getDay();
        var diff = dia === 0 ? -6 : 1 - dia;
        hoje.setDate(hoje.getDate() + diff);
        hoje.setHours(0, 0, 0, 0);
        agendaInicio = hoje;
    }
    leadAbrirPainel('agendaDrawer');
    agendaCarregar();
}
function closeAgendaDrawer() {
    leadFecharPainel('agendaDrawer');
    var lead = document.getElementById('leadDrawer');
    if (lead && !lead.classList.contains('translate-x-full')) leadCarregarHorarios();
}
function agendaSemanaAnterior() { agendaMoverSemana(-7); }
function agendaSemanaSeguinte() { agendaMoverSemana(7); }
function agendaMoverSemana(dias) {
    if (!agendaInicio) return;
    agendaInicio = new Date(agendaInicio.getTime());
    agendaInicio.setDate(agendaInicio.getDate() + dias);
    agendaCarregar();
}
function agendaIso(d) {
    var m = d.getMonth() + 1;
    var dia = d.getDate();
    return d.getFullYear() + '-' + (m < 10 ? '0' : '') + m + '-' + (dia < 10 ? '0' : '') + dia;
}
function agendaCarregar() {
    var titulo = document.getElementById('agenda-titulo');
    var grade = document.getElementById('agenda-grade');
    if (!grade || !agendaInicio) return;
    var fim = new Date(agendaInicio.getTime());
    fim.setDate(fim.getDate() + 6);
    if (titulo) titulo.textContent = agendaInicio.toLocaleDateString('pt-BR') + ' – ' + fim.toLocaleDateString('pt-BR');
    fetch(URL_AGENDA + '?inicio=' + encodeURIComponent(agendaIso(agendaInicio)), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) { agendaDesenhar(data.slots || []); })
        .catch(function () { grade.textContent = 'Não foi possível carregar a agenda.'; });
}
function agendaDesenhar(slots) {
    var grade = document.getElementById('agenda-grade');
    if (!grade) return;
    var mapa = {};
    slots.forEach(function (s) { mapa[String(s.inicio).slice(0, 13)] = s; });
    var dias = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex'];
    var html = '<div class="grid" style="grid-template-columns: 4rem repeat(5, 1fr); gap: 4px;">';
    html += '<div></div>';
    for (var d = 0; d < 5; d++) {
        var data = new Date(agendaInicio.getTime());
        data.setDate(data.getDate() + d);
        html += '<div class="text-center text-xs font-medium text-gray-600">' + dias[d] + '<br>' + data.getDate() + '</div>';
    }
    for (var h = 8; h <= 17; h++) {
        html += '<div class="text-xs text-gray-400 py-2">' + (h < 10 ? '0' : '') + h + ':00</div>';
        for (var c = 0; c < 5; c++) {
            var dataH = new Date(agendaInicio.getTime());
            dataH.setDate(dataH.getDate() + c);
            dataH.setHours(h, 0, 0, 0);
            var chave = agendaIso(dataH) + ' ' + (h < 10 ? '0' : '') + h;
            var slot = mapa[chave];
            var cor = 'bg-gray-50 text-gray-400 border-gray-200';
            var texto = '—';
            if (slot && slot.processo_id) {
                cor = 'bg-blue-50 text-blue-800 border-blue-200';
                texto = slot.resp_nome || 'Marcado';
            } else if (slot && slot.situacao === 'liberado') {
                cor = 'bg-green-50 text-green-800 border-green-200';
                texto = 'Liberado';
            } else if (slot && slot.situacao === 'travado') {
                cor = 'bg-red-50 text-red-700 border-red-200';
                texto = 'Travado';
            }
            html += '<button type="button" data-agenda-inicio="' + agendaIso(dataH) + 'T' + (h < 10 ? '0' : '') + h + ':00:00" class="border rounded-lg px-1 py-2 text-xs ' + cor + '">' + texto + '</button>';
        }
    }
    html += '</div>';
    grade.innerHTML = html;
    grade.querySelectorAll('[data-agenda-inicio]').forEach(function (btn) {
        btn.addEventListener('click', function () { agendaAlternar(btn.getAttribute('data-agenda-inicio')); });
    });
}
function agendaAlternar(inicio) {
    fetch(URL_AGENDA, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ inicio: inicio, _token: CSRF_ESTEIRA })
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (pack) {
          if (!pack.ok || !pack.j || !pack.j.ok) {
              alert((pack.j && pack.j.erro) || 'Não foi possível alterar o horário.');
              return;
          }
          agendaCarregar();
      })
      .catch(function () { alert('Falha de rede.'); });
}
<?php if (!empty($_GET['nova_visita'])): ?>
document.addEventListener('DOMContentLoaded', function () { openVisitaDrawer(); });
<?php endif; ?>
<?php if (!empty($_GET['abrir']) && ctype_digit((string) $_GET['abrir'])): ?>
document.addEventListener('DOMContentLoaded', function () {
    window.dispatchEvent(new CustomEvent('esteira:abrir-card', { detail: {
        id: <?= (int) $_GET['abrir'] ?>,
        status: 'termo_enviado',
        coluna: 'reserva'
    } }));
});
<?php endif; ?>
</script>
