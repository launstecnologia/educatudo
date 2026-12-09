<?php

namespace Tests\Modulos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Servicos\PerfilTributarioFiscal;
use App\Modulos\EducaFiscal\Servicos\RateioFiscal;
use App\Modulos\EducaFiscal\Servicos\ResolvedorPerfilTributario;
use App\Modulos\EducaFiscal\Servicos\SeparadorDocumentoFiscal;
use PHPUnit\Framework\TestCase;

/**
 * Fase 6 sem rede. O perfil não entra em nota sem aprovação e sem classificação gravada.
 */
final class EducaFiscalFase06Test extends TestCase
{
    public function testPerfilSoValeDepoisDaAprovacaoENaoInventaReducao(): void
    {
        $resolvedor = new ResolvedorPerfilTributario();
        $contexto = $this->contexto();
        $rascunho = $this->perfil(1, '2026-01-01', '2026-12-31');
        try {
            $resolvedor->resolver([$rascunho], 7, $contexto, '2026-06-01');
            $this->fail('Perfil sem aprovação não resolve.');
        } catch (FiscalException $e) {
            $this->assertSame('perfil_nao_aprovado', $e->codigo);
        }

        $aprovado = PerfilTributarioFiscal::aprovar($rascunho, 15, new \DateTimeImmutable('2026-12-04 10:00:00'));
        $resolvido = $resolvedor->resolver([$aprovado], 7, $contexto, '2026-06-01');
        $this->assertSame(15, $resolvido['aprovado_por']);
        $this->assertSame('49111090', $resolvido['item']['codigo_ncm']);
        $this->assertArrayNotHasKey('ibs_cbs_classificacao_tributaria', $resolvido['item']);
        $this->assertStringNotContainsString('410007', (string) json_encode($resolvido));
        $this->assertStringNotContainsString('410008', (string) json_encode($resolvido));

        $comIbs = $this->perfil(2, '2027-01-01', null);
        $comIbs['item']['ibs_cbs_situacao_tributaria'] = '200';
        $comIbs['item']['ibs_cbs_classificacao_tributaria'] = '200003';
        $comIbs['item']['ibs_uf_percentual_reducao_aliquota'] = '40.0000';
        $comIbs['item']['ibs_cbs_base_calculo'] = '100.00';
        $aprovadoIbs = PerfilTributarioFiscal::aprovar($comIbs, 15, new \DateTimeImmutable('2026-12-04 10:00:00'));
        $futuro = $resolvedor->resolver([$aprovado, $aprovadoIbs], 7, $contexto, '2027-02-01');
        $this->assertSame(2, $futuro['versao']);
        $this->assertSame('40.0000', $futuro['item']['ibs_uf_percentual_reducao_aliquota']);
        $this->assertArrayNotHasKey('ibs_uf_aliquota_efetiva', $futuro['item']);
        $this->assertArrayNotHasKey('ibs_valor_total', $futuro['item']);

        $noMeio = $resolvedor->resolver([$aprovado, $aprovadoIbs], 7, $contexto, '2026-06-01');
        $this->assertSame(1, $noMeio['versao']);

        $outro = $aprovado;
        $outro['versao'] = 3;
        try {
            $resolvedor->resolver([$aprovado, $outro], 7, $contexto, '2026-06-01');
            $this->fail('Dois perfis aprovados na mesma vigência.');
        } catch (FiscalException $e) {
            $this->assertSame('perfil_ambiguo', $e->codigo);
        }

        $imune = $this->perfil(4, '2026-01-01', null);
        $imune['item']['ibs_cbs_situacao_tributaria'] = '410';
        $imune['item']['ibs_cbs_classificacao_tributaria'] = '410008';
        $imune['item']['ibs_uf_percentual_reducao_aliquota'] = '100.00';
        try {
            PerfilTributarioFiscal::conferir($imune);
            $this->fail('CST 410 não recebe redução.');
        } catch (FiscalException $e) {
            $this->assertSame('grupo_indevido', $e->codigo);
        }
        $semClasse = $this->perfil(5, '2026-01-01', null);
        $semClasse['item']['ibs_uf_percentual_reducao_aliquota'] = '40.00';
        try {
            PerfilTributarioFiscal::conferir($semClasse);
            $this->fail('Redução sem classificação.');
        } catch (FiscalException $e) {
            $this->assertSame('reducao_sem_classificacao', $e->codigo);
        }
        $calculado = $this->perfil(6, '2026-01-01', null);
        $calculado['item']['ibs_valor_total'] = '1.00';
        try {
            PerfilTributarioFiscal::conferir($calculado);
            $this->fail('Valor total de IBS é calculado pela Focus.');
        } catch (FiscalException $e) {
            $this->assertSame('campo_calculado', $e->codigo);
        }
    }

    public function testRateioFechaEPedidoMistoNaoEmite(): void
    {
        $rateado = RateioFiscal::distribuir([
            ['produto_id' => 1, 'valor_bruto' => '10.00'],
            ['produto_id' => 2, 'valor_bruto' => '10.00'],
            ['produto_id' => 3, 'valor_bruto' => '10.00'],
        ], '0.10', '0.01', '0.00');
        $this->assertSame('0.03', $rateado[0]['frete']);
        $this->assertSame('0.03', $rateado[1]['frete']);
        $this->assertSame('0.04', $rateado[2]['frete']);
        $this->assertSame('0.00', $rateado[0]['desconto']);
        $this->assertSame('0.01', $rateado[2]['desconto']);
        $this->assertSame('0.10', $this->somar($rateado, 'frete'));
        $this->assertSame('0.01', $this->somar($rateado, 'desconto'));

        $perfil = PerfilTributarioFiscal::aprovar($this->perfil(1, '2026-01-01', null), 15, new \DateTimeImmutable('2026-12-04 10:00:00'));
        $separado = SeparadorDocumentoFiscal::separar([
            ['produto_id' => 1, 'tipo' => 'servico', 'nome' => 'aula'],
            ['produto_id' => 2, 'tipo' => 'fisico', 'nome' => 'apostila', 'perfil' => $perfil],
            ['produto_id' => 3, 'tipo' => 'fisico', 'nome' => 'livro'],
        ]);
        $this->assertCount(1, $separado['nfse']);
        $this->assertSame(2, $separado['nfe'][0]['produto_id']);
        $this->assertSame('perfil_ausente', $separado['erros'][0]['codigo']);
        $falso = $perfil;
        $falso['aprovado_por'] = 0;
        $recusado = SeparadorDocumentoFiscal::separar([
            ['produto_id' => 9, 'tipo' => 'fisico', 'perfil' => $falso],
        ]);
        $this->assertSame([], $recusado['nfe']);
        $this->assertSame('aprovacao_ausente', $recusado['erros'][0]['codigo']);
        $this->assertStringNotContainsString('410008', (string) json_encode($separado));
    }

    /** @param list<array<string,mixed>> $itens */
    private function somar(array $itens, string $campo): string
    {
        $total = '0.00';
        foreach ($itens as $item) {
            $total = \App\Modulos\EducaFiscal\Servicos\DinheiroFiscal::somar($total, (string) $item[$campo]);
        }
        return $total;
    }

    /** @return array<string,mixed> */
    private function perfil(int $versao, string $de, ?string $ate): array
    {
        return [
            'produto_id' => 7,
            'versao' => $versao,
            'vigente_de' => $de,
            'vigente_ate' => $ate,
            'contexto' => $this->contexto(),
            'item' => [
                'codigo_ncm' => '49111090',
                'cfop' => '5102',
                'icms_origem' => 0,
                'icms_situacao_tributaria' => '41',
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function contexto(): array
    {
        return [
            'uf_origem' => 'SP',
            'uf_destino' => 'SP',
            'consumidor' => true,
            'regime' => 'simples_nacional',
            'operacao' => 'venda',
        ];
    }
}
