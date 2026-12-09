<?php

namespace Tests\Modulos;

use App\Modulos\Cnab\Bb\Layout\GeradorCnab240Bb;
use App\Modulos\Cnab\Bb\Layout\ParserCnab240Bb;
use App\Modulos\Cnab\Bb\Services\CnabTituloService;
use App\Modulos\Cnab\Bb\Util\CnabBoletoCodigo;
use App\Modulos\Cnab\Bb\Util\CnabCampo;
use App\Modulos\Cnab\Bb\Util\CnabDigito;
use PHPUnit\Framework\TestCase;

/**
 * Ciclo remessa → retorno do CNAB 240 BB, sem banco de dados.
 * Garante que o nosso número que vai na remessa é o mesmo do boleto e que o retorno volta ao título certo.
 */
final class CnabBbRemessaRetornoTest extends TestCase
{
    private const CARTEIRA = [
        'documento_beneficiario' => '12345678000199',
        'nome_beneficiario' => 'COLEGIO TESTE LTDA',
        'nome' => 'Carteira BB',
        'agencia' => '1234',
        'digito_agencia' => '5',
        'numero_conta' => '12345',
        'digito_conta' => '6',
        'convenio' => '1234567',
        'carteira_cobranca' => '17',
        'variacao' => '019',
    ];

    /** @return array<string,mixed> */
    private function titulo(array $extra = []): array
    {
        // Valores como o MySQL devolve DECIMAL: texto com ponto.
        return $extra + [
            'nosso_numero' => '0000000042',
            'seu_numero' => 'P42',
            'data_vencimento' => '2027-01-10',
            'valor_nominal' => '350.00',
            'valor_desconto' => '0.00',
            'valor_juros_dia' => '0.00',
            'valor_multa' => '0.00',
            'valor_abatimento' => '0.00',
            'pagador_documento' => '12345678909',
            'pagador_tipo_doc' => 1,
            'pagador_nome' => 'José da Silva',
            'pagador_logradouro' => 'Rua das Flores, 100',
            'pagador_bairro' => 'Centro',
            'pagador_cep' => '14000-000',
            'pagador_cidade' => 'Ribeirão Preto',
            'pagador_uf' => 'SP',
        ];
    }

    /** @return list<string> */
    private function linhas(string $conteudo): array
    {
        return array_values(array_filter(explode("\r\n", $conteudo), static fn($l) => $l !== ''));
    }

    public function testDinheiroTextoDoMysqlNaoMultiplicaPorCem(): void
    {
        $this->assertSame('000000000035000', CnabCampo::dinheiro('350.00', 15));
        $this->assertSame('000000000000500', CnabCampo::dinheiro('5.00', 15));
        $this->assertSame('000000000123456', CnabCampo::dinheiro('1.234,56', 15));
        $this->assertSame('000000000035000', CnabCampo::dinheiro('350,00', 15));
        $this->assertSame('000000000123450', CnabCampo::dinheiro('1234.5', 15));
        $this->assertSame('000000000035000', CnabCampo::dinheiro(350.0, 15));
    }

    public function testBoletoComValorEmTextoTemValorCertoNoCodigoDeBarras(): void
    {
        $b = CnabBoletoCodigo::montar(self::CARTEIRA, $this->titulo());
        // Posições 10–19 do código de barras: valor em centavos.
        $this->assertSame('0000035000', substr($b['codigo_barras'], 9, 10));
    }

    public function testRemessaUsaMesmoNossoNumeroDoBoleto(): void
    {
        $t = $this->titulo();
        $arq = (new GeradorCnab240Bb())->gerar(self::CARTEIRA, [$t], 1);
        $l = $this->linhas($arq['conteudo']);
        foreach ($l as $i => $linha) {
            $this->assertSame(240, strlen($linha), 'Linha ' . ($i + 1));
        }
        $segP = $l[2];
        $this->assertSame('P', $segP[13]);
        $boleto = CnabBoletoCodigo::montar(self::CARTEIRA, $t);
        $this->assertSame('12345670000000042', $boleto['nosso_numero_impresso']);
        $this->assertSame(str_pad('12345670000000042', 20), substr($segP, 37, 20));
        $this->assertSame('7', $segP[57], 'Carteira 17 usa código 7 na posição 58');
        $this->assertSame('000000000035000', substr($segP, 85, 15), 'Valor do título');
    }

    public function testNossoNumeroConvenio6Tem11DigitosMaisDv(): void
    {
        $carteira = ['convenio' => '123456', 'carteira_cobranca' => '18'] + self::CARTEIRA;
        $nn = CnabBoletoCodigo::nossoNumeroRemessa($carteira, ['nosso_numero' => '7']);
        $base = '12345600007';
        $this->assertSame(str_pad($base . CnabBoletoCodigo::nossoNumeroImpresso($base, '123456')[12], 20), $nn);
        $this->assertSame('7', CnabBoletoCodigo::sequencialDoRetorno($carteira, trim($nn)));
    }

    public function testModalidadeDaCarteiraSobrepoeCodigo(): void
    {
        $carteira = ['modalidade' => '1'] + self::CARTEIRA;
        $l = $this->linhas((new GeradorCnab240Bb())->gerar($carteira, [$this->titulo()], 1)['conteudo']);
        $this->assertSame('1', $l[2][57]);
    }

    public function testJurosMultaEDescontoVaoNoArquivo(): void
    {
        $t = $this->titulo([
            'valor_juros_dia' => '0.12',
            'data_juros' => '2027-01-11',
            'valor_multa' => '7.00',
            'data_multa' => '2027-01-11',
            'valor_desconto' => '35.00',
            'data_desconto' => '2027-01-05',
        ]);
        $arq = (new GeradorCnab240Bb())->gerar(self::CARTEIRA, [$t], 1);
        $l = $this->linhas($arq['conteudo']);
        $this->assertCount(7, $l, 'Header arq + header lote + P + Q + R + trailer lote + trailer arq');
        $p = $l[2];
        $this->assertSame('1', $p[117], 'Código de juros: valor por dia');
        $this->assertSame('11012027', substr($p, 118, 8));
        $this->assertSame('000000000000012', substr($p, 126, 15));
        $this->assertSame('1', $p[141], 'Código de desconto');
        $this->assertSame('05012027', substr($p, 142, 8));
        $this->assertSame('000000000003500', substr($p, 150, 15));

        $r = $l[4];
        $this->assertSame('R', $r[13]);
        $this->assertSame('1', $r[65], 'Multa em valor fixo');
        $this->assertSame('11012027', substr($r, 66, 8));
        $this->assertSame('000000000000700', substr($r, 74, 15));

        $trailerLote = $l[5];
        $this->assertSame('5', $trailerLote[7]);
        $this->assertSame('000005', substr($trailerLote, 17, 6), 'Registros do lote: header + P + Q + R + trailer');
        $trailerArq = $l[6];
        $this->assertSame('000007', substr($trailerArq, 23, 6));
    }

    public function testSemMultaNaoGeraSegmentoR(): void
    {
        $l = $this->linhas((new GeradorCnab240Bb())->gerar(self::CARTEIRA, [$this->titulo()], 1)['conteudo']);
        $this->assertCount(6, $l);
        $this->assertSame('3', $l[2][117], 'Juros isento');
        $this->assertSame('00000000', substr($l[2], 118, 8));
    }

    public function testDescontoSemDataEhRecusado(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new GeradorCnab240Bb())->gerar(self::CARTEIRA, [$this->titulo(['valor_desconto' => '10.00'])], 1);
    }

    public function testEnderecoIncompletoEhRecusadoEmVezDeInventado(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('CEP');
        (new GeradorCnab240Bb())->gerar(self::CARTEIRA, [$this->titulo(['pagador_cep' => ''])], 1);
    }

    public function testSegmentoQLevaEnderecoDoResponsavel(): void
    {
        $l = $this->linhas((new GeradorCnab240Bb())->gerar(self::CARTEIRA, [$this->titulo()], 1)['conteudo']);
        $q = $l[3];
        $this->assertSame('Q', $q[13]);
        $this->assertSame(str_pad('JOSE DA SILVA', 40), substr($q, 33, 40));
        $this->assertSame(str_pad('RUA DAS FLORES, 100', 40), substr($q, 73, 40));
        $this->assertSame('14000000', substr($q, 128, 8));
        $this->assertSame(str_pad('RIBEIRAO PRETO', 15), substr($q, 136, 15));
        $this->assertSame('SP', substr($q, 151, 2));
    }

    public function testRetornoVoltaParaOSequencialDoTitulo(): void
    {
        $this->assertSame('42', CnabBoletoCodigo::sequencialDoRetorno(self::CARTEIRA, '12345670000000042   '));
        $this->assertNull(CnabBoletoCodigo::sequencialDoRetorno(self::CARTEIRA, '76543210000000042'), 'Outro convênio');
        $this->assertNull(CnabBoletoCodigo::sequencialDoRetorno(self::CARTEIRA, ''));
        // Convênio 4: 11 dígitos + DV.
        $c4 = ['convenio' => '1234', 'carteira_cobranca' => '18'] + self::CARTEIRA;
        $nn4 = trim(CnabBoletoCodigo::nossoNumeroRemessa($c4, ['nosso_numero' => '56']));
        $this->assertSame(12, strlen($nn4));
        $this->assertSame('56', CnabBoletoCodigo::sequencialDoRetorno($c4, $nn4));
        $this->assertNull(CnabBoletoCodigo::sequencialDoRetorno($c4, substr($nn4, 0, 11) . (((int) $nn4[11] + 1) % 10)), 'DV errado');
    }

    /** Monta um retorno sintético (T + U) no layout FEBRABAN, como o BB devolve. */
    private function retorno(string $movimento, string $nossoNumero, string $valorPagoCentavos = '0', string $motivo = ''): string
    {
        $header = str_pad('00100000' . str_repeat(' ', 9) . '2' . '12345678000199' . '001234567', 240);
        $t = '0010001' . '3' . '00001' . 'T' . ' ' . $movimento
            . str_pad('', 20) // 18-37 agência/conta
            . str_pad($nossoNumero, 20) // 38-57
            . '7' // 58
            . str_pad('P42', 15) // 59-73
            . '10012027' // 74-81
            . '000000000035000'; // 82-96
        $t = str_pad($t, 198) . '000000000000250' . str_pad($motivo, 10, '0', STR_PAD_RIGHT);
        $t = str_pad($t, 240);
        $u = '0010001' . '3' . '00002' . 'U' . ' ' . $movimento
            . str_repeat('0', 15) . str_repeat('0', 15) . str_repeat('0', 15) . str_repeat('0', 15) // 18-77
            . str_pad($valorPagoCentavos, 15, '0', STR_PAD_LEFT) // 78-92
            . str_pad($valorPagoCentavos, 15, '0', STR_PAD_LEFT) // 93-107
            . str_repeat('0', 30) // 108-137
            . '10012027' . '11012027'; // 138-153
        $u = str_pad($u, 240);
        // Trailer de arquivo termina em brancos: o leitor não pode cortá-los.
        $trailer = str_pad('00199999' . str_repeat(' ', 9) . '000001' . '000004', 240);
        return $header . "\r\n" . $t . "\r\n" . $u . "\r\n" . $trailer . "\r\n";
    }

    public function testParserMapeiaMovimentosDoRetorno(): void
    {
        $p = new ParserCnab240Bb();
        $casos = [
            '02' => 'registro_aceito',
            '03' => 'registro_rejeitado',
            '06' => 'liquidacao',
            '17' => 'liquidacao',
            '09' => 'baixa',
            '28' => 'tarifa',
            '14' => 'alteracao',
            '26' => 'desconhecido',
        ];
        foreach ($casos as $mov => $esperado) {
            $r = $p->interpretar($this->retorno($mov, '12345670000000042'));
            $this->assertTrue($r['ok'], implode('; ', $r['erros']));
            $this->assertSame($esperado, $r['itens'][0]['tipo_evento'], "Movimento {$mov}");
        }
    }

    public function testParserLeLiquidacaoCompleta(): void
    {
        $r = (new ParserCnab240Bb())->interpretar($this->retorno('06', '12345670000000042', '35000'));
        $it = $r['itens'][0];
        $this->assertSame('001', $r['banco']);
        $this->assertSame('001234567', $r['convenio']);
        $this->assertSame('12345670000000042', $it['nosso_numero']);
        $this->assertSame('P42', $it['seu_numero']);
        $this->assertSame('350.00', $it['valor_nominal']);
        $this->assertSame('350.00', $it['valor_pago']);
        $this->assertSame('2.50', $it['valor_tarifa']);
        $this->assertSame('2027-01-10', $it['data_ocorrencia']);
        $this->assertSame('2027-01-11', $it['data_credito']);
        $this->assertSame('42', CnabBoletoCodigo::sequencialDoRetorno(self::CARTEIRA, $it['nosso_numero']));
    }

    public function testEncargosDaConfiguracaoFinanceira(): void
    {
        $cfg = [
            'multa_atraso' => 2.0,
            'juros_mensal' => 1.0,
            'dias_carencia' => 0,
            'desconto_pontualidade_pct' => 10.0,
            'desconto_pontualidade_dia' => 5,
        ];
        $e = CnabTituloService::encargos('350.00', '2027-01-10', $cfg, '2026-12-09');
        $this->assertSame('7.00', $e['valor_multa']);
        $this->assertSame('2027-01-11', $e['data_multa']);
        $this->assertSame('0.12', $e['valor_juros_dia']);
        $this->assertSame('2027-01-11', $e['data_juros']);
        $this->assertSame('35.00', $e['valor_desconto']);
        $this->assertSame('2027-01-05', $e['data_desconto']);

        $comCarencia = CnabTituloService::encargos('350.00', '2027-01-10', ['dias_carencia' => 3] + $cfg, '2026-12-09');
        // O BB não aceita carência: multa e juros sempre a partir do dia seguinte ao vencimento.
        $this->assertSame('2027-01-11', $comCarencia['data_multa']);
        $this->assertSame('2027-01-11', $comCarencia['data_juros']);

        // Desconto até dia 15 com vencimento dia 10: limita ao vencimento.
        $depois = CnabTituloService::encargos('350.00', '2027-01-10', ['desconto_pontualidade_dia' => 15] + $cfg, '2026-12-09');
        $this->assertSame('2027-01-10', $depois['data_desconto']);

        // Prazo do desconto já passou quando o título é criado: sem desconto.
        $atrasado = CnabTituloService::encargos('350.00', '2027-01-10', $cfg, '2027-01-08');
        $this->assertSame('0.00', $atrasado['valor_desconto']);
        $this->assertNull($atrasado['data_desconto']);

        $semNada = CnabTituloService::encargos('350.00', '2027-01-10', [], '2026-12-09');
        $this->assertSame('0.00', $semNada['valor_multa']);
        $this->assertNull($semNada['data_multa']);
        $this->assertNull($semNada['data_juros']);
    }

    public function testValidacaoDeCpfECnpj(): void
    {
        $this->assertTrue(CnabDigito::cpfValido('123.456.789-09'));
        $this->assertTrue(CnabDigito::cpfValido('11144477735'));
        $this->assertFalse(CnabDigito::cpfValido('042.000.000-83'), 'CPF do tenant educa: 1º DV deveria ser 3');
        $this->assertTrue(CnabDigito::cpfValido('04200000032'));
        $this->assertFalse(CnabDigito::cpfValido('111.111.111-11'), 'Sequência repetida');
        $this->assertFalse(CnabDigito::cpfValido('1234567890'));
        $this->assertTrue(CnabDigito::cnpjValido('11.222.333/0001-81'));
        $this->assertTrue(CnabDigito::cnpjValido('12.345.678/0001-95'));
        $this->assertFalse(CnabDigito::cnpjValido('12.345.678/0001-99'));
        $this->assertFalse(CnabDigito::cnpjValido('00000000000000'));
        $this->assertTrue(CnabDigito::documentoValido('11222333000181'));
        $this->assertFalse(CnabDigito::documentoValido('123'));
        $this->assertFalse(CnabDigito::documentoValido(''));
    }

    public function testRemessaRecusaPagadorComCpfInvalido(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('CPF/CNPJ do pagador inválido');
        (new GeradorCnab240Bb())->gerar(self::CARTEIRA, [$this->titulo(['pagador_documento' => '04200000083'])], 1);
    }

    public function testPagadorCnpjVaiComTipo2(): void
    {
        $t = $this->titulo(['pagador_documento' => '11222333000181', 'pagador_tipo_doc' => 2]);
        $l = $this->linhas((new GeradorCnab240Bb())->gerar(self::CARTEIRA, [$t], 1)['conteudo']);
        $this->assertSame('2', $l[3][17]);
        $this->assertSame('011222333000181', substr($l[3], 18, 15));
    }

    public function testVersaoDoLoteCompativelComHeaderDeArquivo(): void
    {
        $l = $this->linhas((new GeradorCnab240Bb())->gerar(self::CARTEIRA, [$this->titulo()], 1)['conteudo']);
        $this->assertSame('084', substr($l[0], 163, 3), 'Header de arquivo 164-166');
        $this->assertSame('043', substr($l[1], 13, 3), 'Header de lote 14-16: 043 acompanha 084');
    }

    /** Campos conferidos no manual "Particularidades BB Leiaute CNAB 240" (nov/2026). */
    public function testCamposConformeManualBb(): void
    {
        $t = $this->titulo(['valor_multa' => '7.00', 'data_multa' => '2027-01-14', 'valor_juros_dia' => '0.12', 'data_juros' => '2027-01-14']);
        $l = $this->linhas((new GeradorCnab240Bb())->gerar(self::CARTEIRA, [$t], 1)['conteudo']);
        [$header, $lote, $p, , $r, $trailerLote] = $l;
        $this->assertSame(str_repeat(' ', 20), substr($header, 191, 20), 'Header 192-211: brancos');
        $this->assertSame('  ', substr($lote, 51, 2), 'Produção: sem TS');
        $this->assertSame(' ', substr($p, 105, 1), 'P 106: DV da agência cobradora em branco');
        $this->assertSame('00', substr($p, 227, 2), 'P 228-229: moeda Real = zeros');
        $this->assertSame('11012027', substr($p, 118, 8), 'P 119-126: juros no máximo no dia seguinte ao vencimento');
        $this->assertSame('11012027', substr($r, 66, 8), 'R 67-74: multa no vencimento ou dia seguinte');
        $this->assertSame('0', substr($r, 230, 1), 'R 231: zeros');
        $this->assertSame('000005', substr($trailerLote, 17, 6));
        $this->assertSame(str_repeat(' ', 217), substr($trailerLote, 23), 'Trailer de lote 24-240 sem totais');
        foreach ($l as $linha) {
            $this->assertSame(240, strlen($linha));
        }
    }

    public function testCarteiraEmHomologacaoGeraRemessaDeTesteTs(): void
    {
        $carteira = ['ambiente_operacional' => 'homologacao'] + self::CARTEIRA;
        $l = $this->linhas((new GeradorCnab240Bb())->gerar($carteira, [$this->titulo()], 1)['conteudo']);
        $this->assertSame('001234567001417019TS', substr($l[1], 33, 20), 'Header de lote 34-53 com TS');
        $this->assertSame('001234567001417019  ', substr($l[0], 32, 20), 'Header de arquivo não leva TS');
    }

    /** CNPJ alfanumérico (Receita Federal, jul/2026). Exemplo oficial: 12.ABC.345/01DE-35. */
    public function testCnpjAlfanumerico(): void
    {
        $this->assertTrue(CnabDigito::cnpjValido('12.ABC.345/01DE-35'));
        $this->assertTrue(CnabDigito::documentoValido('12abc34501de35'), 'Minúsculas e sem pontuação');
        $this->assertFalse(CnabDigito::cnpjValido('12.ABC.345/01DE-36'), 'DV errado');
        $this->assertFalse(CnabDigito::cnpjValido('12.ABC.345/01DE-3A'), 'DV não pode ter letra');
        $this->assertFalse(CnabDigito::documentoValido('1234567890A'), 'CPF não tem letra');
        $this->assertTrue(CnabDigito::cnpjValido('11.222.333/0001-81'), 'CNPJ numérico continua valendo');

        $t = $this->titulo(['pagador_documento' => '12.ABC.345/01DE-35', 'pagador_tipo_doc' => 2]);
        $l = $this->linhas((new GeradorCnab240Bb())->gerar(self::CARTEIRA, [$t], 1)['conteudo']);
        $q = $l[3];
        $this->assertSame('2', $q[17], 'Tipo de inscrição: CNPJ');
        $this->assertSame('012ABC34501DE35', substr($q, 18, 15), 'Alfanumérico, zeros à esquerda');

        $carteira = ['documento_beneficiario' => '12.ABC.345/01DE-35'] + self::CARTEIRA;
        $l = $this->linhas((new GeradorCnab240Bb())->gerar($carteira, [$this->titulo()], 1)['conteudo']);
        $this->assertSame('212ABC34501DE35', substr($l[0], 17, 15), 'Header de arquivo 18-32');
        $this->assertSame('2012ABC34501DE35', substr($l[1], 17, 16), 'Header de lote 18-33');
    }

    public function testDocumentoDaUnidadeMantemLetrasDoCnpj(): void
    {
        $this->assertSame('12ABC34501DE35', \App\Dominio\Escola\Services\BeneficiarioUnidadeService::documento('12.abc.345/01de-35'));
        $this->assertSame('11222333000181', \App\Dominio\Escola\Services\BeneficiarioUnidadeService::documento('11.222.333/0001-81'));
        $this->assertSame('14000000', \App\Dominio\Escola\Services\BeneficiarioUnidadeService::digitos('14000-000'), 'CEP continua só dígitos');
    }
}
