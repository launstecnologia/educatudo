<?php
$turma = $turma ?? [];
$config = $config ?? [];
$alunos = $alunos ?? [];
$ano_letivo_id = (int) ($ano_letivo_id ?? 0);
$lista_schema_ready = (bool) ($lista_schema_ready ?? false);
$campos_exportacao = $campos_exportacao ?? [];
$totais_listagem = $totais_listagem ?? ['total' => count($alunos), 'masculino' => 0, 'feminino' => 0];
$csrf_token = $csrf_token ?? '';
$motivosSaida = is_array($motivos_saida ?? null) ? $motivos_saida : [];
$podeAlterarMotivo = !empty($pode_alterar_motivo_saida);
$turmaId = (int) ($turma['id'] ?? 0);

$grupos_exportacao = [
    'lista' => 'Lista de chamada',
    'aluno' => 'Dados do aluno',
    'endereco' => 'Endereço',
];
$campos_por_grupo = [];
foreach ($campos_exportacao as $key => $meta) {
    $grupo = $meta['grupo'] ?? 'aluno';
    $campos_por_grupo[$grupo][] = ['key' => $key, 'label' => $meta['label'] ?? $key];
}
$campos_padrao = ['numero_chamada', 'nome', 'ra'];
$exportUrl = URL . '/admin/turmas/' . $turmaId . '/lista-chamada/exportar';

$criterioAtual = (string) ($config['criterio_ordem'] ?? 'alfabetica');
$criterioLabel = match ($criterioAtual) {
    'meninas_primeiro' => 'Meninas 1º',
    'meninos_primeiro' => 'Meninos 1º',
    default => 'A–Z',
};

$page_header_title = 'Lista de Chamada';
$page_header_subtitle = 'Numeração e ordenação da turma ' . (string) ($turma['nome'] ?? '');
$nomeTrilhaTurma = trim((string) ($turma['nome'] ?? ''));
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('/admin/turmas/' . $turmaId . '/lista-chamada', 'Lista de Chamada', [
    ['rotulo' => 'Acadêmico', 'url' => '/admin/academico'],
    ['rotulo' => 'Turmas', 'url' => '/admin/turmas'],
    ['rotulo' => $nomeTrilhaTurma !== '' ? $nomeTrilhaTurma : 'Turma', 'url' => '/admin/turmas/' . $turmaId],
    ['rotulo' => 'Lista de Chamada'],
]);
ob_start();
?>
<a href="<?= URL ?>/admin/turmas/<?= $turmaId ?>"
   class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
    <i class="fa-solid fa-arrow-left mr-2 text-gray-500"></i>
    Voltar à turma
</a>
<?php
$page_header_actions = ob_get_clean();
?>
<div class="mb-6">
    <?php include __DIR__ . '/../../../../../Views/layouts/components/trilha.php'; ?>
    <div class="mt-4 flex justify-between items-center gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary text-white">
                <i class="fa-solid fa-clipboard-list text-lg" aria-hidden="true"></i>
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
<?php

$flash_status = (($flash_type ?? '') === 'success') ? 'success' : ((($flash_message ?? '') !== '') ? 'error' : '');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<?php if (!empty($aviso_restaurados)): ?>
<div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
    <i class="fa-solid fa-circle-info mr-1"></i><?= htmlspecialchars((string) $aviso_restaurados) ?>
    A escola pode definir o número de cada um, se quiser.
</div>
<?php endif; ?>

<?php if (!$lista_schema_ready): ?>
<div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <p class="font-medium">A lista de chamada ainda não está disponível neste banco.</p>
        <p class="mt-1">Execute a migration <code class="text-xs bg-amber-100 px-1 py-0.5 rounded">059_lista_chamada.sql</code> (e <code class="text-xs bg-amber-100 px-1 py-0.5 rounded">2026_08_23_alunos_sexo.sql</code>) no painel Master.</p>
    </div>
</div>
<?php else: ?>

<div class="grid grid-cols-2 xl:grid-cols-4 gap-3 mb-6">
    <?php
    $resumoCards = [
        ['label' => 'Alunos na lista', 'value' => (string) (int) ($totais_listagem['total'] ?? 0), 'icon' => 'fa-list-ol', 'valueClass' => 'text-gray-900', 'iconClass' => 'bg-slate-100 text-slate-600', 'text' => false],
        ['label' => 'Masculino', 'value' => (string) (int) ($totais_listagem['masculino'] ?? 0), 'icon' => 'fa-mars', 'valueClass' => 'text-blue-700', 'iconClass' => 'bg-blue-50 text-blue-600', 'text' => false],
        ['label' => 'Feminino', 'value' => (string) (int) ($totais_listagem['feminino'] ?? 0), 'icon' => 'fa-venus', 'valueClass' => 'text-pink-700', 'iconClass' => 'bg-pink-50 text-pink-600', 'text' => false],
        ['label' => 'Critério', 'value' => $criterioLabel, 'icon' => 'fa-arrow-down-a-z', 'valueClass' => 'text-gray-900', 'iconClass' => 'bg-slate-100 text-slate-600', 'text' => true],
    ];
    foreach ($resumoCards as $card):
    ?>
    <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
        <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500"><?= htmlspecialchars($card['label']) ?></p>
                <p class="mt-1 <?= $card['text'] ? 'text-lg' : 'text-2xl' ?> font-bold leading-none <?= htmlspecialchars($card['valueClass']) ?>">
                    <?= htmlspecialchars($card['value']) ?>
                </p>
            </div>
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl <?= htmlspecialchars($card['iconClass']) ?>">
                <i class="fa-solid <?= htmlspecialchars($card['icon']) ?> text-sm"></i>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-1 space-y-6">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Configuração</h3>
                <p class="text-sm text-gray-500 mt-0.5">O critério só vale ao reorganizar. Aluno novo entra no final e o número segue o ano letivo.</p>
            </div>
            <form method="POST" action="<?= URL ?>/admin/turmas/<?= $turmaId ?>/lista-chamada/config" class="p-6 space-y-6">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="ano_letivo_id" value="<?= $ano_letivo_id ?>">

                <div>
                    <label for="criterio_ordem" class="block text-sm font-medium text-gray-700 mb-2">Critério de ordem</label>
                    <select id="criterio_ordem" name="criterio_ordem"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                        <option value="alfabetica" <?= $criterioAtual === 'alfabetica' ? 'selected' : '' ?>>Alfabética</option>
                        <option value="meninas_primeiro" <?= $criterioAtual === 'meninas_primeiro' ? 'selected' : '' ?>>Meninas primeiro</option>
                        <option value="meninos_primeiro" <?= $criterioAtual === 'meninos_primeiro' ? 'selected' : '' ?>>Meninos primeiro</option>
                    </select>
                </div>

                <div>
                    <label for="data_corte" class="block text-sm font-medium text-gray-700 mb-2">Data limite (na reorganização, entrada tardia vai ao final)</label>
                    <input type="date" id="data_corte" name="data_corte" value="<?= htmlspecialchars($config['data_corte'] ?? '') ?>"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                    <?php if (empty($config['data_corte'])): ?>
                        <p class="text-xs text-gray-500 mt-1">
                            Sem data aqui, vale o padrão da escola<?= !empty($data_limite_efetiva) ? ': ' . htmlspecialchars(date('d/m/Y', strtotime((string) $data_limite_efetiva))) : '' ?>.
                        </p>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn-primary-custom w-full px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90">
                    Salvar configuração
                </button>
            </form>
            <div class="px-6 pb-6">
                <form method="POST" action="<?= URL ?>/admin/turmas/<?= $turmaId ?>/lista-chamada/recalcular"
                      class="js-form-senha-lista"
                      data-mensagem="Reorganizar a numeração pelo critério salvo? Os números mudam e passam a valer o ano letivo inteiro.">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="ano_letivo_id" value="<?= $ano_letivo_id ?>">
                    <input type="hidden" name="senha_confirmacao" value="" class="js-senha-lista">
                    <button type="submit"
                            class="w-full inline-flex items-center justify-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                        <i class="fa-solid fa-arrows-rotate mr-2 text-gray-500"></i>
                        Reorganizar numeração
                    </button>
                    <p class="text-xs text-gray-500 mt-2">Pede a sua senha. Quem saiu guarda o número, e ninguém recebe o número dele. Aluno novo permanece no final até esta reorganização.</p>
                </form>
            </div>
        </div>

        <?php $padrao = $padrao_escola ?? []; ?>
        <details class="bg-white rounded-xl shadow-sm border border-gray-200">
            <summary class="px-6 py-4 cursor-pointer text-lg font-semibold text-gray-900">Padrão da escola</summary>
            <form method="POST" action="<?= URL ?>/admin/turmas/<?= $turmaId ?>/lista-chamada/padrao-escola" class="px-6 pb-6 space-y-4">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <p class="text-xs text-gray-500">Vale para toda turma que não tem configuração própria.</p>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Critério de ordem</label>
                    <select name="padrao_criterio_ordem" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                        <?php foreach (['alfabetica' => 'Alfabética', 'meninas_primeiro' => 'Meninas primeiro', 'meninos_primeiro' => 'Meninos primeiro'] as $v => $l): ?>
                            <option value="<?= $v ?>" <?= ($padrao['criterio_ordem'] ?? '') === $v ? 'selected' : '' ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Data limite sem data na turma</label>
                    <?php $dl = (string) ($padrao['data_limite'] ?? 'inicio_do_ano'); ?>
                    <select name="padrao_data_limite" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                        <option value="inicio_do_ano" <?= $dl === 'inicio_do_ano' ? 'selected' : '' ?>>Início do ano letivo (quem chegou depois fica no final)</option>
                        <?php if ($dl !== 'inicio_do_ano'): ?><option value="<?= htmlspecialchars($dl) ?>" selected><?= htmlspecialchars($dl) ?></option><?php endif; ?>
                    </select>
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="padrao_mostrar_quem_saiu" value="1" <?= !empty($padrao['mostrar_quem_saiu']) ? 'checked' : '' ?>>
                    Mostrar quem saiu, com a sigla e a data
                </label>
                <div>
                    <p class="text-sm font-medium text-gray-700 mb-1">Siglas de saída</p>
                    <p class="text-xs text-gray-500 mb-2">A escola muda o nome e a sigla. O destino no Censo de cada motivo é fixo.</p>
                    <table class="w-full text-sm">
                        <?php foreach (($motivos_saida ?? []) as $motivo => $def): ?>
                            <tr>
                                <td class="py-1 pr-2"><input name="motivo[<?= htmlspecialchars((string) $motivo) ?>][sigla]" value="<?= htmlspecialchars($def['sigla']) ?>" maxlength="5" class="w-14 px-2 py-1 border border-gray-300 rounded"></td>
                                <td class="py-1 pr-2"><input name="motivo[<?= htmlspecialchars((string) $motivo) ?>][nome]" value="<?= htmlspecialchars($def['nome']) ?>" maxlength="60" class="w-full px-2 py-1 border border-gray-300 rounded"></td>
                                <td class="py-1 text-xs text-gray-500 whitespace-nowrap"><?= htmlspecialchars((string) (($destinos_censo ?? [])[$def['censo']] ?? $def['censo'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Frequência de quem chega sem dado da escola de origem</label>
                    <?php $ae = (string) ($padrao['antes_da_entrada'] ?? 'fora'); ?>
                    <select name="padrao_antes_da_entrada" class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                        <option value="fora" <?= $ae !== 'presenca' ? 'selected' : '' ?>>Aulas de antes da entrada ficam fora da conta (padrão)</option>
                        <option value="presenca" <?= $ae === 'presenca' ? 'selected' : '' ?>>Contar como presença</option>
                    </select>
                    <p class="text-xs text-amber-700 mt-1">"Contar como presença" pode aprovar por frequência quem não veio às aulas.</p>
                </div>
                <button type="submit" class="btn-primary-custom w-full px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90">Salvar padrão da escola</button>
            </form>
        </details>

        <div class="bg-white rounded-xl shadow-sm border border-gray-200">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Exportar lista</h3>
                <p class="text-sm text-gray-500 mt-0.5">Escolha os campos e o formato do documento.</p>
            </div>
            <form id="form-exportar-lista-chamada" method="GET" action="<?= htmlspecialchars($exportUrl) ?>" class="p-6 space-y-6">
                <input type="hidden" name="formato" id="export-formato" value="pdf">

                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-sm font-medium text-gray-700">Campos a exibir</label>
                        <button type="button" id="btn-toggle-todos-campos"
                                class="text-xs font-medium text-gray-600 hover:text-gray-900">
                            Selecionar todos
                        </button>
                    </div>
                    <div class="max-h-56 overflow-y-auto border border-gray-200 rounded-lg p-3 space-y-3 bg-gray-50">
                        <?php foreach ($grupos_exportacao as $grupoKey => $grupoLabel): ?>
                            <?php if (empty($campos_por_grupo[$grupoKey])) continue; ?>
                            <div>
                                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1"><?= htmlspecialchars($grupoLabel) ?></p>
                                <div class="space-y-1">
                                    <?php foreach ($campos_por_grupo[$grupoKey] as $campo): ?>
                                        <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                                            <input type="checkbox" name="campos[]" value="<?= htmlspecialchars($campo['key']) ?>"
                                                   class="campo-exportacao rounded border-gray-300 text-purple-600 focus:ring-purple-500"
                                                   <?= in_array($campo['key'], $campos_padrao, true) ? 'checked' : '' ?>>
                                            <span><?= htmlspecialchars($campo['label']) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                        <input type="checkbox" name="assinatura" value="1"
                               class="rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                        <span>Espaço para assinatura na última coluna</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                        <input type="checkbox" name="logo" value="1" checked
                               class="rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                        <span>Incluir logo no topo</span>
                    </label>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Orientação da página</label>
                    <div class="flex gap-4">
                        <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                            <input type="radio" name="orientacao" value="vertical" checked
                                   class="border-gray-300 text-purple-600 focus:ring-purple-500">
                            <span>Vertical</span>
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                            <input type="radio" name="orientacao" value="horizontal"
                                   class="border-gray-300 text-purple-600 focus:ring-purple-500">
                            <span>Horizontal</span>
                        </label>
                    </div>
                </div>

                <div class="flex flex-col gap-2">
                    <button type="submit" onclick="document.getElementById('export-formato').value='pdf';"
                            class="btn-primary-custom w-full px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90">
                        <i class="fa-solid fa-file-pdf mr-2"></i> Exportar PDF
                    </button>
                    <button type="submit" onclick="document.getElementById('export-formato').value='excel';"
                            class="w-full inline-flex items-center justify-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                        <i class="fa-solid fa-file-excel mr-2 text-gray-500"></i> Exportar Excel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">Alunos</h3>
                <p class="text-xs text-gray-500 mt-0.5">Quem saiu continua na lista, em cinza, com a sigla e a data da saída. O aluno de teste não aparece.</p>
            </div>
            <span class="text-sm text-gray-500"><?= count($alunos) ?> na lista</span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nº</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nome</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">RA</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Sexo</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Obs.</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (empty($alunos)): ?>
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-gray-500">
                                <i class="fa-solid fa-clipboard-list text-4xl text-gray-300 mb-4"></i>
                                <p>Nenhum aluno na lista ainda.</p>
                                <p class="text-sm mt-1">Aluno ativo vinculado à turma entra no final ao abrir esta página.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($alunos as $a): ?>
                            <?php
                            $sexo = strtoupper(trim((string) ($a['sexo'] ?? '')));
                            $sexoTexto = match ($sexo) {
                                'F' => 'Feminino',
                                'M' => 'Masculino',
                                'N' => 'Neutro / outro',
                                default => '—',
                            };
                            ?>
                            <?php $saiu = !empty($a['saiu']); ?>
                            <tr class="<?= $saiu ? 'bg-gray-50 text-gray-400' : 'hover:bg-gray-50' ?>">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <form method="POST" action="<?= URL ?>/admin/turmas/<?= $turmaId ?>/lista-chamada/numero"
                                          class="js-form-senha-lista flex items-center gap-1.5"
                                          data-mensagem="Alterar o número deste aluno? Quem estiver entre a posição antiga e a nova também muda. O número vale o ano letivo inteiro.">
                                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                        <input type="hidden" name="ano_letivo_id" value="<?= $ano_letivo_id ?>">
                                        <input type="hidden" name="aluno_id" value="<?= (int) ($a['aluno_id'] ?? 0) ?>">
                                        <input type="hidden" name="para_ultimo" value="0" class="js-para-ultimo">
                                        <input type="hidden" name="senha_confirmacao" value="" class="js-senha-lista">
                                        <input type="number" name="numero_chamada" min="1" required
                                               value="<?= ($a['numero_chamada'] ?? null) === null ? '' : (int) $a['numero_chamada'] ?>"
                                               placeholder="—"
                                               aria-label="Número de <?= htmlspecialchars($a['nome'] ?? 'aluno') ?>"
                                               class="w-16 px-2 py-1.5 border border-gray-300 rounded-lg bg-white text-sm font-semibold text-gray-900 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                                        <button type="submit" title="Salvar este número" aria-label="Salvar número"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50">
                                            <i class="fa-solid fa-check text-xs"></i>
                                        </button>
                                        <button type="submit" data-para-ultimo="1" title="Enviar para o último" aria-label="Enviar para o último"
                                                class="inline-flex h-8 px-2 items-center justify-center rounded-lg border border-gray-300 text-xs font-medium text-gray-700 hover:bg-gray-50">
                                            Último
                                        </button>
                                    </form>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    <?php if ($saiu): ?>
                                        <span class="mr-1 inline-flex px-2 py-0.5 text-xs font-semibold rounded-full bg-gray-200 text-gray-700"><?= htmlspecialchars((string) ($a['rotulo_saida'] ?? '')) ?></span>
                                        <span class="text-gray-500"><?= htmlspecialchars($a['nome'] ?? '') ?></span>
                                        <?php if (($a['motivo_saida'] ?? '') === \App\Dominio\Pessoas\Services\SituacaoNaTurma::NAO_INFORMADO && (int) ($a['matricula_saida_id'] ?? 0) > 0 && $podeAlterarMotivo): ?>
                                            <form method="POST" action="<?= URL ?>/admin/turmas/<?= $turmaId ?>/lista-chamada/motivo-saida" class="mt-1 flex items-center gap-1">
                                                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                                <input type="hidden" name="matricula_id" value="<?= (int) $a['matricula_saida_id'] ?>">
                                                <span class="text-xs text-amber-700">Motivo não informado:</span>
                                                <select name="motivo_saida" required class="px-2 py-1 border border-gray-300 rounded text-xs text-gray-800 bg-white">
                                                    <option value="">Escolha</option>
                                                    <?php foreach ($motivosSaida as $mCod => $mDef): ?>
                                                        <option value="<?= htmlspecialchars((string) $mCod) ?>"><?= htmlspecialchars($mDef['sigla'] . ' · ' . $mDef['nome']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" class="px-2 py-1 rounded border border-gray-300 text-xs text-gray-700 hover:bg-gray-100">Gravar</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?= htmlspecialchars($a['nome'] ?? '') ?>
                                    <?php endif; ?>
                                    <?php if (!$saiu && !empty($a['marcado_tr'])): ?>
                                        <span class="ml-1 inline-flex px-2 py-0.5 text-xs font-semibold rounded-full bg-red-100 text-red-800">TR</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600"><?= htmlspecialchars($a['ra'] ?? '') ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600"><?= htmlspecialchars($sexoTexto) ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <?php if (!empty($a['restaurado_em']) && ($a['numero_chamada'] ?? null) === null): ?>
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-700">Sem o número original</span>
                                    <?php elseif (!empty($a['entrada_tardia'])): ?>
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-amber-100 text-amber-800">Entrada tardia</span>
                                    <?php else: ?>
                                        <span class="text-gray-400">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($alunos)): ?>
        <div class="px-6 py-3 border-t border-gray-200 bg-gray-50 text-sm text-gray-700 flex flex-wrap gap-x-6 gap-y-1">
            <span><strong>Total:</strong> <?= (int) ($totais_listagem['total'] ?? 0) ?></span>
            <span><strong>Masculino:</strong> <?= (int) ($totais_listagem['masculino'] ?? 0) ?></span>
            <span><strong>Feminino:</strong> <?= (int) ($totais_listagem['feminino'] ?? 0) ?></span>
        </div>
        <?php endif; ?>
    </div>
</div>

<div id="modal-senha-lista" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="modal-senha-lista-titulo">
    <div class="absolute inset-0 bg-gray-900/40" data-fechar-senha-lista></div>
    <div class="relative w-full max-w-md rounded-xl bg-white shadow-lg border border-gray-200 p-6">
        <h3 id="modal-senha-lista-titulo" class="text-lg font-semibold text-gray-900">Confirme sua senha</h3>
        <p id="modal-senha-lista-texto" class="text-sm text-gray-600 mt-2">A alteração da numeração pede a senha de acesso.</p>
        <label for="senha-lista-confirmacao" class="block text-sm font-medium text-gray-700 mt-4 mb-2">Senha</label>
        <input type="password" id="senha-lista-confirmacao" autocomplete="current-password"
               class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-transparent">
        <p id="modal-senha-lista-erro" class="hidden text-sm text-red-600 mt-2"></p>
        <div class="mt-6 flex justify-end gap-3">
            <button type="button" data-fechar-senha-lista
                    class="px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">
                Cancelar
            </button>
            <button type="button" id="btn-confirmar-senha-lista"
                    class="btn-primary-custom px-4 py-2.5 rounded-lg text-sm font-semibold hover:opacity-90">
                Confirmar
            </button>
        </div>
    </div>
</div>

<script <?= \App\Core\CspPolitica::attrNonce() ?>>
(function () {
    var modal = document.getElementById('modal-senha-lista');
    var texto = document.getElementById('modal-senha-lista-texto');
    var erro = document.getElementById('modal-senha-lista-erro');
    var campo = document.getElementById('senha-lista-confirmacao');
    var botao = document.getElementById('btn-confirmar-senha-lista');
    var formPendente = null;
    if (!modal || !campo || !botao) return;

    function fechar() {
        modal.classList.add('hidden');
        campo.value = '';
        erro.classList.add('hidden');
        erro.textContent = '';
        formPendente = null;
    }

    function abrir(form) {
        formPendente = form;
        texto.textContent = form.getAttribute('data-mensagem') || 'Confirme sua senha para alterar a numeração.';
        erro.classList.add('hidden');
        campo.value = '';
        modal.classList.remove('hidden');
        campo.focus();
    }

    document.querySelectorAll('.js-form-senha-lista').forEach(function (form) {
        form.addEventListener('click', function (e) {
            var btn = e.target.closest('button[type="submit"]');
            if (!btn || !form.contains(btn)) return;
            var destino = form.querySelector('.js-para-ultimo');
            if (destino) destino.value = btn.getAttribute('data-para-ultimo') === '1' ? '1' : '0';
        });
        form.addEventListener('submit', function (e) {
            if (form.getAttribute('data-senha-ok') === '1') return;
            e.preventDefault();
            abrir(form);
        });
    });

    modal.addEventListener('click', function (e) {
        if (e.target.closest('[data-fechar-senha-lista]')) fechar();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.classList.contains('hidden')) fechar();
    });

    function confirmar() {
        if (!formPendente) return;
        if (campo.value === '') {
            erro.textContent = 'Informe sua senha de acesso.';
            erro.classList.remove('hidden');
            campo.focus();
            return;
        }
        var hidden = formPendente.querySelector('.js-senha-lista');
        if (hidden) hidden.value = campo.value;
        formPendente.setAttribute('data-senha-ok', '1');
        var enviar = formPendente;
        fechar();
        enviar.submit();
    }

    botao.addEventListener('click', confirmar);
    campo.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            confirmar();
        }
    });
})();
</script>

<script <?= \App\Core\CspPolitica::attrNonce() ?>>
(function () {
    var form = document.getElementById('form-exportar-lista-chamada');
    var toggleBtn = document.getElementById('btn-toggle-todos-campos');
    if (!form || !toggleBtn) return;

    form.addEventListener('submit', function (e) {
        var checked = form.querySelectorAll('.campo-exportacao:checked');
        if (checked.length === 0) {
            e.preventDefault();
            alert('Selecione pelo menos um campo para exportar.');
        }
    });

    toggleBtn.addEventListener('click', function () {
        var boxes = form.querySelectorAll('.campo-exportacao');
        var allChecked = Array.prototype.every.call(boxes, function (b) { return b.checked; });
        boxes.forEach(function (b) { b.checked = !allChecked; });
        toggleBtn.textContent = allChecked ? 'Selecionar todos' : 'Desmarcar todos';
    });
})();
</script>

<?php endif; ?>
