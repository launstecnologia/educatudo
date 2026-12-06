<?php

namespace App\Modulos\EducaMail\Oci;

/** Credencial de API signing key da OCI, já decifrada e só em memória. */
final class CredencialOci
{
    public function __construct(
        public readonly string $tenancy,
        public readonly string $usuario,
        public readonly string $fingerprint,
        public readonly string $chavePrivadaPem,
        public readonly string $regiao,
        public readonly string $compartimento,
        public readonly string $senhaChave = ''
    ) {
    }

    public function keyId(): string
    {
        return $this->tenancy . '/' . $this->usuario . '/' . $this->fingerprint;
    }

    public function __debugInfo(): array
    {
        return ['tenancy' => $this->tenancy, 'usuario' => $this->usuario, 'regiao' => $this->regiao];
    }
}
