<?php
$publicacao = $publicacao ?? null;
$base = (string) ($base ?? '');
$turmas = $turmas ?? [];
$alunos = $alunos ?? [];
$categorias = $categorias ?? [];
$series = $series ?? [];
$cursos = $cursos ?? [];
$etapas = $etapas ?? [];
$selecionados = [];
foreach (($publicacao['publicos'] ?? []) as $publico) {
    if ((int) ($publico['referencia_id'] ?? 0) > 0) {
        $selecionados[] = (int) $publico['referencia_id'];
    }
}
$alcance = (string) ($publicacao['alcance'] ?? 'turma');
$acao = $publicacao ? $base . '/' . (int) $publicacao['id'] . '/atualizar' : $base . '/salvar';
?>
<div class="mb-8">
    <div class="flex justify-between items-center gap-4">
        <div>
            <h2 class="text-2xl font-bold text-gray-900 mb-2"><?= $publicacao ? 'Editar publicação' : 'Nova publicação' ?></h2>
            <p class="text-gray-600">Conte a atividade da turma. Os responsáveis só veem o que estiver publicado.</p>
        </div>
        <a href="<?= htmlspecialchars($base) ?>" class="text-gray-600 hover:text-gray-900">← Voltar</a>
    </div>
</div>

<form method="post" action="<?= htmlspecialchars($acao) ?>" enctype="multipart/form-data" class="space-y-6 w-full">
    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
            <div>
                <p class="text-sm font-semibold text-gray-900">Público</p>
                <p class="text-sm text-gray-500">Quem pode ver esta atividade.</p>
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
            <?php if (!empty($permite_individual)): ?>
                <div>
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
                    <div>
                        <p class="text-sm font-medium text-gray-700 mb-2">Séries</p>
                        <?php foreach ($series as $serie): ?>
                            <label class="flex items-center gap-2 text-sm mb-1">
                                <input type="checkbox" name="series[]" value="<?= (int) $serie['id'] ?>" <?= $alcance === 'serie' && in_array((int) $serie['id'], $selecionados, true) ? 'checked' : '' ?>>
                                <?= htmlspecialchars((string) $serie['nome']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-700 mb-2">Cursos e etapas</p>
                        <?php foreach ($cursos as $curso): ?>
                            <label class="flex items-center gap-2 text-sm mb-1">
                                <input type="checkbox" name="cursos[]" value="<?= (int) $curso['id'] ?>" <?= $alcance === 'curso' && in_array((int) $curso['id'], $selecionados, true) ? 'checked' : '' ?>>
                                <?= htmlspecialchars((string) $curso['nome']) ?>
                            </label>
                        <?php endforeach; ?>
                        <?php foreach ($etapas as $etapa): ?>
                            <label class="flex items-center gap-2 text-sm mb-1">
                                <input type="checkbox" name="publicos_texto[]" value="<?= htmlspecialchars((string) $etapa['tipo_ensino']) ?>">
                                <?= htmlspecialchars((string) $etapa['tipo_ensino']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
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
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="fotos">Fotografias</label>
                <input id="fotos" type="file" name="fotos[]" accept="image/*" capture="environment" multiple class="w-full text-sm">
                <p class="text-xs text-gray-500 mt-1">A localização da foto é removida antes de guardar.</p>
            </div>
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-1" for="videos">Vídeos</label>
                <input id="videos" type="file" name="videos[]" accept="video/mp4,video/webm,video/quicktime" multiple class="w-full text-sm">
                <p class="text-xs text-gray-500 mt-1">Até 100 MB e 3 minutos. O vídeo aparece depois do processamento.</p>
            </div>
            <?php if (!empty($publicacao['midias'])): ?>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                    <?php foreach ($publicacao['midias'] as $midia): ?>
                        <label class="text-xs text-gray-600">
                            <img src="<?= htmlspecialchars($base . '/midia/' . (int) $midia['id']) ?>" alt="" class="w-full h-24 object-cover rounded-lg mb-1">
                            <input type="checkbox" name="remover_midia[]" value="<?= (int) $midia['id'] ?>"> Remover
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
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
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 max-h-48 overflow-y-auto mb-6">
                <?php foreach ($alunos as $aluno): ?>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="alunos_identificaveis[]" value="<?= (int) $aluno['id'] ?>" <?= in_array((int) $aluno['id'], array_map('intval', $alunos_marcados ?? []), true) ? 'checked' : '' ?>>
                        <?= htmlspecialchars((string) $aluno['nome']) ?>
                        <span class="text-gray-400"><?= htmlspecialchars((string) ($aluno['turma_nome'] ?? '')) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" name="enviar_notificacao" value="1" checked> Avisar os responsáveis
                </label>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1" for="agendada_para">Agendar para</label>
                    <input id="agendada_para" type="datetime-local" name="agendada_para" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
                </div>
            </div>
            <?php if (!empty($permite_escola)): ?>
                <label class="inline-flex items-center gap-2 text-sm mb-6">
                    <input type="checkbox" name="fixada" value="1" <?= !empty($publicacao['fixada']) ? 'checked' : '' ?>> Fixar no feed
                </label>
            <?php endif; ?>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="submit" name="acao" value="rascunho" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-medium">Salvar rascunho</button>
                <button type="submit" name="acao" value="agendar" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-medium">Agendar</button>
                <button type="submit" name="acao" value="publicar" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Publicar</button>
            </div>
        </div>
    </section>
</form>
