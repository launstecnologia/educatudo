<?php

use App\Modulos\Boletim26Colag\Services\Boletim26ColagService;
use PHPUnit\Framework\TestCase;

class Boletim26ColagRecuperacaoFinalTest extends TestCase
{
    public function testSemNotaMantemAMediaQueJaTemOPonto(): void
    {
        $this->assertSame(6.5, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, null));
    }

    public function testSomaDezViraSete(): void
    {
        $this->assertSame(7.0, Boletim26ColagService::mediaComRecuperacaoFinal(5.5, 4.5));
        $this->assertSame(7.0, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, 3.5));
        $this->assertSame(7.0, Boletim26ColagService::mediaComRecuperacaoFinal(4.0, 6.0));
    }

    public function testSomaAbaixoDeDezMantemAMedia(): void
    {
        $this->assertSame(5.5, Boletim26ColagService::mediaComRecuperacaoFinal(5.5, 4.0));
        $this->assertSame(6.5, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, 3.0));
    }

    public function testRecAltaNaoPassaDeSete(): void
    {
        $this->assertSame(7.0, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, 8.0));
        $this->assertSame(7.0, Boletim26ColagService::mediaComRecuperacaoFinal(5.0, 9.5));
        $this->assertSame(7.0, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, 6.0));
    }

    public function testMediaMaiorQueOTetoNaoDesce(): void
    {
        $this->assertSame(9.0, Boletim26ColagService::mediaComRecuperacaoFinal(9.0, 8.0));
        $this->assertSame(7.5, Boletim26ColagService::mediaComRecuperacaoFinal(7.5, 8.0));
    }

    public function testNotaSeteSobeMediaAbaixo(): void
    {
        $this->assertSame(7.0, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, 7.0));
        $this->assertSame(7.0, Boletim26ColagService::mediaComRecuperacaoFinal(6.5, 6.6));
    }

    public function testAprovadoAPartirDeSeisEMeio(): void
    {
        $this->assertSame('Aprovado', Boletim26ColagService::textoAprovado(6.5));
        $this->assertSame('Aprovado', Boletim26ColagService::textoAprovado(7.0));
        $this->assertSame('-', Boletim26ColagService::textoAprovado(6.0));
        $this->assertSame('-', Boletim26ColagService::textoAprovado(null));
    }
}
