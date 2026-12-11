<?php
$detalhe = $detalhe ?? [];
$bloco = $detalhe['bloco'] ?? [];
$blocoId = (int) ($bloco['id'] ?? 0);
$baseUrl = URL . ($base ?? '');
$turmas = $detalhe['turmas'] ?? [];
$provas = $detalhe['provas'] ?? [];
$leituras = $detalhe['leituras'] ?? ['itens' => [], 'pagina' => 1, 'paginas' => 1, 'total' => 0, 'por_pagina' => 10];
$filtros = $detalhe['filtros'] ?? ['turma_id' => 0, 'materia_id' => 0, 'professor_id' => 0];
$filtroTurma = (int) ($filtros['turma_id'] ?? 0);
$filtroMateria = (int) ($filtros['materia_id'] ?? 0);
$filtroProfessor = (int) ($filtros['professor_id'] ?? 0);
$materiasFiltro = $detalhe['materias'] ?? [];
$professoresFiltro = $detalhe['professores'] ?? [];
$filtrosAtivosCount = ($filtroTurma > 0 ? 1 : 0) + ($filtroMateria > 0 ? 1 : 0) + ($filtroProfessor > 0 ? 1 : 0);
$badges = [
    'na_fila' => ['Na fila', 'bg-gray-100 text-gray-700'],
    'lendo' => ['Lendo', 'bg-blue-100 text-blue-800'],
    'revisao' => ['Revisão', 'bg-amber-100 text-amber-800'],
    'repetida' => ['Repetida', 'bg-amber-100 text-amber-800'],
    'confirmada' => ['Lançada', 'bg-green-100 text-green-800'],
    'erro' => ['Erro', 'bg-red-100 text-red-800'],
];
$cortar = static function (string $texto, int $limite): string {
    $texto = trim($texto);
    if ($texto === '') {
        return '—';
    }
    if (mb_strlen($texto) <= $limite) {
        return $texto;
    }
    return rtrim(mb_substr($texto, 0, $limite - 1)) . '…';
};
$montarUrl = static function (array $troca = [], int $pagina = 0) use ($baseUrl, $blocoId, $filtroTurma, $filtroMateria, $filtroProfessor): string {
    $consulta = [
        'turma_id' => array_key_exists('turma_id', $troca) ? (int) $troca['turma_id'] : $filtroTurma,
        'materia_id' => array_key_exists('materia_id', $troca) ? (int) $troca['materia_id'] : $filtroMateria,
        'professor_id' => array_key_exists('professor_id', $troca) ? (int) $troca['professor_id'] : $filtroProfessor,
    ];
    $limpo = [];
    foreach (['turma_id', 'materia_id', 'professor_id'] as $chave) {
        if ((int) $consulta[$chave] > 0) {
            $limpo[$chave] = (int) $consulta[$chave];
        }
    }
    if ($pagina > 1) {
        $limpo['page'] = $pagina;
    }
    $qs = http_build_query($limpo);
    return $baseUrl . '/blocos/' . $blocoId . ($qs === '' ? '' : '?' . $qs);
};
$ocultos = '';
if ($filtroTurma > 0) {
    $ocultos .= '<input type="hidden" name="turma_id" value="' . $filtroTurma . '">';
}
if ($filtroMateria > 0) {
    $ocultos .= '<input type="hidden" name="materia_id" value="' . $filtroMateria . '">';
}
if ($filtroProfessor > 0) {
    $ocultos .= '<input type="hidden" name="professor_id" value="' . $filtroProfessor . '">';
}
$partialAdmin = dirname(__DIR__, 4) . '/Views/admin/_partials';
$ui = $partialAdmin . '/ui';
$dropdown = $partialAdmin . '/row_actions_dropdown.php';
$selectClass = 'w-full px-4 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-purple-500 focus:border-transparent';
$pagina = (int) ($leituras['pagina'] ?? 1);
$paginas = (int) ($leituras['paginas'] ?? 1);
$total = (int) ($leituras['total'] ?? 0);
$porPagina = (int) ($leituras['por_pagina'] ?? 10);
$tituloHeader = trim((string) ($bloco['titulo'] ?? 'Prova impressa'));
if ($tituloHeader === '') {
    $tituloHeader = 'Prova impressa';
}
$bimestreHeader = (int) ($bloco['bimestre'] ?? 0);
$statusHeader = ucfirst(str_replace('_', ' ', trim((string) ($bloco['status'] ?? ''))));
$prazoHeader = !empty($bloco['prazo_entrega_professor'])
    ? date('d/m/Y H:i', strtotime((string) $bloco['prazo_entrega_professor']))
    : '';
$subtituloPartes = ['Prova impressa'];
if ($bimestreHeader > 0) {
    $subtituloPartes[] = (new \App\Modulos\RegrasAcademicas\Models\RecuperacaoConfig())->rotuloVisivel((int) ($bloco['ano_letivo'] ?? 0), $bimestreHeader);
}
if ($statusHeader !== '') {
    $subtituloPartes[] = 'Status: ' . $statusHeader;
}
if ($prazoHeader !== '') {
    $subtituloPartes[] = 'Prazo: ' . $prazoHeader;
}
$page_header_title = $tituloHeader;
$page_header_subtitle = implode(' • ', $subtituloPartes);
$page_header_icon = 'fa-solid fa-print';
$page_header_actions = '';
$urlVoltarBloco = URL . '/admin/provas/blocos/' . $blocoId . '/gerenciar';
$trilhaBloco = \App\Modulos\EventosAvaliativos\Services\RetornoListaProva::trilhaParaBloco($blocoId, $tituloHeader);
$indiceBloco = count($trilhaBloco) - 1;
if ($indiceBloco >= 0) {
    $trilhaBloco[$indiceBloco]['url'] = '/admin/provas/blocos/' . $blocoId . '/gerenciar';
}
$trilhaBloco[] = ['rotulo' => 'Ler gabaritos'];
$trilhaItens = \App\Helpers\TrilhaAdmin::montar('', 'Ler gabaritos', $trilhaBloco);
$btnCabecalho = 'inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50';
?>
<div class="[&>div]:!mb-2">
<?php include $partialAdmin . '/page_header_list.php'; ?>
</div>
<hr class="border-0 border-t border-gray-200 my-0">
<div class="py-2.5 flex flex-wrap items-center justify-between gap-2">
    <a href="<?= htmlspecialchars($urlVoltarBloco, ENT_QUOTES, 'UTF-8') ?>" class="<?= $btnCabecalho ?>">
        <i class="fa-solid fa-arrow-left text-gray-500 text-xs" aria-hidden="true"></i>
        Voltar
    </a>
    <div class="flex flex-wrap items-center gap-2 justify-end">
        <button type="button" data-csp-click="openFiltroDrawer" class="<?= $btnCabecalho ?>">
            <i class="fa-solid fa-filter text-gray-500 text-xs" aria-hidden="true"></i>
            Filtros
            <?php if ($filtrosAtivosCount > 0): ?>
            <span class="ml-1 inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full bg-blue-600 text-white text-xs font-semibold"><?= $filtrosAtivosCount ?></span>
            <?php endif; ?>
        </button>
        <a href="<?= htmlspecialchars($baseUrl . '/blocos/' . $blocoId . '/chave', ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="<?= $btnCabecalho ?>">
            <i class="fa-solid fa-key text-gray-500 text-xs" aria-hidden="true"></i>
            Chave de correção
        </a>
        <?php if (!empty($captura_qr['png'])): ?>
        <button type="button" data-csp-click="abrirLeituraCelularBloco" class="<?= $btnCabecalho ?>">
            <i class="fa-solid fa-qrcode text-xs" aria-hidden="true"></i>
            Ler pelo celular
        </button>
        <?php endif; ?>
        <button type="button" data-csp-click="openScansDrawer" class="btn-primary-custom inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-sm font-semibold hover:opacity-90">
            <i class="fa-solid fa-file-arrow-up text-xs" aria-hidden="true"></i>
            Scans
        </button>
    </div>
</div>
<hr class="border-0 border-t border-gray-200 mt-0 mb-6">
<div class="w-full space-y-6">
    <?php require __DIR__ . '/flash.php'; ?>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Aluno</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Turma</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Matéria</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Professor</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nota</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Situação</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Quando</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Ações</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (empty($leituras['itens'])): ?>
                    <tr>
                        <td colspan="8" class="px-6 py-12 text-center text-gray-500"><?= $filtrosAtivosCount > 0 ? 'Nenhuma leitura com esses filtros.' : 'Nenhum scan enviado.' ?></td>
                    </tr>
                    <?php else: ?>
                    <?php foreach ($leituras['itens'] as $leitura): ?>
                    <?php
                    $badge = $badges[$leitura['status']] ?? ['—', 'bg-gray-100 text-gray-700'];
                    $alunoCheio = (string) ($leitura['aluno_nome'] ?? 'Aluno não identificado');
                    $turmaCheia = (string) ($leitura['turma_nome'] ?? '—');
                    $materiaCheia = (string) ($leitura['materia_nome'] ?? 'Prova');
                    $professorCheio = (string) ($leitura['professor_nome'] ?? 'Professor');
                    $mostrarMensagem = ($leitura['status'] ?? '') !== 'confirmada' && trim((string) ($leitura['mensagem'] ?? '')) !== '';
                    ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-4 text-sm text-gray-900 max-w-[11rem]">
                            <span class="block truncate font-medium" title="<?= htmlspecialchars($alunoCheio) ?>"><?= htmlspecialchars($cortar($alunoCheio, 26)) ?></span>
                            <?php if ($mostrarMensagem): ?>
                            <span class="block truncate text-gray-500 mt-1" title="<?= htmlspecialchars((string) $leitura['mensagem']) ?>"><?= htmlspecialchars($cortar((string) $leitura['mensagem'], 32)) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-4 text-sm text-gray-700 max-w-[6rem]">
                            <span class="block truncate" title="<?= htmlspecialchars($turmaCheia) ?>"><?= htmlspecialchars($cortar($turmaCheia, 10)) ?></span>
                        </td>
                        <td class="px-4 py-4 text-sm text-gray-900 max-w-[8rem]">
                            <span class="block truncate" title="<?= htmlspecialchars($materiaCheia) ?>"><?= htmlspecialchars($cortar($materiaCheia, 18)) ?></span>
                        </td>
                        <td class="px-4 py-4 text-sm text-gray-700 max-w-[9rem]">
                            <span class="block truncate" title="<?= htmlspecialchars($professorCheio) ?>"><?= htmlspecialchars($cortar($professorCheio, 22)) ?></span>
                        </td>
                        <td class="px-4 py-4 text-sm text-gray-900 whitespace-nowrap"><?= $leitura['nota'] === null ? '—' : htmlspecialchars(number_format((float) $leitura['nota'], 2, ',', '.')) ?></td>
                        <td class="px-4 py-4">
                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium <?= $badge[1] ?>"><?= htmlspecialchars($badge[0]) ?></span>
                        </td>
                        <td class="px-4 py-4 text-sm text-gray-600 whitespace-nowrap"><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $leitura['criado_em']))) ?></td>
                        <td class="px-4 py-4 text-right">
                            <?php ob_start(); ?>
                            <a href="<?= htmlspecialchars($baseUrl) ?>/leituras/<?= (int) $leitura['id'] ?>"
                               class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                <i class="fa-solid fa-eye text-gray-400 w-4 text-center"></i> Revisar
                            </a>
                            <form method="post" action="<?= htmlspecialchars($baseUrl) ?>/leituras/<?= (int) $leitura['id'] ?>/excluir"
                                  data-csp-confirm="Excluir esta leitura? A nota já lançada na prova permanece.">
                                <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                                <?= $ocultos ?>
                                <button type="submit" class="flex items-center gap-2 w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                                    <i class="fa-solid fa-trash-can text-red-400 w-4 text-center"></i> Excluir
                                </button>
                            </form>
                            <?php $row_actions_dropdown_items = ob_get_clean(); ?>
                            <?php $row_actions_dropdown_id = 'row-actions-leitura-bloco-' . (int) $leitura['id'] . '-' . (int) ($leitura['materia_id'] ?? 0); ?>
                            <?php include $dropdown; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($total > 0): ?>
        <div class="px-6 py-4 border-t border-gray-200 flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-gray-600">
                Exibindo <?= min(($pagina - 1) * $porPagina + 1, $total) ?>–<?= min($pagina * $porPagina, $total) ?> de <?= $total ?> registro(s)
            </p>
            <?php if ($paginas > 1): ?>
            <div class="flex items-center gap-1">
                <?php if ($pagina > 1): ?>
                <a href="<?= htmlspecialchars($montarUrl([], $pagina - 1)) ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Anterior</a>
                <?php endif; ?>
                <?php for ($i = max(1, $pagina - 2); $i <= min($paginas, $pagina + 2); $i++): ?>
                <a href="<?= htmlspecialchars($montarUrl([], $i === 1 ? 0 : $i)) ?>" class="px-3 py-1.5 text-sm font-medium rounded-lg <?= $i === $pagina ? 'bg-primary text-white' : 'text-gray-700 bg-gray-100 hover:bg-gray-200' ?>"><?= $i ?></a>
                <?php endfor; ?>
                <?php if ($pagina < $paginas): ?>
                <a href="<?= htmlspecialchars($montarUrl([], $pagina + 1)) ?>" class="px-3 py-1.5 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200">Próxima</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php
ob_start();
?>
<form method="get" action="<?= htmlspecialchars($baseUrl) ?>/blocos/<?= $blocoId ?>" class="flex flex-col flex-1 overflow-hidden">
    <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-4">
        <div>
            <label for="filtro_turma_id" class="block text-sm font-medium text-gray-700 mb-1">Turma</label>
            <select id="filtro_turma_id" name="turma_id" class="<?= $selectClass ?>">
                <option value="">Todas</option>
                <?php foreach ($turmas as $turma): ?>
                <option value="<?= (int) $turma['id'] ?>" <?= $filtroTurma === (int) $turma['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $turma['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="filtro_materia_id" class="block text-sm font-medium text-gray-700 mb-1">Matéria</label>
            <select id="filtro_materia_id" name="materia_id" class="<?= $selectClass ?>">
                <option value="">Todas</option>
                <?php foreach ($materiasFiltro as $materia): ?>
                <option value="<?= (int) $materia['id'] ?>" <?= $filtroMateria === (int) $materia['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $materia['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="filtro_professor_id" class="block text-sm font-medium text-gray-700 mb-1">Professor</label>
            <select id="filtro_professor_id" name="professor_id" class="<?= $selectClass ?>">
                <option value="">Todos</option>
                <?php foreach ($professoresFiltro as $professor): ?>
                <option value="<?= (int) $professor['id'] ?>" <?= $filtroProfessor === (int) $professor['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $professor['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="px-6 sm:px-8 py-4 border-t border-gray-200 flex gap-3">
        <a href="<?= htmlspecialchars($montarUrl(['turma_id' => 0, 'materia_id' => 0, 'professor_id' => 0])) ?>" class="flex-1 inline-flex items-center justify-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50">Limpar</a>
        <button type="submit" class="flex-1 inline-flex items-center justify-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90">Aplicar</button>
    </div>
</form>
<?php
$ui_offcanvas_body = ob_get_clean();
$ui_offcanvas_id = 'filtro';
$ui_offcanvas_titulo = 'Filtros';
$ui_offcanvas_max_w = 'max-w-md';
include $ui . '/offcanvas.php';

ob_start();
?>
<div class="flex flex-col flex-1 overflow-hidden">
    <div class="flex-1 overflow-y-auto px-6 sm:px-8 py-6 space-y-6">
        <form method="post" action="<?= htmlspecialchars($baseUrl) ?>/blocos/<?= $blocoId ?>/enviar" enctype="multipart/form-data" class="space-y-4">
            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
            <?= $ocultos ?>
            <p class="text-sm text-gray-600">JPG, PNG, WebP ou PDF do gabarito com todas as matérias. Cada página do PDF vira uma leitura. Até 15 por envio.</p>
            <input type="file" name="scans[]" accept="image/jpeg,image/png,image/webp,application/pdf" multiple
                   class="block w-full text-sm text-gray-700 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-gray-700">
            <button type="submit" class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90">Ler scans</button>
        </form>
        <form method="post" action="<?= htmlspecialchars($baseUrl) ?>/blocos/<?= $blocoId ?>/processar">
            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
            <?= $ocultos ?>
            <button type="submit" class="text-sm font-medium text-gray-700 underline">Continuar leituras que ficaram na fila</button>
        </form>
    </div>
</div>
<?php
$ui_offcanvas_body = ob_get_clean();
$ui_offcanvas_id = 'scans';
$ui_offcanvas_titulo = 'Scans';
$ui_offcanvas_max_w = 'max-w-md';
include $ui . '/offcanvas.php';
?>

<?php if (!empty($captura_qr['png'])): ?>
<div id="modalLeituraCelularBloco" class="hidden fixed inset-0 z-[80]" role="dialog" aria-modal="true" aria-labelledby="tituloLeituraCelularBloco">
    <div class="absolute inset-0 bg-gray-900/50" data-csp-click="fecharLeituraCelularBloco"></div>
    <div class="relative flex min-h-full items-center justify-center p-4 pointer-events-none">
        <div class="pointer-events-auto w-full max-w-md rounded-xl bg-white shadow-lg">
            <div class="flex items-start justify-between gap-3 border-b border-gray-200 px-5 py-4">
                <div>
                    <p id="tituloLeituraCelularBloco" class="text-sm font-semibold text-gray-900">Ler pelo celular</p>
                    <p class="text-sm text-gray-500 mt-0.5">O QR abre a câmera para fotografar o gabarito de todas as matérias. Vale 8 horas.</p>
                </div>
                <button type="button" class="text-gray-400 hover:text-gray-600" data-csp-click="fecharLeituraCelularBloco" aria-label="Fechar">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <div class="flex justify-center p-5">
                <img src="<?= htmlspecialchars((string) $captura_qr['png']) ?>" alt="QR Code para fotografar o gabarito do bloco" width="220" height="220">
            </div>
        </div>
    </div>
</div>
<script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
function abrirLeituraCelularBloco() {
    var modal = document.getElementById('modalLeituraCelularBloco');
    if (modal) modal.classList.remove('hidden');
}
function fecharLeituraCelularBloco() {
    var modal = document.getElementById('modalLeituraCelularBloco');
    if (modal) modal.classList.add('hidden');
}
document.addEventListener('keydown', function (evento) {
    if (evento.key === 'Escape') fecharLeituraCelularBloco();
});
</script>
<?php endif; ?>
