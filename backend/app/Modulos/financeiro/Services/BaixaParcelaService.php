<?php

namespace App\Modulos\Financeiro\Services;

use App\Core\Database;
use App\Modulos\Financeiro\Models\FinanceInstallment;

/**
 * Único ponto que quita uma parcela: baixa manual, retorno CNAB e API bancária passam por aqui.
 *
 * Regra: a parcela vira "pago" com o valor e a data informados e ganha um registro em
 * finance_payments (um por parcela). Parcela já paga não é tocada: o chamador decide o que
 * fazer com o pagamento repetido (no banco, isso é dinheiro em dobro).
 *
 * Não abre transação: quem chama já está numa (o CNAB trava o título junto) ou abre a sua.
 */
final class BaixaParcelaService
{
    public const BAIXADA = 'baixada';
    public const JA_PAGA = 'ja_paga';
    public const NAO_ENCONTRADA = 'nao_encontrada';

    private const FORMAS = ['dinheiro', 'pix', 'boleto', 'transferencia', 'cartao', 'outro'];

    private Database $db;
    private FinanceInstallment $parcelas;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
        $this->parcelas = new FinanceInstallment($this->db);
    }

    /**
     * @param array{id?:int|string|null,nome?:string|null}|null $ator
     * @return array{situacao:string,parcela:array<string,mixed>|null}
     */
    public function baixar(
        int $parcelaId,
        float|string $valor,
        string $data,
        string $forma,
        ?string $referencia = null,
        ?string $observacoes = null,
        ?array $ator = null,
        string $origem = 'manual'
    ): array {
        $parcela = $this->travar($parcelaId);
        if ($parcela === null) {
            return ['situacao' => self::NAO_ENCONTRADA, 'parcela' => null];
        }
        if (($parcela['status'] ?? '') === 'pago') {
            return ['situacao' => self::JA_PAGA, 'parcela' => $parcela];
        }

        $valorPago = round((float) str_replace(',', '.', (string) $valor), 2);
        $forma = in_array($forma, self::FORMAS, true) ? $forma : 'outro';
        $this->parcelas->markPaid($parcelaId, $valorPago, $data);

        $existe = $this->db->fetch('SELECT id FROM finance_payments WHERE installment_id = ? LIMIT 1', [$parcelaId]);
        if (!$existe) {
            $this->db->insert(
                'INSERT INTO finance_payments (installment_id, valor, data_pagamento, forma_pagamento, referencia, observacoes, registrado_por)
                 VALUES (?,?,?,?,?,?,?)',
                [
                    $parcelaId,
                    number_format($valorPago, 2, '.', ''),
                    $data,
                    $forma,
                    $referencia === null ? null : substr($referencia, 0, 100),
                    $observacoes,
                    isset($ator['id']) ? (int) $ator['id'] : null,
                ]
            );
        }

        (new FinanceContractService($this->db))->audit(
            'payment',
            $parcelaId,
            'baixa_' . $origem,
            ['status' => $parcela['status'] ?? null],
            ['status' => 'pago', 'valor' => $valorPago, 'forma' => $forma, 'referencia' => $referencia],
            $ator
        );

        return ['situacao' => self::BAIXADA, 'parcela' => $parcela];
    }

    /** @return array<string,mixed>|null */
    private function travar(int $parcelaId): ?array
    {
        $trava = $this->db->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $linha = $this->db->fetch('SELECT id, status, valor_cobrado FROM finance_installments WHERE id = ?' . $trava, [$parcelaId]);
        return $linha ?: null;
    }
}
