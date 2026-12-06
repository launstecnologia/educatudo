<?php
use App\Modulos\EducaMail\Suporte\Catalogo;

$em_subtitulo = 'Endereços que não recebem e-mails (bounce, reclamação, pedido manual), descadastros de campanhas e consentimentos registrados.';
include __DIR__ . '/_cabecalho.php';
$em_rota = '/admin/educamail/supressoes';
$motivos = ['hard_bounce' => 'Bounce permanente', 'soft_bounce' => 'Bounce temporário', 'reclamacao' => 'Marcado como spam', 'manual' => 'Manual', 'oci' => 'Provedor'];
$escopos = ['todos' => 'Todos os e-mails', 'nao_critico' => 'Exceto críticos', 'marketing' => 'Só campanhas'];
$abas = ['supressoes' => 'Supressões', 'descadastros' => 'Descadastros', 'consentimentos' => 'Consentimentos'];
?>
<div class="flex flex-wrap items-center justify-between gap-4 mb-4">
    <div class="inline-flex rounded-lg border border-gray-200 bg-white p-1" role="tablist">
        <?php foreach ($abas as $chave => $rotulo): ?>
            <a href="<?= URL ?>/admin/educamail/supressoes?lista=<?= $chave ?>" role="tab" aria-selected="<?= $lista === $chave ? 'true' : 'false' ?>"
               class="px-3 py-1.5 rounded-md text-sm font-medium <?= $lista === $chave ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:text-gray-900' ?>"><?= $rotulo ?></a>
        <?php endforeach; ?>
    </div>
    <form method="get" action="<?= URL ?>/admin/educamail/supressoes" class="flex items-center gap-2">
        <input type="hidden" name="lista" value="<?= educamail_e($lista) ?>">
        <label class="sr-only" for="s-email">Buscar e-mail exato</label>
        <input id="s-email" type="email" name="email" value="<?= educamail_e($busca) ?>" placeholder="Buscar e-mail exato" class="<?= $emCampo ?>">
        <button type="submit" class="<?= $emBotaoSecundario ?>"><i class="fa-solid fa-magnifying-glass text-gray-500" aria-hidden="true"></i><span class="sr-only">Buscar</span></button>
    </form>
</div>

<?php if ($pode_alterar && $lista === 'supressoes'): ?>
    <form method="post" action="<?= URL ?>/admin/educamail/supressoes/adicionar" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 mb-4 flex flex-wrap items-end gap-3">
        <?= $emToken ?>
        <div class="flex-1 min-w-[16rem]">
            <label class="<?= $emLabel ?>" for="s-novo">Bloquear e-mail</label>
            <input id="s-novo" type="email" name="email" required maxlength="190" class="<?= $emCampo ?>">
        </div>
        <button type="submit" class="<?= $emBotao ?>"><i class="fa-solid fa-plus mr-2" aria-hidden="true"></i>Adicionar supressão</button>
    </form>
<?php elseif ($pode_alterar && $lista === 'consentimentos'): ?>
    <form method="post" action="<?= URL ?>/admin/educamail/supressoes/consentimento" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 mb-4 grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
        <?= $emToken ?>
        <div>
            <label class="<?= $emLabel ?>" for="c-email">E-mail</label>
            <input id="c-email" type="email" name="email" required maxlength="190" class="<?= $emCampo ?>">
        </div>
        <div>
            <label class="<?= $emLabel ?>" for="c-origem">Origem do consentimento</label>
            <input id="c-origem" name="origem" required maxlength="120" class="<?= $emCampo ?>" placeholder="Ex.: ficha de matrícula 2027 assinada">
        </div>
        <div>
            <button type="submit" class="<?= $emBotao ?>"><i class="fa-solid fa-plus mr-2" aria-hidden="true"></i>Registrar consentimento</button>
        </div>
    </form>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm border border-gray-200">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">E-mail</th>
                <?php if ($lista === 'supressoes'): ?>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Motivo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Bloqueia</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Desde</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Expira</th>
                <?php elseif ($lista === 'descadastros'): ?>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Categoria</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Origem</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quando</th>
                <?php else: ?>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Base legal</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Origem</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Registrado</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Situação</th>
                <?php endif; ?>
                <?php if ($pode_alterar && $lista !== 'descadastros'): ?>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Ações</th>
                <?php endif; ?>
            </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
            <?php if (!$linhas): ?>
                <tr><td colspan="6" class="px-6 py-12 text-center text-gray-500">
                    <i class="fa-solid fa-shield-halved text-4xl text-gray-300 mb-4" aria-hidden="true"></i>
                    <p>Nenhum registro encontrado</p>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($linhas as $l): ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900"><?= educamail_e($l['email_mascarado']) ?></td>
                    <?php if ($lista === 'supressoes'): ?>
                        <td class="px-6 py-4 whitespace-nowrap text-sm"><?= educamail_badge(in_array($l['motivo'], ['hard_bounce', 'reclamacao'], true) ? 'erro' : 'pendente', ($motivos[$l['motivo']] ?? $l['motivo']) . ($l['motivo'] === 'soft_bounce' ? ' (' . (int) $l['contagem'] . 'x)' : '')) ?></td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_e($escopos[$l['escopo']] ?? $l['escopo']) ?></td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_data($l['criado_em']) ?></td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= $l['expira_em'] ? educamail_data($l['expira_em']) : 'Não expira' ?></td>
                        <?php if ($pode_alterar): ?>
                            <td class="px-6 py-4 whitespace-nowrap text-right">
                                <?php if ($l['motivo'] !== 'reclamacao'): ?>
                                    <form method="post" action="<?= URL ?>/admin/educamail/supressoes/excluir" onsubmit="return confirm('Remover esta supressão? O endereço voltará a receber e-mails.');">
                                        <?= $emToken ?>
                                        <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                                        <button type="submit" class="inline-flex items-center px-3 py-1.5 rounded-lg border border-red-200 text-red-700 text-sm font-medium hover:bg-red-50">Remover</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-xs text-gray-500">Só o suporte remove</span>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    <?php elseif ($lista === 'descadastros'): ?>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_e(ucfirst($l['categoria'])) ?></td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_e($l['origem'] === 'link' ? 'Link do e-mail' : ($l['origem'] === 'oci' ? 'Registro do provedor' : $l['origem'])) ?></td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_data($l['criado_em']) ?></td>
                    <?php else: ?>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_e(Catalogo::BASES_LEGAIS[$l['base_legal']] ?? $l['base_legal']) ?></td>
                        <td class="px-6 py-4 text-sm text-gray-700"><?= educamail_e($l['origem']) ?></td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700"><?= educamail_data($l['registrado_em']) ?></td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm"><?= $l['revogado_em'] ? educamail_badge('neutro', 'Revogado em ' . educamail_data($l['revogado_em'])) : educamail_badge('ativo', 'Vigente') ?></td>
                        <?php if ($pode_alterar): ?>
                            <td class="px-6 py-4 whitespace-nowrap text-right">
                                <?php if (!$l['revogado_em']): ?>
                                    <form method="post" action="<?= URL ?>/admin/educamail/supressoes/consentimento/revogar" onsubmit="return confirm('Revogar este consentimento?');">
                                        <?= $emToken ?>
                                        <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                                        <button type="submit" class="inline-flex items-center px-3 py-1.5 rounded-lg border border-gray-300 text-gray-700 text-sm font-medium hover:bg-gray-50">Revogar</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php include __DIR__ . '/_paginacao.php'; ?>
</div>
