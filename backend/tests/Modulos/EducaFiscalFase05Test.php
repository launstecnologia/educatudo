<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Repositorios\ArmazenamentoIntencaoMemoria;
use App\Modulos\EducaFiscal\Servicos\IntencaoFiscalService;
use App\Modulos\EducaFiscal\Servicos\LoteFinanceiroFiscal;
use PHPUnit\Framework\TestCase;

/**
 * Fase 5 sem rede e sem tela. A parcela liquidada não abre outra nota.
 */
final class EducaFiscalFase05Test extends TestCase
{
    public function testLoteNaoDuplicaNotaNemCancelaNoEstorno(): void
    {
        $memoria = new ArmazenamentoIntencaoMemoria();
        $lote = new LoteFinanceiroFiscal(new IntencaoFiscalService($memoria));
        $agora = new \DateTimeImmutable('2026-12-04 10:00:00');
        $parcelas = [
            $this->parcela(30, 'pendente'),
            $this->parcela(30, 'pendente'),
            $this->parcela(31, 'vencido'),
            $this->parcela(32, 'renegociado'),
        ];

        $previa = $lote->previa($this->regra(), $parcelas, $agora);
        $this->assertSame('pronta', $previa[0]['situacao']);
        $this->assertSame('fin:parcela:30', $previa[0]['chave_negocio']);
        $this->assertSame('2026-12', $previa[0]['competencia']);
        $this->assertSame('90.00', $previa[0]['total']);
        $this->assertSame('90.00', $previa[0]['valor_fiscal']);
        $this->assertSame('duplicata_no_lote', $previa[1]['codigo']);
        $this->assertSame('inadimplente', $previa[2]['codigo']);
        $this->assertSame('cobranca_encerrada', $previa[3]['codigo']);
        $this->assertSame([], $memoria->documentos);

        $primeiro = $lote->confirmar($this->regra(), $parcelas, $agora, [30 => 'MENSAL30'], 1, 1, 'homologacao');
        $this->assertSame(1, $primeiro['novos']);
        $this->assertCount(1, $memoria->documentos);
        $this->assertCount(1, $memoria->outbox);
        $documento = $memoria->documentos[1];
        $this->assertSame('MENSAL30', $documento['referencia']);
        $this->assertSame('fin:parcela:30', $documento['chave_negocio']);
        $this->assertSame('90.00', $documento['snapshot']['servico']['valor_servicos']);
        $this->assertSame('52998224725', $documento['snapshot']['tomador']['cpf']);
        $this->assertSame('Responsavel', $documento['snapshot']['tomador']['razao_social']);
        $this->assertStringNotContainsString('39053344705', (string) json_encode($memoria->outbox));

        $paga = $this->parcela(30, 'pago');
        $paga['data_pagamento'] = '2026-12-15';
        $paga['valor_pago'] = '90.00';
        $deNovo = $lote->confirmar($this->regra(), [$paga], $agora, [30 => 'OUTRAREF'], 1, 1, 'homologacao');
        $this->assertSame(0, $deNovo['novos']);
        $this->assertSame(1, $deNovo['repetidos']);
        $this->assertSame(1, $deNovo['documentos'][0]);
        $this->assertSame('MENSAL30', $memoria->documentos[1]['referencia']);
        $this->assertCount(1, $memoria->outbox);

        $estorno = $lote->tratarEstorno($this->regra(), $memoria->documentos[1]);
        $this->assertSame('nao_cancela', $estorno['acao']);
        $this->assertSame('na_fila', $memoria->documentos[1]['situacao']);
        $this->assertCount(1, $memoria->outbox);
    }

    public function testDescontoTomadorEPagamentoParcialSeguemARegraGravada(): void
    {
        $lote = new LoteFinanceiroFiscal(new IntencaoFiscalService(new ArmazenamentoIntencaoMemoria()));
        $agora = new \DateTimeImmutable('2026-12-04 10:00:00');
        $semAbater = $this->regra();
        $semAbater['descontos']['incondicional'] = 'nao_abate';
        $previa = $lote->previa($semAbater, [$this->parcela(40, 'pendente')], $agora);
        $this->assertSame('100.00', $previa[0]['valor_fiscal']);
        $this->assertSame('90.00', $previa[0]['total']);
        $this->assertSame('100.00', $previa[0]['base_tributavel']);

        $condicional = $this->parcela(41, 'pendente');
        $condicional['valor_condicional'] = '10.00';
        $condicional['condicional_cumprido'] = true;
        $cumprido = $lote->previa($this->regra(), [$condicional], $agora);
        $this->assertSame('80.00', $cumprido[0]['valor_fiscal']);

        $aluno = $this->parcela(42, 'pendente');
        unset($aluno['responsavel']['cpf']);
        $semDocumento = $lote->previa($this->regra(), [$aluno], $agora);
        $this->assertSame('tomador_incompleto', $semDocumento[0]['codigo']);

        $uniforme = $this->parcela(43, 'pendente');
        $uniforme['categoria'] = 'uniforme';
        $fora = $lote->previa($this->regra(), [$uniforme], $agora);
        $this->assertSame('categoria_fora', $fora[0]['codigo']);

        $regraPagamento = $this->regra();
        $regraPagamento['gatilho'] = 'pagamento';
        $regraPagamento['parcial'] = 'nao_emite';
        $parcial = $this->parcela(44, 'pago');
        $parcial['data_pagamento'] = '2026-12-04';
        $parcial['valor_pago'] = '40.00';
        $bloqueado = $lote->previa($regraPagamento, [$parcial], $agora);
        $this->assertSame('pagamento_parcial', $bloqueado[0]['codigo']);

        $quebrado = $this->parcela(45, 'pendente');
        $quebrado['valor_nominal'] = 100.10;
        $numero = $lote->previa($this->regra(), [$quebrado], $agora);
        $this->assertSame('campo_invalido', $numero[0]['codigo']);

        $peloRelogio = $this->regra();
        $peloRelogio['data_emissao'] = 'agora';
        $memoria = new ArmazenamentoIntencaoMemoria();
        $confirmado = (new LoteFinanceiroFiscal(new IntencaoFiscalService($memoria)))->confirmar(
            $peloRelogio,
            [$this->parcela(46, 'pendente')],
            new \DateTimeImmutable('2026-12-04 15:00:00', new \DateTimeZone('UTC')),
            [46 => 'MENSAL46'],
            1,
            1,
            'homologacao'
        );
        $this->assertSame(1, $confirmado['novos']);
        $this->assertSame('2026-12-04T12:00:00-03:00', $memoria->documentos[1]['snapshot']['data_emissao']);
    }

    /** @return array<string,mixed> */
    private function regra(): array
    {
        return [
            'gatilho' => 'competencia',
            'competencia' => 'vencimento',
            'tomador' => 'responsavel',
            'inadimplencia' => 'nao_emite',
            'parcial' => 'nao_emite',
            'estorno' => 'nao_cancela',
            'base' => 'igual_valor_fiscal',
            'bolsa_integral' => 'nao_emite',
            'tipo' => 'nfse',
            'data_emissao' => 'vencimento',
            'fuso' => '-03:00',
            'iss_retido' => false,
            'categorias' => ['mensalidade'],
            'descontos' => [
                'incondicional' => 'abate_servico',
                'condicional' => 'so_se_cumprido',
                'juros' => 'fora',
                'multa' => 'fora',
            ],
            'servico' => [
                'natureza_operacao' => '1',
                'optante_simples_nacional' => false,
                'item_lista_servico' => '0107',
                'codigo_municipio' => '3550308',
                'prestador' => ['cnpj' => '12345678000199', 'inscricao_municipal' => '12345'],
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function parcela(int $id, string $status): array
    {
        return [
            'id' => $id,
            'categoria' => 'mensalidade',
            'status' => $status,
            'descricao' => 'Mensalidade',
            'valor_nominal' => '100.00',
            'valor_desconto' => '10.00',
            'valor_cobrado' => '90.00',
            'juros_aplicado' => '5.00',
            'multa_aplicada' => '2.00',
            'data_vencimento' => '2026-12-10',
            'valor_condicional' => '0.00',
            'condicional_cumprido' => false,
            'responsavel' => ['cpf' => '529.982.247-25', 'razao_social' => 'Responsavel'],
            'aluno' => ['cpf' => '39053344705', 'razao_social' => 'Aluno'],
        ];
    }
}
