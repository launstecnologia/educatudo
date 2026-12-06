<?php
/**
 * Aba Régua de cobrança: quantos dias antes do vencimento enviar lembrete e boleto,
 * e quantos dias depois enviar a cobrança, por canal.
 *
 * @var array  $config
 * @var array  $tipos
 * @var array  $canais
 * @var array  $etapas
 * @var array  $canais_status
 * @var bool   $regua_ok
 * @var string $csrf_token
 * @var callable $h
 */
$etapasPorTipo = [];
foreach ($etapas as $etapa) {
    $etapasPorTipo[(string) $etapa['tipo']][] = $etapa;
}
$reguaLigada = !empty($config['regua_ativa']);
$indice = 0;

/** Linha de etapa (usada nas etapas salvas e no template que o JS clona). */
$linhaEtapa = static function (string $tipo, string $i, array $etapa, array $tipos, array $canais, callable $h): void {
    $sentido = $tipos[$tipo]['sentido'];
    $min = (int) $tipos[$tipo]['dias_min'];
    $max = (int) $tipos[$tipo]['dias_max'];
    ?>
    <div class="fin-etapa-linha flex flex-wrap items-center gap-4 rounded-lg border border-gray-200 bg-white px-4 py-3" data-etapa>
        <input type="hidden" name="etapas[<?= $h($i) ?>][id]" value="<?= $h((int) ($etapa['id'] ?? 0)) ?>">
        <input type="hidden" name="etapas[<?= $h($i) ?>][tipo]" value="<?= $h($tipo) ?>">

        <div class="flex items-center gap-2">
            <input type="number" name="etapas[<?= $h($i) ?>][dias]" min="<?= $min ?>" max="<?= $max ?>"
                   value="<?= $h((int) ($etapa['dias'] ?? $min)) ?>" class="fin-campo" data-etapa-dias
                   aria-label="Dias <?= $sentido === 'antes' ? 'antes' : 'depois' ?> do vencimento">
            <span class="text-sm text-gray-700" data-etapa-legenda data-sentido="<?= $h($sentido) ?>"></span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <?php foreach (['whatsapp' => 'usa_whatsapp', 'sms' => 'usa_sms', 'email' => 'usa_email'] as $canal => $campo): ?>
                <label class="fin-canal fin-canal-<?= $h($canal) ?>">
                    <input type="checkbox" name="etapas[<?= $h($i) ?>][<?= $h($campo) ?>]" value="1" data-etapa-canal="<?= $h($canal) ?>"
                           <?= !empty($etapa[$campo]) ? 'checked' : '' ?>>
                    <span class="fin-canal-corpo"><i class="<?= $h($canais[$canal]['icone']) ?>"></i><?= $h($canais[$canal]['rotulo']) ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="flex items-center gap-4 ml-auto">
            <label class="lx-flag <?= !empty($etapa['ativo']) ? 'is-on' : '' ?>">
                <input type="checkbox" name="etapas[<?= $h($i) ?>][ativo]" value="1" data-etapa-ativa <?= !empty($etapa['ativo']) ? 'checked' : '' ?>>
                <span class="lx-switch" aria-hidden="true"></span>
                <span>Ativa</span>
            </label>
            <button type="button" data-remover-etapa title="Remover etapa" aria-label="Remover etapa"
                    class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 bg-white text-gray-500 hover:bg-red-50 hover:text-red-600 transition-colors">
                <i class="fa-solid fa-trash"></i>
            </button>
        </div>
    </div>
    <?php
};
?>

<?php if (!$regua_ok): ?>
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
        <i class="fa-solid fa-triangle-exclamation mr-2"></i>
        A régua ainda não está disponível nesta escola: falta aplicar a migration
        <strong>2026_12_06_financeiro_regua_mensagens</strong> em Master &gt; Migrations.
    </div>
<?php endif; ?>

<form method="POST" action="<?= URL ?>/admin/finance/settings" class="w-full space-y-6" data-regua>
    <input type="hidden" name="_token" value="<?= $h($csrf_token) ?>">
    <input type="hidden" name="aba" value="regua">

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div>
                <p class="text-sm font-semibold text-gray-900">Envio automático de mensagens</p>
                <p class="text-sm text-gray-500 mt-0.5">Todo dia, o sistema envia aos responsáveis as mensagens das etapas abaixo. A mesma etapa não é enviada duas vezes para a mesma parcela.</p>
            </div>
            <label class="lx-flag <?= $reguaLigada ? 'is-on' : '' ?>">
                <input type="checkbox" name="regua_ativa" value="1" <?= $reguaLigada ? 'checked' : '' ?>>
                <span class="lx-switch" aria-hidden="true"></span>
                <span>Régua ligada</span>
            </label>
        </div>
        <div class="p-5 space-y-3 text-sm text-gray-600">
            <p><i class="fa-solid fa-circle-info text-blue-500 mr-2"></i>Os textos de cada mensagem ficam na aba
                <a class="font-medium text-gray-900 underline" href="<?= URL ?>/admin/finance/settings?aba=mensagens">Mensagens</a>.</p>
<ul class="space-y-2" data-canais-status>
                <?php
                $linhasCanais = [
                    'whatsapp' => ['WhatsApp', 'fa-brands fa-whatsapp', 'Conecte o número em <a class="underline font-medium" href="' . URL . '/admin/educaconnect/configuracao">EducaConnect &gt; Configuração</a>.'],
                    'sms'      => ['SMS', 'fa-solid fa-comment-sms', 'Peça ao suporte para configurar a KingSMS no servidor.'],
                    'email'    => ['E-mail', 'fa-solid fa-envelope', ''],
                ];
                foreach ($linhasCanais as $chaveCanal => [$rotuloCanal, $iconeCanal, $ajudaCanal]):
                    $st = $canais_status[$chaveCanal] ?? ['pronto' => false, 'detalhe' => 'Status indisponível.'];
                ?>
                    <li class="flex flex-wrap items-center gap-2 rounded-lg border px-3 py-2 <?= $st['pronto'] ? 'border-green-200 bg-green-50 text-green-800' : 'border-amber-200 bg-amber-50 text-amber-800' ?>">
                        <i class="<?= $h($iconeCanal) ?>"></i>
                        <strong><?= $h($rotuloCanal) ?>:</strong>
                        <span><?= $h($st['detalhe']) ?></span>
                        <?php if (!$st['pronto'] && $ajudaCanal !== ''): ?><span><?= $ajudaCanal ?></span><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <?php foreach ($tipos as $tipo => $info): ?>
        <?php $antes = $info['sentido'] === 'antes'; ?>
        <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden" data-regua-tipo="<?= $h($tipo) ?>">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full <?= $antes ? 'bg-blue-100 text-blue-700' : 'bg-red-100 text-red-700' ?>">
                        <i class="fa-solid <?= $tipo === 'lembrete' ? 'fa-bell' : ($tipo === 'boleto' ? 'fa-barcode' : 'fa-triangle-exclamation') ?>"></i>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-gray-900"><?= $h($info['rotulo']) ?></p>
                        <p class="text-sm text-gray-500 mt-0.5">
                            <?= $antes
                                ? 'Enviado quantos dias antes do vencimento (0 = no próprio dia).'
                                : 'Enviado quantos dias depois do vencimento, enquanto a parcela não for paga.' ?>
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <a href="<?= URL ?>/admin/finance/settings?aba=mensagens&tipo=<?= $h($tipo) ?>"
                       class="inline-flex items-center justify-center px-3 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                        <i class="fa-solid fa-pen mr-2"></i>Editar textos
                    </a>
                    <button type="button" data-adicionar-etapa="<?= $h($tipo) ?>"
                            class="inline-flex items-center justify-center px-3 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                        <i class="fa-solid fa-plus mr-2"></i>Adicionar etapa
                    </button>
                </div>
            </div>
            <div class="p-5 space-y-3" data-etapas-lista>
                <?php foreach ($etapasPorTipo[$tipo] ?? [] as $etapa): ?>
                    <?php $linhaEtapa($tipo, (string) $indice++, $etapa, $tipos, $canais, $h); ?>
                <?php endforeach; ?>
                <p class="text-sm text-gray-500" data-etapas-vazio <?= empty($etapasPorTipo[$tipo]) ? '' : 'hidden' ?>>
                    Nenhuma etapa. Clique em “Adicionar etapa” para começar a enviar este tipo de mensagem.
                </p>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
            <p class="text-sm font-semibold text-gray-900">Linha do tempo</p>
            <p class="text-sm text-gray-500 mt-0.5">Resumo do que será enviado ao redor do vencimento, com as etapas ativas.</p>
        </div>
        <div class="p-5">
            <ol class="space-y-2" data-linha-do-tempo></ol>
        </div>
        <div class="px-5 py-4 bg-gray-50/70 border-t border-gray-200 flex justify-end">
            <button type="submit" class="inline-flex items-center justify-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm"
                    <?= $regua_ok ? '' : 'disabled' ?>>
                <i class="fa-solid fa-check mr-2"></i>Salvar régua
            </button>
        </div>
    </div>

    <template id="fin-template-etapa">
        <?php foreach ($tipos as $tipo => $info): ?>
            <div data-template-tipo="<?= $h($tipo) ?>">
                <?php $linhaEtapa($tipo, '__I__', ['id' => 0, 'dias' => $tipo === 'cobranca' ? 1 : ($tipo === 'boleto' ? 3 : 1), 'usa_whatsapp' => 1, 'usa_sms' => 0, 'usa_email' => 1, 'ativo' => 1], $tipos, $canais, $h); ?>
            </div>
        <?php endforeach; ?>
    </template>
    <input type="hidden" data-proximo-indice value="<?= $h($indice) ?>">
</form>
