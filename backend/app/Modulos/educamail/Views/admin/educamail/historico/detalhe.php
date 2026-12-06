<?php
use App\Modulos\EducaMail\Suporte\Catalogo;

$m = $mensagem;
$em_subtitulo = $m['assunto'];
$em_acoes = '<a href="' . URL . '/admin/educamail/historico" class="text-gray-600 hover:text-gray-900">← Voltar</a>';
include dirname(__DIR__) . '/_cabecalho.php';
$podeReprocessar = $pode_reprocessar && (in_array($m['estado'], ['failed', 'deferred', 'unknown'], true) || (int) $m['na_dlq'] === 1);
$podeCancelar = $pode_reprocessar && in_array($m['estado'], ['queued', 'deferred'], true);
$secao = 'rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden';
$faixa = 'flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4';
?>
<div class="space-y-6">
    <section class="<?= $secao ?>">
        <div class="<?= $faixa ?>">
            <div class="flex items-center gap-2"><?= educamail_badge_mensagem($m['estado']) ?><?= (int) $m['na_dlq'] === 1 ? educamail_badge('erro', 'Falha definitiva (DLQ)') : '' ?></div>
            <div class="flex flex-wrap gap-3">
                <?php if ($podeReprocessar): ?>
                    <form method="post" action="<?= URL ?>/admin/educamail/fila/<?= (int) $m['id'] ?>/reprocessar"
                          onsubmit="return confirm('<?= $m['estado'] === 'unknown' ? 'O provedor pode ter recebido esta mensagem. Reenviar pode gerar duplicidade. Continuar?' : 'Devolver esta mensagem à fila?' ?>');">
                        <?= $emToken ?>
                        <?php if ($m['estado'] === 'unknown'): ?><input type="hidden" name="aceito_duplicidade" value="1"><?php endif; ?>
                        <button type="submit" class="<?= $emBotaoSecundario ?>"><i class="fa-solid fa-rotate-right mr-2 text-gray-500" aria-hidden="true"></i>Reprocessar</button>
                    </form>
                <?php endif; ?>
                <?php if ($podeCancelar): ?>
                    <form method="post" action="<?= URL ?>/admin/educamail/fila/<?= (int) $m['id'] ?>/cancelar" onsubmit="return confirm('Cancelar este envio?');">
                        <?= $emToken ?>
                        <button type="submit" class="<?= $emBotaoPerigo ?>"><i class="fa-solid fa-ban mr-2" aria-hidden="true"></i>Cancelar envio</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <dl class="p-5 grid grid-cols-1 md:grid-cols-3 gap-x-6 gap-y-4 text-sm">
            <div><dt class="text-gray-500">Origem</dt><dd class="text-gray-900 mt-0.5"><?= educamail_e($m['origem_modulo'] . ' / ' . $m['evento']) ?></dd></div>
            <div><dt class="text-gray-500">Categoria</dt><dd class="text-gray-900 mt-0.5"><?= educamail_e(ucfirst($m['categoria'])) ?> · prioridade <?= (int) $m['prioridade'] ?></dd></div>
            <div><dt class="text-gray-500">Departamento</dt><dd class="text-gray-900 mt-0.5"><?= educamail_e(Catalogo::DEPARTAMENTOS[$m['departamento']] ?? $m['departamento']) ?></dd></div>
            <div><dt class="text-gray-500">Remetente</dt><dd class="text-gray-900 mt-0.5 break-all"><?= educamail_e(trim(($m['remetente_nome'] ?? '') . ' <' . ($m['remetente_email'] ?? '—') . '>')) ?></dd></div>
            <div><dt class="text-gray-500">Provedor</dt><dd class="text-gray-900 mt-0.5"><?= educamail_e($m['provedor'] ?? '—') ?></dd></div>
            <div><dt class="text-gray-500">Tentativas</dt><dd class="text-gray-900 mt-0.5"><?= (int) $m['tentativas'] ?> de <?= (int) $m['max_tentativas'] ?></dd></div>
            <div><dt class="text-gray-500">Criada em</dt><dd class="text-gray-900 mt-0.5"><?= educamail_data($m['criado_em']) ?></dd></div>
            <div><dt class="text-gray-500">Submetida em</dt><dd class="text-gray-900 mt-0.5"><?= educamail_data($m['submetido_em']) ?></dd></div>
            <div><dt class="text-gray-500"><?= $m['expira_em'] ? 'Expira em' : 'Próxima tentativa' ?></dt><dd class="text-gray-900 mt-0.5"><?= educamail_data($m['expira_em'] ?: $m['disponivel_em']) ?></dd></div>
            <div class="md:col-span-3"><dt class="text-gray-500">Message-ID</dt><dd class="text-gray-900 mt-0.5 font-mono text-xs break-all"><?= educamail_e($m['message_id_header'] ?? '—') ?></dd></div>
            <?php if ($m['erro_sanitizado']): ?>
                <div class="md:col-span-3"><dt class="text-gray-500">Último erro</dt><dd class="text-red-700 mt-0.5 break-words"><?= educamail_e($m['erro_sanitizado']) ?></dd></div>
            <?php endif; ?>
        </dl>
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <section class="<?= $secao ?>">
            <div class="<?= $faixa ?>"><p class="text-sm font-semibold text-gray-900">Destinatários e anexos</p></div>
            <ul class="divide-y divide-gray-100">
                <?php foreach ($m['destinatarios'] as $d): ?>
                    <li class="px-5 py-3 flex items-center justify-between text-sm">
                        <span class="text-gray-900"><?= educamail_e(\App\Modulos\EducaMail\Suporte\Sanitizador::mascararEmail($d['email'])) ?></span>
                        <?= educamail_badge_mensagem($d['estado']) ?>
                    </li>
                <?php endforeach; ?>
                <?php foreach ($m['anexos'] as $a): ?>
                    <li class="px-5 py-3 text-sm text-gray-700"><i class="fa-solid fa-paperclip mr-2 text-gray-400" aria-hidden="true"></i><?= educamail_e($a['nome']) ?> (<?= educamail_e($a['mime']) ?>, <?= number_format((int) $a['tamanho'] / 1024, 0, ',', '.') ?> KB)</li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="<?= $secao ?>">
            <div class="<?= $faixa ?>"><p class="text-sm font-semibold text-gray-900">Linha do tempo</p></div>
            <ol class="divide-y divide-gray-100">
                <?php if (!$m['eventos']): ?><li class="px-5 py-6 text-sm text-gray-500">Sem eventos registrados.</li><?php endif; ?>
                <?php foreach ($m['eventos'] as $e): ?>
                    <li class="px-5 py-3 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <span class="font-medium text-gray-900"><?= educamail_e(Catalogo::ESTADOS_MENSAGEM[$e['tipo']] ?? $e['tipo']) ?></span>
                            <span class="text-gray-500 whitespace-nowrap"><?= educamail_data($e['ocorrido_em']) ?></span>
                        </div>
                        <p class="text-gray-600 mt-0.5 break-words"><?= educamail_e($e['origem']) ?><?= $e['detalhe'] ? ' — ' . educamail_e($e['detalhe']) : '' ?></p>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    </div>
</div>
