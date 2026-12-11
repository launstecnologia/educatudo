<?php

namespace Tests;

use App\Modulos\Boletins\Services\StatusPeriodoBoletim;
use App\Modulos\EventosAvaliativos\Models\BoletimLayout;
use PHPUnit\Framework\TestCase;

/**
 * Decisão 26 (Item 2, parecer da volta 2): o status do período no boletim.
 * Padrão novo pelo ano letivo do boletim (2027 em diante: nenhum); 2026 ou antes como hoje.
 */
class StatusPeriodoBoletimTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Escopo do Item 2: o comportamento testado aqui é o do padrão Educa.
        \App\Core\PadraoEduca::definir(true);
    }

    protected function tearDown(): void
    {
        \App\Core\PadraoEduca::definir(null);
        parent::tearDown();
    }

    /** @return list<array<string,mixed>> faixas do layout padrão trimestral */
    private function faixasTrimestrais(): array
    {
        $faixas = [];
        foreach ([1 => '1º Trimestre', 2 => '2º Trimestre', 3 => '3º Trimestre'] as $n => $nome) {
            $faixas[] = ['nome' => $nome, 'colunas' => [
                ['codigo' => $n . '_media', 'nome' => 'Média', 'peca' => 'media', 'periodo' => $n],
                ['codigo' => $n . '_faltas', 'nome' => 'Faltas', 'peca' => 'faltas', 'periodo' => $n],
                ['codigo' => $n . '_situacao', 'nome' => 'Situação', 'peca' => 'situacao', 'periodo' => $n],
            ]];
        }
        $faixas[] = ['nome' => 'Final', 'colunas' => [
            ['codigo' => 'final_media', 'nome' => 'Média', 'peca' => 'media', 'periodo' => 0],
            ['codigo' => 'final_situacao', 'nome' => 'Situação', 'peca' => 'situacao', 'periodo' => 0],
        ]];

        return $faixas;
    }

    /** @param list<array<string,mixed>> $faixas */
    private function codigos(array $faixas): array
    {
        $out = [];
        foreach ($faixas as $f) {
            foreach ($f['colunas'] as $c) {
                $out[] = $c['codigo'];
            }
        }

        return $out;
    }

    /** O padrão segue o ano letivo do boletim, nunca a data de hoje. */
    public function testPadraoPeloAnoDoBoletim(): void
    {
        self::assertSame('coluna', StatusPeriodoBoletim::modoPelosDados(null, 2026, '2027'), '2026 fica como hoje, mesmo reimpresso em 2027');
        self::assertSame('coluna', StatusPeriodoBoletim::modoPelosDados(null, 2019, '2027'));
        self::assertSame('nenhum', StatusPeriodoBoletim::modoPelosDados(null, 2027, '2027'));
        self::assertSame('coluna', StatusPeriodoBoletim::modoPelosDados('coluna', 2027, '2027'), 'a escola liga');
        self::assertSame('rodape', StatusPeriodoBoletim::modoPelosDados('rodape', 2026, '2027'));
        self::assertSame('coluna', StatusPeriodoBoletim::modoPelosDados(null, 2027, ''), 'sem a migração, o padrão de hoje');
    }

    /** 2027 sem personalização: some a situação dos períodos; a coluna final fica. */
    public function testNenhumTiraOStatusDoPeriodoEMantemOFinal(): void
    {
        [$faixas, $rodape] = StatusPeriodoBoletim::aplicarNasFaixas($this->faixasTrimestrais(), 'nenhum');
        self::assertSame(['1_media', '1_faltas', '2_media', '2_faltas', '3_media', '3_faltas', 'final_media', 'final_situacao'], $this->codigos($faixas));
        self::assertSame([], $rodape);

        [$igual] = StatusPeriodoBoletim::aplicarNasFaixas($this->faixasTrimestrais(), 'coluna');
        self::assertSame($this->codigos($this->faixasTrimestrais()), $this->codigos($igual), '2026: como hoje');
    }

    /** Cenário (b): bimestral no rodapé; a linha diz as matérias abaixo da média no período. */
    public function testRodapeBimestral(): void
    {
        $faixas = [];
        foreach ([1, 2, 3, 4] as $n) {
            $faixas[] = ['nome' => $n . 'º Bimestre', 'colunas' => [
                ['codigo' => $n . '_media', 'nome' => 'Média', 'peca' => 'media', 'periodo' => $n],
                ['codigo' => $n . '_situacao', 'nome' => 'Situação', 'peca' => 'situacao', 'periodo' => $n],
            ]];
        }
        [$sem, $rodape] = StatusPeriodoBoletim::aplicarNasFaixas($faixas, 'rodape');
        self::assertSame(['1_media', '2_media', '3_media', '4_media'], $this->codigos($sem));
        self::assertSame([1 => '1º Bimestre', 2 => '2º Bimestre', 3 => '3º Bimestre', 4 => '4º Bimestre'], $rodape);

        $linhas = StatusPeriodoBoletim::linhasDoRodape(
            ['Matemática' => [1 => 5.5, 2 => 7.0], 'História' => [1 => 8.0, 2 => 6.0]],
            6.0,
            [1 => '1º Bimestre', 2 => '2º Bimestre', 3 => '3º Bimestre']
        );
        self::assertCount(2, $linhas, 'período sem nota não entra');
        self::assertStringContainsString('Matemática', $linhas[0]);
        self::assertStringNotContainsString('História', $linhas[0]);
        self::assertStringNotContainsString('Reprovado', $linhas[0], 'no período não existe reprovado (ajuste 1)');
        self::assertSame('2º Bimestre: todas as matérias atingiram a média.', $linhas[1]);
    }

    /** Layout personalizado fica como está: a comparação é com as colunas do padrão do ano. */
    public function testPersonalizadoPelasColunas(): void
    {
        $padrao = [['nome' => '1º', 'colunas' => ['1_media', '1_situacao']], ['nome' => 'Final', 'colunas' => ['final_media']]];
        $mesmo = [['nome' => 'Outro nome', 'colunas' => ['1_situacao', '1_media']], ['nome' => 'Final', 'colunas' => ['final_media']]];
        self::assertSame(BoletimLayout::codigosDasLinhas($padrao), BoletimLayout::codigosDasLinhas($mesmo), 'renomear faixa não é personalizar colunas');
        self::assertNotSame(BoletimLayout::codigosDasLinhas($padrao), BoletimLayout::codigosDasLinhas([['nome' => '1º', 'colunas' => ['1_media']]]));
    }

    /** Boletim gerado: a coluna de período posta pela escola segue, salvo "não mostrar" ou "rodapé" no ano. */
    public function testGeradoLeAMesmaOpcao(): void
    {
        self::assertFalse(StatusPeriodoBoletim::colunaDoPeriodoNoGerado(false, 2026), 'usar_resultado_aprovacao desligado');
    }

    /** Ajuste 1: o boletim gerado não desenha o rodapé, então a configuração não oferece "No rodapé". */
    public function testBoletimGeradoNaoOfereceRodape(): void
    {
        self::assertSame(['nenhum', 'coluna'], array_keys(StatusPeriodoBoletim::opcoesDoGerado(null)));
        self::assertSame('', StatusPeriodoBoletim::aceitoNoGerado('rodape', null), 'escolher rodapé agora não grava');
        self::assertSame('coluna', StatusPeriodoBoletim::aceitoNoGerado('coluna', null));
        // O ano que já tinha "No rodapé" continua com ele, avisado.
        self::assertArrayHasKey('rodape', StatusPeriodoBoletim::opcoesDoGerado('rodape'));
        self::assertSame('rodape', StatusPeriodoBoletim::aceitoNoGerado('rodape', 'rodape'));
    }
}
