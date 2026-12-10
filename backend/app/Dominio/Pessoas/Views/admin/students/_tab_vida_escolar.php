<?php
$esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$alunoId = (int) ($student['id'] ?? $aluno_id ?? 0);
$base = URL . '/admin/students/' . $alunoId . '/vida-escolar';
$token = (string) ($csrf_token ?? '');
$prontuario = is_array($vida_escolar_prontuario ?? null) ? $vida_escolar_prontuario : [];
$capa = is_array($prontuario['capa'] ?? null) ? $prontuario['capa'] : [];
$links = is_array($prontuario['links'] ?? null) ? $prontuario['links'] : [];
$fichaId = (int) ($prontuario['ficha_id'] ?? ($_GET['ficha_id'] ?? 0));
$aluno = is_array($prontuario['aluno'] ?? null) ? $prontuario['aluno'] : $student;
$matricula = is_array($prontuario['matricula'] ?? null) ? $prontuario['matricula'] : ($matriculaAtual ?? []);
$unidade = is_array($prontuario['unidade'] ?? null) ? $prontuario['unidade'] : [];
$sed = is_array($prontuario['sed'] ?? null) ? $prontuario['sed'] : ['itens' => []];
$inep = is_array($prontuario['inep'] ?? null) ? $prontuario['inep'] : ['edicoes' => []];
$docs_checklist = is_array($prontuario['docs_checklist'] ?? null) ? $prontuario['docs_checklist'] : ['itens' => []];
$docs_recebidos = is_array($prontuario['docs_recebidos'] ?? null) ? $prontuario['docs_recebidos'] : [];
$documentos = $docs_recebidos;
$historicos = is_array($prontuario['historicos'] ?? null) ? $prontuario['historicos'] : [];
$resultados = is_array($prontuario['resultados'] ?? null) ? $prontuario['resultados'] : [];
$emissoes = is_array($prontuario['emissoes'] ?? null) ? $prontuario['emissoes'] : [];
$fichas = is_array($prontuario['fichas'] ?? null) ? $prontuario['fichas'] : [];
$quadro = $prontuario['quadro'] ?? null;
$quadro_impressao_html = (string) ($prontuario['quadro_impressao_html'] ?? '');
$trajetoria = is_array($prontuario['trajetoria'] ?? null) ? $prontuario['trajetoria'] : ['anos' => []];
$importacoes = is_array($prontuario['importacoes'] ?? null) ? $prontuario['importacoes'] : [];
$materias = is_array($prontuario['materias'] ?? null) ? $prontuario['materias'] : [];
$componentes_turma = is_array($prontuario['componentes_turma'] ?? null) ? $prontuario['componentes_turma'] : [];
$componentes_origem = is_array($prontuario['componentes_origem'] ?? null) ? $prontuario['componentes_origem'] : [];
$schema_pronto = !empty($prontuario['schema_pronto'] ?? $vida_escolar_schema ?? false);
$periodos = is_array($prontuario['periodos'] ?? null) ? $prontuario['periodos'] : [1 => '1º', 2 => '2º', 3 => '3º', 4 => '4º', 0 => 'FINAL'];
$aluno_id = $alunoId;
$ficha_id = $fichaId;
$csrf_token = $token;
$ai_job_id = (int) ($_GET['ai_job'] ?? $ai_job_id ?? 0);
$pode_ler_ia = !empty($vida_escolar_pode_ler_ia);
$podeVidaEscolar = !empty($admin_permissions['vida_escolar']['visualizar']);
$podeNotasTab = !empty($admin_permissions['tab_notas']['visualizar']);
$podeBoletimTab = !empty($admin_permissions['tab_boletim']['visualizar']);

$veAbasValidas = ['boletim', 'notas', 'trajetoria', 'documentos', 'conferencia'];
$veAbaPedido = strtolower(trim((string) ($_GET['ve_aba'] ?? $_GET['aba'] ?? '')));
$veAba = $veAbaPedido !== '' ? $veAbaPedido : 'boletim';
if ($veAba === 'identidade' || $veAba === 'dossie') {
    $veAba = 'boletim';
}
if (!in_array($veAba, $veAbasValidas, true)) {
    $veAba = 'boletim';
}
if ($veAbaPedido === '' && !$podeVidaEscolar && $podeNotasTab) {
    $veAba = 'notas';
}

$fichaUrl = URL . '/admin/students/' . $alunoId;
$hrefAba = static function (string $nome, array $extra = []) use ($fichaUrl, $fichaId): string {
    $q = array_merge(['tab' => 'vida-escolar', 've_aba' => $nome], $extra);
    if ($fichaId > 0 && !isset($q['ficha_id'])) {
        $q['ficha_id'] = $fichaId;
    }
    return $fichaUrl . '?' . http_build_query($q);
};

$veAbas = [
    'boletim' => ['label' => 'Boletim', 'icon' => 'fa-table', 'perm_key' => 'vida_escolar'],
    'notas' => ['label' => 'Notas', 'icon' => 'fa-list-ol', 'perm_key' => 'tab_notas'],
    'trajetoria' => ['label' => 'Trajetória', 'icon' => 'fa-timeline', 'perm_key' => 'vida_escolar'],
    'documentos' => ['label' => 'Histórico / emissões', 'icon' => 'fa-folder-open', 'perm_key' => 'vida_escolar'],
    'conferencia' => ['label' => 'SED / INEP', 'icon' => 'fa-clipboard-check', 'perm_key' => 'vida_escolar'],
];
$modDir = \App\Core\ViewPaths::modulo('vida-escolar/Views/admin');
$mostrarCapa = $podeVidaEscolar && $prontuario !== [];
$escolaAnterior = trim((string) ($prontuario['escola_anterior'] ?? ''));
$veioDeFora = $escolaAnterior !== '';
if ($escolaAnterior === '') {
    foreach (is_array($trajetoria['anos'] ?? null) ? $trajetoria['anos'] : [] as $anoVe) {
        if (!is_array($anoVe) || ($anoVe['origem'] ?? '') !== 'externo') {
            continue;
        }
        $veioDeFora = true;
        $nomeVe = trim((string) ($anoVe['escola_nome'] ?? ''));
        if ($nomeVe !== '' && $nomeVe !== 'Esta instituição') {
            $escolaAnterior = $nomeVe;
            break;
        }
    }
}
if (!$veioDeFora) {
    foreach ($importacoes as $impVe) {
        if (!is_array($impVe)) {
            continue;
        }
        $nomeVe = trim((string) ($impVe['escola_origem'] ?? ''));
        if ($nomeVe !== '') {
            $veioDeFora = true;
            $escolaAnterior = $nomeVe;
            break;
        }
    }
}
$veBannerOrigem = true;
?>
<div class="space-y-5">
    <?php if ($podeVidaEscolar && empty($schema_pronto)): ?>
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-amber-900 text-sm">
        Aplique a migration <code>2026_08_25_vida_escolar</code> no Master para gravar a ficha oficial. O prontuário já mostra cadastro, SED/INEP e documentos emitidos.
    </div>
    <?php endif; ?>

    <?php if ($mostrarCapa): ?>
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
        <?php
        $resumoCards = [
            ['label' => 'Situação', 'value' => (string) ($capa['situacao'] ?? '—'), 'icon' => 'fa-user-graduate', 'valueClass' => 'text-gray-900', 'iconClass' => 'bg-slate-100 text-slate-600'],
            ['label' => 'Ficha do ano', 'value' => (string) ($capa['status_ficha_label'] ?? 'Sem ficha'), 'icon' => 'fa-table', 'valueClass' => 'text-gray-900', 'iconClass' => 'bg-blue-50 text-blue-600'],
            ['label' => 'Documentos', 'value' => (string) ($capa['docs_txt'] ?? '—'), 'icon' => 'fa-folder-open', 'valueClass' => !empty($capa['docs_ok']) ? 'text-green-700' : 'text-amber-700', 'iconClass' => 'bg-amber-50 text-amber-600'],
            ['label' => 'SED / INEP', 'value' => (string) ($capa['sed_txt'] ?? '—'), 'icon' => 'fa-clipboard-check', 'valueClass' => !empty($capa['sed_ok']) ? 'text-green-700' : 'text-amber-700', 'iconClass' => 'bg-green-50 text-green-600'],
        ];
        foreach ($resumoCards as $card):
        ?>
        <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500"><?= $esc($card['label']) ?></p>
                    <p class="mt-1 text-lg font-bold leading-tight <?= $esc($card['valueClass']) ?>"><?= $esc($card['value']) ?></p>
                </div>
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl <?= $esc($card['iconClass']) ?>">
                    <i class="fa-solid <?= $esc($card['icon']) ?> text-sm"></i>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($veioDeFora): ?>
    <div class="rounded-xl border border-violet-200 bg-violet-50 px-4 py-3 text-sm text-violet-950">
        <p class="font-semibold">Veio de outra escola<?= $escolaAnterior !== '' ? ': ' . $esc($escolaAnterior) : '' ?></p>
        <p class="mt-1 text-violet-900">Os anos já concluídos ficam na Trajetória, separados do boletim desta escola.</p>
    </div>
    <?php endif; ?>

    <div class="flex flex-wrap gap-2 text-sm">
        <?php foreach ($veAbas as $chave => $meta): ?>
            <button type="button"
                    class="ve-pill px-3 py-1.5 rounded-full <?= $veAba === $chave ? 'bg-primary text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' ?>"
                    data-ve-aba="<?= $esc($chave) ?>"
                    <?php if (!empty($meta['perm_key'])): ?>data-perm-key="<?= $esc($meta['perm_key']) ?>" data-perm-action="visualizar"<?php endif; ?>
                    data-csp-click="selecionarVeAba" data-csp-arg="<?= $esc($chave) ?>">
                <i class="fa-solid <?= $esc($meta['icon']) ?> mr-1 text-xs"></i><?= $esc($meta['label']) ?>
            </button>
        <?php endforeach; ?>
    </div>

    <div id="ve-painel-boletim" class="ve-painel <?= $veAba === 'boletim' ? '' : 'hidden' ?>" data-ve-aba="boletim">
        <?php
        // Na Vida do Aluno as notas vêm do boletim gerado: só leitura; observação continua editável.
        $boletim_notas_somente_leitura = true;
        $partial = $modDir . '/_aba_boletim.php';
        if ($podeVidaEscolar && is_file($partial)) {
            include $partial;
        } elseif ($podeVidaEscolar) {
            echo '<p class="text-sm text-slate-500">Não foi possível carregar o boletim oficial.</p>';
        }
        ?>
    </div>

    <div id="ve-painel-notas" class="ve-painel <?= $veAba === 'notas' ? '' : 'hidden' ?>" data-ve-aba="notas" data-perm-key="tab_notas" data-perm-action="visualizar">
        <div class="student-card">
            <div class="student-card-body"
                 id="ve-notas-lazy"
                 data-lazy-ve="notas"
                 data-lazy-loaded="0"
                 data-aluno-id="<?= (int) ($student['id'] ?? $aluno_id ?? 0) ?>">
                <div class="text-center py-10 text-slate-500 text-sm">
                    <i class="fa-solid fa-spinner fa-spin mr-2" aria-hidden="true"></i>
                    Carregando demonstrativo de notas…
                </div>
            </div>
        </div>
    </div>

    <?php foreach (['trajetoria', 'documentos', 'conferencia'] as $veChave): ?>
    <div id="ve-painel-<?= $esc($veChave) ?>" class="ve-painel <?= $veAba === $veChave ? '' : 'hidden' ?>" data-ve-aba="<?= $esc($veChave) ?>">
        <?php
        $partial = $modDir . '/_aba_' . $veChave . '.php';
        if ($podeVidaEscolar && is_file($partial)) {
            include $partial;
        } elseif ($podeVidaEscolar) {
            echo '<div class="student-card"><div class="student-card-body"><p class="text-sm text-slate-500">Conteúdo indisponível.</p></div></div>';
        }
        ?>
    </div>
    <?php endforeach; ?>
</div>
<script>
function selecionarVeAba(nome) {
    if (typeof veFecharLancarEscola === 'function') veFecharLancarEscola();
    if (typeof fecharModalNotasAluno === 'function') fecharModalNotasAluno();
    if (!nome) nome = 'boletim';
    document.querySelectorAll('.ve-painel').forEach(function (painel) {
        var ativa = painel.getAttribute('data-ve-aba') === nome;
        painel.classList.toggle('hidden', !ativa);
    });
    document.querySelectorAll('.ve-pill').forEach(function (btn) {
        var ativa = btn.getAttribute('data-ve-aba') === nome;
        btn.classList.toggle('bg-primary', ativa);
        btn.classList.toggle('text-white', ativa);
        btn.classList.toggle('bg-gray-100', !ativa);
        btn.classList.toggle('text-gray-700', !ativa);
    });
    try {
        var url = new URL(window.location.href);
        url.searchParams.set('tab', 'vida-escolar');
        url.searchParams.set('ve_aba', nome);
        history.replaceState(null, '', url.pathname + url.search + url.hash);
    } catch (e) {}
    if (nome === 'notas') {
        carregarVeNotasSobDemanda();
    }
    if (nome === 'boletim' && typeof carregarVeQuadroImpressaoSobDemanda === 'function') {
        carregarVeQuadroImpressaoSobDemanda();
    }
}

function carregarVeNotasSobDemanda() {
    var box = document.getElementById('ve-notas-lazy');
    if (!box || box.getAttribute('data-lazy-loaded') === '1') {
        return;
    }
    var alunoId = parseInt(box.getAttribute('data-aluno-id') || '0', 10) || 0;
    if (alunoId <= 0) {
        return;
    }
    box.setAttribute('data-lazy-loaded', '1');
    fetch(<?= json_encode(URL . '/admin/students/', JSON_UNESCAPED_SLASHES) ?> + alunoId + '/tab/notas', { credentials: 'same-origin' })
        .then(function (r) {
            if (!r.ok) { throw new Error('HTTP ' + r.status); }
            return r.text();
        })
        .then(function (html) {
            box.innerHTML = html;
            // innerHTML não executa <script>; reativa o JS do fragmento (abas/modal).
            box.querySelectorAll('script').forEach(function (oldScript) {
                var s = document.createElement('script');
                if (oldScript.src) {
                    s.src = oldScript.src;
                } else {
                    s.textContent = oldScript.textContent;
                }
                oldScript.parentNode.replaceChild(s, oldScript);
            });
        })
        .catch(function () {
            box.setAttribute('data-lazy-loaded', '0');
            box.innerHTML = '<div class="text-center py-10 text-red-600 text-sm">Erro ao carregar notas. <button type="button" class="underline" data-csp-click="carregarVeNotasSobDemanda">Tentar novamente</button></div>';
        });
}

function abrirModalNotasAluno(fonteId, titulo) {
    var fonte = document.getElementById(fonteId);
    var modal = document.getElementById('modalNotasAluno');
    var corpo = document.getElementById('modalNotasAlunoCorpo');
    var tit = document.getElementById('modalNotasAlunoTitulo');
    if (!fonte || !modal || !corpo) return;
    if (modal.parentElement !== document.body) {
        document.body.appendChild(modal);
    }
    if (tit) tit.textContent = titulo || 'Notas';
    corpo.innerHTML = fonte.innerHTML;
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.classList.add('overflow-hidden');
}

function fecharModalNotasAluno() {
    var modal = document.getElementById('modalNotasAluno');
    var corpo = document.getElementById('modalNotasAlunoCorpo');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    if (corpo) corpo.innerHTML = '';
    document.body.classList.remove('overflow-hidden');
}

if (!window.__notasAlunoModalPronto) {
    window.__notasAlunoModalPronto = true;
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var modal = document.getElementById('modalNotasAluno');
        if (!modal || modal.classList.contains('hidden')) return;
        fecharModalNotasAluno();
    });
    document.addEventListener('click', function (e) {
        var aba = e.target.closest && e.target.closest('.js-notas-demo-aba');
        if (aba) {
            var nav = aba.closest('#notas-demo-abas');
            if (!nav) return;
            var grupo = aba.getAttribute('data-grupo') || '';
            var classesAtivaOficial = ['bg-white', 'text-blue-800', 'shadow-sm', 'ring-1', 'ring-blue-200'];
            var classesAtivaExtra = ['bg-white', 'text-amber-800', 'shadow-sm', 'ring-1', 'ring-amber-200'];
            var classesInativa = ['text-gray-600', 'hover:text-gray-900', 'hover:bg-white/70'];
            var todas = classesAtivaOficial.concat(classesAtivaExtra).concat(classesInativa);
            nav.querySelectorAll('.js-notas-demo-aba').forEach(function (b) {
                var on = b === aba;
                var ehExtra = (b.getAttribute('data-curso-tipo') || '') === 'extra';
                todas.forEach(function (c) { b.classList.remove(c); });
                (on ? (ehExtra ? classesAtivaExtra : classesAtivaOficial) : classesInativa).forEach(function (c) {
                    b.classList.add(c);
                });
                b.setAttribute('aria-selected', on ? 'true' : 'false');
                if (on) b.setAttribute('aria-current', 'page');
                else b.removeAttribute('aria-current');
            });
            document.querySelectorAll('.js-notas-demo-painel').forEach(function (painel) {
                painel.classList.toggle('hidden', painel.getAttribute('data-grupo') !== grupo);
            });
            return;
        }
        var btn = e.target.closest && e.target.closest('[data-sim-vista]');
        if (!btn) return;
        var root = btn.closest('.boletim-sim-vistas');
        if (!root) return;
        var vista = btn.getAttribute('data-sim-vista') || 'demonstrativo';
        root.querySelectorAll('[data-sim-vista]').forEach(function (b) {
            var on = b.getAttribute('data-sim-vista') === vista;
            b.classList.toggle('bg-white', !on);
            b.classList.toggle('text-gray-700', !on);
            b.classList.toggle('border-gray-300', !on);
            if (on) {
                b.style.background = 'var(--sidebar-bg-color,#1e3a5f)';
                b.style.borderColor = 'var(--sidebar-bg-color,#1e3a5f)';
                b.style.color = 'var(--sidebar-text-color,#fff)';
            } else {
                b.style.background = '';
                b.style.borderColor = '';
                b.style.color = '';
            }
        });
        root.querySelectorAll('[data-sim-panel]').forEach(function (panel) {
            var show = panel.getAttribute('data-sim-panel') === vista;
            panel.classList.toggle('hidden', !show);
        });
    });
}
</script>
