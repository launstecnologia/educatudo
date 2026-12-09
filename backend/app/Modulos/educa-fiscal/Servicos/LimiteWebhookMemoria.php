<?php

namespace App\Modulos\EducaFiscal\Servicos;

final class LimiteWebhookMemoria implements LimiteWebhookFiscal
{
    /** @var array<string,array{inicio:int,n:int}> */
    private static array $compartilhado = [];

    /** @var array<string,array{inicio:int,n:int}> */
    private array $baldes = [];

    private bool $global;

    public function __construct(bool $global = false)
    {
        $this->global = $global;
    }

    public static function compartilhado(): self
    {
        return new self(true);
    }

    public function permitir(string $chave, int $agora, int $limite = 60, int $janelaSegundos = 60): bool
    {
        $baldes = $this->global ? self::$compartilhado : $this->baldes;
        $balde = $baldes[$chave] ?? ['inicio' => $agora, 'n' => 0];
        if ($agora - (int) $balde['inicio'] >= $janelaSegundos) {
            $balde = ['inicio' => $agora, 'n' => 0];
        }
        $balde['n'] = (int) $balde['n'] + 1;
        $baldes[$chave] = $balde;
        if ($this->global) {
            self::$compartilhado = $baldes;
        } else {
            $this->baldes = $baldes;
        }
        return $balde['n'] <= $limite;
    }
}
