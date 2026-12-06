<?php

namespace App\Modulos\EducaMail\Oci;

final class RespostaHttp
{
    /** @param array<string,string> $headers nomes em minúsculas */
    public function __construct(public readonly int $status, public readonly array $headers, public readonly string $corpo)
    {
    }

    public function json(): array
    {
        $dados = json_decode($this->corpo, true);
        return is_array($dados) ? $dados : [];
    }

    public function header(string $nome): ?string
    {
        return $this->headers[strtolower($nome)] ?? null;
    }
}
