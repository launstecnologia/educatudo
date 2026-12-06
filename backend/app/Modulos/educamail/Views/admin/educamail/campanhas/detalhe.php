<?php
use App\Modulos\EducaMail\Services\CampanhaService;
use App\Modulos\EducaMail\Suporte\Catalogo;

$c = $campanha;
$estado = (string) $c['estado'];
$id = (int) $c['id'];
$em_subtitulo = 'Assunto: ' . $c['assunto'];
$em_icone = 'fa-solid fa-envelope-open-text';
$em_acoes = '<a href="' . URL . '/admin/educamail/campanhas" class="text-gray-600 hover:text-gray-900">← Voltar</a>';
include dirname(__DIR__) . '/_cabecalho.php';
$secao = 'rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden';
$faixa = 'flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4';
$acaoUrl = URL . '/admin/educamail/campanhas/' . $id . '/acao';
$publicosRotulo = implode(', ', array_map(static fn($p) => CampanhaService::PUBLICOS[$p] ?? $p, (array) ($segmento['publicos'] ?? [])));
$motivosExclusao = ['sem_consentimento' => 'Sem consentimento', 'descadastro' => 'Descadastrados', 'email_invalido' => 'E-mail inválido', 'cancelado' => 'Cancelados', 'manual' => 'Supressão manual',
    'hard_bounce' => 'Bounce permanente', 'soft_bounce' => 'Bounce temporário', 'reclamacao' => 'Marcaram como spam', 'pendente' => 'Ainda não enfileirados'];
?>
<div class="space-y-6">
    <section class="<?= $secao ?>">
        <div class="<?= $faixa ?>">
            <div class="flex items-center gap-3"><?= educamail_badge_campanha($estado) ?>
                <span class="text-sm text-gray-600"><?= educamail_e(Catalogo::DEPARTAMENTOS[$c['departamento']] ?? $c['departamento']) ?> · <?= educamail_e(Catalogo::BASES_LEGAIS[$c['base_legal']] ?? $c['base_legal']) ?></span>
            </div>
            <div class="flex flex-wrap gap-3">
                <?php if ($pode_alterar && in_array($estado, ['rascunho', 'aguardando_aprovacao'], true)): ?>
                    <a href="<?= URL ?>/admin/educamail/campanhas/<?= $id ?>/editar" class="<?= $emBotaoSecundario ?>"><i class="fa-solid fa-pen mr-2 text-gray-500" aria-hidden="true"></i>Editar</a>
                <?php endif; ?>
                <?php if ($pode_alterar && $estado === 'rascunho'): ?>
                    <form method="post" action="<?= $acaoUrl ?>"><?= $emToken ?><input type="hidden" name="acao" value="solicitar">
                        <button type="submit" class="<?= $emBotao ?>"><i class="fa-solid fa-user-check mr-2" aria-hidden="true"></i>Enviar para aprovação</button></form>
                <?php endif; ?>
                <?php if ($pode_aprovar && $estado === 'aguardando_aprovacao'): ?>
                    <form method="post" action="<?= URL ?>/admin/educamail/aprovacoes/<?= $id ?>" onsubmit="return confirm('Aprovar esta campanha para envio?');"><?= $emToken ?>
                        <button type="submit" class="<?= $emBotao ?>"><i class="fa-solid fa-check mr-2" aria-hidden="true"></i>Aprovar</button></form>
                <?php endif; ?>
                <?php if ($pode_alterar && in_array($estado, ['enviando', 'agendada'], true)): ?>
                    <form method="post" action="<?= $acaoUrl ?>" onsubmit="return confirm('Pausar? Mensagens ainda não enviadas saem da fila.');"><?= $emToken ?><input type="hidden" name="acao" value="pausar">
                        <button type="submit" class="<?= $emBotaoSecundario ?>"><i class="fa-solid fa-pause mr-2 text-gray-500" aria-hidden="true"></i>Pausar</button></form>
                <?php endif; ?>
                <?php if ($pode_alterar && $estado === 'pausada'): ?>
                    <form method="post" action="<?= $acaoUrl ?>"><?= $emToken ?><input type="hidden" name="acao" value="retomar">
                        <button type="submit" class="<?= $emBotao ?>"><i class="fa-solid fa-play mr-2" aria-hidden="true"></i>Retomar</button></form>
                <?php endif; ?>
                <?php if ($pode_alterar && !in_array($estado, ['concluida', 'cancelada'], true)): ?>
                    <form method="post" action="<?= $acaoUrl ?>" onsubmit="return confirm('Cancelar a campanha? Esta ação não pode ser desfeita.');"><?= $emToken ?><input type="hidden" name="acao" value="cancelar">
                        <button type="submit" class="<?= $emBotaoPerigo ?>"><i class="fa-solid fa-ban mr-2" aria-hidden="true"></i>Cancelar</button></form>
                <?php endif; ?>
            </div>
        </div>
        <dl class="p-5 grid grid-cols-1 md:grid-cols-4 gap-6 text-sm">
            <div><dt class="text-gray-500">Público</dt><dd class="text-gray-900 mt-0.5"><?= educamail_e($publicosRotulo ?: '—') ?><?= !empty($segmento['turmas']) ? ' · ' . count($segmento['turmas']) . ' turma(s)' : '' ?></dd></div>
            <div><dt class="text-gray-500">Agendada para</dt><dd class="text-gray-900 mt-0.5"><?= educamail_data($c['agendada_para']) ?> <span class="text-gray-500">(<?= educamail_e($c['fuso']) ?>)</span></dd></div>
            <div><dt class="text-gray-500">Aprovada em</dt><dd class="text-gray-900 mt-0.5"><?= educamail_data($c['aprovado_em']) ?></dd></div>
            <div><dt class="text-gray-500">Destinatários / enfileirados</dt><dd class="text-gray-900 mt-0.5"><?= (int) $c['total_destinatarios'] ?> / <?= (int) $c['total_enfileirados'] ?></dd></div>
        </dl>
    </section>

    <?php if ($previa || $erro_previa): ?>
        <section class="<?= $secao ?>">
            <div class="<?= $faixa ?>"><p class="text-sm font-semibold text-gray-900">Prévia do público (estimativa atual)</p></div>
            <div class="p-5 text-sm">
                <?php if ($erro_previa): ?>
                    <p class="text-red-700"><?= educamail_e($erro_previa) ?></p>
                <?php else: ?>
                    <p class="text-gray-900"><strong><?= (int) $previa['elegiveis'] ?></strong> de <?= (int) $previa['total'] ?> endereço(s) receberão.</p>
                    <?php if ($previa['excluidos']): ?>
                        <ul class="mt-2 text-gray-600 list-disc ml-5">
                            <?php foreach ($previa['excluidos'] as $motivo => $qtd): ?>
                                <li><?= educamail_e($motivosExclusao[$motivo] ?? str_replace('_', ' ', $motivo)) ?>: <?= (int) $qtd ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <p class="text-xs text-gray-500 mt-2">O público é congelado no início do envio.</p>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($pode_alterar && in_array($estado, ['rascunho', 'aguardando_aprovacao', 'aprovada', 'agendada'], true)): ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <section class="<?= $secao ?>">
                <div class="<?= $faixa ?>"><p class="text-sm font-semibold text-gray-900">Enviar teste</p></div>
                <form method="post" action="<?= $acaoUrl ?>" class="p-5">
                    <?= $emToken ?><input type="hidden" name="acao" value="teste">
                    <p class="text-sm text-gray-600">O teste vai para o seu e-mail de cadastro: <strong><?= educamail_e($email_usuario !== '' ? $email_usuario : 'não informado') ?></strong>.</p>
                    <button type="submit" class="<?= $emBotaoSecundario ?> mt-4"><i class="fa-solid fa-paper-plane mr-2 text-gray-500" aria-hidden="true"></i>Enviar teste</button>
                </form>
            </section>
            <section class="<?= $secao ?>">
                <div class="<?= $faixa ?>"><p class="text-sm font-semibold text-gray-900">Agendar envio</p></div>
                <?php if (in_array($estado, ['aprovada', 'agendada'], true)): ?>
                    <form method="post" action="<?= $acaoUrl ?>" class="p-5" onsubmit="return confirm('Confirmar o agendamento? A campanha será enviada ao público na data escolhida.');">
                        <?= $emToken ?><input type="hidden" name="acao" value="agendar">
                        <label class="<?= $emLabel ?>" for="c-quando">Data e hora (horário de Brasília)</label>
                        <input id="c-quando" type="datetime-local" name="agendada_para" required class="<?= $emCampo ?>"
                               value="<?= $c['agendada_para'] ? date('Y-m-d\TH:i', strtotime($c['agendada_para'])) : date('Y-m-d\TH:i', time() + 3600) ?>">
                        <button type="submit" class="<?= $emBotao ?> mt-4"><i class="fa-solid fa-calendar-check mr-2" aria-hidden="true"></i>Agendar</button>
                    </form>
                <?php else: ?>
                    <p class="p-5 text-sm text-gray-600">Disponível depois da aprovação.</p>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>

    <?php if ((int) $c['total_destinatarios'] > 0 || $relatorio['mensagens']): ?>
        <section class="<?= $secao ?>">
            <div class="<?= $faixa ?>">
                <p class="text-sm font-semibold text-gray-900">Relatório</p>
                <p class="text-xs text-gray-500">Aberturas e cliques não são registrados; “entregue” significa aceito pelo servidor do destinatário.</p>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-6 text-sm">
                <div>
                    <p class="font-medium text-gray-900 mb-2">Mensagens por situação</p>
                    <ul class="space-y-1">
                        <?php foreach ($relatorio['mensagens'] as $est => $qtd): ?>
                            <li class="flex items-center justify-between"><?= educamail_badge_mensagem((string) $est) ?><span class="text-gray-900 font-medium"><?= (int) $qtd ?></span></li>
                        <?php endforeach; ?>
                        <?php if (!$relatorio['mensagens']): ?><li class="text-gray-500">Nenhuma mensagem enfileirada ainda.</li><?php endif; ?>
                    </ul>
                </div>
                <div>
                    <p class="font-medium text-gray-900 mb-2">Destinatários excluídos ou pendentes</p>
                    <ul class="space-y-1">
                        <?php foreach ($relatorio['exclusoes'] as $motivo => $qtd): ?>
                            <li class="flex items-center justify-between text-gray-700"><span><?= educamail_e($motivosExclusao[$motivo] ?? str_replace('_', ' ', (string) $motivo)) ?></span><span class="font-medium"><?= (int) $qtd ?></span></li>
                        <?php endforeach; ?>
                        <?php if (!$relatorio['exclusoes']): ?><li class="text-gray-500">Nenhum.</li><?php endif; ?>
                        <?php if (!empty($relatorio['sinais']['unsubscribe'])): ?>
                            <li class="flex items-center justify-between text-gray-700"><span>Descadastros após o envio</span><span class="font-medium"><?= (int) $relatorio['sinais']['unsubscribe'] ?></span></li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </section>
    <?php endif; ?>
</div>
