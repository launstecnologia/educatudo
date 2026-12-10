<?php

namespace Tests;

use App\Modulos\Fechamento\Services\NotaFinalSaida;
use PHPUnit\Framework\TestCase;

/**
 * O boletim e o portal mostram a mesma média anual e a mesma nota final do fechamento.
 * A fórmula gravada no documento não substitui a regra de aprovação.
 */
class BoletimNotaDoFechamentoTest extends TestCase
{
    private string $oraculo;

    protected function setUp(): void
    {
        $this->oraculo = \Tests\Oraculo::dir() ?? dirname(__DIR__, 2) . '/especificacoes/oraculo';
    }

    public function testGeografia2020UsaANotaDoFechamentoENaoAFormulaGravada(): void
    {
        $colunas = $this->colunasTrimestrais();
        $codigos = NotaFinalSaida::codigosAnuais($this->comoVeioDoBanco($colunas));
        $this->assertSame('media_4', $codigos['ma']);
        $this->assertSame('pf', $codigos['rf']);
        $this->assertSame('media_5', $codigos['nf']);

        $regra = $this->regra();
        $notas = [
            'media_bim' => 4.0,
            'rec1' => 5.0,
            'media_final' => 4.0,
            'rec2' => 5.5,
            'media_3' => 6.0,
            'media_4' => 4.67,
            'pf' => 8.0,
            'media_5' => 6.34,
        ];
        $calculado = NotaFinalSaida::daGeracao($regra, $notas, $colunas);
        $this->assertEqualsWithDelta(5.5, (float) $calculado['ma'], 0.001);
        $this->assertEqualsWithDelta(6.8, (float) $calculado['nf'], 0.001);

        $linhas = NotaFinalSaida::aplicarAnuais([[
            'materia_id' => 5,
            'materia_nome' => 'Geografia',
            'notas' => $notas,
        ], [
            'materia_id' => 11,
            'materia_nome' => 'Física',
            'notas' => ['media_4' => 6.2, 'media_5' => 6.4, 'media_bim' => 6.0],
        ]], $codigos, [[
            'materia_id' => 5,
            'materia_nome' => 'Geografia',
            'media' => 5.5,
            'media_final' => 6.8,
        ], [
            'materia_id' => 11,
            'materia_nome' => 'Física',
            'media' => 5.5,
            'media_final' => 5.5,
        ]]);

        $this->assertEqualsWithDelta(5.5, (float) $linhas[0]['notas']['media_4'], 0.001);
        $this->assertEqualsWithDelta(6.8, (float) $linhas[0]['notas']['media_5'], 0.001);
        $this->assertEqualsWithDelta(4.0, (float) $linhas[0]['notas']['media_bim'], 0.001);
        $this->assertEqualsWithDelta(8.0, (float) $linhas[0]['notas']['pf'], 0.001);
        $this->assertEqualsWithDelta(5.5, (float) $linhas[1]['notas']['media_4'], 0.001);
        $this->assertEqualsWithDelta(5.5, (float) $linhas[1]['notas']['media_5'], 0.001);
        $this->assertEqualsWithDelta(6.0, (float) $linhas[1]['notas']['media_bim'], 0.001);
    }

    public function testSemestreComOutrosCodigosTambemRecebeANotaHomologada(): void
    {
        $colunas = [
            ['codigo' => 'media_s1', 'nome' => 'Média', 'source_type' => 'calculado', 'config' => [
                'expressao' => 's1_ap',
                'layout' => ['group' => 's1', 'type' => 'media'],
            ]],
            ['codigo' => 'media_s2', 'nome' => 'Média', 'source_type' => 'calculado', 'config' => [
                'expressao' => 's2_ap',
                'layout' => ['group' => 's2', 'type' => 'media'],
            ]],
            ['codigo' => 'media_ano', 'nome' => 'Média anual', 'source_type' => 'calculado', 'config' => [
                'expressao' => 'media_lancado(media_s1, media_s2)',
                'layout' => ['group' => 'quadro_comum', 'type' => 'media'],
            ]],
            ['codigo' => 'exame', 'nome' => 'Exame', 'source_type' => 'provas_sistema', 'config' => [
                'layout' => ['group' => 'final', 'type' => 'rec'],
            ]],
            ['codigo' => 'nota_final', 'nome' => 'Nota final', 'source_type' => 'calculado', 'config' => [
                'expressao' => 'media_lancado(media_ano, exame)',
                'layout' => ['group' => 'quadro_comum', 'type' => 'media'],
            ]],
        ];
        $codigos = NotaFinalSaida::codigosAnuais($colunas);
        $this->assertSame('media_ano', $codigos['ma']);
        $this->assertSame('exame', $codigos['rf']);
        $this->assertSame('nota_final', $codigos['nf']);

        $linhas = NotaFinalSaida::aplicarAnuais([[
            'materia_nome' => 'História',
            'notas' => ['media_ano' => 5.0, 'nota_final' => 5.0, 'exame' => 9.0, 'media_s1' => 5.0],
        ]], $codigos, [[
            'materia_nome' => 'História',
            'media' => 7.25,
            'media_final' => 8.0,
        ]]);

        $this->assertEqualsWithDelta(7.25, (float) $linhas[0]['notas']['media_ano'], 0.001);
        $this->assertEqualsWithDelta(8.0, (float) $linhas[0]['notas']['nota_final'], 0.001);
        $this->assertEqualsWithDelta(9.0, (float) $linhas[0]['notas']['exame'], 0.001);
        $this->assertEqualsWithDelta(5.0, (float) $linhas[0]['notas']['media_s1'], 0.001);
    }

    /**
     * @return list<array<string,mixed>>
     */
    /**
     * Item 0, ajuste 2: no ano aberto, a linha da área (mãe do grupo, ex.: Língua Portuguesa)
     * não ganha média anual nem nota final por uma conta própria. Até a regra da área (C3),
     * fica sem número; as filhas saem do serviço único.
     */
    public function testLinhaDaAreaNoAnoAbertoFicaSemNotaDaContaAntiga(): void
    {
        $colunas = $this->colunasTrimestrais();
        $codigos = NotaFinalSaida::codigosAnuais($colunas);
        $filha = [
            'media_bim' => 4.0, 'rec1' => 5.0, 'media_final' => 4.0, 'rec2' => 5.5,
            'media_3' => 6.0, 'media_4' => 4.67, 'pf' => 8.0, 'media_5' => 6.34,
        ];
        $linhas = NotaFinalSaida::paraAnoAberto($this->regra(), [
            ['materia_id' => 0, 'materia_nome' => 'Língua Portuguesa', 'eh_grupo_pai' => true, 'grupo_key' => 'lp',
                'notas' => ['media_bim' => 5.0, 'media_final' => 5.0, 'media_3' => 5.43, 'media_4' => 5.14, 'media_5' => 5.82]],
            ['materia_id' => 149, 'materia_nome' => 'Gramática', 'eh_grupo_filho' => true, 'grupo_key' => 'lp', 'notas' => $filha],
        ], $colunas);

        $this->assertArrayHasKey($codigos['ma'], $linhas[0]['notas']);
        $this->assertNull($linhas[0]['notas'][$codigos['ma']], 'MA da área sem a conta antiga');
        $this->assertNull($linhas[0]['notas'][$codigos['nf']], 'NF da área sem a conta antiga');
        $this->assertEqualsWithDelta(5.43, (float) $linhas[0]['notas']['media_3'], 0.001, 'médias do período ficam');
        $this->assertEqualsWithDelta(5.5, (float) $linhas[1]['notas'][$codigos['ma']], 0.001);
        $this->assertEqualsWithDelta(6.8, (float) $linhas[1]['notas'][$codigos['nf']], 0.001);
    }

    /** Outro cenário: ano homologado com a área no snapshot mantém o número homologado. */
    public function testLinhaDaAreaHomologadaMantemOSnapshot(): void
    {
        $codigos = NotaFinalSaida::codigosAnuais($this->colunasTrimestrais());
        $linhas = NotaFinalSaida::aplicarAnuais([
            ['materia_id' => 0, 'materia_nome' => 'Língua Portuguesa', 'eh_grupo_pai' => true,
                'notas' => ['media_4' => 5.14, 'media_5' => 5.82]],
        ], $codigos, [['materia_id' => 0, 'materia_nome' => 'Língua Portuguesa', 'media' => 6.4, 'media_final' => 6.4]]);
        $this->assertEqualsWithDelta(6.4, (float) $linhas[0]['notas'][$codigos['ma']], 0.001);
        $this->assertEqualsWithDelta(6.4, (float) $linhas[0]['notas'][$codigos['nf']], 0.001);
    }

    /**
     * Ano homologado em que o snapshot tem só as partes (caso visto na tela, 2ª Série A 2020):
     * a área não fica com a média e a nota final gravadas pela conta antiga.
     */
    public function testLinhaDaAreaHomologadaSemSnapshotFicaSemNota(): void
    {
        $codigos = NotaFinalSaida::codigosAnuais($this->colunasTrimestrais());
        $linhas = NotaFinalSaida::aplicarAnuais([
            ['materia_id' => 0, 'materia_nome' => 'Língua Portuguesa', 'eh_grupo_pai' => true,
                'notas' => ['media_3' => 6.25, 'media_4' => 5.14, 'media_5' => 5.82]],
            ['materia_id' => 149, 'materia_nome' => 'Gramática', 'eh_grupo_filho' => true,
                'notas' => ['media_4' => 6.3, 'media_5' => 6.3]],
        ], $codigos, [['materia_id' => 149, 'materia_nome' => 'Gramática', 'media' => 6.8, 'media_final' => 6.8]]);
        $this->assertNull($linhas[0]['notas'][$codigos['ma']]);
        $this->assertNull($linhas[0]['notas'][$codigos['nf']]);
        $this->assertEqualsWithDelta(6.25, (float) $linhas[0]['notas']['media_3'], 0.001);
        $this->assertEqualsWithDelta(6.8, (float) $linhas[1]['notas'][$codigos['nf']], 0.001);
    }

    /**
     * Decisão 3 do parecer (fecha o ajuste 2): a área é só cabeçalho. Sem MT, REC, MA, PF,
     * NF nem situação; ficam o nome e as faltas. Caso visto na tela: Felipe 2020 (LP com
     * MT 5,17 · 4,92 · 5,32, REC1 7,00, REC3 6,25 e PF 6,50).
     */
    public function testAreaFicaSoComNomeEFaltas(): void
    {
        $colunas = array_merge($this->colunasTrimestrais(), [
            ['codigo' => 'fal1', 'nome' => 'FAL', 'layout_group' => 't1', 'layout_type' => 'faltas', 'source_type' => 'faltas_evento'],
        ]);
        $linhas = NotaFinalSaida::areaSoCabecalho([
            ['materia_id' => 0, 'materia_nome' => 'Língua Portuguesa', 'eh_grupo_pai' => true,
                'notas' => ['media_bim' => 5.17, 'rec1' => 7.0, 'media_3' => 5.32, 'media_4' => 5.14, 'pf' => 6.5, 'media_5' => 5.82, 'fal1' => 4, 'extra' => 6.25]],
            ['materia_id' => 149, 'materia_nome' => 'Gramática', 'eh_grupo_filho' => true,
                'notas' => ['media_bim' => 5.5, 'rec1' => 8.5, 'media_5' => 6.8, 'fal1' => 2]],
        ], $colunas);

        foreach (['media_bim', 'rec1', 'media_3', 'media_4', 'pf', 'media_5', 'extra'] as $codigo) {
            $this->assertNull($linhas[0]['notas'][$codigo] ?? null, 'área sem ' . $codigo);
        }
        $this->assertSame(4, $linhas[0]['notas']['fal1'], 'faltas da área ficam');
        $this->assertSame('Língua Portuguesa', $linhas[0]['materia_nome']);
        $this->assertEqualsWithDelta(8.5, (float) $linhas[1]['notas']['rec1'], 0.001, 'a parte não muda');
        $this->assertEqualsWithDelta(6.8, (float) $linhas[1]['notas']['media_5'], 0.001);
    }

    /** Outro cenário: bimestral, sem área no quadro, nada muda. */
    public function testSemAreaNadaMuda(): void
    {
        $linhas = [['materia_id' => 7, 'materia_nome' => 'Ciências', 'notas' => ['b1' => 5.0, 'rec_b1' => 6.0, 'ma' => 6.2]]];
        $this->assertSame($linhas, NotaFinalSaida::areaSoCabecalho($linhas, [
            ['codigo' => 'b1', 'layout_group' => 'b1', 'layout_type' => 'media'],
            ['codigo' => 'ma', 'layout_group' => 'final', 'layout_type' => 'media'],
        ]));
    }

    private function colunasTrimestrais(): array
    {
        return [
            ['codigo' => 'b1_ap', 'nome' => 'AP', 'source_type' => 'provas_sistema', 'config' => [
                'layout' => ['group' => 'b1', 'type' => 'media'],
            ]],
            ['codigo' => 'b1_pt', 'nome' => 'PT', 'source_type' => 'provas_sistema', 'config' => [
                'layout' => ['group' => 'b1', 'type' => 'media'],
            ]],
            ['codigo' => 'b1_ta', 'nome' => 'TA', 'source_type' => 'provas_sistema', 'config' => [
                'layout' => ['group' => 'b1', 'type' => 'media'],
            ]],
            ['codigo' => 'media_bim', 'nome' => 'MT', 'source_type' => 'calculado', 'config' => [
                'expressao' => 'media_ponderada(b1_ap, 3, b1_ta, 2, b1_pt, 5)',
                'layout' => ['group' => 'b1', 'type' => 'media'],
            ]],
            ['codigo' => 'rec1', 'nome' => 'REC1', 'source_type' => 'provas_sistema', 'config' => [
                'layout' => ['group' => '', 'type' => 'rec'],
            ]],
            ['codigo' => 'media_final', 'nome' => 'MT', 'source_type' => 'calculado', 'config' => [
                'expressao' => 'media_ponderada(b2_ap, 3, b2_ta, 2, b2_pt, 5)',
                'layout' => ['group' => 'b2', 'type' => 'media'],
            ]],
            ['codigo' => 'rec2', 'nome' => 'REC2', 'source_type' => 'provas_sistema', 'config' => [
                'layout' => ['group' => '', 'type' => 'rec'],
            ]],
            ['codigo' => 'media_3', 'nome' => 'MT', 'source_type' => 'calculado', 'config' => [
                'expressao' => 'media_ponderada(b3_ap, 3, b3_ta, 2, b3_pt, 5)',
                'layout' => ['group' => 'b3', 'type' => 'media'],
            ]],
            ['codigo' => 'rec3', 'nome' => 'REC3', 'source_type' => 'provas_sistema', 'config' => [
                'layout' => ['group' => '', 'type' => 'rec'],
            ]],
            ['codigo' => 'media_4', 'nome' => 'MA', 'source_type' => 'calculado', 'config' => [
                'expressao' => 'media_lancado(media_bim, media_final, media_3)',
                'layout' => ['group' => 'quadro_comum', 'type' => 'media'],
            ]],
            ['codigo' => 'pf', 'nome' => 'PF', 'source_type' => 'provas_sistema', 'config' => [
                'layout' => ['group' => 'final', 'type' => 'rec'],
            ]],
            ['codigo' => 'media_5', 'nome' => 'NF', 'source_type' => 'calculado', 'config' => [
                'expressao' => 'media_lancado(media_4, pf)',
                'layout' => ['group' => 'quadro_comum', 'type' => 'media'],
            ]],
        ];
    }

    /**
     * A regra gravada traz config_json em texto, sem o array config.
     *
     * @param list<array<string,mixed>> $colunas
     * @return list<array<string,mixed>>
     */
    private function comoVeioDoBanco(array $colunas): array
    {
        $saida = [];
        foreach ($colunas as $coluna) {
            $config = $coluna['config'] ?? [];
            unset($coluna['config']);
            $coluna['config_json'] = json_encode($config, JSON_UNESCAPED_UNICODE);
            $saida[] = $coluna;
        }

        return $saida;
    }

    /**
     * @return array<string,mixed>
     */
    private function regra(): array
    {
        $dados = json_decode((string) file_get_contents($this->oraculo . '/regra-2020.json'), true);
        $this->assertIsArray($dados);

        return $dados;
    }
}
