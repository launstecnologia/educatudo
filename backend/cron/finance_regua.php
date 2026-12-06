<?php

/**
 * Régua de cobrança do financeiro: lembrete, boleto e cobrança por WhatsApp, SMS e e-mail.
 * Rodar 1x por dia em horário comercial (os responsáveis recebem a mensagem na hora do cron):
 *   0 9 * * * php /path/to/backend/cron/finance_regua.php >> /path/to/storage/logs/finance_regua.log 2>&1
 */

require_once __DIR__ . '/../app/Core/cron_multi_tenant_helper.php';

/**
 * URL pública da escola, para o {link_portal} das mensagens. Com escola resolvida, vale o domínio do cadastro
 * no master: a constante URL é uma só para o processo e serviria o domínio errado para as demais escolas.
 */
function finance_regua_url_base(?int $escolaId): string
{
    if ($escolaId !== null && $escolaId > 0) {
        try {
            $st = \App\Core\Database::createMasterPdo()->prepare('SELECT dominio FROM escolas WHERE id = :id');
            $st->execute(['id' => (int) $escolaId]);
            $dominio = strtolower(trim((string) ($st->fetchColumn() ?: '')));
            $dominio = preg_replace('/:\d+$/', '', $dominio) ?? '';
            if ($dominio !== '' && !str_contains($dominio, '/') && !str_contains($dominio, ' ')) {
                $https = !str_ends_with($dominio, '.localhost') && $dominio !== 'localhost';
                return ($https ? 'https://' : 'http://') . $dominio;
            }
        } catch (\Throwable $e) {
            error_log('finance_regua: domínio da escola ' . (int) $escolaId . ' indisponível: ' . $e->getMessage());
        }
        return '';
    }
    if (defined('URL') && (string) URL !== '') {
        return rtrim((string) URL, '/');
    }
    return rtrim((string) (getenv('APP_URL') ?: ''), '/');
}

CronMultiTenantHelper::run(function (?int $escolaId) {
    $db = \Database::getInstance();

    $tabelas = $db->fetch(
        "SELECT COUNT(*) AS total FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
        ['finance_contracts']
    );
    if ((int) ($tabelas['total'] ?? 0) === 0) {
        return;
    }

    try {
        $billing = new \App\Services\FinanceBillingService($db);
        $billing->marcarVencidas();
        $resultado = $billing->dispararRegua(finance_regua_url_base($escolaId), (int) $escolaId);
        if (!empty($resultado['ligada'])) {
            echo sprintf(
                "escola %s: %d enviada(s), %d simulada(s), %d falha(s)%s\n",
                $escolaId ?? '-',
                $resultado['enviados'],
                $resultado['simulados'],
                $resultado['falhas'],
                !empty($resultado['limitado']) ? ' (limite por execução atingido)' : ''
            );
        }
    } catch (\Throwable $e) {
        error_log('finance_regua: falha na escola ' . ($escolaId ?? '-') . ': ' . $e->getMessage());
    }
});
