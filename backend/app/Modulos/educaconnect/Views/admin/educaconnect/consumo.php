<?php
$orcamento = is_array($orcamento ?? null) ? $orcamento : ['teto' => '0'];
$tarifas = is_array($tarifas ?? null) ? $tarifas : [];
$reservas = is_array($reservas ?? null) ? $reservas : [];
$csrf_token = (string) ($csrf_token ?? '');
$campo = 'w-full px-4 py-2 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-purple-500 focus:border-transparent';

$rotuloReserva = static function (string $estado): array {
    return match ($estado) {
        'reservado' => ['Reservado', 'bg-amber-100 text-amber-800'],
        'observado' => ['Observado', 'bg-blue-100 text-blue-800'],
        'conciliado' => ['Conciliado', 'bg-green-100 text-green-800'],
        'liberado' => ['Liberado', 'bg-slate-100 text-slate-700'],
        default => [ucfirst($estado), 'bg-slate-100 text-slate-700'],
    };
};

$page_header_title = 'Consumo e orçamento';
$page_header_subtitle = 'Teto mensal, tarifas e conciliação das mensagens do WhatsApp';
$page_header_icon = 'fa-solid fa-chart-pie';
$page_header_back_url = URL . '/admin/educaconnect';
$page_header_back_label = 'Voltar';
include \App\Core\ViewPaths::adminPartial('page_header_form.php');

$flash_message = (string) ($flash['message'] ?? '');
$flash_status = $flash_message === '' ? '' : ((($flash['type'] ?? '') === 'error') ? 'error' : 'success');
include \App\Core\ViewPaths::adminPartial('flash_message.php');
?>

<div class="space-y-6">
    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">1</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Orçamento mensal</p>
                    <p class="text-sm text-gray-500 mt-0.5">Defina o teto em reais para o WhatsApp</p>
                </div>
            </div>
        </div>
        <div class="p-5">
            <form method="post" action="<?= URL ?>/admin/educaconnect/custos/salvar" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="acao" value="orcamento">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="ec-teto">Teto em reais <span class="text-red-500">*</span></label>
                    <input id="ec-teto" class="<?= $campo ?>" name="valor" value="<?= htmlspecialchars((string) ($orcamento['teto'] ?? '0')) ?>" required>
                </div>
                <div class="flex items-end justify-end md:justify-start">
                    <button type="submit"
                            class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                        <i class="fa-solid fa-floppy-disk mr-2" aria-hidden="true"></i>
                        Salvar teto
                    </button>
                </div>
            </form>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">2</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Tarifa por mensagem entregue</p>
                    <p class="text-sm text-gray-500 mt-0.5">Publique o preço vigente por país e categoria</p>
                </div>
            </div>
        </div>
        <div class="p-5 space-y-6">
            <form method="post" action="<?= URL ?>/admin/educaconnect/custos/salvar" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="acao" value="tarifa">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="ec-mercado">País de destino (ISO) <span class="text-red-500">*</span></label>
                    <input id="ec-mercado" name="mercado" maxlength="2" required class="<?= $campo ?>" placeholder="BR">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="ec-categoria">Categoria <span class="text-red-500">*</span></label>
                    <select id="ec-categoria" name="categoria" class="<?= $campo ?>">
                        <option value="utility">utility</option>
                        <option value="marketing">marketing</option>
                        <option value="authentication">authentication</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="ec-preco">Preço em reais <span class="text-red-500">*</span></label>
                    <input id="ec-preco" name="valor" required class="<?= $campo ?>">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="ec-vigencia">Início da vigência <span class="text-red-500">*</span></label>
                    <input id="ec-vigencia" type="date" name="vigencia" required class="<?= $campo ?>">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="ec-fonte">Fonte da tarifa <span class="text-red-500">*</span></label>
                    <input id="ec-fonte" type="url" name="fonte" required class="<?= $campo ?>" placeholder="https://...">
                </div>
                <div class="md:col-span-2 flex justify-end">
                    <button type="submit"
                            class="inline-flex items-center px-4 py-2.5 bg-primary text-primary rounded-lg text-sm font-semibold hover:opacity-90 transition-colors shadow-sm">
                        <i class="fa-solid fa-plus mr-2" aria-hidden="true"></i>
                        Publicar tarifa
                    </button>
                </div>
            </form>

            <?php if ($tarifas): ?>
                <div class="overflow-x-auto border border-gray-200 rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">País</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Categoria</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Vigência</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Preço</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-100">
                            <?php foreach ($tarifas as $t): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 text-sm text-gray-900"><?= htmlspecialchars((string) $t['mercado']) ?></td>
                                    <td class="px-4 py-3 text-sm text-gray-700"><?= htmlspecialchars((string) $t['categoria']) ?></td>
                                    <td class="px-4 py-3 text-sm text-gray-700"><?= htmlspecialchars((string) $t['vigencia']) ?></td>
                                    <td class="px-4 py-3 text-sm font-medium text-gray-900">
                                        <?= htmlspecialchars((string) $t['preco']) ?> <?= htmlspecialchars((string) $t['moeda']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-sm text-gray-500">Nenhuma tarifa publicada ainda.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white shadow-sm w-full overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white">3</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Conciliação por mensagem</p>
                    <p class="text-sm text-gray-500 mt-0.5">Confirme o valor cobrado na fatura</p>
                </div>
            </div>
        </div>
        <div class="p-5">
            <?php if (!$reservas): ?>
                <div class="py-10 text-center">
                    <i class="fa-solid fa-inbox text-4xl text-gray-300 mb-4" aria-hidden="true"></i>
                    <p class="text-gray-700 font-medium">Nenhuma reserva registrada</p>
                    <p class="text-sm text-gray-500 mt-2">As reservas aparecem quando templates oficiais são enviados.</p>
                </div>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($reservas as $r):
                        [$textoEstado, $classeEstado] = $rotuloReserva((string) $r['estado']);
                        ?>
                        <div class="rounded-lg border border-gray-200 p-4">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-gray-900">Mensagem #<?= (int) $r['mensagem_id'] ?></p>
                                    <p class="text-sm text-gray-500 mt-1">
                                        Estimado R$ <?= htmlspecialchars((string) $r['estimado']) ?>
                                        · Conciliado <?= htmlspecialchars((string) ($r['conciliado'] ?? 'pendente')) ?>
                                    </p>
                                </div>
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $classeEstado ?>">
                                    <?= htmlspecialchars($textoEstado) ?>
                                </span>
                            </div>
                            <?php if (in_array($r['estado'], ['observado', 'reservado'], true)): ?>
                                <form method="post" action="<?= URL ?>/admin/educaconnect/custos/salvar"
                                      class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4 pt-4 border-t border-gray-100">
                                    <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                    <input type="hidden" name="acao" value="conciliar">
                                    <input type="hidden" name="mensagem" value="<?= (int) $r['mensagem_id'] ?>">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Referência da fatura <span class="text-red-500">*</span></label>
                                        <input name="fatura" required maxlength="120" class="<?= $campo ?>">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Valor em reais <span class="text-red-500">*</span></label>
                                        <input name="valor" required class="<?= $campo ?>">
                                    </div>
                                    <div class="md:col-span-2 flex justify-end">
                                        <button type="submit"
                                                class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                                            <i class="fa-solid fa-scale-balanced mr-2 text-gray-500" aria-hidden="true"></i>
                                            Conciliar
                                        </button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>
