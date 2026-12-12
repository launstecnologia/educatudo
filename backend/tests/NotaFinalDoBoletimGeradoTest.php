<?php

namespace Tests;

use App\Modulos\Fechamento\Services\NotaFinalSaida;
use App\Modulos\VidaEscolar\Services\ProntuarioVidaEscolarService;
use PHPUnit\Framework\TestCase;

/**
 * Item 2, volta 6, decisão 34: a média final vem só da Regra. Ficha, PDF, portal e app leem o
 * mesmo boletim gerado (boletim_resultados_gerados) com a média anual e a nota final do
 * fechamento; nenhuma fórmula de layout. Sem boletim gerado, o documento pede "gere o boletim".
 */
class NotaFinalDoBoletimGeradoTest extends TestCase
{
    private const BACKEND = __DIR__ . '/..';

    /**
     * (a) Kamila 2019 (turma 145, ano aberto): o boletim gerado vigente, copiado da produção, guarda
     * a nota sem arredondar (História 7,17) e a fórmula da tela dava a média simples das MF
     * (Química 5,7). A nota final de cada um dos 16 componentes tem de ser a do oráculo.
     */
    public function testKamilaNotaFinalDoBoletimGeradoIgualAoOraculo(): void
    {
        $oraculo = Oraculo::dir();
        if ($oraculo === null || !is_file($oraculo . '/kamila-2019.csv')) {
            $this->markTestSkipped('oráculo da Kamila não encontrado');
        }
        $esperado = $this->nfDoOraculo($oraculo, 'regra-2019.json', 'kamila-2019.csv', 'conselho-kamila-2019.csv');
        $this->assertCount(16, $esperado);
        $regra = json_decode((string) file_get_contents($oraculo . '/regra-2019.json'), true);
        $this->assertIsArray($regra);
        $fixture = json_decode((string) file_get_contents(__DIR__ . '/fixtures/gerado-kamila-2019.json'), true);
        $linhas = $fixture['linhas'];
        $this->assertSame(7.17, $linhas[0]['notas']['media_8'], 'o gerado guarda a NF sem arredondar');

        $colunas = self::colunasDaRegra454();
        $linhasRegra = NotaFinalSaida::paraAnoAberto($regra, $linhas, $colunas);
        $nf = ProntuarioVidaEscolarService::notaFinalPorMateria($linhasRegra, $colunas);

        $this->assertCount(16, $nf);
        foreach ($linhas as $linha) {
            $nome = $linha['materia_nome'];
            $this->assertEqualsWithDelta($esperado[$nome], $nf[$linha['materia_id']], 0.001, $nome);
        }
        $this->assertEqualsWithDelta(7.2, $nf[4], 0.001, 'História: 7,20, não 7,17');
        $this->assertEqualsWithDelta(6.0, $nf[12], 0.001, 'Química com RF: 6,00, não 5,7 da fórmula da tela');
    }

    /**
     * (b) Outro ano e outra situação: Felipe 2020 (turma 143, homologada). A nota final é a do
     * snapshot do fechamento, e não o número que ficou no boletim gerado.
     */
    public function testHomologadoUsaOSnapshotEnaoONumeroDoGerado(): void
    {
        $oraculo = Oraculo::dir();
        if ($oraculo === null || !is_file($oraculo . '/felipe-2020.csv')) {
            $this->markTestSkipped('oráculo do Felipe não encontrado');
        }
        $esperado = $this->nfDoOraculo($oraculo, 'regra-2020.json', 'felipe-2020.csv', null);
        $this->assertCount(16, $esperado);
        $colunas = self::colunasDaRegra454();
        $codigos = NotaFinalSaida::codigosAnuais($colunas);
        $linhas = [];
        $snapshot = [];
        $id = 0;
        foreach ($esperado as $nome => $valor) {
            $id++;
            // Gerado antigo: um número qualquer na NF (a fórmula da época), diferente do fechamento.
            $linhas[] = ['materia_id' => $id, 'materia_nome' => $nome, 'notas' => ['media_4' => 1.0, 'media_8' => 1.0, 'pf' => null]];
            $snapshot[] = ['materia_id' => $id, 'materia_nome' => $nome, 'media' => $valor, 'media_final' => $valor];
        }
        $nf = ProntuarioVidaEscolarService::notaFinalPorMateria(
            NotaFinalSaida::aplicarAnuais($linhas, $codigos, $snapshot, $colunas),
            $colunas
        );
        $id = 0;
        foreach ($esperado as $nome => $valor) {
            $id++;
            $this->assertEqualsWithDelta($valor, $nf[$id], 0.001, $nome);
        }
        $this->assertEqualsWithDelta(6.8, $nf[8], 0.001, 'Geografia: RF 8,0 sobe a MA 5,5 para 6,8');
    }

    /** (b) Regra sem recuperação final: a nota final é a média anual; a área (grupo pai) fica de fora. */
    public function testRegraSemRfUsaAMediaAnualEIgnoraArea(): void
    {
        $colunas = array_values(array_filter(self::colunasDaRegra454(), static fn ($c) => !in_array($c['codigo'], ['pf', 'media_8'], true)));
        $nf = ProntuarioVidaEscolarService::notaFinalPorMateria([
            ['materia_id' => 3, 'notas' => ['media_4' => 6.7]],
            ['materia_id' => 9, 'eh_grupo_pai' => true, 'notas' => ['media_4' => 9.9]],
            ['materia_id' => 5, 'notas' => ['media_4' => null]],
        ], $colunas);
        $this->assertSame([3 => 6.7, 5 => null], $nf);
    }

    /** Ficha, portal e app leem a mesma função; sem boletim gerado, avisam em vez de calcular. */
    public function testTodasAsSaidasLeemOBoletimGerado(): void
    {
        $vida = (string) file_get_contents(self::BACKEND . '/app/Modulos/vida-escolar/Services/VidaEscolarService.php');
        $this->assertStringContainsString('notasFinaisDoBoletimGerado(', $vida);
        $this->assertStringContainsString("'nota_final_do_boletim'", $vida);

        $aba = (string) file_get_contents(self::BACKEND . '/app/Modulos/vida-escolar/Views/admin/_aba_boletim.php');
        $this->assertStringContainsString("\$row['nota_final']", $aba, 'a aba lê a nota final do quadro');
        $this->assertStringContainsString('AVISO_GERE_O_BOLETIM', $aba);

        $portal = (string) file_get_contents(self::BACKEND . '/app/Dominio/Pessoas/Services/ParentAcademicReadService.php');
        $this->assertStringContainsString("\$row['nota_final']", $portal, 'portal e app leem a nota final do quadro');
        $this->assertStringContainsString('AVISO_GERE_O_BOLETIM', $portal);

        $pront = (string) file_get_contents(self::BACKEND . '/app/Modulos/vida-escolar/Services/ProntuarioVidaEscolarService.php');
        $this->assertStringContainsString('data-boletim-sem-gerado', $pront, 'o PDF sem boletim gerado pede para gerar');
    }

    /**
     * Achado na conferência (12/12): sem boletim gerado, a turma homologada (142) e o aluno com nota
     * de origem validada (Item 0-C) não podem cair no "gere o boletim". O snapshot e o motor da
     * Regra já são a fonte do quadro deles; a nota final do homologado vem do snapshot.
     */
    public function testHomologadoETransferidoNaoPedemParaGerar(): void
    {
        $pront = (string) file_get_contents(self::BACKEND . '/app/Modulos/vida-escolar/Services/ProntuarioVidaEscolarService.php');
        $ini = strpos($pront, 'private function pedeParaGerarOBoletim(');
        $this->assertNotFalse($ini);
        $trecho = substr($pront, $ini, 700);
        $this->assertStringContainsString('componentesHomologadosDoAno(', $trecho);
        $this->assertStringContainsString('notasExternasPorMateria(', $trecho);
        $this->assertStringContainsString('&& $this->pedeParaGerarOBoletim($alunoId, $anoQuadro, $turmaId)', $pront);
        $ini = strpos($pront, 'public function notasFinaisDoBoletimGerado(');
        $this->assertStringContainsString('componentesHomologadosDoAno($alunoId, $ano, $turmaId)', substr($pront, $ini, 3000), 'homologado sem gerado: nota do snapshot');
    }

    /** A prévia do gerado vigente mostra o que foi gravado: não recalcula e não usa linha de prévia. */
    public function testPreviaDoGeradoVigenteNaoRecalculaNemAceitaPreview(): void
    {
        $cfg = (string) file_get_contents(self::BACKEND . '/app/Modulos/boletins/Models/BoletimConfig.php');
        $ini = strpos($cfg, 'function getGeneratedBoletimAdmin(');
        $this->assertNotFalse($ini);
        $trecho = substr($cfg, $ini, 2500);
        $this->assertStringNotContainsString('g.preview = 1', $trecho);
        $this->assertStringContainsString("g.preview = 0 AND g.vigente = 1", $trecho);

        $ctl = (string) file_get_contents(self::BACKEND . '/app/Modulos/boletins/Controllers/BoletimConfigController.php');
        $ini = strpos($ctl, 'function boletimGeradoPreview(');
        $fim = strpos($ctl, "\n    public function ", $ini + 10);
        $this->assertNotFalse($ini);
        $this->assertStringNotContainsString('matrizDemonstrativoAtual(', substr($ctl, $ini, $fim - $ini));
    }

    /**
     * As colunas da regra de impressão 454 (Boletim 2019): MT e MF de cada trimestre, a REC de cada
     * um, a média anual (media_4), a RF (pf) e a nota final (media_8), com as expressões do assistente.
     *
     * @return list<array<string,mixed>>
     */
    private static function colunasDaRegra454(): array
    {
        $cols = [];
        foreach ([1 => ['media_bim', 'rec1', 'media_6'], 2 => ['media_final', 'rec2', 'media_7'], 3 => ['media_3', 'rec3', 'media_5']] as $t => [$mt, $rec, $mf]) {
            $g = 'b' . $t;
            $cols[] = ['codigo' => $g . '_ap', 'source_type' => 'provas_sistema', 'layout_group' => $g, 'layout_type' => 'nota'];
            $cols[] = ['codigo' => $mt, 'source_type' => 'calculado', 'expressao' => '(' . $g . '_ap + ' . $g . '_pt + ' . $g . '_ta) / 3', 'layout_group' => $g, 'layout_type' => 'media', 'media_pos_recuperacao' => false];
            $cols[] = ['codigo' => $rec, 'source_type' => 'provas_sistema', 'layout_group' => $g, 'layout_type' => 'rec'];
            $cols[] = ['codigo' => $mf, 'source_type' => 'calculado', 'expressao' => 'MAIOR(' . $mt . ', ' . $rec . ')', 'layout_group' => $g, 'layout_type' => 'media', 'media_pos_recuperacao' => true];
        }
        $cols[] = ['codigo' => 'media_4', 'source_type' => 'calculado', 'expressao' => '(media_6 + media_7 + media_5) / 3', 'layout_group' => 'quadro_comum', 'layout_type' => 'media'];
        $cols[] = ['codigo' => 'pf', 'source_type' => 'provas_sistema', 'layout_group' => 'final', 'layout_type' => 'rec'];
        $cols[] = ['codigo' => 'media_8', 'source_type' => 'calculado', 'expressao' => 'SE(media_4 < 6; MAIOR(media_4; (media_4 + pf) / 2); media_4)', 'layout_group' => 'quadro_comum', 'layout_type' => 'media'];

        return $cols;
    }

    /** @return array<string,float> componente => NF do oráculo */
    private function nfDoOraculo(string $dir, string $regra, string $notas, ?string $conselho): array
    {
        $cmd = ['python3', '-I', $dir . '/oraculo.py', '--regra', $dir . '/' . $regra, '--notas', $dir . '/' . $notas];
        if ($conselho !== null) {
            $cmd[] = '--conselho';
            $cmd[] = $dir . '/' . $conselho;
        }
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir);
        $this->assertIsResource($proc);
        $md = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($proc));
        $out = [];
        foreach (explode("\n", $md) as $linha) {
            $c = array_map('trim', explode('|', $linha));
            if (count($c) < 12 || $c[1] === 'Componente' || str_starts_with($c[1], '---')) {
                continue;
            }
            $out[$c[1]] = (float) str_replace(',', '.', trim($c[8], '*'));
        }

        return $out;
    }
}
