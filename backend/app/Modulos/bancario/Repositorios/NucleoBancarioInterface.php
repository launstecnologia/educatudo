<?php

namespace App\Modulos\Bancario\Repositorios;

interface NucleoBancarioInterface
{
    /** @return array<string,mixed>|null */
    public function operacao(int $integracaoId, string $ambiente, string $origemTipo, int $origemId, int $versao, string $operacao): ?array;

    /** @param array<string,mixed> $dados @return array<string,mixed> */
    public function reservarOperacao(array $dados): array;

    /** @param array<string,mixed> $campos */
    public function atualizarOperacao(int $id, array $campos): void;

    /** @return array<string,mixed>|null */
    public function tituloAtivo(string $origemTipo, int $origemId, string $ambiente): ?array;

    /**
     * Boleto ativo da mesma parcela fora da API (hoje: CNAB). Só conta em produção.
     * @return array{canal:string,id:int,nosso_numero:?string}|null
     */
    public function boletoAtivoForaDaApi(string $origemTipo, int $origemId): ?array;

    /** @param array<string,mixed> $dados */
    public function inserirTitulo(array $dados): int;

    /** @param array<string,mixed> $campos */
    public function atualizarTitulo(int $id, array $campos): void;

    /** @return array<string,mixed>|null */
    public function titulo(int $id): ?array;

    /** @return list<array<string,mixed>> */
    public function titulosPorNossoNumero(int $integracaoId, string $ambiente, string $nossoNumero): array;

    /** @param array<string,mixed> $dados */
    public function registrarEventoWebhook(array $dados): bool;

    /** @param array<string,mixed> $dados */
    public function registrarConciliacao(array $dados): int;

    /** @param array<string,mixed> $dados */
    public function registrarTransacao(array $dados): int;

    /** @param array<string,mixed> $dados */
    public function registrarEventoTitulo(array $dados): void;
}
