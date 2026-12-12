<?php

namespace Tests;

use App\Core\PadraoEduca;
use App\Modulos\Fechamento\Services\LeituraCicloAnual;
use App\Modulos\Fechamento\Services\ResultadoAcademicoService;
use App\Modulos\Fechamento\Services\SituacaoNoPeriodo;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Item 2, volta 5, decisão 30: o status do período tem uma fonte só (SituacaoNoPeriodo), que lê o
 * resultado de cada matéria no fechamento (chaveNoPeriodo + rotuloDoResultado).
 *
 * Cenário (a): Kamila, 145, 3º trimestre de 2019, notas do oráculo (kamila-2019.csv, regra 18).
 *   Esperado (parecer da volta 4, seção 3): a coluna mostra os nomes da tabela do defeito 6, e o
 *   campo lista 3 "Abaixo" (Leitura e Literatura, Produção de Texto, Biologia) e 10 "após recuperação".
 * Cenário (b): bimestral, regra de mínima 7, uma matéria recuperada, uma abaixo e uma no período.
 */
class SituacaoNoPeriodoTest extends TestCase
{
    private const REGRA_2019 = [
        'id' => 18, 'media_minima' => 6.0, 'decimal_places' => 1, 'round_mode' => 'places',
        'escopo_arredondamento' => 'medias', 'recuperacao_tipo' => 'periodo',
        'recuperacao_composicao' => 'maior_nota', 'usar_frequencia' => 0,
    ];

    protected function setUp(): void
    {
        PadraoEduca::definir(true);
    }

    protected function tearDown(): void
    {
        PadraoEduca::definir(null);
        parent::tearDown();
    }

    /** A linha do fechamento, com a situação de cada matéria pelo mesmo motor do fechamento. */
    private function linha(array $lancado, string $g, int $n, array $regra, callable $mt): array
    {
        $motor = (new ReflectionClass(ResultadoAcademicoService::class))->newInstanceWithoutConstructor();
        $colunas = [
            ['codigo' => "mt$n", 'layout_group' => "$g$n", 'layout_type' => 'media', 'source_type' => 'calculado'],
            ['codigo' => "rec$n", 'layout_group' => "$g$n", 'layout_type' => 'rec', 'source_type' => 'provas_sistema'],
            ['codigo' => "mf$n", 'layout_group' => "$g$n", 'layout_type' => 'media', 'source_type' => 'calculado', 'media_pos_recuperacao' => 1],
        ];
        $componentes = [];
        foreach ($lancado as $i => $l) {
            $materia = $l[0];
            $rec = $l[count($l) - 1];
            $media = $mt($l);
            $notas = ["mt$n" => $media, "mf$n" => $rec !== null ? max($media, $rec) : $media];
            if ($rec !== null) {
                $notas["rec$n"] = $rec;
            }
            $lido = LeituraCicloAnual::doPeriodo($notas, $colunas, $n);
            $av = $motor->avaliar([
                'media' => $lido['media'], 'media_antes_rec' => $lido['recuperacao'] !== null ? $lido['media'] : null,
                'recuperacao' => $lido['recuperacao'], 'tem_nota' => $lido['media'] !== null, 'periodo_intermediario' => false,
            ], $regra);
            $componentes[] = ['materia_id' => 100 + $i, 'materia_nome' => $materia, 'situacao' => $av['situacao'], 'rotulo' => $av['rotulo']];
        }

        return ['componentes' => $componentes, 'regra' => ['situacoes_json' => null]];
    }

    private function kamila(): array
    {
        $lancado = [
            ['História', 5.50, 6.00, 6.00, 8.00], ['Matemática', 5.50, 4.50, 5.00, 6.50],
            ['Gramática', 7.00, 7.00, 4.50, null], ['Leitura e Literatura', 4.00, 6.50, 5.00, 5.50],
            ['Produção de Texto', 3.50, 6.00, 3.50, 5.50], ['Biologia', 5.50, 5.00, 5.50, 5.50],
            ['Física', 7.00, 5.00, 5.00, 7.50], ['Geografia', 5.50, 6.00, 6.50, 6.50],
            ['Química', 5.00, 6.00, 4.50, 6.00], ['Filosofia', 6.50, 5.00, 6.50, 7.50],
            ['Sociologia', 6.00, 6.50, 5.50, null], ['Língua Inglesa', 4.00, 5.00, 5.00, 6.00],
            ['Arte', 5.00, 4.50, 4.50, 6.00], ['Língua Espanhola', 5.00, 5.00, 6.00, 8.00],
            ['Educação Física', 4.00, 4.50, 4.50, 6.50], ['Projeto de Vida', 4.50, 5.00, 6.00, 8.00],
        ];

        return $this->linha($lancado, 't', 3, self::REGRA_2019, static fn (array $l): float => round(($l[1] * 3 + $l[2] * 5 + $l[3] * 2) / 10, 2));
    }

    public function testKamilaColunaComOsNomesDoDefeito6(): void
    {
        $sit = SituacaoNoPeriodo::daLinha($this->kamila(), 'trimestre', 3);
        $apos = 'Atingiu a média após recuperação';
        $esperado = [
            'História' => $apos, 'Matemática' => $apos, 'Gramática' => 'Atingiu a média no período',
            'Leitura e Literatura' => 'Abaixo da média no período', 'Produção de Texto' => 'Abaixo da média no período',
            'Biologia' => 'Abaixo da média no período', 'Física' => $apos, 'Geografia' => 'Atingiu a média no período',
            'Química' => $apos, 'Filosofia' => $apos, 'Sociologia' => 'Atingiu a média no período',
            'Língua Inglesa' => $apos, 'Arte' => $apos, 'Língua Espanhola' => $apos, 'Educação Física' => $apos, 'Projeto de Vida' => $apos,
        ];
        $obtido = [];
        foreach (array_keys($esperado) as $i => $materia) {
            $obtido[$materia] = SituacaoNoPeriodo::daMateria($sit, 100 + $i)['nome'] ?? null;
        }
        self::assertSame($esperado, $obtido);
        self::assertSame('Abaixo da média no período', SituacaoNoPeriodo::daMateria($sit, 0, 'biologia')['nome'], 'sem id, pelo nome');
    }

    public function testKamilaCampoTresAbaixoEDezAposRecuperacao(): void
    {
        $linhas = SituacaoNoPeriodo::linhasDoCampo([3 => ['nome' => '3º Trimestre', 'situacoes' => SituacaoNoPeriodo::daLinha($this->kamila(), 'trimestre', 3)]]);
        self::assertSame([
            '3º Trimestre · Abaixo da média no período: Leitura e Literatura, Produção de Texto, Biologia.'
            . ' Atingiu a média após recuperação: História, Matemática, Física, Química, Filosofia, Língua Inglesa, Arte, Língua Espanhola, Educação Física, Projeto de Vida.',
        ], $linhas);
        self::assertStringContainsString('<p', SituacaoNoPeriodo::htmlDoCampo($linhas));
        self::assertSame('', SituacaoNoPeriodo::htmlDoCampo([]), 'sem resultado no período, o campo fica vazio');
    }

    public function testBimestralMinimaSeteComRecQueSubstitui(): void
    {
        $regra = ['id' => 9, 'media_minima' => 7.0, 'decimal_places' => 1, 'round_mode' => 'places', 'escopo_arredondamento' => 'medias',
            'recuperacao_tipo' => 'periodo', 'recuperacao_composicao' => 'substitui', 'usar_frequencia' => 0];
        $linha = $this->linha([['Ciências', 6.0, 7.5], ['Arte', 5.0, 6.0], ['Inglês', 8.0, null]], 'b', 2, $regra, static fn (array $l): float => $l[1]);
        $sit = SituacaoNoPeriodo::daLinha($linha, 'bimestre', 2);
        self::assertSame('Atingiu a média após recuperação', SituacaoNoPeriodo::daMateria($sit, 100)['nome']);
        self::assertSame('Abaixo da média no período', SituacaoNoPeriodo::daMateria($sit, 101)['nome']);
        self::assertSame('Atingiu a média no período', SituacaoNoPeriodo::daMateria($sit, 102)['nome']);
        self::assertSame(['2º Bimestre · Abaixo da média no período: Arte. Atingiu a média após recuperação: Ciências.'],
            SituacaoNoPeriodo::linhasDoCampo([2 => ['nome' => '2º Bimestre', 'situacoes' => $sit]]));
        self::assertSame(['2º Bimestre · todas as matérias atingiram a média no período.'],
            SituacaoNoPeriodo::linhasDoCampo([2 => ['nome' => '2º Bimestre', 'situacoes' => array_filter($sit, static fn ($i) => $i['chave'] === 'atingiu_media_periodo')]]));
        self::assertSame([], SituacaoNoPeriodo::daLinha($linha, 'ano', 0), 'no ano não há status de período');
    }

    /** O campo do documento: só quando o modelo usa {{situacao_periodo_html}}; vem da fonte única. */
    public function testCampoNoDocumentoSoQuandoOModeloUsa(): void
    {
        $fonte = new class extends SituacaoNoPeriodo {
            public array $chamadas = [];
            public function linhasDoAluno(int $alunoId, int $turmaId, int $ano, int $soPeriodo = 0): array
            {
                $this->chamadas[] = [$alunoId, $turmaId, $ano, $soPeriodo];
                return ['3º Trimestre · Abaixo da média no período: Biologia.'];
            }
        };
        $svc = (new ReflectionClass(\App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService::class))->newInstanceWithoutConstructor();
        $comCampo = ['estrutura_json' => json_encode(['footer' => ['sections' => [['text' => 'Obs.: {{situacao_periodo_html}}']]]])];
        $vars = $svc->aplicarSituacaoNoPeriodo($comCampo, ['ano_letivo' => 2019, 'periodo_numero' => 3], 6770, 145, 0, $fonte);
        self::assertStringContainsString('Abaixo da média no período: Biologia.', $vars['situacao_periodo_html']);
        self::assertSame([[6770, 145, 2019, 3]], $fonte->chamadas, 'aluno, turma, ano e o período do documento');

        $semCampo = $svc->aplicarSituacaoNoPeriodo(['corpo_html' => '{{boletim_html}}'], [], 6770, 145, 2019, $fonte);
        self::assertArrayNotHasKey('situacao_periodo_html', $semCampo, 'sem o campo, nada é calculado');
        self::assertCount(1, $fonte->chamadas);
        self::assertTrue(\App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService::modeloUsaCampo(['rodape_html' => '<p>{{situacao_periodo_html}}</p>'], 'situacao_periodo_html'));
        self::assertArrayHasKey('situacao_periodo_html', \App\Modulos\ModelosDocumentos\Services\ModeloDocumentoService::PLACEHOLDERS, 'o campo aparece no editor');
    }
}
