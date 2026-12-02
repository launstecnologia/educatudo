<?php
$f = $formulario ?? [];
$turmas = $f['turmas'] ?? [];
$alunos = $f['alunos'] ?? [];
$series = $f['series'] ?? [];
$cursos = $f['cursos'] ?? [];
$etapas = $f['etapas'] ?? [];
$tituloForm = $titulo_form ?? 'Novo';
$acaoForm = $acao_form ?? '';
$umArquivo = !empty($um_arquivo);
?>
<div class="mb-6">
    <a href="<?= htmlspecialchars((string) ($base ?? '')) ?>" class="text-sm text-gray-600">← Voltar</a>
    <h2 class="text-2xl font-bold text-gray-900 mt-2"><?= htmlspecialchars($tituloForm) ?></h2>
</div>
<form method="post" action="<?= htmlspecialchars($acaoForm) ?>" enctype="multipart/form-data" class="bg-white rounded-xl border border-gray-200 p-5 space-y-4 w-full">
    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
    <?php if (!$umArquivo): ?>
        <input name="titulo" required maxlength="180" placeholder="Título" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
        <textarea name="descricao" rows="3" placeholder="Descrição" class="w-full px-4 py-2 border border-gray-300 rounded-lg"></textarea>
        <input type="date" name="data_evento" class="px-4 py-2 border border-gray-300 rounded-lg">
    <?php else: ?>
        <input name="texto" maxlength="280" placeholder="Texto curto, opcional" class="w-full px-4 py-2 border border-gray-300 rounded-lg">
    <?php endif; ?>
    <div class="flex flex-wrap gap-4 text-sm">
        <label><input type="radio" name="alcance" value="turma" checked> Turmas</label>
        <?php if (!empty($f['permite_individual'])): ?>
            <label><input type="radio" name="alcance" value="aluno"> Alunos específicos</label>
        <?php endif; ?>
        <?php if (!empty($f['permite_escola'])): ?>
            <label><input type="radio" name="alcance" value="escola"> Toda a escola</label>
            <label><input type="radio" name="alcance" value="serie"> Série</label>
            <label><input type="radio" name="alcance" value="curso"> Curso</label>
            <label><input type="radio" name="alcance" value="etapa"> Etapa</label>
        <?php endif; ?>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto">
        <?php foreach ($turmas as $turma): ?>
            <label class="text-sm"><input type="checkbox" name="turmas[]" value="<?= (int) $turma['id'] ?>"> <?= htmlspecialchars((string) $turma['nome']) ?></label>
        <?php endforeach; ?>
    </div>
    <?php if (!empty($f['permite_individual'])): ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-40 overflow-y-auto">
            <?php foreach ($alunos as $aluno): ?>
                <label class="text-sm"><input type="checkbox" name="alunos_publico[]" value="<?= (int) $aluno['id'] ?>"> <?= htmlspecialchars((string) $aluno['nome']) ?></label>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($f['permite_escola'])): ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
            <?php foreach ($series as $serie): ?>
                <label><input type="checkbox" name="series[]" value="<?= (int) $serie['id'] ?>"> <?= htmlspecialchars((string) $serie['nome']) ?></label>
            <?php endforeach; ?>
            <?php foreach ($cursos as $curso): ?>
                <label><input type="checkbox" name="cursos[]" value="<?= (int) $curso['id'] ?>"> <?= htmlspecialchars((string) $curso['nome']) ?></label>
            <?php endforeach; ?>
            <?php foreach ($etapas as $etapa): ?>
                <label><input type="checkbox" name="publicos_texto[]" value="<?= htmlspecialchars((string) $etapa['tipo_ensino']) ?>"> <?= htmlspecialchars((string) $etapa['tipo_ensino']) ?></label>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div>
        <p class="text-sm font-medium text-gray-700 mb-1">Alunos reconhecíveis</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-40 overflow-y-auto">
            <?php foreach ($alunos as $aluno): ?>
                <label class="text-sm"><input type="checkbox" name="alunos_identificaveis[]" value="<?= (int) $aluno['id'] ?>"> <?= htmlspecialchars((string) $aluno['nome']) ?></label>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if ($umArquivo): ?>
        <input type="file" name="midia" required accept="image/*,video/mp4,video/webm,video/quicktime" class="w-full text-sm">
        <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Publicar story</button>
    <?php else: ?>
        <input type="file" name="fotos[]" accept="image/*" multiple class="w-full text-sm">
        <input type="file" name="videos[]" accept="video/mp4,video/webm,video/quicktime" multiple class="w-full text-sm">
        <div class="flex gap-2">
            <button type="submit" name="acao" value="rascunho" class="px-4 py-2 rounded-lg border border-gray-300 text-sm">Rascunho</button>
            <button type="submit" name="acao" value="publicar" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Publicar álbum</button>
        </div>
    <?php endif; ?>
</form>
