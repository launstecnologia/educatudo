<script>
(function () {
    var formItem = document.getElementById('plan-item-form');
    var form = formItem || document.getElementById('plan-form');
    if (!form || !document.getElementById('pi_valor_base')) return;
    var PLAN_ID = <?= (int) (is_array($plan ?? null) ? ($plan['id'] ?? 0) : 0) ?>;
    var URL_BASE = <?= json_encode(rtrim((string) URL, '/'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var ANO_FIXO = <?= (int) (preg_replace('/\D+/', '', (string) (is_array($plan ?? null) ? ($plan['ano_letivo_nome'] ?? '') : '')) ?: date('Y')) ?>;
    function anoLetivoSelecionado() {
        var sel = document.getElementById('plan_ano_letivo_id');
        if (sel && sel.options[sel.selectedIndex]) {
            var n = parseInt(String(sel.options[sel.selectedIndex].text).replace(/\D+/g, ''), 10);
            if (n >= 2000 && n <= 2100) return n;
        }
        return ANO_FIXO;
    }
    var inputValor = document.getElementById('pi_valor_base');
    var inputEntrada = document.getElementById('pi_valor_entrada');
    var fext = document.getElementById('pi_fext');
    var wrapperInst = document.getElementById('pi-nome-instituicao-wrapper');
    var submitBtn = formItem ? formItem.querySelector('button[type="submit"]') : null;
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
        var ano = anoLetivoSelecionado();
        return el('pi_ano_cobranca').value === 'ano_letivo' ? ano : (ano - 1);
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
        var primeiro = parseInt(entradaMesesEstado[0], 10);
        if (primeiro !== 0 && (primeiro < 1 || primeiro > 12)) primeiro = 0;
        entradaMesesEstado[0] = primeiro;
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
        if (primeiro >= 1 && primeiro <= 12) usados[primeiro] = true;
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
        var habEl = el('pi_entrada_habilitada');
        var nEntEnvio = el('pi_entrada_num_parcelas_envio');
        var mesIni = Math.max(1, Math.min(12, parseInt(el('pi_mes_inicio_ui').value, 10) || 1));
        el('pi_num_parcelas').value = s.hab ? String(Math.min(13, s.nSaldo + 1)) : String(s.nSaldo);
        el('pi_mes_inicio').value = String(mesIni);
        var deslocFim = (s.nSaldo - 1) * passoMeses(s.nSaldo);
        el('pi_mes_fim').value = String(((mesIni - 1 + deslocFim) % 12) + 1);
        if (habEl) habEl.value = s.hab ? '1' : '0';
        if (nEntEnvio) nEntEnvio.value = s.hab ? String(s.nEnt) : '0';
        if (selEnt) selEnt.disabled = !s.hab;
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
            sel.options[i].text = dataLabel(parseInt(sel.options[i].value, 10), anoLetivoSelecionado());
        }
        if (atual) sel.value = atual;
    }
    function renderPrimeiroVencimento() {
        var sel = el('pi_primeiro_venc_entrada');
        if (!sel) return;
        var atual = (entradaMesesEstado && entradaMesesEstado.length) ? parseInt(entradaMesesEstado[0], 10) : 0;
        if (atual !== 0 && (atual < 1 || atual > 12)) atual = 0;
        var ano = anoExibicao();
        var html = '<option value="contratacao"' + (atual === 0 ? ' selected' : '') + '>Na contratação</option>';
        for (var m = 1; m <= 12; m++) {
            html += '<option value="' + m + '"' + (m === atual ? ' selected' : '') + '>' + dataLabel(m, ano) + '</option>';
        }
        sel.innerHTML = html;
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
            var primeiro = (entradaMesesEstado && entradaMesesEstado.length) ? parseInt(entradaMesesEstado[0], 10) : 0;
            linha(primeiro >= 1 && primeiro <= 12 ? dataLabel(primeiro, ano) : 'Na contratação', textoBrl(partes[0] || 0));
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
                var anoM = anoLetivoSelecionado() + Math.floor((mesIni - 1 + desloc) / 12);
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
        renderPrimeiroVencimento();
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
        if (t.id === 'pi_primeiro_venc_entrada') {
            var escolhido = t.value === 'contratacao' ? 0 : (parseInt(t.value, 10) || 0);
            if (!entradaMesesEstado.length) entradaMesesEstado = [0];
            entradaMesesEstado[0] = escolhido;
            if (escolhido >= 1 && escolhido <= 12) {
                for (var j = 1; j < entradaMesesEstado.length; j++) {
                    if (entradaMesesEstado[j] !== escolhido) continue;
                    for (var livre = 1; livre <= 12; livre++) {
                        if (entradaMesesEstado.indexOf(livre) < 0) {
                            entradaMesesEstado[j] = livre;
                            break;
                        }
                    }
                }
            }
            atualizar();
            return;
        }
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
    function valorParaEnvio(texto) {
        texto = String(texto || '').trim();
        if (texto.indexOf(',') >= 0) {
            return texto.replace(/\./g, '').replace(',', '.');
        }
        return texto;
    }
    function normalizarEnvio() {
        atualizar();
        var s = ler();
        var habEl = el('pi_entrada_habilitada');
        var nEntEnvio = el('pi_entrada_num_parcelas_envio');
        if (habEl) habEl.value = s.hab ? '1' : '0';
        if (nEntEnvio) nEntEnvio.value = s.hab ? String(s.nEnt) : '0';
        if (!s.hab && inputEntrada) inputEntrada.value = '';
        [inputValor, inputEntrada].forEach(function (node) {
            if (node && node.value) node.value = valorParaEnvio(node.value);
        });
        var jsonEl = el('pi_entrada_meses_json');
        if (jsonEl) jsonEl.value = JSON.stringify(s.hab ? (entradaMesesEstado || []) : []);
    }
    if (formItem) {
        formItem.addEventListener('submit', function (e) {
            if (formItem.dataset.mode === 'edit' && !el('pi_id').value) {
                e.preventDefault();
                return;
            }
            normalizarEnvio();
        });
    }
    window.normalizarCobrancaParaEnvio = normalizarEnvio;

    function prepararNovo() {
        if (formItem) formItem.reset();
        else {
            if (el('pi_descricao')) el('pi_descricao').value = '';
            if (inputValor) inputValor.value = '';
            if (el('pi_dia_vencimento')) el('pi_dia_vencimento').value = '';
            if (el('pi_nome_instituicao')) el('pi_nome_instituicao').value = '';
            if (el('pi_unidade_id')) el('pi_unidade_id').value = '';
            if (fext) fext.checked = false;
        }
        if (el('pi_id')) el('pi_id').value = '';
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

    window.prepararCobrancaPlano = prepararNovo;
    window.aplicarCobrancaPlano = aplicarItem;
    var anoSel = document.getElementById('plan_ano_letivo_id');
    if (anoSel) anoSel.addEventListener('change', atualizar);
    if (!formItem) {
        atualizar();
        return;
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
