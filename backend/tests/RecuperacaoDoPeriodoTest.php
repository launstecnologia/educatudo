<?php

namespace Tests;

use App\Modulos\Fechamento\Services\RecuperacaoDoPeriodoService;
use PHPUnit\Framework\TestCase;

/**
 * Decisão 27 (Item 2, parecer da volta 2): a lista da recuperação do período vem da média do
 * período da Regra de Aprovação, antes da recuperação (abaixoDaMediaNoPeriodo).
 * Esperado: oráculo kamila-2019.csv com regra-2019.json (MT3 Leitura 5,50, Produção 4,80,
 * Biologia 5,30, Gramática 6,50; mínima 6,0; 1 casa, half_up).
 */
class RecuperacaoDoPeriodoTest extends TestCase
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

    private const CALC_2019 = ['casas' => 1, 'arredondamento' => 'half_up'];

    /** @param array<int,array<int,float>> $mts matéria => [período => MT sem arredondar] */
    private function linha(int $alunoId, array $mts, float $minima, array $calc, array $aluno = []): array
    {
        $componentes = [];
        foreach ($mts as $materiaId => $porPeriodo) {
            $componentes[] = ['materia_id' => $materiaId, 'materia_nome' => 'M' . $materiaId, 'situacao' => 'cursando', 'mts_periodo' => $porPeriodo];
        }

        return [
            'aluno' => ['id' => $alunoId, 'nome' => 'Aluno ' . $alunoId] + $aluno,
            'situacao' => 'cursando',
            'regra' => ['media_minima' => $minima, 'calculo' => $calc],
            'componentes' => $componentes,
        ];
    }

    /**
     * (a) Kamila, 145, 3º trimestre de 2019 (parecer da volta 3, seção 2): os 16 pares, 13 na lista.
     * A volta 3 esperava só Leitura, Produção e Biologia, que são as que seguem abaixo depois da REC.
     */
    public function testKamila145TerceiroTrimestre(): void
    {
        // MT3 do boletim (2 casas, sem arredondar) pelo oráculo; a regra arredonda para 1 casa.
        $mt3 = [
            'História' => 5.85, 'Matemática' => 4.9, 'Gramática' => 6.5, 'Leitura e Literatura' => 5.45,
            'Produção de Texto' => 4.75, 'Biologia' => 5.25, 'Física' => 5.6, 'Geografia' => 5.95,
            'Química' => 5.4, 'Filosofia' => 5.75, 'Sociologia' => 6.15, 'Língua Inglesa' => 4.7,
            'Arte' => 4.65, 'Língua Espanhola' => 5.2, 'Educação Física' => 4.35, 'Projeto de Vida' => 5.05,
        ];
        $esperado = [
            'História' => 5.9, 'Matemática' => 4.9, 'Gramática' => 6.5, 'Leitura e Literatura' => 5.5,
            'Produção de Texto' => 4.8, 'Biologia' => 5.3, 'Física' => 5.6, 'Geografia' => 6.0,
            'Química' => 5.4, 'Filosofia' => 5.8, 'Sociologia' => 6.2, 'Língua Inglesa' => 4.7,
            'Arte' => 4.7, 'Língua Espanhola' => 5.2, 'Educação Física' => 4.4, 'Projeto de Vida' => 5.1,
        ];
        $fora = ['Gramática', 'Geografia', 'Sociologia'];
        $nomes = array_keys($mt3);
        $mts = [];
        foreach ($nomes as $i => $nome) {
            $mts[$i + 1] = [3 => $mt3[$nome]];
        }
        $medias = RecuperacaoDoPeriodoService::mediasPelasLinhas([$this->linha(6770, $mts, 6.0, self::CALC_2019)], 3);
        $obtidoMedia = [];
        $obtidoFora = [];
        foreach ($nomes as $i => $nome) {
            $m = $medias['6770|' . ($i + 1)];
            $obtidoMedia[$nome] = $m['media'];
            if (!$m['abaixo']) {
                $obtidoFora[] = $nome;
            }
        }
        self::assertSame($esperado, $obtidoMedia);
        self::assertSame($fora, $obtidoFora, '13 na lista; Gramática, Geografia (5,95 → 6,0) e Sociologia fora');
    }

    /** (b) Bimestral, outra regra (mínima 7, 1 casa): o arredondamento da regra decide; quem saiu não entra. */
    public function testBimestralPeloArredondamentoDaRegra(): void
    {
        $calc = ['casas' => 1, 'arredondamento' => 'half_up'];
        $linhas = [
            $this->linha(10, [5 => [2 => 6.95]], 7.0, $calc),
            $this->linha(11, [5 => [2 => 6.94]], 7.0, $calc),
            $this->linha(12, [5 => [2 => 3.0]], 7.0, $calc, ['transferido' => 1]),
            $this->linha(13, [5 => [1 => 3.0]], 7.0, $calc),
        ];
        $medias = RecuperacaoDoPeriodoService::mediasPelasLinhas($linhas, 2);
        self::assertFalse($medias['10|5']['abaixo'], '6,95 vira 7,0');
        self::assertTrue($medias['11|5']['abaixo'], '6,94 vira 6,9');
        self::assertArrayNotHasKey('12|5', $medias, 'transferido não entra');
        self::assertArrayNotHasKey('13|5', $medias, 'sem média no 2º bimestre');
    }

    /**
     * Regra 1: quem tem nota de recuperação não sai sozinho (marca "acima da média após correção");
     * quem foi posto à mão fica; quem a coordenação tirou não volta; automático sem nota sai.
     */
    public function testNinguemSaiSozinhoDepoisDaNotaDeRecuperacao(): void
    {
        $auto = RecuperacaoDoPeriodoService::PREFIXO_AUTOMATICO . 'média do período 5,5 abaixo da mínima 6,0';
        $atuais = ['1|9' => $auto, '2|9' => $auto, '3|9' => 'Posto pela coordenação: pediu para subir a nota'];
        $abaixo = ['4|9' => ['media' => 5.0, 'minima' => 6.0, 'casas' => 1], '5|9' => ['media' => 4.0, 'minima' => 6.0, 'casas' => 1]];
        $r = RecuperacaoDoPeriodoService::sincronizar($abaixo, $atuais, ['1|9' => true], ['5|9' => true]);

        self::assertSame(RecuperacaoDoPeriodoService::MARCA_ACIMA, $r['lista']['1|9']['marca'], 'média subiu depois da nota: fica, marcado');
        self::assertArrayNotHasKey('2|9', $r['lista'], 'automático sem nota e acima da média sai');
        self::assertArrayHasKey('3|9', $r['lista'], 'posto à mão fica');
        self::assertSame('Automático: média do período 5,0 abaixo da mínima 6,0', $r['lista']['4|9']['motivo']);
        self::assertArrayNotHasKey('5|9', $r['lista'], 'tirado pela coordenação não volta');
        self::assertSame(['4|9'], $r['entraram']);
        self::assertSame(['2|9'], $r['sairam']);
    }

    /**
     * Ajuste 3 (regra 3): evento com duas turmas, a 145 homologada (alunos 1 e 2) e a 146 aberta (3 e 4).
     * A lista da 145 fica como está; a da 146 segue a conta. Mudança à mão na 145 é recusada.
     */
    public function testListaCongelaPorTurma(): void
    {
        $auto = RecuperacaoDoPeriodoService::PREFIXO_AUTOMATICO . 'média do período 5,0 abaixo da mínima 6,0';
        $congelados = [1 => true, 2 => true];
        $atuais = ['1|9' => $auto, '3|9' => $auto];
        // A conta de agora: o 1 subiu (sairia), o 2 caiu (entraria), o 3 subiu, o 4 caiu.
        $abaixo = [
            '2|9' => ['media' => 5.0, 'minima' => 6.0, 'casas' => 1],
            '4|9' => ['media' => 5.0, 'minima' => 6.0, 'casas' => 1],
        ];
        $r = RecuperacaoDoPeriodoService::sincronizarPorTurma($abaixo, $atuais, [], [], $congelados);
        self::assertArrayHasKey('1|9', $r['lista'], '145 homologada: o 1 não sai');
        self::assertArrayNotHasKey('2|9', $r['lista'], '145 homologada: o 2 não entra');
        self::assertArrayNotHasKey('3|9', $r['lista'], '146 aberta: o 3 sai pela conta');
        self::assertArrayHasKey('4|9', $r['lista'], '146 aberta: o 4 entra pela conta');
        self::assertSame(['4|9'], $r['entraram']);
        self::assertSame(['3|9'], $r['sairam']);

        self::assertSame(['1|9'], RecuperacaoDoPeriodoService::mudancasEmTurmaCongelada(['1|9', '3|9'], ['3|9', '4|9'], $congelados));
        self::assertSame([], RecuperacaoDoPeriodoService::mudancasEmTurmaCongelada(['1|9', '3|9'], ['1|9', '4|9'], $congelados));
    }

    /** Regra 2: pôr ou tirar à mão pede motivo. */
    public function testMudancaAMaoPedeMotivo(): void
    {
        self::assertNotNull(RecuperacaoDoPeriodoService::validarMudancaManual(['1|9'], ['1|9', '2|9'], ''));
        self::assertNotNull(RecuperacaoDoPeriodoService::validarMudancaManual(['1|9'], [], '  '));
        self::assertNull(RecuperacaoDoPeriodoService::validarMudancaManual(['1|9'], ['1|9'], ''), 'sem mudança, sem motivo');
        self::assertNull(RecuperacaoDoPeriodoService::validarMudancaManual(['1|9'], [], 'transferido de turma'));
    }
}
