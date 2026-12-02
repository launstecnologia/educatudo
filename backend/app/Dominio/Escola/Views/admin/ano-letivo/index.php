<?php
$list = $list ?? [];
$schema_ready = $schema_ready ?? false;
$status = (string) ($status ?? '');
$message = (string) ($message ?? '');
$csrf_token = $csrf_token ?? '';
if (!class_exists('PeriodoLetivo')) {
}

$page_header_title = 'Anos Letivos';
$page_header_subtitle = 'Cadastre o ano, o início, o término e a organização (bimestral, trimestral, semestral ou anual)';
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('/admin/ano-letivo', 'Anos Letivos');
$organizacaoAnoLetivo = [
    'bimestre' => 'Bimestral',
    'trimestre' => 'Trimestral',
    'semestre' => 'Semestral',
    'etapa_unica' => 'Anual',
];
?>
<div class="mb-6">
    <?php include __DIR__ . '/../../../../../Views/layouts/components/trilha.php'; ?>
    <div class="mt-4 flex justify-between items-center gap-4 flex-wrap">
        <div class="flex items-center gap-3 min-w-0">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary text-white">
                <i class="fa-regular fa-calendar text-lg" aria-hidden="true"></i>
            </span>
            <div class="min-w-0">
                <h2 class="text-xl font-bold text-gray-900"><?= htmlspecialchars($page_header_title) ?></h2>
                <p class="text-sm text-gray-500 mt-0.5"><?= htmlspecialchars($page_header_subtitle) ?></p>
            </div>
        </div>
        <?php
        $podeVerLogAnoLetivo = (($user['perfil_admin'] ?? '') === 'dev');
        if ($schema_ready || $podeVerLogAnoLetivo):
        ?>
        <div class="flex items-center justify-end gap-2 flex-shrink-0 ml-auto">
            <?php if ($podeVerLogAnoLetivo): ?>
            <?php
            $ui_btn_variant = 'complementar';
            $ui_btn_label = 'Log';
            $ui_btn_icon = 'fa-solid fa-clock-rotate-left';
            $ui_btn_onclick = 'abrirLogsAnoLetivo()';
            include \App\Core\ViewPaths::adminPartial('ui/btn.php');
            ?>
            <?php endif; ?>
            <?php if ($schema_ready): ?>
            <button type="button" data-csp-click="openAnoLetivoDrawer"
               class="btn-primary-custom inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
                <i class="fa-solid fa-plus mr-2"></i>
                Novo Ano Letivo
            </button>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php

$flash_status = $status;
$flash_message = $message;
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<?php if (!$schema_ready): ?>
<div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-lg text-sm">
    Estrutura ainda não disponível. Execute as migrations 022 a 026 no banco do tenant.
</div>
<?php elseif (empty($list)): ?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200 px-6 py-12 text-center text-gray-500">
    <i class="fa-solid fa-calendar-days text-4xl text-gray-300 mb-4"></i>
    <p>Nenhum ano letivo cadastrado</p>
    <button type="button" data-csp-click="openAnoLetivoDrawer"
       class="btn-primary-custom mt-4 inline-flex items-center px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm hover:opacity-90">
        <i class="fa-solid fa-plus mr-2"></i>
        Cadastrar o primeiro ano letivo
    </button>
</div>
<?php else: ?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ano Letivo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Início do Ano Letivo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Término do Ano Letivo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Organização do Ano Letivo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($list as $row): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                        <?= (int) $row['ano'] ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                        <?= $row['data_inicio'] ? date('d/m/Y', strtotime($row['data_inicio'])) : '—' ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                        <?= $row['data_fim'] ? date('d/m/Y', strtotime($row['data_fim'])) : '—' ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                        <?php
                        if (!class_exists('PeriodoLetivo')) {
                        }
                        $tipoAno = \App\Core\PeriodoLetivo::normalizarTipo((string) ($row['periodo_tipo'] ?? 'bimestre'));
                        echo htmlspecialchars($organizacaoAnoLetivo[$tipoAno] ?? 'Bimestral');
                        ?>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $row['ativo'] ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                            <?= $row['ativo'] ? 'Ativo' : 'Inativo' ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <?php ob_start(); ?>
                        <button type="button" data-csp-click="openAnoLetivoDrawer" data-csp-arg="<?= (int) $row['id'] ?>"
                           class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                            <i class="fa-solid fa-pen text-gray-400 w-4 text-center"></i> Editar
                        </button>
                        <div class="border-t border-gray-100 my-1"></div>
                        <form action="<?= URL ?>/admin/ano-letivo/<?= (int) $row['id'] ?>/delete" method="POST"
                              data-csp-confirm="Excluir este ano letivo?">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            <input type="hidden" name="ano" value="<?= (int) $row['ano'] ?>">
                            <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                                <i class="fa-solid fa-trash-can text-red-400 w-4 text-center"></i> Excluir
                            </button>
                        </form>
                        <?php
                        $row_actions_dropdown_items = ob_get_clean();
                        $row_actions_dropdown_id = 'row-actions-ano-letivo-' . (int) $row['id'];
                        include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php');
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
    $pag = $pagination ?? [];
    $pagTotal = (int)($pag['total'] ?? 0);
    $pagPerPage = (int)($pag['per_page'] ?? 10);
    $pagPage = (int)($pag['page'] ?? 1);
    $pagTotalPages = (int)($pag['total_pages'] ?? 1);
    $pagQueryParams = $_GET ?? [];
    unset($pagQueryParams['page']);
    $pagBaseQuery = empty($pagQueryParams) ? '' : ('?' . http_build_query($pagQueryParams));
    $pagSep = $pagBaseQuery === '' ? '?' : '&';
    ?>
    <?php if ($pagTotal > 0): ?>
    <div class="px-6 py-4 border-t border-gray-200 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-gray-600">
            Exibindo <?= min(($pagPage - 1) * $pagPerPage + 1, $pagTotal) ?>–<?= min($pagPage * $pagPerPage, $pagTotal) ?> de <?= $pagTotal ?> ano(s) letivo(s)
        </p>
        <?php if ($pagTotalPages > 1): ?>
        <div class="flex items-center gap-1">
            <?php if ($pagPage > 1): ?>
                <a href="<?= URL ?>/admin/ano-letivo<?= $pagBaseQuery . $pagSep ?>page=<?= $pagPage - 1 ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Anterior</a>
            <?php endif; ?>
            <?php for ($i = max(1, $pagPage - 2); $i <= min($pagTotalPages, $pagPage + 2); $i++): ?>
                <a href="<?= URL ?>/admin/ano-letivo<?= $pagBaseQuery . $pagSep ?>page=<?= $i ?>" class="px-3 py-1.5 text-sm font-medium rounded-lg <?= $i === $pagPage ? 'bg-primary text-white' : 'text-gray-700 bg-gray-100 hover:bg-gray-200' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($pagPage < $pagTotalPages): ?>
                <a href="<?= URL ?>/admin/ano-letivo<?= $pagBaseQuery . $pagSep ?>page=<?= $pagPage + 1 ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Próxima</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($schema_ready): ?>
<?php include __DIR__ . '/_drawer.php'; ?>
<?php endif; ?>

<?php if (($user['perfil_admin'] ?? '') === 'dev'): ?>
<?php
ob_start();
?>
<div class="flex flex-col flex-1 min-h-0 overflow-hidden">
    <div id="logsAnoLetivoCorpo" class="flex-1 overflow-y-auto px-6 py-4"></div>
</div>
<?php
$ui_offcanvas_body = ob_get_clean();
$ui_offcanvas_id = 'anoLetivoLogs';
$ui_offcanvas_titulo = 'Log do ano letivo';
$ui_offcanvas_max_w = 'max-w-2xl';
include \App\Core\ViewPaths::adminPartial('ui/offcanvas.php');
?>
<div id="anoLetivoLogDetalheDrawerBackdrop" class="fixed inset-0 bg-black/40 z-[60] hidden" data-csp-click="fecharDetalheLogAnoLetivo"></div>
<aside id="anoLetivoLogDetalheDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-lg bg-white shadow-2xl z-[70] transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true"
       role="dialog"
       aria-labelledby="anoLetivoLogDetalheTitulo">
    <div class="flex items-center justify-between px-6 py-5 border-b border-gray-200">
        <h2 id="anoLetivoLogDetalheTitulo" class="text-xl font-bold text-gray-900">O que foi alterado</h2>
        <button type="button" data-csp-click="fecharDetalheLogAnoLetivo" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>
    <div id="anoLetivoLogDetalheCorpo" class="flex-1 overflow-y-auto px-6 py-5"></div>
</aside>
<script>
var logsAnoLetivoItens = [];

function abrirLogsAnoLetivo() {
    if (typeof openAnoLetivoLogsDrawer === 'function') {
        openAnoLetivoLogsDrawer();
    }
    carregarLogsAnoLetivo();
}

function fecharDetalheLogAnoLetivo() {
    var drawer = document.getElementById('anoLetivoLogDetalheDrawer');
    var backdrop = document.getElementById('anoLetivoLogDetalheDrawerBackdrop');
    if (!drawer || !backdrop) return;
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    backdrop.classList.add('hidden');
}

function abrirDetalheLogAnoLetivo(indice) {
    var log = logsAnoLetivoItens[indice];
    var corpo = document.getElementById('anoLetivoLogDetalheCorpo');
    var drawer = document.getElementById('anoLetivoLogDetalheDrawer');
    var backdrop = document.getElementById('anoLetivoLogDetalheDrawerBackdrop');
    if (!log || !corpo || !drawer || !backdrop) return;
    corpo.replaceChildren();
    corpo.appendChild(montarDetalheLogAnoLetivo(log));
    backdrop.classList.remove('hidden');
    drawer.classList.remove('translate-x-full');
    drawer.setAttribute('aria-hidden', 'false');
}

function carregarLogsAnoLetivo() {
    var corpo = document.getElementById('logsAnoLetivoCorpo');
    if (!corpo) return;
    corpo.replaceChildren();
    corpo.appendChild(textoLogAnoLetivo('Carregando…', 'text-sm text-gray-500'));

    fetch(<?= json_encode(URL . '/admin/ano-letivo/logs') ?>, {
        headers: { 'Accept': 'application/json' },
        credentials: 'same-origin'
    })
        .then(function (res) {
            return res.json().then(function (data) {
                return { ok: res.ok, data: data };
            });
        })
        .then(function (resultado) {
            corpo.replaceChildren();
            var logs = resultado.ok && resultado.data && Array.isArray(resultado.data.logs) ? resultado.data.logs : null;
            if (!logs) {
                corpo.appendChild(textoLogAnoLetivo(
                    (resultado.data && resultado.data.error) ? resultado.data.error : 'Não foi possível carregar os logs.',
                    'text-sm text-red-600'
                ));
                return;
            }
            logsAnoLetivoItens = logs;
            if (logs.length === 0) {
                corpo.appendChild(textoLogAnoLetivo('Nenhum cadastro ou alteração de ano letivo registrado.', 'text-sm text-gray-500'));
                return;
            }
            corpo.appendChild(tabelaLogsAnoLetivo(logs));
        })
        .catch(function () {
            corpo.replaceChildren();
            corpo.appendChild(textoLogAnoLetivo('Não foi possível carregar os logs.', 'text-sm text-red-600'));
        });
}

function textoLogAnoLetivo(texto, classe) {
    var p = document.createElement('p');
    p.className = classe;
    p.textContent = texto;
    return p;
}

function tabelaLogsAnoLetivo(logs) {
    var quadro = document.createElement('div');
    quadro.className = 'overflow-x-auto border border-gray-200 rounded-lg';
    var tabela = document.createElement('table');
    tabela.className = 'min-w-full divide-y divide-gray-200';
    var cabeca = document.createElement('thead');
    cabeca.className = 'bg-gray-50';
    var trCabeca = document.createElement('tr');
    ['Usuário', 'Ação', 'Data e horário', ''].forEach(function (titulo) {
        var th = document.createElement('th');
        th.className = 'px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider';
        th.textContent = titulo;
        trCabeca.appendChild(th);
    });
    cabeca.appendChild(trCabeca);
    tabela.appendChild(cabeca);
    var corpo = document.createElement('tbody');
    corpo.className = 'bg-white divide-y divide-gray-200';
    logs.forEach(function (log, indice) {
        corpo.appendChild(linhaLogAnoLetivo(log, indice));
    });
    tabela.appendChild(corpo);
    quadro.appendChild(tabela);
    return quadro;
}

function linhaLogAnoLetivo(log, indice) {
    var tr = document.createElement('tr');
    tr.className = 'hover:bg-gray-50';
    [log.usuario || 'Não identificado', log.acao || '', log.quando || ''].forEach(function (valor) {
        var td = document.createElement('td');
        td.className = 'px-4 py-3 text-sm text-gray-900 whitespace-nowrap';
        td.textContent = String(valor);
        tr.appendChild(td);
    });
    var tdBtn = document.createElement('td');
    tdBtn.className = 'px-4 py-3 text-right';
    var botao = document.createElement('button');
    botao.type = 'button';
    botao.className = 'inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-lg text-xs font-medium text-gray-700 bg-white hover:bg-gray-50';
    botao.textContent = 'Ver';
    botao.addEventListener('click', function () {
        abrirDetalheLogAnoLetivo(indice);
    });
    tdBtn.appendChild(botao);
    tr.appendChild(tdBtn);
    return tr;
}

function montarDetalheLogAnoLetivo(log) {
    var bloco = document.createElement('div');
    var resumo = document.createElement('p');
    resumo.className = 'text-sm text-gray-600 mb-4';
    resumo.textContent = String(log.usuario || 'Não identificado') + ' · ' + String(log.acao || '') + ' · ' + String(log.quando || '');
    bloco.appendChild(resumo);

    var alteracoes = Array.isArray(log.alteracoes) ? log.alteracoes : [];
    if (alteracoes.length === 0) {
        bloco.appendChild(textoLogAnoLetivo('Nenhum campo diferente do registro anterior.', 'text-sm text-gray-500'));
        return bloco;
    }

    var tabela = document.createElement('table');
    tabela.className = 'min-w-full divide-y divide-gray-200 border border-gray-200 rounded-lg';
    var cabeca = document.createElement('thead');
    cabeca.className = 'bg-gray-50';
    var trCabeca = document.createElement('tr');
    var semAntes = alteracoes.every(function (item) { return !item.antes; });
    var soValor = log.acao === 'Criado' || semAntes;
    var colunas = soValor ? ['Campo', 'Valor'] : ['Campo', 'Antes', 'Depois'];
    colunas.forEach(function (titulo) {
        var th = document.createElement('th');
        th.className = 'px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider';
        th.textContent = titulo;
        trCabeca.appendChild(th);
    });
    cabeca.appendChild(trCabeca);
    tabela.appendChild(cabeca);
    var corpo = document.createElement('tbody');
    corpo.className = 'bg-white divide-y divide-gray-200';
    alteracoes.forEach(function (item) {
        var tr = document.createElement('tr');
        var valores = soValor
            ? [item.campo, item.depois]
            : [item.campo, item.antes, item.depois];
        valores.forEach(function (valor) {
            var td = document.createElement('td');
            td.className = 'px-4 py-3 text-sm text-gray-900';
            td.textContent = String(valor || '—');
            tr.appendChild(td);
        });
        corpo.appendChild(tr);
    });
    tabela.appendChild(corpo);
    bloco.appendChild(tabela);
    return bloco;
}

document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    var detalhe = document.getElementById('anoLetivoLogDetalheDrawer');
    if (!detalhe || detalhe.getAttribute('aria-hidden') !== 'false') return;
    e.stopImmediatePropagation();
    fecharDetalheLogAnoLetivo();
}, true);
</script>
<?php endif; ?>
