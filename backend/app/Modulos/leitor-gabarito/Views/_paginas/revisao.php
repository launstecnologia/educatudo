<?php
$leitura = $leitura ?? [];
$grupos = $grupos ?? [];
$alunos = $alunos ?? [];
$leituraId = (int) ($leitura['id'] ?? 0);
$provaId = (int) ($leitura['prova_id'] ?? 0);
$baseUrl = URL . ($base ?? '');
$letrasPossiveis = ['A', 'B', 'C', 'D', 'E'];
$nomesGrupo = [];
foreach ($grupos as $grupoNome) {
    $nome = trim((string) ($grupoNome['nome'] ?? ''));
    if ($nome !== '') {
        $nomesGrupo[] = $nome;
    }
}
$variasMaterias = count($grupos) > 1;
$nomeProva = trim((string) ($leitura['prova_titulo'] ?? ''));
if ($nomeProva === '') {
    $nomeProva = 'Prova';
}
$subtituloRevisao = $variasMaterias ? 'Gabarito com ' . implode(', ', $nomesGrupo) : $nomeProva;
$caminhoVoltar = (string) ($voltar ?? (($base ?? '') . '/provas/' . $provaId));
$ehAdmin = str_contains((string) ($base ?? ''), '/admin/');
$blocoId = 0;
if (preg_match('#/blocos/(\d+)#', $caminhoVoltar, $encontradoBloco) === 1) {
    $blocoId = (int) $encontradoBloco[1];
}
$trilhaRevisao = [];
if ($ehAdmin && $blocoId > 0) {
    $trilhaRevisao = \App\Modulos\EventosAvaliativos\Services\RetornoListaProva::trilhaParaBloco($blocoId, $nomeProva);
    $ultimo = array_key_last($trilhaRevisao);
    if ($ultimo !== null) {
        $trilhaRevisao[$ultimo]['url'] = '/admin/provas/blocos/' . $blocoId . '/gerenciar';
    }
    $trilhaRevisao[] = ['rotulo' => 'Ler gabaritos', 'url' => $caminhoVoltar];
    $trilhaRevisao[] = ['rotulo' => 'Revisar leitura'];
} elseif ($ehAdmin) {
    $trilhaRevisao = [
        ['rotulo' => 'Acadêmico', 'url' => '/admin/academico'],
        ['rotulo' => $nomeProva, 'url' => $caminhoVoltar],
        ['rotulo' => 'Revisar leitura'],
    ];
}
$page_header_title = 'Revisar leitura';
$page_header_subtitle = $subtituloRevisao;
$page_header_icon = 'fa-solid fa-barcode';
$page_header_actions = '';
if ($trilhaRevisao !== []) {
    $trilhaItens = \App\Helpers\TrilhaAdmin::montar('', 'Revisar leitura', $trilhaRevisao);
} else {
    $trilhaItens = [
        ['rotulo' => 'Início', 'url' => URL . '/professor/dashboard'],
        ['rotulo' => $nomeProva, 'url' => URL . $caminhoVoltar],
        ['rotulo' => 'Revisar leitura'],
    ];
}
$btnVoltarRevisao = 'inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-gray-300 bg-white text-gray-700 text-sm font-medium hover:bg-gray-50';
?>
<div class="[&>div]:!mb-2">
<?php include dirname(__DIR__, 4) . '/Views/admin/_partials/page_header_list.php'; ?>
</div>
<hr class="border-0 border-t border-gray-200 my-0">
<div class="py-2.5 flex flex-wrap items-center justify-between gap-2">
    <a href="<?= htmlspecialchars(URL . $caminhoVoltar, ENT_QUOTES, 'UTF-8') ?>" class="<?= $btnVoltarRevisao ?>">
        <i class="fa-solid fa-arrow-left text-gray-500 text-xs" aria-hidden="true"></i>
        Voltar
    </a>
</div>
<hr class="border-0 border-t border-gray-200 mt-0 mb-6">
<div class="w-full space-y-6">
    <?php require __DIR__ . '/flash.php'; ?>

    <?php if (!empty($leitura['mensagem']) && ($leitura['status'] ?? '') !== 'confirmada'): ?>
    <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"><?= htmlspecialchars((string) $leitura['mensagem']) ?></div>
    <?php endif; ?>

    <style>
        @media (min-width: 1280px) {
            .grid.revisao-folha { grid-template-columns: minmax(0, 4fr) minmax(0, 5fr); }
        }
    </style>
    <div class="grid grid-cols-1 revisao-folha gap-6">
        <div class="bg-white rounded-xl shadow-lg p-4">
            <img src="<?= htmlspecialchars($baseUrl) ?>/leituras/<?= $leituraId ?>/imagem" alt="Scan da folha" class="w-full h-auto rounded-lg border border-gray-200">
            <form method="post" action="<?= htmlspecialchars($baseUrl) ?>/leituras/<?= $leituraId ?>/reler" class="mt-4">
                <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
                <button type="submit" class="px-4 py-2 rounded-lg border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50">Ler de novo</button>
            </form>
        </div>

        <form method="post" action="<?= htmlspecialchars($baseUrl) ?>/leituras/<?= $leituraId ?>/confirmar" class="bg-white rounded-xl shadow-lg min-w-0 p-3 sm:p-5 space-y-4">
            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
            <div>
                <label for="aluno_id" class="block text-sm font-medium text-gray-700 mb-1">Aluno</label>
                <select id="aluno_id" name="aluno_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                    <option value="">Selecione</option>
                    <?php foreach ($alunos as $aluno): ?>
                    <option value="<?= (int) $aluno['id'] ?>" <?= (int) ($leitura['aluno_id'] ?? 0) === (int) $aluno['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string) $aluno['nome']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($grupos === []): ?>
            <p class="text-sm text-gray-600">Ainda não há marcações nesta imagem.</p>
            <?php else: ?>
            <p class="text-sm text-gray-600">Confira as marcações do aluno antes de lançar a nota.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <?php foreach ($grupos as $indiceGrupo => $grupo): ?>
                <div class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3">
                    <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars((string) $grupo['nome']) ?></p>
                    <p class="text-sm text-gray-600 mt-1" data-resumo="<?= (int) $indiceGrupo ?>">
                        <?= (int) $grupo['acertos'] ?> de <?= (int) $grupo['total'] ?> acertos · nota <?= htmlspecialchars(number_format((float) $grupo['nota'], 2, ',', '.')) ?>
                    </p>
                </div>
                <?php endforeach; ?>
            </div>
            <style>
                .conferencia { container-type: inline-size; }
                .conferencia th, .conferencia td { padding: 10px 8px; vertical-align: middle; }
                .conferencia th:first-child { width: 15%; }
                .conferencia th:nth-child(3) { width: 17%; }
                .conferencia th:last-child { width: 32%; }
                .conferencia th, .conferencia [data-linha] td { text-align: center; }
                .conferencia select { width: 126px; max-width: 100%; padding-right: 32px; }
                .marcacoes { display: grid; grid-template-columns: repeat(var(--opcoes), 1fr); margin: auto; max-width: calc(var(--opcoes) * 44px); }
                .marcacoes figure { grid-column: 1 / -1; overflow: hidden; margin: 0 0 4px; border-radius: 5px; }
                .marcacoes img { display: block; width: 100%; height: auto; }
                .marcacoes span { font-size: 12px; line-height: 16px; font-variant-numeric: tabular-nums; }
                .marcacoes b { display: block; font-weight: 600; }
                @container (max-width: 580px) {
                    .conferencia th, .conferencia td { padding: 9px 4px; }
                    .conferencia th { font-size: 11px; }
                    .conferencia .resposta { flex-direction: column; gap: 3px; }
                }
                @container (max-width: 465px) {
                    .conferencia thead { display: none; }
                    .conferencia table, .conferencia tbody, .conferencia tr, .conferencia td { display: block; }
                    .conferencia tr[data-linha] { display: grid; grid-template-columns: 1fr 1fr; align-items: center; }
                    .conferencia [data-linha] td:first-child::before { content: "Questão "; }
                    .conferencia [data-linha] td:nth-child(2) { grid-area: 2 / 1 / 3 / 3; }
                    .conferencia [data-linha] td:nth-child(3)::before { content: "Gabarito "; }
                    .conferencia [data-linha] td:last-child { grid-column: 1 / -1; }
                    .conferencia .resposta { flex-direction: row; gap: 8px; }
                }
            </style>
            <div class="conferencia border border-gray-200 rounded-lg overflow-hidden">
                <table class="w-full table-fixed divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Questão</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Leitura</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Gabarito</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Resposta</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($grupos as $indiceGrupo => $grupo): ?>
                        <tr class="bg-gray-50">
                            <td colspan="4" class="px-4 py-2 text-sm font-semibold text-gray-900"><?= htmlspecialchars((string) $grupo['nome']) ?></td>
                        </tr>
                        <?php foreach ($grupo['questoes'] as $questao): ?>
                        <?php
                            $situacao = (string) ($questao['situacao'] ?? '');
                            $destaque = in_array($situacao, ['dupla', 'duvida'], true) ? 'bg-amber-50' : '';
                            $opcoes = $questao['opcoes'] ?? [];
                            $letraAtual = strtoupper((string) ($questao['letra'] ?? ''));
                            $gabarito = strtoupper((string) ($questao['gabarito'] ?? ''));
                            $acertou = $gabarito !== '' && $letraAtual === $gabarito;
                        ?>
                        <tr class="<?= $destaque ?>"
                            data-linha="1"
                            data-situacao="<?= htmlspecialchars($situacao) ?>"
                            data-invalidada="<?= empty($questao['invalidada']) ? '0' : '1' ?>"
                            data-total="<?= (int) $grupo['total'] ?>"
                            data-grupo="<?= (int) $indiceGrupo ?>"
                            data-valor="<?= htmlspecialchars((string) ($questao['valor'] ?? 0)) ?>"
                            data-gabarito="<?= htmlspecialchars($gabarito) ?>">
                            <td class="px-4 py-2 text-sm text-gray-900"><?= (int) ($questao['numero'] ?? 0) ?></td>
                            <td class="px-4 py-2 text-sm text-gray-600">
                                <div class="marcacoes" style="--opcoes: <?= max(1, count($opcoes)) ?>">
                                    <?php if (!empty($questao['recorte'])): ?>
                                        <figure>
                                            <img src="data:image/png;base64,<?= htmlspecialchars($questao['recorte']) ?>"
                                                 alt="Marcação original da questão <?= (int) $questao['numero'] ?>">
                                        </figure>
                                    <?php endif; ?>
                                    <?php foreach ($opcoes as $opcao): ?>
                                        <span><b><?= htmlspecialchars($opcao['letra']) ?></b><?= (int) round($opcao['preenchimento'] * 100) ?>%</span>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                            <td class="px-4 py-2 text-sm font-semibold text-gray-900"><?= $gabarito === '' ? '—' : htmlspecialchars($gabarito) ?></td>
                            <td class="px-4 py-2">
                                <div class="resposta flex items-center justify-center gap-2">
                                    <select name="letra[<?= (int) $questao['questao_id'] ?>]" class="px-3 py-1.5 border border-gray-300 rounded-lg bg-white text-sm">
                                        <option value="" <?= $letraAtual === '' ? 'selected' : '' ?>>Em branco</option>
                                        <?php foreach ($opcoes as $opcao): ?>
                                        <option value="<?= htmlspecialchars((string) $opcao['letra']) ?>" <?= $letraAtual === (string) $opcao['letra'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars((string) $opcao['letra']) ?>
                                        </option>
                                        <?php endforeach; ?>
                                        <?php if ($opcoes === []): ?>
                                        <?php foreach ($letrasPossiveis as $letra): ?>
                                        <option value="<?= $letra ?>" <?= $letraAtual === $letra ? 'selected' : '' ?>><?= $letra ?></option>
                                        <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                    <span data-acerto class="text-xs font-medium <?= $gabarito === '' ? 'text-gray-400' : ($letraAtual === '' ? 'text-gray-500' : ($acertou ? 'text-green-700' : 'text-red-700')) ?>">
                                        <?php
                                        if (!empty($questao['invalidada'])) {
                                            echo 'anulada';
                                        } elseif ($gabarito === '') {
                                            echo '';
                                        } elseif ($letraAtual === '') {
                                            echo $situacao === 'dupla' ? 'dupla' : 'em branco';
                                        } elseif ($acertou) {
                                            echo 'certa';
                                        } else {
                                            echo 'errada';
                                        }
                                        ?>
                                    </span>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-medium" <?= $grupos === [] ? 'disabled' : '' ?>>
                    <?= $variasMaterias ? 'Lançar notas' : 'Lançar nota' ?>
                </button>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    var form = document.querySelector('form[action$="/confirmar"]');
    if (!form) {
        return;
    }
    function formato(valor) {
        return valor.toFixed(2).replace('.', ',');
    }
    function atualizar() {
        var grupos = {};
        form.querySelectorAll('[data-linha]').forEach(function (linha) {
            var indice = linha.getAttribute('data-grupo');
            if (!grupos[indice]) {
                grupos[indice] = { acertos: 0, total: 0, nota: 0 };
            }
            var gabarito = (linha.getAttribute('data-gabarito') || '').toUpperCase();
            var select = linha.querySelector('select');
            var letra = select ? (select.value || '').toUpperCase() : '';
            var acertou = gabarito !== '' && letra === gabarito;
            grupos[indice].total = Number(linha.dataset.total);
            if (linha.dataset.invalidada === '1') {
                linha.querySelector('[data-acerto]').textContent = 'anulada';
                return;
            }
            if (acertou) {
                grupos[indice].acertos += 1;
                grupos[indice].nota += parseFloat(linha.getAttribute('data-valor') || '0') || 0;
            }
            var selo = linha.querySelector('[data-acerto]');
            if (!selo) {
                return;
            }
            selo.className = 'text-xs font-medium';
            if (gabarito === '') {
                selo.textContent = '';
                return;
            }
            if (letra === '') {
                selo.textContent = linha.dataset.situacao === 'dupla' ? 'dupla' : 'em branco';
                selo.className += ' text-gray-500';
                return;
            }
            selo.textContent = acertou ? 'certa' : 'errada';
            selo.className += acertou ? ' text-green-700' : ' text-red-700';
        });
        Object.keys(grupos).forEach(function (indice) {
            var alvo = form.querySelector('[data-resumo="' + indice + '"]');
            if (!alvo) {
                return;
            }
            var item = grupos[indice];
            alvo.textContent = item.acertos + ' de ' + item.total + ' acertos · nota ' + formato(item.nota);
        });
    }
    form.addEventListener('change', atualizar);
})();
</script>
