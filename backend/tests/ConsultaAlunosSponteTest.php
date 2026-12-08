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

    public function testCatalogoListaLeiturasERecusaGravacao(): void
    {
        $this->assertNotNull(\App\Painel\Master\Services\CatalogoConsultasSponte::parametros('GetAlunos2'));
        $this->assertContains('nAlunoID', \App\Painel\Master\Services\CatalogoConsultasSponte::parametros('GetBoletim'));
        $this->assertContains('sParametrosBusca', \App\Painel\Master\Services\CatalogoConsultasSponte::parametros('GetTurmas'));
        $this->assertNull(\App\Painel\Master\Services\CatalogoConsultasSponte::parametros('InsertAlunos'));
        $this->assertNull(\App\Painel\Master\Services\CatalogoConsultasSponte::parametros('QuitarParcelas'));
        $this->assertNull(\App\Painel\Master\Services\CatalogoConsultasSponte::parametros('SetNota'));

        $recusa = (new ConsultaAlunosSponteService())->consultar(1, 'token-valido', 'UpdateSenhaPortal', []);
        $this->assertFalse($recusa['ok']);
        $this->assertSame([], $recusa['alunos']);
    }

    public function testBoletimETurmaEntramNaMesmaLeitura(): void
    {
        $servico = new ConsultaAlunosSponteService();
        $turmas = $servico->interpretar(<<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
  <soap:Body>
    <GetTurmasResponse xmlns="http://api.sponteeducacional.net.br/">
      <GetTurmasResult>
        <wsTurma><TurmaID>10</TurmaID><Nome>5º Ano A</Nome><Situacao>Aberta</Situacao></wsTurma>
        <wsTurma><TurmaID>11</TurmaID><Nome>6º Ano B</Nome><Situacao>Encerrada</Situacao></wsTurma>
      </GetTurmasResult>
    </GetTurmasResponse>
  </soap:Body>
</soap:Envelope>
XML);
        $boletim = $servico->interpretar(<<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
  <soap:Body>
    <GetBoletimResponse xmlns="http://api.sponteeducacional.net.br/">
      <GetBoletimResult>
        <wsBoletim>
          <AlunoID>7</AlunoID>
          <Disciplina>Português</Disciplina>
          <MediaFinal>8,5</MediaFinal>
          <SenhaPortal>nao-mostrar</SenhaPortal>
        </wsBoletim>
      </GetBoletimResult>
    </GetBoletimResponse>
  </soap:Body>
</soap:Envelope>
XML);

        $this->assertTrue($turmas['ok']);
        $this->assertSame('5º Ano A', $turmas['alunos'][0]['Nome']);
        $this->assertSame('Encerrada', $turmas['alunos'][1]['Situacao']);
        $this->assertTrue($boletim['ok']);
        $this->assertSame('Português', $boletim['alunos'][0]['Disciplina']);
        $this->assertSame('8,5', $boletim['alunos'][0]['MediaFinal']);
        $this->assertStringNotContainsString('nao-mostrar', json_encode($boletim));
    }

    public function testListaAninhadaComRetornoDeSucesso(): void
    {
        $xml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
  <soap:Body>
    <GetSituacoesAlunosResponse xmlns="http://api.sponteeducacional.net.br/">
      <GetSituacoesAlunosResult>
        <wsSituacoesAlunos>
          <RetornoOperacao>01 - Operação Realizada com Sucesso.</RetornoOperacao>
          <SituacoesAlunos>
            <SituacoesAlunos><SituacaoAlunoID>1</SituacaoAlunoID><Nome>Ativo</Nome></SituacoesAlunos>
            <SituacoesAlunos><SituacaoAlunoID>2</SituacaoAlunoID><Nome>Inativo</Nome></SituacoesAlunos>
          </SituacoesAlunos>
        </wsSituacoesAlunos>
      </GetSituacoesAlunosResult>
    </GetSituacoesAlunosResponse>
  </soap:Body>
</soap:Envelope>
XML;
        $resultado = (new ConsultaAlunosSponteService())->interpretar($xml);

        $this->assertTrue($resultado['ok']);
        $this->assertCount(2, $resultado['alunos']);
        $this->assertSame('Ativo', $resultado['alunos'][0]['Nome']);
        $this->assertSame('Inativo', $resultado['alunos'][1]['Nome']);
    }
}
