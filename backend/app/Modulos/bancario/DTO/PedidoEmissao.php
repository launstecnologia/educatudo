<?php

namespace App\Modulos\Bancario\DTO;

/**
 * Snapshot já decidido pelo chamador. Este DTO não calcula pontualidade nem encargos.
 */
final class PedidoEmissao
{
    public function __construct(
        public readonly string $origemTipo,
        public readonly int $origemId,
        public readonly int $versao,
        public readonly string $metodo,
        public readonly string $valorOriginal,
        public readonly string $valorDesconto,
        public readonly string $valorMulta,
        public readonly string $valorJuros,
        public readonly string $dataVencimento,
        public readonly string $finalidade,
        public readonly string $modalidade,
        public readonly ?string $categoria = null,
        public readonly ?int $unidadeId = null,
        public readonly ?string $cenario = null,
        public readonly string $dataReferencia = '2026-12-04',
        /** @var array<string,mixed>|null */
        public readonly ?array $beneficiario = null,
        /** Último dia do desconto (AAAA-MM-DD). Sem data, vale até o vencimento. */
        public readonly ?string $dataLimiteDesconto = null,
        /** Primeiro dia de multa e juros (AAAA-MM-DD). Sem data, o dia seguinte ao vencimento. */
        public readonly ?string $dataInicioEncargos = null
    ) {
    }

    /** @param array<string,mixed> $beneficiario */
    public function comBeneficiario(array $beneficiario): self
    {
        return new self(
            $this->origemTipo,
            $this->origemId,
            $this->versao,
            $this->metodo,
            $this->valorOriginal,
            $this->valorDesconto,
            $this->valorMulta,
            $this->valorJuros,
            $this->dataVencimento,
            $this->finalidade,
            $this->modalidade,
            $this->categoria,
            $this->unidadeId,
            $this->cenario,
            $this->dataReferencia,
            $beneficiario,
            $this->dataLimiteDesconto,
            $this->dataInicioEncargos
        );
    }
}
