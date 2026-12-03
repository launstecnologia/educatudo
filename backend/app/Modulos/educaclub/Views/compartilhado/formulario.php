<?php
$publicacao = $publicacao ?? null;
$base = (string) ($base ?? '');
$turmas = $turmas ?? [];
$alunos = $alunos ?? [];
$categorias = $categorias ?? [];
$series = $series ?? [];
$cursos = $cursos ?? [];
$etapas = $etapas ?? [];
$abrirFormulario = array_key_exists('abrir_formulario', get_defined_vars())
    ? !empty($abrir_formulario)
    : true;
$selecionados = [];
foreach (($publicacao['publicos'] ?? []) as $publico) {
    if ((int) ($publico['referencia_id'] ?? 0) > 0) {
        $selecionados[] = (int) $publico['referencia_id'];
    }
}
$etapasSelecionadas = [];
foreach (($publicacao['publicos'] ?? []) as $publico) {
    if (($publico['tipo'] ?? '') === 'etapa' && trim((string) ($publico['referencia_texto'] ?? '')) !== '') {
        $etapasSelecionadas[] = (string) $publico['referencia_texto'];
    }
}
$alcance = (string) ($publicacao['alcance'] ?? 'turma');
$acao = $publicacao && !empty($publicacao['id'])
    ? $base . '/' . (int) $publicacao['id'] . '/atualizar'
    : $base . '/salvar';
$bloqueada = !empty($publicacao['interacoes_bloqueadas']);
$legadoSocial = $publicacao && empty($publicacao['permite_reacoes']) && empty($publicacao['permite_comentarios']) && !$bloqueada;
$reacoesMarcadas = !$publicacao || $legadoSocial || !empty($publicacao['permite_reacoes']);
$comentariosMarcados = !$publicacao || $legadoSocial || !empty($publicacao['permite_comentarios']);
if ($bloqueada) {
    $reacoesMarcadas = false;
    $comentariosMarcados = false;
}
$avisarMarcados = $publicacao === null ? true : !empty($publicacao['enviar_notificacao']);
$agendadaValor = '';
if (!empty($publicacao['agendada_para'])) {
    $agendadaBruta = str_replace(' ', 'T', (string) $publicacao['agendada_para']);
    $agendadaValor = substr($agendadaBruta, 0, 16);
}
?>
<link rel="stylesheet" href="<?= URL ?>/static/css/educaclub.css?v=4">
<script src="<?= URL ?>/static/js/educaclub-form.js?v=5" defer></script>
<div id="ec-publicacao-drawer" class="ec-drawer-root" data-ec-drawer <?= $abrirFormulario ? '' : 'hidden' ?>>
<a href="<?= htmlspecialchars($base) ?>" class="ec-fundo" data-ec-fechar aria-label="Fechar"></a>
<aside class="ec-gaveta" aria-labelledby="ec-gaveta-titulo" role="dialog" aria-modal="true">
    <div class="ec-gaveta-topo">
        <div>
            <h2 id="ec-gaveta-titulo" class="text-xl font-bold text-gray-900"><?= ($publicacao && !empty($publicacao['id'])) ? 'Editar publicação' : 'Nova publicação' ?></h2>
            <p class="text-sm text-gray-500">Confirme a turma e conte a atividade. Várias fotos viram um carrossel.</p>
        </div>
        <a href="<?= htmlspecialchars($base) ?>" class="text-gray-400 hover:text-gray-600 p-1" data-ec-fechar aria-label="Fechar">
            <i class="fa-solid fa-xmark text-xl"></i>
        </a>
    </div>
<form method="post" action="<?= htmlspecialchars($acao) ?>" enctype="multipart/form-data" class="ec-gaveta-form" data-educaclub-form>
    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
    <input type="hidden" name="social_definido" value="1">
    <div class="ec-gaveta-corpo">
    <?php if (($flash['type'] ?? '') === 'error' && trim((string) ($flash['message'] ?? '')) !== ''): ?>
        <div data-ec-aviso class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800"><?= htmlspecialchars((string) $flash['message']) ?></div>
    <?php else: ?>
        <div data-ec-aviso class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" hidden></div>
    <?php endif; ?>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
            <div>
                <p class="text-sm font-semibold text-gray-900">Confirme a turma</p>
                <p class="text-sm text-gray-500">O responsável vê a turma do filho nesta publicação.</p>
            </div>
        </div>
        <div class="p-5 space-y-4">
            <div class="flex flex-wrap gap-4 text-sm">
                <label class="inline-flex items-center gap-2"><input type="radio" name="alcance" value="turma" <?= $alcance === 'turma' ? 'checked' : '' ?>> Turmas</label>
                <?php if (!empty($permite_individual)): ?>
                    <label class="inline-flex items-center gap-2"><input type="radio" name="alcance" value="aluno" <?= $alcance === 'aluno' ? 'checked' : '' ?>> Alunos específicos</label>
                <?php endif; ?>
                <?php if (!empty($permite_escola)): ?>
                    <label class="inline-flex items-center gap-2"><input type="radio" name="alcance" value="serie" <?= $alcance === 'serie' ? 'checked' : '' ?>> Série</label>
                    <label class="inline-flex items-center gap-2"><input type="radio" name="alcance" value="curso" <?= $alcance === 'curso' ? 'checked' : '' ?>> Curso</label>
                    <label class="inline-flex items-center gap-2"><input type="radio" name="alcance" value="etapa" <?= $alcance === 'etapa' ? 'checked' : '' ?>> Etapa</label>
                    <label class="inline-flex items-center gap-2"><input type="radio" name="alcance" value="escola" <?= $alcance === 'escola' ? 'checked' : '' ?>> Toda a escola</label>
                <?php endif; ?>
            </div>
            <div data-painel="turma">
                <p class="text-sm font-medium text-gray-700 mb-2">Marque a turma</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 max-h-64 overflow-y-auto">
                    <?php foreach ($turmas as $turma): ?>
                        <label class="flex items-center gap-2 text-sm text-gray-800">
                            <input type="checkbox" name="turmas[]" value="<?= (int) $turma['id'] ?>" <?= $alcance === 'turma' && in_array((int) $turma['id'], $selecionados, true) ? 'checked' : '' ?>>
                            <?= htmlspecialchars((string) $turma['nome']) ?>
                        </label>
                    <?php endforeach; ?>
                    <?php if ($turmas === []): ?>
                        <p class="text-sm text-gray-500">Nenhuma turma disponível.</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!empty($permite_individual)): ?>
                <div data-painel="aluno">
                    <p class="text-sm font-medium text-gray-700 mb-2">Alunos que podem ver</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-40 overflow-y-auto">
                        <?php foreach ($alunos as $aluno): ?>
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="alunos_publico[]" value="<?= (int) $aluno['id'] ?>" <?= $alcance === 'aluno' && in_array((int) $aluno['id'], $selecionados, true) ? 'checked' : '' ?>>
                                <?= htmlspecialchars((string) $aluno['nome']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (!empty($permite_escola) && $series !== []): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div data-painel="serie">
                        <p class="text-sm font-medium text-gray-700 mb-2">Séries</p>
                        <?php foreach ($series as $serie): ?>
                            <label class="flex items-center gap-2 text-sm mb-1">
                                <input type="checkbox" name="series[]" value="<?= (int) $serie['id'] ?>" <?= $alcance === 'serie' && in_array((int) $serie['id'], $selecionados, true) ? 'checked' : '' ?>>
                                <?= htmlspecialchars((string) $serie['nome']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div>
                        <div data-painel="curso">
                        <p class="text-sm font-medium text-gray-700 mb-2">Cursos</p>
                        <?php foreach ($cursos as $curso): ?>
                            <label class="flex items-center gap-2 text-sm mb-1">
                                <input type="checkbox" name="cursos[]" value="<?= (int) $curso['id'] ?>" <?= $alcance === 'curso' && in_array((int) $curso['id'], $selecionados, true) ? 'checked' : '' ?>>
                                <?= htmlspecialchars((string) $curso['nome']) ?>
                            </label>
                        <?php endforeach; ?>
                        </div>
                        <div data-painel="etapa">
                        <p class="text-sm font-medium text-gray-700 mb-2 mt-4">Etapas</p>
                        <?php foreach ($etapas as $etapa): ?>
                            <label class="flex items-center gap-2 text-sm mb-1">
                                <input type="checkbox" name="publicos_texto[]" value="<?= htmlspecialchars((string) $etapa['tipo_ensino']) ?>" <?= $alcance === 'etapa' && in_array((string) $etapa['tipo_ensino'], $etapasSelecionadas, true) ? 'checked' : '' ?>>
                                <?= htmlspecialchars((string) $etapa['tipo_ensino']) ?>
                            </label>
                        <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            <p data-painel="escola" class="text-sm text-gray-600">Todos os responsáveis da escola veem esta publicação. A turma de cada filho aparece no feed.</p>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">2</span>
            <div>
                <p class="text-sm font-semibold text-gray-900">Conteúdo</p>
                <p class="text-sm text-gray-500">Texto, categoria e fotografias da atividade.</p>
            </div>
        </div>
        <div class="p-5">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="categoria_id">Categoria</label>
                    <select id="categoria_id" name="categoria_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                        <option value="">Sem categoria</option>
                        <?php foreach ($categorias as $categoria): ?>
                            <option value="<?= (int) $categoria['id'] ?>" <?= (int) ($publicacao['categoria_id'] ?? 0) === (int) $categoria['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string) $categoria['nome']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="data_atividade">Data da atividade</label>
                    <input id="data_atividade" type="date" name="data_atividade" value="<?= htmlspecialchars((string) ($publicacao['data_atividade'] ?? '')) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
            </div>
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="titulo">Título</label>
                <input id="titulo" name="titulo" maxlength="180" value="<?= htmlspecialchars((string) ($publicacao['titulo'] ?? '')) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
            </div>
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="texto">Texto</label>
                <textarea id="texto" name="texto" rows="5" class="w-full px-4 py-2 border border-gray-300 rounded-lg"><?= htmlspecialchars((string) ($publicacao['texto'] ?? '')) ?></textarea>
            </div>
            <?php
            $fotosSalvas = [];
            foreach (($publicacao['midias'] ?? []) as $midia) {
                if (($midia['tipo'] ?? 'foto') !== 'foto') {
                    continue;
                }
                $fotosSalvas[] = [
                    'id' => (int) $midia['id'],
                    'src' => $base . '/midia/' . (int) $midia['id'],
                ];
            }
            ?>
            <div class="mb-6">
                <p class="block text-sm font-medium text-gray-700 mb-2">Fotografias</p>
                <label class="ec-soltar" data-soltar>
                    <input id="fotos" type="file" name="fotos[]" accept="image/*" multiple>
                    <span class="ec-soltar-texto">
                        <strong>Arraste as fotos aqui</strong>
                        <span>ou clique para escolher várias. Dá para acrescentar mais em seguida.</span>
                    </span>
                </label>
                <p class="text-xs text-gray-500 mt-2">Arraste as miniaturas para definir a ordem do carrossel. A primeira é a capa. A localização da foto é removida antes de guardar.</p>
                <p class="text-xs text-gray-500 mt-1" data-fotos-resumo hidden></p>
                <div id="ec-fotos-previa" class="ec-previa"></div>
                <div id="ec-faixa"></div>
                <div id="ec-remover">
                    <?php foreach (array_map('intval', (array) ($publicacao['remover_midia_ids'] ?? [])) as $midiaRemoverId): ?>
                        <?php if ($midiaRemoverId > 0): ?>
                            <input type="hidden" name="remover_midia[]" value="<?= $midiaRemoverId ?>">
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <script type="application/json" id="ec-fotos-salvas"><?= json_encode($fotosSalvas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?></script>
            </div>
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="videos">Vídeos</label>
                <input id="videos" type="file" name="videos[]" accept="video/mp4,video/webm,video/quicktime" multiple class="w-full text-sm">
                <p class="text-xs text-gray-500 mt-1">Até 100 MB e 3 minutos. O vídeo aparece depois do processamento.</p>
            </div>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">3</span>
            <div>
                <p class="text-sm font-semibold text-gray-900">Alunos na foto e envio</p>
                <p class="text-sm text-gray-500">Marque quem dá para reconhecer. Sem autorização, a publicação é bloqueada.</p>
            </div>
        </div>
        <div class="p-5">
            <?php
            $alunosPorTurma = [];
            foreach ($alunos as $aluno) {
                $turma = trim((string) ($aluno['turma_nome'] ?? ''));
                $alunosPorTurma[$turma !== '' ? $turma : 'Sem turma'][] = $aluno;
            }
            $marcados = array_map('intval', $alunos_marcados ?? []);
            ?>
            <div class="ec-alunos" data-alunos>
                <div class="ec-alunos-topo">
                    <input type="search" data-busca-aluno placeholder="Buscar aluno ou turma" aria-label="Buscar aluno ou turma">
                    <span data-contagem>0 marcados</span>
                </div>
                <div class="ec-alunos-acoes">
                    <button type="button" data-marcar>Marcar visíveis</button>
                    <button type="button" data-limpar>Limpar</button>
                </div>
                <div class="ec-alunos-lista">
                    <?php if ($alunosPorTurma === []): ?>
                        <p class="ec-alunos-vazio">Nenhum aluno disponível para marcar.</p>
                    <?php endif; ?>
                    <?php foreach ($alunosPorTurma as $turma => $grupo): ?>
                        <div class="ec-turma-grupo" data-grupo>
                            <label class="ec-turma-titulo">
                                <input type="checkbox" data-marcar-grupo>
                                <span><?= htmlspecialchars($turma) ?></span>
                            </label>
                            <?php foreach ($grupo as $aluno): ?>
                                <?php $nomeAluno = (string) $aluno['nome']; ?>
                                <label class="ec-aluno" data-nome="<?= htmlspecialchars(mb_strtolower($nomeAluno . ' ' . $turma, 'UTF-8')) ?>">
                                    <input type="checkbox" name="alunos_identificaveis[]" value="<?= (int) $aluno['id'] ?>" <?= in_array((int) $aluno['id'], $marcados, true) ? 'checked' : '' ?>>
                                    <span class="ec-aluno-nome"><?= htmlspecialchars($nomeAluno) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" name="enviar_notificacao" value="1" <?= $avisarMarcados ? 'checked' : '' ?>> Avisar os responsáveis
                </label>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="agendada_para">Agendar para</label>
                    <input id="agendada_para" type="datetime-local" name="agendada_para" value="<?= htmlspecialchars($agendadaValor) ?>" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
            </div>
            <?php if (!empty($permite_escola)): ?>
                <label class="inline-flex items-center gap-2 text-sm mb-6">
                    <input type="checkbox" name="fixada" value="1" <?= !empty($publicacao['fixada']) ? 'checked' : '' ?>> Fixar no feed
                </label>
            <?php endif; ?>
            <div class="flex flex-wrap gap-4 text-sm mb-6">
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" name="permite_reacoes" value="1" <?= $reacoesMarcadas ? 'checked' : '' ?>> Permitir curtidas
                </label>
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" name="permite_comentarios" value="1" <?= $comentariosMarcados ? 'checked' : '' ?>> Permitir comentários
                </label>
            </div>
        </div>
    </section>
    </div>
    <div class="ec-gaveta-rodape">
        <a href="<?= htmlspecialchars($base) ?>" class="px-6 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50" data-ec-fechar>Cancelar</a>
        <button type="submit" name="acao" value="rascunho" class="px-4 py-2.5 rounded-lg border border-gray-300 text-sm font-medium">Rascunho</button>
        <button type="submit" name="acao" value="agendar" class="px-4 py-2.5 rounded-lg border border-gray-300 text-sm font-medium">Agendar</button>
        <button type="submit" name="acao" value="publicar" class="btn-primary-custom px-6 py-2.5 rounded-lg text-sm font-semibold">Publicar</button>
    </div>
</form>
</aside>
</div>
