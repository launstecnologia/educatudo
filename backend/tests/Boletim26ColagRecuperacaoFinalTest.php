<?php

use App\Modulos\Boletim26Colag\Services\Boletim26ColagService;
use PHPUnit\Framework\TestCase;

class Boletim26ColagRecuperacaoFinalTest extends TestCase
{
    public function testSemNotaMantemAMediaQueJaTemOPonto(): void
    {
        $this->assertSame(6.5, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, null));
    }

    public function testNotaOitoSubstituiMediaMenorComTetoSete(): void
    {
        $this->assertSame(7.0, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, 8.0));
        $this->assertSame(7.0, Boletim26ColagService::mediaComRecuperacaoFinal(5.0, 9.5));
    }

    public function testMediaMaiorQueOTetoNaoDesce(): void
    {
        $this->assertSame(9.0, Boletim26ColagService::mediaComRecuperacaoFinal(9.0, 8.0));
        $this->assertSame(7.5, Boletim26ColagService::mediaComRecuperacaoFinal(7.5, 8.0));
    }

    public function testNotaMenorQueAMediaNaoSubstitui(): void
    {
        $this->assertSame(6.5, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, 6.0));
    }

    public function testNotaSeteSobeMediaAbaixo(): void
    {
        $this->assertSame(7.0, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, 7.0));
        $this->assertSame(6.5, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, 6.6));
    }
}
