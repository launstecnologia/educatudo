<?php

use App\Painel\Master\Services\ConsultaAlunosSponteService;
use PHPUnit\Framework\TestCase;

class ConsultaAlunosSponteTest extends TestCase
{
    public function testNomeMariaListaAlunosEOmiteSenhaDoPortal(): void
    {
        $xml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<ArrayOfWsAluno xmlns="http://api.sponteeducacional.net.br/">
  <wsAluno>
    <AlunoID>32289</AlunoID>
    <Nome>Ana Maria</Nome>
    <CPF>12345678901</CPF>
    <SenhaPortal>segredo-portal</SenhaPortal>
    <LoginPortal>ana.maria</LoginPortal>
    <Email>ana@example.com</Email>
    <RA>RA-1</RA>
    <NumeroMatricula>100</NumeroMatricula>
    <Situacao>Inativo</Situacao>
    <TurmaAtual></TurmaAtual>
    <Sexo>F</Sexo>
    <DataNascimento>01/01/2010</DataNascimento>
  </wsAluno>
  <wsAluno>
    <AlunoID>14383</AlunoID>
    <Nome>Alice Maria Veras Alves</Nome>
    <CPF>98765432100</CPF>
    <SenhaPortal>outra-senha</SenhaPortal>
    <Situacao>Ativo</Situacao>
    <TurmaAtual>5º Ano A</TurmaAtual>
    <RA>RA-2</RA>
    <NumeroMatricula>200</NumeroMatricula>
  </wsAluno>
</ArrayOfWsAluno>
XML;

        $resultado = (new ConsultaAlunosSponteService())->interpretar($xml);
        $texto = json_encode($resultado, JSON_UNESCAPED_UNICODE);

        $this->assertTrue($resultado['ok']);
        $this->assertCount(2, $resultado['alunos']);
        $this->assertSame('Ana Maria', $resultado['alunos'][0]['Nome']);
        $this->assertSame('Inativo', $resultado['alunos'][0]['Situacao']);
        $this->assertSame('Alice Maria Veras Alves', $resultado['alunos'][1]['Nome']);
        $this->assertSame('Ativo', $resultado['alunos'][1]['Situacao']);
        $this->assertSame('5º Ano A', $resultado['alunos'][1]['TurmaAtual']);
        $this->assertStringNotContainsString('segredo-portal', $texto);
        $this->assertStringNotContainsString('outra-senha', $texto);
        $this->assertStringNotContainsString('12345678901', $texto);
        $this->assertStringNotContainsString('ana@example.com', $texto);
        $this->assertStringNotContainsString('ana.maria', $texto);
    }

    public function testTokenInvalidoNaoViraListaDeAluno(): void
    {
        $xml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<ArrayOfWsAluno xmlns="http://api.sponteeducacional.net.br/">
  <wsAluno>
    <RetornoOperacao>25 - Token Inválido.</RetornoOperacao>
    <AlunoID>0</AlunoID>
  </wsAluno>
</ArrayOfWsAluno>
XML;

        $resultado = (new ConsultaAlunosSponteService())->interpretar($xml);

        $this->assertFalse($resultado['ok']);
        $this->assertSame('25 - Token Inválido.', $resultado['mensagem']);
        $this->assertSame([], $resultado['alunos']);
    }

    public function testOutroFiltroEListaVaziaContinuamValidos(): void
    {
        $servico = new ConsultaAlunosSponteService();
        $this->assertTrue($servico->parametrosValidos('Nome=Maria'));
        $this->assertTrue($servico->parametrosValidos('RA=998877'));
        $this->assertFalse($servico->parametrosValidos(''));
        $this->assertFalse($servico->parametrosValidos('Maria'));

        $vazio = $servico->interpretar(
            '<?xml version="1.0" encoding="utf-8"?>'
            . '<ArrayOfWsAluno xmlns="http://api.sponteeducacional.net.br/"></ArrayOfWsAluno>'
        );

        $this->assertTrue($vazio['ok']);
        $this->assertSame([], $vazio['alunos']);
        $this->assertNotSame('', $vazio['mensagem']);
    }
}
