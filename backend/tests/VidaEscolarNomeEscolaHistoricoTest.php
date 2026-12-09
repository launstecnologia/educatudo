<?php

use App\Modulos\VidaEscolar\Services\VidaEscolarService;
use PHPUnit\Framework\TestCase;

final class VidaEscolarNomeEscolaHistoricoTest extends TestCase
{
    public function testUsaOCadastroDaEscolaPrimeiro(): void
    {
        $this->assertSame('Colégio Educa', VidaEscolarService::nomeEscolaParaHistorico('Colégio Educa', ['system_title' => 'Outro']));
    }

    public function testSemCadastroUsaOLayoutIgnorandoAMarcaEducaTudo(): void
    {
        $this->assertSame('Colag', VidaEscolarService::nomeEscolaParaHistorico('', ['escola_nome' => 'EducaTudo', 'nome_escola' => ' Colag ', 'system_title' => 'X']));
        $this->assertSame('X da Questão', VidaEscolarService::nomeEscolaParaHistorico('  ', ['system_title' => 'X da Questão']));
    }

    public function testSoMarcaOuVazioDevolveVazio(): void
    {
        // vazio faz a ficha cair no texto "Esta instituição", como antes
        $this->assertSame('', VidaEscolarService::nomeEscolaParaHistorico('', ['system_title' => 'EducaTudo']));
        $this->assertSame('', VidaEscolarService::nomeEscolaParaHistorico('', []));
    }
}
