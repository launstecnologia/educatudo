<?php

namespace App\Modulos\Bancario\Servicos;

use App\Core\Database;
use App\Modulos\Bancario\Contracts\LiquidacaoFinanceiraInterface;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Financeiro\Services\BaixaParcelaService;

/**
 * Baixa de produção vinda da API bancária. Usa o mesmo serviço da baixa manual e do retorno CNAB.
 * Só origem "parcela" por enquanto; pedido do EducaShop continua fora.
 */
final class LiquidacaoParcelaFinanceira implements LiquidacaoFinanceiraInterface
{
    public function __construct(private readonly ?Database $db = null)
    {
    }

    public function quitar(string $origemTipo, int $origemId, string $valor, string $forma, string $data, ?string $referencia = null): string
    {
        if ($origemTipo !== 'parcela') {
            throw new BancarioException('origem_nao_suportada', 'A baixa automática só quita parcela por enquanto.');
        }
        return (new BaixaParcelaService($this->db))->baixar(
            $origemId,
            $valor,
            $data,
            $forma,
            $referencia,
            'Liquidação automática API bancária',
            null,
            'api_bancaria'
        )['situacao'];
    }
}
