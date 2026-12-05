<?php

namespace App\Modulos\Cnab\Bb\Layout;

use App\Modulos\Cnab\Bb\Util\CnabCampo;

/** Monta registro de 240 bytes por concatenação validada. */
final class RegistroCnab
{
    private string $buf = '';

    public function add(string $parte): self
    {
        $this->buf .= $parte;
        return $this;
    }

    public function num(string|int $v, int $tam): self
    {
        return $this->add(CnabCampo::num($v, $tam));
    }

    public function alpha(string $v, int $tam): self
    {
        return $this->add(CnabCampo::alpha($v, $tam));
    }

    public function alphaFit(string $v, int $tam): self
    {
        return $this->add(CnabCampo::alphaFit($v, $tam));
    }

    public function money(string|float $v, int $tam): self
    {
        return $this->add(CnabCampo::dinheiro($v, $tam));
    }

    public function blank(int $tam): self
    {
        return $this->add(CnabCampo::brancos($tam));
    }

    public function zero(int $tam): self
    {
        return $this->add(CnabCampo::zeros($tam));
    }

    public function build(): string
    {
        $len = strlen($this->buf);
        if ($len > 240) {
            throw new \InvalidArgumentException("Registro com {$len} bytes (>240).");
        }
        if ($len < 240) {
            $this->buf .= str_repeat(' ', 240 - $len);
        }
        CnabCampo::validarLinha($this->buf);
        return $this->buf;
    }
}
