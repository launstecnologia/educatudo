<?php

namespace App\Modulos\EducaFiscal\Repositorios;

interface OutboxArmazenamentoInterface
{
    /** @return array<string,mixed>|null */
    /** @param list<string>|null $tiposDocumento */
    public function reivindicar(string $trabalhador, string $agora, string $leaseAte, ?string $tipoEvento = null, ?array $tiposDocumento = null): ?array;

    public function recuperarExpirados(string $agora): int;

    public function concluir(int $id, string $agora): void;

    public function reagendar(int $id, string $proxima, string $erro, string $agora, int $limiteTentativas = 8): void;

    /** Reenvia a mesma referência. Não duplica emissão pendente do mesmo documento. */
    public function enfileirarEmissao(int $integracaoId, int $documentoId, string $referencia, string $tipo, string $quando): void;

    public function enfileirarConsulta(int $integracaoId, int $documentoId, string $referencia, string $tipo, string $quando): void;
}
