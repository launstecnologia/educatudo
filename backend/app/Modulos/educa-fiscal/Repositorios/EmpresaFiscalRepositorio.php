<?php

namespace App\Modulos\EducaFiscal\Repositorios;

interface EmpresaFiscalRepositorio
{
    /** @param array<string,mixed> $empresa @return array<string,mixed> */
    public function salvarEmpresa(array $empresa): array;

    /** @return array<string,mixed> */
    public function garantirIntegracao(int $empresaId, string $ambiente): array;

    /** @param array{key_id:string,nonce:string,tag:string,ciphertext:string,aad:string} $pacote */
    public function salvarCredencial(int $integracaoId, string $proposito, array $pacote): void;

    public function salvarCertificado(int $empresaId, string $fingerprint, ?string $validoAte, ?string $statusProvedor): void;

    /** @param array<string,mixed> $config */
    public function salvarConfiguracao(int $empresaId, string $ambiente, string $tipo, array $config): void;

    public function transacionar(callable $acao): mixed;
}
