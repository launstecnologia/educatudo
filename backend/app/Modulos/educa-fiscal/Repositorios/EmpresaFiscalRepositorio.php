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

    /** @return array<string,mixed>|null */
    public function empresaPorCnpj(string $cnpj): ?array;

    /** @param array<string,mixed> $dados razao_social, endereco_json, inscricao_municipal, inscricao_estadual, crt */
    public function atualizarDadosEmpresa(int $empresaId, array $dados): void;

    /** Grava o id da empresa na Focus e liga a integração. */
    public function vincularProvedor(int $integracaoId, string $provedorEmpresaId): void;

    /**
     * Visão da tela de configuração. Sem segredo: só diz se o token existe.
     *
     * @return list<array<string,mixed>>
     */
    public function resumoEmpresas(): array;
}
