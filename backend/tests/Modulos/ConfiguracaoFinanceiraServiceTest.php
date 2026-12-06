<?php

namespace Tests\Modulos;

use App\Modulos\Financeiro\Services\ConfiguracaoFinanceiraService as Config;
use App\Modulos\Financeiro\Services\ReguaCobrancaService;
use PHPUnit\Framework\TestCase;

final class ConfiguracaoFinanceiraServiceTest extends TestCase
{
    public function testJurosAceitaVirgulaERejeitaForaDaFaixa(): void
    {
        $ok = Config::validarAba('juros', ['juros_mensal' => '1,5']);
        $this->assertSame([], $ok['erros']);
        $this->assertSame(1.5, $ok['campos']['juros_mensal']);

        $this->assertNotSame([], Config::validarAba('juros', ['juros_mensal' => '100,01'])['erros']);
        $this->assertNotSame([], Config::validarAba('juros', ['juros_mensal' => '-1'])['erros']);
        $this->assertNotSame([], Config::validarAba('juros', ['juros_mensal' => 'abc'])['erros']);
        $this->assertNotSame([], Config::validarAba('juros', [])['erros']);
    }

    public function testCadaAbaSoDevolveOsSeusCampos(): void
    {
        $this->assertSame(['multa_atraso'], array_keys(Config::validarAba('multa', ['multa_atraso' => '2', 'juros_mensal' => '9'])['campos']));
        $descontos = Config::validarAba('descontos', ['desconto_pontualidade_pct' => '5', 'desconto_pontualidade_dia' => '10']);
        $this->assertSame([], $descontos['erros']);
        $this->assertSame(['desconto_pontualidade_pct', 'desconto_pontualidade_dia'], array_keys($descontos['campos']));
        $this->assertNotSame([], Config::validarAba('mensagens', [])['erros']);
    }

    public function testAbaGeralValidaDiaCarenciaEEmail(): void
    {
        $base = ['dia_vencimento_padrao' => '10', 'dias_carencia' => '0', 'email_remetente' => '', 'nome_escola_boleto' => '  Escola <b>X</b> '];
        $ok = Config::validarAba('geral', $base);
        $this->assertSame([], $ok['erros']);
        $this->assertSame('Escola X', $ok['campos']['nome_escola_boleto']);
        $this->assertSame(0, $ok['campos']['gerar_debito_auto']);

        $this->assertNotSame([], Config::validarAba('geral', ['dia_vencimento_padrao' => '32'] + $base)['erros']);
        $this->assertNotSame([], Config::validarAba('geral', ['dias_carencia' => '31'] + $base)['erros']);
        $this->assertNotSame([], Config::validarAba('geral', ['email_remetente' => 'sem-arroba'] + $base)['erros']);
    }

    public function testEtapasValidasPassamComCanaisConvertidos(): void
    {
        $resultado = Config::validarEtapas([
            ['id' => '7', 'tipo' => 'lembrete', 'dias' => '3', 'usa_whatsapp' => '1', 'usa_email' => '1', 'ativo' => '1'],
            ['tipo' => 'cobranca', 'dias' => '10', 'usa_sms' => '1'],
        ]);
        $this->assertSame([], $resultado['erros']);
        $this->assertCount(2, $resultado['etapas']);
        $this->assertSame(7, $resultado['etapas'][0]['id']);
        $this->assertSame([1, 0, 1, 1], [
            $resultado['etapas'][0]['usa_whatsapp'], $resultado['etapas'][0]['usa_sms'],
            $resultado['etapas'][0]['usa_email'], $resultado['etapas'][0]['ativo'],
        ]);
        $this->assertSame(0, $resultado['etapas'][1]['ativo']);
    }

    public function testEtapasInvalidasSaoRejeitadas(): void
    {
        $this->assertCount(1, Config::validarEtapas([['tipo' => 'cobranca', 'dias' => '0', 'usa_email' => '1']])['erros'], 'cobrança começa no dia 1');
        $this->assertCount(1, Config::validarEtapas([['tipo' => 'lembrete', 'dias' => '61', 'usa_email' => '1']])['erros']);
        $this->assertCount(1, Config::validarEtapas([['tipo' => 'inventado', 'dias' => '1', 'usa_email' => '1']])['erros']);
        $this->assertCount(1, Config::validarEtapas([['tipo' => 'boleto', 'dias' => '2']])['erros'], 'sem canal');
        $this->assertCount(1, Config::validarEtapas([['tipo' => 'boleto', 'dias' => '-2', 'usa_email' => '1']])['erros']);
        $this->assertCount(1, Config::validarEtapas([
            ['tipo' => 'boleto', 'dias' => '2', 'usa_email' => '1'],
            ['tipo' => 'boleto', 'dias' => '2', 'usa_sms' => '1'],
        ])['erros'], 'duplicada');
        $this->assertSame([], Config::validarEtapas('lixo')['etapas']);
        $this->assertSame([], Config::validarEtapas(null)['erros']);
    }

    public function testLembreteMesmoDiasEmTiposDiferentesNaoEDuplicada(): void
    {
        $resultado = Config::validarEtapas([
            ['tipo' => 'lembrete', 'dias' => '2', 'usa_email' => '1'],
            ['tipo' => 'boleto', 'dias' => '2', 'usa_email' => '1'],
        ]);
        $this->assertSame([], $resultado['erros']);
    }

    public function testDataAlvoDaReguaDependeDoSentidoDoTipo(): void
    {
        $hoje = new \DateTimeImmutable('2027-03-10 15:30');
        $this->assertSame('2027-03-13', ReguaCobrancaService::dataVencimentoAlvo('lembrete', 3, $hoje));
        $this->assertSame('2027-03-10', ReguaCobrancaService::dataVencimentoAlvo('boleto', 0, $hoje));
        $this->assertSame('2027-03-05', ReguaCobrancaService::dataVencimentoAlvo('cobranca', 5, $hoje));
        $this->assertSame('2027-02-28', ReguaCobrancaService::dataVencimentoAlvo('cobranca', 10, $hoje));
    }
}
