<?php

namespace App\Modulos\EducaShop\Services;

class EducaShopPagamentoFulfillmentService
{
    public const EXTERNAL_REF_PREFIX = 'educatudo|shop|';

    public static function externalReference(int $escolaId, int $pedidoId): string
    {
        return self::EXTERNAL_REF_PREFIX . $escolaId . '|' . $pedidoId;
    }

    /**
     * @return array{ok:bool,message?:string,escola_id?:int,pedido_id?:int}
     */
    public static function parseExternalReference(string $ref): array
    {
        $ref = trim($ref);
        if (strpos($ref, self::EXTERNAL_REF_PREFIX) !== 0) {
            return ['ok' => false, 'message' => 'externalReference shop inválido'];
        }
        $rest = substr($ref, strlen(self::EXTERNAL_REF_PREFIX));
        $parts = explode('|', $rest, 2);
        if (count($parts) !== 2) {
            return ['ok' => false, 'message' => 'externalReference shop malformado'];
        }
        $e = (int) $parts[0];
        $p = (int) $parts[1];
        if ($e <= 0 || $p <= 0) {
            return ['ok' => false, 'message' => 'ids inválidos'];
        }
        return ['ok' => true, 'escola_id' => $e, 'pedido_id' => $p];
    }

    /**
     * Confirma pagamento do pedido (PIX/Asaas ou baixa presencial).
     *
     * @param array{
     *   payment_id?:string,
     *   forma_pagamento?:string,
     *   billing_type?:string,
     *   observacao?:string,
     *   cancelar_pix_pendente?:bool
     * } $opcoes
     * @return array{ok:bool,message:string}
     */
    public static function fulfillPedido(\PDO $tenantPdo, int $pedidoId, string $paymentId = '', array $opcoes = []): array
    {
        $formaPagamento = (string) ($opcoes['forma_pagamento'] ?? 'pix');
        if (!in_array($formaPagamento, ['dinheiro', 'pix', 'boleto', 'transferencia', 'cartao', 'outro'], true)) {
            $formaPagamento = 'pix';
        }
        $billingType = trim((string) ($opcoes['billing_type'] ?? ''));
        if ($billingType === '') {
            $billingType = $formaPagamento === 'cartao' ? 'CARTAO_MAQUININHA'
                : ($formaPagamento === 'dinheiro' ? 'DINHEIRO' : 'PIX');
        }
        $observacao = trim((string) ($opcoes['observacao'] ?? ''));
        $cancelarPix = !empty($opcoes['cancelar_pix_pendente']);
        $paymentId = trim($paymentId);

        $tenantPdo->beginTransaction();
        try {
            $st = $tenantPdo->prepare('SELECT * FROM educashop_pedidos WHERE id = ? FOR UPDATE');
            $st->execute([$pedidoId]);
            $pedido = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$pedido) {
                $tenantPdo->rollBack();
                return ['ok' => false, 'message' => 'Pedido não encontrado'];
            }
            if (($pedido['status_financeiro'] ?? '') === 'pago') {
                $tenantPdo->commit();
                return ['ok' => true, 'message' => 'Já pago (idempotente)'];
            }
            $statusFin = (string) ($pedido['status_financeiro'] ?? '');
            // PIX confirmado após cancelamento local: reabre para baixar estoque e quitar charge.
            if ($statusFin === 'cancelado' && !$cancelarPix) {
                $tenantPdo->prepare(
                    "UPDATE educashop_pedidos
                     SET status_financeiro = 'pendente',
                         status_comercial = 'confirmado',
                         status_atendimento = 'nao_iniciado',
                         updated_at = NOW()
                     WHERE id = ?"
                )->execute([$pedidoId]);
                $pedido['status_financeiro'] = 'pendente';
                $statusFin = 'pendente';
            }
            if ($statusFin !== 'pendente') {
                $tenantPdo->rollBack();
                return ['ok' => false, 'message' => 'Pedido não está pendente'];
            }

            $stItens = $tenantPdo->prepare('SELECT * FROM educashop_pedido_itens WHERE pedido_id = ?');
            $stItens->execute([$pedidoId]);
            $itens = $stItens->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            $estoque = new EducaShopEstoqueService();
            foreach ($itens as $item) {
                $estoque->baixarVenda(
                    $tenantPdo,
                    (int) $item['produto_id'],
                    (int) $item['quantidade'],
                    $pedidoId
                );
            }

            $obsAtual = trim((string) ($pedido['observacoes'] ?? ''));
            $obsNova = $observacao !== ''
                ? ($obsAtual !== '' ? $obsAtual . "\n" . $observacao : $observacao)
                : $obsAtual;

            $tenantPdo->prepare(
                "UPDATE educashop_pedidos
                 SET status_financeiro = 'pago',
                     asaas_payment_id = COALESCE(asaas_payment_id, NULLIF(?, '')),
                     billing_type = COALESCE(NULLIF(?, ''), billing_type),
                     pago_em = NOW(),
                     observacoes = ?,
                     status_atendimento = CASE
                        WHEN status_atendimento = 'nao_iniciado' THEN 'separacao'
                        ELSE status_atendimento
                     END,
                     updated_at = NOW()
                 WHERE id = ?"
            )->execute([$paymentId, $billingType, $obsNova !== '' ? $obsNova : null, $pedidoId]);

            if ($cancelarPix) {
                $tenantPdo->prepare(
                    "UPDATE educashop_pagamentos
                     SET status = 'cancelled', updated_at = NOW()
                     WHERE pedido_id = ? AND status = 'pending'"
                )->execute([$pedidoId]);
            }

            $pagSt = $tenantPdo->prepare(
                "SELECT id FROM educashop_pagamentos WHERE pedido_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1"
            );
            $pagSt->execute([$pedidoId]);
            $pagId = (int) ($pagSt->fetchColumn() ?: 0);
            if ($pagId > 0) {
                $tenantPdo->prepare(
                    "UPDATE educashop_pagamentos
                     SET status = 'paid',
                         billing_type = ?,
                         asaas_payment_id = COALESCE(asaas_payment_id, NULLIF(?, '')),
                         paid_at = NOW(),
                         updated_at = NOW()
                     WHERE id = ?"
                )->execute([$billingType, $paymentId, $pagId]);
            } else {
                $tenantPdo->prepare(
                    "INSERT INTO educashop_pagamentos
                        (pedido_id, billing_type, valor_centavos, status, asaas_payment_id, paid_at, created_at, updated_at)
                     VALUES (?, ?, ?, 'paid', NULLIF(?, ''), NOW(), NOW(), NOW())"
                )->execute([
                    $pedidoId,
                    $billingType,
                    (int) ($pedido['total_centavos'] ?? 0),
                    $paymentId,
                ]);
            }

            $chargeId = (int) ($pedido['finance_charge_id'] ?? 0);
            $valorReais = round(((int) ($pedido['total_centavos'] ?? 0)) / 100, 2);
            if ($chargeId > 0) {
                $tenantPdo->prepare(
                    "UPDATE finance_charges
                     SET status = 'pago',
                         data_pagamento = CURDATE(),
                         valor_pago = ?,
                         forma_pagamento = ?,
                         updated_at = NOW()
                     WHERE id = ? AND status IN ('pendente','vencido')"
                )->execute([$valorReais, $formaPagamento, $chargeId]);

                try {
                    $alunoId = (int) ($pedido['aluno_vinculo_id'] ?? 0);
                    if ($alunoId <= 0) {
                        $alunoId = (int) ($pedido['comprador_id'] ?? 0);
                    }
                    $tenantPdo->prepare(
                        "INSERT INTO finance_ledger
                            (aluno_id, tipo, categoria, descricao, valor, saldo_acumulado, data_lancamento, referencia_tipo, referencia_id, gerado_auto)
                         VALUES (?, 'credito', 'educashop', ?, ?, 0, CURDATE(), 'charge', ?, 1)"
                    )->execute([
                        $alunoId,
                        'Pagamento EducaShop pedido ' . ($pedido['numero'] ?? $pedidoId),
                        $valorReais,
                        $chargeId,
                    ]);
                } catch (\Throwable $e) {
                    // ledger opcional se schema divergir
                }
            }

            $tenantPdo->commit();
            return ['ok' => true, 'message' => 'Pedido pago'];
        } catch (\Throwable $e) {
            if ($tenantPdo->inTransaction()) {
                $tenantPdo->rollBack();
            }
            return ['ok' => false, 'message' => 'Falha ao confirmar pedido: ' . $e->getMessage()];
        }
    }
}
