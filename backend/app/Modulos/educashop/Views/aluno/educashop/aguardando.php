<?php
$pedido = $pedido ?? [];
$pagador = $pagador ?? [];
$pix = $pix_checkout ?? null;
$erro = $erro_pagamento ?? null;
$pago = ($pedido['status_financeiro'] ?? '') === 'pago';
$cancelado = ($pedido['status_financeiro'] ?? '') === 'cancelado';
?>
<div class="w-full max-w-2xl space-y-6">
    <a href="<?= URL ?>/educashop" class="text-sm text-gray-600 hover:text-gray-900">← Voltar ao EducaShop</a>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
        <h1 class="text-2xl font-bold text-gray-900">Pedido <?= htmlspecialchars((string) ($pedido['numero'] ?? '')) ?></h1>
        <p class="text-gray-600">Total: <strong>R$ <?= number_format(((int) ($pedido['total_centavos'] ?? 0)) / 100, 2, ',', '.') ?></strong></p>
        <p class="text-sm">Status financeiro: <strong><?= htmlspecialchars((string) ($pedido['status_financeiro'] ?? '')) ?></strong></p>

        <?php if ($pago): ?>
        <div class="bg-emerald-50 border border-emerald-200 rounded-lg p-4 text-emerald-900">Pagamento confirmado. Obrigado!</div>
        <a href="<?= URL ?>/educashop/pedidos" class="inline-flex text-accent font-semibold hover:underline">Ver meus pedidos</a>
        <?php elseif ($cancelado): ?>
        <div class="bg-red-50 border border-red-200 rounded-lg p-4 text-red-900">Pedido cancelado ou reserva expirada.</div>
        <?php else: ?>
            <?php if ($erro): ?>
            <div class="bg-red-50 border border-red-200 rounded-lg p-3 text-red-800 text-sm"><?= htmlspecialchars((string) $erro) ?></div>
            <?php endif; ?>

            <form method="POST" action="<?= URL ?>/educashop/pedido/<?= (int) $pedido['id'] ?>/pagar" class="space-y-3 border-t pt-4">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                <p class="text-sm font-medium text-gray-800">Dados do pagador (PIX)</p>
                <input name="payer_nome" required value="<?= htmlspecialchars((string) ($pagador['nome'] ?? '')) ?>" placeholder="Nome" class="w-full px-3 py-2 border rounded-lg">
                <input name="payer_email" type="email" value="<?= htmlspecialchars((string) ($pagador['email'] ?? '')) ?>" placeholder="E-mail" class="w-full px-3 py-2 border rounded-lg">
                <input name="payer_cpf_cnpj" required value="<?= htmlspecialchars((string) ($pagador['cpf_cnpj'] ?? '')) ?>" placeholder="CPF" class="w-full px-3 py-2 border rounded-lg">
                <input name="payer_phone" value="<?= htmlspecialchars((string) ($pagador['phone'] ?? '')) ?>" placeholder="Telefone" class="w-full px-3 py-2 border rounded-lg">
                <button type="submit" class="w-full px-4 py-2.5 rounded-lg bg-primary text-white font-semibold">Gerar PIX</button>
            </form>

            <?php if (is_array($pix) && !empty($pix['payload'])): ?>
            <div class="border-t pt-4 space-y-3">
                <p class="text-sm font-medium">Escaneie o QR Code ou copie o código PIX</p>
                <?php if (!empty($pix['encodedImage'])): ?>
                <img alt="QR Code PIX" class="w-48 h-48 mx-auto" src="data:image/png;base64,<?= htmlspecialchars((string) $pix['encodedImage']) ?>">
                <?php endif; ?>
                <textarea readonly class="w-full text-xs border rounded-lg p-2" rows="3"><?= htmlspecialchars((string) $pix['payload']) ?></textarea>
            </div>
            <?php endif; ?>

            <?php if (!empty($checkout_url)): ?>
            <p class="text-sm"><a class="text-accent hover:underline" href="<?= htmlspecialchars((string) $checkout_url) ?>" target="_blank" rel="noopener">Abrir fatura Asaas</a></p>
            <?php endif; ?>

            <script>
            (function(){
                var pedidoId = <?= (int) ($pedido['id'] ?? 0) ?>;
                var token = <?= json_encode($csrf_token ?? '') ?>;
                setInterval(function(){
                    fetch(<?= json_encode(URL . '/educashop/pedido/') ?> + pedidoId + '/status', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: '_token=' + encodeURIComponent(token)
                    }).then(function(r){ return r.json(); }).then(function(d){
                        if (d && d.pago) { window.location.reload(); }
                    }).catch(function(){});
                }, 5000);
            })();
            </script>
        <?php endif; ?>
    </div>
</div>
