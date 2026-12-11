<?php

use App\Modulos\Diario\Models\ClassDiary;
$execucaoAtual = (string) ($aula['execucao'] ?? 'conforme_planejado');
$statusAtual = (string) ($aula['status'] ?? 'rascunho');
$situacoes = ['presente' => 'Presente', 'falta' => 'Falta', 'falta_justificada' => 'Justificada', 'atraso' => 'Atraso', 'saida_antecipada' => 'Saída antecipada'];
$origem = (string) ($origem ?? '');
$planos = is_array($planos ?? null) ? $planos : [];
$eventos = is_array($eventos ?? null) ? $eventos : [];
$tipoAtual = \App\Modulos\Diario\Models\ClassDiary::tipoAulaValido((string) ($aula['tipo_aula'] ?? 'regular'));
$planoAtual = (int) ($aula['plano_aula_id'] ?? 0);
$eventoAtual = (int) ($aula['evento_bloco_id'] ?? 0);
$voltarUrl = $origem === 'diario'
    ? URL . '/professor/diarios/abrir?turma_id=' . (int) $aula['turma_id'] . '&materia_id=' . (int) $aula['materia_id'] . '&aba=aulas'
    : URL . '/professor/diario?data=' . urlencode($aula['data_aula']);
$voltarLabel = $origem === 'diario' ? '← Voltar ao diário' : '← Voltar à agenda do dia';
$moduloOcorrencias = !class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('ocorrencias');
?>
<link rel="stylesheet" href="https://cdn.quilljs.com/1.3.7/quill.snow.css">
<style>
    .diario-select {
        -webkit-appearance: none; appearance: none; display: block; min-height: 46px;
        padding: 0 44px 0 14px; border: 1px solid #cbd5e1; border-radius: 10px;
        background-color: #fff;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20' viewBox='0 0 20 20' fill='none'%3E%3Cpath d='m6 8 4 4 4-4' stroke='%23475569' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 13px center; background-size: 20px 20px;
        color: #172033; font-family: inherit; font-size: 16px; font-weight: 500; line-height: 1.25;
        cursor: pointer; box-shadow: 0 1px 2px rgba(15,23,42,.04);
        transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease;
    }
    .diario-select:hover { border-color: #94a3b8; background-color: #f8fafc; }
    .diario-select:focus { outline: none; border-color: #7c3aed; box-shadow: 0 0 0 3px rgba(124,58,237,.16); }
    .diario-select--situacao { width: 180px; max-width: 100%; }
    .diario-select--execucao { width: 100%; min-height: 48px; }
    @media (max-width: 640px) { .diario-select--situacao { width: 160px; } }

    .ql-container.ql-snow { border-color: #d1d5db; border-radius: 0 0 8px 8px; font-size: 15px; min-height: 140px; }
    .ql-toolbar.ql-snow { border-color: #d1d5db; border-radius: 8px 8px 0 0; background: #f9fafb; }
    .ql-editor { min-height: 120px; }
    .ql-editor.ql-blank::before { color: #9ca3af; font-style: normal; }
</style>

<div class="max-w-7xl mx-auto space-y-6">
    <?php
    $flashDiario = $_SESSION['flash_message'] ?? null;
    $flashDiarioTipo = $_SESSION['flash_type'] ?? 'info';
    if ($flashDiario) {
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
    }
    ?>
    <?php if ($flashDiario): ?>
        <div class="rounded-lg px-4 py-3 text-sm <?= $flashDiarioTipo === 'error' ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-green-50 text-green-800 border border-green-200' ?>">
            <?= htmlspecialchars((string) $flashDiario) ?>
        </div>
    <?php endif; ?>
    <div id="chamada-aviso" class="hidden rounded-lg border px-4 py-3 text-sm"></div>
    <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4">
        <div>
            <a href="<?= htmlspecialchars($voltarUrl) ?>" class="text-purple-700 hover:underline text-sm"><?= htmlspecialchars($voltarLabel) ?></a>
            <h1 class="text-3xl font-bold text-gray-900 mt-2"><?= htmlspecialchars($aula['materia_nome']) ?> — <?= htmlspecialchars($aula['turma_nome']) ?></h1>
            <p class="text-gray-600 mt-1"><?= date('d/m/Y', strtotime($aula['data_aula'])) ?> · <?= substr($aula['horario_de'], 0, 5) ?>–<?= substr($aula['horario_ate'], 0, 5) ?></p>
        </div>
        <span class="px-3 py-1.5 rounded-full text-sm font-semibold <?= $statusAtual === 'finalizada' ? 'bg-green-100 text-green-800' : ($statusAtual === 'cancelada' ? 'bg-red-100 text-red-800' : ($statusAtual === 'pendente' ? 'bg-gray-100 text-gray-700' : 'bg-amber-100 text-amber-800')) ?>">
            <?= htmlspecialchars(['pendente'=>'Pendente','rascunho'=>'Rascunho','finalizada'=>'Finalizada','cancelada'=>'Não realizada'][$statusAtual] ?? $statusAtual) ?>
        </span>
    </div>

<?php $prazoAno = (int) substr((string) ($aula['data_aula'] ?? ''), 0, 4); $prazoPeriodo = 0; $prazoData = (string) ($aula['data_aula'] ?? ''); include __DIR__ . '/../../../fechamento/Views/_partials/prazo_lancamento.php'; ?>
    <form method="post" action="<?= URL ?>/professor/diario/salvar" id="formChamada" class="space-y-6">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <input type="hidden" name="aula_id" value="<?= (int) $aula['id'] ?>">
        <input type="hidden" name="grade_id" value="<?= (int) ($aula['grade_horaria_id'] ?? 0) ?>">
        <input type="hidden" name="data_aula" value="<?= htmlspecialchars((string) ($aula['data_aula'] ?? '')) ?>">
        <?php if ($origem === 'diario'): ?>
            <input type="hidden" name="origem" value="diario">
        <?php endif; ?>

        <section class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-4">
            <h2 class="text-lg font-bold text-gray-900">Plano de aula</h2>
            <p class="text-sm text-gray-500">O plano continua no módulo de Planos de Aula. Aqui você só relaciona o que já existe.</p>
            <div>
                <label for="plano_aula_id" class="block text-sm font-semibold text-gray-700 mb-2">Plano relacionado</label>
                <select name="plano_aula_id" id="plano_aula_id" class="diario-select diario-select--execucao">
                    <option value="0">Nenhum plano vinculado</option>
                    <?php foreach ($planos as $plano): ?>
                        <option value="<?= (int) $plano['id'] ?>" <?= $planoAtual === (int) $plano['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $plano['titulo']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($planoAtual > 0 && !empty($aula['plano_titulo'])): ?>
                <div class="text-gray-700 whitespace-pre-line"><?= htmlspecialchars(trim(strip_tags((string) ($aula['plano_conteudo'] ?? '')))) ?: '' ?></div>
                <a href="<?= URL ?>/professor/planos-aula/visualizar/<?= $planoAtual ?>" class="inline-block text-sm text-purple-700 hover:underline" target="_blank" rel="noopener">Ver plano completo ↗</a>
            <?php elseif ($planos === []): ?>
                <p class="text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-3">Nenhum plano cadastrado para esta turma e componente. A chamada ainda pode ser realizada normalmente.</p>
            <?php endif; ?>
        </section>

        <section class="bg-white border border-gray-200 rounded-xl overflow-hidden shadow-sm">
            <div class="p-5 border-b flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-gray-900">Lista de chamada</h2>
                    <p class="text-sm text-gray-500">Todos começam como presentes; marque somente as exceções.</p>
                </div>
                <button type="button" data-csp-click="marcarTodosPresentes" class="px-3 py-2 text-sm border border-green-300 text-green-800 rounded-lg hover:bg-green-50">Marcar todos presentes</button>
            </div>
            <?php if (empty($alunos)): ?>
                <p class="p-6 text-gray-500">Nenhum aluno com matrícula ativa nesta turma neste ano letivo. Se a lista deveria ter gente, confira se a matrícula foi feita no ano da turma.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs uppercase text-gray-500 w-12">Nº</th>
                                <th class="px-4 py-3 text-left text-xs uppercase text-gray-500">Aluno</th>
                                <th class="px-4 py-3 text-left text-xs uppercase text-gray-500">Situação</th>
                                <th class="px-4 py-3 text-left text-xs uppercase text-gray-500 w-40">Observação</th>
                                <?php if ($moduloOcorrencias): ?>
                                <th class="px-4 py-3 text-left text-xs uppercase text-gray-500">Ocorrência</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                        <?php foreach ($alunos as $aluno):
                            $aid  = (int) $aluno['id'];
                            $freq = $frequencias[$aid] ?? [];
                            $sit  = $freq['situacao'] ?? 'presente';
                            $obs  = (string) ($freq['observacao'] ?? '');
                            // Item 7: quem saiu aparece em cinza com a sigla e a data; depois da saída, travado.
                            $travado = !empty($aluno['bloqueado']);
                            $nomeTela = !empty($aluno['saiu']) ? \App\Dominio\Pessoas\Services\SituacaoNaTurma::nomeComSigla((string) $aluno['nome'], (string) ($aluno['rotulo_saida'] ?? '')) : (string) $aluno['nome'];
                        ?>
                            <tr class="<?= !empty($aluno['saiu']) ? 'bg-gray-50 text-gray-400' : '' ?>"<?= $travado ? ' title="Saiu da turma antes desta aula: a linha está travada."' : '' ?>>
                                <td class="px-4 py-3 text-gray-500"><?= isset($aluno['numero_chamada']) ? (int) $aluno['numero_chamada'] : '—' ?></td>
                                <td class="px-4 py-3 font-medium <?= !empty($aluno['saiu']) ? 'text-gray-400' : 'text-gray-900' ?>"><?= htmlspecialchars($nomeTela) ?></td>
                                <td class="px-4 py-3">
                                    <select name="frequencias[<?= $aid ?>][situacao]"<?= $travado ? ' disabled' : '' ?> class="diario-select diario-select--situacao situacao-aluno" aria-label="Situação de <?= htmlspecialchars($aluno['nome']) ?>">
                                        <?php foreach ($situacoes as $value => $label): ?>
                                        <option value="<?= $value ?>" <?= $sit === $value ? 'selected' : '' ?>><?= $label ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td class="px-4 py-3">
                                    <textarea name="frequencias[<?= $aid ?>][observacao]" id="obsHidden_<?= $aid ?>" class="hidden"<?= $travado ? ' disabled' : '' ?>><?= htmlspecialchars($obs) ?></textarea>
                                    <button type="button"
                                        data-csp-click="abrirObs" data-csp-arg="<?= $aid ?>, <?= json_encode(htmlspecialchars($aluno['nome'])) ?>, <?= json_encode($obs) ?>"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-sm font-medium transition-colors <?= $obs !== '' ? 'border-purple-300 text-purple-700 bg-purple-50 hover:bg-purple-100' : 'border-gray-300 text-gray-500 bg-white hover:bg-gray-50' ?>">
                                        <i class="fa-solid <?= $obs !== '' ? 'fa-pen-to-square' : 'fa-plus' ?> text-xs"></i>
                                        <?= $obs !== '' ? 'Ver obs.' : 'Anotar' ?>
                                    </button>
                                </td>
                                <?php if ($moduloOcorrencias): ?>
                                <td class="px-4 py-3">
                                    <a href="<?= URL ?>/professor/ocorrencias/nova?aula_id=<?= (int) $aula['id'] ?>&aluno_id=<?= $aid ?><?= $origem === 'diario' ? '&origem=diario' : '' ?>"
                                       class="text-xs font-semibold text-purple-700 hover:underline">Registrar</a>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm space-y-4">
            <h2 class="text-lg font-bold text-gray-900">Execução da aula</h2>
            <div>
                <label for="tipo_aula" class="block text-sm font-semibold text-gray-700 mb-2">Tipo da aula</label>
                <select name="tipo_aula" id="tipo_aula" class="diario-select diario-select--execucao">
                    <?php foreach (\App\Modulos\Diario\Models\ClassDiary::TIPOS_AULA as $valor => $label): ?>
                        <option value="<?= htmlspecialchars($valor) ?>" <?= $tipoAtual === $valor ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="evento_bloco_id" class="block text-sm font-semibold text-gray-700 mb-2">Evento de prova/nota relacionado</label>
                <select name="evento_bloco_id" id="evento_bloco_id" class="diario-select diario-select--execucao">
                    <option value="0">Nenhum (a nota continua no evento)</option>
                    <?php foreach ($eventos as $evento): ?>
                        <option value="<?= (int) $evento['id'] ?>" <?= $eventoAtual === (int) $evento['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $evento['titulo']) ?>
                            · <?= date('d/m/Y', strtotime((string) $evento['data_prova'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="text-xs text-gray-500 mt-1">Só registra que esta aula foi a aplicação. Lançar nota permanece no evento.</p>
            </div>
            <div>
                <label for="execucao" class="block text-sm font-semibold text-gray-700 mb-2">O que aconteceu?</label>
                <select name="execucao" id="execucao" class="diario-select diario-select--execucao">
                    <option value="conforme_planejado" <?= $execucaoAtual === 'conforme_planejado' ? 'selected' : '' ?>>Ministrado conforme planejado</option>
                    <option value="parcial" <?= $execucaoAtual === 'parcial' ? 'selected' : '' ?>>Ministrado parcialmente</option>
                    <option value="alterado" <?= $execucaoAtual === 'alterado' ? 'selected' : '' ?>>Conteúdo alterado</option>
                    <option value="nao_realizada" <?= $execucaoAtual === 'nao_realizada' ? 'selected' : '' ?>>Aula não realizada</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">Conteúdo realizado</label>
                <div id="editorConteudo" style="min-height:120px"><?= rich_text_render($aula['conteudo_realizado'] ?? '') ?></div>
                <textarea name="conteudo_realizado" id="hiddenConteudo" class="hidden"><?= htmlspecialchars($aula['conteudo_realizado'] ?? '') ?></textarea>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">Observações da aula</label>
                <div id="editorObservacoes" style="min-height:100px"><?= $aula['observacoes'] ?? '' ?></div>
                <textarea name="observacoes" id="hiddenObservacoes" class="hidden"><?= htmlspecialchars($aula['observacoes'] ?? '') ?></textarea>
            </div>
        </section>

        <div class="flex flex-col-reverse sm:flex-row justify-end gap-3 pb-8">
            <button type="submit" name="acao" value="rascunho" class="px-5 py-2.5 border border-gray-300 rounded-lg font-semibold text-gray-700 hover:bg-gray-50">Salvar rascunho</button>
            <button type="submit" name="acao" value="finalizar" data-csp-confirm="Finalizar esta chamada? Os dados continuarão registrados no histórico." class="px-5 py-2.5 bg-purple-600 text-white rounded-lg font-semibold hover:bg-purple-700">Finalizar chamada</button>
        </div>
    </form>
</div>

<!-- Modal: Observação do aluno -->
<div id="modalObs" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 hidden">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl mx-4 flex flex-col max-h-[90vh]">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Observação do aluno</p>
                <h3 class="text-lg font-bold text-gray-900" id="modalObsNome"></h3>
            </div>
            <button data-csp-click="fecharObs" class="text-gray-400 hover:text-gray-600"><i class="fa-solid fa-xmark text-xl"></i></button>
        </div>
        <div class="flex-1 overflow-y-auto px-6 py-4">
            <div id="editorObsAluno" style="min-height:220px"></div>
        </div>
        <div class="flex gap-3 px-6 py-4 border-t border-gray-100">
            <button type="button" data-csp-click="fecharObs" class="flex-1 px-4 py-2.5 border border-gray-300 rounded-lg text-sm text-gray-700 hover:bg-gray-50">Cancelar</button>
            <button type="button" data-csp-click="salvarObs" class="flex-1 px-4 py-2.5 bg-purple-600 text-white rounded-lg text-sm font-semibold hover:bg-purple-700"><i class="fa-solid fa-check mr-2"></i>Confirmar</button>
        </div>
    </div>
</div>

<script src="https://cdn.quilljs.com/1.3.7/quill.min.js"></script>
<script <?= $csp_nonce_attr ?? \App\Core\CspPolitica::attrNonce() ?>>
var toolbarSimples  = [['bold','italic','underline'],['blockquote'],[{'list':'ordered'},{'list':'bullet'}],['clean']];
var toolbarCompleto = [['bold','italic','underline','strike'],['blockquote'],
    [{'list':'ordered'},{'list':'bullet'}],[{'color':[]},{'background':[]}],['clean']];

var quillConteudo = new Quill('#editorConteudo', {
    theme: 'snow', modules: { toolbar: toolbarSimples },
    placeholder: 'Preencha somente se houve alteração ou execução parcial.'
});
var quillObservacoes = new Quill('#editorObservacoes', {
    theme: 'snow', modules: { toolbar: toolbarSimples },
    placeholder: 'Observações gerais sobre a aula...'
});

function mostrarAvisoChamada(texto, tipo) {
    var aviso = document.getElementById('chamada-aviso');
    if (!aviso) return;
    aviso.textContent = texto || '';
    aviso.className = 'rounded-lg border px-4 py-3 text-sm';
    aviso.classList.add(
        tipo === 'success' ? 'bg-green-50' : 'bg-red-50',
        tipo === 'success' ? 'border-green-200' : 'border-red-200',
        tipo === 'success' ? 'text-green-800' : 'text-red-800'
    );
    aviso.classList.toggle('hidden', !texto);
}

document.getElementById('formChamada').addEventListener('submit', function (e) {
    e.preventDefault();
    mostrarAvisoChamada('', 'error');
    document.getElementById('hiddenConteudo').value    = quillConteudo.root.innerHTML;
    document.getElementById('hiddenObservacoes').value = quillObservacoes.root.innerHTML;
    sincronizarTodasObs();
    var form = this;
    var dados = new FormData(form);
    var frequencias = {};
    dados.forEach(function (valor, chave) {
        var m = chave.match(/^frequencias\[(\d+)\]\[([a-z_]+)\]$/);
        if (!m) return;
        if (!frequencias[m[1]]) frequencias[m[1]] = {};
        frequencias[m[1]][m[2]] = valor;
    });
    var botao = e.submitter;
    if (botao) botao.disabled = true;
    fetch(form.action, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': dados.get('csrf_token') || '' },
        body: JSON.stringify({
            csrf_token: dados.get('csrf_token') || '',
            aula_id: dados.get('aula_id') || '0',
            grade_id: dados.get('grade_id') || '0',
            data_aula: dados.get('data_aula') || '',
            origem: dados.get('origem') || '',
            acao: botao ? botao.value : 'rascunho',
            execucao: dados.get('execucao') || '',
            tipo_aula: dados.get('tipo_aula') || '',
            plano_aula_id: dados.get('plano_aula_id') || '0',
            evento_bloco_id: dados.get('evento_bloco_id') || '0',
            conteudo_realizado: dados.get('conteudo_realizado') || '',
            observacoes: dados.get('observacoes') || '',
            frequencias: frequencias
        })
    }).then(function (resposta) { return resposta.json(); }).then(function (data) {
        if (data.success && data.redirect) { window.location.href = data.redirect; return; }
        mostrarAvisoChamada(data.error || 'Não foi possível salvar a chamada.', 'error');
        if (botao) botao.disabled = false;
    }).catch(function () {
        mostrarAvisoChamada('Erro de conexão. A chamada não foi salva.', 'error');
        if (botao) botao.disabled = false;
    });
});

var quillObs   = null;
var obsAlunoId = null;

function abrirObs(aid, nome, conteudo) {
    obsAlunoId = aid;
    document.getElementById('modalObsNome').textContent = nome;
    document.getElementById('modalObs').classList.remove('hidden');
    if (!quillObs) {
        quillObs = new Quill('#editorObsAluno', {
            theme: 'snow', modules: { toolbar: toolbarCompleto },
            placeholder: 'Anote observações específicas deste aluno nesta aula...'
        });
    }
    if (conteudo && conteudo.trim() !== '') {
        quillObs.root.innerHTML = conteudo;
    } else {
        quillObs.setContents([]);
    }
}

function salvarObs() {
    if (!quillObs || obsAlunoId === null) return;
    var html = quillObs.root.innerHTML;
    if (html === '<p><br></p>') html = '';
    document.getElementById('obsHidden_' + obsAlunoId).value = html;
    var btn = document.querySelector('[onclick*="abrirObs(' + obsAlunoId + ',"]');
    if (btn) {
        if (html !== '') {
            btn.className = btn.className.replace('border-gray-300 text-gray-500 bg-white hover:bg-gray-50', 'border-purple-300 text-purple-700 bg-purple-50 hover:bg-purple-100');
            btn.innerHTML = '<i class="fa-solid fa-pen-to-square text-xs"></i> Ver obs.';
        } else {
            btn.className = btn.className.replace('border-purple-300 text-purple-700 bg-purple-50 hover:bg-purple-100', 'border-gray-300 text-gray-500 bg-white hover:bg-gray-50');
            btn.innerHTML = '<i class="fa-solid fa-plus text-xs"></i> Anotar';
        }
    }
    fecharObs();
}

function fecharObs() {
    document.getElementById('modalObs').classList.add('hidden');
}

function sincronizarTodasObs() {
    if (quillObs && obsAlunoId !== null) {
        var html = quillObs.root.innerHTML;
        if (html === '<p><br></p>') html = '';
        document.getElementById('obsHidden_' + obsAlunoId).value = html;
    }
}

function marcarTodosPresentes() {
    document.querySelectorAll('.situacao-aluno').forEach(function(el){ el.value = 'presente'; });
}

document.addEventListener('keydown', function(e) { if (e.key === 'Escape') fecharObs(); });
document.getElementById('modalObs').addEventListener('click', function(e) { if (e.target === this) fecharObs(); });
</script>
