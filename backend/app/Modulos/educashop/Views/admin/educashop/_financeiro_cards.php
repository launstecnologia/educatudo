<?php
$resumo = $resumo_financeiro ?? [];
$fmt = static function (int $centavos): string {
    return 'R$ ' . number_format($centavos / 100, 2, ',', '.');
};
$recebido = (int) ($resumo['recebido_centavos'] ?? 0);
$pendente = (int) ($resumo['pendente_centavos'] ?? 0);
$qtdPago = (int) ($resumo['qtd_pago'] ?? 0);
$qtdPendente = (int) ($resumo['qtd_pendente'] ?? 0);
$ticket = (int) ($resumo['ticket_medio_centavos'] ?? 0);
$cancelado = (int) ($resumo['cancelado_centavos'] ?? 0);
$qtdCancelado = (int) ($resumo['qtd_cancelado'] ?? 0);
?>
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 shadow-sm">
        <div class="flex items-start justify-between gap-3">
            <p class="text-sm font-semibold text-emerald-900">Recebido</p>
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-600 text-white shadow-sm">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
            </span>
        </div>
        <p class="mt-3 text-2xl font-bold text-emerald-950"><?= htmlspecialchars($fmt($recebido)) ?></p>
        <p class="mt-1 text-sm text-emerald-800"><?= $qtdPago ?> pedido(s) pago(s)</p>
    </div>

    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 shadow-sm">
        <div class="flex items-start justify-between gap-3">
            <p class="text-sm font-semibold text-amber-900">A receber</p>
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-500 text-white shadow-sm">
                <i class="fa-solid fa-clock" aria-hidden="true"></i>
            </span>
        </div>
        <p class="mt-3 text-2xl font-bold text-amber-950"><?= htmlspecialchars($fmt($pendente)) ?></p>
        <p class="mt-1 text-sm text-amber-800"><?= $qtdPendente ?> pendente(s)</p>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex items-start justify-between gap-3">
            <p class="text-sm font-semibold text-slate-800">Ticket médio</p>
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-700 text-white shadow-sm">
                <i class="fa-solid fa-receipt" aria-hidden="true"></i>
            </span>
        </div>
        <p class="mt-3 text-2xl font-bold text-slate-900"><?= htmlspecialchars($fmt($ticket)) ?></p>
        <p class="mt-1 text-sm text-slate-600">Média dos pedidos pagos</p>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex items-start justify-between gap-3">
            <p class="text-sm font-semibold text-slate-800">Cancelados</p>
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-red-500 text-white shadow-sm">
                <i class="fa-solid fa-ban" aria-hidden="true"></i>
            </span>
        </div>
        <p class="mt-3 text-2xl font-bold text-slate-900"><?= htmlspecialchars($fmt($cancelado)) ?></p>
        <p class="mt-1 text-sm text-slate-600"><?= $qtdCancelado ?> pedido(s)</p>
    </div>
</div>
