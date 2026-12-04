<?php

namespace Tests\Modulos;

use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Servicos\TesteSandboxService;
use PHPUnit\Framework\TestCase;

final class BancarioSandboxPainelTest extends TestCase
{
    public function testInterpretaPagadorEValorSemChamarOBanco(): void
    {
        $lido = TesteSandboxService::interpretar([
            'integracao_id' => '4',
            'metodo' => 'bolepix',
            'valor_original' => '10',
            'valor_desconto' => '',
            'data_vencimento' => '2026-12-20',
            'tipo_inscricao' => '1',
            'numero_inscricao' => '123.456.789-09',
            'nome_pagador' => 'Pagador teste',
            'referencia' => '1700000001',
        ]);

        $this->assertSame(4, $lido['integracao_id']);
        $this->assertSame(1, $lido['pagador']->tipoInscricao);
        $this->assertSame('12345678909', $lido['pagador']->numeroInscricao);
        $this->assertSame('bolepix', $lido['pedido']->metodo);
        $this->assertSame('10.00', $lido['pedido']->valorOriginal);
        $this->assertSame('0.00', $lido['pedido']->valorDesconto);
        $this->assertSame('0.00', $lido['pedido']->valorMulta);
        $this->assertSame('cobranca', $lido['pedido']->origemTipo);
        $this->assertSame(1700000001, $lido['pedido']->origemId);
    }

    public function testRecusaDescontoMaiorEDocumentoCurto(): void
    {
        try {
            TesteSandboxService::interpretar($this->base(['valor_desconto' => '20.00', 'valor_original' => '10.00']));
            $this->fail('desconto maior deveria falhar');
        } catch (BancarioException $e) {
            $this->assertSame('regra_invalida', $e->codigo);
        }

        try {
            TesteSandboxService::interpretar($this->base(['tipo_inscricao' => '2', 'numero_inscricao' => '123']));
            $this->fail('cnpj curto deveria falhar');
        } catch (BancarioException $e) {
            $this->assertSame('pagador_invalido', $e->codigo);
        }
    }

    /** @param array<string,string> $troca */
    private function base(array $troca): array
    {
        return $troca + [
            'integracao_id' => '1',
            'metodo' => 'boleto',
            'valor_original' => '10.00',
            'data_vencimento' => '2026-12-20',
            'tipo_inscricao' => '1',
            'numero_inscricao' => '12345678909',
            'referencia' => '1700000002',
        ];
    }
}
