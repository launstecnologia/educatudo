<?php

namespace App\Modulos\AppEduca\Services;

/** Erro de regra de negócio do App Educa, já com código de API e status HTTP. */
class AppEducaExcecao extends \RuntimeException
{
    private string $codigoApi;
    private int $statusHttp;
    /** @var array<string, mixed> */
    private array $detalhes;

    /** @param array<string, mixed> $detalhes */
    public function __construct(string $codigoApi, string $mensagem, int $statusHttp = 422, array $detalhes = [])
    {
        parent::__construct($mensagem);
        $this->codigoApi = $codigoApi;
        $this->statusHttp = $statusHttp;
        $this->detalhes = $detalhes;
    }

    public function codigoApi(): string
    {
        return $this->codigoApi;
    }

    public function statusHttp(): int
    {
        return $this->statusHttp;
    }

    /** @return array<string, mixed> */
    public function detalhes(): array
    {
        return $this->detalhes;
    }
}
