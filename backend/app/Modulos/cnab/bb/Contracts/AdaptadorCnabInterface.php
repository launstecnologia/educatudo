<?php

namespace App\Modulos\Cnab\Bb\Contracts;

/**
 * Contrato do adaptador bancário CNAB.
 * O núcleo de remessa/retorno não conhece posições do leiaute.
 */
interface AdaptadorCnabInterface
{
    /** @param array<string,mixed> $carteira */
    public function validarConfiguracao(array $carteira): array;

    /**
     * @param array<string,mixed> $carteira
     * @param list<array<string,mixed>> $titulos
     * @return array{conteudo:string,hash_sha256:string,total_registros:int,total_titulos:int,avisos:list<string>}
     */
    public function gerarRemessa(array $carteira, array $titulos, int $sequenciaArquivo): array;

    /**
     * @return array{ok:bool,banco:?string,convenio:?string,itens:list<array<string,mixed>>,erros:list<string>}
     */
    public function interpretarRetorno(string $conteudoArquivo): array;

    /**
     * @param array<string,mixed> $titulo
     * @param array<string,mixed> $carteira
     * @return array{linha_digitavel:?string,codigo_barras:?string,nosso_numero:?string,pendencias:list<string>}
     */
    public function gerarBoleto(array $titulo, array $carteira): array;

    /** @return array<string,bool> */
    public function capacidades(): array;
}
