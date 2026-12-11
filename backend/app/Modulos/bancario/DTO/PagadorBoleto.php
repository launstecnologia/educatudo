<?php

namespace App\Modulos\Bancario\DTO;

/**
 * Pagador de RequisicaoRegistroBoletos: inscrição obrigatória; nome e endereço quando houver.
 */
final class PagadorBoleto
{
    public function __construct(
        public readonly int $tipoInscricao,
        public readonly string $numeroInscricao,
        public readonly ?string $nome = null,
        /** @var array{endereco?:string,bairro?:string,cidade?:string,uf?:string,cep?:string,email?:string} */
        public readonly array $endereco = []
    ) {
    }
}
