<?php

namespace App\Modulos\EducaShop\Services;

use App\Modulos\EducaShop\Models\EducaShopPedidoModel;

/**
 * Cria/reutiliza cobrança PIX Asaas para pedido EducaShop.
 */
class EducaShopCheckoutAsaasService
{
    private static function digitsOnly(?string $value): string
    {
        return preg_replace('/\D+/', '', (string) $value) ?: '';
    }

    private static function getMasterPdo(): ?\PDO
    {
        $masterPdo = $GLOBALS['_educatudo_master_pdo'] ?? null;
        if ($masterPdo instanceof \PDO) {
            return $masterPdo;
        }
        try {
            $masterPdo = \App\Core\Database::createMasterPdo();
            $GLOBALS['_educatudo_master_pdo'] = $masterPdo;
            return $masterPdo;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function extractAsaasErrorMessage($resp, string $fallback): string
    {
        if (!is_array($resp)) {
            return $fallback;
        }
        if (!empty($resp['errors']) && is_array($resp['errors'])) {
            $parts = [];
            foreach ($resp['errors'] as $error) {
                $description = trim((string) ($error['description'] ?? ''));
                if ($description !== '') {
                    $parts[] = $description;
                }
            }
            if ($parts !== []) {
                return implode(' | ', $parts);
            }
        }
        return $fallback;
    }

    private static function ensureCustomer(
        \App\Services\Asaas\AsaasApiClient $client,
        int $escolaId,
        int $alunoId,
        array $payer
    ): array {
        $externalReference = 'tenant:' . $escolaId . ':aluno:' . $alunoId;
        $email = trim((string) ($payer['email'] ?? ''));
        $cpfCnpj = self::digitsOnly($payer['cpf_cnpj'] ?? null);
        $phone = self::digitsOnly($payer['phone'] ?? null);

        $existing = $client->listCustomers(['externalReference' => $externalReference]);
        if (is_array($existing) && empty($existing['errors']) && !empty($existing['data'][0]['id'])) {
            $customerId = (string) $existing['data'][0]['id'];
            $temCpfAtual = !empty($existing['data'][0]['cpfCnpj']);
            if (!$temCpfAtual && $cpfCnpj !== '' && in_array(strlen($cpfCnpj), [11, 14], true)) {
                $updatePayload = ['cpfCnpj' => $cpfCnpj];
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $updatePayload['email'] = $email;
                }
                if ($phone !== '' && strlen($phone) >= 10) {
                    $updatePayload['phone'] = substr($phone, 0, 11);
                }
                $client->updateCustomer($customerId, $updatePayload);
            }
            return ['ok' => true, 'customer_id' => $customerId];
        }

        $payload = [
            'name' => mb_substr(trim((string) ($payer['nome'] ?? 'Aluno')) ?: 'Aluno', 0, 100),
            'externalReference' => $externalReference,
            'notificationDisabled' => false,
        ];
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $payload['email'] = $email;
        }
        if ($cpfCnpj !== '' && in_array(strlen($cpfCnpj), [11, 14], true)) {
            $payload['cpfCnpj'] = $cpfCnpj;
        }
        if ($phone !== '' && strlen($phone) >= 10) {
            $payload['phone'] = substr($phone, 0, 11);
        }

        $resp = $client->createCustomer($payload);
        if (!is_array($resp) || ($resp['_http_code'] ?? 0) >= 400 || !empty($resp['errors']) || empty($resp['id'])) {
            return [
                'ok' => false,
                'message' => self::extractAsaasErrorMessage($resp, 'Falha ao criar cliente no Asaas.'),
            ];
        }
        return ['ok' => true, 'customer_id' => (string) $resp['id']];
    }

    /**
     * @param array<string,mixed> $pedido
     * @param array{nome?:string,email?:string,cpf_cnpj?:string,phone?:string} $payer
     * @return array{ok:bool,message?:string,payment_id?:string,checkout_url?:string,pix?:array}
     */
    public static function createOrReusePix(\PDO $tenantPdo, int $escolaId, array $pedido, array $payer): array
    {
        $pedidoId = (int) ($pedido['id'] ?? 0);
        if ($pedidoId <= 0) {
            return ['ok' => false, 'message' => 'Pedido inválido.'];
        }
        if (($pedido['status_financeiro'] ?? '') !== 'pendente') {
            return ['ok' => false, 'message' => 'Pedido não está pendente de pagamento.'];
        }

        $masterPdo = self::getMasterPdo();
        if (!$masterPdo) {
            return ['ok' => false, 'message' => 'Conexão com banco master não encontrada.'];
        }
        $cfgStmt = $masterPdo->prepare('SELECT api_key_encrypted, environment FROM asaas_master_config WHERE id = 1');
        $cfgStmt->execute();
        $cfgRow = $cfgStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
        if (!$cfgRow) {
            return ['ok' => false, 'message' => 'Configuração do Asaas não encontrada no master.'];
        }
        $apiKey = \App\Core\MasterSecretVault::decrypt($cfgRow['api_key_encrypted'] ?? null);
        if (!$apiKey) {
            return ['ok' => false, 'message' => 'API key do Asaas não configurada no master.'];
        }
        $sandbox = ($cfgRow['environment'] ?? 'sandbox') !== 'production';
        $client = new \App\Services\Asaas\AsaasApiClient($apiKey, $sandbox);

        $pedidoModel = new EducaShopPedidoModel();

        if (!empty($pedido['asaas_payment_id']) && !empty($pedido['checkout_url'])
            && strtoupper((string) ($pedido['billing_type'] ?? 'PIX')) === 'PIX') {
            $result = [
                'ok' => true,
                'payment_id' => (string) $pedido['asaas_payment_id'],
                'checkout_url' => (string) $pedido['checkout_url'],
            ];
            $pixData = $client->getPixQrCode((string) $pedido['asaas_payment_id']);
            if (is_array($pixData) && empty($pixData['errors']) && !empty($pixData['payload'])) {
                $result['pix'] = $pixData;
            }
            return $result;
        }

        $customer = self::ensureCustomer($client, $escolaId, (int) ($pedido['comprador_id'] ?? 0), $payer);
        if (!($customer['ok'] ?? false)) {
            return $customer;
        }

        $valorCentavos = (int) ($pedido['total_centavos'] ?? 0);
        $valorReais = round(max(0.01, $valorCentavos / 100), 2);
        $numero = (string) ($pedido['numero'] ?? $pedidoId);
        $payload = [
            'customer' => (string) $customer['customer_id'],
            'billingType' => 'PIX',
            'value' => $valorReais,
            'dueDate' => date('Y-m-d', strtotime('+5 days')),
            'description' => 'EducaShop pedido ' . $numero,
            'externalReference' => EducaShopPagamentoFulfillmentService::externalReference($escolaId, $pedidoId),
        ];

        $resp = $client->createPayment($payload);
        if ($resp === null || ($resp['_http_code'] ?? 0) >= 400 || !empty($resp['errors'])) {
            return [
                'ok' => false,
                'message' => self::extractAsaasErrorMessage($resp, 'Falha ao criar cobrança no Asaas.'),
            ];
        }

        $paymentId = (string) ($resp['id'] ?? '');
        $checkoutUrl = (string) ($resp['invoiceUrl'] ?? $resp['bankSlipUrl'] ?? '');
        if ($paymentId === '' || $checkoutUrl === '') {
            return ['ok' => false, 'message' => 'Resposta do Asaas incompleta ao criar cobrança.'];
        }

        $tenantPdo->prepare(
            "UPDATE educashop_pedidos
             SET asaas_payment_id = ?,
                 checkout_url = ?,
                 billing_type = 'PIX',
                 reserva_expira_em = DATE_ADD(NOW(), INTERVAL 2 DAY),
                 updated_at = NOW()
             WHERE id = ? AND status_financeiro = 'pendente'"
        )->execute([$paymentId, $checkoutUrl, $pedidoId]);

        $pixPayload = null;
        $pixQr = null;
        $pixData = $client->getPixQrCode($paymentId);
        if (is_array($pixData) && empty($pixData['errors']) && !empty($pixData['payload'])) {
            $pixPayload = (string) $pixData['payload'];
            $pixQr = isset($pixData['encodedImage']) ? (string) $pixData['encodedImage'] : null;
        }

        $pagPendente = $pedidoModel->findPagamentoPendente($pedidoId);
        if ($pagPendente) {
            $pedidoModel->atualizarPagamento((int) $pagPendente['id'], [
                'asaas_payment_id' => $paymentId,
                'pix_payload' => $pixPayload,
                'pix_qrcode' => $pixQr,
                'billing_type' => 'PIX',
                'valor_centavos' => $valorCentavos,
            ]);
        } else {
            $pedidoModel->criarPagamento([
                'pedido_id' => $pedidoId,
                'billing_type' => 'PIX',
                'valor_centavos' => $valorCentavos,
                'status' => 'pending',
                'asaas_payment_id' => $paymentId,
                'pix_payload' => $pixPayload,
                'pix_qrcode' => $pixQr,
            ]);
        }

        $result = [
            'ok' => true,
            'payment_id' => $paymentId,
            'checkout_url' => $checkoutUrl,
        ];
        if (is_array($pixData) && !empty($pixData['payload'])) {
            $result['pix'] = $pixData;
        }
        return $result;
    }
}
