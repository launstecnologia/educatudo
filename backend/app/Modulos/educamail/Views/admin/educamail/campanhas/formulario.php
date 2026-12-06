<?php
use App\Modulos\EducaMail\Services\CampanhaService;
use App\Modulos\EducaMail\Suporte\Catalogo;

$c = $campanha ?? [];
$em_subtitulo = 'Salvar mantém como rascunho. Alterar uma campanha em aprovação exige nova aprovação.';
$em_icone = 'fa-solid fa-envelope-open-text';
$em_acoes = '<a href="' . URL . '/admin/educamail/campanhas' . ($c ? '/' . (int) $c['id'] : '') . '" class="text-gray-600 hover:text-gray-900">← Voltar</a>';
include dirname(__DIR__) . '/_cabecalho.php';
$publicos = (array) ($segmento['publicos'] ?? []);
$turmasSel = array_map('intval', (array) ($segmento['turmas'] ?? []));
?>
<div class="bg-white rounded-xl shadow-lg p-6 w-full">
    <form method="post" action="<?= URL ?>/admin/educamail/campanhas/salvar">
        <?= $emToken ?>
        <?php if ($c): ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><?php endif; ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <label class="<?= $emLabel ?>" for="c-nome">Nome interno <span class="text-red-500">*</span></label>
                <input id="c-nome" name="nome" required maxlength="160" class="<?= $emCampo ?>" value="<?= educamail_e($c['nome'] ?? '') ?>">
            </div>
            <div>
                <label class="<?= $emLabel ?>" for="c-dep">Remetente (departamento)</label>
                <select id="c-dep" name="departamento" class="<?= $emCampo ?>">
                    <?php foreach (Catalogo::DEPARTAMENTOS as $chave => $rotulo): ?>
                        <option value="<?= $chave ?>" <?= ($c['departamento'] ?? 'marketing') === $chave ? 'selected' : '' ?>><?= educamail_e($rotulo) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="mb-6">
            <label class="<?= $emLabel ?>" for="c-assunto">Assunto <span class="text-red-500">*</span></label>
            <input id="c-assunto" name="assunto" required maxlength="255" class="<?= $emCampo ?>" value="<?= educamail_e($c['assunto'] ?? '') ?>">
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <div>
                <label class="<?= $emLabel ?>" for="c-html">Conteúdo HTML</label>
                <textarea id="c-html" name="html" rows="12" class="<?= $emCampo ?> font-mono text-sm"><?= educamail_e($c['html'] ?? '') ?></textarea>
                <p class="text-xs text-gray-500 mt-1">O rodapé com o link de descadastro é adicionado automaticamente.</p>
            </div>
            <div>
                <label class="<?= $emLabel ?>" for="c-texto">Versão texto (opcional)</label>
                <textarea id="c-texto" name="texto" rows="12" class="<?= $emCampo ?> font-mono text-sm"><?= educamail_e($c['texto'] ?? '') ?></textarea>
                <p class="text-xs text-gray-500 mt-1">Se vazia, é gerada a partir do HTML.</p>
            </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <fieldset>
                <legend class="<?= $emLabel ?>">Público <span class="text-red-500">*</span></legend>
                <div class="space-y-2">
                    <?php foreach (CampanhaService::PUBLICOS as $chave => $rotulo): ?>
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="publicos[]" value="<?= $chave ?>" <?= in_array($chave, $publicos, true) ? 'checked' : '' ?> class="h-4 w-4 rounded border-gray-300">
                            <?= educamail_e($rotulo) ?><?= $chave === 'responsaveis' ? ' <span class="text-xs text-gray-500">(só quem aceita notificações)</span>' : '' ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div>
                <label class="<?= $emLabel ?>" for="c-turmas">Filtrar por turma (responsáveis e alunos)</label>
                <select id="c-turmas" name="turmas[]" multiple size="6" class="<?= $emCampo ?>">
                    <?php foreach ($turmas as $t): ?>
                        <option value="<?= (int) $t['id'] ?>" <?= in_array((int) $t['id'], $turmasSel, true) ? 'selected' : '' ?>><?= educamail_e($t['nome'] . ' (' . $t['ano_letivo'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="text-xs text-gray-500 mt-1">Sem seleção: todas as turmas. Ctrl/Cmd para escolher várias.</p>
            </div>
        </div>
        <div class="mb-6">
            <label class="<?= $emLabel ?>" for="c-base">Base legal (LGPD)</label>
            <select id="c-base" name="base_legal" class="<?= $emCampo ?>">
                <?php foreach (Catalogo::BASES_LEGAIS as $chave => $rotulo): ?>
                    <option value="<?= $chave ?>" <?= ($c['base_legal'] ?? 'consentimento') === $chave ? 'selected' : '' ?>><?= educamail_e($rotulo) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="text-xs text-gray-500 mt-1">Com “Consentimento”, só recebe quem tem consentimento registrado em Supressões › Consentimentos.</p>
        </div>
        <div class="flex justify-end space-x-4">
            <a href="<?= URL ?>/admin/educamail/campanhas" class="<?= $emBotaoSecundario ?>">Cancelar</a>
            <button type="submit" class="<?= $emBotao ?>"><i class="fa-solid fa-floppy-disk mr-2" aria-hidden="true"></i>Salvar rascunho</button>
        </div>
    </form>
</div>
