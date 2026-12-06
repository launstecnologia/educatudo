<?php
$modelos = is_array($modelos ?? null) ? $modelos : [];
$conversa = (int) ($conversa ?? 0);
$csrf_token = (string) ($csrf_token ?? '');
$campo = 'w-full px-4 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-purple-500 focus:border-transparent';

$page_header_title = 'Templates aprovados';
$page_header_subtitle = 'Envie um template oficial Meta com reserva de orçamento';
$page_header_icon = 'fa-solid fa-file-lines';
$page_header_back_url = URL . '/admin/educaconnect?conversa=' . $conversa;
$page_header_back_label = 'Voltar';
include \App\Core\ViewPaths::adminPartial('page_header_form.php');

$flash_message = (string) ($flash['message'] ?? '');
$flash_status = $flash_message === '' ? '' : ((($flash['type'] ?? '') === 'error') ? 'error' : 'success');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<section class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden w-full">
    <div class="border-b border-gray-200 bg-gray-50 px-5 py-4">
        <p class="text-sm font-semibold text-gray-900">Modelos elegíveis</p>
        <p class="text-sm text-gray-500 mt-0.5">Conversa #<?= $conversa ?></p>
    </div>
    <div class="p-5">
        <?php if (!$modelos): ?>
            <div class="py-10 text-center">
                <i class="fa-solid fa-file-circle-xmark text-4xl text-gray-300 mb-4" aria-hidden="true"></i>
                <p class="text-gray-700 font-medium">Nenhum template de texto elegível</p>
                <p class="text-sm text-gray-500 mt-2">Não há modelos aprovados disponíveis para este número.</p>
            </div>
        <?php else: ?>
            <div class="space-y-6">
                <?php foreach ($modelos as $modelo): ?>
                    <form method="post" action="<?= URL ?>/admin/educaconnect/enviar/modelos"
                          class="rounded-xl border border-gray-200 overflow-hidden">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                        <input type="hidden" name="conversa" value="<?= $conversa ?>">
                        <input type="hidden" name="chave" value="<?= bin2hex(random_bytes(16)) ?>">
                        <input type="hidden" name="nome" value="<?= htmlspecialchars((string) $modelo['nome']) ?>">
                        <input type="hidden" name="idioma" value="<?= htmlspecialchars((string) $modelo['idioma']) ?>">
                        <div class="bg-gray-50 px-5 py-4 border-b border-gray-200">
                            <p class="text-sm font-semibold text-gray-900">
                                <?= htmlspecialchars((string) $modelo['nome']) ?>
                                · <?= htmlspecialchars((string) $modelo['idioma']) ?>
                            </p>
                            <p class="text-xs text-gray-500 mt-1"><?= htmlspecialchars((string) $modelo['categoria']) ?></p>
                        </div>
                        <div class="p-5 space-y-4">
                            <p class="text-sm text-gray-700 whitespace-pre-wrap"><?= htmlspecialchars((string) $modelo['texto']) ?></p>
                            <?php if ((int) $modelo['quantidade'] > 0): ?>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <?php for ($i = 1; $i <= (int) $modelo['quantidade']; ++$i): ?>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Parâmetro <?= $i ?> <span class="text-red-500">*</span></label>
                                            <input name="parametros[]" required maxlength="1024" class="<?= $campo ?>">
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            <?php endif; ?>
                            <div class="flex justify-end">
                                <button type="submit"
                                        class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                                    <i class="fa-solid fa-paper-plane mr-2" aria-hidden="true"></i>
                                    Reservar orçamento e enviar
                                </button>
                            </div>
                        </div>
                    </form>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
