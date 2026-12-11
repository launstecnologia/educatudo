<?php
if (!isset($organizacaoAnoLetivo) || !is_array($organizacaoAnoLetivo)) {
    $organizacaoAnoLetivo = [
        'bimestre' => 'Bimestral',
        'trimestre' => 'Trimestral',
        'semestre' => 'Semestral',
        'etapa_unica' => 'Anual',
    ];
}
?>
<!-- Offcanvas: Cadastrar/Editar Ano Letivo -->
<div id="anoLetivoDrawerBackdrop" class="fixed inset-0 bg-black/40 z-40 hidden" data-csp-click="closeAnoLetivoDrawer"></div>
<aside id="anoLetivoDrawer"
       class="fixed top-0 right-0 h-full w-full max-w-3xl bg-white shadow-2xl z-50 transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col"
       aria-hidden="true">
    <div class="flex items-center justify-between px-6 sm:px-8 py-5 border-b border-gray-200">
        <h2 id="anoLetivoDrawerTitle" class="text-xl font-bold text-gray-900">Novo Ano Letivo</h2>
        <button type="button" data-csp-click="closeAnoLetivoDrawer" class="text-gray-400 hover:text-gray-600 p-1">
            <i class="fa-solid fa-xmark text-xl"></i>
        </button>
    </div>

    <form id="ano-letivo-form" class="flex flex-col flex-1 min-h-0 overflow-hidden" data-mode="create">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <input type="hidden" id="al_id" value="">

        <div class="flex-1 min-h-0 overflow-y-auto px-6 sm:px-8 py-6 space-y-8">
            <section>
                <h3 class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Ano Letivo</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <label for="al_ano" class="block text-sm font-medium text-gray-700 mb-1">Ano Letivo <span class="text-red-500">*</span></label>
                        <input type="number" id="al_ano" name="ano" required min="2000" max="2100"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div class="flex items-end pb-1">
                        <label class="flex items-center">
                            <input type="checkbox" id="al_ativo" name="ativo" value="1" checked
                                   class="rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                            <span class="ml-2 text-sm text-gray-700">Ano letivo ativo</span>
                        </label>
                    </div>
                    <div>
                        <label for="al_data_inicio" class="block text-sm font-medium text-gray-700 mb-1">Início do Ano Letivo</label>
                        <input type="date" id="al_data_inicio" name="data_inicio"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="al_data_fim" class="block text-sm font-medium text-gray-700 mb-1">Término do Ano Letivo</label>
                        <input type="date" id="al_data_fim" name="data_fim"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="al_periodo_tipo" class="block text-sm font-medium text-gray-700 mb-1">Organização do Ano Letivo <span class="text-red-500">*</span></label>
                        <select id="al_periodo_tipo" name="periodo_tipo" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500 bg-white">
                            <?php foreach (\App\Core\PeriodoLetivo::TIPOS as $cod => $lab): ?>
                                <option value="<?= htmlspecialchars($cod) ?>" <?= $cod === 'bimestre' ? 'selected' : '' ?>><?= htmlspecialchars($organizacaoAnoLetivo[$cod] ?? $lab) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-xs text-gray-500 mt-1">Define os períodos letivos usados em prova, jornada, boletim e conselho. Ex.: Trimestral mostra 1º, 2º e 3º trimestre.</p>
                        <p id="al_periodo_tipo_aviso" class="hidden mt-2 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2"></p>
                        <div id="al-mapeamento-fields"></div>
                    </div>
                </div>
            </section>

            <section>
                <h3 id="al-periodos-titulo" class="text-lg font-semibold text-gray-900 border-b border-gray-200 pb-2 mb-4">Períodos Letivos</h3>
                <p class="text-xs text-gray-500 mb-3">Informe o início, o término e os dias letivos de cada período letivo. As datas precisam caber no ano letivo e não podem se sobrepor.</p>
                <div id="al-periodos" class="rounded-lg border border-gray-200 divide-y divide-gray-200"></div>
            </section>
        </div>

        <div class="shrink-0 px-6 sm:px-8 py-5 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
            <button type="button" data-csp-click="closeAnoLetivoDrawer"
                    class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                Cancelar
            </button>
            <button type="submit"
                    class="btn-primary-custom px-6 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                <span id="al-form-submit-label">Salvar</span>
            </button>
        </div>
    </form>
</aside>

<div id="modalMapaPeriodos" class="fixed inset-0 z-[80] hidden" role="dialog" aria-modal="true" aria-labelledby="modalMapaPeriodosTitulo">
    <div class="absolute inset-0 bg-black/50" data-csp-click="cancelarMapaPeriodos"></div>
    <div class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none overflow-y-auto">
        <div class="pointer-events-auto bg-white rounded-xl shadow-xl border border-gray-200 w-full max-w-lg my-4 overflow-hidden flex flex-col">
            <div class="px-5 py-4 border-b border-gray-200 flex items-start justify-between gap-3">
                <div>
                    <h3 id="modalMapaPeriodosTitulo" class="text-lg font-semibold text-gray-900">Para onde vai cada período letivo?</h3>
                    <p id="modalMapaPeriodosTexto" class="mt-1 text-sm text-gray-500"></p>
                </div>
                <button type="button" data-csp-click="cancelarMapaPeriodos" class="text-gray-400 hover:text-gray-600 p-1" aria-label="Fechar">
                    <i class="fa-solid fa-xmark text-xl"></i>
                </button>
            </div>
            <div id="modalMapaPeriodosLista" class="px-5 py-4 space-y-3 max-h-[60vh] overflow-y-auto"></div>
            <div class="px-5 py-4 border-t border-gray-200 flex flex-col-reverse sm:flex-row justify-end gap-3">
                <button type="button" data-csp-click="cancelarMapaPeriodos"
                        class="px-5 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                    Cancelar
                </button>
                <button type="button" id="mapa-periodos-confirmar" data-csp-click="confirmarMapaPeriodos"
                        class="btn-primary-custom px-5 py-2.5 rounded-lg font-semibold hover:opacity-90 transition-colors shadow-sm">
                    Confirmar
                </button>
            </div>
        </div>
    </div>
</div>

<script>
var anoLetivoDestinoAposSalvar = <?= json_encode((string) ($anoLetivoDestinoAposSalvar ?? ''), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
var anoLetivoSugerido = <?= isset($anoLetivoSugerido) && (int) $anoLetivoSugerido >= 2000 ? (int) $anoLetivoSugerido : 'null' ?>;
var PERIODOS_LETIVOS = <?= json_encode((function () use ($organizacaoAnoLetivo) {
    $mapa = [];
    foreach (\App\Core\PeriodoLetivo::TIPOS as $cod => $lab) {
        $rotulos = \App\Core\PeriodoLetivo::rotulosDoTipo($cod);
        if ($cod === 'etapa_unica') {
            $rotulos = [1 => 'Anual'];
        }
        $mapa[$cod] = [
            'nome' => $organizacaoAnoLetivo[$cod] ?? $lab,
            'campo' => \App\Core\PeriodoLetivo::rotuloCampo($cod),
            'rotulos' => $rotulos,
        ];
    }
    return $mapa;
})(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

var anoLetivoEdicao = { original: 'bimestre', usados: [], mapaPronto: false, periodosSalvos: [] };
var salvarAoConfirmarMapa = false;
var periodosManuais = false;

function limparMapeamento() {
    var box = document.getElementById('al-mapeamento-fields');
    if (box) { box.innerHTML = ''; }
    anoLetivoEdicao.mapaPronto = false;
}

function soData(valor) {
    return String(valor || '').substring(0, 10);
}

function parseIso(iso) {
    var partes = String(iso || '').split('-');
    if (partes.length !== 3) { return null; }
    var ano = parseInt(partes[0], 10);
    var mes = parseInt(partes[1], 10);
    var dia = parseInt(partes[2], 10);
    if (!ano || !mes || !dia) { return null; }
    return new Date(ano, mes - 1, dia);
}

function formatIso(data) {
    var mes = data.getMonth() + 1;
    var dia = data.getDate();
    return data.getFullYear()
        + '-' + (mes < 10 ? '0' : '') + mes
        + '-' + (dia < 10 ? '0' : '') + dia;
}

function dividirIntervalo(inicio, fim, quantidade) {
    var a = parseIso(inicio);
    var b = parseIso(fim);
    if (!a || !b || b < a || quantidade < 1) { return []; }
    var total = Math.round((b.getTime() - a.getTime()) / 86400000) + 1;
    if (total < quantidade) { return []; }
    var base = Math.floor(total / quantidade);
    var extra = total % quantidade;
    var cursor = new Date(a.getTime());
    var saida = [];
    for (var i = 0; i < quantidade; i++) {
        var tamanho = base + (i < extra ? 1 : 0);
        var ini = new Date(cursor.getTime());
        var end = new Date(cursor.getTime());
        end.setDate(end.getDate() + tamanho - 1);
        if (i === quantidade - 1 || end > b) { end = new Date(b.getTime()); }
        saida.push({ data_inicio: formatIso(ini), data_fim: formatIso(end) });
        cursor = new Date(end.getTime());
        cursor.setDate(cursor.getDate() + 1);
    }
    return saida;
}

function calendarioPadrao(tipo, ano, quantidade) {
    var saida = [];
    for (var n = 1; n <= quantidade; n++) {
        var mesInicio;
        var alcance;
        if (tipo === 'etapa_unica') {
            mesInicio = 1;
            alcance = 11;
        } else if (tipo === 'semestre') {
            mesInicio = n === 1 ? 1 : 7;
            alcance = 5;
        } else if (tipo === 'trimestre') {
            mesInicio = (n - 1) * 4 + 1;
            alcance = 3;
        } else {
            mesInicio = (n - 1) * 3 + 1;
            alcance = 2;
        }
        var mesFim = mesInicio + alcance;
        var fimDia = new Date(ano, mesFim, 0).getDate();
        saida.push({
            data_inicio: formatIso(new Date(ano, mesInicio - 1, 1)),
            data_fim: formatIso(new Date(ano, mesFim - 1, fimDia))
        });
    }
    return saida;
}

function sugerirDatas(tipo) {
    var info = PERIODOS_LETIVOS[tipo] || {};
    var chaves = Object.keys(info.rotulos || {});
    var inicio = document.getElementById('al_data_inicio').value;
    var fim = document.getElementById('al_data_fim').value;
    var ano = parseInt(document.getElementById('al_ano').value, 10);
    if (inicio && fim && fim >= inicio) {
        return dividirIntervalo(inicio, fim, chaves.length);
    }
    if (ano >= 2000 && ano <= 2100) {
        return calendarioPadrao(tipo, ano, chaves.length);
    }
    return [];
}

function atualizarLimitesPeriodos() {
    var inicio = document.getElementById('al_data_inicio').value;
    var fim = document.getElementById('al_data_fim').value;
    var limitar = inicio && fim && fim >= inicio;
    document.querySelectorAll('#al-periodos input[type="date"]').forEach(function (input) {
        if (limitar) {
            input.min = inicio;
            input.max = fim;
        } else {
            input.removeAttribute('min');
            input.removeAttribute('max');
        }
    });
    document.querySelectorAll('#al-periodos input[data-dias-letivos]').forEach(function (input) {
        var bloco = input.closest('.grid');
        var datas = bloco ? bloco.querySelectorAll('input[type="date"]') : [];
        var teto = 366;
        if (datas.length >= 2 && datas[0].value && datas[1].value && datas[1].value >= datas[0].value) {
            var a = parseIso(datas[0].value);
            var b = parseIso(datas[1].value);
            if (a && b) {
                teto = Math.round((b.getTime() - a.getTime()) / 86400000) + 1;
            }
        }
        input.max = String(Math.max(1, teto));
    });
}

function renderPeriodos(tipo, salvos) {
    var box = document.getElementById('al-periodos');
    var titulo = document.getElementById('al-periodos-titulo');
    if (!box || !titulo) { return; }
    var info = PERIODOS_LETIVOS[tipo] || PERIODOS_LETIVOS.bimestre || { rotulos: {}, campo: 'Período' };
    var rotulos = info.rotulos || {};
    var chaves = Object.keys(rotulos).map(function (k) { return parseInt(k, 10); }).filter(function (n) { return n > 0; });
    chaves.sort(function (a, b) { return a - b; });
    titulo.textContent = 'Períodos Letivos';
    var mapa = {};
    var usarSalvos = Array.isArray(salvos) && salvos.length > 0;
    if (usarSalvos) {
        salvos.forEach(function (p) { mapa[parseInt(p.numero, 10)] = p; });
    }
    var sugestao = usarSalvos ? [] : sugerirDatas(tipo);
    box.innerHTML = '';
    chaves.forEach(function (n, idx) {
        var salvo = mapa[n] || {};
        var sug = sugestao[idx] || {};
        var ini = soData(salvo.data_inicio || sug.data_inicio || '');
        var fim = soData(salvo.data_fim || sug.data_fim || '');
        var rotulo = rotulos[n] || rotulos[String(n)] || (n + 'º período');
        var dias = salvo.dias_letivos != null && salvo.dias_letivos !== '' ? String(salvo.dias_letivos) : '';
        var row = document.createElement('div');
        row.className = 'px-3 py-3';
        var nome = document.createElement('div');
        nome.className = 'text-sm font-medium text-gray-800 mb-2';
        nome.textContent = rotulo;
        var campos = document.createElement('div');
        campos.className = 'grid grid-cols-1 ' + (AL_COM_PRAZO ? 'sm:grid-cols-4' : 'sm:grid-cols-3') + ' gap-3';
        campos.appendChild(campoDataPeriodo('Início', 'periodos[' + n + '][data_inicio]', 'al_periodo_' + n + '_inicio', ini));
        campos.appendChild(campoDataPeriodo('Término', 'periodos[' + n + '][data_fim]', 'al_periodo_' + n + '_fim', fim));
        campos.appendChild(campoNumeroPeriodo('Dias Letivos', 'periodos[' + n + '][dias_letivos]', 'al_periodo_' + n + '_dias', dias));
        if (AL_COM_PRAZO) {
            campos.appendChild(campoPrazoPeriodo(n, salvo));
        }
        row.appendChild(nome);
        row.appendChild(campos);
        box.appendChild(row);
    });
    atualizarLimitesPeriodos();
}

// Escopo do Item 2: o campo só existe na escola com o padrão Educa.
var AL_COM_PRAZO = <?= \App\Core\PadraoEduca::ativo() ? 'true' : 'false' ?>;

// Decisões 24 e 28: prazo de lançamento (corte). Vazio = término + 7 dias; os períodos que
// terminaram antes da data de corte existir ficam "sem corte" até a escola gravar um prazo.
function campoPrazoPeriodo(n, salvo) {
    var id = 'al_periodo_' + n + '_prazo';
    var wrap = campoDataPeriodo('Prazo de lançamento', 'periodos[' + n + '][prazo_lancamento]', id, soData(salvo.prazo_lancamento || ''));
    var input = wrap.querySelector('input');
    input.required = false;
    var dica = document.createElement('p');
    dica.className = 'mt-1 text-xs text-gray-500';
    if (salvo.prazo_origem === 'sem_corte') {
        dica.textContent = 'Sem corte (período anterior à data de corte). Grave um prazo para travar.';
        dica.className = 'mt-1 text-xs font-medium text-amber-700';
    } else if (salvo.prazo_padrao && !salvo.prazo_lancamento) {
        dica.textContent = 'Vazio: ' + salvo.prazo_padrao.split('-').reverse().join('/') + ' (término + 7 dias).';
    } else {
        dica.textContent = 'Vazio: término + 7 dias.';
    }
    wrap.appendChild(dica);
    return wrap;
}

function campoDataPeriodo(rotulo, name, id, valor) {
    var wrap = document.createElement('div');
    var label = document.createElement('label');
    label.htmlFor = id;
    label.className = 'block text-xs font-medium text-gray-600 mb-1';
    label.textContent = rotulo;
    var input = document.createElement('input');
    input.type = 'date';
    input.id = id;
    input.name = name;
    input.required = true;
    input.value = valor;
    input.className = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500';
    wrap.appendChild(label);
    wrap.appendChild(input);
    return wrap;
}

function campoNumeroPeriodo(rotulo, name, id, valor) {
    var wrap = document.createElement('div');
    var label = document.createElement('label');
    label.htmlFor = id;
    label.className = 'block text-xs font-medium text-gray-600 mb-1';
    label.textContent = rotulo;
    var input = document.createElement('input');
    input.type = 'number';
    input.id = id;
    input.name = name;
    input.required = true;
    input.min = '1';
    input.max = '366';
    input.setAttribute('data-dias-letivos', '1');
    input.step = '1';
    input.inputMode = 'numeric';
    input.value = valor;
    input.className = 'w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500';
    wrap.appendChild(label);
    wrap.appendChild(input);
    return wrap;
}

function aoMudarLimitesDoAno() {
    if (periodosManuais) {
        atualizarLimitesPeriodos();
        return;
    }
    renderPeriodos(document.getElementById('al_periodo_tipo').value, null);
}

function prepararDivisao(tipo, temCadastros, usados, periodosSalvos) {
    var sel = document.getElementById('al_periodo_tipo');
    var aviso = document.getElementById('al_periodo_tipo_aviso');
    sel.disabled = false;
    sel.value = tipo || 'bimestre';
    anoLetivoEdicao.original = sel.value || 'bimestre';
    anoLetivoEdicao.usados = Array.isArray(usados) ? usados : [];
    anoLetivoEdicao.periodosSalvos = Array.isArray(periodosSalvos) ? periodosSalvos : [];
    periodosManuais = anoLetivoEdicao.periodosSalvos.length > 0;
    limparMapeamento();
    renderPeriodos(sel.value, periodosManuais ? anoLetivoEdicao.periodosSalvos : null);
    if (temCadastros && anoLetivoEdicao.usados.length) {
        var nomes = anoLetivoEdicao.usados.map(function (p) { return p.rotulo; }).join(', ');
        aviso.textContent = 'Já existem cadastros neste ano letivo (' + nomes + '). Ao mudar a organização do ano letivo, você indica para qual período letivo cada um vai.';
        aviso.classList.remove('hidden');
    } else {
        aviso.textContent = '';
        aviso.classList.add('hidden');
    }
}

function rotuloTipo(cod) {
    var info = PERIODOS_LETIVOS[cod];
    return info ? info.nome : cod;
}

function abrirModalMapeamento(salvarDepois) {
    var novo = document.getElementById('al_periodo_tipo').value;
    var info = PERIODOS_LETIVOS[novo] || { rotulos: {} };
    var rotulos = info.rotulos || {};
    var chaves = Object.keys(rotulos);
    salvarAoConfirmarMapa = !!salvarDepois;
    document.getElementById('modalMapaPeriodosTexto').textContent =
        'A organização do ano letivo passa de ' + rotuloTipo(anoLetivoEdicao.original) + ' para ' + rotuloTipo(novo) + '. Pode juntar dois períodos letivos no mesmo destino, como o 3º e o 4º bimestre no 3º trimestre. Onde a turma já existe nos dois, fica o cadastro do período letivo que já ocupa esse lugar.';
    var lista = document.getElementById('modalMapaPeriodosLista');
    lista.innerHTML = '';
    anoLetivoEdicao.usados.forEach(function (p) {
        var origem = parseInt(p.numero, 10);
        var row = document.createElement('div');
        row.className = 'grid grid-cols-1 sm:grid-cols-[1fr_auto_1fr] gap-2 items-center';
        var de = document.createElement('div');
        de.className = 'text-sm font-medium text-gray-800';
        de.textContent = p.rotulo || (origem + 'º');
        var seta = document.createElement('div');
        seta.className = 'text-gray-400 text-center hidden sm:block';
        seta.textContent = '→';
        var sel = document.createElement('select');
        sel.className = 'w-full px-3 py-2 border border-gray-300 rounded-lg bg-white text-sm';
        sel.setAttribute('data-origem', String(origem));
        sel.required = true;
        chaves.forEach(function (k) {
            var opt = document.createElement('option');
            opt.value = k;
            opt.textContent = rotulos[k];
            if (parseInt(k, 10) === origem || (origem > chaves.length && parseInt(k, 10) === chaves.length)) {
                opt.selected = true;
            }
            sel.appendChild(opt);
        });
        row.appendChild(de);
        row.appendChild(seta);
        row.appendChild(sel);
        lista.appendChild(row);
    });
    document.getElementById('mapa-periodos-confirmar').textContent = salvarAoConfirmarMapa ? 'Confirmar e salvar' : 'Confirmar';
    document.getElementById('modalMapaPeriodos').classList.remove('hidden');
}

function fecharModalMapeamento() {
    document.getElementById('modalMapaPeriodos').classList.add('hidden');
    salvarAoConfirmarMapa = false;
}

function cancelarMapaPeriodos() {
    var salvar = salvarAoConfirmarMapa;
    fecharModalMapeamento();
    if (!salvar && !anoLetivoEdicao.mapaPronto) {
        document.getElementById('al_periodo_tipo').value = anoLetivoEdicao.original;
        limparMapeamento();
        periodosManuais = anoLetivoEdicao.periodosSalvos.length > 0;
        renderPeriodos(
            anoLetivoEdicao.original,
            periodosManuais ? anoLetivoEdicao.periodosSalvos : null
        );
    }
}

function confirmarMapaPeriodos() {
    var selects = document.querySelectorAll('#modalMapaPeriodosLista select[data-origem]');
    var box = document.getElementById('al-mapeamento-fields');
    box.innerHTML = '';
    var ok = true;
    selects.forEach(function (sel) {
        if (!sel.value) { ok = false; return; }
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'mapeamento[' + sel.getAttribute('data-origem') + ']';
        input.value = sel.value;
        box.appendChild(input);
    });
    if (!ok) {
        alert('Escolha o período letivo de cada linha.');
        return;
    }
    anoLetivoEdicao.mapaPronto = true;
    var salvar = salvarAoConfirmarMapa;
    fecharModalMapeamento();
    if (salvar) { enviarAnoLetivo(); }
}

function tipoPeriodoPadraoNovoAno() {
    var anoRef = parseInt(anoLetivoSugerido, 10) || 0;
    if (!anoRef && window.PeriodoLetivoUI && typeof window.PeriodoLetivoUI.padrao === 'object') {
        anoRef = parseInt(window.PeriodoLetivoUI.padrao.ano, 10) || 0;
    }
    if (window.PeriodoLetivoUI && typeof window.PeriodoLetivoUI.doAno === 'function' && anoRef > 0) {
        var info = window.PeriodoLetivoUI.doAno(anoRef - 1) || window.PeriodoLetivoUI.doAno(anoRef);
        var tipo = info && info.tipo ? String(info.tipo) : '';
        if (tipo === 'trimestre' || tipo === 'semestre' || tipo === 'etapa_unica' || tipo === 'bimestre') {
            return tipo;
        }
    }
    return 'bimestre';
}

function openAnoLetivoDrawer(id) {
    var form = document.getElementById('ano-letivo-form');
    anoLetivoEdicao.usados = [];
    limparMapeamento();

    if (!id) {
        form.reset();
        document.getElementById('al_id').value = '';
        document.getElementById('al_ativo').checked = true;
        prepararDivisao(tipoPeriodoPadraoNovoAno(), false, []);
        form.dataset.mode = 'create';
        document.getElementById('anoLetivoDrawerTitle').textContent = 'Novo Ano Letivo';
        document.getElementById('al-form-submit-label').textContent = 'Salvar';
        if (anoLetivoSugerido) {
            document.getElementById('al_ano').value = String(anoLetivoSugerido);
            aoMudarLimitesDoAno();
        }
        showAnoLetivoDrawer();
        return;
    }

    document.getElementById('al_id').value = '';
    form.dataset.mode = 'edit';
    document.getElementById('anoLetivoDrawerTitle').textContent = 'Editar Ano Letivo';
    document.getElementById('al-form-submit-label').textContent = 'Salvar Alterações';
    var avisoTipo = document.getElementById('al_periodo_tipo_aviso');
    if (avisoTipo) {
        avisoTipo.textContent = '';
        avisoTipo.classList.add('hidden');
    }
    showAnoLetivoDrawer();

    fetch('<?= URL ?>/admin/ano-letivo/' + id + '/dados')
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.success) { alert('Erro: ' + (data.error || '')); closeAnoLetivoDrawer(); return; }
            document.getElementById('al_id').value = data.item.id;
            document.getElementById('al_ano').value = data.item.ano;
            document.getElementById('al_ativo').checked = !!parseInt(data.item.ativo, 10);
            document.getElementById('al_data_inicio').value = soData(data.item.data_inicio);
            document.getElementById('al_data_fim').value = soData(data.item.data_fim);
            prepararDivisao(
                data.item.periodo_tipo || 'bimestre',
                !!data.tem_cadastros,
                data.periodos_usados || [],
                data.item.periodos || []
            );
        })
        .catch(function () { alert('Erro de conexão.'); closeAnoLetivoDrawer(); });
}

function showAnoLetivoDrawer() {
    document.getElementById('anoLetivoDrawerBackdrop').classList.remove('hidden');
    var drawer = document.getElementById('anoLetivoDrawer');
    drawer.setAttribute('aria-hidden', 'false');
    requestAnimationFrame(function () { drawer.classList.remove('translate-x-full'); });
}

function closeAnoLetivoDrawer() {
    fecharModalMapeamento();
    var drawer = document.getElementById('anoLetivoDrawer');
    drawer.classList.add('translate-x-full');
    drawer.setAttribute('aria-hidden', 'true');
    setTimeout(function () { document.getElementById('anoLetivoDrawerBackdrop').classList.add('hidden'); }, 300);
}

function enviarAnoLetivo() {
    var form = document.getElementById('ano-letivo-form');
    var mode = form.dataset.mode;
    var id = document.getElementById('al_id').value;
    var url = mode === 'create' ? '<?= URL ?>/admin/ano-letivo' : '<?= URL ?>/admin/ano-letivo/' + id + '/update';
    var fd = new FormData(form);
    fd.set('periodo_tipo', document.getElementById('al_periodo_tipo').value);
    fetch(url, { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (result) {
            if (result.success) {
                if (mode === 'create' && anoLetivoDestinoAposSalvar && result.id) {
                    var sep = anoLetivoDestinoAposSalvar.indexOf('?') >= 0 ? '&' : '?';
                    window.location.href = anoLetivoDestinoAposSalvar + sep + 'ano_letivo_id=' + encodeURIComponent(result.id);
                    return;
                }
                window.location.reload();
                return;
            }
            alert('Erro: ' + (result.error || 'Não foi possível salvar.'));
        })
        .catch(function () { alert('Erro de conexão. Tente novamente.'); });
}

document.getElementById('al_periodo_tipo').addEventListener('change', function () {
    var form = document.getElementById('ano-letivo-form');
    limparMapeamento();
    if (this.value === anoLetivoEdicao.original && anoLetivoEdicao.periodosSalvos.length) {
        periodosManuais = true;
        renderPeriodos(this.value, anoLetivoEdicao.periodosSalvos);
    } else {
        periodosManuais = false;
        renderPeriodos(this.value, null);
    }
    if (form.dataset.mode !== 'edit') { return; }
    if (this.value === anoLetivoEdicao.original || !anoLetivoEdicao.usados.length) { return; }
    abrirModalMapeamento(false);
});

['al_ano', 'al_data_inicio', 'al_data_fim'].forEach(function (id) {
    document.getElementById(id).addEventListener('change', aoMudarLimitesDoAno);
});

document.getElementById('al-periodos').addEventListener('input', function () {
    periodosManuais = true;
});
document.getElementById('al-periodos').addEventListener('change', function () {
    atualizarLimitesPeriodos();
});

document.getElementById('ano-letivo-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var sel = document.getElementById('al_periodo_tipo');
    if (this.dataset.mode === 'edit' && sel.value !== anoLetivoEdicao.original && anoLetivoEdicao.usados.length && !anoLetivoEdicao.mapaPronto) {
        abrirModalMapeamento(true);
        return;
    }
    enviarAnoLetivo();
});

document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') { return; }
    var modal = document.getElementById('modalMapaPeriodos');
    if (modal && !modal.classList.contains('hidden')) {
        cancelarMapaPeriodos();
        return;
    }
    var detalheLog = document.getElementById('anoLetivoLogDetalheDrawer');
    if (detalheLog && detalheLog.getAttribute('aria-hidden') === 'false' && typeof fecharDetalheLogAnoLetivo === 'function') {
        fecharDetalheLogAnoLetivo();
        return;
    }
    var painelLog = document.getElementById('anoLetivoLogsDrawer');
    if (painelLog && painelLog.getAttribute('aria-hidden') === 'false' && typeof closeAnoLetivoLogsDrawer === 'function') {
        closeAnoLetivoLogsDrawer();
        return;
    }
    closeAnoLetivoDrawer();
});
</script>
