<?php
$page_header_title = 'Configurações';
$page_header_subtitle = 'O que a escola libera no EducaClub.';
$page_header_icon = 'fa-solid fa-sliders';
$page_header_actions = '<a href="' . URL . '/admin/educaclub" class="text-sm text-gray-600 hover:text-gray-900">← Voltar</a>';
include \App\Core\ViewPaths::adminPartial('page_header_list.php');
$configuracao = $configuracao ?? [];
?>
<form method="post" action="<?= URL ?>/admin/educaclub/configuracoes" class="space-y-6 w-full">
    <input type="hidden" name="_token" value="<?= htmlspecialchars((string) ($csrf_token ?? '')) ?>">
    <section class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
            <p class="text-sm font-semibold text-gray-900">Funcionamento</p>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
            <?php
            $campos = [
                'feed_habilitado' => 'Feed dos responsáveis',
                'fotos_habilitadas' => 'Fotografias',
                'exigir_aprovacao' => 'Professores precisam de aprovação',
                'publicacao_individual' => 'Publicação para alunos específicos',
                'exigir_autorizacao_imagem' => 'Bloquear foto sem autorização de imagem',
                'reacoes_habilitadas' => 'Reações',
                'videos_habilitados' => 'Vídeos',
                'albuns_habilitados' => 'Álbuns',
                'stories_habilitados' => 'Stories',
            ];
            foreach ($campos as $nome => $rotulo): ?>
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="<?= $nome ?>" value="1" <?= !empty($configuracao[$nome]) ? 'checked' : '' ?>>
                    <?= htmlspecialchars($rotulo) ?>
                </label>
            <?php endforeach; ?>
            <label>Máximo de fotos
                <input type="number" name="max_midias" min="1" max="20" value="<?= (int) ($configuracao['max_midias'] ?? 20) ?>" class="mt-1 w-full px-4 py-2 border border-gray-300 rounded-lg">
            </label>
            <label>Tamanho máximo da foto (MB)
                <input type="number" name="max_foto_mb" min="1" max="15" value="<?= (int) ($configuracao['max_foto_mb'] ?? 15) ?>" class="mt-1 w-full px-4 py-2 border border-gray-300 rounded-lg">
            </label>
            <label>Comentários
                <select name="comentarios_modo" class="mt-1 w-full px-4 py-2 border border-gray-300 rounded-lg bg-white">
                    <?php foreach (['desligado' => 'Desligados', 'livre' => 'Livres', 'aprovacao' => 'Com aprovação'] as $valor => $rotulo): ?>
                        <option value="<?= $valor ?>" <?= ($configuracao['comentarios_modo'] ?? 'desligado') === $valor ? 'selected' : '' ?>><?= $rotulo ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Tamanho máximo do vídeo (MB)
                <input type="number" name="max_video_mb" min="1" max="100" value="<?= (int) ($configuracao['max_video_mb'] ?? 100) ?>" class="mt-1 w-full px-4 py-2 border border-gray-300 rounded-lg">
            </label>
            <label>Duração máxima do vídeo (segundos)
                <input type="number" name="max_video_segundos" min="10" max="180" value="<?= (int) ($configuracao['max_video_segundos'] ?? 180) ?>" class="mt-1 w-full px-4 py-2 border border-gray-300 rounded-lg">
            </label>
            <label>Stories ficam no ar (horas)
                <input type="number" name="story_horas" min="1" max="48" value="<?= (int) ($configuracao['story_horas'] ?? 24) ?>" class="mt-1 w-full px-4 py-2 border border-gray-300 rounded-lg">
            </label>
        </div>
    </section>
    <section class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
            <p class="text-sm font-semibold text-gray-900">Categorias</p>
        </div>
        <div class="p-5 space-y-3">
            <?php foreach ($categorias as $i => $categoria): ?>
                <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                    <input type="hidden" name="categoria_id[<?= $i ?>]" value="<?= (int) $categoria['id'] ?>">
                    <input name="categoria_nome[<?= $i ?>]" value="<?= htmlspecialchars((string) $categoria['nome']) ?>" class="md:col-span-6 px-3 py-2 border border-gray-300 rounded-lg">
                    <input name="categoria_cor[<?= $i ?>]" value="<?= htmlspecialchars((string) $categoria['cor']) ?>" class="md:col-span-2 px-3 py-2 border border-gray-300 rounded-lg">
                    <input type="number" name="categoria_ordem[<?= $i ?>]" value="<?= (int) $categoria['ordem'] ?>" class="md:col-span-2 px-3 py-2 border border-gray-300 rounded-lg">
                    <label class="md:col-span-2 text-sm"><input type="checkbox" name="categoria_ativo[<?= $i ?>]" value="1" <?= !empty($categoria['ativo']) ? 'checked' : '' ?>> Ativa</label>
                </div>
            <?php endforeach; ?>
            <?php $novo = count($categorias); ?>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2">
                <input type="hidden" name="categoria_id[<?= $novo ?>]" value="0">
                <input name="categoria_nome[<?= $novo ?>]" placeholder="Nova categoria" class="md:col-span-6 px-3 py-2 border border-gray-300 rounded-lg">
                <input name="categoria_cor[<?= $novo ?>]" value="#0f766e" class="md:col-span-2 px-3 py-2 border border-gray-300 rounded-lg">
                <input type="number" name="categoria_ordem[<?= $novo ?>]" value="200" class="md:col-span-2 px-3 py-2 border border-gray-300 rounded-lg">
                <input type="hidden" name="categoria_ativo[<?= $novo ?>]" value="1">
            </div>
        </div>
    </section>
    <section class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
            <p class="text-sm font-semibold text-gray-900">Uso de imagem</p>
            <p class="text-sm text-gray-500">Quando o bloqueio está ligado, o aluno precisa estar autorizado para aparecer na foto.</p>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
            <input type="number" name="imagem_aluno_id" min="1" placeholder="ID do aluno" class="px-4 py-2 border border-gray-300 rounded-lg">
            <label class="text-sm flex items-center gap-2"><input type="checkbox" name="imagem_permitido" value="1" checked> Autorizado</label>
        </div>
    </section>
    <div class="flex justify-end">
        <button type="submit" class="btn-primary-custom px-4 py-2 rounded-lg text-sm font-semibold">Salvar</button>
    </div>
</form>
