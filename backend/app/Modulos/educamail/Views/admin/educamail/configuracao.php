<?php
use App\Modulos\EducaMail\Suporte\Catalogo;

$p = $painel;
$config = $p['config'];
$controle = $p['controle'];
$estado = (string) $p['estado'];
$modalidade = (string) ($config['modalidade'] ?? '');
$habilitado = (int) $controle['habilitado'] === 1;
$suspenso = (int) $controle['suspenso'] === 1;
$editavel = $pode_alterar && $habilitado && !$suspenso;

$em_subtitulo = 'Configurações › Integrações › E-mail — como os e-mails da escola são enviados';
include __DIR__ . '/_cabecalho.php';

$limites = ['critica' => (int) $controle['limite_diario_critico'], 'transacional' => (int) $controle['limite_diario_transacional'], 'marketing' => (int) $controle['limite_diario_marketing']];
$rotulosCategoria = ['critica' => 'Críticos (senha, OTP)', 'transacional' => 'Transacionais', 'marketing' => 'Campanhas'];
$secao = 'rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden';
$faixa = 'flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4';
?>
<div class="space-y-6">
    <section class="<?= $secao ?>" aria-labelledby="em-status">
        <div class="<?= $faixa ?>">
            <div>
                <p id="em-status" class="text-sm font-semibold text-gray-900">Situação</p>
                <p class="text-sm text-gray-500 mt-0.5">Os e-mails só passam pelo EducaMail depois do teste e da ativação.</p>
            </div>
            <?= educamail_badge_config($estado) ?>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-6 text-sm">
            <div>
                <p class="text-gray-500">Modalidade</p>
                <p class="font-medium text-gray-900 mt-1"><?= educamail_e(Catalogo::MODALIDADES[$modalidade] ?? 'Não escolhida') ?></p>
                <?php if ($modalidade === 'compartilhado' && $p['endereco_compartilhado']): ?>
                    <p class="text-gray-600 mt-1"><?= educamail_e($p['endereco_compartilhado']) ?></p>
                <?php elseif ($modalidade === 'dominio_proprio'): ?>
                    <p class="text-gray-600 mt-1"><?= educamail_e($config['dominio']) ?></p>
                <?php elseif ($modalidade === 'smtp_proprio'): ?>
                    <p class="text-gray-600 mt-1"><?= educamail_e($config['smtp_host'] . ':' . $config['smtp_porta']) ?></p>
                <?php endif; ?>
            </div>
            <div>
                <p class="text-gray-500">Último teste</p>
                <?php if ($config['ultimo_teste_em']): ?>
                    <p class="mt-1"><?= (int) $config['ultimo_teste_ok'] === 1 ? educamail_badge('ativo', 'Aceito') : educamail_badge('erro', 'Falhou') ?>
                        <span class="text-gray-600 ml-1"><?= educamail_data($config['ultimo_teste_em']) ?></span></p>
                    <p class="text-gray-600 mt-1 break-words"><?= educamail_e($config['ultimo_teste_mensagem']) ?></p>
                <?php else: ?>
                    <p class="text-gray-600 mt-1">Nenhum teste realizado.</p>
                <?php endif; ?>
            </div>
            <div>
                <p class="text-gray-500">Envios hoje (aceitos / limite)</p>
                <ul class="mt-1 space-y-0.5">
                    <?php foreach ($limites as $cat => $limite): ?>
                        <li class="text-gray-700"><?= educamail_e($rotulosCategoria[$cat]) ?>: <strong><?= (int) ($p['uso'][$cat]['aceitos'] ?? 0) ?></strong> / <?= $limite ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php if (!$habilitado): ?>
            <div class="mx-5 mb-5 p-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm">O EducaMail ainda não foi liberado para esta escola pela plataforma. Fale com o suporte EducaTudo.</div>
        <?php elseif ($suspenso): ?>
            <div class="mx-5 mb-5 p-4 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm">Envio suspenso pela plataforma<?= $controle['motivo_suspensao'] ? ': ' . educamail_e($controle['motivo_suspensao']) : '' ?>. Mensagens críticas seguem pelo remetente institucional quando permitido.</div>
        <?php elseif ($config['erro_sanitizado']): ?>
            <div class="mx-5 mb-5 p-4 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm"><?= educamail_e($config['erro_sanitizado']) ?></div>
        <?php endif; ?>
    </section>

    <section class="<?= $secao ?>" aria-labelledby="em-modalidade">
        <div class="<?= $faixa ?>">
            <div>
                <p id="em-modalidade" class="text-sm font-semibold text-gray-900">1. Modalidade de envio</p>
                <p class="text-sm text-gray-500 mt-0.5">Trocar a modalidade exige novo teste antes de ativar.</p>
            </div>
        </div>
        <div class="p-5 grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="rounded-lg border <?= $modalidade === 'compartilhado' ? 'border-purple-300 ring-1 ring-purple-200' : 'border-gray-200' ?> p-4">
                <p class="font-semibold text-gray-900"><i class="fa-solid fa-share-nodes mr-2 text-gray-400" aria-hidden="true"></i>EducaMail compartilhado</p>
                <p class="text-sm text-gray-600 mt-1">Sem DNS: a escola envia por um endereço da plataforma com o nome da escola.</p>
                <?php if (!$p['compartilhado_disponivel']): ?>
                    <p class="text-sm text-amber-700 mt-3">Indisponível: a plataforma ainda não ativou o domínio compartilhado.</p>
                <?php elseif ($editavel): ?>
                    <form method="post" action="<?= URL ?>/admin/educamail/compartilhado" class="mt-4">
                        <?= $emToken ?>
                        <label class="<?= $emLabel ?>" for="em-slug">Endereço</label>
                        <div class="flex items-center gap-2">
                            <input id="em-slug" name="slug" required maxlength="40" pattern="[a-z0-9][a-z0-9.\-]{1,38}[a-z0-9]" class="<?= $emCampo ?>"
                                   value="<?= educamail_e($controle['slug'] ?? '') ?>" placeholder="nomedaescola">
                            <span class="text-sm text-gray-600 whitespace-nowrap">@<?= educamail_e($p['dominio_compartilhado']) ?></span>
                        </div>
                        <button type="submit" class="<?= $emBotao ?> mt-4">Usar este endereço</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="rounded-lg border <?= $modalidade === 'dominio_proprio' ? 'border-purple-300 ring-1 ring-purple-200' : 'border-gray-200' ?> p-4">
                <p class="font-semibold text-gray-900"><i class="fa-solid fa-globe mr-2 text-gray-400" aria-hidden="true"></i>Domínio próprio (OCI)</p>
                <p class="text-sm text-gray-600 mt-1">Envio como @seudominio, com SPF e DKIM publicados no DNS da escola.</p>
                <?php if (!$p['oci_ativa']): ?>
                    <p class="text-sm text-amber-700 mt-3">Indisponível: a integração OCI da plataforma ainda não está ativa.</p>
                <?php elseif ($editavel): ?>
                    <form method="post" action="<?= URL ?>/admin/educamail/dominio" class="mt-4">
                        <?= $emToken ?>
                        <label class="<?= $emLabel ?>" for="em-dominio">Domínio</label>
                        <input id="em-dominio" name="dominio" required maxlength="190" class="<?= $emCampo ?>" placeholder="escola.com.br"
                               value="<?= educamail_e($modalidade === 'dominio_proprio' ? $config['dominio'] : '') ?>">
                        <button type="submit" class="<?= $emBotao ?> mt-4">Gerar registros DNS</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="rounded-lg border <?= $modalidade === 'smtp_proprio' ? 'border-purple-300 ring-1 ring-purple-200' : 'border-gray-200' ?> p-4">
                <p class="font-semibold text-gray-900"><i class="fa-solid fa-server mr-2 text-gray-400" aria-hidden="true"></i>SMTP próprio</p>
                <p class="text-sm text-gray-600 mt-1">Usa o servidor de e-mail da escola (Google Workspace, Microsoft 365, outro). TLS obrigatório.</p>
                <?php if ($editavel): ?>
                    <form method="post" action="<?= URL ?>/admin/educamail/smtp" class="mt-4 space-y-3" autocomplete="off">
                        <?= $emToken ?>
                        <div>
                            <label class="<?= $emLabel ?>" for="em-smtp-host">Servidor</label>
                            <input id="em-smtp-host" name="smtp_host" required maxlength="190" class="<?= $emCampo ?>" placeholder="smtp.exemplo.com.br"
                                   value="<?= educamail_e($config['smtp_host'] ?? '') ?>">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="<?= $emLabel ?>" for="em-smtp-porta">Porta</label>
                                <select id="em-smtp-porta" name="smtp_porta" class="<?= $emCampo ?>">
                                    <?php foreach ([587, 465, 2525] as $porta): ?>
                                        <option value="<?= $porta ?>" <?= (int) ($config['smtp_porta'] ?? 587) === $porta ? 'selected' : '' ?>><?= $porta ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="<?= $emLabel ?>" for="em-smtp-seg">Segurança</label>
                                <select id="em-smtp-seg" name="smtp_seguranca" class="<?= $emCampo ?>">
                                    <option value="starttls" <?= ($config['smtp_seguranca'] ?? '') !== 'ssl' ? 'selected' : '' ?>>STARTTLS</option>
                                    <option value="ssl" <?= ($config['smtp_seguranca'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL/TLS</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="<?= $emLabel ?>" for="em-smtp-usuario">Usuário</label>
                            <input id="em-smtp-usuario" name="smtp_usuario" required maxlength="190" class="<?= $emCampo ?>" autocomplete="off"
                                   value="<?= educamail_e($config['smtp_usuario'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="<?= $emLabel ?>" for="em-smtp-senha">Senha</label>
                            <input id="em-smtp-senha" name="smtp_senha" type="password" maxlength="255" class="<?= $emCampo ?>" autocomplete="new-password"
                                   placeholder="<?= $config['smtp_senha_cifrada'] ? 'Deixe em branco para manter a atual' : '' ?>" <?= $config['smtp_senha_cifrada'] ? '' : 'required' ?>>
                        </div>
                        <button type="submit" class="<?= $emBotao ?>">Validar conexão</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($p['dominio_proprio']): ?>
            <?php $d = $p['dominio_proprio']; ?>
            <div class="px-5 pb-5">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                    <div>
                        <p class="text-sm font-semibold text-gray-900">Registros DNS para <?= educamail_e($d['dominio']) ?></p>
                        <p class="text-sm text-gray-500">Publique no provedor de DNS do domínio. SPF: mantenha um único registro, mesclando os includes existentes.</p>
                    </div>
                    <?php if ($editavel): ?>
                        <form method="post" action="<?= URL ?>/admin/educamail/dominio/verificar">
                            <?= $emToken ?>
                            <button type="submit" class="<?= $emBotaoSecundario ?>"><i class="fa-solid fa-rotate mr-2 text-gray-500" aria-hidden="true"></i>Verificar agora</button>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="bg-white rounded-xl border border-gray-200 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Finalidade</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tipo</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nome</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Valor</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Situação</th>
                        </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (!$p['registros_dns']): ?>
                            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500 text-sm">Registros ainda não gerados. <?= educamail_e($d['erro_sanitizado'] ?? '') ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($p['registros_dns'] as $r): ?>
                            <tr class="hover:bg-gray-50 align-top">
                                <td class="px-4 py-3 text-sm text-gray-900 uppercase"><?= educamail_e(str_replace('_', ' ', $r['finalidade'])) ?></td>
                                <td class="px-4 py-3 text-sm text-gray-700"><?= educamail_e($r['tipo']) ?></td>
                                <td class="px-4 py-3 text-sm font-mono text-gray-700 break-all"><?= educamail_e($r['nome']) ?></td>
                                <td class="px-4 py-3 text-sm font-mono text-gray-700 break-all"><?= educamail_e($r['valor']) ?></td>
                                <td class="px-4 py-3 text-sm">
                                    <?= (int) $r['verificado'] === 1 ? educamail_badge('ativo', 'Encontrado') : educamail_badge($r['finalidade'] === 'dmarc' ? 'neutro' : 'pendente', $r['finalidade'] === 'dmarc' ? 'Recomendado' : 'Pendente') ?>
                                    <?php if ($r['verificado_em']): ?><p class="text-xs text-gray-500 mt-1">Verificado em <?= educamail_data($r['verificado_em']) ?></p><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-gray-500 mt-2">Status na OCI: domínio <?= educamail_e($d['oci_estado_dominio'] ?? '—') ?> · DKIM <?= educamail_e($d['oci_estado_dkim'] ?? '—') ?><?= $d['proxima_verificacao_em'] ? ' · próxima verificação automática ' . educamail_data($d['proxima_verificacao_em']) : '' ?></p>
            </div>
        <?php endif; ?>
    </section>

    <section class="<?= $secao ?>" aria-labelledby="em-remetentes">
        <div class="<?= $faixa ?>">
            <div>
                <p id="em-remetentes" class="text-sm font-semibold text-gray-900">2. Remetentes por departamento</p>
                <p class="text-sm text-gray-500 mt-0.5">
                    <?= $modalidade === 'compartilhado'
                        ? 'No modo compartilhado o endereço é o mesmo; muda o nome exibido e o “responder para”.'
                        : 'Departamentos sem remetente próprio usam o Geral.' ?>
                </p>
            </div>
        </div>
        <form method="post" action="<?= URL ?>/admin/educamail/remetentes" class="p-5">
            <?= $emToken ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Departamento</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Usar o Geral</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">E-mail do remetente</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nome exibido</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Responder para</th>
                    </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach (Catalogo::DEPARTAMENTOS as $dep => $rotulo): ?>
                        <?php $r = $p['remetentes'][$dep]; ?>
                        <tr>
                            <td class="px-4 py-3 text-sm font-medium text-gray-900"><?= educamail_e($rotulo) ?></td>
                            <td class="px-4 py-3 text-sm">
                                <?php if ($dep !== 'geral'): ?>
                                    <input type="checkbox" name="remetentes[<?= $dep ?>][herdar_geral]" value="1" <?= (int) $r['herdar_geral'] === 1 ? 'checked' : '' ?>
                                           aria-label="<?= educamail_e($rotulo) ?>: usar o remetente Geral" class="h-4 w-4 rounded border-gray-300" <?= $editavel ? '' : 'disabled' ?>>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <input type="email" name="remetentes[<?= $dep ?>][email]" maxlength="190" class="<?= $emCampo ?>"
                                       aria-label="<?= educamail_e($rotulo) ?>: e-mail do remetente"
                                       value="<?= educamail_e($r['email'] ?? '') ?>"
                                       placeholder="<?= $modalidade === 'compartilhado' ? educamail_e($p['endereco_compartilhado'] ?? '') : ($modalidade === 'dominio_proprio' ? $dep . '@' . educamail_e($config['dominio']) : '') ?>"
                                       <?= $modalidade === 'compartilhado' || !$editavel ? 'disabled' : '' ?>>
                            </td>
                            <td class="px-4 py-3">
                                <input name="remetentes[<?= $dep ?>][nome]" maxlength="120" class="<?= $emCampo ?>" aria-label="<?= educamail_e($rotulo) ?>: nome exibido"
                                       value="<?= educamail_e($r['nome'] ?? '') ?>" <?= $editavel ? '' : 'disabled' ?>>
                            </td>
                            <td class="px-4 py-3">
                                <input type="email" name="remetentes[<?= $dep ?>][reply_to]" maxlength="190" class="<?= $emCampo ?>" aria-label="<?= educamail_e($rotulo) ?>: responder para"
                                       value="<?= educamail_e($r['reply_to'] ?? '') ?>" <?= $editavel ? '' : 'disabled' ?>>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($editavel && $modalidade !== ''): ?>
                <div class="flex justify-end mt-4">
                    <button type="submit" class="<?= $emBotao ?>"><i class="fa-solid fa-floppy-disk mr-2" aria-hidden="true"></i>Salvar remetentes</button>
                </div>
            <?php elseif ($modalidade === ''): ?>
                <p class="text-sm text-gray-500 mt-4">Escolha a modalidade antes de definir os remetentes.</p>
            <?php endif; ?>
        </form>
    </section>

    <section class="<?= $secao ?>" aria-labelledby="em-teste">
        <div class="<?= $faixa ?>">
            <div>
                <p id="em-teste" class="text-sm font-semibold text-gray-900">3. Teste e ativação</p>
                <p class="text-sm text-gray-500 mt-0.5">O teste usa a fila real e o remetente Geral. A ativação exige um teste aceito pelo provedor.</p>
            </div>
        </div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-6">
            <?php if ($editavel && in_array($config['estado'], ['pronto_teste', 'ativo'], true)): ?>
                <form method="post" action="<?= URL ?>/admin/educamail/teste">
                    <?= $emToken ?>
                    <label class="<?= $emLabel ?>" for="em-destino">Enviar teste para</label>
                    <input id="em-destino" type="email" name="destino" required maxlength="190" class="<?= $emCampo ?>" value="<?= educamail_e($email_usuario) ?>">
                    <p class="text-xs text-gray-500 mt-1">Use um endereço controlado pela escola. Nunca um responsável ou aluno.</p>
                    <button type="submit" class="<?= $emBotaoSecundario ?> mt-4"><i class="fa-solid fa-paper-plane mr-2 text-gray-500" aria-hidden="true"></i>Enviar teste</button>
                </form>
            <?php else: ?>
                <p class="text-sm text-gray-600">O teste fica disponível quando a configuração estiver “Pronto para teste”.</p>
            <?php endif; ?>
            <div class="flex flex-col items-start gap-3">
                <?php if ($editavel && $config['estado'] === 'pronto_teste' && (int) $config['ultimo_teste_ok'] === 1): ?>
                    <form method="post" action="<?= URL ?>/admin/educamail/ativar" onsubmit="return confirm('Ativar o EducaMail? A partir de agora os e-mails da escola sairão por esta configuração.');">
                        <?= $emToken ?>
                        <button type="submit" class="<?= $emBotao ?>"><i class="fa-solid fa-power-off mr-2" aria-hidden="true"></i>Ativar EducaMail</button>
                    </form>
                <?php elseif ($config['estado'] === 'ativo' && $pode_alterar): ?>
                    <p class="text-sm text-gray-700">Ativo desde <?= educamail_data($config['ativado_em']) ?>.</p>
                    <form method="post" action="<?= URL ?>/admin/educamail/desativar" onsubmit="return confirm('Desativar o EducaMail? Novos e-mails voltam ao envio anterior da escola.');">
                        <?= $emToken ?>
                        <button type="submit" class="<?= $emBotaoPerigo ?>"><i class="fa-solid fa-ban mr-2" aria-hidden="true"></i>Desativar</button>
                    </form>
                <?php else: ?>
                    <p class="text-sm text-gray-600">Ativação disponível após um teste aceito.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>
