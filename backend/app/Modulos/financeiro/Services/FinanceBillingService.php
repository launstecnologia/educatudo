<?php

namespace App\Modulos\Financeiro\Services;


use App\Core\Database;
use App\Modulos\Financeiro\Models\FinanceInstallment;

class FinanceBillingService
{
    private $db;
    private FinanceInstallment $installmentModel;

    public function __construct(?Database $db = null)
    {
        $this->db               = $db ?? Database::getInstance();
        $this->installmentModel = new FinanceInstallment($this->db);
    }

    // Marca parcelas vencidas (roda via cron ou on-demand)
    public function marcarVencidas(): int
    {
        $affected = $this->db->update(
            "UPDATE finance_installments SET status = 'vencido', updated_at = NOW()
             WHERE status = 'pendente' AND data_vencimento < CURDATE()",
            []
        );
        return (int)$affected;
    }

    /**
     * Dispara a régua de cobrança configurada em Financeiro > Configurações.
     * Regras, canais e textos vêm de financeiro_regua_etapas e financeiro_modelos_mensagem.
     *
     * @return array{pronta:bool,ligada:bool,ocupada:bool,limitado:bool,enviados:int,simulados:int,falhas:int,itens:list<array<string,mixed>>}
     */
    public function dispararRegua(string $baseUrl = '', int $escolaId = 0, int $limite = 0): array
    {
        return ReguaCobrancaService::criar($this->db, $escolaId)->disparar($baseUrl, null, $limite);
    }
}

if (!class_exists('FinanceBillingService', false) && class_exists(__NAMESPACE__ . '\\FinanceBillingService', false)) {
    class_alias(__NAMESPACE__ . '\\FinanceBillingService', 'FinanceBillingService');
}
