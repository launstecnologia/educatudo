<?php
$resumo = is_array($impressao_lote ?? null) ? $impressao_lote : [];
$anoLetivo = (int) ($ano_letivo ?? date('Y'));
$periodoTipo = (string) ($periodo_tipo ?? 'ano');
$periodoNumero = (int) ($periodo_numero ?? 0);
$turmaId = (int) ($turma_id ?? 0);
$serie = trim((string) ($serie ?? ''));
$serieBruta = trim((string) ($serie_bruta ?? $serie));
$segmento = trim((string) ($segmento ?? ''));
$segmentos = is_array($segmentos ?? null) ? $segmentos : [];
$series = is_array($series ?? null) ? $series : [];
$turmas = is_array($turmas ?? null) ? $turmas : [];
$escopoOk = !empty($escopo_ok);
$jobs = is_array($jobs ?? null) ? $jobs : [];
$linhas = is_array($linhas ?? null) ? $linhas : [];
$documentos = is_array($documentos ?? null) ? $documentos : [];
$pacote = is_array($pacote ?? null) ? $pacote : [];
$pacoteColagAtivo = !empty($pacote_colag_ativo);
$pacoteColagPode = $pacoteColagAtivo && $escopoOk && !empty($resumo['pode']);
$painelQs = http_build_query([
    'ano_letivo' => $anoLetivo,
    'periodo_tipo' => $periodoTipo,
    'periodo_numero' => $periodoNumero,
]);
$homologadas = (int) ($resumo['homologadas'] ?? 0);
$pacoteColagQs = http_build_query(array_filter([
    'ano_letivo' => $anoLetivo,
    'periodo_tipo' => $periodoTipo,
    'periodo_numero' => $periodoNumero,
    'turma_id' => $turmaId > 0 ? $turmaId : null,
    'serie' => $serieBruta !== '' ? $serieBruta : null,
], static fn ($v) => $v !== null && $v !== ''));
$page_header_title = 'Impressão em lote';
$page_header_subtitle = 'Escolha a série ou a etapa inteira, emita os documentos do pacote e baixe cada um no menu da turma.';
ob_start();
?>
<a href="<?= URL ?>/admin/fechamento?<?= htmlspecialchars($painelQs) ?>" class="text-gray-600 hover:text-gray-900 text-sm">← Fechamento</a>
<?php
$page_header_actions = ob_get_clean();
include __DIR__ . '/../../../../Views/admin/_partials/page_header_list.php';
include __DIR__ . '/../../../../Views/admin/_partials/flash_message.php';
?>

<form method="get" action="<?= URL ?>/admin/fechamento/impressao-lote" class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mb-6">
    <input type="hidden" name="ano_letivo" value="<?= $anoLetivo ?>">
    <input type="hidden" name="periodo_tipo" value="<?= htmlspecialchars($periodoTipo, ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="periodo_numero" value="<?= $periodoNumero ?>">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
        <div>
            <label for="serie" class="block text-sm font-medium text-gray-700 mb-1.5">Série</label>
            <select id="serie" name="serie" onchange="var turma=document.getElementById('turma_id'); if(turma){ turma.disabled=false; turma.value='0'; } this.form.submit();" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">Escolha a série</option>
                <?php foreach ($segmentos as $opcaoSegmento):
                    $valorSegmento = 'etapa:' . (string) $opcaoSegmento;
                ?>
                <option value="<?= htmlspecialchars($valorSegmento, ENT_QUOTES, 'UTF-8') ?>" <?= $serieBruta === $valorSegmento ? 'selected' : '' ?>><?= htmlspecialchars((string) $opcaoSegmento) ?> — todas as séries</option>
                <?php endforeach; ?>
                <?php foreach ($series as $opcao): ?>
                <option value="<?= htmlspecialchars((string) $opcao, ENT_QUOTES, 'UTF-8') ?>" <?= $serieBruta === (string) $opcao ? 'selected' : '' ?>><?= htmlspecialchars((string) $opcao) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="turma_id" class="block text-sm font-medium text-gray-700 mb-1.5">Turma</label>
            <select id="turma_id" name="turma_id" onchange="this.form.submit()" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white" <?= ($serie === '' && $segmento === '') ? 'disabled' : '' ?>>
                <option value="0"><?= $segmento !== '' && $serie === '' ? 'Todas as turmas desta etapa' : 'Todas as turmas desta série' ?></option>
                <?php foreach ($turmas as $turma):
                    $serieTurma = trim((string) ($turma['serie'] ?? ''));
                    if ($serie !== '' && $serieTurma !== $serie) {
                        continue;
                    }
                    if ($serie === '' && $segmento !== '' && \App\Modulos\Fechamento\Services\ImpressaoLoteFechamentoService::segmentoDaTurma($turma) !== $segmento) {
                        continue;
                    }
                    if ($serie === '' && $segmento === '') {
                        continue;
                    }
                ?>
                <option value="<?= (int) ($turma['id'] ?? 0) ?>" <?= $turmaId === (int) ($turma['id'] ?? 0) ? 'selected' : '' ?>><?= htmlspecialchars((string) ($turma['nome'] ?? '')) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <p class="text-sm text-gray-500 mt-4">Cada turma ganha o próprio PDF. Para gerar um curso inteiro, escolha a opção com todas as séries. Ficha e histórico aceitam até <?= (int) \App\Modulos\Fechamento\Services\ImpressaoLoteFechamentoService::MAX_ALUNOS ?> alunos por turma.</p>
</form>

<?php if ($jobs !== []): ?>
<div id="lote-jobs" class="mb-6 bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden"
     data-jobs="<?= htmlspecialchars(implode(',', $jobs), ENT_QUOTES, 'UTF-8') ?>"
     data-status="<?= URL ?>/admin/ai-job/"
     data-pdf="<?= URL ?>/admin/fechamento/impressao-lote/pdf?chave=">
    <div class="px-6 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div>
            <h3 class="text-base font-semibold text-gray-900">Geração em andamento</h3>
            <p class="text-sm text-gray-500 mt-0.5">Pode deixar esta página aberta. O download fica em Ações na turma.</p>
        </div>
        <p id="lote-jobs-resumo" class="text-sm font-medium text-gray-700 shrink-0">Lendo a fila…</p>
    </div>
    <div class="px-6 py-3 bg-gray-50 border-b border-gray-100">
        <div class="h-2 rounded-full bg-gray-200 overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="lote-jobs-barra-caixa">
            <div id="lote-jobs-barra" class="h-full rounded-full bg-purple-600 transition-all duration-500" style="width:0%"></div>
        </div>
    </div>
    <div id="lote-jobs-lista" class="divide-y divide-gray-100"></div>
</div>
<script>
(function () {
    var caixa = document.getElementById('lote-jobs');
    var lista = document.getElementById('lote-jobs-lista');
    var resumo = document.getElementById('lote-jobs-resumo');
    var barra = document.getElementById('lote-jobs-barra');
    var barraCaixa = document.getElementById('lote-jobs-barra-caixa');
    if (!caixa || !lista || !resumo || !barra) return;
    var ids = (caixa.getAttribute('data-jobs') || '').split(',').filter(Boolean);
    var baseStatus = caixa.getAttribute('data-status') || '';
    var basePdf = caixa.getAttribute('data-pdf') || '';
    var nomes = <?= json_encode(\App\Modulos\Fechamento\Services\ImpressaoLoteFechamentoService::documentosDaEscola(), JSON_UNESCAPED_UNICODE) ?>;
    var ordemDocs = <?= json_encode(\App\Modulos\Fechamento\Services\ImpressaoLoteFechamentoService::pacoteDaEscola(), JSON_UNESCAPED_UNICODE) ?>;
    var estado = {};
    var recarregou = false;
    function escapar(texto) {
        return String(texto == null ? '' : texto).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function progresso(andamento) {
        var match = String(andamento || '').match(/(\d+)\s+de\s+(\d+)/);
        if (!match) return null;
        var feito = parseInt(match[1], 10);
        var total = parseInt(match[2], 10);
        if (!total) return null;
        return {
            feito: feito,
            total: total,
            pct: Math.max(4, Math.min(100, Math.round(feito / total * 100)))
        };
    }
    function lado(dados, status) {
        if (status === 'done') {
            var chave = dados.arquivo_key || (dados.result && dados.result.arquivo_key) || '';
            if (chave) {
                return '<a class="shrink-0 text-sm font-semibold text-purple-700 hover:text-purple-900" target="_blank" rel="noopener" href="' + basePdf + encodeURIComponent(chave) + '">Abrir PDF</a>';
            }
            return '<span class="shrink-0 text-sm text-amber-700">PDF não localizado</span>';
        }
        if (status === 'failed' || status === 'not_found') {
            return '<span class="shrink-0 text-sm text-red-700">' + escapar(dados.error || 'A geração falhou') + '</span>';
        }
        if (status === 'processing') {
            var barraDoc = progresso(dados.andamento);
            if (barraDoc) {
                return '<div class="w-40 shrink-0">'
                    + '<div class="flex justify-between text-xs text-gray-500 mb-1"><span>' + barraDoc.feito + ' de ' + barraDoc.total + '</span><span>' + barraDoc.pct + '%</span></div>'
                    + '<div class="h-1.5 rounded-full bg-gray-200 overflow-hidden"><div class="h-full rounded-full bg-purple-600" style="width:' + barraDoc.pct + '%"></div></div>'
                    + '</div>';
            }
            return '<span class="shrink-0 text-sm text-purple-700">' + escapar(dados.andamento || 'Gerando…') + '</span>';
        }
        if (dados.error) {
            return '<span class="shrink-0 text-sm text-amber-700">Na fila · ' + escapar(dados.error) + '</span>';
        }
        return '<span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">Na fila</span>';
    }
    function desenhar() {
        var grupos = {};
        var ordem = [];
        var prontos = 0;
        var falhas = 0;
        ids.forEach(function (id) {
            var dados = estado[id] || { status: 'pending' };
            var status = dados.status || 'pending';
            if (status === 'done') prontos++;
            if (status === 'failed' || status === 'not_found') falhas++;
            var rotulo = String(dados.rotulo || '').trim() || 'Aguardando identificação';
            if (!grupos[rotulo]) {
                grupos[rotulo] = [];
                ordem.push(rotulo);
            }
            grupos[rotulo].push(dados);
        });
        ordem.sort(function (a, b) {
            if (a === 'Aguardando identificação') return 1;
            if (b === 'Aguardando identificação') return -1;
            return 0;
        });
        var html = '';
        ordem.forEach(function (rotulo) {
            var itens = grupos[rotulo].slice().sort(function (a, b) {
                var ia = ordemDocs.indexOf(a.documento || '');
                var ib = ordemDocs.indexOf(b.documento || '');
                return (ia < 0 ? 99 : ia) - (ib < 0 ? 99 : ib);
            });
            var prontosGrupo = itens.filter(function (item) { return item.status === 'done'; }).length;
            html += '<section class="px-6 py-4">';
            html += '<div class="flex items-center justify-between gap-3 mb-3">';
            html += '<h4 class="text-sm font-semibold text-gray-900">' + escapar(rotulo) + '</h4>';
            html += '<span class="text-xs font-medium text-gray-500">' + prontosGrupo + ' de ' + itens.length + '</span>';
            html += '</div><ul class="space-y-2.5">';
            itens.forEach(function (dados) {
                var status = dados.status || 'pending';
                var doc = (dados.documento && nomes[dados.documento]) ? nomes[dados.documento] : 'Documento';
                html += '<li class="flex items-center justify-between gap-4">';
                html += '<span class="text-sm text-gray-700">' + escapar(doc) + '</span>';
                html += lado(dados, status);
                html += '</li>';
            });
            html += '</ul></section>';
        });
        lista.innerHTML = html;
        var pct = ids.length ? Math.round(prontos / ids.length * 100) : 0;
        barra.style.width = pct + '%';
        if (barraCaixa) barraCaixa.setAttribute('aria-valuenow', String(pct));
        var texto = prontos + ' de ' + ids.length + ' pronto' + (prontos === 1 ? '' : 's');
        if (falhas) texto += ' · ' + falhas + ' com falha';
        resumo.textContent = texto;
        return prontos;
    }
    function consultar() {
        var faltam = ids.length;
        var estados = {};
        ids.forEach(function (id) {
            fetch(baseStatus + id + '/status', { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (dados) {
                    estado[id] = dados || { status: 'pending' };
                    estados[id] = (dados && dados.status) ? dados.status : 'pending';
                })
                .catch(function () {
                    estado[id] = estado[id] || { status: 'pending', andamento: 'Aguardando o servidor' };
                    estados[id] = 'pending';
                })
                .then(function () {
                    desenhar();
                    faltam--;
                    if (faltam > 0 || recarregou) return;
                    var todosProntos = ids.every(function (jobId) { return estados[jobId] === 'done'; });
                    if (!todosProntos) return;
                    recarregou = true;
                    var url = new URL(window.location.href);
                    url.searchParams.delete('jobs');
                    window.setTimeout(function () { window.location.replace(url.toString()); }, 800);
                });
        });
    }
    consultar();
    setInterval(consultar, 4000);
})();
</script>
<?php endif; ?>

<?php if (!$escopoOk): ?>
<div class="mb-6 p-4 rounded-lg bg-sky-50 border border-sky-200 text-sky-900 text-sm">
    Escolha a série. A lista mostra cada turma, e em Ações você baixa os documentos do pacote: <?= htmlspecialchars(mb_strtolower(implode(', ', array_map(static fn ($d) => \App\Modulos\Fechamento\Services\ImpressaoLoteFechamentoService::DOCUMENTOS[$d], \App\Modulos\Fechamento\Services\ImpressaoLoteFechamentoService::pacoteDaEscola())), 'UTF-8')) ?>.
</div>
<?php elseif ($linhas === []): ?>
<div class="mb-6 p-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm">
    Nenhuma turma nesta série.
</div>
<?php else: ?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-6">
    <div class="p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-gray-100">
        <div>
            <h3 class="text-lg font-semibold text-gray-900"><?= $turmaId > 0 ? 'Esta turma' : htmlspecialchars($segmento !== '' ? $segmento : $serie) ?></h3>
            <p class="text-sm text-gray-500 mt-1">
                <?= $homologadas ?> de <?= count($linhas) ?> turma(s) homologada(s).
                Emite ficha, histórico, consolidado final e ata completa da turma só do que ainda não tem PDF. O histórico sai emitido, com as escolas dos anos anteriores.
            </p>
        </div>
        <div class="flex flex-col sm:flex-row sm:items-center gap-3 shrink-0">
            <?php if (!empty($pode_preparar_historico) && $homologadas > 0): ?>
            <form method="post" action="<?= URL ?>/admin/fechamento/impressao-lote/preparar-historicos">
                <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="ano_letivo" value="<?= $anoLetivo ?>">
                <input type="hidden" name="periodo_tipo" value="<?= htmlspecialchars($periodoTipo, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="periodo_numero" value="<?= $periodoNumero ?>">
                <input type="hidden" name="turma_id" value="<?= $turmaId ?>">
                <input type="hidden" name="serie" value="<?= htmlspecialchars($serieBruta, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="inline-flex items-center justify-center px-4 py-2.5 rounded-lg text-sm font-medium border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 w-full sm:w-auto">
                    Preparar históricos
                </button>
            </form>
            <?php endif; ?>
            <?php if ($homologadas > 0): ?>
            <form method="post" action="<?= URL ?>/admin/fechamento/impressao-lote/enfileirar" class="flex flex-col sm:flex-row sm:items-center gap-3">
                <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="ano_letivo" value="<?= $anoLetivo ?>">
                <input type="hidden" name="periodo_tipo" value="<?= htmlspecialchars($periodoTipo, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="periodo_numero" value="<?= $periodoNumero ?>">
                <input type="hidden" name="turma_id" value="<?= $turmaId ?>">
                <input type="hidden" name="serie" value="<?= htmlspecialchars($serieBruta, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="documento" value="pacote">
                <button type="submit" class="btn-primary-custom inline-flex items-center justify-center px-4 py-2.5 rounded-lg text-sm font-semibold">
                    <i class="fa-solid fa-print mr-2"></i> Gerar Documento em Lote
                </button>
            </form>
            <?php endif; ?>
            <?php if ($pacoteColagAtivo): ?>
            <div class="flex flex-col gap-1">
                <?php if ($pacoteColagPode): ?>
                <a href="<?= URL ?>/admin/fechamento/impressao-lote/pacote-colag?<?= htmlspecialchars($pacoteColagQs, ENT_QUOTES, 'UTF-8') ?>"
                   class="inline-flex items-center justify-center px-4 py-2.5 rounded-lg text-sm font-medium border border-emerald-600 bg-emerald-50 text-emerald-800 hover:bg-emerald-100 w-full sm:w-auto">
                    <i class="fa-solid fa-file-excel mr-2"></i> Baixar pacote Excel (Colag)
                </a>
                <?php else: ?>
                <button type="button" disabled
                        class="inline-flex items-center justify-center px-4 py-2.5 rounded-lg text-sm font-medium border border-gray-200 bg-gray-50 text-gray-400 cursor-not-allowed w-full sm:w-auto"
                        title="Homologue todas as turmas deste filtro">
                    <i class="fa-solid fa-file-excel mr-2"></i> Baixar pacote Excel (Colag)
                </button>
                <?php endif; ?>
                <p class="text-xs text-gray-500 max-w-xs">Planilha completa da série (médias, recuperação e atas, inclusive a do itinerário) — só Colag.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Turma</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Situação</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Alunos</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">PDFs</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                <?php foreach ($linhas as $linha):
                    $pdfs = is_array($linha['pdfs'] ?? null) ? $linha['pdfs'] : [];
                    $prontos = 0;
                    foreach ($pacote as $chavePacote) {
                        if (!empty($pdfs[$chavePacote])) {
                            $prontos++;
                        }
                    }
                    $tid = (int) ($linha['id'] ?? 0);
                    $homologada = !empty($linha['homologada']);
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 font-medium text-gray-900"><?= htmlspecialchars((string) ($linha['nome'] ?? '')) ?></td>
                    <td class="px-6 py-4">
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium <?= $homologada ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-800' ?>">
                            <?= htmlspecialchars((string) ($linha['status_rotulo'] ?? '')) ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-sm text-gray-700"><?= (int) ($linha['alunos'] ?? 0) ?></td>
                    <td class="px-6 py-4 text-sm text-gray-700">
                        <?php if (!$homologada): ?>
                            Homologue para emitir
                        <?php else: ?>
                            <?= $prontos ?> de <?= count($pacote) ?> pronto<?= $prontos === 1 ? '' : 's' ?>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 text-right">
                        <?php if ($homologada): ?>
                        <?php ob_start(); ?>
                        <?php foreach ($documentos as $chave => $rotulo): ?>
                            <?php if (!empty($pdfs[$chave])): ?>
                            <a href="<?= URL ?>/admin/fechamento/impressao-lote/pdf?chave=<?= rawurlencode((string) $pdfs[$chave]) ?>"
                               target="_blank" rel="noopener"
                               class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i class="fa-solid fa-file-pdf text-gray-400 w-4 text-center"></i> Baixar <?= htmlspecialchars((string) $rotulo) ?>
                            </a>
                            <?php else: ?>
                            <form method="post" action="<?= URL ?>/admin/fechamento/impressao-lote/enfileirar" class="block">
                                <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="ano_letivo" value="<?= $anoLetivo ?>">
                                <input type="hidden" name="periodo_tipo" value="<?= htmlspecialchars($periodoTipo, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="periodo_numero" value="<?= $periodoNumero ?>">
                                <input type="hidden" name="turma_id" value="<?= $tid ?>">
                                <input type="hidden" name="serie" value="<?= htmlspecialchars($serieBruta, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="documento" value="<?= htmlspecialchars((string) $chave, ENT_QUOTES, 'UTF-8') ?>">
                                <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                    <i class="fa-solid fa-print text-gray-400 w-4 text-center"></i> Gerar <?= htmlspecialchars((string) $rotulo) ?>
                                </button>
                            </form>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <div class="border-t border-gray-100 my-1"></div>
                        <form method="post" action="<?= URL ?>/admin/fechamento/impressao-lote/enfileirar" class="block">
                            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="ano_letivo" value="<?= $anoLetivo ?>">
                            <input type="hidden" name="periodo_tipo" value="<?= htmlspecialchars($periodoTipo, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="periodo_numero" value="<?= $periodoNumero ?>">
                            <input type="hidden" name="turma_id" value="<?= $tid ?>">
                            <input type="hidden" name="serie" value="<?= htmlspecialchars($serieBruta, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="documento" value="pacote">
                            <input type="hidden" name="regenerar" value="1">
                            <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i class="fa-solid fa-rotate text-gray-400 w-4 text-center"></i> Gerar os quatro de novo
                            </button>
                        </form>
                        <?php
                        $row_actions_dropdown_items = ob_get_clean();
                        $row_actions_dropdown_id = 'row-lote-' . $tid;
                        $row_actions_dropdown_menu_class = 'w-72';
                        include __DIR__ . '/../../../../Views/admin/_partials/row_actions_dropdown.php';
                        ?>
                        <?php else: ?>
                        <span class="text-sm text-gray-400">Aguardando homologação</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
