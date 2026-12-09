<?php

namespace App\Modulos\EducaFiscal\Repositorios;

interface WebhookFiscalRepositorio
{
    /**
     * @return list<array{integracao_id:int,empresa_id:int,ambiente:string,header:string,pacote:array{key_id:string,nonce:string,tag:string,ciphertext:string,aad:string}}>
     */
    public function candidatos(string $cnpj): array;

    /** @param array<string,mixed> $payload @return 'novo'|'duplicado' */
    public function registrar(int $integracaoId, string $chaveDedup, array $payload, string $recebidoEm): string;

    /** @return list<array<string,mixed>> */
    public function pendentes(int $limite): array;

    public function marcarProcessado(int $id, string $quando): void;

    /** @return array<string,mixed>|null */
    public function documentoPorReferencia(int $integracaoId, string $referencia): ?array;

    public function atualizarDocumento(int $id, string $situacao, ?string $statusProvedor, ?string $protocolo, ?string $chaveAcesso): void;

    /**
     * Lê a linha de novo e grava só se a situação ainda for a mesma.
     * O callback devolve null para não alterar campos.
     *
     * @param callable(array<string,mixed>):?array{situacao:string,status:?string,protocolo:?string,chave:?string} $decidir
     */
    public function decidirDocumento(int $id, callable $decidir): bool;

    /** @param callable(array<string,mixed>):void $acao */
    public function consumirPendencias(int $limite, string $quando, callable $acao): int;

    /** @param array<string,mixed> $payload */
    public function registrarEventoDocumento(int $documentoId, string $tipo, string $situacao, ?string $protocolo, array $payload, string $quando): void;

    public function contarEventos(int $documentoId, string $tipo): int;

    public function ocorridoEm(int $documentoId, string $tipo, string $situacao): ?string;

    /** @return array<string,mixed>|null */
    public function documentoPorId(int $id): ?array;

    /** @return array{key_id:string,nonce:string,tag:string,ciphertext:string,aad:string}|null */
    public function credencial(int $integracaoId, string $proposito): ?array;

    /** @return array{cenario:string,regime:?string,habilita_nfse:bool,habilita_nfsen_producao:bool}|null */
    public function contextoNfse(int $integracaoId): ?array;
}
