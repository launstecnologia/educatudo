<?php

use App\Modulos\ConselhoClasse\Models\ConselhoSessao;
use App\Modulos\ConselhoClasse\Services\ConselhoService;

$sessao = is_array($sessao ?? null) ? $sessao : [];
$ficha = is_array($ficha ?? null) ? $ficha : [];
$aluno = is_array($ficha['aluno'] ?? null) ? $ficha['aluno'] : [];
$linha = is_array($ficha['linha'] ?? null) ? $ficha['linha'] : [];
$prelim = is_array($linha['resultado_preliminar'] ?? null) ? $linha['resultado_preliminar'] : [];
$csrf_token = $csrf_token ?? '';
$podeRegistrar = !empty($pode_registrar);
$sid = (int) ($sessao['id'] ?? 0);
$alunoId = (int) ($aluno['id'] ?? 0);
$ocorrencias = is_array($ficha['ocorrencias'] ?? null) ? $ficha['ocorrencias'] : [];
$deliberacoes = is_array($ficha['deliberacoes'] ?? null) ? $ficha['deliberacoes'] : [];
$encaminhamentos = is_array($ficha['encaminhamentos'] ?? null) ? $ficha['encaminhamentos'] : [];
$observacoes = is_array($ficha['observacoes'] ?? null) ? $ficha['observacoes'] : [];
$componentesAluno = is_array($linha['componentes'] ?? null) ? $linha['componentes'] : [];
$freq = $linha['frequencia'] ?? null;
$notaMinima = (float) ($ficha['nota_minima'] ?? 6);
$fotoUrl = trim((string) ($aluno['foto_display_url'] ?? ''));
$fotoIniciais = (string) ($aluno['foto_initials'] ?? '?');
$nomeAluno = (string) ($aluno['nome'] ?? 'Aluno');
$moduloOcorrencias = !class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('ocorrencias');
$urlBoletim = URL . '/admin/students/' . $alunoId . '?tab=vida-escolar&ve_aba=boletim';
$urlNotas = URL . '/admin/students/' . $alunoId . '?tab=vida-escolar&ve_aba=notas';
$urlProvas = URL . '/admin/students/' . $alunoId . '?tab=pedagogico';
$urlNovaOc = URL . '/admin/ocorrencias/nova?aluno_id=' . $alunoId;
?>
<div class="mb-8">
    <div class="flex justify-between items-start gap-4 flex-wrap">
        <div class="flex items-start gap-4 min-w-0">
            <?php if ($fotoUrl !== ''): ?>
            <button type="button"
                    class="conselho-foto-trigger shrink-0 w-16 h-16 rounded-full overflow-hidden border border-gray-200 bg-slate-100 focus:outline-none focus:ring-2 focus:ring-purple-500"
                    data-conselho-foto="<?= htmlspecialchars($fotoUrl) ?>"
                    data-conselho-nome="<?= htmlspecialchars($nomeAluno) ?>"
                    title="Ampliar foto"
                    aria-label="Ampliar foto de <?= htmlspecialchars($nomeAluno) ?>">
                <img src="<?= htmlspecialchars($fotoUrl) ?>" alt="" class="w-full h-full object-cover"
                     onerror="this.classList.add('hidden'); this.nextElementSibling?.classList.remove('hidden');">
                <span class="hidden w-full h-full flex items-center justify-center text-sm font-semibold text-slate-600"><?= htmlspecialchars($fotoIniciais) ?></span>
            </button>
            <?php else: ?>
            <div class="shrink-0 w-16 h-16 rounded-full bg-slate-100 border border-gray-200 flex items-center justify-center text-sm font-semibold text-slate-600" aria-hidden="true">
                <?= htmlspecialchars($fotoIniciais) ?>
            </div>
            <?php endif; ?>
            <div class="min-w-0">
                <h2 class="text-2xl font-bold text-gray-900 mb-2"><?= htmlspecialchars($nomeAluno) ?></h2>
                <p class="text-gray-600">
                    Ficha no Conselho · <?= htmlspecialchars((string) ($sessao['turma_nome'] ?? '')) ?>
                    · <?= htmlspecialchars(\App\Modulos\ConselhoClasse\Services\ConselhoService::rotuloPeriodo((int) ($sessao['ano_letivo'] ?? 0), (int) ($sessao['bimestre'] ?? 0))) ?> / <?= (int) ($sessao['ano_letivo'] ?? 0) ?>
                </p>
            </div>
        </div>
        <a href="<?= URL ?>/admin/conselhos/<?= $sid ?>" class="text-gray-600 hover:text-gray-900">← Voltar à matriz</a>
    </div>
</div>

<?php include __DIR__ . '/../../../../Views/admin/_partials/flash_message.php'; ?>

<div class="flex flex-wrap gap-2 mb-6">
    <a href="<?= htmlspecialchars($urlBoletim) ?>" target="_blank" rel="noopener" class="inline-flex items-center px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-xs font-medium text-gray-700 hover:bg-gray-50">Boletim</a>
    <a href="<?= htmlspecialchars($urlNotas) ?>" target="_blank" rel="noopener" class="inline-flex items-center px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-xs font-medium text-gray-700 hover:bg-gray-50">Notas</a>
    <a href="<?= htmlspecialchars($urlProvas) ?>" target="_blank" rel="noopener" class="inline-flex items-center px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-xs font-medium text-gray-700 hover:bg-gray-50">Provas</a>
    <?php if ($moduloOcorrencias): ?>
    <a href="<?= htmlspecialchars($urlNovaOc) ?>" target="_blank" rel="noopener" class="inline-flex items-center px-3 py-1.5 rounded-lg border border-gray-300 bg-white text-xs font-medium text-gray-700 hover:bg-gray-50">Nova ocorrência</a>
    <?php endif; ?>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5">
        <p class="text-xs font-medium text-gray-500 uppercase mb-2">Resultado preliminar</p>
        <?php
        $codigo = (string) ($prelim['codigo'] ?? '');
        $ui_badge_variant = $codigo === 'aprovado' ? 'ativo' : ($codigo === 'sem_notas' || $codigo === 'transferido' ? 'neutro' : 'pendente');
        $ui_badge_label = (string) ($prelim['label'] ?? '—');
        include __DIR__ . '/../../../../Views/admin/_partials/ui/badge.php';
        ?>
        <p class="text-sm text-gray-600 mt-2"><?= htmlspecialchars((string) ($prelim['detalhe'] ?? '')) ?></p>
        <p class="text-xs text-gray-400 mt-3">Calculado a partir do boletim gerado e da frequência do diário. O Conselho não recalcula a fórmula.</p>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5">
        <p class="text-xs font-medium text-gray-500 uppercase mb-2">Frequência</p>
        <p class="text-2xl font-semibold text-gray-900">
            <?= isset($freq['percentual']) && $freq['percentual'] !== null ? number_format((float) $freq['percentual'], 1, ',', '.') . '%' : '—' ?>
        </p>
        <p class="text-sm text-gray-500 mt-1"><?= (int) ($freq['faltas'] ?? 0) ?> falta(s) em <?= (int) ($freq['total_aulas'] ?? 0) ?> aula(s)</p>
    </div>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5">
        <p class="text-xs font-medium text-gray-500 uppercase mb-2">Homologado</p>
        <?php $homolog = $linha['resultado_homologado'] ?? null; $bimSessao = (int) ($sessao['bimestre'] ?? 0); ?>
        <p class="text-lg font-semibold text-gray-900"><?= $homolog ? htmlspecialchars(ConselhoService::rotuloDaDecisao((string) $homolog, $bimSessao)) : 'Ainda sem deliberação' ?></p>
    </div>
</div>

<div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-6">
    <div class="px-5 py-4 border-b border-gray-200">
        <h3 class="text-base font-semibold text-gray-900">Médias por componente</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Componente</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Média</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php if ($componentesAluno === []): ?>
                <tr><td colspan="2" class="px-6 py-8 text-center text-gray-500 text-sm">Sem boletim gerado neste período.</td></tr>
                <?php else: ?>
                <?php foreach ($componentesAluno as $comp):
                    $notaCartao = \App\Modulos\ConselhoClasse\Services\ConselhoService::notaDoCartao(is_array($comp) ? $comp : null, $notaMinima);
                    $textoNota = $notaCartao['texto'];
                    $abaixo = $notaCartao['abaixo'];
                ?>
                <tr>
                    <td class="px-6 py-3 text-sm text-gray-900"><?= htmlspecialchars((string) $comp['nome']) ?></td>
                    <td class="px-6 py-3 text-sm <?= $abaixo ? 'text-red-700 font-semibold' : 'text-gray-700' ?>">
                        <?= $textoNota ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="bg-white rounded-xl shadow-lg p-6">
        <h3 class="text-base font-semibold text-gray-900 mb-1">Deliberação</h3>
        <p class="text-sm text-gray-500 mb-4">Registra a decisão colegiada. A nota original do evento de prova permanece intacta.</p>
        <?php $decisoesAluno = is_array($linha['decisoes'] ?? null) ? $linha['decisoes'] : null; ?>
        <?php if ($podeRegistrar && $decisoesAluno === null): ?>
        <p class="text-sm text-gray-600"><?= htmlspecialchars(ConselhoService::ERRO_PERIODO) ?></p>
        <?php elseif ($podeRegistrar): ?>
        <form method="POST" action="<?= URL ?>/admin/conselhos/<?= $sid ?>/deliberar">
            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) $csrf_token) ?>">
            <input type="hidden" name="aluno_id" value="<?= $alunoId ?>">
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Decisão <span class="text-red-500">*</span></label>
                <select name="resultado_decisao" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                    <option value="">Selecione</option>
                    <?php foreach ($decisoesAluno['opcoes'] as $valor => $rotulo): ?>
                        <option value="<?= htmlspecialchars($valor) ?>"><?= htmlspecialchars($rotulo . (in_array($valor, $decisoesAluno['contraria_lei'], true) ? ' (contraria a LDB)' : '')) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($decisoesAluno['aviso'] !== ''): ?>
                <p class="mt-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-900"><?= htmlspecialchars($decisoesAluno['aviso']) ?> A escola liberou esta aprovação na Regra de Aprovação; a justificativa é obrigatória e fica registrada.</p>
                <?php elseif (!empty($decisoesAluno['abaixo_da_lei'])): ?>
                <p class="mt-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-700">Frequência geral abaixo de <?= htmlspecialchars(\App\Modulos\Fechamento\Services\CalculoResultadoService::minimoLegalTexto()) ?>: pela LDB (art. 24, VI), o conselho só mantém o resultado.</p>
                <?php endif; ?>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Justificativa <span class="text-red-500">*</span></label>
                <textarea name="justificativa" rows="3" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent"></textarea>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Texto para os documentos oficiais <span class="text-gray-400 font-normal">(opcional)</span></label>
                <textarea name="texto_documento" rows="2" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent"></textarea>
                <p class="text-xs text-gray-500 mt-1">A justificativa acima é registro interno do conselho. Só este texto sai na ficha individual.</p>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Registrar deliberação</button>
            </div>
        </form>
        <?php else: ?>
        <p class="text-sm text-gray-500">Coloque o Conselho em andamento (ou reabra) para deliberar.</p>
        <?php endif; ?>

        <div class="mt-6 border-t border-gray-100 pt-4 space-y-3">
            <?php if ($deliberacoes === []): ?>
                <p class="text-sm text-gray-400">Nenhuma deliberação ainda.</p>
            <?php else: ?>
                <?php foreach ($deliberacoes as $d): ?>
                <div class="text-sm border border-gray-100 rounded-lg p-3">
                    <div class="font-medium text-gray-900"><?= htmlspecialchars(ConselhoService::rotuloDaDecisao((string) $d['resultado_decisao'], $bimSessao)) ?></div>
                    <?php if (!empty($d['contraria_lei'])): ?><div class="mt-1 text-xs font-medium text-amber-800"><?= htmlspecialchars(\App\Modulos\Fechamento\Services\CalculoResultadoService::AVISO_LDB) ?></div><?php endif; ?>
                    <div class="text-xs text-gray-500 mt-1">Antes: <?= htmlspecialchars((string) $d['resultado_anterior']) ?> · <?= date('d/m/Y H:i', strtotime((string) $d['created_at'])) ?></div>
                    <p class="text-gray-700 mt-2 whitespace-pre-wrap"><?= htmlspecialchars((string) $d['justificativa']) ?></p>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-lg p-6">
        <h3 class="text-base font-semibold text-gray-900 mb-1">Encaminhamentos</h3>
        <p class="text-sm text-gray-500 mb-4">Pode gerar uma ocorrência pedagógica vinculada, sem alterar nota ou falta.</p>
        <?php if ($podeRegistrar): ?>
        <form method="POST" action="<?= URL ?>/admin/conselhos/<?= $sid ?>/encaminhar">
            <input type="hidden" name="_token" value="<?= htmlspecialchars((string) $csrf_token) ?>">
            <input type="hidden" name="aluno_id" value="<?= $alunoId ?>">
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Tipo <span class="text-red-500">*</span></label>
                <select name="tipo" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                    <option value="">Selecione</option>
                    <?php foreach (\App\Modulos\ConselhoClasse\Models\ConselhoSessao::ENCAMINHAMENTOS as $valor => $rotulo): ?>
                        <option value="<?= htmlspecialchars($valor) ?>"><?= htmlspecialchars($rotulo) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Detalhe <span class="text-red-500">*</span></label>
                <textarea name="detalhe" rows="3" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent"></textarea>
            </div>
            <?php if (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('ocorrencias')): ?>
            <label class="inline-flex items-center gap-2 text-sm text-gray-700 mb-4">
                <input type="checkbox" name="gerar_ocorrencia" value="1" class="rounded border-gray-300">
                Criar ocorrência pedagógica vinculada
            </label>
            <?php endif; ?>
            <div class="flex justify-end">
                <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Registrar encaminhamento</button>
            </div>
        </form>
        <?php endif; ?>

        <div class="mt-6 border-t border-gray-100 pt-4 space-y-3">
            <?php if ($encaminhamentos === []): ?>
                <p class="text-sm text-gray-400">Nenhum encaminhamento.</p>
            <?php else: ?>
                <?php foreach ($encaminhamentos as $e): ?>
                <div class="text-sm border border-gray-100 rounded-lg p-3">
                    <div class="font-medium text-gray-900"><?= htmlspecialchars(\App\Modulos\ConselhoClasse\Models\ConselhoSessao::ENCAMINHAMENTOS[$e['tipo']] ?? $e['tipo']) ?></div>
                    <p class="text-gray-700 mt-1 whitespace-pre-wrap"><?= htmlspecialchars((string) $e['detalhe']) ?></p>
                    <?php if (!empty($e['ocorrencia_id']) && (!class_exists('LayoutHelper') || \App\Core\LayoutHelper::isModuleEnabled('ocorrencias'))): ?>
                        <a href="<?= URL ?>/admin/ocorrencias/<?= (int) $e['ocorrencia_id'] ?>" class="text-xs text-purple-700 hover:underline mt-1 inline-block">Ver ocorrência</a>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <h3 class="text-base font-semibold text-gray-900 mb-3">Observações dos professores</h3>
        <?php if ($observacoes === []): ?>
            <p class="text-sm text-gray-400">Nenhuma observação neste Conselho.</p>
        <?php else: ?>
            <ul class="space-y-3">
                <?php foreach ($observacoes as $obs): ?>
                <li class="text-sm">
                    <div class="font-medium text-gray-900"><?= htmlspecialchars((string) ($obs['professor_nome'] ?? 'Professor')) ?></div>
                    <p class="text-gray-700 whitespace-pre-wrap"><?= htmlspecialchars((string) $obs['texto']) ?></p>
                </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <?php if ($moduloOcorrencias): ?>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h3 class="text-base font-semibold text-gray-900">Ocorrências do aluno</h3>
            <a href="<?= htmlspecialchars($urlNovaOc) ?>" target="_blank" rel="noopener" class="text-xs text-purple-700 hover:underline">Nova ocorrência</a>
        </div>
        <?php if ($ocorrencias === []): ?>
            <p class="text-sm text-gray-400">Nenhuma ocorrência cadastrada.</p>
        <?php else: ?>
            <ul class="space-y-2">
                <?php foreach (array_slice($ocorrencias, 0, 8) as $oc): ?>
                <li class="text-sm">
                    <a href="<?= URL ?>/admin/ocorrencias/<?= (int) $oc['id'] ?>" class="font-medium text-gray-900 hover:underline"><?= htmlspecialchars((string) ($oc['titulo'] ?? '')) ?></a>
                    <span class="text-xs text-gray-500"> · <?= date('d/m/Y', strtotime((string) ($oc['data_ocorrencia'] ?? 'now'))) ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<style>
.conselho-lightbox {
  display: none;
  position: fixed;
  inset: 0;
  z-index: 80;
  align-items: center;
  justify-content: center;
  padding: 24px;
  background: rgba(15, 23, 42, 0.72);
}
.conselho-lightbox.is-open { display: flex; }
.conselho-lightbox-card {
  position: relative;
  max-width: min(92vw, 420px);
  width: 100%;
  background: #fff;
  border-radius: 18px;
  overflow: hidden;
  box-shadow: 0 24px 48px rgba(15, 23, 42, 0.28);
}
.conselho-lightbox-card img {
  display: block;
  width: 100%;
  max-height: min(70vh, 520px);
  object-fit: cover;
  background: #e2e8f0;
}
.conselho-lightbox-caption {
  padding: 12px 16px;
  font-size: 14px;
  font-weight: 700;
  color: #0f172a;
  border-top: 1px solid #e6ebf2;
}
.conselho-lightbox-close {
  position: absolute;
  top: 10px;
  right: 10px;
  width: 36px;
  height: 36px;
  border: 0;
  border-radius: 999px;
  background: rgba(15, 23, 42, 0.55);
  color: #fff;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
</style>
<div id="conselho-lightbox" class="conselho-lightbox" role="dialog" aria-modal="true" aria-hidden="true" aria-label="Foto do aluno">
    <div class="conselho-lightbox-card">
        <button type="button" class="conselho-lightbox-close" id="conselho-lightbox-close" title="Fechar" aria-label="Fechar">
            <i class="fas fa-times" aria-hidden="true"></i>
        </button>
        <img id="conselho-lightbox-img" src="" alt="">
        <div class="conselho-lightbox-caption" id="conselho-lightbox-caption"></div>
    </div>
</div>
<script>
(function () {
    var lightbox = document.getElementById('conselho-lightbox');
    var lightboxImg = document.getElementById('conselho-lightbox-img');
    var lightboxCaption = document.getElementById('conselho-lightbox-caption');
    var lightboxClose = document.getElementById('conselho-lightbox-close');

    function abrirFoto(src, nome) {
        if (!lightbox || !lightboxImg || !src) return;
        lightboxImg.src = src;
        lightboxImg.alt = nome ? ('Foto de ' + nome) : 'Foto do aluno';
        if (lightboxCaption) lightboxCaption.textContent = nome || 'Aluno';
        lightbox.classList.add('is-open');
        lightbox.setAttribute('aria-hidden', 'false');
    }
    function fecharFoto() {
        if (!lightbox) return;
        lightbox.classList.remove('is-open');
        lightbox.setAttribute('aria-hidden', 'true');
        if (lightboxImg) lightboxImg.removeAttribute('src');
    }
    document.addEventListener('click', function (e) {
        var trigger = e.target && e.target.closest ? e.target.closest('[data-conselho-foto]') : null;
        if (!trigger) return;
        e.preventDefault();
        abrirFoto(trigger.getAttribute('data-conselho-foto'), trigger.getAttribute('data-conselho-nome') || '');
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && lightbox && lightbox.classList.contains('is-open')) {
            fecharFoto();
            return;
        }
        var el = e.target && e.target.closest ? e.target.closest('[data-conselho-foto]') : null;
        if (el && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            abrirFoto(el.getAttribute('data-conselho-foto'), el.getAttribute('data-conselho-nome') || '');
        }
    });
    if (lightbox) {
        lightbox.addEventListener('click', function (e) {
            if (e.target === lightbox) fecharFoto();
        });
    }
    if (lightboxClose) lightboxClose.addEventListener('click', fecharFoto);
})();
</script>
