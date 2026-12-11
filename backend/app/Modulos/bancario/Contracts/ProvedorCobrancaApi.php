<?php

namespace App\Modulos\Bancario\Contracts;

use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\DetalheBoletoConsultado;
use App\Modulos\Bancario\DTO\PagadorBoleto;

/**
 * Banco que registra, consulta e baixa boleto por API (BB, Itaú).
 * A emissão da parcela, o Atualizar e a baixa falam só com esta interface.
 */
interface ProvedorCobrancaApi extends ProvedorBancarioInterface, ProvedorBoletoInterface, ProvedorBolePixInterface
{
    public function comPagador(PagadorBoleto $pagador): ProvedorCobrancaApi;

    public function temPagador(): bool;

    /** Motivo da última recusa do banco (curto, sem segredo). */
    public function ultimoErro(): ?string;

    /** Convênio ou beneficiário configurado, só dígitos. */
    public function numeroConvenio(): string;

    /** Nosso número desta versão da origem, ou null quando não cabe no tamanho do banco. */
    public function nossoNumeroDe(int $versao, int $origemId): ?string;

    /** O texto é um nosso número completo deste banco (para consultar e baixar)? */
    public function nossoNumeroValido(string $nossoNumero): bool;

    /**
     * Situação do boleto no banco. codigoEstadoTituloCobranca segue a tabela usada pelo Atualizador
     * (1 = em aberto, 6 = liquidado, 7 = baixado); cada banco traduz a sua para ela.
     */
    public function detalhar(ContextoIntegracao $contexto, string $nossoNumero): DetalheBoletoConsultado;
}
