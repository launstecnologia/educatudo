<?php

namespace Tests\Modulos;

use App\Modulos\Cnab\Bb\Util\CnabBoletoCodigo;
use App\Modulos\Cnab\Bb\Util\CnabDigito;
use App\Modulos\Cnab\Bb\Util\CnabFatorVencimento;
use App\Modulos\Cnab\Bb\Util\CnabCodigoBarrasItf;
use PHPUnit\Framework\TestCase;

/**
 * Algoritmos oficiais BB / FEBRABAN — sem API bancária e sem banco de dados.
 */
final class CnabBbBoletoAlgoritmosTest extends TestCase
{
    public function testFatorVencimentoReinicio22022025(): void
    {
        $this->assertSame('1000', CnabFatorVencimento::de('2025-02-22'));
        $this->assertSame('1001', CnabFatorVencimento::de('2025-02-23'));
        $this->assertSame('1009', CnabFatorVencimento::de('2025-03-03'));
    }

    public function testFatorClassicoAntesDoReinicio(): void
    {
        // 07/10/1997 = 0000; 08/10/1997 = 0001
        $this->assertSame('0000', CnabFatorVencimento::de('1997-10-07'));
        $this->assertSame('0001', CnabFatorVencimento::de('1997-10-08'));
    }

    public function testModulo10EModulo11CodigoBarras(): void
    {
        $this->assertSame(7, CnabDigito::modulo10('00191'));
        // Exemplo oficial Doc5175 Anexo V/VI
        $barrasOficial = '00193373700000001000500940144816060680935031';
        $semDv = substr($barrasOficial, 0, 4) . substr($barrasOficial, 5);
        $this->assertSame(3, CnabDigito::modulo11CodigoBarras($semDv));
        $this->assertSame('3', $barrasOficial[4]);
    }

    /** Anexo XI Doc5175 — Nosso Número 05009401448-1 */
    public function testModulo11NossoNumeroAnexoXi(): void
    {
        $this->assertSame(1, CnabDigito::modulo11Bb('05009401448'));
    }

    public function testCampoLivreConvenio7(): void
    {
        $carteira = [
            'convenio' => '1234567',
            'carteira_cobranca' => '17',
            'agencia' => '1234',
            'numero_conta' => '12345678',
        ];
        $titulo = [
            'nosso_numero' => '123',
            'valor_nominal' => 350.00,
            'data_vencimento' => '2025-03-03',
        ];
        $b = CnabBoletoCodigo::montar($carteira, $titulo);

        $this->assertSame(25, strlen($b['campo_livre']));
        $this->assertSame('0000001234567000000012317', $b['campo_livre']);
        $this->assertSame('12345670000000123', $b['nosso_numero_base']);
        $this->assertSame('0000000123', $b['sequencial']);
        $this->assertSame(44, strlen($b['codigo_barras']));
        $this->assertSame(47, strlen($b['linha_digitavel_numeros']));
        $this->assertTrue(CnabBoletoCodigo::validarBarrasELinha($b['codigo_barras'], $b['linha_digitavel']));
        $this->assertSame('1009', $b['fator_vencimento']);
    }

    public function testCampoLivreConvenio4(): void
    {
        $carteira = [
            'convenio' => '1234',
            'carteira_cobranca' => '18',
            'agencia' => '452',
            'numero_conta' => '876543',
        ];
        $titulo = [
            'nosso_numero' => '56',
            'valor_nominal' => 100.00,
            'data_vencimento' => '2025-02-22',
        ];
        $b = CnabBoletoCodigo::montar($carteira, $titulo);
        // NN(11)=12340000056 + ag(4)=0452 + conta(8)=00876543 + cart(2)=18
        $this->assertSame('1234000005604520087654318', $b['campo_livre']);
        $this->assertTrue(CnabBoletoCodigo::validarBarrasELinha($b['codigo_barras'], $b['linha_digitavel']));
    }

    public function testCampoLivreConvenio6(): void
    {
        $carteira = [
            'convenio' => '123456',
            'carteira_cobranca' => '17',
            'agencia' => '1',
            'numero_conta' => '99',
        ];
        $titulo = [
            'nosso_numero' => '7',
            'valor_nominal' => 1.00,
            'data_vencimento' => '2025-02-22',
        ];
        $b = CnabBoletoCodigo::montar($carteira, $titulo);
        // NN(11)=12345600007 + ag=0001 + conta=00000099 + cart=17
        $this->assertSame('1234560000700010000009917', $b['campo_livre']);
        $this->assertTrue(CnabBoletoCodigo::validarBarrasELinha($b['codigo_barras'], $b['linha_digitavel']));
    }

    public function testMesmoSequencialNaRemessaENoBoleto(): void
    {
        $carteira = [
            'convenio' => '3128557',
            'carteira_cobranca' => '17',
            'agencia' => '3381',
            'numero_conta' => '12345',
        ];
        $titulo = ['nosso_numero' => '0000000042', 'valor_nominal' => 200.5, 'data_vencimento' => '2025-06-10'];
        $b = CnabBoletoCodigo::montar($carteira, $titulo);
        $this->assertSame('0000000042', $b['sequencial']);
        $this->assertStringEndsWith('0000000042', $b['nosso_numero_base']);
        $this->assertStringContainsString('31285570000000042', $b['campo_livre']);
    }

    public function testItfGeraSvgEPng(): void
    {
        $svg = CnabCodigoBarrasItf::svg('00190', 40, 1.0);
        $this->assertStringContainsString('<svg', $svg);
        $uri = CnabCodigoBarrasItf::pngDataUri('00191234567890123456789012345678901234567890', 40, 1.0);
        $this->assertStringStartsWith('data:image/', $uri);
    }
}
