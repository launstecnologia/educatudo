<?php

namespace App\Modulos\AppEduca\Services;

use App\Infra\Services\LimiteTaxaService;

/**
 * Limite de taxa do App Educa: o limitador único da plataforma, com a resposta 429 do App.
 */
class AppEducaLimiteTaxaService extends LimiteTaxaService
{
    /** Como consumir(), mas lança 429 quando excede. */
    public function exigir(string $acao, string $chave, int $maximo, int $janelaSegundos): void
    {
        if (!$this->consumir($acao, $chave, $maximo, $janelaSegundos)) {
            if (!headers_sent()) {
                header('Retry-After: ' . $janelaSegundos);
            }
            throw new AppEducaExcecao(
                'too_many_attempts',
                'Muitas tentativas. Aguarde e tente novamente.',
                429,
                ['retry_after' => $janelaSegundos]
            );
        }
    }

    protected function prefixo(): string
    {
        return 'app_educa_rl_';
    }
}
