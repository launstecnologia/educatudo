<?php
$base = URL . '/admin/provas/blocos/' . (int) $blocoId;
$inclusao = URL . '/admin/inclusao';
?>
<?php
$page_header_title = 'Adaptar prova';
$page_header_icon = 'fa-solid fa-universal-access';
$nomeProva = (string) ($titulo);
$page_header_subtitle = $nomeProva;
$voltarAdaptacoes = false;
ob_start();
?>
<?php if ($alunos): ?><input type="search" id="busca-inclusao" aria-label="Buscar aluno ou turma" placeholder="Buscar aluno ou turma" class="w-full sm:w-64 border rounded-lg px-3 py-2 text-sm"><?php endif; ?>
<?php
$acoesProva = ob_get_clean();
include \App\Core\ViewPaths::adminPartial('cabecalho_prova.php');
?>
<div class="space-y-5">
    <?php if (!empty($flash['message'])): ?>
        <p role="status" class="bg-white border rounded-lg p-4"><?= htmlspecialchars($flash['message']) ?></p>
    <?php endif; ?>
    <section class="bg-white border rounded-xl overflow-hidden">
        <div class="flex flex-wrap justify-between items-center p-4 gap-3">
            <h2 class="font-semibold">EducaInclui ativo (<?= count($alunos) ?>)</h2>

        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-gray-600">
                    <tr><th class="p-4">Aluno</th><th class="p-4">Versão individual</th><th class="p-4">Ações</th></tr>
                </thead>
                <tbody class="divide-y">
                <?php foreach ($alunos as $id => $aluno): ?>
                    <tr data-participante>
                        <td class="p-4 font-medium"><?= htmlspecialchars($aluno['nome']) ?><span class="block text-gray-500 text-xs"><?= htmlspecialchars($aluno['turma']) ?></span></td>
                        <td class="p-4">
                            <?php if (!$aluno['adaptar']): ?>
                                Ajustes de acesso
                            <?php endif; ?>
                            <?php foreach ($aluno['versoes'] as $item): ?>
                                <?php $v = $item['versao']; ?>
                                <div class="py-1"><?= htmlspecialchars($item['nome']) ?> ·
                                    <?php if ($v): ?>
                                        <a class="text-indigo-700 underline" href="<?= $inclusao ?>/versoes/<?= (int) $v['id'] ?>/diff?bloco=<?= (int) $blocoId ?>">Comparar · <?= htmlspecialchars(str_replace('_', ' ', $v['status_aprovacao'])) ?></a>
                                    <?php else: ?>
                                        Aguardando geração
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </td>
                        <td class="p-4">
                            <div class="flex flex-wrap items-center gap-3">
                                <?php if ($aluno['gerar']): ?>
                                    <form method="post" action="<?= $inclusao ?>/versoes/gerar">
                                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                        <input type="hidden" name="aluno_id" value="<?= $id ?>">
                                        <input type="hidden" name="bloco_id" value="<?= (int) $blocoId ?>">
                                        <button class="btn-primary-custom rounded-lg px-3 py-2">Gerar adaptação</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($impressa && $aluno['pronta']): ?>
                                    <a class="text-indigo-700" href="<?= $base ?>/layout/imprimir?aluno_id=<?= $id ?>">Imprimir prova</a>
                                    <a class="text-indigo-700" href="<?= $base ?>/imprimir?gabaritos=1&amp;aluno_id=<?= $id ?>">Gabarito</a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="p-5 text-gray-500" id="sem-participantes" <?= $alunos ? 'hidden' : '' ?>><?= $alunos ? 'Nenhum aluno encontrado.' : 'Nenhum aluno desta prova tem o EducaInclui ativo. Para configurar a máscara, abra o detalhe do aluno e clique em EducaInclui.' ?></p>
    </section>
</div>
<script <?= \App\Core\CspPolitica::attrNonce() ?>>
document.getElementById('busca-inclusao')?.addEventListener('input', function () {
    const termo = this.value.trim().toLocaleLowerCase('pt-BR');
    let total = 0;
    document.querySelectorAll('[data-participante]').forEach(linha => {
        linha.hidden = !linha.cells[0].textContent.toLocaleLowerCase('pt-BR').includes(termo);
        if (!linha.hidden) total++;
    });
    document.getElementById('sem-participantes').hidden = total > 0;
});
</script>
