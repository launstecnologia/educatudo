<?php

namespace App\Modulos\EducaMail\Oci;

use App\Modulos\EducaMail\Suporte\Sanitizador;
use RuntimeException;

/** Erro com resposta HTTP da OCI; mensagem já sanitizada. */
final class ErroOci extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $codigoOci,
        string $mensagem,
        public readonly ?string $requestId = null
    ) {
        parent::__construct(Sanitizador::erro($mensagem));
    }

    public static function deResposta(RespostaHttp $r): self
    {
        $dados = $r->json();
        return new self(
            $r->status,
            (string) ($dados['code'] ?? 'HTTP' . $r->status),
            (string) ($dados['message'] ?? ('Resposta HTTP ' . $r->status)),
            $r->header('opc-request-id')
        );
    }

    public function transitorio(): bool
    {
        return $this->status === 429 || $this->status >= 500;
    }

    public function resumo(): string
    {
        return $this->codigoOci . ' (' . $this->status . '): ' . $this->getMessage()
            . ($this->requestId ? ' [opc-request-id ' . $this->requestId . ']' : '');
    }
}
