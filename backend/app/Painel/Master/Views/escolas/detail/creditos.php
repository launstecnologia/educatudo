<?php
/**
 * Master → Escola → TudiCoins (página cheia).
 * Seções: Resumo · Configuração · Cota mensal · Plano · Cortesias · Preços e pacotes · Atividade.
 */
use App\Core\CreditosDecimalHelper as Dec;

$layout_config = $layout_config ?? [];
$escola = $escola ?? [];
$escola_id = (int) ($escola_id ?? 0);
$csrf_token = $csrf_token ?? '';

$resumo = $resumo ?? null;
$tenantConectado = !empty($tenant_conectado);
$planosDisponivel = !empty($planos_disponivel);
$planosAtivos = $planos_ativos ?? [];
$planoAtual = $plano_atual ?? null;
$planoHistorico = $plano_historico ?? [];
$cortesiaMasterOk = !empty($cortesia_master_ok);
$cortesiaTenantOk = !empty($cortesia_tenant_ok);
$cortesias = $cortesias ?? [];
$modulosPorGrupo = $modulos_por_grupo ?? [];

$catalogoTabelas = $catalogo_tabelas ?? [];
$catalogoPacotes = $catalogo_pacotes ?? [];
$vinculoTabelaId = $vinculo_tabela_id ?? null;
$vinculoPacoteIds = $vinculo_pacote_ids ?? [];
$catalogoDisponivel = !empty($catalogo_disponivel);
$temVinculosAtuais = $vinculoPacoteIds !== [];

$creditosHabilitado = ($layout_config['creditos_habilitado'] ?? '0') === '1';
$creditosLiberarEscolaComprar = ($layout_config['creditos_liberar_escola_comprar'] ?? '0') === '1';
$creditosExibirMenuCarteira = ($layout_config['creditos_exibir_menu_carteira'] ?? '1') === '1';
$creditosExibirMenuComprar = ($layout_config['creditos_exibir_menu_comprar'] ?? '1') === '1';
$creditosModoPoolEscola = ($layout_config['creditos_modo_pool_escola'] ?? '0') === '1';
$creditosAlunoPodeComprar = ($layout_config['creditos_aluno_pode_comprar'] ?? '0') === '1';
$cotaAluno = Dec::fromScalar($layout_config['creditos_mensal_aluno'] ?? 0, 0.0);
$cotaProfessor = Dec::fromScalar($layout_config['creditos_mensal_professor'] ?? 0, 0.0);
$cotaAdmin = Dec::fromScalar($layout_config['creditos_mensal_admin'] ?? 0, 0.0);
$cotaEscola = Dec::fromScalar($layout_config['creditos_mensal_escola'] ?? 0, 0.0);

$inputClass = 'w-full min-w-0 px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500';
$btnPrimario = 'px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium text-sm transition-colors';
$btnSecundario = 'px-4 py-2 bg-white border border-slate-300 text-slate-700 rounded-lg hover:bg-slate-50 font-medium text-sm transition-colors';

$fmt = static fn ($v): string => htmlspecialchars(Dec::formatDisplay((float) $v));
$fmtData = static function (?string $d): string {
    $t = $d ? strtotime($d) : false;
    return $t ? date('d/m/Y H:i', $t) : '—';
};

$ativos = $resumo['ativos'] ?? ['aluno' => 0, 'professor' => 0, 'admin' => 0];
$carteiras = $resumo['carteiras'] ?? [];
$cotaTotalMes = round(
    ($ativos['aluno'] * $cotaAluno) + ($ativos['professor'] * $cotaProfessor) + ($ativos['admin'] * $cotaAdmin) + $cotaEscola,
    4
);
$carteiraEscola = $carteiras['escola'] ?? ['carteiras' => 0, 'escola' => 0.0, 'comprado' => 0.0];
$emCirculacao = 0.0;
foreach (['aluno', 'professor', 'admin'] as $tp) {
    $emCirculacao += (float) (($carteiras[$tp]['escola'] ?? 0) + ($carteiras[$tp]['comprado'] ?? 0));
}
$cortesiasVigentes = 0;
foreach ($cortesias as $c) {
    if (in_array($c['situacao'] ?? '', ['ativa', 'agendada'], true)) {
        $cortesiasVigentes++;
    }
}

$tabelaVinculadaNome = null;
foreach ($catalogoTabelas as $tab) {
    if ($vinculoTabelaId !== null && (int) $tab['id'] === (int) $vinculoTabelaId) {
        $tabelaVinculadaNome = (string) $tab['nome'];
    }
}

$tiposMov = [
    'recarga_mensal' => 'Recarga mensal', 'recarga_inicial' => 'Recarga inicial', 'cortesia' => 'Cortesia',
    'compra' => 'Compra', 'recarga_plano' => 'Recarga do plano', 'estorno' => 'Estorno', 'consumo' => 'Consumo',
];
$perfilLabel = ['aluno' => 'Aluno', 'professor' => 'Professor', 'admin' => 'Admin', 'escola' => 'Escola', 'todos' => 'Todos os perfis'];
$situacaoPill = [
    'ativa' => ['Ativa', 'bg-green-100 text-green-800'],
    'agendada' => ['Agendada', 'bg-blue-100 text-blue-800'],
    'encerrada' => ['Encerrada', 'bg-slate-100 text-slate-700'],
    'cancelada' => ['Cancelada', 'bg-red-100 text-red-800'],
];

/** Linha com texto à esquerda e flag (switch) à direita. */
$linhaFlag = static function (string $name, bool $on, string $titulo, string $ajuda, bool $locked = false, string $hintId = ''): void {
    ?>
    <div class="flex items-start justify-between gap-4 py-4">
        <div class="min-w-0">
            <p class="text-sm font-medium text-slate-800"><?= htmlspecialchars($titulo) ?></p>
            <p class="text-xs text-slate-500 mt-0.5 max-w-2xl" <?= $hintId !== '' ? 'id="' . htmlspecialchars($hintId) . '"' : '' ?>><?= htmlspecialchars($ajuda) ?></p>
        </div>
        <label class="lx-flag shrink-0 mt-0.5 <?= $on ? 'is-on' : '' ?>" data-lx-flag <?= $locked ? 'data-locked="1"' : '' ?>>
            <input type="checkbox" name="<?= htmlspecialchars($name) ?>" value="1" <?= $on ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>>
            <span class="lx-switch" aria-hidden="true"></span>
        </label>
    </div>
    <?php
};

/** Abre um card de seção com faixa de título (fechar com </div></div>). */
$abreCard = static function (string $id, string $titulo, string $sub = '', string $acoesHtml = ''): void {
    ?>
    <section id="<?= htmlspecialchars($id) ?>" data-aba-grupo-painel="tudicoins" class="scroll-mt-24 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h3 class="text-base font-semibold text-slate-900"><?= htmlspecialchars($titulo) ?></h3>
                <?php if ($sub !== ''): ?>
                <p class="text-sm text-slate-600 mt-0.5 max-w-3xl"><?= htmlspecialchars($sub) ?></p>
                <?php endif; ?>
            </div>
            <?= $acoesHtml ?>
        </div>
        <div class="p-6">
    <?php
};
$pill = static fn (string $txt, string $cls): string => '<span class="inline-flex px-2 py-0.5 text-xs font-semibold rounded-full ' . $cls . '">' . htmlspecialchars($txt) . '</span>';
$urlBase = URL . '/master/escolas/' . $escola_id;
?>
<style>
.lx-flag { display: inline-flex; align-items: center; gap: 0.55rem; color: #4b5563; font-size: 0.8125rem; font-weight: 500; cursor: pointer; user-select: none; }
.lx-flag input { position: absolute; opacity: 0; pointer-events: none; width: 0; height: 0; }
.lx-flag .lx-switch { position: relative; width: 2.25rem; height: 1.25rem; border-radius: 9999px; background: #d1d5db; flex-shrink: 0; transition: background 0.15s ease; }
.lx-flag .lx-switch::after { content: ''; position: absolute; top: 0.125rem; left: 0.125rem; width: 1rem; height: 1rem; border-radius: 9999px; background: #fff; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.2); transition: transform 0.15s ease; }
.lx-flag.is-on { color: var(--primary-color, #2563eb); }
.lx-flag.is-on .lx-switch { background: var(--primary-color, #2563eb); }
.lx-flag.is-on .lx-switch::after { transform: translateX(1rem); }
.lx-flag[data-locked="1"] { opacity: 0.6; cursor: not-allowed; }
.tc-tipo-card { cursor: pointer; }
.tc-tipo-card.is-sel { border-color: var(--primary-color, #2563eb); background: #eff6ff; }
</style>

<div class="space-y-6" id="tudicoins-pagina">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3 flex-wrap">
            <a href="<?= URL ?>/master/escolas/<?= $escola_id ?>/detalhes" class="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-blue-600 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Voltar à escola
            </a>
            <h3 class="text-xl font-bold text-slate-900">TudiCoins</h3>
            <?= $creditosHabilitado ? $pill('Ligado', 'bg-green-100 text-green-800') : $pill('Desligado', 'bg-slate-200 text-slate-700') ?>
            <button type="button" id="tudicoins-info-abrir"
                    class="inline-flex items-center justify-center w-7 h-7 rounded-full text-blue-600 hover:bg-blue-50 hover:text-blue-700 transition-colors"
                    aria-label="Como funcionam os TudiCoins" title="Como funcionam os TudiCoins">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            </button>
        </div>
    </div>

    <?php
    $ui_abas = [
        ['id' => 'resumo', 'label' => 'Resumo', 'icone' => 'fa-chart-pie'],
        ['id' => 'configuracao', 'label' => 'Configuração', 'icone' => 'fa-sliders'],
        ['id' => 'cota', 'label' => 'Cota mensal', 'icone' => 'fa-coins'],
        ['id' => 'plano', 'label' => 'Plano', 'icone' => 'fa-layer-group'],
        ['id' => 'cortesias', 'label' => 'Cortesias', 'icone' => 'fa-gift'],
        ['id' => 'catalogo-vinculos', 'label' => 'Preços e pacotes', 'icone' => 'fa-tags'],
        ['id' => 'atividade', 'label' => 'Atividade', 'icone' => 'fa-clock-rotate-left'],
    ];
    $ui_abas_grupo = 'tudicoins';
    $ui_abas_ativa = 'resumo';
    include \App\Core\ViewPaths::adminPartial('ui/abas.php');
    ?>

    <?php if (!$tenantConectado): ?>
    <div class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm">
        Não foi possível conectar ao banco desta escola. Saldos, consumo e cortesias ficam indisponíveis até a conexão voltar.
    </div>
    <?php endif; ?>

    <?php $abreCard('resumo', 'Resumo', 'Situação atual de TudiCoins nesta escola.'); ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="rounded-lg border border-slate-200 p-4">
                <p class="text-xs font-medium text-slate-500 uppercase">Quem paga o consumo</p>
                <p class="text-lg font-semibold text-slate-900 mt-1"><?= $creditosModoPoolEscola ? 'A escola' : 'Cada usuário' ?></p>
                <p class="text-xs text-slate-500 mt-1"><?= $creditosModoPoolEscola ? 'Todo uso sai da carteira da escola.' : 'Cada um gasta o próprio saldo.' ?></p>
            </div>
            <div class="rounded-lg border border-slate-200 p-4">
                <p class="text-xs font-medium text-slate-500 uppercase">Plano vigente</p>
                <p class="text-lg font-semibold text-slate-900 mt-1"><?= $planoAtual ? htmlspecialchars((string) $planoAtual['nome']) : 'Sem plano' ?></p>
                <p class="text-xs text-slate-500 mt-1"><?= $planoAtual ? 'Desde ' . htmlspecialchars($fmtData($planoAtual['aplicado_em'] ?? null)) : 'Cota digitada à mão.' ?></p>
            </div>
            <div class="rounded-lg border border-slate-200 p-4">
                <p class="text-xs font-medium text-slate-500 uppercase">Tabela de preço</p>
                <p class="text-lg font-semibold text-slate-900 mt-1"><?= $tabelaVinculadaNome !== null ? htmlspecialchars($tabelaVinculadaNome) : 'Nenhuma' ?></p>
                <p class="text-xs text-slate-500 mt-1">Define quanto cada ação de IA custa.</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-4">
                <p class="text-xs font-medium text-slate-500 uppercase">Cortesias vigentes</p>
                <p class="text-lg font-semibold text-slate-900 mt-1"><?= (int) $cortesiasVigentes ?></p>
                <p class="text-xs text-slate-500 mt-1"><a href="#cortesias" class="text-blue-600 hover:underline">Ver cortesias</a></p>
            </div>
            <div class="rounded-lg border border-slate-200 p-4">
                <p class="text-xs font-medium text-slate-500 uppercase">Carteira da escola</p>
                <p class="text-lg font-semibold text-slate-900 mt-1 tabular-nums"><?= $fmt(($carteiraEscola['escola'] ?? 0) + ($carteiraEscola['comprado'] ?? 0)) ?></p>
                <p class="text-xs text-slate-500 mt-1">Cota <?= $fmt($carteiraEscola['escola'] ?? 0) ?> · comprado <?= $fmt($carteiraEscola['comprado'] ?? 0) ?></p>
            </div>
            <div class="rounded-lg border border-slate-200 p-4">
                <p class="text-xs font-medium text-slate-500 uppercase">Nas carteiras dos usuários</p>
                <p class="text-lg font-semibold text-slate-900 mt-1 tabular-nums"><?= $fmt($emCirculacao) ?></p>
                <p class="text-xs text-slate-500 mt-1">Aluno, professor e admin (sem cortesia).</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-4">
                <p class="text-xs font-medium text-slate-500 uppercase">Cortesia disponível</p>
                <p class="text-lg font-semibold text-slate-900 mt-1 tabular-nums"><?= $fmt($resumo['cortesia_disponivel'] ?? 0) ?></p>
                <p class="text-xs text-slate-500 mt-1">Bônus ainda dentro da validade.</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-4">
                <p class="text-xs font-medium text-slate-500 uppercase">Consumo nos últimos 30 dias</p>
                <p class="text-lg font-semibold text-slate-900 mt-1 tabular-nums"><?= $fmt($resumo['consumo_30d'] ?? 0) ?></p>
                <p class="text-xs text-slate-500 mt-1">≈ <?= htmlspecialchars(Dec::formatReaisFromTudicoins((float) ($resumo['consumo_30d'] ?? 0))) ?></p>
            </div>
        </div>

        <div class="mt-4 grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="rounded-lg border border-slate-200 p-4">
                <p class="text-sm font-semibold text-slate-800 mb-2">Cota mensal prevista</p>
                <p class="text-2xl font-bold text-slate-900 tabular-nums"><?= $fmt($cotaTotalMes) ?> <span class="text-sm font-normal text-slate-500">por mês · ≈ <?= htmlspecialchars(Dec::formatReaisFromTudicoins($cotaTotalMes)) ?></span></p>
                <p class="text-xs text-slate-500 mt-1">
                    <?= (int) $ativos['aluno'] ?> alunos × <?= $fmt($cotaAluno) ?> ·
                    <?= (int) $ativos['professor'] ?> professores × <?= $fmt($cotaProfessor) ?> ·
                    <?= (int) $ativos['admin'] ?> admins × <?= $fmt($cotaAdmin) ?> ·
                    escola <?= $fmt($cotaEscola) ?>
                </p>
            </div>
            <div class="rounded-lg border border-slate-200 p-4">
                <p class="text-sm font-semibold text-slate-800 mb-2">O que mais consumiu (30 dias)</p>
                <?php if (empty($resumo['consumo_30d_por_modulo'])): ?>
                <p class="text-sm text-slate-500">Sem consumo registrado no período.</p>
                <?php else: ?>
                <ul class="space-y-1.5">
                    <?php foreach ($resumo['consumo_30d_por_modulo'] as $m): ?>
                    <li class="flex items-center justify-between gap-3 text-sm">
                        <span class="text-slate-700 truncate"><?= htmlspecialchars($m['label']) ?></span>
                        <span class="text-slate-500 tabular-nums shrink-0"><?= $fmt($m['total']) ?> · <?= (int) $m['usos'] ?>×</span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div></section>

    <form method="post" action="<?= $urlBase ?>/creditos" id="form-creditos-flags" class="space-y-6">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">

        <?php $abreCard('configuracao', 'Configuração', 'Ligue ou desligue os TudiCoins e escolha quem paga, quem compra e o que o aluno vê.'); ?>
            <div class="divide-y divide-slate-100 -my-4">
                <?php $linhaFlag('creditos_habilitado', $creditosHabilitado, 'Habilitar TudiCoins para esta escola', 'Desligado: as funções que dependem só de IA ficam indisponíveis e os módulos 100% IA são desativados no layout da escola. Ao ligar de novo, reative esses módulos em Módulos.'); ?>
                <?php $linhaFlag('creditos_modo_pool_escola', $creditosModoPoolEscola, 'Escola paga o consumo', 'Ligado: o uso de alunos, professores e admins sai da carteira da escola. Desligado: cada um usa o próprio saldo.'); ?>
                <?php $linhaFlag('creditos_liberar_escola_comprar', $creditosLiberarEscolaComprar, 'Escola pode comprar TudiCoins', 'A administração da escola compra pacotes no painel dela; o saldo vai para a carteira da escola.'); ?>
                <?php $linhaFlag('creditos_aluno_pode_comprar', $creditosAlunoPodeComprar, 'Aluno pode comprar TudiCoins', 'O aluno compra pacotes no EducaShop; o saldo vai para a carteira dele.'); ?>
            </div>
            <p class="text-xs font-semibold text-slate-500 uppercase mt-6 mb-1">Exibir no app do aluno</p>
            <div class="divide-y divide-slate-100 -mb-4">
                <?php $linhaFlag('creditos_exibir_menu_carteira', $creditosExibirMenuCarteira, 'Minha Carteira (e saldo no topo)', 'Desligado: o aluno não vê carteira nem saldo. Útil quando a escola paga tudo.'); ?>
                <?php $linhaFlag(
                    'creditos_exibir_menu_comprar',
                    $creditosAlunoPodeComprar ? true : $creditosExibirMenuComprar,
                    'EducaShop (comprar TudiCoins)',
                    $creditosAlunoPodeComprar ? 'Liberado automaticamente porque o aluno pode comprar pacotes.' : 'Aparece se a escola liberou a compra no admin ou se o aluno pode comprar sozinho.',
                    $creditosAlunoPodeComprar,
                    'educashop-flag-hint'
                ); ?>
            </div>
        </div></section>

        <?php $abreCard('cota', 'Cota mensal', 'TudiCoins creditados todo mês a cada pessoa ativa (renovação automática no dia 1 ou pelo botão Renovar). Comprados e cortesias não são apagados. 1 TudiCoin = R$ 0,20.'); ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <?php foreach ([
                    ['creditos_mensal_aluno', 'Aluno', $cotaAluno, ''],
                    ['creditos_mensal_professor', 'Professor', $cotaProfessor, ''],
                    ['creditos_mensal_admin', 'Usuário admin', $cotaAdmin, 'Por administrador da escola.'],
                    ['creditos_mensal_escola', 'Escola', $cotaEscola, 'Carteira da escola (quando ela paga o consumo).'],
                ] as [$campoId, $rotulo, $valor, $dica]): ?>
                <div class="min-w-0">
                    <label for="<?= $campoId ?>" class="block text-sm font-medium text-slate-700 mb-1"><?= htmlspecialchars($rotulo) ?></label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-sm font-medium text-slate-500 pointer-events-none"><?= Dec::PREFIXO ?></span>
                        <input type="text" id="<?= $campoId ?>" name="<?= $campoId ?>" value="<?= htmlspecialchars(Dec::formatNumero($valor, 2)) ?>"
                               inputmode="decimal" autocomplete="off" data-tudicoins-money class="<?= $inputClass ?> pl-12 tabular-nums">
                    </div>
                    <p class="text-xs text-slate-500 mt-1" data-tudicoins-brl-for="<?= $campoId ?>">≈ <?= htmlspecialchars(Dec::formatReaisFromTudicoins($valor)) ?></p>
                    <?php if ($dica !== ''): ?><p class="text-xs text-slate-400 mt-0.5"><?= htmlspecialchars($dica) ?></p><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-6 pt-4 border-t border-slate-100 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3">
                <button type="submit" form="form-creditos-renovar" class="<?= $btnSecundario ?> w-full sm:w-auto"
                        data-csp-confirm="Isso renova a cota mensal de alunos, professores, usuários admin e da escola (conforme os valores salvos). TudiCoins comprados e cortesias continuam no saldo. Deseja continuar?">
                    Renovar todos agora
                </button>
                <button type="submit" class="<?= $btnPrimario ?> w-full sm:w-auto">Salvar configuração e cota</button>
            </div>
        </div></section>
    </form>

    <form method="post" action="<?= $urlBase ?>/creditos/renovar" id="form-creditos-renovar" class="hidden">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
    </form>

    <?php $abreCard('plano', 'Plano da escola', 'Aplique um pacote pronto de cota mensal. O plano preenche as cotas e quem paga (e, se quiser, a tabela de preço) e fica registrado no histórico.', '<a href="' . htmlspecialchars(URL) . '/master/creditos-catalogo/planos" class="text-sm text-blue-600 hover:underline font-medium">Gerenciar planos</a>'); ?>
        <?php if (!$planosDisponivel): ?>
        <div class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm">
            Planos indisponíveis. Rode a migration <code class="text-xs">2026_12_06_tudicoins_planos_cortesias_master.sql</code> em <a href="<?= URL ?>/master/migrations" class="underline">/master/migrations</a>.
        </div>
        <?php else: ?>
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <div>
                <p class="text-sm font-semibold text-slate-800 mb-2">Plano atual</p>
                <?php if ($planoAtual): ?>
                <div class="rounded-lg border border-slate-200 p-4 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-base font-semibold text-slate-900"><?= htmlspecialchars((string) $planoAtual['nome']) ?></p>
                        <?= empty($planoAtual['ativo']) ? $pill('Plano inativo no catálogo', 'bg-amber-100 text-amber-800') : '' ?>
                    </div>
                    <?php if (!empty($planoAtual['descricao'])): ?><p class="text-sm text-slate-600"><?= htmlspecialchars((string) $planoAtual['descricao']) ?></p><?php endif; ?>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                        <dt class="text-slate-500">Aluno</dt><dd class="text-slate-800 tabular-nums"><?= $fmt($planoAtual['cota_aluno']) ?></dd>
                        <dt class="text-slate-500">Professor</dt><dd class="text-slate-800 tabular-nums"><?= $fmt($planoAtual['cota_professor']) ?></dd>
                        <dt class="text-slate-500">Admin</dt><dd class="text-slate-800 tabular-nums"><?= $fmt($planoAtual['cota_admin']) ?></dd>
                        <dt class="text-slate-500">Escola</dt><dd class="text-slate-800 tabular-nums"><?= $fmt($planoAtual['cota_escola']) ?></dd>
                        <dt class="text-slate-500">Quem paga</dt><dd class="text-slate-800"><?= !empty($planoAtual['modo_pool']) ? 'A escola' : 'Cada usuário' ?></dd>
                        <dt class="text-slate-500">Tabela de preço</dt><dd class="text-slate-800"><?= htmlspecialchars((string) ($planoAtual['tabela_nome'] ?? '—')) ?></dd>
                    </dl>
                    <p class="text-xs text-slate-500">Aplicado em <?= htmlspecialchars($fmtData($planoAtual['aplicado_em'] ?? null)) ?> por <?= htmlspecialchars((string) ($planoAtual['aplicado_por'] ?? '—')) ?>.
                        Se alguém mexer na cota depois, a cota salva é a que vale; o plano é só o ponto de partida.</p>
                </div>
                <?php else: ?>
                <div class="rounded-lg border border-dashed border-slate-300 p-4 text-sm text-slate-500">Nenhum plano aplicado. A cota mensal desta escola foi digitada à mão.</div>
                <?php endif; ?>
            </div>

            <form method="post" action="<?= $urlBase ?>/creditos/plano" id="form-plano" class="space-y-4">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <p class="text-sm font-semibold text-slate-800">Aplicar ou trocar plano</p>
                <div>
                    <label for="plano_id" class="block text-sm font-medium text-slate-700 mb-1">Plano</label>
                    <select id="plano_id" name="plano_id" class="<?= $inputClass ?>">
                        <option value="0" data-aluno="" data-tabela="">— Remover o plano atual (mantém as cotas como estão) —</option>
                        <?php foreach ($planosAtivos as $pl): ?>
                        <option value="<?= (int) $pl['id'] ?>"
                                data-aluno="<?= htmlspecialchars(Dec::formatDisplay((float) $pl['cota_aluno'])) ?>"
                                data-professor="<?= htmlspecialchars(Dec::formatDisplay((float) $pl['cota_professor'])) ?>"
                                data-admin="<?= htmlspecialchars(Dec::formatDisplay((float) $pl['cota_admin'])) ?>"
                                data-escola="<?= htmlspecialchars(Dec::formatDisplay((float) $pl['cota_escola'])) ?>"
                                data-pool="<?= !empty($pl['modo_pool']) ? '1' : '0' ?>"
                                data-tabela="<?= htmlspecialchars((string) ($pl['tabela_nome'] ?? '')) ?>"
                                <?= ($planoAtual && (int) $planoAtual['plano_id'] === (int) $pl['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $pl['nome']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($planosAtivos)): ?>
                    <p class="text-xs text-amber-700 mt-1">Nenhum plano ativo. Crie um em <a href="<?= URL ?>/master/creditos-catalogo/planos" class="underline">Planos da escola</a>.</p>
                    <?php endif; ?>
                </div>
                <div id="plano-previa" class="hidden rounded-lg bg-slate-50 border border-slate-200 p-3 text-sm text-slate-700"></div>

                <div class="divide-y divide-slate-100">
                    <div class="flex items-center justify-between gap-4 py-3">
                        <p class="text-sm text-slate-700">Ligar TudiCoins ao aplicar</p>
                        <label class="lx-flag is-on" data-lx-flag><input type="checkbox" name="habilitar" value="1" checked><span class="lx-switch" aria-hidden="true"></span></label>
                    </div>
                    <div class="flex items-center justify-between gap-4 py-3">
                        <p class="text-sm text-slate-700">Aplicar a tabela de preço do plano <span class="text-xs text-slate-400">(se o plano tiver uma)</span></p>
                        <label class="lx-flag is-on" data-lx-flag><input type="checkbox" name="aplicar_tabela" value="1" checked><span class="lx-switch" aria-hidden="true"></span></label>
                    </div>
                    <div class="flex items-center justify-between gap-4 py-3">
                        <p class="text-sm text-slate-700">Renovar os saldos agora <span class="text-xs text-slate-400">(senão só na próxima renovação mensal)</span></p>
                        <label class="lx-flag" data-lx-flag><input type="checkbox" name="renovar_agora" value="1"><span class="lx-switch" aria-hidden="true"></span></label>
                    </div>
                </div>
                <div>
                    <label for="plano_obs" class="block text-sm font-medium text-slate-700 mb-1">Observação (opcional)</label>
                    <input type="text" id="plano_obs" name="observacao" maxlength="255" class="<?= $inputClass ?>" placeholder="Ex.: contrato 2027, renegociação">
                </div>
                <button type="submit" class="<?= $btnPrimario ?>" data-csp-confirm="Aplicar este plano muda a cota mensal (e quem paga) desta escola. Continuar?">Aplicar plano</button>
            </form>
        </div>

        <div class="mt-6">
            <p class="text-sm font-semibold text-slate-800 mb-2">Histórico de planos</p>
            <?php if (empty($planoHistorico)): ?>
            <p class="text-sm text-slate-500">Nada registrado ainda.</p>
            <?php else: ?>
            <div class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50"><tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Quando</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Ação</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Plano</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Por</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Observação</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($planoHistorico as $h): ?>
                        <tr>
                            <td class="px-4 py-2 whitespace-nowrap text-slate-600"><?= htmlspecialchars($fmtData($h['created_at'] ?? null)) ?></td>
                            <td class="px-4 py-2"><?= ($h['acao'] ?? '') === 'aplicado' ? $pill('Aplicado', 'bg-green-100 text-green-800') : $pill('Removido', 'bg-slate-100 text-slate-700') ?></td>
                            <td class="px-4 py-2 text-slate-800"><?= htmlspecialchars((string) ($h['plano_nome'] ?? '')) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= htmlspecialchars((string) ($h['executado_por'] ?? '—')) ?></td>
                            <td class="px-4 py-2 text-slate-600"><?= htmlspecialchars((string) ($h['observacao'] ?? '')) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div></section>

    <?php $abreCard('cortesias', 'Cortesias', 'Dê TudiCoins extras ou deixe itens de IA grátis por um tempo. Acabou o prazo, volta ao normal sozinho; a renovação mensal não apaga o bônus.'); ?>
        <?php if (!$cortesiaMasterOk): ?>
        <div class="px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm">
            Cortesias indisponíveis. Rode a migration <code class="text-xs">2026_12_06_tudicoins_planos_cortesias_master.sql</code> em <a href="<?= URL ?>/master/migrations" class="underline">/master/migrations</a>.
        </div>
        <?php else: ?>
            <?php if ($tenantConectado && !$cortesiaTenantOk): ?>
            <div class="mb-4 px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                O banco desta escola ainda não tem as tabelas de cortesia. Rode a migration <code class="text-xs">2026_12_06_tudicoins_cortesias_tenant.sql</code> para esta escola em <a href="<?= URL ?>/master/migrations" class="underline">/master/migrations</a>.
            </div>
            <?php endif; ?>
            <?php if (!$creditosHabilitado): ?>
            <div class="mb-4 px-4 py-3 rounded-lg bg-blue-50 border border-blue-200 text-blue-800 text-sm">
                TudiCoins está desligado nesta escola, então a cortesia só passa a valer quando você ligar em <a href="#configuracao" class="underline">Configuração</a>.
            </div>
            <?php endif; ?>

            <form method="post" action="<?= $urlBase ?>/creditos/cortesias" id="form-cortesia" class="space-y-5">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <p class="text-sm font-semibold text-slate-800">Nova cortesia</p>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <label class="tc-tipo-card is-sel flex items-start gap-3 rounded-lg border border-slate-200 p-4" data-tipo-card="bonus">
                        <input type="radio" name="tipo" value="bonus" checked class="mt-1">
                        <span>
                            <span class="block text-sm font-semibold text-slate-900">Bônus de TudiCoins</span>
                            <span class="block text-xs text-slate-500 mt-0.5">Cada carteira alvo recebe um valor extra que vence na data final. Gasta antes da cota e do saldo comprado.</span>
                        </span>
                    </label>
                    <label class="tc-tipo-card flex items-start gap-3 rounded-lg border border-slate-200 p-4" data-tipo-card="modulo_gratis">
                        <input type="radio" name="tipo" value="modulo_gratis" class="mt-1">
                        <span>
                            <span class="block text-sm font-semibold text-slate-900">Módulo grátis por período</span>
                            <span class="block text-xs text-slate-500 mt-0.5">Os itens escolhidos não cobram TudiCoins até a data final. Depois voltam a cobrar sozinhos.</span>
                        </span>
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                    <div>
                        <label for="cortesia_alvo" class="block text-sm font-medium text-slate-700 mb-1">Vale para</label>
                        <select id="cortesia_alvo" name="alvo" class="<?= $inputClass ?>"></select>
                        <p class="text-xs text-slate-500 mt-1" id="cortesia-alvo-ajuda"></p>
                    </div>
                    <div data-so-tipo="bonus">
                        <label for="cortesia_valor" class="block text-sm font-medium text-slate-700 mb-1">TudiCoins <span id="cortesia-valor-rotulo">por carteira</span></label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-sm font-medium text-slate-500 pointer-events-none"><?= Dec::PREFIXO ?></span>
                            <input type="text" id="cortesia_valor" name="valor" value="0,00" inputmode="decimal" autocomplete="off" data-tudicoins-money class="<?= $inputClass ?> pl-12 tabular-nums">
                        </div>
                        <p class="text-xs text-slate-500 mt-1" data-tudicoins-brl-for="cortesia_valor">≈ R$ 0,00</p>
                    </div>
                    <div>
                        <label for="cortesia_inicio" class="block text-sm font-medium text-slate-700 mb-1">Início <span class="text-slate-400 font-normal">(vazio = agora)</span></label>
                        <input type="datetime-local" id="cortesia_inicio" name="inicio_em" class="<?= $inputClass ?>">
                    </div>
                    <div>
                        <label for="cortesia_fim" class="block text-sm font-medium text-slate-700 mb-1">Vale até <span class="text-red-500">*</span></label>
                        <input type="datetime-local" id="cortesia_fim" name="fim_em" required class="<?= $inputClass ?>">
                        <div class="flex flex-wrap gap-1.5 mt-2">
                            <?php foreach ([7 => '+7 dias', 15 => '+15 dias', 30 => '+30 dias', 90 => '+90 dias'] as $dias => $rotulo): ?>
                            <button type="button" data-dias="<?= $dias ?>" class="px-2 py-1 text-xs rounded-md border border-slate-300 text-slate-600 hover:bg-slate-50"><?= $rotulo ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div data-so-tipo="modulo_gratis" class="hidden" data-cm-root>
                    <style>
                    .cm-tabs [role="tab"]:not([aria-selected="true"]):hover { color: #0f172a; background-color: rgba(255, 255, 255, 0.6); }
                    </style>
                    <div class="flex flex-wrap items-end justify-between gap-2 mb-3">
                        <div>
                            <p class="text-sm font-medium text-slate-700">Quais itens ficam grátis</p>
                            <p class="text-xs text-slate-500">Ligue o item para ele não cobrar TudiCoins durante o período. Nenhum ligado = todos os itens que cobram.</p>
                        </div>
                        <p class="text-xs text-slate-500" data-cm-total>Nenhum selecionado: vale para todos os itens que cobram</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                        <div role="tablist" aria-label="Grupos de itens" class="cm-tabs flex flex-wrap gap-1 p-2 bg-slate-50 border-b border-slate-200">
                            <?php $gIdx = 0; foreach ($modulosPorGrupo as $grupo => $itens): ?>
                            <button type="button" role="tab" id="cm-tab-<?= $gIdx ?>" aria-controls="cm-panel-<?= $gIdx ?>" aria-selected="false" data-cm-tab="<?= $gIdx ?>"
                                    class="inline-flex items-center gap-2 px-3 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-colors text-slate-600">
                                <?= htmlspecialchars((string) $grupo) ?>
                                <span class="text-xs text-slate-400 font-normal">(<?= count($itens) ?>)</span>
                                <span data-cm-badge="<?= $gIdx ?>" class="hidden px-2 text-xs font-semibold rounded-full bg-blue-600 text-white">0</span>
                            </button>
                            <?php $gIdx++; endforeach; ?>
                        </div>
                        <?php $gIdx = 0; foreach ($modulosPorGrupo as $grupo => $itens): ?>
                        <div role="tabpanel" id="cm-panel-<?= $gIdx ?>" aria-labelledby="cm-tab-<?= $gIdx ?>" data-cm-panel="<?= $gIdx ?>" class="hidden">
                            <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-slate-100">
                                <p class="text-xs text-slate-500" data-cm-resumo="<?= $gIdx ?>">Nenhum ligado</p>
                                <button type="button" data-cm-marcar="<?= $gIdx ?>" class="text-xs font-medium text-blue-600">Marcar todos</button>
                            </div>
                            <ul class="divide-y divide-slate-100">
                                <?php foreach ($itens as $chave => $rotulo): ?>
                                <li class="flex items-center justify-between gap-4 px-4 py-3">
                                    <span class="text-sm text-slate-800"><?= htmlspecialchars((string) $rotulo) ?></span>
                                    <label class="lx-flag shrink-0" data-lx-flag>
                                        <input type="checkbox" name="modulos[]" value="<?= htmlspecialchars((string) $chave) ?>">
                                        <span class="lx-switch" aria-hidden="true"></span>
                                    </label>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php $gIdx++; endforeach; ?>
                    </div>
                </div>

                <div>
                    <label for="cortesia_motivo" class="block text-sm font-medium text-slate-700 mb-1">Motivo (aparece no extrato)</label>
                    <input type="text" id="cortesia_motivo" name="motivo" maxlength="255" class="<?= $inputClass ?>" placeholder="Ex.: período de testes, compensação por instabilidade">
                </div>

                <div id="cortesia-aviso-pool" class="hidden px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                    Esta escola paga o consumo de todos pela carteira da escola. Para bônus, use <strong>Escola</strong>; bônus de aluno, professor ou admin nunca seria gasto.
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="<?= $btnPrimario ?>" <?= $cortesiaTenantOk ? '' : 'disabled' ?>
                            data-csp-confirm="Conceder esta cortesia agora? Ela aparece no extrato e só some se você cancelar.">Conceder cortesia</button>
                </div>
            </form>

            <div class="mt-8">
                <p class="text-sm font-semibold text-slate-800 mb-2">Cortesias desta escola</p>
                <?php if (empty($cortesias)): ?>
                <p class="text-sm text-slate-500">Nenhuma cortesia concedida até agora.</p>
                <?php else: ?>
                <div class="overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50"><tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">#</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Cortesia</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Vigência</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Situação</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Uso</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Concedida por</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-slate-500 uppercase">Ações</th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($cortesias as $c): ?>
                            <?php
                            $cid = (int) $c['id'];
                            $sit = $situacaoPill[$c['situacao']] ?? ['—', 'bg-slate-100 text-slate-700'];
                            $uso = $c['uso'];
                            $concedido = (float) ($uso['concedido'] ?? 0);
                            $consumido = (float) ($uso['consumido'] ?? 0);
                            $pct = $concedido > 0 ? min(100, (int) round(($consumido / $concedido) * 100)) : 0;
                            $podeCancelar = in_array($c['situacao'], ['ativa', 'agendada'], true);
                            ?>
                            <tr class="align-top">
                                <td class="px-4 py-3 text-slate-500">#<?= $cid ?></td>
                                <td class="px-4 py-3">
                                    <?php if ($c['tipo'] === 'bonus'): ?>
                                    <p class="font-medium text-slate-900">Bônus de <?= $fmt($c['valor']) ?></p>
                                    <p class="text-xs text-slate-500"><?= $c['alvo'] === 'escola' ? 'Carteira da escola' : 'Cada ' . htmlspecialchars(strtolower($perfilLabel[$c['alvo']] ?? $c['alvo'])) . ' (' . (int) $c['usuarios_afetados'] . ' pessoas)' ?></p>
                                    <?php else: ?>
                                    <p class="font-medium text-slate-900">Módulo grátis</p>
                                    <p class="text-xs text-slate-500">
                                        <?= htmlspecialchars($perfilLabel[$c['alvo']] ?? $c['alvo']) ?> ·
                                        <?php if (empty($c['modulos'])): ?>todos os itens<?php else: ?>
                                            <?= htmlspecialchars(implode(', ', array_map(static fn ($k) => \App\Core\CreditosModuleRegistry::getLabel($k), array_slice($c['modulos'], 0, 3)))) ?><?= count($c['modulos']) > 3 ? ' +' . (count($c['modulos']) - 3) : '' ?>
                                        <?php endif; ?>
                                    </p>
                                    <?php endif; ?>
                                    <?php if (!empty($c['motivo'])): ?><p class="text-xs text-slate-400 mt-0.5"><?= htmlspecialchars((string) $c['motivo']) ?></p><?php endif; ?>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-slate-600 text-xs">
                                    <?= htmlspecialchars($fmtData($c['inicio_em'])) ?><br>até <?= htmlspecialchars($fmtData($c['fim_em'])) ?>
                                </td>
                                <td class="px-4 py-3"><?= $pill($sit[0], $sit[1]) ?></td>
                                <td class="px-4 py-3 min-w-[12rem]">
                                    <?php if ($c['tipo'] === 'bonus' && $uso): ?>
                                    <div class="h-1.5 rounded-full bg-slate-200 overflow-hidden"><div class="h-full bg-blue-600" style="width: <?= $pct ?>%"></div></div>
                                    <p class="text-xs text-slate-500 mt-1">
                                        Gasto <?= $fmt($consumido) ?> de <?= $fmt($concedido) ?><br>
                                        Disponível <?= $fmt($uso['disponivel'] ?? 0) ?>
                                        <?php if ((float) ($uso['aguardando'] ?? 0) > 0): ?> · aguarda início <?= $fmt($uso['aguardando']) ?><?php endif; ?>
                                        <?php if ((float) ($uso['expirado'] ?? 0) > 0): ?> · venceu <?= $fmt($uso['expirado']) ?><?php endif; ?>
                                        <?php if ((float) ($uso['cancelado_valor'] ?? 0) > 0): ?> · cancelado <?= $fmt($uso['cancelado_valor']) ?><?php endif; ?>
                                    </p>
                                    <?php elseif ($c['tipo'] === 'bonus'): ?>
                                    <p class="text-xs text-slate-400">Sem dados do banco da escola.</p>
                                    <?php else: ?>
                                    <p class="text-xs text-slate-400">Sem débito durante a vigência.</p>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">
                                    <?= htmlspecialchars((string) ($c['criado_por'] ?? '—')) ?><br><?= htmlspecialchars($fmtData($c['created_at'] ?? null)) ?>
                                    <?php if (($c['situacao'] ?? '') === 'cancelada'): ?><br><span class="text-red-600">Cancelada por <?= htmlspecialchars((string) ($c['cancelada_por'] ?? '—')) ?> em <?= htmlspecialchars($fmtData($c['cancelada_em'] ?? null)) ?></span><?php endif; ?>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <?php if ($podeCancelar): ?>
                                    <?php ob_start(); ?>
                                    <form method="post" action="<?= $urlBase ?>/creditos/cortesias/<?= $cid ?>/cancelar">
                                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                        <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50"
                                                data-csp-confirm="Cancelar esta cortesia? O bônus que sobrou deixa de valer e os módulos voltam a cobrar na hora.">
                                            <i class="fa-solid fa-ban w-4 text-center"></i> Cancelar cortesia
                                        </button>
                                    </form>
                                    <?php $row_actions_dropdown_items = ob_get_clean(); ?>
                                    <?php $row_actions_dropdown_id = 'row-actions-cortesia-' . $cid; ?>
                                    <?php include \App\Core\ViewPaths::adminPartial('row_actions_dropdown.php'); ?>
                                    <?php else: ?>
                                    <span class="text-xs text-slate-400">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div></section>

    <?php $abreCard('catalogo-vinculos', 'Preços e pacotes desta escola', 'Escolha a tabela de preço e os pacotes de compra disponíveis.', '<a href="' . htmlspecialchars(URL) . '/master/creditos-catalogo/tabelas" class="text-sm text-blue-600 hover:underline font-medium">Precificação TudiCoins</a>'); ?>
        <?php if (!$catalogoDisponivel): ?>
        <p class="text-sm text-slate-600">Catálogo Master indisponível. Rode a migration <code class="text-xs">051_creditos_catalogos_master.sql</code> no banco master e recarregue.</p>
        <?php else: ?>
        <form method="post" action="<?= $urlBase ?>/creditos/catalogo-vinculos" id="form-catalogo-vinculos" class="space-y-5">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <input type="hidden" name="confirm_clear_vinculos" id="confirm_clear_vinculos" value="0">
            <div>
                <label for="tabela_custo_id" class="block text-sm font-medium text-slate-700 mb-1">Tabela de preço (opcional)</label>
                <select id="tabela_custo_id" name="tabela_custo_id" class="<?= $inputClass ?> max-w-md">
                    <option value="">— Sem tabela de preço —</option>
                    <?php foreach ($catalogoTabelas as $tab): ?>
                        <?php $tabId = (int) ($tab['id'] ?? 0); ?>
                        <option value="<?= $tabId ?>" <?= ($vinculoTabelaId !== null && (int) $vinculoTabelaId === $tabId) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($tab['nome'] ?? '') ?><?= empty($tab['ativo']) ? ' (inativa)' : '' ?><?= !empty($tab['padrao']) ? ' ★ padrão' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="text-xs text-slate-500 mt-1">Define quanto cada ação de IA custa em TudiCoins nesta escola.</p>
            </div>
            <div>
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <p class="text-sm font-semibold text-slate-800">Pacotes avulsos (catálogo)</p>
                    <a href="<?= URL ?>/master/creditos-catalogo/pacotes" class="text-xs text-blue-600 hover:underline">Gerenciar pacotes</a>
                </div>
                <?php if (empty($catalogoPacotes)): ?>
                    <p class="text-sm text-slate-500">Nenhum pacote no catálogo.</p>
                <?php else: ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                        <?php foreach ($catalogoPacotes as $cpk): ?>
                            <?php
                            $cpkId = (int) ($cpk['id'] ?? 0);
                            $marcadoPk = in_array($cpkId, $vinculoPacoteIds, true);
                            $ativoPk = !empty($cpk['ativo']);
                            ?>
                            <div class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm <?= $ativoPk ? '' : 'opacity-60' ?>">
                                <span class="min-w-0">
                                    <span class="font-medium text-slate-800"><?= htmlspecialchars($cpk['nome'] ?? '') ?></span>
                                    <span class="block text-xs text-slate-500">
                                        <?= htmlspecialchars(Dec::formatDisplay(Dec::fromScalar($cpk['creditos'] ?? 0, 0.0))) ?> ·
                                        R$ <?= number_format(((int) ($cpk['valor_centavos'] ?? 0)) / 100, 2, ',', '.') ?>
                                        <?= $ativoPk ? '' : ' · inativo' ?>
                                    </span>
                                </span>
                                <label class="lx-flag shrink-0 <?= $marcadoPk ? 'is-on' : '' ?>" data-lx-flag <?= (!$ativoPk && !$marcadoPk) ? 'data-locked="1"' : '' ?>>
                                    <input type="checkbox" name="pacotes_catalogo[]" value="<?= $cpkId ?>" <?= $marcadoPk ? 'checked' : '' ?> class="js-vinculo-pacote" <?= (!$ativoPk && !$marcadoPk) ? 'disabled' : '' ?>>
                                    <span class="lx-switch" aria-hidden="true"></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="flex flex-wrap items-center gap-3 pt-1">
                <button type="submit" class="<?= $btnPrimario ?>">Salvar vínculos e sincronizar</button>
                <p class="text-xs text-slate-500">Desmarcar um pacote desativa a cópia sincronizada na escola.</p>
            </div>
        </form>
        <script>
        (function() {
            var form = document.getElementById('form-catalogo-vinculos');
            if (!form) return;
            var tinhaVinculos = <?= $temVinculosAtuais ? 'true' : 'false' ?>;
            form.addEventListener('submit', function(e) {
                var pacotes = form.querySelectorAll('.js-vinculo-pacote:checked');
                var clearInput = document.getElementById('confirm_clear_vinculos');
                if (clearInput) clearInput.value = '0';
                if (tinhaVinculos && pacotes.length === 0) {
                    var ok = window.confirm('Nenhum pacote marcado. Isso remove os vínculos de pacotes desta escola e desativa as cópias sincronizadas. Continuar?');
                    if (!ok) { e.preventDefault(); return; }
                    if (clearInput) clearInput.value = '1';
                }
            });
        })();
        </script>
        <?php endif; ?>
    </div></section>

    <?php $abreCard('atividade', 'Atividade recente', 'Últimas entradas na carteira (recargas, compras, cortesias e estornos).'); ?>
        <?php $ultimas = $resumo['ultimas'] ?? []; ?>
        <?php if (empty($ultimas)): ?>
        <p class="text-sm text-slate-500">Sem movimentações para mostrar.</p>
        <?php else: ?>
        <div class="overflow-x-auto rounded-lg border border-slate-200">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50"><tr>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Quando</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Tipo</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Carteira</th>
                    <th class="px-4 py-2 text-right text-xs font-medium text-slate-500 uppercase">Valor</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-slate-500 uppercase">Observação</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($ultimas as $mv): ?>
                    <tr>
                        <td class="px-4 py-2 whitespace-nowrap text-slate-600"><?= htmlspecialchars($fmtData($mv['created_at'] ?? null)) ?></td>
                        <td class="px-4 py-2 text-slate-800"><?= htmlspecialchars($tiposMov[$mv['tipo']] ?? (string) $mv['tipo']) ?></td>
                        <td class="px-4 py-2 text-slate-600"><?= htmlspecialchars($perfilLabel[$mv['user_type']] ?? (string) $mv['user_type']) ?> #<?= (int) $mv['user_id'] ?></td>
                        <td class="px-4 py-2 text-right tabular-nums <?= (float) $mv['valor'] < 0 ? 'text-red-600' : 'text-green-700' ?>"><?= $fmt($mv['valor']) ?></td>
                        <td class="px-4 py-2 text-slate-500 max-w-md truncate" title="<?= htmlspecialchars((string) ($mv['observacao'] ?? '')) ?>"><?= htmlspecialchars((string) ($mv['observacao'] ?? '')) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div></section>
</div>

<div id="tudicoins-info-modal" class="fixed inset-0 z-[80] hidden items-center justify-center bg-black/50 p-4" aria-hidden="true">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="tudicoins-info-titulo">
        <div class="sticky top-0 bg-white border-b border-slate-100 px-5 py-4 flex items-start justify-between gap-3">
            <div>
                <h4 id="tudicoins-info-titulo" class="text-lg font-semibold text-slate-900">Como funcionam os TudiCoins</h4>
                <p class="text-sm text-slate-500 mt-0.5">Guia rápido para configurar esta escola</p>
            </div>
            <button type="button" id="tudicoins-info-fechar" class="p-1.5 rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Fechar">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>
        <div class="px-5 py-4 space-y-5 text-sm text-slate-700 leading-relaxed">
            <section>
                <h5 class="font-semibold text-slate-900 mb-1">O que são TudiCoins?</h5>
                <p>São créditos usados quando alguém usa recursos de inteligência artificial na plataforma, como exercícios gerados, correção de redação ou o Assistente.</p>
            </section>
            <section>
                <h5 class="font-semibold text-slate-900 mb-1">Ligar ou desligar</h5>
                <p>Com TudiCoins <strong>desligados</strong>, as funções que dependem só de IA ficam indisponíveis. Com TudiCoins <strong>ligados</strong>, o uso consome saldo conforme a tabela de preço desta escola.</p>
            </section>
            <section>
                <h5 class="font-semibold text-slate-900 mb-1">Quem paga o consumo?</h5>
                <ul class="list-disc list-inside space-y-1.5 text-slate-600">
                    <li><strong>Escola paga</strong>: o saldo sai da carteira da escola.</li>
                    <li><strong>Desligado</strong>: cada aluno, professor ou admin gasta do próprio saldo.</li>
                </ul>
            </section>
            <section>
                <h5 class="font-semibold text-slate-900 mb-1">Cota mensal e plano</h5>
                <p>A cota é o que cada pessoa ativa recebe todo mês. Um <strong>plano</strong> é um pacote pronto de cotas que você aplica de uma vez. Ao renovar, só a cota é refeita; comprados e cortesias ficam.</p>
            </section>
            <section>
                <h5 class="font-semibold text-slate-900 mb-1">Cortesias</h5>
                <ul class="list-disc list-inside space-y-1.5 text-slate-600">
                    <li><strong>Bônus</strong>: TudiCoins extras com data de validade. São gastos primeiro e o que sobra some no vencimento.</li>
                    <li><strong>Módulo grátis</strong>: os itens escolhidos não cobram durante o período e voltam a cobrar sozinhos.</li>
                    <li>Cancelar encerra na hora.</li>
                </ul>
            </section>
            <section>
                <h5 class="font-semibold text-slate-900 mb-1">Compras e o que o aluno vê</h5>
                <p>Escola e aluno só compram se você liberar. <strong>Minha Carteira</strong> mostra saldo e extrato ao aluno; <strong>EducaShop</strong> aparece sozinho quando o aluno pode comprar.</p>
            </section>
        </div>
        <div class="sticky bottom-0 bg-white border-t border-slate-100 px-5 py-3 flex justify-end">
            <button type="button" id="tudicoins-info-ok" class="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm font-medium hover:bg-blue-700">Entendi</button>
        </div>
    </div>
</div>

<script>
(function() {
    // ---------- flags (switch) ----------
    function sincronizarFlags() {
        document.querySelectorAll('[data-lx-flag]').forEach(function(label) {
            var input = label.querySelector('input[type="checkbox"]');
            label.classList.toggle('is-on', !!(input && input.checked));
        });
    }
    document.querySelectorAll('[data-lx-flag] input').forEach(function(input) {
        input.addEventListener('change', sincronizarFlags);
    });

    // EducaShop acompanha "Aluno pode comprar"
    var alunoCompra = document.querySelector('input[name="creditos_aluno_pode_comprar"]');
    var shop = document.querySelector('input[name="creditos_exibir_menu_comprar"]');
    var shopLabel = shop ? shop.closest('[data-lx-flag]') : null;
    var shopHint = document.getElementById('educashop-flag-hint');
    function sincronizarShop() {
        if (!alunoCompra || !shop || !shopLabel) return;
        var travar = alunoCompra.checked;
        if (travar) shop.checked = true;
        shop.disabled = travar;
        if (travar) shopLabel.setAttribute('data-locked', '1'); else shopLabel.removeAttribute('data-locked');
        if (shopHint) {
            shopHint.textContent = travar
                ? 'Liberado automaticamente porque o aluno pode comprar pacotes.'
                : 'Aparece se a escola liberou a compra no admin ou se o aluno pode comprar sozinho.';
        }
        sincronizarFlags();
    }
    if (alunoCompra) alunoCompra.addEventListener('change', sincronizarShop);
    sincronizarShop();

    // ---------- campos de TudiCoins com prévia em reais ----------
    var BRL = <?= json_encode(Dec::BRL_POR_UNIDADE) ?>;
    function parseBr(str) {
        var s = String(str || '').replace(/[^\d,.-]/g, '').trim();
        if (s.indexOf(',') >= 0) s = s.replace(/\./g, '').replace(',', '.');
        var n = parseFloat(s);
        return isNaN(n) || n < 0 ? 0 : n;
    }
    function formatBr(n) { return n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function atualizarReais(input) {
        var el = document.querySelector('[data-tudicoins-brl-for="' + input.id + '"]');
        if (el) el.textContent = '≈ R$ ' + formatBr(parseBr(input.value) * BRL);
    }
    document.querySelectorAll('[data-tudicoins-money]').forEach(function(input) {
        input.addEventListener('blur', function() { input.value = formatBr(parseBr(input.value)); atualizarReais(input); });
        input.addEventListener('input', function() { atualizarReais(input); });
    });
    ['form-creditos-flags', 'form-cortesia'].forEach(function(formId) {
        var f = document.getElementById(formId);
        if (!f) return;
        f.addEventListener('submit', function() {
            f.querySelectorAll('[data-tudicoins-money]').forEach(function(input) { input.value = formatBr(parseBr(input.value)); });
        });
    });

    // ---------- prévia do plano ----------
    var selPlano = document.getElementById('plano_id');
    var previa = document.getElementById('plano-previa');
    function atualizarPrevia() {
        if (!selPlano || !previa) return;
        var opt = selPlano.options[selPlano.selectedIndex];
        if (!opt || opt.value === '0') { previa.classList.add('hidden'); return; }
        previa.classList.remove('hidden');
        previa.textContent = 'Fica assim: aluno ' + opt.dataset.aluno + ' · professor ' + opt.dataset.professor +
            ' · admin ' + opt.dataset.admin + ' · escola ' + opt.dataset.escola +
            ' · paga: ' + (opt.dataset.pool === '1' ? 'a escola' : 'cada usuário') +
            (opt.dataset.tabela ? ' · tabela: ' + opt.dataset.tabela : '');
    }
    if (selPlano) { selPlano.addEventListener('change', atualizarPrevia); atualizarPrevia(); }

    // ---------- cortesia ----------
    var formCortesia = document.getElementById('form-cortesia');
    if (formCortesia) {
        var poolLigado = <?= $creditosModoPoolEscola ? 'true' : 'false' ?>;
        var selAlvo = document.getElementById('cortesia_alvo');
        var ajudaAlvo = document.getElementById('cortesia-alvo-ajuda');
        var avisoPool = document.getElementById('cortesia-aviso-pool');
        var rotuloValor = document.getElementById('cortesia-valor-rotulo');
        var opcoes = {
            bonus: [
                ['escola', 'Escola (carteira institucional)'],
                ['aluno', 'Todos os alunos ativos'],
                ['professor', 'Todos os professores ativos'],
                ['admin', 'Todos os admins ativos']
            ],
            modulo_gratis: [
                ['todos', 'Todos os perfis'],
                ['aluno', 'Só alunos'],
                ['professor', 'Só professores'],
                ['admin', 'Só admins']
            ]
        };
        function tipoAtual() {
            var r = formCortesia.querySelector('input[name="tipo"]:checked');
            return r ? r.value : 'bonus';
        }
        function atualizarCortesia() {
            var tipo = tipoAtual();
            var anterior = selAlvo.value;
            selAlvo.innerHTML = '';
            opcoes[tipo].forEach(function(o) {
                var opt = document.createElement('option');
                opt.value = o[0]; opt.textContent = o[1];
                selAlvo.appendChild(opt);
            });
            if (opcoes[tipo].some(function(o) { return o[0] === anterior; })) selAlvo.value = anterior;
            else if (tipo === 'bonus' && poolLigado) selAlvo.value = 'escola';

            formCortesia.querySelectorAll('[data-so-tipo]').forEach(function(el) {
                el.classList.toggle('hidden', el.getAttribute('data-so-tipo') !== tipo);
            });
            formCortesia.querySelectorAll('[data-tipo-card]').forEach(function(card) {
                card.classList.toggle('is-sel', card.getAttribute('data-tipo-card') === tipo);
            });
            var fim = document.getElementById('cortesia_valor');
            if (fim) fim.disabled = tipo !== 'bonus';
            atualizarAjudaAlvo();
        }
        function atualizarAjudaAlvo() {
            var tipo = tipoAtual();
            var alvo = selAlvo.value;
            var texto = '';
            if (tipo === 'bonus') {
                texto = alvo === 'escola' ? 'Um único bônus na carteira da escola.' : 'Cada pessoa ativa agora recebe o valor. Quem entrar depois não recebe.';
                if (rotuloValor) rotuloValor.textContent = alvo === 'escola' ? 'no total' : 'por pessoa';
            } else {
                texto = 'Vale para quem usa a IA com este perfil. Itens cobrados direto da carteira da escola só ficam grátis com "Todos os perfis".';
            }
            ajudaAlvo.textContent = texto;
            avisoPool.classList.toggle('hidden', !(tipo === 'bonus' && poolLigado && alvo !== 'escola'));
        }
        formCortesia.querySelectorAll('input[name="tipo"]').forEach(function(r) { r.addEventListener('change', atualizarCortesia); });
        selAlvo.addEventListener('change', atualizarAjudaAlvo);
        atualizarCortesia();

        function paraInputLocal(d) {
            var p = function(n) { return String(n).padStart(2, '0'); };
            return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes());
        }
        formCortesia.querySelectorAll('[data-dias]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var ini = document.getElementById('cortesia_inicio').value;
                var base = ini ? new Date(ini) : new Date();
                base.setDate(base.getDate() + parseInt(btn.getAttribute('data-dias'), 10));
                document.getElementById('cortesia_fim').value = paraInputLocal(base);
            });
        });
    }

    // ---------- itens grátis da cortesia: abas + flags ----------
    var cmRoot = document.querySelector('[data-cm-root]');
    if (cmRoot) {
        var cmTabs = cmRoot.querySelectorAll('[data-cm-tab]');
        var cmPanels = cmRoot.querySelectorAll('[data-cm-panel]');
        var cmTotal = cmRoot.querySelector('[data-cm-total]');
        var CM_ATIVO = ['bg-white', 'text-slate-900', 'shadow-sm', 'ring-1', 'ring-gray-200'];
        var CM_INATIVO = ['text-slate-600'];
        function cmAlternarClasses(el, on) {
            CM_ATIVO.forEach(function(c) { el.classList.toggle(c, on); });
            CM_INATIVO.forEach(function(c) { el.classList.toggle(c, !on); });
        }
        function cmAtivarAba(idx) {
            cmTabs.forEach(function(t) {
                var on = t.getAttribute('data-cm-tab') === String(idx);
                t.setAttribute('aria-selected', on ? 'true' : 'false');
                cmAlternarClasses(t, on);
            });
            cmPanels.forEach(function(p) {
                p.classList.toggle('hidden', p.getAttribute('data-cm-panel') !== String(idx));
            });
        }
        function cmAtualizar() {
            var total = 0;
            cmPanels.forEach(function(p) {
                var idx = p.getAttribute('data-cm-panel');
                var inputs = p.querySelectorAll('input[type="checkbox"]');
                var marcados = 0;
                inputs.forEach(function(i) { if (i.checked) marcados++; });
                total += marcados;
                var badge = cmRoot.querySelector('[data-cm-badge="' + idx + '"]');
                if (badge) {
                    badge.textContent = String(marcados);
                    badge.classList.toggle('hidden', marcados === 0);
                }
                var resumo = cmRoot.querySelector('[data-cm-resumo="' + idx + '"]');
                if (resumo) {
                    resumo.textContent = marcados === 0 ? 'Nenhum ligado' : marcados + ' de ' + inputs.length + ' ligados';
                }
                var btn = cmRoot.querySelector('[data-cm-marcar="' + idx + '"]');
                if (btn) {
                    var todos = inputs.length > 0 && marcados === inputs.length;
                    btn.textContent = todos ? 'Desmarcar todos' : 'Marcar todos';
                }
            });
            if (cmTotal) {
                cmTotal.textContent = total === 0
                    ? 'Nenhum selecionado: vale para todos os itens que cobram'
                    : total + (total === 1 ? ' item grátis selecionado' : ' itens grátis selecionados');
            }
        }
        cmTabs.forEach(function(t) {
            t.addEventListener('click', function() { cmAtivarAba(t.getAttribute('data-cm-tab')); });
        });
        cmRoot.querySelectorAll('[data-cm-marcar]').forEach(function(b) {
            b.addEventListener('click', function() {
                var panel = cmRoot.querySelector('[data-cm-panel="' + b.getAttribute('data-cm-marcar') + '"]');
                if (!panel) return;
                var inputs = panel.querySelectorAll('input[type="checkbox"]');
                var todos = Array.prototype.every.call(inputs, function(i) { return i.checked; });
                inputs.forEach(function(i) { i.checked = !todos; });
                sincronizarFlags();
                cmAtualizar();
            });
        });
        cmRoot.querySelectorAll('input[type="checkbox"]').forEach(function(i) {
            i.addEventListener('change', cmAtualizar);
        });
        // Abre a primeira aba que já tem item marcado; senão, a primeira.
        var abaInicial = 0;
        var achou = false;
        cmPanels.forEach(function(p) {
            if (!achou && p.querySelector('input:checked')) {
                abaInicial = parseInt(p.getAttribute('data-cm-panel'), 10);
                achou = true;
            }
        });
        cmAtivarAba(abaInicial);
        cmAtualizar();
    }

    // ---------- modal de ajuda ----------
    var modal = document.getElementById('tudicoins-info-modal');
    var abrir = document.getElementById('tudicoins-info-abrir');
    if (modal && abrir) {
        if (modal.parentElement !== document.body) document.body.appendChild(modal);
        var abrirModal = function() { modal.classList.remove('hidden'); modal.classList.add('flex'); document.body.classList.add('overflow-hidden'); };
        var fecharModal = function() { modal.classList.add('hidden'); modal.classList.remove('flex'); document.body.classList.remove('overflow-hidden'); };
        abrir.addEventListener('click', abrirModal);
        var fechar = document.getElementById('tudicoins-info-fechar');
        var ok = document.getElementById('tudicoins-info-ok');
        if (fechar) fechar.addEventListener('click', fecharModal);
        if (ok) ok.addEventListener('click', fecharModal);
        modal.addEventListener('click', function(e) { if (e.target === modal) fecharModal(); });
        document.addEventListener('keydown', function(e) { if (e.key === 'Escape' && !modal.classList.contains('hidden')) fecharModal(); });
    }
})();
</script>
