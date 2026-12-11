<?php

namespace App\Modulos\Bancario\Repositorios;

interface ConfiguracaoBancariaRepositorio
{
    public function transacao(callable $acao): mixed;

    /** A migration que liga a conta à unidade já rodou neste banco. */
    public function suportaUnidade(): bool;

    public function vincularUnidade(int $integracaoId, int $unidadeId): void;

    /** @return list<array<string,mixed>> */
    public function listarIntegracoes(): array;

    /** @return array<string,mixed>|null */
    public function obterIntegracao(int $id): ?array;

    /** @return list<string> */
    public function propositosComSegredo(int $integracaoId): array;

    /**
     * @param array<string,mixed> $conta
     * @param array<string,mixed> $integracao
     */
    public function inserirIntegracao(array $conta, array $integracao): int;

    /** @param array<string,mixed> $conta @param array<string,mixed> $integracao */
    public function atualizarIntegracao(int $id, array $conta, array $integracao): void;

    /**
     * @param array<string,array{key_id:string,nonce:string,tag:string,ciphertext:string,aad:string}> $pacotes
     */
    public function gravarSegredos(int $integracaoId, int $versao, array $pacotes): void;

    /** @return list<array{key_id:string,nonce:string,tag:string,ciphertext:string,aad:string,proposito:string}> */
    public function lerSegredos(int $integracaoId): array;

    public function atualizarStatus(int $id, string $status, string $marco): void;

    /** @return list<array<string,mixed>> */
    public function listarRotas(): array;

    /** @param array<string,mixed> $dados */
    public function salvarRota(array $dados): int;

    /** Liga ou desliga uma rota; devolve a rota (com integracao_id e ambiente) ou null se não existe. */
    public function definirRotaAtiva(int $id, bool $ativo): ?array;

    /** @return list<array<string,mixed>> */
    public function listarPerfis(): array;

    /** @param array<string,mixed> $dados */
    public function salvarPerfil(array $dados): int;

    /** @return list<array<string,mixed>> */
    public function listarLogs(int $limite): array;

    public function registrarLog(?int $integracaoId, ?string $ambiente, string $ator, string $acao, string $resultado, string $detalhe): void;
}
